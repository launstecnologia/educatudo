<?php

namespace App\Modulos\AppEduca\Models;

/** Configuração global e por escola (app_educa_config_global, app_educa_escolas_config). */
class AppEducaConfigModel extends AppEducaMasterModel
{
    public function obterGlobal(string $chave, ?string $padrao = null): ?string
    {
        $linha = $this->buscarUm(
            'SELECT valor FROM app_educa_config_global WHERE chave = :chave LIMIT 1',
            ['chave' => $chave]
        );
        return $linha !== null && $linha['valor'] !== null ? (string) $linha['valor'] : $padrao;
    }

    public function gravarGlobal(string $chave, string $valor): void
    {
        $this->executar(
            'INSERT INTO app_educa_config_global (chave, valor) VALUES (:chave, :valor)
             ON DUPLICATE KEY UPDATE valor = VALUES(valor)',
            ['chave' => $chave, 'valor' => $valor]
        );
    }

    /** @return array<string, mixed>|null */
    public function buscarEscola(int $escolaId): ?array
    {
        $linha = $this->buscarUm(
            'SELECT c.*, e.nome AS escola_nome, e.slug AS escola_slug, e.dominio AS escola_dominio, e.ativo AS escola_ativa
             FROM app_educa_escolas_config c
             INNER JOIN escolas e ON e.id = c.escola_id
             WHERE c.escola_id = :escola_id LIMIT 1',
            ['escola_id' => $escolaId]
        );
        return $linha !== null ? $this->normalizar($linha) : null;
    }

    /** @return array<string, mixed>|null */
    public function buscarPorCodigo(string $codigo): ?array
    {
        $linha = $this->buscarUm(
            'SELECT c.*, e.nome AS escola_nome, e.slug AS escola_slug, e.dominio AS escola_dominio, e.ativo AS escola_ativa
             FROM app_educa_escolas_config c
             INNER JOIN escolas e ON e.id = c.escola_id
             WHERE c.codigo_escola = :codigo LIMIT 1',
            ['codigo' => $codigo]
        );
        return $linha !== null ? $this->normalizar($linha) : null;
    }

    public function codigoExiste(string $codigo): bool
    {
        return $this->buscarUm(
            'SELECT 1 AS ok FROM app_educa_escolas_config WHERE codigo_escola = :codigo LIMIT 1',
            ['codigo' => $codigo]
        ) !== null;
    }

    /** Garante a linha da escola com os padrões (tudo desligado). */
    public function garantirEscola(int $escolaId): void
    {
        $this->executar(
            'INSERT IGNORE INTO app_educa_escolas_config (escola_id) VALUES (:escola_id)',
            ['escola_id' => $escolaId]
        );
    }

    public function definirAutorizacaoMaster(int $escolaId, bool $autoriza, ?int $masterUserId): void
    {
        $this->garantirEscola($escolaId);
        $this->executar(
            'UPDATE app_educa_escolas_config
             SET master_autoriza = :autoriza,
                 master_autorizado_em = CASE WHEN :autoriza2 = 1 THEN NOW() ELSE master_autorizado_em END,
                 master_autorizado_por = :usuario
             WHERE escola_id = :escola_id',
            ['autoriza' => $autoriza ? 1 : 0, 'autoriza2' => $autoriza ? 1 : 0, 'usuario' => $masterUserId, 'escola_id' => $escolaId]
        );
    }

    public function definirHabilitacaoEscola(int $escolaId, bool $habilita): void
    {
        $this->garantirEscola($escolaId);
        $this->executar(
            'UPDATE app_educa_escolas_config
             SET escola_habilita = :habilita,
                 escola_habilitada_em = CASE WHEN :habilita2 = 1 THEN NOW() ELSE escola_habilitada_em END
             WHERE escola_id = :escola_id',
            ['habilita' => $habilita ? 1 : 0, 'habilita2' => $habilita ? 1 : 0, 'escola_id' => $escolaId]
        );
    }

    /** @param array<string, bool> $features */
    public function gravarFeaturesMaster(int $escolaId, array $features): void
    {
        $this->garantirEscola($escolaId);
        $this->executar(
            'UPDATE app_educa_escolas_config SET features_master = :json WHERE escola_id = :escola_id',
            ['json' => self::jsonOuNulo($features), 'escola_id' => $escolaId]
        );
    }

