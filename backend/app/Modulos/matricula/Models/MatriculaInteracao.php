<?php

namespace App\Modulos\Matricula\Models;

use App\Core\Database;

/**
 * Linha do tempo de contatos e notas da secretaria sobre um processo da esteira.
 */
class MatriculaInteracao
{
    public const TIPOS = ['nota', 'ligacao', 'whatsapp', 'email', 'visita', 'sistema'];

    private $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function listarDoProcesso(int $processoId, int $limite = 200): array
    {
        return $this->db->fetchAll(
            'SELECT id, tipo, texto, usuario_id, usuario_nome, created_at
             FROM matricula_interacoes WHERE processo_id = :pid
             ORDER BY created_at DESC, id DESC
             LIMIT ' . max(1, min(500, $limite)),
            ['pid' => $processoId]
        ) ?: [];
    }

    public function create(int $processoId, string $tipo, string $texto, ?int $usuarioId, ?string $usuarioNome): int
    {
        if (!in_array($tipo, self::TIPOS, true)) {
            $tipo = 'nota';
        }
        $this->db->insert(
            'INSERT INTO matricula_interacoes (processo_id, tipo, texto, usuario_id, usuario_nome)
             VALUES (:pid, :tipo, :texto, :uid, :unome)',
            [
                'pid' => $processoId,
                'tipo' => $tipo,
                'texto' => mb_substr($texto, 0, 5000),
                'uid' => $usuarioId,
                'unome' => $usuarioNome !== null ? mb_substr($usuarioNome, 0, 255) : null,
            ]
        );
        return (int) $this->db->lastInsertId();
    }
}

if (!class_exists('MatriculaInteracao', false) && class_exists(__NAMESPACE__ . '\\MatriculaInteracao', false)) {
    class_alias(__NAMESPACE__ . '\\MatriculaInteracao', 'MatriculaInteracao');
}
