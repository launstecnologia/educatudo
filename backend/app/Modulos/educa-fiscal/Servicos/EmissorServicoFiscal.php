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
 * Emite e cancela NFS-e na referência já gravada. Não cria outra referência.
 */
final class EmissorServicoFiscal
{
    public function __construct(
        private readonly WebhookFiscalRepositorio $repositorio,
        private readonly OutboxArmazenamentoInterface $outbox,
        private readonly ClienteFocus $cliente,
        private readonly CofreFiscal $cofre,
        private readonly string $tenantRef,
        private readonly MaquinaEstadoFiscal $maquina = new MaquinaEstadoFiscal()
    ) {
    }

    public function emitirUma(string $trabalhador, \DateTimeImmutable $agora): int
    {
        $texto = $agora->format('Y-m-d H:i:s');
        $lease = $agora->modify('+30 seconds')->format('Y-m-d H:i:s');
        $job = $this->outbox->reivindicar($trabalhador, $texto, $lease, 'intencao_registrada', ['nfse', 'nfsen']);
        if ($job === null) {
            return 0;
        }
        $payload = is_array($job['payload'] ?? null) ? $job['payload'] : [];
        $documento = $this->repositorio->documentoPorId((int) ($payload['documento_id'] ?? 0));
        if ($documento === null || (string) $documento['referencia'] !== (string) ($payload['referencia'] ?? '')) {
            $this->outbox->concluir((int) $job['id'], $texto);
            return 1;
        }
        if ((string) $documento['situacao'] !== 'na_fila') {
            if (in_array((string) $documento['situacao'], ['transmitindo', 'processando', 'desconhecido', 'cancelamento_pendente'], true)) {
                $this->outbox->enfileirarConsulta(
                    (int) $documento['integracao_id'],
                    (int) $documento['id'],
                    (string) $documento['referencia'],
                    (string) $documento['tipo'],
                    $texto
                );
            }
            $this->outbox->concluir((int) $job['id'], $texto);
            return 1;
        }
        $contexto = $this->repositorio->contextoNfse((int) $documento['integracao_id']);
        if ($contexto === null) {
            $this->reagendar($job, $agora, 'cenario_ausente');
            return 1;
        }
        try {
            $cenario = CenarioNfse::conferir(
                $contexto['cenario'],
                $contexto['habilita_nfse'],
                $contexto['habilita_nfsen_producao'],
                $contexto['regime'],
                $agora
            );
            $tipo = CenarioNfse::tipo($cenario);
            if ($tipo->value !== (string) $documento['tipo']) {
                throw new FiscalException('cenario_incoerente', 'O tipo do documento não é o endpoint desse cenário.');
            }
            $snapshot = is_array($documento['snapshot'] ?? null) ? $documento['snapshot'] : [];
            $corpo = self::corpoDe($tipo->value, $snapshot);
        } catch (FiscalException $e) {
            $this->encerrarSemEnvio((int) $documento['id'], $e);
            $this->outbox->concluir((int) $job['id'], $texto);
            return 1;
        }
        $this->transitar((int) $documento['id'], 'na_fila', 'transmitindo', null);
        try {
            $resposta = $this->enviar($documento, $tipo, $corpo);
        } catch (FiscalException $e) {
            $this->depoisDaFalha((int) $documento['id'], (string) $documento['referencia'], (string) $documento['tipo'], (int) $documento['integracao_id'], $e, $texto);
            $this->outbox->concluir((int) $job['id'], $texto);
            return 1;
        }
        $this->transitar((int) $documento['id'], 'transmitindo', 'processando', $resposta);
        // O webhook é o caminho rápido; a consulta garante o fechamento se ele não chegar.
        $this->outbox->enfileirarConsulta(
            (int) $documento['integracao_id'],
            (int) $documento['id'],
            (string) $documento['referencia'],
            $tipo->value,
            $agora->modify('+' . ReconciliadorDocumentosFiscal::PRIMEIRA_CONSULTA_SEGUNDOS . ' seconds')->format('Y-m-d H:i:s')
        );
        $this->outbox->concluir((int) $job['id'], $texto);
        return 1;
    }

    public function cancelar(int $documentoId, ?string $justificativa, \DateTimeImmutable $agora): void
    {
        $documento = $this->repositorio->documentoPorId($documentoId);
        if ($documento === null) {
            throw new FiscalException('documento_ausente', 'Documento fiscal não encontrado.');
        }
        $tipo = TipoDocumentoFiscal::deTexto((string) $documento['tipo']);
        if (!in_array($tipo, [TipoDocumentoFiscal::Nfse, TipoDocumentoFiscal::Nfsen], true)) {
            throw new FiscalException('cancelamento_nao_habilitado', 'Nesta fase só há cancelamento de NFS-e.');
        }
        $texto = $this->justificativa($tipo, $justificativa);
        if ((string) $documento['situacao'] !== 'autorizado') {
            throw new FiscalException('cancelamento_indevido', 'Só nota autorizada entra em cancelamento.');
        }
        $this->transitar($documentoId, 'autorizado', 'cancelamento_pendente', null);
        try {
            $resposta = $this->cliente->cancelarServico(
                $this->token($documento),
                AmbienteFiscal::deTexto((string) $documento['ambiente']),
                $tipo,
                (string) $documento['referencia'],
                $texto
            );
        } catch (FiscalException $e) {
            $this->depoisDaFalha($documentoId, (string) $documento['referencia'], $tipo->value, (int) $documento['integracao_id'], $e, $agora->format('Y-m-d H:i:s'));
            return;
        }
        $status = (string) ($resposta['status'] ?? '');
        $destino = $status === 'erro_cancelamento' ? 'autorizado' : 'cancelado';
        if ($status !== 'cancelado' && $status !== 'erro_cancelamento') {
            $this->outbox->enfileirarConsulta((int) $documento['integracao_id'], $documentoId, (string) $documento['referencia'], $tipo->value, $agora->format('Y-m-d H:i:s'));
            return;
        }
        $this->transitar($documentoId, 'cancelamento_pendente', $destino, $resposta);
    }

