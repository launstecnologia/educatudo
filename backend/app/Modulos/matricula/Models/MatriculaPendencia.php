<?php

namespace App\Modulos\Matricula\Models;

use App\Core\Database;

/**
 * Pendências apontadas na análise da ficha, respondidas pela família no portal.
 */
class MatriculaPendencia
{
    private $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function findDoProcesso(int $processoId, int $id): ?array
    {
        $row = $this->db->fetch(
            'SELECT * FROM matricula_pendencias WHERE id = :id AND processo_id = :pid',
            ['id' => $id, 'pid' => $processoId]
        );
        return $row ?: null;
    }

    public function listarDoProcesso(int $processoId, bool $somenteAbertas = false): array
    {
        $sql = 'SELECT * FROM matricula_pendencias WHERE processo_id = :pid';
        if ($somenteAbertas) {
            $sql .= " AND status IN ('aberta','respondida')";
        }
        $sql .= ' ORDER BY created_at ASC, id ASC';
        return $this->db->fetchAll($sql, ['pid' => $processoId]) ?: [];
    }

    public function contarAbertas(int $processoId): int
    {
        $row = $this->db->fetch(
            "SELECT COUNT(*) AS total FROM matricula_pendencias WHERE processo_id = :pid AND status = 'aberta'",
            ['pid' => $processoId]
        );
        return (int) ($row['total'] ?? 0);
    }

    public function create(int $processoId, string $descricao, ?string $documentoTipo, ?int $criadoPor): int
    {
        $this->db->insert(
            'INSERT INTO matricula_pendencias (processo_id, descricao, documento_tipo, criado_por)
             VALUES (:pid, :descricao, :documento_tipo, :criado_por)',
            [
                'pid' => $processoId,
                'descricao' => mb_substr($descricao, 0, 500),
                'documento_tipo' => $documentoTipo,
                'criado_por' => $criadoPor,
            ]
        );
        return (int) $this->db->lastInsertId();
    }

    public function responder(int $processoId, int $id, string $resposta): bool
    {
        return (int) $this->db->update(
            "UPDATE matricula_pendencias
             SET status = 'respondida', resposta_familia = :resposta, respondida_em = NOW()
             WHERE id = :id AND processo_id = :pid AND status IN ('aberta','respondida')",
            ['resposta' => mb_substr($resposta, 0, 2000), 'id' => $id, 'pid' => $processoId]
        ) > 0;
    }

    /** Família reenviou a ficha: as abertas viram respondidas com a mesma resposta. */
    public function responderAbertas(int $processoId, string $resposta): int
    {
        return (int) $this->db->update(
            "UPDATE matricula_pendencias
             SET status = 'respondida', resposta_familia = :resposta, respondida_em = NOW()
             WHERE processo_id = :pid AND status = 'aberta'",
            ['resposta' => mb_substr($resposta, 0, 2000), 'pid' => $processoId]
        );
    }

    /** Secretaria aprovou a análise: fecha tudo o que ainda estava aberto ou respondido. */
    public function resolverTodas(int $processoId, ?int $usuarioId): int
    {
        return (int) $this->db->update(
            "UPDATE matricula_pendencias
             SET status = 'resolvida', resolvida_em = NOW(), resolvido_por = :uid
             WHERE processo_id = :pid AND status IN ('aberta','respondida')",
            ['uid' => $usuarioId, 'pid' => $processoId]
        );
    }

    public function resolver(int $processoId, int $id, ?int $usuarioId): bool
    {
        return (int) $this->db->update(
            "UPDATE matricula_pendencias
             SET status = 'resolvida', resolvida_em = NOW(), resolvido_por = :uid
             WHERE id = :id AND processo_id = :pid AND status IN ('aberta','respondida')",
            ['uid' => $usuarioId, 'id' => $id, 'pid' => $processoId]
        ) > 0;
    }
}

if (!class_exists('MatriculaPendencia', false) && class_exists(__NAMESPACE__ . '\\MatriculaPendencia', false)) {
    class_alias(__NAMESPACE__ . '\\MatriculaPendencia', 'MatriculaPendencia');
}
