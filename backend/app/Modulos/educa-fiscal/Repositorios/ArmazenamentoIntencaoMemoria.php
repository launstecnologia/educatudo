<?php

namespace App\Modulos\EducaFiscal\Repositorios;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * Intenção e outbox no mesmo passo. A segunda gravação da mesma chave devolve o documento existente.
 */
final class ArmazenamentoIntencaoMemoria implements ArmazenamentoIntencaoInterface, OutboxArmazenamentoInterface
{
    /** @var array<int,array<string,mixed>> */
    public array $documentos = [];

    /** @var array<int,array<string,mixed>> */
    public array $outbox = [];

    private int $seqDoc = 1;

    private int $seqOut = 1;

    public function registrar(array $pedido): array
    {
        $existente = $this->buscarPorChave(
            (int) $pedido['integracao_id'],
            (string) $pedido['tipo'],
            (string) $pedido['chave_negocio']
        );
        if ($existente !== null) {
            return $existente;
        }
        foreach ($this->documentos as $doc) {
            if ((int) $doc['integracao_id'] === (int) $pedido['integracao_id']
                && (string) $doc['referencia'] === (string) $pedido['referencia']) {
                throw new FiscalException('referencia_em_uso', 'Referência já vinculada a outro documento.');
            }
        }
        $id = $this->seqDoc++;
        $doc = [
            'id' => $id,
            'empresa_id' => (int) $pedido['empresa_id'],
            'integracao_id' => (int) $pedido['integracao_id'],
            'ambiente' => (string) $pedido['ambiente'],
            'tipo' => (string) $pedido['tipo'],
            'referencia' => (string) $pedido['referencia'],
            'chave_negocio' => (string) $pedido['chave_negocio'],
            'situacao' => 'na_fila',
            'competencia' => (string) $pedido['competencia'],
            'total' => (string) $pedido['total'],
            'base_tributavel' => (string) $pedido['base_tributavel'],
            'snapshot' => $pedido['snapshot'],
            'snapshot_congelado' => 0,
            'aluno_id' => isset($pedido['aluno_id']) ? $pedido['aluno_id'] : null,
        ];
        $this->documentos[$id] = $doc;
        $outId = $this->seqOut++;
        $this->outbox[$outId] = [
            'id' => $outId,
            'integracao_id' => (int) $pedido['integracao_id'],
            'documento_id' => $id,
            'tipo_evento' => 'intencao_registrada',
            'payload' => [
                'documento_id' => $id,
                'referencia' => (string) $pedido['referencia'],
                'tipo' => (string) $pedido['tipo'],
            ],
            'status' => 'pendente',
            'tentativas' => 0,
            'proxima_tentativa_em' => (string) $pedido['agora'],
            'lease_ate' => null,
            'trabalhador' => null,
        ];
        return $doc;
    }

    public function buscar(int $id): ?array
    {
        return $this->documentos[$id] ?? null;
    }

    public function reivindicar(string $trabalhador, string $agora, string $leaseAte, ?string $tipoEvento = null, ?array $tiposDocumento = null): ?array
    {
        foreach ($this->outbox as $id => $job) {
            if ($job['status'] !== 'pendente') {
                continue;
            }
            if ($tipoEvento !== null && (string) $job['tipo_evento'] !== $tipoEvento) {
                continue;
            }
            $tipoDoc = (string) (($job['payload']['tipo'] ?? ''));
            if ($tiposDocumento !== null && !in_array($tipoDoc, $tiposDocumento, true)) {
                continue;
            }
            if ((string) $job['proxima_tentativa_em'] > $agora) {
                continue;
            }
            $job['status'] = 'processando';
            $job['lease_ate'] = $leaseAte;
            $job['trabalhador'] = $trabalhador;
            $job['tentativas'] = (int) $job['tentativas'] + 1;
            $this->outbox[$id] = $job;
            return $job;
        }
        return null;
    }

    public function recuperarExpirados(string $agora): int
    {
        $n = 0;
        foreach ($this->outbox as $id => $job) {
            if ($job['status'] !== 'processando' || $job['lease_ate'] === null || (string) $job['lease_ate'] >= $agora) {
                continue;
            }
            $job['status'] = 'pendente';
            $job['lease_ate'] = null;
            $job['trabalhador'] = null;
            $this->outbox[$id] = $job;
            $n++;
        }
        return $n;
    }

    public function concluir(int $id, string $agora): void
    {
        if (!isset($this->outbox[$id])) {
            return;
        }
        $this->outbox[$id]['status'] = 'concluido';
        $this->outbox[$id]['lease_ate'] = null;
        $this->outbox[$id]['trabalhador'] = null;
    }

    public function reagendar(int $id, string $proxima, string $erro, string $agora, int $limiteTentativas = 8): void
    {
        if (!isset($this->outbox[$id])) {
            return;
        }
        $tentativas = (int) $this->outbox[$id]['tentativas'];
        $this->outbox[$id]['status'] = $tentativas >= $limiteTentativas ? 'falhou' : 'pendente';
        $this->outbox[$id]['proxima_tentativa_em'] = $proxima;
        $this->outbox[$id]['ultimo_erro'] = substr($erro, 0, 255);
        $this->outbox[$id]['lease_ate'] = null;
        $this->outbox[$id]['trabalhador'] = null;
    }

    public function enfileirarConsulta(int $integracaoId, int $documentoId, string $referencia, string $tipo, string $quando): void
    {
        $this->enfileirar('consulta', $integracaoId, $documentoId, $referencia, $tipo, $quando);
    }

    public function enfileirarEmissao(int $integracaoId, int $documentoId, string $referencia, string $tipo, string $quando): void
    {
        $this->enfileirar('intencao_registrada', $integracaoId, $documentoId, $referencia, $tipo, $quando);
    }

    private function enfileirar(string $evento, int $integracaoId, int $documentoId, string $referencia, string $tipo, string $quando): void
    {
        foreach ($this->outbox as $job) {
            if ((int) $job['documento_id'] === $documentoId
                && (string) $job['tipo_evento'] === $evento
                && in_array($job['status'], ['pendente', 'processando'], true)) {
                return;
            }
        }
        $id = $this->seqOut++;
        $this->outbox[$id] = [
            'id' => $id,
            'integracao_id' => $integracaoId,
            'documento_id' => $documentoId,
            'tipo_evento' => $evento,
            'payload' => [
                'documento_id' => $documentoId,
                'referencia' => $referencia,
                'tipo' => $tipo,
            ],
            'status' => 'pendente',
            'tentativas' => 0,
            'proxima_tentativa_em' => $quando,
            'lease_ate' => null,
            'trabalhador' => null,
        ];
    }

    public function buscarPorChave(int $integracaoId, string $tipo, string $chave): ?array
    {
        foreach ($this->documentos as $doc) {
            if ((int) $doc['integracao_id'] === $integracaoId
                && (string) $doc['tipo'] === $tipo
                && (string) $doc['chave_negocio'] === $chave) {
                return $doc;
            }
        }
        return null;
    }
}
