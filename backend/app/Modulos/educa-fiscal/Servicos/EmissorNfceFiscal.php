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
 * Emite a NFC-e do PDV na referência já gravada. O CSC fica no cofre.
 */
final class EmissorNfceFiscal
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

    /**
     * @param array<string,mixed> $venda
     * @param array{ufs:list<string>,vinculo_software_house:bool} $homologacao
     * @return array<string,mixed>
     */
    public function enfileirar(array $venda, array $homologacao, string $referencia, int $empresaId, int $integracaoId, string $ambiente, \DateTimeImmutable $agora): array
    {
        $corpo = CorpoNfce::montar($venda, $homologacao);
        $vendaId = (int) ($venda['venda_id'] ?? 0);
        if ($vendaId <= 0) {
            throw new FiscalException('venda_invalida', 'A venda do PDV é obrigatória.');
        }
        $total = '0.00';
        foreach ($corpo['formas_pagamento'] as $forma) {
            $total = DinheiroFiscal::somar($total, (string) $forma['valor_pagamento']);
        }
        return $this->intencoes->registrar([
            'empresa_id' => $empresaId,
            'integracao_id' => $integracaoId,
            'ambiente' => $ambiente,
            'tipo' => TipoDocumentoFiscal::Nfce->value,
            'referencia' => $referencia,
            'chave_negocio' => 'pdv:' . $vendaId,
            'competencia' => substr((string) $corpo['data_emissao'], 0, 7),
            'total' => $total,
            'base_tributavel' => $total,
            'snapshot' => $corpo,
            'aluno_id' => $venda['aluno_id'] ?? null,
            'agora' => $agora->format('Y-m-d H:i:s'),
        ]);
    }

    public function emitirUma(string $trabalhador, \DateTimeImmutable $agora): int
    {
        $texto = $agora->format('Y-m-d H:i:s');
        $lease = $agora->modify('+30 seconds')->format('Y-m-d H:i:s');
        $job = $this->outbox->reivindicar($trabalhador, $texto, $lease, 'intencao_registrada', ['nfce']);
        if ($job === null) {
            return 0;
        }
        $payload = is_array($job['payload'] ?? null) ? $job['payload'] : [];
        $documento = $this->repositorio->documentoPorId((int) ($payload['documento_id'] ?? 0));
        if ($documento === null || (string) $documento['tipo'] !== 'nfce' || (string) $documento['referencia'] !== (string) ($payload['referencia'] ?? '') || (string) $documento['situacao'] !== 'na_fila') {
            $this->outbox->concluir((int) $job['id'], $texto);
            return 1;
        }
        $snapshot = is_array($documento['snapshot'] ?? null) ? $documento['snapshot'] : [];
        try {
            CorpoNfce::conferir($snapshot);
            $this->segredo((int) $documento['integracao_id'], (string) $documento['ambiente']);
            $this->token($documento, 'token');
        } catch (FiscalException $e) {
            $this->outbox->reagendar((int) $job['id'], $agora->modify('+1 day')->format('Y-m-d H:i:s'), $e->codigo, $texto, 99);
            return 1;
        }
        $offline = isset($snapshot['numero'], $snapshot['serie'], $snapshot['codigo_unico']);
        $this->transitar((int) $documento['id'], 'na_fila', 'transmitindo', null, $texto);
        try {
            $resposta = $this->cliente->emitirNfce(
                $this->token($documento, 'token'),
                AmbienteFiscal::deTexto((string) $documento['ambiente']),
                (string) $documento['referencia'],
                $snapshot,
                $offline
            );
        } catch (FiscalException $e) {
            $this->depoisDaFalha($documento, $e, $texto);
            $this->outbox->concluir((int) $job['id'], $texto);
            return 1;
        }
        $status = (string) ($resposta['status'] ?? '');
        unset($resposta['_http'], $resposta['qrcode_url'], $resposta['url_consulta_nf']);
        if ($status === 'erro_autorizacao') {
            $this->transitar((int) $documento['id'], 'transmitindo', 'rejeitado', $resposta, $texto);
            $this->outbox->concluir((int) $job['id'], $texto);
            return 1;
        }
        $destino = $status === 'autorizado' ? 'autorizado' : 'processando';
        $this->transitar((int) $documento['id'], 'transmitindo', $destino, $resposta, $texto);
        if ($destino === 'processando') {
            $this->outbox->enfileirarConsulta((int) $documento['integracao_id'], (int) $documento['id'], (string) $documento['referencia'], 'nfce', $texto);
        }
        $this->outbox->concluir((int) $job['id'], $texto);
        return 1;
    }

    public function cancelar(int $documentoId, string $justificativa, \DateTimeImmutable $agora): void
    {
        $texto = trim($justificativa);
        if (mb_strlen($texto) < 15 || mb_strlen($texto) > 255) {
            throw new FiscalException('justificativa_invalida', 'A justificativa do cancelamento da NFC-e tem de 15 a 255 caracteres.');
        }
        $documento = $this->repositorio->documentoPorId($documentoId);
        if ($documento === null || (string) $documento['tipo'] !== 'nfce' || (string) $documento['situacao'] !== 'autorizado') {
            throw new FiscalException('nota_nao_autorizada', 'O cancelamento exige uma NFC-e autorizada.');
        }
        $emissao = $this->repositorio->ocorridoEm($documentoId, 'emissao', 'autorizado');
        if ($emissao === null) {
            throw new FiscalException('prazo_desconhecido', 'Não há horário de autorização para o prazo de 30 minutos.');
        }
        if ($agora > new \DateTimeImmutable($emissao) && $agora->getTimestamp() - (new \DateTimeImmutable($emissao))->getTimestamp() > 1800) {
            throw new FiscalException('prazo_cancelamento', 'A NFC-e só cancela em até 30 minutos.');
        }
        $quando = $agora->format('Y-m-d H:i:s');
        if (!$this->transitar($documentoId, 'autorizado', 'cancelamento_pendente', null, $quando)) {
            throw new FiscalException('nota_nao_autorizada', 'O cancelamento exige uma NFC-e autorizada.');
        }
        try {
            $resposta = $this->cliente->cancelarNfce($this->token($documento, 'token'), AmbienteFiscal::deTexto((string) $documento['ambiente']), (string) $documento['referencia'], $texto);
        } catch (FiscalException $e) {
            $this->depoisDaFalha($documento, $e, $quando);
            return;
        }
        if ((string) ($resposta['status'] ?? '') === 'cancelado') {
            $this->transitar($documentoId, 'cancelamento_pendente', 'cancelado', $resposta, $quando);
            return;
        }
        $this->transitar($documentoId, 'cancelamento_pendente', 'autorizado', ['status' => 'erro_cancelamento'], $quando, 'cancelamento');
        $this->outbox->enfileirarConsulta((int) $documento['integracao_id'], $documentoId, (string) $documento['referencia'], 'nfce', $quando);
    }

    /** @param array<string,mixed> $faixa @return array<string,mixed> */
    public function inutilizar(array $faixa, string $ambiente, string $token): array
    {
        $cnpj = strtoupper((string) ($faixa['cnpj'] ?? ''));
        $serie = (string) ($faixa['serie'] ?? '');
        $inicio = $faixa['numero_inicial'] ?? null;
        $fim = $faixa['numero_final'] ?? null;
        $justificativa = trim((string) ($faixa['justificativa'] ?? ''));
        if (!preg_match('/^[A-Z0-9]{12}[0-9]{2}$/', $cnpj) || !preg_match('/^\d+$/', $serie) || !is_int($inicio) || !is_int($fim) || $inicio < 1 || $fim < $inicio || mb_strlen($justificativa) < 15) {
            throw new FiscalException('inutilizacao_invalida', 'A inutilização precisa de CNPJ, série, faixa e justificativa de 15 caracteres.');
        }
        $resposta = $this->cliente->inutilizarNfce($token, AmbienteFiscal::deTexto($ambiente), [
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

    private function segredo(int $integracaoId, string $ambiente): void
    {
        $csc = $this->token(['integracao_id' => $integracaoId, 'ambiente' => $ambiente], 'csc');
        $id = $this->token(['integracao_id' => $integracaoId, 'ambiente' => $ambiente], 'csc_id');
        if ($csc === '' || $id === '') {
            throw new FiscalException('csc_ausente', 'A NFC-e precisa do CSC no cofre.');
        }
    }

    /** @param array<string,mixed> $documento */
    private function token(array $documento, string $proposito): string
    {
        $pacote = $this->repositorio->credencial((int) $documento['integracao_id'], $proposito);
        if ($pacote === null) {
            throw new FiscalException('csc_ausente', 'A NFC-e precisa do CSC no cofre.');
        }
        $aad = CofreFiscal::aad($this->tenantRef, (int) $documento['integracao_id'], (string) $documento['ambiente'], $proposito);
        return $this->cofre->decifrar($pacote, $aad);
    }

    /** @param array<string,mixed>|null $resposta */
    private function transitar(int $documentoId, string $esperada, string $destino, ?array $resposta, string $quando, string $tipo = 'emissao'): bool
    {
        $aplicou = false;
        $this->repositorio->decidirDocumento($documentoId, function (array $atual) use ($esperada, $destino, $resposta, $quando, $tipo, &$aplicou): ?array {
            if ((string) $atual['situacao'] !== $esperada) {
                return null;
            }
            $aplicou = true;
            $situacao = $this->maquina->transitar($esperada, $destino);
            $chave = isset($resposta['chave_nfe']) && preg_match('/^(?:NFe)?(\d{44})$/', (string) $resposta['chave_nfe'], $achado) ? $achado[1] : (isset($atual['chave_acesso']) ? (string) $atual['chave_acesso'] : null);
            $this->repositorio->registrarEventoDocumento((int) $atual['id'], $tipo, $situacao, null, [
                'ref' => (string) $atual['referencia'],
                'caminho_xml' => ArquivoNfse::caminhoXml($resposta['caminho_xml_nota_fiscal'] ?? null),
                'contingencia_offline' => ($resposta['contingencia_offline'] ?? false) === true,
                'contingencia_offline_efetivada' => ($resposta['contingencia_offline_efetivada'] ?? false) === true,
            ], $quando);
            return [
                'situacao' => $situacao,
                'status' => isset($resposta['status']) ? (string) $resposta['status'] : (isset($atual['status_provedor']) ? (string) $atual['status_provedor'] : null),
                'protocolo' => isset($atual['protocolo']) ? (string) $atual['protocolo'] : null,
                'chave' => $chave,
            ];
        });
        return $aplicou;
    }

    /** @param array<string,mixed> $documento */
    private function depoisDaFalha(array $documento, FiscalException $e, string $quando): void
    {
        $id = (int) $documento['id'];
        if ($e->codigo === 'rejeitado_provedor') {
            $this->transitar($id, 'transmitindo', 'rejeitado', ['status' => 'erro_autorizacao'], $quando);
            $this->transitar($id, 'cancelamento_pendente', 'autorizado', ['status' => 'erro_cancelamento'], $quando, 'cancelamento');
            return;
        }
        $this->transitar($id, 'transmitindo', 'desconhecido', ['status' => $e->codigo], $quando);
        $this->transitar($id, 'cancelamento_pendente', 'autorizado', ['status' => 'erro_cancelamento'], $quando, 'cancelamento');
        $this->outbox->enfileirarConsulta((int) $documento['integracao_id'], $id, (string) $documento['referencia'], 'nfce', $quando);
    }
}
