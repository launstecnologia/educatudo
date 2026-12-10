<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Enums\AmbienteFiscal;
use App\Modulos\EducaFiscal\Enums\TipoDocumentoFiscal;
use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\ClienteFocus;
use App\Modulos\EducaFiscal\Repositorios\OutboxArmazenamentoInterface;
use App\Modulos\EducaFiscal\Repositorios\WebhookFiscalRepositorio;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;

/**
 * Timeout consulta a mesma referência. Não gera outra e não emite.
 */
final class ReconciliadorDocumentosFiscal
{
    /** Atraso da primeira consulta depois de a Focus aceitar a nota. */
    public const PRIMEIRA_CONSULTA_SEGUNDOS = 120;

    /** Consultas enquanto a nota segue em processamento (backoff até 1h ≈ 1 dia). */
    public const LIMITE_ACOMPANHAMENTO = 30;

    /** Consultas com 404 antes de concluir que a referência nunca chegou à Focus. */
    public const CONSULTAS_404_PARA_REENVIO = 2;

    private const EM_ABERTO = ['processando', 'desconhecido', 'cancelamento_pendente'];

    public function __construct(
        private readonly WebhookFiscalRepositorio $repositorio,
        private readonly OutboxArmazenamentoInterface $outbox,
        private readonly ClienteFocus $cliente,
        private readonly CofreFiscal $cofre,
        private readonly string $tenantRef,
        private readonly MaquinaEstadoFiscal $maquina = new MaquinaEstadoFiscal(),
        private readonly ReconciliacaoFiscal $reconciliacao = new ReconciliacaoFiscal()
    ) {
    }

    /** @return array<string,mixed> */
    public function registrarTimeout(int $documentoId, string $quando): array
    {
        $documento = $this->repositorio->documentoPorId($documentoId);
        if ($documento === null) {
            throw new FiscalException('documento_ausente', 'Documento fiscal não encontrado para reconciliação.');
        }
        $this->repositorio->decidirDocumento($documentoId, function (array $atual): ?array {
            if ((string) $atual['situacao'] === 'desconhecido') {
                return null;
            }
            if (!in_array((string) $atual['situacao'], ['transmitindo', 'processando'], true)) {
                throw new FiscalException('timeout_indevido', 'Só há timeout enquanto a nota está em transmissão ou processamento.');
            }
            $novo = $this->reconciliacao->marcarDesconhecido($atual);
            return [
                'situacao' => (string) $novo['situacao'],
                'status' => isset($atual['status_provedor']) ? (string) $atual['status_provedor'] : null,
                'protocolo' => isset($atual['protocolo']) ? (string) $atual['protocolo'] : null,
                'chave' => isset($atual['chave_acesso']) ? (string) $atual['chave_acesso'] : null,
            ];
        });
        $atualizado = $this->repositorio->documentoPorId($documentoId);
        if ($atualizado === null) {
            throw new FiscalException('documento_ausente', 'Documento fiscal não encontrado para reconciliação.');
        }
        $this->outbox->enfileirarConsulta(
            (int) $atualizado['integracao_id'],
            $documentoId,
            (string) $atualizado['referencia'],
            (string) $atualizado['tipo'],
            $quando
        );
        return $atualizado;
    }

    public function consultarPendentes(string $trabalhador, \DateTimeImmutable $agora): int
    {
        $texto = $agora->format('Y-m-d H:i:s');
        $lease = $agora->modify('+30 seconds')->format('Y-m-d H:i:s');
        $job = $this->outbox->reivindicar($trabalhador, $texto, $lease, 'consulta');
        if ($job === null) {
            return 0;
        }
        $payload = is_array($job['payload'] ?? null) ? $job['payload'] : [];
        $documento = $this->repositorio->documentoPorId((int) ($payload['documento_id'] ?? 0));
        if ($documento === null || (string) $documento['referencia'] !== (string) ($payload['referencia'] ?? '')) {
            $this->outbox->concluir((int) $job['id'], $texto);
            return 1;
        }
        try {
            $resposta = $this->consultar($documento);
        } catch (FiscalException $e) {
            if ($e->codigo === 'nao_encontrado'
                && (string) $documento['situacao'] === 'desconhecido'
                && (int) $job['tentativas'] >= self::CONSULTAS_404_PARA_REENVIO
                && $this->voltarParaFila($documento, $texto)) {
                $this->outbox->concluir((int) $job['id'], $texto);
                return 1;
            }
            $this->outbox->reagendar((int) $job['id'], $this->proxima($job, $agora), $e->codigo, $texto);
            return 1;
        }
        $this->aplicar($documento, $resposta, $texto);
        $depois = $this->repositorio->documentoPorId((int) $documento['id']);
        if ($depois !== null && in_array((string) $depois['situacao'], self::EM_ABERTO, true)) {
            // Ainda sem desfecho: consulta de novo mais tarde em vez de largar a nota.
            $this->outbox->reagendar((int) $job['id'], $this->proxima($job, $agora), 'ainda_' . (string) $depois['situacao'], $texto, self::LIMITE_ACOMPANHAMENTO);
            return 1;
        }
        $this->outbox->concluir((int) $job['id'], $texto);
        return 1;
    }

