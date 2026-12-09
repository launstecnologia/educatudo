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
 * Emite NF-e de pedido do EducaShop na referência já gravada. Não emite NFC-e.
 */
final class EmissorNfeFiscal
{
    public function __construct(
        private readonly WebhookFiscalRepositorio $repositorio,
        private readonly OutboxArmazenamentoInterface $outbox,
        private readonly IntencaoFiscalService $intencoes,
        private readonly ClienteFocus $cliente,
        private readonly CofreFiscal $cofre,
        private readonly string $tenantRef,
        private readonly MaquinaEstadoFiscal $maquina = new MaquinaEstadoFiscal()
    ) {
    }

    /** @param array<string,mixed> $pedido @return array<string,mixed> */
    public function enfileirar(array $pedido, string $referencia, int $empresaId, int $integracaoId, string $ambiente, \DateTimeImmutable $agora): array
    {
        $corpo = CorpoNfe::montar($pedido, $ambiente);
        $pedidoId = (int) ($pedido['pedido_id'] ?? 0);
        if ($pedidoId <= 0) {
            throw new FiscalException('pedido_invalido', 'O pedido do EducaShop é obrigatório.');
        }
        $chave = ((int) $corpo['finalidade_emissao'] === 4 ? 'shop:devolucao:' : 'shop:pedido:') . $pedidoId;
        return $this->intencoes->registrar([
            'empresa_id' => $empresaId,
            'integracao_id' => $integracaoId,
            'ambiente' => $ambiente,
            'tipo' => TipoDocumentoFiscal::Nfe->value,
            'referencia' => $referencia,
            'chave_negocio' => $chave,
            'competencia' => substr((string) $corpo['data_emissao'], 0, 7),
            'total' => (string) $corpo['valor_total'],
            'base_tributavel' => (string) $corpo['valor_produtos'],
            'snapshot' => $corpo,
            'aluno_id' => $pedido['aluno_id'] ?? null,
            'agora' => $agora->format('Y-m-d H:i:s'),
        ]);
    }

    public function emitirUma(string $trabalhador, \DateTimeImmutable $agora): int
    {
        $texto = $agora->format('Y-m-d H:i:s');
        $lease = $agora->modify('+30 seconds')->format('Y-m-d H:i:s');
        $job = $this->outbox->reivindicar($trabalhador, $texto, $lease, 'intencao_registrada', ['nfe']);
        if ($job === null) {
            return 0;
        }
        $payload = is_array($job['payload'] ?? null) ? $job['payload'] : [];
        $documento = $this->repositorio->documentoPorId((int) ($payload['documento_id'] ?? 0));
        if ($documento === null || (string) $documento['tipo'] !== 'nfe' || (string) $documento['referencia'] !== (string) ($payload['referencia'] ?? '') || (string) $documento['situacao'] !== 'na_fila') {
            $this->outbox->concluir((int) $job['id'], $texto);
            return 1;
        }
        $snapshot = is_array($documento['snapshot'] ?? null) ? $documento['snapshot'] : [];
        try {
            CorpoNfe::conferir($snapshot);
        } catch (FiscalException) {
            $this->transitar((int) $documento['id'], 'na_fila', 'transmitindo', null);
            $this->transitar((int) $documento['id'], 'transmitindo', 'rejeitado', ['status' => 'corpo_invalido']);
            $this->outbox->concluir((int) $job['id'], $texto);
            return 1;
        }
        $this->transitar((int) $documento['id'], 'na_fila', 'transmitindo', null);
        try {
            $resposta = $this->cliente->emitirNfe(
                $this->token($documento),
                AmbienteFiscal::deTexto((string) $documento['ambiente']),
                (string) $documento['referencia'],
                $snapshot
            );
        } catch (FiscalException $e) {
            $this->depoisDaFalha($documento, $e, $texto);
            $this->outbox->concluir((int) $job['id'], $texto);
            return 1;
        }
        $status = (string) ($resposta['status'] ?? '');
        $destino = (int) ($resposta['_http'] ?? 0) === 201 && $status === 'autorizado' ? 'autorizado' : 'processando';
        unset($resposta['_http']);
        $this->transitar((int) $documento['id'], 'transmitindo', $destino, $resposta);
        if ($destino === 'processando') {
            $this->outbox->enfileirarConsulta((int) $documento['integracao_id'], (int) $documento['id'], (string) $documento['referencia'], 'nfe', $texto);
        }
        $this->outbox->concluir((int) $job['id'], $texto);
        return 1;
    }

