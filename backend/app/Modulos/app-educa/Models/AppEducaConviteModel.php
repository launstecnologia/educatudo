<?php

namespace App\Modulos\AppEduca\Models;

/** Convites de vínculo (app_educa_convites). O token em claro nunca é gravado. */
class AppEducaConviteModel extends AppEducaMasterModel
{
    public function criar(int $escolaId, int $responsavelId, string $tokenHash, ?string $descricao, ?int $criadoPor, string $expiraEm, int $maxUsos): int
    {
        return $this->inserir(
            'INSERT INTO app_educa_convites (uuid, escola_id, responsavel_id, token_hash, descricao, criado_por_usuario_id, expira_em, max_usos)
             VALUES (:uuid, :escola_id, :responsavel_id, :token_hash, :descricao, :criado_por, :expira_em, :max_usos)',
            [
                'uuid' => self::uuid(), 'escola_id' => $escolaId, 'responsavel_id' => $responsavelId,
                'token_hash' => $tokenHash, 'descricao' => $descricao, 'criado_por' => $criadoPor,
                'expira_em' => $expiraEm, 'max_usos' => $maxUsos,
            ]
        );
    }

    /** @return array<string, mixed>|null */
    public function buscarPorTokenHash(string $hash): ?array
    {
        return $this->buscarUm('SELECT * FROM app_educa_convites WHERE token_hash = :hash LIMIT 1', ['hash' => $hash]);
    }

    /** @return array<string, mixed>|null */
    public function buscarDaEscola(int $id, int $escolaId): ?array
    {
        return $this->buscarUm(
            'SELECT * FROM app_educa_convites WHERE id = :id AND escola_id = :escola_id LIMIT 1',
            ['id' => $id, 'escola_id' => $escolaId]
        );
    }

    /** @return list<array<string, mixed>> */
    public function listarDaEscola(int $escolaId, int $limite = 100): array
    {
        $limite = max(1, min(300, $limite));
        return $this->buscarTodos(
            "SELECT id, uuid, responsavel_id, descricao, status, max_usos, usos, expira_em, usado_em, criado_em
             FROM app_educa_convites WHERE escola_id = :escola_id
             ORDER BY id DESC LIMIT {$limite}",
            ['escola_id' => $escolaId]
        );
    }

    /** Consome 1 uso de forma atômica. False se já esgotado/expirado/revogado (corrida entre dois aparelhos). */
    public function consumirUso(int $id, int $contaId): bool
    {
        $afetadas = $this->afetar(
            "UPDATE app_educa_convites
             SET status = CASE WHEN usos + 1 >= max_usos THEN 'usado' ELSE status END,
                 usos = usos + 1,
                 usado_em = NOW(),
                 usado_por_conta_id = :conta_id
             WHERE id = :id AND status = 'ativo' AND usos < max_usos AND expira_em > NOW()",
            ['conta_id' => $contaId, 'id' => $id]
        );
        return $afetadas > 0;
    }

    public function revogar(int $id, int $escolaId): bool
    {
        return $this->afetar(
            "UPDATE app_educa_convites SET status = 'revogado' WHERE id = :id AND escola_id = :escola_id AND status = 'ativo'",
            ['id' => $id, 'escola_id' => $escolaId]
        ) > 0;
    }

    public function marcarExpirados(): int
    {
        return $this->afetar("UPDATE app_educa_convites SET status = 'expirado' WHERE status = 'ativo' AND expira_em <= NOW()");
    }
}