    /**
     * Consulta a nota na Focus agora, fora da fila (botão da tela). Aplica o mesmo desfecho
     * da consulta agendada e devolve o que a Focus disse, inclusive os erros da prefeitura.
     *
     * @return array{situacao:string,status:string,resumo:array<string,mixed>}
     */
    public function consultarAgora(int $documentoId, \DateTimeImmutable $agora): array
    {
        $documento = $this->repositorio->documentoPorId($documentoId);
        if ($documento === null) {
            throw new FiscalException('documento_ausente', 'Documento fiscal não encontrado.');
        }
        $resposta = $this->consultar($documento);
        $this->aplicar($documento, $resposta, $agora->format('Y-m-d H:i:s'));
        $depois = $this->repositorio->documentoPorId($documentoId) ?? $documento;
        return [
            'situacao' => (string) $depois['situacao'],
            'status' => (string) ($resposta['status'] ?? ''),
            'resumo' => self::resumo($resposta),
        ];
    }

    /**
     * O que vale guardar da resposta: número, links e os erros da autorização.
     *
     * @param array<string,mixed> $resposta
     * @return array<string,mixed>
     */
    public static function resumo(array $resposta): array
    {
        $saida = [];
        foreach (['numero', 'codigo_verificacao', 'url', 'url_danfse', 'mensagem_sefaz', 'mensagem'] as $campo) {
            if (isset($resposta[$campo]) && is_scalar($resposta[$campo]) && (string) $resposta[$campo] !== '') {
                $saida[$campo] = mb_substr((string) $resposta[$campo], 0, 500);
            }
        }
        if (isset($resposta['erros']) && is_array($resposta['erros'])) {
            $erros = [];
            foreach (array_slice($resposta['erros'], 0, 10) as $erro) {
                if (!is_array($erro)) {
                    continue;
                }
                $erros[] = [
                    'codigo' => mb_substr((string) ($erro['codigo'] ?? ''), 0, 40),
                    'mensagem' => mb_substr((string) ($erro['mensagem'] ?? ''), 0, 500),
                    'correcao' => mb_substr((string) ($erro['correcao'] ?? ''), 0, 500),
                ];
            }
            if ($erros !== []) {
                $saida['erros'] = $erros;
            }
        }
        return $saida;
    }

    /** @param array<string,mixed> $documento @param array<string,mixed> $resposta */
    private function aplicar(array $documento, array $resposta, string $texto): void
    {
        $resumo = self::resumo($resposta);
        $status = (string) ($resposta['status'] ?? '');
        $this->repositorio->decidirDocumento((int) $documento['id'], function (array $atual) use ($status, $texto, $resumo): ?array {
            try {
                $destino = $this->maquina->aplicarStatusProvedor((string) $atual['situacao'], $status);
            } catch (FiscalException) {
                return null;
            }
            if ($destino === (string) $atual['situacao'] && in_array($destino, ['autorizado', 'cancelado'], true)) {
                return null;
            }
            $this->repositorio->registrarEventoDocumento(
                (int) $atual['id'],
                'consulta',
                $destino,
                null,
                ['ref' => (string) $atual['referencia'], 'status' => $status] + $resumo,
                $texto
            );
            return [
                'situacao' => $destino,
                'status' => $status,
                'protocolo' => isset($atual['protocolo']) ? (string) $atual['protocolo'] : null,
                'chave' => isset($atual['chave_acesso']) ? (string) $atual['chave_acesso'] : null,
            ];
        });
    }

    /** @param array<string,mixed> $job */
    private function proxima(array $job, \DateTimeImmutable $agora): string
    {
        $espera = min(3600, 30 * (2 ** min(7, max(0, (int) $job['tentativas'] - 1))));
        return $agora->modify('+' . $espera . ' seconds')->format('Y-m-d H:i:s');
    }

    /**
     * A Focus respondeu 404 de novo: o POST nunca chegou. Volta para a fila com a MESMA referência,
     * então um envio que tenha chegado depois é recusado pela Focus em vez de duplicar a nota.
     *
     * @param array<string,mixed> $documento
     */
    private function voltarParaFila(array $documento, string $texto): bool
    {
        $voltou = false;
        $this->repositorio->decidirDocumento((int) $documento['id'], function (array $atual) use ($texto, &$voltou): ?array {
            if ((string) $atual['situacao'] !== 'desconhecido') {
                return null;
            }
            $destino = $this->maquina->transitar('desconhecido', 'na_fila');
            $this->repositorio->registrarEventoDocumento(
                (int) $atual['id'],
                'consulta',
                $destino,
                null,
                ['ref' => (string) $atual['referencia'], 'status' => 'nao_encontrado_reenvio'],
                $texto
            );
            $voltou = true;
            return [
                'situacao' => $destino,
                'status' => 'nao_encontrado',
                'protocolo' => isset($atual['protocolo']) ? (string) $atual['protocolo'] : null,
                'chave' => isset($atual['chave_acesso']) ? (string) $atual['chave_acesso'] : null,
            ];
        });
        if (!$voltou) {
            return false;
        }
        $this->outbox->enfileirarEmissao(
            (int) $documento['integracao_id'],
            (int) $documento['id'],
            (string) $documento['referencia'],
            (string) $documento['tipo'],
            $texto
        );
        return true;
    }

    /**
     * @param array<string,mixed> $documento
     * @return array<string,mixed>
     */
    private function consultar(array $documento): array
    {
        $pacote = $this->repositorio->credencial((int) $documento['integracao_id'], 'token');
        if ($pacote === null) {
            throw new FiscalException('token_ausente', 'A consulta fiscal não tem token no cofre.');
        }
        $aad = CofreFiscal::aad($this->tenantRef, (int) $documento['integracao_id'], (string) $documento['ambiente'], 'token');
        $token = $this->cofre->decifrar($pacote, $aad);
        return $this->cliente->consultarDocumento(
            $token,
            AmbienteFiscal::deTexto((string) $documento['ambiente']),
            TipoDocumentoFiscal::deTexto((string) $documento['tipo']),
            (string) $documento['referencia']
        );
    }
}