    /** @param array<string, bool> $features */
    public function gravarFeaturesEscola(int $escolaId, array $features): void
    {
        $this->garantirEscola($escolaId);
        $this->executar(
            'UPDATE app_educa_escolas_config SET features_escola = :json WHERE escola_id = :escola_id',
            ['json' => self::jsonOuNulo($features), 'escola_id' => $escolaId]
        );
    }

    /**
     * @param array{nome_exibicao:?string,cor_primaria:?string,logo_url:?string,mensagem_boas_vindas:?string,permite_codigo:int,permite_convite:int} $dados
     */
    public function gravarIdentidade(int $escolaId, array $dados): void
    {
        $this->garantirEscola($escolaId);
        $this->executar(
            'UPDATE app_educa_escolas_config
             SET nome_exibicao = :nome_exibicao, cor_primaria = :cor_primaria, logo_url = :logo_url,
                 mensagem_boas_vindas = :mensagem_boas_vindas,
                 permite_codigo = :permite_codigo, permite_convite = :permite_convite
             WHERE escola_id = :escola_id',
            [
                'nome_exibicao' => $dados['nome_exibicao'],
                'cor_primaria' => $dados['cor_primaria'],
                'logo_url' => $dados['logo_url'],
                'mensagem_boas_vindas' => $dados['mensagem_boas_vindas'],
                'permite_codigo' => (int) $dados['permite_codigo'],
                'permite_convite' => (int) $dados['permite_convite'],
                'escola_id' => $escolaId,
            ]
        );
    }

    public function gravarCodigo(int $escolaId, string $codigo): void
    {
        $this->garantirEscola($escolaId);
        $this->executar(
            'UPDATE app_educa_escolas_config SET codigo_escola = :codigo WHERE escola_id = :escola_id',
            ['codigo' => $codigo, 'escola_id' => $escolaId]
        );
    }

    /**
     * Listagem global para o painel master: todas as escolas, com ou sem configuração.
     *
     * @return list<array<string, mixed>>
     */
    public function listarEscolas(): array
    {
        $linhas = $this->buscarTodos(
            "SELECT e.id AS escola_id, e.nome AS escola_nome, e.slug AS escola_slug, e.ativo AS escola_ativa,
                    COALESCE(c.master_autoriza, 0) AS master_autoriza,
                    COALESCE(c.escola_habilita, 0) AS escola_habilita,
                    c.codigo_escola, c.nome_exibicao, c.features_master, c.features_escola,
                    (SELECT COUNT(*) FROM app_educa_vinculos v WHERE v.escola_id = e.id AND v.status = 'ativo') AS vinculos_ativos
             FROM escolas e
             LEFT JOIN app_educa_escolas_config c ON c.escola_id = e.id
             ORDER BY e.nome ASC"
        );
        return array_map(function (array $l): array {
            $l['features_master'] = self::jsonParaArray($l['features_master'] ?? null);
            $l['features_escola'] = self::jsonParaArray($l['features_escola'] ?? null);
            return $l;
        }, $linhas);
    }

    /** @return list<int> escolas com master_autoriza = 1 E escola_habilita = 1 e escola ativa */
    public function listarEscolasDisponiveis(): array
    {
        $linhas = $this->buscarTodos(
            'SELECT c.escola_id FROM app_educa_escolas_config c
             INNER JOIN escolas e ON e.id = c.escola_id AND e.ativo = 1
             WHERE c.master_autoriza = 1 AND c.escola_habilita = 1'
        );
        return array_map(static fn (array $l): int => (int) $l['escola_id'], $linhas);
    }

    /**
     * @param array<string, mixed> $linha
     * @return array<string, mixed>
     */
    private function normalizar(array $linha): array
    {
        $linha['escola_id'] = (int) $linha['escola_id'];
        foreach (['master_autoriza', 'escola_habilita', 'permite_codigo', 'permite_convite', 'escola_ativa'] as $campo) {
            $linha[$campo] = (int) ($linha[$campo] ?? 0);
        }
        $linha['features_master'] = self::jsonParaArray($linha['features_master'] ?? null);
        $linha['features_escola'] = self::jsonParaArray($linha['features_escola'] ?? null);
        return $linha;
    }
}
