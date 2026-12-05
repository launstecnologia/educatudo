<?php

namespace App\Modulos\AppEduca\Models;

/** Vínculos conta global ↔ responsável de uma escola (app_educa_vinculos). */
class AppEducaVinculoModel extends AppEducaMasterModel
{
    /** @return array<string, mixed>|null */
    public function buscarPorId(int $id): ?array
    {
        return $this->buscarUm('SELECT * FROM app_educa_vinculos WHERE id = :id LIMIT 1', ['id' => $id]);
    }

    /** Ownership: só devolve o vínculo se pertencer à conta. @return array<string, mixed>|null */
    public function buscarDaConta(string $uuid, int $contaId): ?array
    {
        return $this->buscarUm(
            'SELECT * FROM app_educa_vinculos WHERE uuid = :uuid AND conta_id = :conta_id LIMIT 1',
            ['uuid' => $uuid, 'conta_id' => $contaId]
        );
    }

    /** @return array<string, mixed>|null */
    public function buscarPorEscolaResponsavel(int $escolaId, int $responsavelId): ?array
    {
        return $this->buscarUm(
            'SELECT * FROM app_educa_vinculos WHERE escola_id = :escola_id AND responsavel_id = :responsavel_id LIMIT 1',
            ['escola_id' => $escolaId, 'responsavel_id' => $responsavelId]
        );
    }

    /** @return array<string, mixed>|null */
    public function buscarDaEscola(int $id, int $escolaId): ?array
    {
        return $this->buscarUm(
            'SELECT * FROM app_educa_vinculos WHERE id = :id AND escola_id = :escola_id LIMIT 1',
            ['id' => $id, 'escola_id' => $escolaId]
        );
    }

    public function criar(int $contaId, int $escolaId, int $responsavelId, string $origem, ?int $conviteId): int
    {
        return $this->inserir(
            "INSERT INTO app_educa_vinculos (uuid, conta_id, escola_id, responsavel_id, status, origem, convite_id)
             VALUES (:uuid, :conta_id, :escola_id, :responsavel_id, 'ativo', :origem, :convite_id)",
            [
                'uuid' => self::uuid(), 'conta_id' => $contaId, 'escola_id' => $escolaId,
                'responsavel_id' => $responsavelId, 'origem' => $origem, 'convite_id' => $conviteId,
            ]
        );
    }

    /** Reativa vínculo revogado (mesma ou outra conta) mantendo a unicidade escola+responsável. */
    public function reativar(int $id, int $contaId, string $origem, ?int $conviteId): void
    {
        $this->executar(
            "UPDATE app_educa_vinculos
             SET conta_id = :conta_id, status = 'ativo', origem = :origem, convite_id = :convite_id,
                 vinculado_em = NOW(), revogado_em = NULL, revogado_por = NULL
             WHERE id = :id",
            ['conta_id' => $contaId, 'origem' => $origem, 'convite_id' => $conviteId, 'id' => $id]
        );
    }

    public function revogar(int $id, string $por): void
    {
        $this->executar(
            "UPDATE app_educa_vinculos SET status = 'revogado', revogado_em = NOW(), revogado_por = :por WHERE id = :id",
            ['por' => $por, 'id' => $id]
        );
    }

    public function atualizarStatus(int $id, string $status): void
    {
        $this->executar('UPDATE app_educa_vinculos SET status = :status WHERE id = :id', ['status' => $status, 'id' => $id]);
    }

    public function revogarTodosDaConta(int $contaId, string $por): int
    {
        return $this->afetar(
            "UPDATE app_educa_vinculos SET status = 'revogado', revogado_em = NOW(), revogado_por = :por
             WHERE conta_id = :conta_id AND status IN ('ativo','pendente')",
            ['por' => $por, 'conta_id' => $contaId]
        );
    }

    public function tocarAcesso(int $id): void
    {
        $this->executar(
            'UPDATE app_educa_vinculos SET ultimo_acesso_em = NOW()
             WHERE id = :id AND (ultimo_acesso_em IS NULL OR ultimo_acesso_em < :limite)',
            ['id' => $id, 'limite' => self::agora(-300)]
        );
    }

    /**
     * Vínculos da conta com a identidade da escola (somente ativos por padrão).
     *
     * @return list<array<string, mixed>>
     */
    public function listarDaConta(int $contaId, bool $apenasAtivos = true): array
    {
        $filtro = $apenasAtivos ? "AND v.status = 'ativo'" : '';
        return $this->buscarTodos(
            "SELECT v.id, v.uuid, v.escola_id, v.responsavel_id, v.status, v.origem, v.vinculado_em, v.ultimo_acesso_em,
                    e.nome AS escola_nome, e.slug AS escola_slug, e.dominio AS escola_dominio, e.ativo AS escola_ativa,
                    c.codigo_escola, c.nome_exibicao, c.cor_primaria, c.logo_url,
                    COALESCE(c.master_autoriza, 0) AS master_autoriza, COALESCE(c.escola_habilita, 0) AS escola_habilita
             FROM app_educa_vinculos v
             INNER JOIN escolas e ON e.id = v.escola_id
             LEFT JOIN app_educa_escolas_config c ON c.escola_id = v.escola_id
             WHERE v.conta_id = :conta_id {$filtro}
             ORDER BY v.vinculado_em ASC, v.id ASC",
            ['conta_id' => $contaId]
        );
    }

    /** Vínculos ativos de uma escola (painel admin). @return list<array<string, mixed>> */
    public function listarDaEscola(int $escolaId, int $limite = 200): array
    {
        $limite = max(1, min(500, $limite));
        return $this->buscarTodos(
            "SELECT v.id, v.uuid, v.conta_id, v.responsavel_id, v.status, v.origem, v.vinculado_em,
                    v.revogado_em, v.revogado_por, v.ultimo_acesso_em, c.email AS conta_email, c.nome AS conta_nome
             FROM app_educa_vinculos v
             INNER JOIN app_educa_contas c ON c.id = v.conta_id
             WHERE v.escola_id = :escola_id
             ORDER BY v.vinculado_em DESC, v.id DESC
             LIMIT {$limite}",
            ['escola_id' => $escolaId]
        );
    }

    public function contarPorEscola(int $escolaId): array
    {
        $linhas = $this->buscarTodos(
            'SELECT status, COUNT(*) AS total FROM app_educa_vinculos WHERE escola_id = :escola_id GROUP BY status',
            ['escola_id' => $escolaId]
        );
        $mapa = ['ativo' => 0, 'pendente' => 0, 'revogado' => 0, 'bloqueado' => 0];
        foreach ($linhas as $l) {
            $mapa[(string) $l['status']] = (int) $l['total'];
        }
        return $mapa;
    }

    /** @return list<array<string, mixed>> vínculos ativos de uma escola, usados no push */
    public function ativosPorEscolaResponsaveis(int $escolaId, array $responsavelIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $responsavelIds), static fn (int $v): bool => $v > 0)));
        if ($ids === []) {
            return [];
        }
        $placeholders = [];
        $params = ['escola_id' => $escolaId];
        foreach ($ids as $i => $id) {
            $placeholders[] = ':r' . $i;
            $params['r' . $i] = $id;
        }
        return $this->buscarTodos(
            "SELECT id, conta_id, responsavel_id FROM app_educa_vinculos
             WHERE escola_id = :escola_id AND status = 'ativo' AND responsavel_id IN (" . implode(',', $placeholders) . ')',
            $params
        );
    }
}
