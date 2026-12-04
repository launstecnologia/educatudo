<?php

namespace App\Modulos\Bancario\Repositorios;

use App\Modulos\Bancario\Seguranca\SanitizadorBancario;

final class FilaPdo implements FilaArmazenamentoInterface
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    public function inserir(array $job): int
    {
        $payload = json_encode(SanitizadorBancario::limpar((array) $job['payload']), JSON_UNESCAPED_UNICODE);
        $st = $this->pdo->prepare(
            'INSERT INTO bancario_fila
                (integracao_id, ambiente, tipo, payload, status, tentativas, max_tentativas, disponivel_em, correlation_id)
             VALUES
                (:integracao_id, :ambiente, :tipo, :payload, :status, :tentativas, :max_tentativas, :disponivel_em, :correlation_id)'
        );
        $st->execute([
            'integracao_id' => (int) $job['integracao_id'],
            'ambiente' => (string) $job['ambiente'],
            'tipo' => (string) $job['tipo'],
            'payload' => $payload === false ? '{}' : $payload,
            'status' => 'pendente',
            'tentativas' => 0,
            'max_tentativas' => (int) ($job['max_tentativas'] ?? 5),
            'disponivel_em' => (string) $job['disponivel_em'],
            'correlation_id' => $job['correlation_id'] ?? null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function buscar(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM bancario_fila WHERE id = :id');
        $st->execute(['id' => $id]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        return $row === false ? null : $this->hidratar($row);
    }

    public function reivindicar(string $trabalhador, string $agora, string $leaseAte): ?array
    {
        $this->pdo->beginTransaction();
        try {
            $st = $this->pdo->prepare(
                "SELECT id FROM bancario_fila
                 WHERE status = 'pendente'
                   AND disponivel_em <= :agora
                   AND (lease_ate IS NULL OR lease_ate < :agora_lease)
                 ORDER BY id
                 LIMIT 1
                 FOR UPDATE"
            );
            $st->execute(['agora' => $agora, 'agora_lease' => $agora]);
            $id = $st->fetchColumn();
            if ($id === false) {
                $this->pdo->commit();
                return null;
            }
            $up = $this->pdo->prepare(
                "UPDATE bancario_fila
                 SET status = 'processando', lease_ate = :lease, trabalhador = :trabalhador,
                     tentativas = tentativas + 1, updated_at = :agora
                 WHERE id = :id AND status = 'pendente'"
            );
            $up->execute([
                'lease' => $leaseAte,
                'trabalhador' => $trabalhador,
                'agora' => $agora,
                'id' => (int) $id,
            ]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
        return $this->buscar((int) $id);
    }

    public function salvar(array $job): void
    {
        $st = $this->pdo->prepare(
            'UPDATE bancario_fila
             SET status = :status, tentativas = :tentativas, disponivel_em = :disponivel_em,
                 lease_ate = :lease_ate, trabalhador = :trabalhador, ultimo_erro = :ultimo_erro
             WHERE id = :id'
        );
        $st->execute([
            'status' => (string) $job['status'],
            'tentativas' => (int) $job['tentativas'],
            'disponivel_em' => (string) $job['disponivel_em'],
            'lease_ate' => $job['lease_ate'],
            'trabalhador' => $job['trabalhador'],
            'ultimo_erro' => $job['ultimo_erro'],
            'id' => (int) $job['id'],
        ]);
    }

    public function listarExpirados(string $agora): array
    {
        $st = $this->pdo->prepare(
            "SELECT * FROM bancario_fila
             WHERE status = 'processando' AND lease_ate IS NOT NULL AND lease_ate < :agora"
        );
        $st->execute(['agora' => $agora]);
        $rows = $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        return array_map(fn (array $row): array => $this->hidratar($row), $rows);
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function hidratar(array $row): array
    {
        $payload = json_decode((string) ($row['payload'] ?? '{}'), true);
        $row['payload'] = is_array($payload) ? $payload : [];
        return $row;
    }
}
