<?php

namespace App\Modulos\EducaFiscal\Repositorios;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

final class ArmazenamentoIntencaoPdo implements ArmazenamentoIntencaoInterface
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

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

        $this->pdo->beginTransaction();
        try {
            $st = $this->pdo->prepare(
                'INSERT INTO fiscal_documentos
                    (empresa_id, integracao_id, ambiente, tipo, referencia, chave_negocio, situacao,
                     competencia, total, base_tributavel, snapshot_json, snapshot_congelado, aluno_id)
                 VALUES
                    (:empresa_id, :integracao_id, :ambiente, :tipo, :referencia, :chave_negocio, :situacao,
                     :competencia, :total, :base_tributavel, :snapshot_json, 0, :aluno_id)'
            );
            $st->execute([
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
                'snapshot_json' => $this->json($pedido['snapshot'] ?? []),
                'aluno_id' => $pedido['aluno_id'] ?? null,
            ]);
            $id = (int) $this->pdo->lastInsertId();
            $out = $this->pdo->prepare(
                'INSERT INTO fiscal_outbox
                    (integracao_id, documento_id, tipo_evento, payload, tentativas, proxima_tentativa_em, status)
                 VALUES
                    (:integracao_id, :documento_id, :tipo_evento, :payload, 0, :proxima_tentativa_em, :status)'
            );
            $out->execute([
                'integracao_id' => (int) $pedido['integracao_id'],
                'documento_id' => $id,
                'tipo_evento' => 'intencao_registrada',
                'payload' => $this->json([
                    'documento_id' => $id,
                    'referencia' => (string) $pedido['referencia'],
                    'tipo' => (string) $pedido['tipo'],
                ]),
                'proxima_tentativa_em' => (string) $pedido['agora'],
                'status' => 'pendente',
            ]);
            $this->pdo->commit();
        } catch (\PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ((string) $e->getCode() !== '23000' || !str_contains($e->getMessage(), 'uk_fiscal_documentos_')) {
                throw $e;
            }
            if (str_contains($e->getMessage(), 'uk_fiscal_documentos_ref')) {
                throw new FiscalException('referencia_em_uso', 'Referência já vinculada a outro documento.');
            }
            $depois = $this->buscarPorChave(
                (int) $pedido['integracao_id'],
                (string) $pedido['tipo'],
                (string) $pedido['chave_negocio']
            );
            if ($depois !== null) {
                return $depois;
            }
            throw $e;
        }

        $gravado = $this->buscar($id);
        if ($gravado === null) {
            throw new FiscalException('documento_ausente', 'A intenção fiscal não foi encontrada depois da gravação.');
        }
        return $gravado;
    }

    public function buscar(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM fiscal_documentos WHERE id = :id');
        $st->execute(['id' => $id]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        return $row === false ? null : $this->hidratar($row);
    }

    public function buscarPorChave(int $integracaoId, string $tipo, string $chave): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT * FROM fiscal_documentos
             WHERE integracao_id = :integracao_id AND tipo = :tipo AND chave_negocio = :chave_negocio'
        );
        $st->execute([
            'integracao_id' => $integracaoId,
            'tipo' => $tipo,
            'chave_negocio' => $chave,
        ]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        return $row === false ? null : $this->hidratar($row);
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function hidratar(array $row): array
    {
        $snapshot = json_decode((string) ($row['snapshot_json'] ?? '{}'), true);
        $row['snapshot'] = is_array($snapshot) ? $snapshot : [];
        return $row;
    }

    private function json(mixed $valor): string
    {
        $json = json_encode($valor, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new FiscalException('snapshot_invalido', 'Não foi possível gravar o snapshot fiscal.');
        }
        return $json;
    }
}
