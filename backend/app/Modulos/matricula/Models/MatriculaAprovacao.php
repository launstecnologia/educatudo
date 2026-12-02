<?php

namespace App\Modulos\Matricula\Models;

use App\Core\Database;

/**
 * Pedidos de aprovação da coordenação/direção (desconto, exceção de prazo, etc.).
 */
class MatriculaAprovacao
{
    private $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function findById(int $id): ?array
    {
        $row = $this->db->fetch('SELECT * FROM matricula_aprovacoes WHERE id = :id', ['id' => $id]);
        return $row ?: null;
    }

    public function pendenteDoProcesso(int $processoId): ?array
    {
        $row = $this->db->fetch(
            "SELECT * FROM matricula_aprovacoes WHERE processo_id = :pid AND status = 'pendente' ORDER BY id DESC LIMIT 1",
            ['pid' => $processoId]
        );
        return $row ?: null;
    }

    public function listarDoProcesso(int $processoId): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM matricula_aprovacoes WHERE processo_id = :pid ORDER BY id DESC',
            ['pid' => $processoId]
        ) ?: [];
    }

    /** Fila de aprovações com dados do processo para a tela da coordenação. */
    public function listar(string $status = 'pendente', int $limite = 100): array
    {
        $params = [];
        $where = '1=1';
        if (in_array($status, ['pendente', 'aprovada', 'rejeitada'], true)) {
            $where = 'a.status = :status';
            $params['status'] = $status;
        }
        return $this->db->fetchAll(
            "SELECT a.*, p.aluno_nome, p.resp_nome, p.resp_telefone, p.status AS processo_status,
                    t.nome AS turma_nome, t.serie AS turma_serie
             FROM matricula_aprovacoes a
             INNER JOIN matricula_processos p ON p.id = a.processo_id
             LEFT JOIN turmas t ON t.id = p.turma_id
             WHERE {$where}
             ORDER BY a.created_at ASC
             LIMIT " . max(1, min(500, $limite)),
            $params
        ) ?: [];
    }

    /** Últimas decisões (aprovadas ou rejeitadas), mais recentes primeiro. */
    public function listarDecididas(int $limite = 20): array
    {
        return $this->db->fetchAll(
            "SELECT a.*, p.aluno_nome
             FROM matricula_aprovacoes a
             INNER JOIN matricula_processos p ON p.id = a.processo_id
             WHERE a.status IN ('aprovada','rejeitada')
             ORDER BY a.decidido_em DESC, a.id DESC
             LIMIT " . max(1, min(200, $limite))
        ) ?: [];
    }

    public function create(array $data): int
    {
        $this->db->insert(
            'INSERT INTO matricula_aprovacoes (processo_id, motivo, descricao, solicitado_por, solicitado_por_nome)
             VALUES (:pid, :motivo, :descricao, :uid, :unome)',
            [
                'pid' => (int) $data['processo_id'],
                'motivo' => (string) $data['motivo'],
                'descricao' => $data['descricao'] ?? null,
                'uid' => isset($data['solicitado_por']) ? (int) $data['solicitado_por'] : null,
                'unome' => $data['solicitado_por_nome'] ?? null,
            ]
        );
        return (int) $this->db->lastInsertId();
    }

    /** Só decide se ainda estiver pendente (evita decisão dupla). */
    public function decidir(int $id, string $status, ?int $usuarioId, ?string $usuarioNome, ?string $observacao): bool
    {
        return (int) $this->db->update(
            "UPDATE matricula_aprovacoes
             SET status = :status, decidido_por = :uid, decidido_por_nome = :unome,
                 decisao_observacao = :obs, decidido_em = NOW()
             WHERE id = :id AND status = 'pendente'",
            [
                'status' => $status,
                'uid' => $usuarioId,
                'unome' => $usuarioNome,
                'obs' => $observacao,
                'id' => $id,
            ]
        ) > 0;
    }
}

if (!class_exists('MatriculaAprovacao', false) && class_exists(__NAMESPACE__ . '\\MatriculaAprovacao', false)) {
    class_alias(__NAMESPACE__ . '\\MatriculaAprovacao', 'MatriculaAprovacao');
}
