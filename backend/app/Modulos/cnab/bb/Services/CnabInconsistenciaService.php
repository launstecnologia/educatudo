<?php

namespace App\Modulos\Cnab\Bb\Services;

use App\Core\Database;

class CnabInconsistenciaService
{
    /** @var Database */
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** @return list<array<string,mixed>> */
    public function listar(string $status = 'aberta'): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM cnab_inconsistencias WHERE status = :s ORDER BY id DESC LIMIT 300',
            ['s' => $status]
        ) ?: [];
    }

    public function resolver(int $id, string $status, ?int $atorId): void
    {
        if (!in_array($status, ['resolvida', 'ignorada'], true)) {
            throw new \InvalidArgumentException('Status inválido.');
        }
        $this->db->execute(
            'UPDATE cnab_inconsistencias
             SET status = :s, resolvido_por = :ator, resolvido_em = NOW()
             WHERE id = :id AND status = \'aberta\'',
            ['s' => $status, 'ator' => $atorId, 'id' => $id]
        );
    }

    public function contarAbertas(): int
    {
        $row = $this->db->fetch(
            "SELECT COUNT(*) AS c FROM cnab_inconsistencias WHERE status = 'aberta'"
        );
        return (int) ($row['c'] ?? 0);
    }
}
