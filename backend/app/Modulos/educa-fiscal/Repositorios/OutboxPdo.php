<?php

namespace App\Modulos\EducaFiscal\Repositorios;

/**
 * Dois trabalhadores não levam a mesma intenção: a linha fica presa com SKIP LOCKED.
 */
final class OutboxPdo implements OutboxArmazenamentoInterface
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    public function reivindicar(string $trabalhador, string $agora, string $leaseAte, ?string $tipoEvento = null, ?array $tiposDocumento = null): ?array
    {
        $this->pdo->beginTransaction();
        try {
            $sql = "SELECT id FROM fiscal_outbox
                 WHERE status = 'pendente'
                   AND proxima_tentativa_em <= :agora
                   AND (lease_ate IS NULL OR lease_ate < :agora_lease)";
            $params = ['agora' => $agora, 'agora_lease' => $agora];
            if ($tipoEvento !== null) {
                $sql .= ' AND tipo_evento = :tipo';
                $params['tipo'] = $tipoEvento;
            }
            if ($tiposDocumento !== null) {
                $permitidos = array_values(array_filter(
                    $tiposDocumento,
                    static fn (string $tipo): bool => in_array($tipo, ['nfse', 'nfsen', 'nfe', 'nfce'], true)
                ));
                if ($permitidos === []) {
                    $this->pdo->commit();
                    return null;
                }
                $sql .= " AND JSON_UNQUOTE(JSON_EXTRACT(payload, '$.tipo')) IN ('" . implode("','", $permitidos) . "')";
            }
            $sql .= ' ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED';
            $st = $this->pdo->prepare($sql);
            $st->execute($params);
            $id = $st->fetchColumn();
            if ($id === false) {
                $this->pdo->commit();
                return null;
            }
            $up = $this->pdo->prepare(
                "UPDATE fiscal_outbox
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
            if ($up->rowCount() !== 1) {
                $this->pdo->commit();
                return null;
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
        return $this->buscar((int) $id);
    }

    public function recuperarExpirados(string $agora): int
    {
        $st = $this->pdo->prepare(
            "UPDATE fiscal_outbox
             SET status = 'pendente', lease_ate = NULL, trabalhador = NULL
             WHERE status = 'processando' AND lease_ate IS NOT NULL AND lease_ate < :agora"
        );
        $st->execute(['agora' => $agora]);
        return $st->rowCount();
    }

    public function concluir(int $id, string $agora): void
    {
        $st = $this->pdo->prepare(
            "UPDATE fiscal_outbox
             SET status = 'concluido', lease_ate = NULL, trabalhador = NULL, updated_at = :agora
             WHERE id = :id"
        );
        $st->execute(['agora' => $agora, 'id' => $id]);
    }

    public function reagendar(int $id, string $proxima, string $erro, string $agora, int $limiteTentativas = 8): void
    {
        $st = $this->pdo->prepare('SELECT tentativas FROM fiscal_outbox WHERE id = :id');
        $st->execute(['id' => $id]);
        $tentativas = (int) $st->fetchColumn();
        $status = $tentativas >= $limiteTentativas ? 'falhou' : 'pendente';
        $up = $this->pdo->prepare(
            "UPDATE fiscal_outbox
             SET status = :status, proxima_tentativa_em = :proxima, ultimo_erro = :erro,
                 lease_ate = NULL, trabalhador = NULL, updated_at = :agora
             WHERE id = :id"
        );
        $up->execute([
            'status' => $status,
            'proxima' => $proxima,
            'erro' => substr($erro, 0, 255),
            'agora' => $agora,
            'id' => $id,
        ]);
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
        $busca = $this->pdo->prepare(
            "SELECT id FROM fiscal_outbox
             WHERE documento_id = :documento AND tipo_evento = :evento
               AND status IN ('pendente', 'processando')
             LIMIT 1"
        );
        $busca->execute(['documento' => $documentoId, 'evento' => $evento]);
        if ($busca->fetchColumn() !== false) {
            return;
        }
        $payload = json_encode([
            'documento_id' => $documentoId,
            'referencia' => $referencia,
            'tipo' => $tipo,
        ], JSON_UNESCAPED_UNICODE);
        $st = $this->pdo->prepare(
            "INSERT INTO fiscal_outbox
                (integracao_id, documento_id, tipo_evento, payload, tentativas, proxima_tentativa_em, status)
             VALUES
                (:integracao, :documento, :evento, :payload, 0, :quando, 'pendente')"
        );
        $st->execute([
            'integracao' => $integracaoId,
            'documento' => $documentoId,
            'evento' => $evento,
            'payload' => $payload === false ? '{}' : $payload,
            'quando' => $quando,
        ]);
    }

    /** @return array<string,mixed>|null */
    private function buscar(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM fiscal_outbox WHERE id = :id');
        $st->execute(['id' => $id]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        $payload = json_decode((string) ($row['payload'] ?? '{}'), true);
        $row['payload'] = is_array($payload) ? $payload : [];
        return $row;
    }
}