    /** @param array<string,mixed> $original @param array<string,mixed> $pedido @return array<string,mixed> */
    public function devolver(array $original, array $pedido, string $referencia, \DateTimeImmutable $agora): array
    {
        if ((string) ($original['tipo'] ?? '') !== 'nfe' || (string) ($original['situacao'] ?? '') !== 'autorizado') {
            throw new FiscalException('devolucao_indevida', 'A devolução referencia uma NF-e autorizada e não a cancela.');
        }
        $pedido['finalidade_emissao'] = 4;
        $pedido['tipo_documento'] = 0;
        $pedido['chave_nfe_original'] = (string) ($original['chave_acesso'] ?? '');
        if (preg_match('/^shop:pedido:(\d+)$/', (string) ($original['chave_negocio'] ?? ''), $achado)) {
            $pedido['pedido_id'] = (int) $achado[1];
        }
        return $this->enfileirar(
            $pedido,
            $referencia,
            (int) $original['empresa_id'],
            (int) $original['integracao_id'],
            (string) $original['ambiente'],
            $agora
        );
    }

    public function cancelar(int $documentoId, string $justificativa, \DateTimeImmutable $agora): void
    {
        $texto = trim($justificativa);
        if (strlen($texto) < 15 || strlen($texto) > 255) {
            throw new FiscalException('justificativa_invalida', 'A justificativa do cancelamento da NF-e tem de 15 a 255 caracteres.');
        }
        $documento = $this->exigirAutorizada($documentoId);
        $this->transitar($documentoId, 'autorizado', 'cancelamento_pendente', null);
        try {
            $resposta = $this->cliente->cancelarNfe($this->token($documento), AmbienteFiscal::deTexto((string) $documento['ambiente']), (string) $documento['referencia'], $texto);
        } catch (FiscalException $e) {
            $this->depoisDaFalha($documento, $e, $agora->format('Y-m-d H:i:s'));
            return;
        }
        $status = (string) ($resposta['status'] ?? '');
        if ($status === 'cancelado') {
            $this->transitar($documentoId, 'cancelamento_pendente', 'cancelado', $resposta);
            return;
        }
        $this->transitar($documentoId, 'cancelamento_pendente', 'autorizado', ['status' => 'erro_cancelamento']);
        $this->outbox->enfileirarConsulta((int) $documento['integracao_id'], $documentoId, (string) $documento['referencia'], 'nfe', $agora->format('Y-m-d H:i:s'));
    }

    public function corrigir(int $documentoId, string $correcao, \DateTimeImmutable $agora): void
    {
        $texto = trim($correcao);
        if (strlen($texto) < 15 || strlen($texto) > 1000) {
            throw new FiscalException('correcao_invalida', 'A carta de correção tem de 15 a 1000 caracteres.');
        }
        $documento = $this->exigirAutorizada($documentoId);
        if ($this->repositorio->contarEventos($documentoId, 'carta_correcao') >= 20) {
            throw new FiscalException('carta_excedida', 'A NF-e já tem 20 cartas de correção.');
        }
        $resposta = $this->cliente->corrigirNfe($this->token($documento), AmbienteFiscal::deTexto((string) $documento['ambiente']), (string) $documento['referencia'], $texto);
        if ((string) ($resposta['status'] ?? '') !== 'autorizado') {
            throw new FiscalException('correcao_recusada', 'A carta de correção não foi autorizada.');
        }
        $this->repositorio->registrarEventoDocumento($documentoId, 'carta_correcao', 'autorizado', null, [
            'caminho_xml' => ArquivoNfse::caminhoXml($resposta['caminho_xml_carta_correcao'] ?? null),
        ], $agora->format('Y-m-d H:i:s'));
    }