    /** @param array<string,mixed> $documento @param array<string,mixed> $corpo @return array<string,mixed> */
    private function enviar(array $documento, TipoDocumentoFiscal $tipo, array $corpo): array
    {
        return $this->cliente->emitirServico(
            $this->token($documento),
            AmbienteFiscal::deTexto((string) $documento['ambiente']),
            $tipo,
            (string) $documento['referencia'],
            $corpo
        );
    }

    /** @param array<string,mixed> $documento */
    private function token(array $documento): string
    {
        $pacote = $this->repositorio->credencial((int) $documento['integracao_id'], 'token');
        if ($pacote === null) {
            throw new FiscalException('token_ausente', 'A emissão não tem token no cofre.');
        }
        $aad = CofreFiscal::aad($this->tenantRef, (int) $documento['integracao_id'], (string) $documento['ambiente'], 'token');
        return $this->cofre->decifrar($pacote, $aad);
    }

    /** @param array<string,mixed>|null $resposta */
    private function transitar(int $documentoId, string $esperada, string $destino, ?array $resposta): void
    {
        $this->repositorio->decidirDocumento($documentoId, function (array $atual) use ($esperada, $destino, $resposta): ?array {
            if ((string) $atual['situacao'] !== $esperada) {
                return null;
            }
            $situacao = $this->maquina->transitar($esperada, $destino);
            $this->repositorio->registrarEventoDocumento(
                (int) $atual['id'],
                'emissao',
                $situacao,
                null,
                [
                    'ref' => (string) $atual['referencia'],
                    'caminho_xml' => ArquivoNfse::caminhoXml($resposta['caminho_xml_nota_fiscal'] ?? null),
                ] + (isset($resposta['mensagem']) ? ['mensagem' => mb_substr((string) $resposta['mensagem'], 0, 500)] : []),
                date('Y-m-d H:i:s')
            );
            return [
                'situacao' => $situacao,
                'status' => isset($resposta['status']) ? (string) $resposta['status'] : (isset($atual['status_provedor']) ? (string) $atual['status_provedor'] : null),
                'protocolo' => isset($atual['protocolo']) ? (string) $atual['protocolo'] : null,
                'chave' => isset($atual['chave_acesso']) ? (string) $atual['chave_acesso'] : null,
            ];
        });
    }

    private function encerrarSemEnvio(int $documentoId, FiscalException $e): void
    {
        $this->transitar($documentoId, 'na_fila', 'transmitindo', null);
        $this->transitar($documentoId, 'transmitindo', 'rejeitado', ['status' => $e->codigo, 'mensagem' => $e->getMessage()]);
    }

    private function depoisDaFalha(int $documentoId, string $referencia, string $tipo, int $integracaoId, FiscalException $e, string $quando): void
    {
        if ($e->codigo === 'rejeitado_provedor' && !str_contains($e->getMessage(), 'já autorizada')) {
            $this->transitar($documentoId, 'transmitindo', 'rejeitado', ['status' => 'erro_autorizacao', 'mensagem' => $e->getMessage()]);
            $this->transitar($documentoId, 'cancelamento_pendente', 'autorizado', ['status' => 'erro_cancelamento']);
            return;
        }
        $this->transitar($documentoId, 'transmitindo', 'desconhecido', ['status' => $e->codigo]);
        $this->outbox->enfileirarConsulta($integracaoId, $documentoId, $referencia, $tipo, $quando);
    }

    /** @param array<string,mixed> $job */
    private function reagendar(array $job, \DateTimeImmutable $agora, string $erro): void
    {
        $proxima = $agora->modify('+1 day')->format('Y-m-d H:i:s');
        $this->outbox->reagendar((int) $job['id'], $proxima, $erro, $agora->format('Y-m-d H:i:s'), 99);
    }

    private function justificativa(TipoDocumentoFiscal $tipo, ?string $justificativa): ?string
    {
        $texto = trim((string) $justificativa);
        if ($tipo === TipoDocumentoFiscal::Nfse && ($texto === '' || strlen($texto) < 15 || strlen($texto) > 255)) {
            throw new FiscalException('justificativa_invalida', 'A justificativa do cancelamento municipal tem de 15 a 255 caracteres.');
        }
        if ($texto === '') {
            return null;
        }
        if (strlen($texto) < 15 || strlen($texto) > 255) {
            throw new FiscalException('justificativa_invalida', 'A justificativa do cancelamento tem de 15 a 255 caracteres.');
        }
        return $texto;
    }

    /**
     * Corpo JSON enviado à Focus para um snapshot. Fonte única: a emissão e a tela de nota de teste usam esta função.
     *
     * @param array<string,mixed> $snapshot
     * @return array<string,mixed>
     */
    public static function corpoDe(string $tipo, array $snapshot): array
    {
        return $tipo === TipoDocumentoFiscal::Nfse->value
            ? CorpoNfseMunicipal::montar($snapshot)
            : CorpoNfseNacional::montar($snapshot);
    }
}