    /** @param array<string,mixed> $faixa */
    public function inutilizar(array $faixa, string $ambiente, string $token): array
    {
        $cnpj = strtoupper((string) ($faixa['cnpj'] ?? ''));
        $serie = (string) ($faixa['serie'] ?? '');
        $inicio = $faixa['numero_inicial'] ?? null;
        $fim = $faixa['numero_final'] ?? null;
        $justificativa = trim((string) ($faixa['justificativa'] ?? ''));
        if (!preg_match('/^[A-Z0-9]{12}[0-9]{2}$/', $cnpj) || !preg_match('/^\d+$/', $serie) || !is_int($inicio) || !is_int($fim) || $inicio < 1 || $fim < $inicio || strlen($justificativa) < 15) {
            throw new FiscalException('inutilizacao_invalida', 'A inutilização precisa de CNPJ, série, faixa e justificativa de 15 caracteres.');
        }
        $resposta = $this->cliente->inutilizarNfe($token, AmbienteFiscal::deTexto($ambiente), [
            'cnpj' => $cnpj,
            'serie' => $serie,
            'numero_inicial' => $inicio,
            'numero_final' => $fim,
            'justificativa' => $justificativa,
        ]);
        if ((string) ($resposta['status'] ?? '') !== 'autorizado') {
            throw new FiscalException('inutilizacao_recusada', 'A inutilização não foi autorizada.');
        }
        return $resposta;
    }

    /** @return array<string,mixed> */
    private function exigirAutorizada(int $documentoId): array
    {
        $documento = $this->repositorio->documentoPorId($documentoId);
        if ($documento === null || (string) $documento['tipo'] !== 'nfe' || (string) $documento['situacao'] !== 'autorizado') {
            throw new FiscalException('nota_nao_autorizada', 'A operação exige uma NF-e autorizada.');
        }
        return $documento;
    }

    /** @param array<string,mixed> $documento */
    private function token(array $documento): string
    {
        $pacote = $this->repositorio->credencial((int) $documento['integracao_id'], 'token');
        if ($pacote === null) {
            throw new FiscalException('token_ausente', 'A NF-e não tem token no cofre.');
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
            $chave = isset($resposta['chave_nfe']) ? $this->chave((string) $resposta['chave_nfe']) : (isset($atual['chave_acesso']) ? (string) $atual['chave_acesso'] : null);
            $this->repositorio->registrarEventoDocumento((int) $atual['id'], 'emissao', $situacao, null, [
                'ref' => (string) $atual['referencia'],
                'caminho_xml' => ArquivoNfse::caminhoXml($resposta['caminho_xml_nota_fiscal'] ?? null),
            ], date('Y-m-d H:i:s'));
            return [
                'situacao' => $situacao,
                'status' => isset($resposta['status']) ? (string) $resposta['status'] : (isset($atual['status_provedor']) ? (string) $atual['status_provedor'] : null),
                'protocolo' => isset($atual['protocolo']) ? (string) $atual['protocolo'] : null,
                'chave' => $chave,
            ];
        });
    }

    /** @param array<string,mixed> $documento */
    private function depoisDaFalha(array $documento, FiscalException $e, string $quando): void
    {
        $id = (int) $documento['id'];
        if ($e->codigo === 'rejeitado_provedor' && !str_contains($e->getMessage(), 'já autorizada')) {
            $this->transitar($id, 'transmitindo', 'rejeitado', ['status' => 'erro_autorizacao']);
            $this->transitar($id, 'cancelamento_pendente', 'autorizado', ['status' => 'erro_cancelamento']);
            return;
        }
        $this->transitar($id, 'transmitindo', 'desconhecido', ['status' => $e->codigo]);
        $this->outbox->enfileirarConsulta((int) $documento['integracao_id'], $id, (string) $documento['referencia'], 'nfe', $quando);
    }

    private function chave(string $chave): ?string
    {
        if (preg_match('/^(?:NFe)?(\d{44})$/', $chave, $achado)) {
            return $achado[1];
        }
        return null;
    }
}
