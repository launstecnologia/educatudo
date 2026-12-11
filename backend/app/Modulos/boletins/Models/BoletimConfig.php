<?php

namespace App\Modulos\Boletins\Models;


use App\Helpers\BoletimQuadroLayoutHelper;
use App\Core\Database;

class BoletimConfig
{
    /**
     * Linhas por INSERT em lote. 500 (não 999): cada linha leva JSON de colunas/notas
     * e o limite real no MySQL é max_allowed_packet, não o teto de 1000 do SQL Server.
     */
    private const TAMANHO_LOTE_INSERT_RESULTADOS = 500;

    private $db;
    /** @var array<string, array<int,int>> */
    private array $mapaOrdemBoletimCache = [];
    /** @var array<string, bool> */
    private array $colunaExisteCache = [];
    /** @var array<string, list<array<string,mixed>>> */
    private array $materiasDisponiveisCache = [];
    /** @var array<string, list<int>> */
    private array $filtroBlocosCache = [];
    /** @var array<string, array<string, mixed>|null> */
    private array $regraPorCodigoCache = [];
    /** @var array<string, bool> */
    private array $tabelaExisteCache = [];
    /** @var array<int, list<array{id:int,versao:int,created_at:string}>> */
    private array $configVersoesCasarCache = [];
    /** @var array<int, array{ids:array<int,true>,labels:array<string,true>}> */
    private array $filhasOcultasCache = [];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function ensureSchema(): void
    {
        // Evita reexecutar toda a verificação de schema mais de uma vez por request
        // (CREATE TABLE + dezenas de checks em INFORMATION_SCHEMA são caros).
        static $jaVerificado = false;
        if ($jaVerificado) {
            return;
        }
        $jaVerificado = true;

        $this->db->query(
            "CREATE TABLE IF NOT EXISTS boletim_regras (
                id INT NOT NULL AUTO_INCREMENT,
                nome VARCHAR(150) NOT NULL,
                formula_final TEXT NULL,
                ativo TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_boletim_regras_ativo (ativo)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $this->db->query(
            "CREATE TABLE IF NOT EXISTS boletim_componentes (
                id INT NOT NULL AUTO_INCREMENT,
                regra_id INT NOT NULL,
                codigo VARCHAR(60) NOT NULL,
                nome VARCHAR(150) NOT NULL,
                source_type ENUM('provas_sistema','manual','jornadas','calculado','evento_boletim','faltas_evento','nenhuma') NOT NULL DEFAULT 'provas_sistema',
                calc_type ENUM('media','soma','maior','ultima') NOT NULL DEFAULT 'media',
                peso DECIMAL(8,3) NOT NULL DEFAULT 1.000,
                filtro_titulo VARCHAR(255) NULL,
                bloco_id INT NULL,
                materia_id INT NULL,
                materia_unica TINYINT(1) NOT NULL DEFAULT 0,
                usar_percentual TINYINT(1) NOT NULL DEFAULT 1,
                escala_max DECIMAL(8,2) NOT NULL DEFAULT 10.00,
                obrigatorio TINYINT(1) NOT NULL DEFAULT 0,
                ativo TINYINT(1) NOT NULL DEFAULT 1,
                ordem INT NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uk_boletim_componentes_regra_codigo (regra_id, codigo),
                KEY idx_boletim_componentes_regra (regra_id),
                KEY idx_boletim_componentes_bloco (bloco_id),
                CONSTRAINT fk_boletim_componentes_regra FOREIGN KEY (regra_id) REFERENCES boletim_regras(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $this->ensureComponenteColumn('bloco_id', "ALTER TABLE boletim_componentes ADD COLUMN bloco_id INT NULL AFTER filtro_titulo");
        $this->ensureComponenteColumn('materia_id', "ALTER TABLE boletim_componentes ADD COLUMN materia_id INT NULL AFTER bloco_id");
        $this->ensureComponenteColumn('materia_unica', "ALTER TABLE boletim_componentes ADD COLUMN materia_unica TINYINT(1) NOT NULL DEFAULT 0 AFTER materia_id");
        $this->ensureComponenteColumn('materia_unica_modo', "ALTER TABLE boletim_componentes ADD COLUMN materia_unica_modo VARCHAR(10) NOT NULL DEFAULT 'soma' AFTER materia_unica");
        $this->ensureComponenteColumn('blocos_ids', "ALTER TABLE boletim_componentes ADD COLUMN blocos_ids VARCHAR(500) NULL AFTER bloco_id");
        $this->ensureComponenteColumn('materias_ids', "ALTER TABLE boletim_componentes ADD COLUMN materias_ids TEXT NULL AFTER materia_id");
        $this->ensureComponenteColumn('config_json', "ALTER TABLE boletim_componentes ADD COLUMN config_json TEXT NULL AFTER blocos_ids");
        $this->ensureSourceTypeIncludesJornadas();
        $this->ensureRegraColumn('codigo', "ALTER TABLE boletim_regras ADD COLUMN codigo VARCHAR(120) NULL AFTER nome");
        $this->ensureRegraColumn('descricao_curta', "ALTER TABLE boletim_regras ADD COLUMN descricao_curta VARCHAR(255) NULL AFTER codigo");
        $this->ensureRegraColumn('materias_ids', "ALTER TABLE boletim_regras ADD COLUMN materias_ids TEXT NULL AFTER formula_final");
        $this->ensureRegraColumn('formula_materias_json', "ALTER TABLE boletim_regras ADD COLUMN formula_materias_json TEXT NULL AFTER formula_final");
        $this->ensureRegraColumn('extras_json', "ALTER TABLE boletim_regras ADD COLUMN extras_json TEXT NULL AFTER formula_materias_json");
        $this->ensureRegraColumn('series_ids', "ALTER TABLE boletim_regras ADD COLUMN series_ids TEXT NULL AFTER materias_ids");
        $this->ensureRegraColumn('turmas_ids', "ALTER TABLE boletim_regras ADD COLUMN turmas_ids TEXT NULL AFTER series_ids");
        $this->ensureRegraColumn('exibir_em', "ALTER TABLE boletim_regras ADD COLUMN exibir_em ENUM('notas','boletim') NOT NULL DEFAULT 'boletim' AFTER series_ids");
        $this->ensureRegraColumn('finalidade', "ALTER TABLE boletim_regras ADD COLUMN finalidade ENUM('oficial','complementar') NOT NULL DEFAULT 'oficial' AFTER exibir_em");
        $this->ensureRegraColumn('boletim_id', "ALTER TABLE boletim_regras ADD COLUMN boletim_id INT UNSIGNED NULL DEFAULT NULL AFTER finalidade");
        $this->ensureRegraColumn('vis_aluno', "ALTER TABLE boletim_regras ADD COLUMN vis_aluno TINYINT(1) NOT NULL DEFAULT 1 AFTER exibir_em");
        $this->ensureRegraColumn('vis_pais', "ALTER TABLE boletim_regras ADD COLUMN vis_pais TINYINT(1) NOT NULL DEFAULT 1 AFTER vis_aluno");
        $this->ensureRegraColumn('vis_coordenacao', "ALTER TABLE boletim_regras ADD COLUMN vis_coordenacao TINYINT(1) NOT NULL DEFAULT 1 AFTER vis_pais");
        $this->ensureRegraColumn('round_mode', "ALTER TABLE boletim_regras ADD COLUMN round_mode ENUM('none','half','places') NOT NULL DEFAULT 'none' AFTER vis_coordenacao");
        $this->ensureRegraColumn('decimal_places', "ALTER TABLE boletim_regras ADD COLUMN decimal_places TINYINT(1) NOT NULL DEFAULT 2 AFTER round_mode");
        $this->ensureRegraColumn('default_data_inicio', "ALTER TABLE boletim_regras ADD COLUMN default_data_inicio DATE NULL AFTER round_mode");
        $this->ensureRegraColumn('default_data_fim', "ALTER TABLE boletim_regras ADD COLUMN default_data_fim DATE NULL AFTER default_data_inicio");
        $this->ensureRegraColumn('ano_letivo', "ALTER TABLE boletim_regras ADD COLUMN ano_letivo SMALLINT UNSIGNED NULL AFTER exibir_em");
        $this->ensureRegraColumn('bimestre', "ALTER TABLE boletim_regras ADD COLUMN bimestre TINYINT UNSIGNED NULL AFTER ano_letivo");
        $this->ensureRegraColumn('nota_minima_aprovacao', "ALTER TABLE boletim_regras ADD COLUMN nota_minima_aprovacao DECIMAL(8,2) NULL AFTER bimestre");
        $this->ensureRegraColumn('usar_resultado_aprovacao', "ALTER TABLE boletim_regras ADD COLUMN usar_resultado_aprovacao TINYINT(1) NOT NULL DEFAULT 1 AFTER nota_minima_aprovacao");

        $this->db->query(
            "CREATE TABLE IF NOT EXISTS boletim_notas_manuais (
                id INT NOT NULL AUTO_INCREMENT,
                regra_id INT NOT NULL,
                componente_id INT NOT NULL,
                aluno_id INT NOT NULL,
                periodo_ref VARCHAR(20) NOT NULL,
                nota DECIMAL(8,2) NULL DEFAULT NULL,
                bloqueado TINYINT(1) NOT NULL DEFAULT 0,
                observacao VARCHAR(255) NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uk_boletim_notas_manuais_item (componente_id, aluno_id, periodo_ref),
                KEY idx_boletim_notas_manuais_aluno (aluno_id),
                KEY idx_boletim_notas_manuais_regra (regra_id),
                CONSTRAINT fk_boletim_notas_manuais_regra FOREIGN KEY (regra_id) REFERENCES boletim_regras(id) ON DELETE CASCADE,
                CONSTRAINT fk_boletim_notas_manuais_componente FOREIGN KEY (componente_id) REFERENCES boletim_componentes(id) ON DELETE CASCADE,
                CONSTRAINT fk_boletim_notas_manuais_aluno FOREIGN KEY (aluno_id) REFERENCES alunos(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $this->ensureNotaManualMateriaColumn();

        $this->db->query(
            "CREATE TABLE IF NOT EXISTS boletim_resultados_gerados (
                id INT NOT NULL AUTO_INCREMENT,
                regra_id INT NOT NULL,
                aluno_id INT NOT NULL,
                periodo_ref VARCHAR(20) NOT NULL,
                data_inicio DATE NULL,
                data_fim DATE NULL,
                materia_id INT NULL,
                materia_nome VARCHAR(180) NOT NULL,
                materia_ref VARCHAR(180) NOT NULL,
                ordem_linha INT NOT NULL DEFAULT 0,
                colunas_json TEXT NULL,
                notas_json TEXT NULL,
                media_final DECIMAL(8,2) NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_boletim_resultados_aluno (aluno_id),
                KEY idx_boletim_resultados_regra (regra_id),
                KEY idx_boletim_resultados_lookup (regra_id, aluno_id, periodo_ref),
                CONSTRAINT fk_boletim_resultados_regra FOREIGN KEY (regra_id) REFERENCES boletim_regras(id) ON DELETE CASCADE,
                CONSTRAINT fk_boletim_resultados_aluno FOREIGN KEY (aluno_id) REFERENCES alunos(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $this->ensureBoletimResultadoColumn('materia_ref', "ALTER TABLE boletim_resultados_gerados ADD COLUMN materia_ref VARCHAR(180) NOT NULL DEFAULT '' AFTER materia_nome");
        // preview=1 indica que a linha veio da tela "Simular" do admin e NÃO deve ser exposta a aluno/pais/coordenação.
        // preview=0 (default) é o boletim oficial, gerado pelo botão "Gerar boletins de todos os alunos vinculados".
        $this->ensureBoletimResultadoColumn('preview', "ALTER TABLE boletim_resultados_gerados ADD COLUMN preview TINYINT(1) NOT NULL DEFAULT 0 AFTER media_final");
        $this->ensureBoletimResultadoPreviewIndex();
        $this->ensureBoletimResultadoMateriaIdNullable();
        $this->ensureBoletimResultadoNoUniqueByMateriaRef();

        // Log de execuções de "Gerar boletins" — auditoria de quem gerou, quando e o impacto.
        $this->db->query(
            "CREATE TABLE IF NOT EXISTS boletim_log_geracoes (
                id INT NOT NULL AUTO_INCREMENT,
                regra_id INT NOT NULL,
                periodo_ref VARCHAR(20) NOT NULL,
                usuario_id INT NULL,
                usuario_nome VARCHAR(150) NULL,
                alunos_processados INT NOT NULL DEFAULT 0,
                linhas_geradas INT NOT NULL DEFAULT 0,
                erros INT NOT NULL DEFAULT 0,
                alunos_mudanca_significativa INT NOT NULL DEFAULT 0,
                detalhes_json TEXT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_boletim_log_geracoes_regra (regra_id, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $this->ensurePeriodoRefWidth();
        $this->ensureSchemaVersionamento();

        // Observação do boletim por aluno (escrita pela coordenação, exibida no PDF).
        $this->db->query(
            "CREATE TABLE IF NOT EXISTS boletim_observacoes (
                id INT NOT NULL AUTO_INCREMENT,
                aluno_id INT NOT NULL,
                conteudo TEXT NULL,
                updated_by INT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uk_boletim_observacoes_aluno (aluno_id),
                CONSTRAINT fk_boletim_observacoes_aluno FOREIGN KEY (aluno_id) REFERENCES alunos(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $this->ensureObservacaoVersoes();
    }

    private function ensureObservacaoVersoes(): void
    {
        $this->db->query(
            "CREATE TABLE IF NOT EXISTS boletim_observacao_versoes (
                id INT NOT NULL AUTO_INCREMENT,
                aluno_id INT NOT NULL,
                conteudo TEXT NOT NULL,
                usuario_id INT NULL,
                usuario_nome VARCHAR(150) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_boletim_obs_versoes_aluno (aluno_id, id),
                CONSTRAINT fk_boletim_obs_versoes_aluno FOREIGN KEY (aluno_id) REFERENCES alunos(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $this->db->query(
            "CREATE TABLE IF NOT EXISTS boletim_observacao_log (
                id INT NOT NULL AUTO_INCREMENT,
                aluno_id INT NOT NULL,
                acao VARCHAR(30) NOT NULL,
                usuario_id INT NULL,
                usuario_nome VARCHAR(150) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_boletim_obs_log_aluno (aluno_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    public function getObservacaoCoordenacao(int $alunoId): ?array
    {
        if ($alunoId <= 0) {
            return null;
        }
        $row = $this->db->fetch(
            "SELECT id, aluno_id, conteudo, updated_by, updated_at
             FROM boletim_observacoes
             WHERE aluno_id = :aluno_id
             LIMIT 1",
            ['aluno_id' => $alunoId]
        );
        return $row ?: null;
    }

    /**
     * Alunos do escopo que têm observação atual preenchida no boletim.
     *
     * @param list<int> $alunoIds
     * @return array<int, true> mapa aluno_id => true
     */
    public function mapaAlunosComObservacao(array $alunoIds): array
    {
        $ids = [];
        foreach ($alunoIds as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if ($ids === []) {
            return [];
        }
        $ids = array_values($ids);
        $params = [];
        $placeholders = [];
        foreach ($ids as $i => $id) {
            $chave = 'id' . $i;
            $placeholders[] = ':' . $chave;
            $params[$chave] = $id;
        }
        $rows = $this->db->fetchAll(
            'SELECT aluno_id
             FROM boletim_observacoes
             WHERE aluno_id IN (' . implode(',', $placeholders) . ')
               AND conteudo IS NOT NULL
               AND TRIM(conteudo) <> \'\'',
            $params
        );
        $mapa = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $alunoId = (int) ($row['aluno_id'] ?? 0);
            if ($alunoId > 0) {
                $mapa[$alunoId] = true;
            }
        }

        return $mapa;
    }

    public function saveObservacaoCoordenacao(int $alunoId, string $conteudo, ?int $userId = null, string $usuarioNome = ''): bool
    {
        if ($alunoId <= 0) {
            return false;
        }
        $conteudo = $this->limitarObservacao($conteudo);
        if ($conteudo === '') {
            return $this->limparObservacaoCoordenacao($alunoId, $userId, $usuarioNome);
        }

        $existente = $this->getObservacaoCoordenacao($alunoId);
        $anterior = trim((string) ($existente['conteudo'] ?? ''));
        if ($anterior === $conteudo) {
            return true;
        }

        $usuarioId = $userId !== null && $userId > 0 ? $userId : null;
        if ($anterior !== '') {
            $this->preservarTextoComoVersao($alunoId, $anterior, $usuarioId, $usuarioNome);
        }
        if ($existente) {
            $this->db->update(
                "UPDATE boletim_observacoes
                 SET conteudo = :conteudo,
                     updated_by = :updated_by,
                     updated_at = NOW()
                 WHERE id = :id",
                [
                    'conteudo' => $conteudo,
                    'updated_by' => $usuarioId,
                    'id' => (int) $existente['id'],
                ]
            );
        } else {
            $this->db->insert(
                "INSERT INTO boletim_observacoes (aluno_id, conteudo, updated_by)
                 VALUES (:aluno_id, :conteudo, :updated_by)",
                [
                    'aluno_id' => $alunoId,
                    'conteudo' => $conteudo,
                    'updated_by' => $usuarioId,
                ]
            );
        }
        $this->gravarVersaoObservacao($alunoId, $conteudo, $usuarioId, $usuarioNome);
        $this->gravarLogObservacao($alunoId, 'salvou', $usuarioId, $usuarioNome);

        return true;
    }

    /**
     * Tira o texto do boletim atual e mantém as versões já escritas.
     */
    public function limparObservacaoCoordenacao(int $alunoId, ?int $userId = null, string $usuarioNome = ''): bool
    {
        if ($alunoId <= 0) {
            return false;
        }
        $existente = $this->getObservacaoCoordenacao($alunoId);
        $anterior = $this->limitarObservacao((string) ($existente['conteudo'] ?? ''));
        if ($anterior === '') {
            return true;
        }
        $usuarioId = $userId !== null && $userId > 0 ? $userId : null;
        $this->preservarTextoComoVersao($alunoId, $anterior, $usuarioId, $usuarioNome);
        $this->db->update(
            "UPDATE boletim_observacoes
             SET conteudo = '',
                 updated_by = :updated_by,
                 updated_at = NOW()
             WHERE aluno_id = :aluno_id",
            [
                'updated_by' => $usuarioId,
                'aluno_id' => $alunoId,
            ]
        );
        $this->gravarLogObservacao($alunoId, 'limpou', $usuarioId, $usuarioNome);

        return true;
    }

    /**
     * Apaga o histórico escrito. O registro de quem fez isso permanece no log.
     */
    public function excluirVersoesObservacao(int $alunoId, ?int $userId = null, string $usuarioNome = ''): bool
    {
        if ($alunoId <= 0) {
            return false;
        }
        $usuarioId = $userId !== null && $userId > 0 ? $userId : null;
        $this->db->query(
            "DELETE FROM boletim_observacao_versoes WHERE aluno_id = :aluno_id",
            ['aluno_id' => $alunoId]
        );
        $existente = $this->getObservacaoCoordenacao($alunoId);
        if ($existente) {
            $this->db->update(
                "UPDATE boletim_observacoes
                 SET conteudo = '',
                     updated_by = :updated_by,
                     updated_at = NOW()
                 WHERE aluno_id = :aluno_id",
                [
                    'updated_by' => $usuarioId,
                    'aluno_id' => $alunoId,
                ]
            );
        }
        $this->gravarLogObservacao($alunoId, 'excluiu_versoes', $usuarioId, $usuarioNome);

        return true;
    }

    /**
     * @return list<array{conteudo:string,usuario_nome:string,criado_em:string}>
     */
    public function listarVersoesObservacao(int $alunoId): array
    {
        if ($alunoId <= 0) {
            return [];
        }
        $rows = $this->db->fetchAll(
            "SELECT conteudo, usuario_nome, created_at
             FROM boletim_observacao_versoes
             WHERE aluno_id = :aluno_id
             ORDER BY id DESC
             LIMIT 50",
            ['aluno_id' => $alunoId]
        ) ?: [];

        return $this->formatarVersoesObservacao($rows);
    }

    /**
     * @return list<array{acao:string,rotulo:string,usuario_nome:string,criado_em:string}>
     */
    public function listarLogObservacao(int $alunoId): array
    {
        if ($alunoId <= 0) {
            return [];
        }
        $rows = $this->db->fetchAll(
            "SELECT acao, usuario_nome, created_at
             FROM boletim_observacao_log
             WHERE aluno_id = :aluno_id
             ORDER BY id DESC
             LIMIT 80",
            ['aluno_id' => $alunoId]
        ) ?: [];

        return $this->formatarLogObservacao($rows);
    }

    /**
     * @param list<int> $alunoIds
     * @return array<int, list<array{conteudo:string,usuario_nome:string,criado_em:string}>>
     */
    public function listarVersoesObservacaoPorAlunos(array $alunoIds): array
    {
        return $this->listarHistoricoObservacaoPorAlunos($alunoIds, 'versoes');
    }

    /**
     * @param list<int> $alunoIds
     * @return array<int, list<array{acao:string,rotulo:string,usuario_nome:string,criado_em:string}>>
     */
    public function listarLogObservacaoPorAlunos(array $alunoIds): array
    {
        return $this->listarHistoricoObservacaoPorAlunos($alunoIds, 'log');
    }

    /**
     * @param list<int> $alunoIds
     * @return array<int, list<array<string,string>>>
     */
    private function listarHistoricoObservacaoPorAlunos(array $alunoIds, string $tipo): array
    {
        $ids = [];
        foreach ($alunoIds as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if ($ids === []) {
            return [];
        }
        $params = [];
        $placeholders = [];
        foreach (array_values($ids) as $i => $id) {
            $chave = 'a' . $i;
            $placeholders[] = ':' . $chave;
            $params[$chave] = $id;
        }
        $tabela = $tipo === 'log' ? 'boletim_observacao_log' : 'boletim_observacao_versoes';
        $colunas = $tipo === 'log'
            ? 'aluno_id, acao, usuario_nome, created_at'
            : 'aluno_id, conteudo, usuario_nome, created_at';
        $rows = $this->db->fetchAll(
            "SELECT {$colunas}
             FROM {$tabela}
             WHERE aluno_id IN (" . implode(',', $placeholders) . ")
             ORDER BY id DESC",
            $params
        ) ?: [];
        $porAluno = [];
        foreach ($rows as $row) {
            $alunoId = (int) ($row['aluno_id'] ?? 0);
            if ($alunoId <= 0) {
                continue;
            }
            if (!isset($porAluno[$alunoId])) {
                $porAluno[$alunoId] = [];
            }
            if (count($porAluno[$alunoId]) >= ($tipo === 'log' ? 80 : 50)) {
                continue;
            }
            $porAluno[$alunoId][] = $row;
        }
        $out = [];
        foreach ($porAluno as $alunoId => $lista) {
            $out[$alunoId] = $tipo === 'log'
                ? $this->formatarLogObservacao($lista)
                : $this->formatarVersoesObservacao($lista);
        }

        return $out;
    }

    private function preservarTextoComoVersao(int $alunoId, string $conteudo, ?int $usuarioId, string $usuarioNome): void
    {
        $ultima = $this->db->fetch(
            "SELECT conteudo
             FROM boletim_observacao_versoes
             WHERE aluno_id = :aluno_id
             ORDER BY id DESC
             LIMIT 1",
            ['aluno_id' => $alunoId]
        );
        if (is_array($ultima) && trim((string) ($ultima['conteudo'] ?? '')) === $conteudo) {
            return;
        }
        $this->gravarVersaoObservacao($alunoId, $conteudo, $usuarioId, $usuarioNome);
    }

    private function gravarVersaoObservacao(int $alunoId, string $conteudo, ?int $usuarioId, string $usuarioNome): void
    {
        $this->db->insert(
            "INSERT INTO boletim_observacao_versoes (aluno_id, conteudo, usuario_id, usuario_nome)
             VALUES (:aluno_id, :conteudo, :usuario_id, :usuario_nome)",
            [
                'aluno_id' => $alunoId,
                'conteudo' => $conteudo,
                'usuario_id' => $usuarioId,
                'usuario_nome' => $this->nomeUsuarioObservacao($usuarioNome),
            ]
        );
    }

    private function gravarLogObservacao(int $alunoId, string $acao, ?int $usuarioId, string $usuarioNome): void
    {
        $this->db->insert(
            "INSERT INTO boletim_observacao_log (aluno_id, acao, usuario_id, usuario_nome)
             VALUES (:aluno_id, :acao, :usuario_id, :usuario_nome)",
            [
                'aluno_id' => $alunoId,
                'acao' => $acao,
                'usuario_id' => $usuarioId,
                'usuario_nome' => $this->nomeUsuarioObservacao($usuarioNome),
            ]
        );
    }

    private function limitarObservacao(string $conteudo): string
    {
        $conteudo = trim($conteudo);
        if (mb_strlen($conteudo, 'UTF-8') > 5000) {
            $conteudo = mb_substr($conteudo, 0, 5000, 'UTF-8');
        }

        return $conteudo;
    }

    private function nomeUsuarioObservacao(string $nome): ?string
    {
        $nome = trim($nome);
        if ($nome === '') {
            return null;
        }
        if (mb_strlen($nome, 'UTF-8') > 150) {
            $nome = mb_substr($nome, 0, 150, 'UTF-8');
        }

        return $nome;
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @return list<array{conteudo:string,usuario_nome:string,criado_em:string}>
     */
    private function formatarVersoesObservacao(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'conteudo' => (string) ($row['conteudo'] ?? ''),
                'usuario_nome' => (string) ($row['usuario_nome'] ?? ''),
                'criado_em' => $this->formatarDataObservacao($row['created_at'] ?? null),
            ];
        }

        return $out;
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @return list<array{acao:string,rotulo:string,usuario_nome:string,criado_em:string}>
     */
    private function formatarLogObservacao(array $rows): array
    {
        $rotulos = [
            'salvou' => 'Salvou',
            'limpou' => 'Apagou a observação atual',
            'excluiu_versoes' => 'Apagou todas as versões',
        ];
        $out = [];
        foreach ($rows as $row) {
            $acao = (string) ($row['acao'] ?? '');
            $out[] = [
                'acao' => $acao,
                'rotulo' => $rotulos[$acao] ?? $acao,
                'usuario_nome' => (string) ($row['usuario_nome'] ?? ''),
                'criado_em' => $this->formatarDataObservacao($row['created_at'] ?? null),
            ];
        }

        return $out;
    }

    private function formatarDataObservacao($valor): string
    {
        $texto = trim((string) $valor);
        if ($texto === '') {
            return '';
        }
        $ts = strtotime($texto);

        return $ts ? date('d/m/Y H:i', $ts) : $texto;
    }

    /**
     * Lista os boletins gerados no sistema (agrupados por aluno+regra+período) para
     * a tela administrativa de inspeção/limpeza. Retorna uma página simples
     * (LIMIT/OFFSET) com metadados úteis para o admin.
     *
     * Filtros suportados em $filters:
     *  - regra_id   (int)   restringe a uma regra
     *  - aluno_id   (int)   restringe a um aluno
     *  - aluno_q    (string) busca por nome/RA do aluno (LIKE)
     *  - exibir_em  ('boletim'|'notas')
     *  - preview    ('0'|'1'|'all'); default 'all'
     *
     * @return array{rows: array<int, array<string, mixed>>, total: int}
     */
    /**
     * Mesmos filtros da listagem de boletins gerados.
     *
     * @param array<string,mixed> $filters
     * @return array{0:string,1:array<string,mixed>}
     */
    private function whereBoletinsGeradosAdmin(array $filters): array
    {
        $where = ['1=1'];
        $params = [];

        $regraId = isset($filters['regra_id']) ? (int) $filters['regra_id'] : 0;
        if ($regraId > 0) {
            $where[] = 'g.regra_id = :regra_id';
            $params['regra_id'] = $regraId;
        }
        $boletimId = isset($filters['boletim_id']) ? (int) $filters['boletim_id'] : 0;
        if ($boletimId > 0 && $this->hasColumn('boletim_regras', 'boletim_id')) {
            $where[] = 'r.boletim_id = :boletim_id';
            $params['boletim_id'] = $boletimId;
        }
        $alunoId = isset($filters['aluno_id']) ? (int) $filters['aluno_id'] : 0;
        if ($alunoId > 0) {
            $where[] = 'g.aluno_id = :aluno_id';
            $params['aluno_id'] = $alunoId;
        }
        $exibirEm = strtolower(trim((string) ($filters['exibir_em'] ?? '')));
        if (in_array($exibirEm, ['boletim', 'notas'], true)) {
            $where[] = 'r.exibir_em = :exibir_em';
            $params['exibir_em'] = $exibirEm;
        }
        $previewFilter = strtolower(trim((string) ($filters['preview'] ?? 'all')));
        if ($previewFilter === '0' || $previewFilter === '1') {
            $where[] = 'g.preview = :preview_flag';
            $params['preview_flag'] = (int) $previewFilter;
        }
        $vigenteFilter = strtolower(trim((string) ($filters['vigente'] ?? '1')));
        if (
            $previewFilter !== '1'
            && ($vigenteFilter === '0' || $vigenteFilter === '1')
            && $this->hasColumn('boletim_resultados_gerados', 'vigente')
        ) {
            $where[] = 'g.vigente = :vigente_flag';
            $params['vigente_flag'] = (int) $vigenteFilter;
        }
        $alunoQ = trim((string) ($filters['aluno_q'] ?? ''));
        if ($alunoQ !== '') {
            $where[] = '(a.nome LIKE :aluno_q_nome OR a.ra LIKE :aluno_q_ra)';
            $params['aluno_q_nome'] = '%' . $alunoQ . '%';
            $params['aluno_q_ra'] = '%' . $alunoQ . '%';
        }
        $atualizadoDe = trim((string) ($filters['atualizado_de'] ?? ''));
        if ($atualizadoDe !== '') {
            $atualizadoDe = $this->normalizarDataHoraIntervalo($atualizadoDe, false);
            if ($atualizadoDe !== null) {
                $where[] = 'g.updated_at >= :atualizado_de';
                $params['atualizado_de'] = $atualizadoDe;
            }
        }
        $atualizadoAte = trim((string) ($filters['atualizado_ate'] ?? ''));
        if ($atualizadoAte !== '') {
            $atualizadoAte = $this->normalizarDataHoraIntervalo($atualizadoAte, true);
            if ($atualizadoAte !== null) {
                $where[] = 'g.updated_at <= :atualizado_ate';
                $params['atualizado_ate'] = $atualizadoAte;
            }
        }

        return [implode(' AND ', $where), $params];
    }

    public function listGeneratedBoletinsAdmin(int $limit = 50, int $offset = 0, array $filters = []): array
    {
        $limit = max(1, min(500, $limit));
        $offset = max(0, $offset);

        [$whereSql, $params] = $this->whereBoletinsGeradosAdmin($filters);

        $versaoSelect = $this->hasColumn('boletim_resultados_gerados', 'versao')
            ? 'MAX(g.versao) AS versao,'
            : '1 AS versao,';
        $bimestreSelect = $this->hasColumn('boletim_regras', 'bimestre')
            ? 'r.bimestre AS regra_bimestre,'
            : 'NULL AS regra_bimestre,';
        $anoSelect = $this->hasColumn('boletim_regras', 'ano_letivo')
            ? 'r.ano_letivo AS regra_ano_letivo,'
            : 'NULL AS regra_ano_letivo,';
        $vigenteSelect = $this->hasColumn('boletim_resultados_gerados', 'vigente')
            ? 'MAX(CASE WHEN g.preview = 0 THEN g.vigente ELSE 0 END) AS vigente,'
            : '1 AS vigente,';
        $groupExtra = '';
        if ($this->hasColumn('boletim_regras', 'bimestre')) {
            $groupExtra .= ', r.bimestre';
        }
        if ($this->hasColumn('boletim_regras', 'ano_letivo')) {
            $groupExtra .= ', r.ano_letivo';
        }
        $rows = $this->db->fetchAll(
            "SELECT
                g.regra_id,
                g.aluno_id,
                g.periodo_ref,
                MAX(g.preview) AS preview,
                MIN(g.data_inicio) AS data_inicio,
                MAX(g.data_fim) AS data_fim,
                COUNT(*) AS linhas_qtd,
                {$versaoSelect}
                {$vigenteSelect}
                {$bimestreSelect}
                {$anoSelect}
                MAX(g.updated_at) AS updated_at,
                r.nome AS regra_nome,
                r.codigo AS regra_codigo,
                r.exibir_em,
                a.nome AS aluno_nome,
                a.ra AS aluno_ra,
                t.nome AS turma_nome
             FROM boletim_resultados_gerados g
             INNER JOIN boletim_regras r ON r.id = g.regra_id
             INNER JOIN alunos a ON a.id = g.aluno_id
             LEFT JOIN turmas t ON t.id = a.turma_id
             WHERE {$whereSql}
             GROUP BY g.regra_id, g.aluno_id, g.periodo_ref, r.nome, r.codigo, r.exibir_em{$groupExtra}, a.nome, a.ra, t.nome
             ORDER BY updated_at DESC, g.aluno_id ASC, g.regra_id ASC, g.periodo_ref ASC
             LIMIT {$limit} OFFSET {$offset}",
            $params
        ) ?: [];

        $totalRow = $this->db->fetch(
            "SELECT COUNT(*) AS total FROM (
                SELECT g.regra_id, g.aluno_id, g.periodo_ref
                FROM boletim_resultados_gerados g
                INNER JOIN boletim_regras r ON r.id = g.regra_id
                INNER JOIN alunos a ON a.id = g.aluno_id
                WHERE {$whereSql}
                GROUP BY g.regra_id, g.aluno_id, g.periodo_ref
             ) sub",
            $params
        );
        $total = (int) ($totalRow['total'] ?? 0);

        return ['rows' => $this->anexarVersoesNasLinhas($rows), 'total' => $total];
    }

    /**
     * Boletins do filtro, com todas as matérias e notas da versão listada.
     *
     * @param array<string,mixed> $filters
     * @return list<array<string,mixed>>
     */
    public function listarNotasExportacaoGerados(array $filters): array
    {
        [$whereSql, $params] = $this->whereBoletinsGeradosAdmin($filters);
        $versaoSel = $this->hasColumn('boletim_resultados_gerados', 'versao')
            ? 'g.versao'
            : '1 AS versao';
        $rows = $this->db->fetchAll(
            "SELECT
                g.regra_id,
                g.aluno_id,
                g.periodo_ref,
                {$versaoSel},
                g.preview,
                g.data_inicio,
                g.data_fim,
                g.materia_id,
                g.materia_nome,
                g.ordem_linha,
                g.colunas_json,
                g.notas_json,
                r.nome AS regra_nome,
                r.codigo AS regra_codigo,
                r.bimestre AS regra_bimestre,
                r.ano_letivo AS regra_ano_letivo,
                r.exibir_em,
                r.decimal_places,
                a.nome AS aluno_nome,
                a.ra AS aluno_ra,
                t.nome AS turma_nome
             FROM boletim_resultados_gerados g
             INNER JOIN boletim_regras r ON r.id = g.regra_id
             INNER JOIN alunos a ON a.id = g.aluno_id
             LEFT JOIN turmas t ON t.id = a.turma_id
             WHERE {$whereSql}
             ORDER BY a.nome ASC, r.nome ASC, g.periodo_ref ASC, g.ordem_linha ASC, g.id ASC
             LIMIT 80001",
            $params
        ) ?: [];

        $truncado = count($rows) > 80000;
        if ($truncado) {
            $rows = array_slice($rows, 0, 80000);
        }

        $boletins = [];
        foreach ($rows as $r) {
            $chave = (int) ($r['regra_id'] ?? 0) . '|' . (int) ($r['aluno_id'] ?? 0) . '|' . (string) ($r['periodo_ref'] ?? '') . '|' . (int) ($r['versao'] ?? 1);
            if (!isset($boletins[$chave])) {
                $colsRaw = trim((string) ($r['colunas_json'] ?? ''));
                $decCols = $colsRaw !== '' ? json_decode($colsRaw, true) : [];
                $boletins[$chave] = [
                    'aluno' => (string) ($r['aluno_nome'] ?? ''),
                    'ra' => (string) ($r['aluno_ra'] ?? ''),
                    'turma' => (string) ($r['turma_nome'] ?? ''),
                    'regra_id' => (int) ($r['regra_id'] ?? 0),
                    'regra' => (string) ($r['regra_nome'] ?? ''),
                    'regra_codigo' => (string) ($r['regra_codigo'] ?? ''),
                    'bimestre' => isset($r['regra_bimestre']) && $r['regra_bimestre'] !== null && $r['regra_bimestre'] !== ''
                        ? (int) $r['regra_bimestre']
                        : null,
                    'ano_letivo' => isset($r['regra_ano_letivo']) && $r['regra_ano_letivo'] !== null && $r['regra_ano_letivo'] !== ''
                        ? (int) $r['regra_ano_letivo']
                        : null,
                    'periodo' => (string) ($r['periodo_ref'] ?? ''),
                    'data_inicio' => (string) ($r['data_inicio'] ?? ''),
                    'data_fim' => (string) ($r['data_fim'] ?? ''),
                    'versao' => (int) ($r['versao'] ?? 1),
                    'exibir_em' => (string) ($r['exibir_em'] ?? ''),
                    'decimal_places' => $this->normalizeDecimalPlaces((int) ($r['decimal_places'] ?? 2)),
                    'preview' => (int) ($r['preview'] ?? 0),
                    'colunas' => is_array($decCols) ? $decCols : [],
                    'linhas' => [],
                ];
            }
            $notasRaw = trim((string) ($r['notas_json'] ?? ''));
            $decNotas = $notasRaw !== '' ? json_decode($notasRaw, true) : [];
            $boletins[$chave]['linhas'][] = [
                'materia_id' => (int) ($r['materia_id'] ?? 0),
                'materia' => (string) ($r['materia_nome'] ?? 'Sem matéria'),
                'notas' => is_array($decNotas) ? $decNotas : [],
            ];
        }
        foreach ($boletins as $chaveBol => $bol) {
            $boletins[$chaveBol]['linhas'] = $this->filtrarLinhasSemFilhasOcultas(
                (int) ($bol['regra_id'] ?? 0),
                is_array($bol['linhas'] ?? null) ? $bol['linhas'] : []
            );
        }

        return [
            'boletins' => array_values($boletins),
            'truncado' => $truncado,
        ];
    }

    /**
     * Retorna o boletim gerado (colunas + linhas) para um par (aluno, regra) e período
     * específico, com a mesma forma esperada pelo partial `partials/boletins_gerados.php`.
     * Diferente de getGeneratedBoletimByAlunoAndRegra, NÃO filtra por preview nem
     * vis_aluno/vis_pais/vis_coordenacao — é uma visão administrativa pura.
     *
     * \Sem $versao: mostra a vigente (oficial). \Com $versao: snapshot histórico daquela versão.
     */
    public function getGeneratedBoletimAdmin(int $alunoId, int $regraId, string $periodoRef, ?int $versao = null): ?array
    {
        if ($alunoId <= 0 || $regraId <= 0) {
            return null;
        }
        $periodoRef = trim($periodoRef);
        if ($periodoRef === '') {
            return null;
        }

        $params = [
            'aluno_id' => $alunoId,
            'regra_id' => $regraId,
            'periodo_ref' => $periodoRef,
        ];
        $extra = '';
        if ($versao !== null && $versao > 0 && $this->hasColumn('boletim_resultados_gerados', 'versao')) {
            $extra = ' AND g.preview = 0 AND g.versao = :versao';
            $params['versao'] = $versao;
        } elseif ($this->hasColumn('boletim_resultados_gerados', 'vigente')) {
            $extra = ' AND ((g.preview = 0 AND g.vigente = 1) OR (g.preview = 1 AND NOT EXISTS (
                SELECT 1 FROM boletim_resultados_gerados g2
                WHERE g2.aluno_id = g.aluno_id AND g2.regra_id = g.regra_id
                  AND g2.periodo_ref = g.periodo_ref AND g2.preview = 0 AND g2.vigente = 1
                LIMIT 1
            )))';
        }

        $rows = $this->db->fetchAll(
            "SELECT g.*, r.nome AS regra_nome, r.codigo AS regra_codigo, r.exibir_em, r.decimal_places,
                    r.bimestre AS regra_bimestre, r.ano_letivo AS regra_ano_letivo,
                    a.nome AS aluno_nome, a.ra AS aluno_ra, t.nome AS turma_nome
             FROM boletim_resultados_gerados g
             INNER JOIN boletim_regras r ON r.id = g.regra_id
             INNER JOIN alunos a ON a.id = g.aluno_id
             LEFT JOIN turmas t ON t.id = a.turma_id
             WHERE g.aluno_id = :aluno_id
               AND g.regra_id = :regra_id
               AND g.periodo_ref = :periodo_ref
               {$extra}
             ORDER BY g.ordem_linha ASC, g.id ASC",
            $params
        ) ?: [];

        if (!$rows) {
            return null;
        }

        $first = $rows[0];
        $evento = [
            'regra_id' => (int) ($first['regra_id'] ?? 0),
            'regra_nome' => (string) ($first['regra_nome'] ?? 'Evento'),
            'regra_codigo' => (string) ($first['regra_codigo'] ?? ''),
            'exibir_em' => (string) ($first['exibir_em'] ?? 'boletim'),
            'decimal_places' => $this->normalizeDecimalPlaces((int) ($first['decimal_places'] ?? 2)),
            'periodo_ref' => (string) ($first['periodo_ref'] ?? ''),
            'data_inicio' => (string) ($first['data_inicio'] ?? ''),
            'data_fim' => (string) ($first['data_fim'] ?? ''),
            'updated_at' => (string) ($first['updated_at'] ?? ''),
            'preview' => (int) ($first['preview'] ?? 0),
            'id' => (int) ($first['id'] ?? 0),
            'geracao_id' => (int) ($first['geracao_id'] ?? 0),
            'versao' => (int) ($first['versao'] ?? 1),
            'vigente' => (int) ($first['vigente'] ?? 1),
            'aluno_id' => (int) ($first['aluno_id'] ?? 0),
            'aluno_nome' => (string) ($first['aluno_nome'] ?? ''),
            'aluno_ra' => (string) ($first['aluno_ra'] ?? ''),
            'turma_nome' => (string) ($first['turma_nome'] ?? ''),
            'bimestre' => isset($first['regra_bimestre']) && $first['regra_bimestre'] !== null && $first['regra_bimestre'] !== ''
                ? (int) $first['regra_bimestre']
                : null,
            'ano_letivo' => isset($first['regra_ano_letivo']) && $first['regra_ano_letivo'] !== null && $first['regra_ano_letivo'] !== ''
                ? (int) $first['regra_ano_letivo']
                : null,
            'colunas' => [],
            'linhas' => [],
        ];
        $colsRaw = trim((string) ($first['colunas_json'] ?? ''));
        $decCols = $colsRaw !== '' ? json_decode($colsRaw, true) : [];
        if (is_array($decCols)) {
            $evento['colunas'] = $decCols;
        }
        foreach ($rows as $r) {
            $notasRaw = trim((string) ($r['notas_json'] ?? ''));
            $decNotas = $notasRaw !== '' ? json_decode($notasRaw, true) : [];
            $evento['linhas'][] = [
                'materia_id' => (int) ($r['materia_id'] ?? 0),
                'materia_nome' => (string) ($r['materia_nome'] ?? 'Sem matéria'),
                'notas' => is_array($decNotas) ? $decNotas : [],
            ];
        }
        $evento['linhas'] = $this->filtrarLinhasSemFilhasOcultas($regraId, $evento['linhas']);
        return $evento;
    }

    /**
     * Normaliza uma data/hora vinda de filtro para usar em comparação com DATETIME.
     * Aceita "YYYY-MM-DD" (expande para 00:00:00 ou 23:59:59 conforme $endOfDay)
     * ou "YYYY-MM-DD HH:\MM[:\SS]" / "YYYY-MM-DDTHH:\MM[:\SS]". Retorna null se inválido.
     */
    private function normalizarDataHoraIntervalo(string $value, bool $endOfDay): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $value = str_replace('T', ' ', $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $value . ($endOfDay ? ' 23:59:59' : ' 00:00:00');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value)) {
            return $value . ':' . ($endOfDay ? '59' : '00');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value)) {
            return $value;
        }
        return null;
    }

    /**
     * Remove em lote vários boletins gerados (combinação aluno+regra+periodo).
     * Cada item do array deve ter as chaves aluno_id, regra_id e periodo_ref.
     * Retorna ['removidos' => int, 'itens' => int] com a contagem.
     */
    public function deleteGeneratedResultsLote(array $itens): array
    {
        $itensValidos = 0;
        $removidos = 0;
        foreach ($itens as $item) {
            if (!is_array($item)) { continue; }
            $alunoId = (int) ($item['aluno_id'] ?? 0);
            $regraId = (int) ($item['regra_id'] ?? 0);
            $periodoRef = trim((string) ($item['periodo_ref'] ?? ''));
            if ($alunoId <= 0 || $regraId <= 0 || $periodoRef === '') { continue; }
            $itensValidos++;
            $removidos += $this->deleteGeneratedResultForPeriodo($alunoId, $regraId, $periodoRef);
        }
        return ['removidos' => $removidos, 'itens' => $itensValidos];
    }

    /**
     * Remove resultados gerados de um período específico (aluno+regra+periodo).
     */
    public function deleteGeneratedResultForPeriodo(int $alunoId, int $regraId, string $periodoRef): int
    {
        $periodoRef = trim($periodoRef);
        if ($alunoId <= 0 || $regraId <= 0 || $periodoRef === '') {
            return 0;
        }
        try {
            $deleted = $this->db->delete(
                "DELETE FROM boletim_resultados_gerados
                 WHERE aluno_id = :aluno_id AND regra_id = :regra_id AND periodo_ref = :periodo_ref",
                [
                    'aluno_id' => $alunoId,
                    'regra_id' => $regraId,
                    'periodo_ref' => $periodoRef,
                ]
            );
            return is_int($deleted) ? $deleted : (int) ($deleted ?? 0);
        } catch (\Throwable $e) {
            error_log('BoletimConfig deleteGeneratedResultForPeriodo a=' . $alunoId . ' r=' . $regraId . ' p=' . $periodoRef . ': ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Remove TODOS os resultados gerados (preview e oficiais, em qualquer período)
     * de um aluno para uma regra de boletim específica. Útil para a coordenação
     * limpar manualmente um boletim que ficou "preso" na visão do aluno.
     *
     * Retorna o número de linhas removidas.
     */
    public function deleteGeneratedResultsForAluno(int $alunoId, int $regraId): int
    {
        if ($alunoId <= 0 || $regraId <= 0) {
            return 0;
        }
        try {
            $deleted = $this->db->delete(
                "DELETE FROM boletim_resultados_gerados
                 WHERE aluno_id = :aluno_id AND regra_id = :regra_id",
                [
                    'aluno_id' => $alunoId,
                    'regra_id' => $regraId,
                ]
            );
            return is_int($deleted) ? $deleted : (int) ($deleted ?? 0);
        } catch (\Throwable $e) {
            error_log('BoletimConfig deleteGeneratedResultsForAluno aluno=' . $alunoId . ' regra=' . $regraId . ': ' . $e->getMessage());
            return 0;
        }
    }

    private function ensureSchemaVersionamento(): void
    {
        $this->db->query(
            "CREATE TABLE IF NOT EXISTS boletim_geracoes (
                id INT NOT NULL AUTO_INCREMENT,
                regra_id INT NOT NULL,
                periodo_ref VARCHAR(60) NOT NULL,
                versao INT NOT NULL DEFAULT 1,
                vigente TINYINT(1) NOT NULL DEFAULT 1,
                modo VARCHAR(40) NOT NULL DEFAULT 'gerar',
                usuario_id INT NULL,
                usuario_nome VARCHAR(150) NULL,
                alunos_processados INT NOT NULL DEFAULT 0,
                alunos_preservados INT NOT NULL DEFAULT 0,
                linhas_geradas INT NOT NULL DEFAULT 0,
                erros INT NOT NULL DEFAULT 0,
                alunos_mudanca_significativa INT NOT NULL DEFAULT 0,
                detalhes_json TEXT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uk_boletim_geracoes_regra_periodo_versao (regra_id, periodo_ref, versao),
                KEY idx_boletim_geracoes_regra_vigente (regra_id, periodo_ref, vigente),
                CONSTRAINT fk_boletim_geracoes_regra FOREIGN KEY (regra_id) REFERENCES boletim_regras(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $this->db->query(
            "CREATE TABLE IF NOT EXISTS boletim_alunos_travados (
                id INT NOT NULL AUTO_INCREMENT,
                regra_id INT NOT NULL,
                aluno_id INT NOT NULL,
                periodo_ref VARCHAR(60) NOT NULL,
                motivo VARCHAR(255) NULL,
                usuario_id INT NULL,
                usuario_nome VARCHAR(150) NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uk_boletim_alunos_travados (regra_id, aluno_id, periodo_ref),
                KEY idx_boletim_alunos_travados_regra (regra_id, periodo_ref),
                CONSTRAINT fk_boletim_alunos_travados_regra FOREIGN KEY (regra_id) REFERENCES boletim_regras(id) ON DELETE CASCADE,
                CONSTRAINT fk_boletim_alunos_travados_aluno FOREIGN KEY (aluno_id) REFERENCES alunos(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $this->ensureBoletimResultadoColumn('geracao_id', "ALTER TABLE boletim_resultados_gerados ADD COLUMN geracao_id INT NULL DEFAULT NULL AFTER preview");
        $this->ensureBoletimResultadoColumn('versao', "ALTER TABLE boletim_resultados_gerados ADD COLUMN versao INT NOT NULL DEFAULT 1 AFTER geracao_id");
        $this->ensureBoletimResultadoColumn('vigente', "ALTER TABLE boletim_resultados_gerados ADD COLUMN vigente TINYINT(1) NOT NULL DEFAULT 1 AFTER versao");

        try {
            $row = $this->db->fetch(
                "SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'boletim_resultados_gerados'
                   AND INDEX_NAME = 'idx_boletim_resultados_vigente'
                 LIMIT 1"
            );
            if (!$row) {
                $this->db->query(
                    "ALTER TABLE boletim_resultados_gerados
                     ADD INDEX idx_boletim_resultados_vigente (regra_id, aluno_id, periodo_ref, vigente, preview)"
                );
            }
        } catch (\Throwable $e) {
            error_log('BoletimConfig idx vigente: ' . $e->getMessage());
        }

        try {
            $row = $this->db->fetch(
                "SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'boletim_resultados_gerados'
                   AND INDEX_NAME = 'idx_boletim_resultados_geracao'
                 LIMIT 1"
            );
            if (!$row) {
                $this->db->query(
                    "ALTER TABLE boletim_resultados_gerados
                     ADD INDEX idx_boletim_resultados_geracao (geracao_id)"
                );
            }
        } catch (\Throwable $e) {
            error_log('BoletimConfig idx geracao: ' . $e->getMessage());
        }

        try {
            $fk = $this->db->fetch(
                "SELECT 1 FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'boletim_resultados_gerados'
                   AND CONSTRAINT_NAME = 'fk_boletim_resultados_geracao'
                   AND CONSTRAINT_TYPE = 'FOREIGN KEY'
                 LIMIT 1"
            );
            if (!$fk) {
                $this->db->query(
                    "ALTER TABLE boletim_resultados_gerados
                     ADD CONSTRAINT fk_boletim_resultados_geracao
                     FOREIGN KEY (geracao_id) REFERENCES boletim_geracoes(id) ON DELETE SET NULL"
                );
            }
        } catch (\Throwable $e) {
            error_log('BoletimConfig fk geracao: ' . $e->getMessage());
        }

        $this->db->query(
            "CREATE TABLE IF NOT EXISTS boletim_config_versoes (
                id INT NOT NULL AUTO_INCREMENT,
                regra_id INT NOT NULL,
                versao INT NOT NULL,
                snapshot_json MEDIUMTEXT NOT NULL,
                usuario_id INT NULL,
                usuario_nome VARCHAR(150) NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uk_boletim_config_versoes (regra_id, versao),
                KEY idx_boletim_config_versoes_regra (regra_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    /**
     * Guarda a configuração atual da regra. Cada salvamento vira uma versão nova.
     */
    public function gravarVersaoConfiguracao(int $regraId, int $usuarioId = 0, string $usuarioNome = ''): int
    {
        if ($regraId <= 0) {
            return 0;
        }
        $this->ensureSchemaVersionamento();
        $regra = $this->getRuleById($regraId);
        if (!is_array($regra)) {
            return 0;
        }
        $json = json_encode($this->montarSnapshotConfiguracao($regra), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || $json === '') {
            return 0;
        }
        $row = $this->db->fetch(
            'SELECT COALESCE(MAX(versao), 0) AS versao FROM boletim_config_versoes WHERE regra_id = :regra_id',
            ['regra_id' => $regraId]
        );
        $versao = (int) ($row['versao'] ?? 0) + 1;
        $this->db->insert(
            'INSERT INTO boletim_config_versoes (regra_id, versao, snapshot_json, usuario_id, usuario_nome)
             VALUES (:regra_id, :versao, :snapshot_json, :usuario_id, :usuario_nome)',
            [
                'regra_id' => $regraId,
                'versao' => $versao,
                'snapshot_json' => $json,
                'usuario_id' => $usuarioId > 0 ? $usuarioId : null,
                'usuario_nome' => $usuarioNome !== '' ? mb_substr($usuarioNome, 0, 150) : null,
            ]
        );

        return $versao;
    }

    /**
     * @return list<array{id:int,versao:int,criado_em:string,usuario_nome:string}>
     */
    public function listarVersoesConfiguracao(int $regraId, int $limite = 12): array
    {
        if ($regraId <= 0) {
            return [];
        }
        $this->ensureSchemaVersionamento();
        $limite = max(1, min($limite, 30));
        $rows = $this->db->fetchAll(
            'SELECT id, versao, usuario_nome, created_at
             FROM boletim_config_versoes
             WHERE regra_id = :regra_id
             ORDER BY versao DESC, id DESC
             LIMIT ' . $limite,
            ['regra_id' => $regraId]
        ) ?: [];
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $ts = strtotime((string) ($row['created_at'] ?? ''));
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'versao' => (int) ($row['versao'] ?? 0),
                'criado_em' => $ts !== false ? date('d/m/Y H:i', $ts) : '',
                'usuario_nome' => trim((string) ($row['usuario_nome'] ?? '')),
            ];
        }

        return $out;
    }

    /**
     * A geração de notas nasce logo depois da versão da configuração.
     * O ID e o número exibidos são os da configuração, para as duas listas baterem.
     *
     * @return array{id:int,versao:int,created_at:string}
     */
    public function casarVersaoConfig(int $regraId, string $criadoEmNota): array
    {
        $tsNota = strtotime($criadoEmNota);
        if ($regraId <= 0 || $tsNota === false) {
            return [];
        }
        $escolhida = [];
        $primeiraDepois = [];
        foreach ($this->versoesConfigParaCasar($regraId) as $cv) {
            $ts = strtotime($cv['created_at']);
            if ($ts === false) {
                continue;
            }
            if ($ts <= $tsNota) {
                $escolhida = $cv;
                continue;
            }
            if ($primeiraDepois === [] && $ts <= $tsNota + 30) {
                $primeiraDepois = $cv;
            }
        }

        return $escolhida !== [] ? $escolhida : $primeiraDepois;
    }

    /**
     * @return list<array{id:int,versao:int,created_at:string}>
     */
    private function versoesConfigParaCasar(int $regraId): array
    {
        if (isset($this->configVersoesCasarCache[$regraId])) {
            return $this->configVersoesCasarCache[$regraId];
        }
        $this->ensureSchemaVersionamento();
        $rows = $this->db->fetchAll(
            'SELECT id, versao, created_at
             FROM boletim_config_versoes
             WHERE regra_id = :regra_id
             ORDER BY created_at ASC, id ASC',
            ['regra_id' => $regraId]
        ) ?: [];
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'versao' => (int) ($row['versao'] ?? 0),
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }

        return $this->configVersoesCasarCache[$regraId] = $out;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function obterSnapshotConfiguracao(int $regraId, int $versaoId): ?array
    {
        if ($regraId <= 0 || $versaoId <= 0) {
            return null;
        }
        $this->ensureSchemaVersionamento();
        $row = $this->db->fetch(
            'SELECT snapshot_json, versao FROM boletim_config_versoes WHERE id = :id AND regra_id = :regra_id LIMIT 1',
            ['id' => $versaoId, 'regra_id' => $regraId]
        );
        if (!is_array($row)) {
            return null;
        }
        $snap = json_decode((string) ($row['snapshot_json'] ?? ''), true);
        if (!is_array($snap)) {
            return null;
        }
        $snap['versao'] = (int) ($row['versao'] ?? 0);

        return $snap;
    }

    /**
     * @param array<string,mixed> $regra
     * @return array<string,mixed>
     */
    private function montarSnapshotConfiguracao(array $regra): array
    {
        $componentes = [];
        foreach ((array) ($regra['componentes'] ?? []) as $componente) {
            if (!is_array($componente)) {
                continue;
            }
            $cfg = $componente['config_json'] ?? null;
            if (is_array($cfg)) {
                $cfg = json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            $componentes[] = [
                'codigo' => (string) ($componente['codigo'] ?? ''),
                'nome' => (string) ($componente['nome'] ?? ''),
                'source_type' => (string) ($componente['source_type'] ?? 'provas_sistema'),
                'calc_type' => (string) ($componente['calc_type'] ?? 'media'),
                'peso' => (float) ($componente['peso'] ?? 1),
                'filtro_titulo' => (string) ($componente['filtro_titulo'] ?? ''),
                'bloco_id' => !empty($componente['bloco_id']) ? (int) $componente['bloco_id'] : null,
                'blocos_ids' => $componente['blocos_ids'] ?? null,
                'config_json' => is_string($cfg) ? $cfg : null,
                'materia_id' => !empty($componente['materia_id']) ? (int) $componente['materia_id'] : null,
                'materias_ids' => $componente['materias_ids'] ?? null,
                'materia_unica' => !empty($componente['materia_unica']) ? 1 : 0,
                'materia_unica_modo' => (string) ($componente['materia_unica_modo'] ?? 'soma'),
                'usar_percentual' => !empty($componente['usar_percentual']) ? 1 : 0,
                'escala_max' => (float) ($componente['escala_max'] ?? 10),
                'obrigatorio' => !empty($componente['obrigatorio']) ? 1 : 0,
            ];
        }

        return [
            'nome' => (string) ($regra['nome'] ?? ''),
            'codigo' => (string) ($regra['codigo'] ?? ''),
            'descricao_curta' => (string) ($regra['descricao_curta'] ?? ''),
            'formula_final' => (string) ($regra['formula_final'] ?? ''),
            'formula_materias_json' => (string) ($regra['formula_materias_json'] ?? ''),
            'extras_json' => is_string($regra['extras_json'] ?? null) ? (string) $regra['extras_json'] : null,
            'materias_ids' => (string) ($regra['materias_ids'] ?? '[]'),
            'series_ids' => (string) ($regra['series_ids'] ?? '[]'),
            'turmas_ids' => (string) ($regra['turmas_ids'] ?? '[]'),
            'exibir_em' => (string) ($regra['exibir_em'] ?? 'notas'),
            'finalidade' => (string) ($regra['finalidade'] ?? 'oficial'),
            'boletim_id' => (int) ($regra['boletim_id'] ?? 0),
            'ano_letivo' => (int) ($regra['ano_letivo'] ?? 0),
            'bimestre' => (int) ($regra['bimestre'] ?? 0),
            'vis_aluno' => (int) ($regra['vis_aluno'] ?? 1),
            'vis_pais' => (int) ($regra['vis_pais'] ?? 1),
            'vis_coordenacao' => (int) ($regra['vis_coordenacao'] ?? 1),
            'round_mode' => (string) ($regra['round_mode'] ?? 'none'),
            'decimal_places' => $this->normalizeDecimalPlaces((int) ($regra['decimal_places'] ?? 2)),
            'default_data_inicio' => (string) ($regra['default_data_inicio'] ?? ''),
            'default_data_fim' => (string) ($regra['default_data_fim'] ?? ''),
            'nota_minima_aprovacao' => $regra['nota_minima_aprovacao'] ?? null,
            'usar_resultado_aprovacao' => (int) ($regra['usar_resultado_aprovacao'] ?? 1),
            'componentes' => $componentes,
        ];
    }

    private function ensureBoletimResultadoPreviewIndex(): void
    {
        try {
            $row = $this->db->fetch(
                "SELECT 1
                 FROM INFORMATION_SCHEMA.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'boletim_resultados_gerados'
                   AND INDEX_NAME = 'idx_boletim_resultados_preview'
                 LIMIT 1"
            );
            if ($row) {
                return;
            }
            $this->db->query(
                "ALTER TABLE boletim_resultados_gerados
                 ADD INDEX idx_boletim_resultados_preview (regra_id, aluno_id, periodo_ref, preview)"
            );
        } catch (\Throwable $e) {
            error_log('BoletimConfig ensureBoletimResultadoPreviewIndex: ' . $e->getMessage());
        }
    }

    public function getActiveRule(): ?array
    {
        $regra = $this->db->fetch(
            "SELECT * FROM boletim_regras WHERE ativo = 1 ORDER BY updated_at DESC, id DESC LIMIT 1"
        );

        if (!$regra) {
            return null;
        }

        $regra['componentes'] = $this->db->fetchAll(
            "SELECT * FROM boletim_componentes WHERE regra_id = :regra_id AND ativo = 1 ORDER BY ordem ASC, id ASC",
            ['regra_id' => (int) $regra['id']]
        );

        return $regra;
    }

    public function getRuleById(int $ruleId): ?array
    {
        if ($ruleId <= 0) {
            return null;
        }
        $regra = $this->db->fetch(
            "SELECT * FROM boletim_regras WHERE id = :id AND ativo = 1 LIMIT 1",
            ['id' => $ruleId]
        );
        if (!$regra) {
            return null;
        }
        $regra['componentes'] = $this->db->fetchAll(
            "SELECT * FROM boletim_componentes WHERE regra_id = :regra_id AND ativo = 1 ORDER BY ordem ASC, id ASC",
            ['regra_id' => (int) $regra['id']]
        );

        return $regra;
    }

    public function atualizarNome(int $regraId, string $nome): void
    {
        if ($regraId <= 0) {
            return;
        }
        $nome = mb_substr(trim($nome), 0, 150, 'UTF-8');
        if ($nome === '') {
            return;
        }
        $this->db->update(
            'UPDATE boletim_regras SET nome = :nome WHERE id = :id AND ativo = 1',
            [
                'nome' => $nome,
                'id' => $regraId,
            ]
        );
    }

    public function saveRule(
        string $nome,
        string $formulaFinal,
        array $componentes,
        ?int $regraId = null,
        ?string $descricaoCurta = null,
        ?string $materiasIdsJson = null,
        ?string $formulaMateriasJson = null,
        ?string $codigo = null,
        ?string $seriesIdsJson = null,
        ?string $turmasIdsJson = null,
        string $exibirEm = 'boletim',
        ?int $anoLetivo = null,
        ?int $bimestre = null,
        int $visAluno = 1,
        int $visPais = 1,
        int $visCoordenacao = 1,
        string $roundMode = 'none',
        int $decimalPlaces = 2,
        ?string $defaultDataInicio = null,
        ?string $defaultDataFim = null,
        ?float $notaMinimaAprovacao = null,
        int $usarResultadoAprovacao = 1,
        ?string $extrasJson = null,
        string $finalidade = 'oficial'
    ): int
    {
        $this->db->beginTransaction();

        try {
            if ($regraId !== null && $regraId > 0) {
                $this->db->update(
                    "UPDATE boletim_regras
                     SET nome = :nome, codigo = :codigo, descricao_curta = :descricao_curta, formula_final = :formula_final, formula_materias_json = :formula_materias_json, extras_json = :extras_json, materias_ids = :materias_ids, series_ids = :series_ids, turmas_ids = :turmas_ids, exibir_em = :exibir_em, finalidade = :finalidade, ano_letivo = :ano_letivo, bimestre = :bimestre, nota_minima_aprovacao = :nota_minima_aprovacao, usar_resultado_aprovacao = :usar_resultado_aprovacao, vis_aluno = :vis_aluno, vis_pais = :vis_pais, vis_coordenacao = :vis_coordenacao, round_mode = :round_mode, decimal_places = :decimal_places, default_data_inicio = :default_data_inicio, default_data_fim = :default_data_fim, ativo = 1
                     WHERE id = :id",
                    [
                        'nome' => $nome,
                        'codigo' => $this->normalizeRuleCode($codigo, $nome),
                        'descricao_curta' => $this->trimNullableVarchar($descricaoCurta, 255),
                        'formula_final' => $formulaFinal !== '' ? $formulaFinal : null,
                        'formula_materias_json' => $this->trimConfigJson($formulaMateriasJson),
                        'extras_json' => $this->trimConfigJson($extrasJson),
                        'materias_ids' => $this->trimConfigJson($materiasIdsJson),
                        'series_ids' => $this->trimConfigJson($seriesIdsJson),
                        'turmas_ids' => $this->trimConfigJson($turmasIdsJson),
                        'exibir_em' => $this->normalizeExibirEm($exibirEm),
                        'finalidade' => $this->normalizeFinalidade($finalidade),
                        'ano_letivo' => $this->normalizeAnoLetivo($anoLetivo),
                        'bimestre' => $this->normalizeBimestre($bimestre),
                        'nota_minima_aprovacao' => $this->normalizeNotaMinimaAprovacao($notaMinimaAprovacao),
                        'usar_resultado_aprovacao' => $usarResultadoAprovacao ? 1 : 0,
                        'vis_aluno' => $visAluno ? 1 : 0,
                        'vis_pais' => $visPais ? 1 : 0,
                        'vis_coordenacao' => $visCoordenacao ? 1 : 0,
                        'round_mode' => $this->normalizeRoundMode($roundMode),
                        'decimal_places' => $this->normalizeDecimalPlaces($decimalPlaces),
                        'default_data_inicio' => $defaultDataInicio,
                        'default_data_fim' => $defaultDataFim,
                        'id' => $regraId,
                    ]
                );
            } else {
                $regraId = (int) $this->db->insert(
                    "INSERT INTO boletim_regras (nome, codigo, descricao_curta, formula_final, formula_materias_json, extras_json, materias_ids, series_ids, turmas_ids, exibir_em, finalidade, ano_letivo, bimestre, nota_minima_aprovacao, usar_resultado_aprovacao, vis_aluno, vis_pais, vis_coordenacao, round_mode, decimal_places, default_data_inicio, default_data_fim, ativo)
                     VALUES (:nome, :codigo, :descricao_curta, :formula_final, :formula_materias_json, :extras_json, :materias_ids, :series_ids, :turmas_ids, :exibir_em, :finalidade, :ano_letivo, :bimestre, :nota_minima_aprovacao, :usar_resultado_aprovacao, :vis_aluno, :vis_pais, :vis_coordenacao, :round_mode, :decimal_places, :default_data_inicio, :default_data_fim, 1)",
                    [
                        'nome' => $nome,
                        'codigo' => $this->normalizeRuleCode($codigo, $nome),
                        'descricao_curta' => $this->trimNullableVarchar($descricaoCurta, 255),
                        'formula_final' => $formulaFinal !== '' ? $formulaFinal : null,
                        'formula_materias_json' => $this->trimConfigJson($formulaMateriasJson),
                        'extras_json' => $this->trimConfigJson($extrasJson),
                        'materias_ids' => $this->trimConfigJson($materiasIdsJson),
                        'series_ids' => $this->trimConfigJson($seriesIdsJson),
                        'turmas_ids' => $this->trimConfigJson($turmasIdsJson),
                        'exibir_em' => $this->normalizeExibirEm($exibirEm),
                        'finalidade' => $this->normalizeFinalidade($finalidade),
                        'ano_letivo' => $this->normalizeAnoLetivo($anoLetivo),
                        'bimestre' => $this->normalizeBimestre($bimestre),
                        'nota_minima_aprovacao' => $this->normalizeNotaMinimaAprovacao($notaMinimaAprovacao),
                        'usar_resultado_aprovacao' => $usarResultadoAprovacao ? 1 : 0,
                        'vis_aluno' => $visAluno ? 1 : 0,
                        'vis_pais' => $visPais ? 1 : 0,
                        'vis_coordenacao' => $visCoordenacao ? 1 : 0,
                        'round_mode' => $this->normalizeRoundMode($roundMode),
                        'decimal_places' => $this->normalizeDecimalPlaces($decimalPlaces),
                        'default_data_inicio' => $defaultDataInicio,
                        'default_data_fim' => $defaultDataFim,
                    ]
                );
            }

            // Mantém múltiplos eventos ativos simultaneamente.
            // Cada evento novo/edição já grava ativo=1 no próprio registro.

            $this->db->delete(
                "DELETE FROM boletim_componentes WHERE regra_id = :regra_id",
                ['regra_id' => $regraId]
            );

            foreach ($componentes as $idx => $componente) {
                $codigo = trim((string) ($componente['codigo'] ?? ''));
                $nomeComp = trim((string) ($componente['nome'] ?? ''));
                if ($codigo === '' || $nomeComp === '') {
                    continue;
                }

                $this->db->insert(
                    "INSERT INTO boletim_componentes
                    (regra_id, codigo, nome, source_type, calc_type, peso, filtro_titulo, bloco_id, blocos_ids, config_json, materia_id, materias_ids, materia_unica, materia_unica_modo, usar_percentual, escala_max, obrigatorio, ativo, ordem)
                    VALUES
                    (:regra_id, :codigo, :nome, :source_type, :calc_type, :peso, :filtro_titulo, :bloco_id, :blocos_ids, :config_json, :materia_id, :materias_ids, :materia_unica, :materia_unica_modo, :usar_percentual, :escala_max, :obrigatorio, 1, :ordem)",
                    [
                        'regra_id' => $regraId,
                        'codigo' => $codigo,
                        'nome' => $nomeComp,
                        'source_type' => $this->normalizeSourceTypeForSave($componente['source_type'] ?? 'provas_sistema'),
                        'calc_type' => $this->normalizeCalcType($componente['calc_type'] ?? 'media'),
                        'peso' => (float) ($componente['peso'] ?? 1),
                        'filtro_titulo' => trim((string) ($componente['filtro_titulo'] ?? '')) ?: null,
                        'bloco_id' => !empty($componente['bloco_id']) ? (int) $componente['bloco_id'] : null,
                        'blocos_ids' => $this->trimBlocosIdsCsv($componente['blocos_ids'] ?? null),
                        'config_json' => $this->trimConfigJson($componente['config_json'] ?? null),
                        'materia_id' => !empty($componente['materia_id']) ? (int) $componente['materia_id'] : null,
                        'materias_ids' => $this->trimConfigJson($componente['materias_ids'] ?? null),
                        'materia_unica' => !empty($componente['materia_unica']) ? 1 : 0,
                        'materia_unica_modo' => $this->normalizeMateriaUnicaModo($componente['materia_unica_modo'] ?? null),
                        'usar_percentual' => !empty($componente['usar_percentual']) ? 1 : 0,
                        'escala_max' => max(0.01, (float) ($componente['escala_max'] ?? 10)),
                        'obrigatorio' => !empty($componente['obrigatorio']) ? 1 : 0,
                        'ordem' => (int) $idx,
                    ]
                );
            }

            $this->db->commit();
            return (int) $regraId;
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function getRuleByCode(string $codigo): ?array
    {
        $codigo = trim($codigo);
        if ($codigo === '') {
            return null;
        }
        if (array_key_exists($codigo, $this->regraPorCodigoCache)) {
            return $this->regraPorCodigoCache[$codigo];
        }
        $regra = $this->db->fetch(
            "SELECT * FROM boletim_regras WHERE codigo = :codigo AND ativo = 1 ORDER BY updated_at DESC, id DESC LIMIT 1",
            ['codigo' => $codigo]
        );
        if (!$regra) {
            $this->regraPorCodigoCache[$codigo] = null;
            return null;
        }
        $regra['componentes'] = $this->db->fetchAll(
            "SELECT * FROM boletim_componentes WHERE regra_id = :regra_id AND ativo = 1 ORDER BY ordem ASC, id ASC",
            ['regra_id' => (int) $regra['id']]
        );
        $this->regraPorCodigoCache[$codigo] = $regra;

        return $regra;
    }

    public function listRulesCatalog(int $limit = 300): array
    {
        $limit = max(1, min($limit, 1000));
        return $this->db->fetchAll(
            "SELECT id, nome, codigo, updated_at, ativo, bimestre, series_ids
             FROM boletim_regras
             WHERE ativo = 1
               AND codigo IS NOT NULL AND codigo <> ''
             ORDER BY updated_at DESC, id DESC
             LIMIT {$limit}"
        ) ?: [];
    }

    /**
     * Lista todos os eventos de boletim ativos com os campos usados na tela de listagem.
     */
    public function listAllRules(int $limit = 300): array
    {
        $limit = max(1, min($limit, 1000));
        $selFinalidade = $this->hasColumn('boletim_regras', 'finalidade')
            ? 'finalidade'
            : "'oficial' AS finalidade";
        $selBoletimId = $this->hasColumn('boletim_regras', 'boletim_id')
            ? 'boletim_id'
            : 'NULL AS boletim_id';
        $selExtras = $this->hasColumn('boletim_regras', 'extras_json')
            ? 'extras_json'
            : 'NULL AS extras_json';
        return $this->db->fetchAll(
            "SELECT id, nome, codigo, descricao_curta, exibir_em, {$selFinalidade}, {$selBoletimId}, {$selExtras}, ano_letivo, bimestre, series_ids, turmas_ids, vis_aluno, vis_pais, vis_coordenacao, updated_at
             FROM boletim_regras
             WHERE ativo = 1
             ORDER BY updated_at DESC, id DESC
             LIMIT {$limit}"
        ) ?: [];
    }

    /**
     * Data/hora da última geração em massa ("Gerar boletins") por regra_id.
     * @return array<int, string> regra_id => updated_at mais recente em boletim_resultados_gerados
     */
    public function getUltimaGeracaoPorRegra(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT regra_id, MAX(updated_at) AS ultima_geracao
             FROM boletim_resultados_gerados
             GROUP BY regra_id"
        ) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $rid = (int) ($r['regra_id'] ?? 0);
            if ($rid > 0) {
                $out[$rid] = (string) ($r['ultima_geracao'] ?? '');
            }
        }
        return $out;
    }

    /**
     * Último job de geração em massa por regra (fila ai_jobs, tipo boletim_gerar).
     *
     * @return array<int, array{job_id:int,status:string,error:string,created_at:string,completed_at:string,mensagem:string}>
     */
    public function mapearStatusGeracaoAssincrona(): array
    {
        if (!$this->db->tableExists('ai_jobs')) {
            return [];
        }

        $rows = $this->db->fetchAll(
            "SELECT id, status, payload, error_message, created_at, completed_at, result
             FROM ai_jobs
             WHERE job_type = :tipo
             ORDER BY id DESC
             LIMIT 80",
            ['tipo' => 'boletim_gerar']
        ) ?: [];

        $out = [];
        foreach ($rows as $row) {
            $payload = json_decode((string) ($row['payload'] ?? ''), true);
            $regraId = (int) ($payload['regra_id'] ?? 0);
            if ($regraId <= 0 || isset($out[$regraId])) {
                continue;
            }
            $result = json_decode((string) ($row['result'] ?? ''), true);
            $out[$regraId] = [
                'job_id' => (int) ($row['id'] ?? 0),
                'status' => (string) ($row['status'] ?? ''),
                'error' => (string) ($row['error_message'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'completed_at' => (string) ($row['completed_at'] ?? ''),
                'mensagem' => is_array($result) ? (string) ($result['mensagem'] ?? '') : '',
            ];
        }

        return $out;
    }

    public function temGeracaoEmAndamento(int $regraId): bool
    {
        if ($regraId <= 0 || !$this->db->tableExists('ai_jobs')) {
            return false;
        }
        $row = $this->db->fetch(
            "SELECT id
             FROM ai_jobs
             WHERE job_type = :tipo
               AND status IN ('pending', 'processing')
               AND CAST(JSON_UNQUOTE(JSON_EXTRACT(payload, '$.regra_id')) AS UNSIGNED) = :regra
             LIMIT 1",
            ['tipo' => 'boletim_gerar', 'regra' => $regraId]
        );

        return is_array($row) && (int) ($row['id'] ?? 0) > 0;
    }

    /**
     * @param list<int> $ids
     * @return array<int, array{job_id:int,status:string,error:string,mensagem:string}>
     */
    public function statusJobsGeracaoPorIds(array $ids): array
    {
        if (!$this->db->tableExists('ai_jobs')) {
            return [];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }

        $params = ['tipo' => 'boletim_gerar'];
        $placeholders = [];
        foreach ($ids as $i => $id) {
            $key = 'id' . $i;
            $placeholders[] = ':' . $key;
            $params[$key] = $id;
        }

        $rows = $this->db->fetchAll(
            'SELECT id, status, error_message, result
             FROM ai_jobs
             WHERE job_type = :tipo AND id IN (' . implode(',', $placeholders) . ')',
            $params
        ) ?: [];

        $out = [];
        foreach ($rows as $row) {
            $result = json_decode((string) ($row['result'] ?? ''), true);
            $jobId = (int) ($row['id'] ?? 0);
            $out[$jobId] = [
                'job_id' => $jobId,
                'status' => (string) ($row['status'] ?? ''),
                'error' => (string) ($row['error_message'] ?? ''),
                'mensagem' => is_array($result) ? (string) ($result['mensagem'] ?? '') : '',
                'progresso_feitos' => is_array($result) ? (int) ($result['progresso_feitos'] ?? 0) : 0,
                'progresso_total' => is_array($result) ? (int) ($result['progresso_total'] ?? 0) : 0,
                'progresso_passo' => is_array($result) ? (string) ($result['progresso_passo'] ?? '') : '',
            ];
        }

        return $out;
    }

    /**
     * Grava uma linha de auditoria de execução de "Gerar boletins".
     */
    public function registrarLogGeracao(
        int $regraId,
        string $periodoRef,
        ?int $usuarioId,
        ?string $usuarioNome,
        int $alunosProcessados,
        int $linhasGeradas,
        int $erros,
        int $alunosMudancaSignificativa,
        array $detalhes = []
    ): void {
        $this->db->insert(
            "INSERT INTO boletim_log_geracoes
            (regra_id, periodo_ref, usuario_id, usuario_nome, alunos_processados, linhas_geradas, erros, alunos_mudanca_significativa, detalhes_json)
            VALUES (:regra_id, :periodo_ref, :usuario_id, :usuario_nome, :alunos_processados, :linhas_geradas, :erros, :alunos_mudanca, :detalhes_json)",
            [
                'regra_id' => $regraId,
                'periodo_ref' => substr(trim($periodoRef), 0, 60),
                'usuario_id' => $usuarioId,
                'usuario_nome' => $usuarioNome !== null ? mb_substr($usuarioNome, 0, 150, 'UTF-8') : null,
                'alunos_processados' => $alunosProcessados,
                'linhas_geradas' => $linhasGeradas,
                'erros' => $erros,
                'alunos_mudanca' => $alunosMudancaSignificativa,
                'detalhes_json' => $detalhes !== [] ? json_encode($detalhes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            ]
        );
    }

    /**
     * Últimas gerações de um evento, mais recente primeiro.
     */
    public function getLogsGeracaoPorRegra(int $regraId, int $limit = 10): array
    {
        $limit = max(1, min($limit, 50));
        return $this->db->fetchAll(
            "SELECT * FROM boletim_log_geracoes
             WHERE regra_id = :regra_id
             ORDER BY created_at DESC
             LIMIT {$limit}",
            ['regra_id' => $regraId]
        ) ?: [];
    }

    /**
     * Garante no máximo uma geração vigente por regra (independente do periodo_ref).
     * Mantém a mais recente; as demais passam a histórico (vigente = 0).
     * Usar na geração em lote — não chamar em GET de relatório.
     *
     * @return int Linhas de resultado afetadas
     */
    public function consolidarVigenteUnicaPorRegra(?int $regraId = null): int
    {
        if (!$this->hasColumn('boletim_resultados_gerados', 'vigente')) {
            return 0;
        }

        $params = [];
        $filtroRegra = '';
        if ($regraId !== null && $regraId > 0) {
            $filtroRegra = ' AND regra_id = :regra_id';
            $params['regra_id'] = $regraId;
        }

        $candidatos = $this->db->fetchAll(
            "SELECT regra_id, periodo_ref, MAX(updated_at) AS updated_at
             FROM boletim_resultados_gerados
             WHERE preview = 0 AND vigente = 1{$filtroRegra}
             GROUP BY regra_id, periodo_ref
             ORDER BY regra_id ASC, updated_at DESC, periodo_ref DESC",
            $params
        ) ?: [];

        $manterPorRegra = [];
        foreach ($candidatos as $row) {
            $rid = (int) ($row['regra_id'] ?? 0);
            if ($rid <= 0 || isset($manterPorRegra[$rid])) {
                continue;
            }
            $manterPorRegra[$rid] = (string) ($row['periodo_ref'] ?? '');
        }
        if ($manterPorRegra === []) {
            return 0;
        }

        $afetadas = 0;
        foreach ($manterPorRegra as $rid => $periodoKeep) {
            if ($periodoKeep === '') {
                continue;
            }
            $afetadas += (int) $this->db->update(
                "UPDATE boletim_resultados_gerados
                 SET vigente = 0
                 WHERE regra_id = :regra_id
                   AND preview = 0
                   AND vigente = 1
                   AND periodo_ref <> :periodo_ref",
                [
                    'regra_id' => (int) $rid,
                    'periodo_ref' => $periodoKeep,
                ]
            );
            if ($this->hasTable('boletim_geracoes') && $this->hasColumn('boletim_geracoes', 'vigente')) {
                $this->db->update(
                    "UPDATE boletim_geracoes
                     SET vigente = 0
                     WHERE regra_id = :regra_id
                       AND vigente = 1
                       AND periodo_ref <> :periodo_ref",
                    [
                        'regra_id' => (int) $rid,
                        'periodo_ref' => $periodoKeep,
                    ]
                );
            }
        }

        return $afetadas;
    }

    public function sqlFiltroVigente(string $alias = 'g'): string
    {
        if (!$this->hasColumn('boletim_resultados_gerados', 'vigente')) {
            return '';
        }
        $prefixo = $alias === '' ? '' : ($alias . '.');
        return " AND {$prefixo}vigente = 1";
    }

    public function criarGeracao(
        int $regraId,
        string $periodoRef,
        string $modo,
        ?int $usuarioId,
        ?string $usuarioNome
    ): ?int {
        if ($regraId <= 0 || !$this->hasTable('boletim_geracoes')) {
            return null;
        }
        $periodoRef = substr(trim($periodoRef), 0, 60);
        $modos = ['gerar', 'atualizar', 'atualizar_previa', 'aluno', 'edicao'];
        if (!in_array($modo, $modos, true)) {
            $modo = 'gerar';
        }

        $max = $this->db->fetch(
            "SELECT MAX(versao) AS max_versao
             FROM boletim_geracoes
             WHERE regra_id = :regra_id AND periodo_ref = :periodo_ref",
            ['regra_id' => $regraId, 'periodo_ref' => $periodoRef]
        );
        $versao = (int) ($max['max_versao'] ?? 0) + 1;

        $lote = in_array($modo, ['gerar', 'atualizar', 'atualizar_previa'], true);
        if ($lote) {
            $this->db->update(
                "UPDATE boletim_geracoes
                 SET vigente = 0
                 WHERE regra_id = :regra_id AND periodo_ref = :periodo_ref AND vigente = 1",
                ['regra_id' => $regraId, 'periodo_ref' => $periodoRef]
            );
            // Uma vigente por regra: gerações com outro intervalo de datas deixam de ser oficiais.
            $this->db->update(
                "UPDATE boletim_geracoes
                 SET vigente = 0
                 WHERE regra_id = :regra_id AND periodo_ref <> :periodo_ref AND vigente = 1",
                ['regra_id' => $regraId, 'periodo_ref' => $periodoRef]
            );
            // Limpa vigentes órfãs de RANGE antigo (mesma regra) antes do novo lote.
            $this->consolidarVigenteUnicaPorRegra($regraId);
        }

        $id = (int) $this->db->insert(
            "INSERT INTO boletim_geracoes
            (regra_id, periodo_ref, versao, vigente, modo, usuario_id, usuario_nome)
            VALUES (:regra_id, :periodo_ref, :versao, :vigente, :modo, :usuario_id, :usuario_nome)",
            [
                'regra_id' => $regraId,
                'periodo_ref' => $periodoRef,
                'versao' => $versao,
                'vigente' => $lote ? 1 : 0,
                'modo' => $modo,
                'usuario_id' => $usuarioId,
                'usuario_nome' => $usuarioNome !== null ? mb_substr($usuarioNome, 0, 150, 'UTF-8') : null,
            ]
        );

        return $id > 0 ? $id : null;
    }

    public function atualizarGeracaoTotais(
        int $geracaoId,
        int $processados,
        int $preservados,
        int $linhas,
        int $erros,
        int $mudanca,
        array $detalhes = []
    ): void {
        if ($geracaoId <= 0 || !$this->hasTable('boletim_geracoes')) {
            return;
        }
        $this->db->update(
            "UPDATE boletim_geracoes
             SET alunos_processados = :processados,
                 alunos_preservados = :preservados,
                 linhas_geradas = :linhas,
                 erros = :erros,
                 alunos_mudanca_significativa = :mudanca,
                 detalhes_json = :detalhes_json
             WHERE id = :id",
            [
                'id' => $geracaoId,
                'processados' => $processados,
                'preservados' => $preservados,
                'linhas' => $linhas,
                'erros' => $erros,
                'mudanca' => $mudanca,
                'detalhes_json' => $detalhes !== [] ? json_encode($detalhes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            ]
        );
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listarGeracoesPorRegra(int $regraId, string $periodoRef = '', int $limit = 20): array
    {
        if ($regraId <= 0 || !$this->hasTable('boletim_geracoes')) {
            return [];
        }
        $limit = max(1, min($limit, 50));
        $sql = "SELECT * FROM boletim_geracoes WHERE regra_id = :regra_id";
        $params = ['regra_id' => $regraId];
        if ($periodoRef !== '') {
            $sql .= " AND periodo_ref = :periodo_ref";
            $params['periodo_ref'] = substr(trim($periodoRef), 0, 60);
        }
        $sql .= " ORDER BY versao DESC, id DESC LIMIT {$limit}";

        $rows = $this->db->fetchAll($sql, $params) ?: [];
        foreach ($rows as &$geracao) {
            if (!is_array($geracao)) {
                continue;
            }
            $casada = $this->casarVersaoConfig($regraId, (string) ($geracao['created_at'] ?? ''));
            $geracao['config_id'] = (int) ($casada['id'] ?? 0);
            $geracao['config_versao'] = (int) ($casada['versao'] ?? 0);
        }
        unset($geracao);

        return $rows;
    }

    public function findGeracao(int $geracaoId): ?array
    {
        if ($geracaoId <= 0 || !$this->hasTable('boletim_geracoes')) {
            return null;
        }
        $row = $this->db->fetch(
            "SELECT * FROM boletim_geracoes WHERE id = :id LIMIT 1",
            ['id' => $geracaoId]
        );
        return $row ?: null;
    }

    /**
     * A versão escolhida volta a valer para aluno, pais e ficha.
     * As notas gravadas não são alteradas: só muda qual geração está vigente.
     */
    public function restaurarGeracaoComoVigente(int $geracaoId): bool
    {
        if ($geracaoId <= 0 || !$this->hasTable('boletim_geracoes') || !$this->hasColumn('boletim_resultados_gerados', 'vigente')) {
            return false;
        }
        $geracao = $this->findGeracao($geracaoId);
        if ($geracao === null) {
            return false;
        }
        $regraId = (int) ($geracao['regra_id'] ?? 0);
        if ($regraId <= 0 || !$this->hasColumn('boletim_resultados_gerados', 'geracao_id')) {
            return false;
        }
        $existe = $this->db->fetch(
            "SELECT 1 AS ok
             FROM boletim_resultados_gerados
             WHERE geracao_id = :geracao_id AND regra_id = :regra_id AND preview = 0
             LIMIT 1",
            ['geracao_id' => $geracaoId, 'regra_id' => $regraId]
        );
        if (!is_array($existe) || $existe === []) {
            return false;
        }

        $this->db->beginTransaction();
        try {
            $this->db->update(
                "UPDATE boletim_resultados_gerados
                 SET vigente = 0
                 WHERE regra_id = :regra_id AND preview = 0 AND vigente = 1",
                ['regra_id' => $regraId]
            );
            $this->db->update(
                "UPDATE boletim_resultados_gerados
                 SET vigente = 1
                 WHERE geracao_id = :geracao_id AND regra_id = :regra_id AND preview = 0",
                ['geracao_id' => $geracaoId, 'regra_id' => $regraId]
            );
            if ($this->hasColumn('boletim_geracoes', 'vigente')) {
                $this->db->update(
                    "UPDATE boletim_geracoes
                     SET vigente = 0
                     WHERE regra_id = :regra_id AND vigente = 1",
                    ['regra_id' => $regraId]
                );
                $this->db->update(
                    "UPDATE boletim_geracoes
                     SET vigente = 1
                     WHERE id = :id AND regra_id = :regra_id",
                    ['id' => $geracaoId, 'regra_id' => $regraId]
                );
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }

        return true;
    }

    /**
     * Alunos que participaram de uma geração (linhas gravadas naquele geracao_id).
     *
     * @return list<array{aluno_id:int,nome:string,versao:int,preservado:int}>
     */
    public function listarAlunosDaGeracao(int $geracaoId): array
    {
        if ($geracaoId <= 0 || !$this->hasColumn('boletim_resultados_gerados', 'geracao_id')) {
            return [];
        }
        $rows = $this->db->fetchAll(
            "SELECT g.aluno_id, a.nome, MAX(g.versao) AS versao
             FROM boletim_resultados_gerados g
             INNER JOIN alunos a ON a.id = g.aluno_id
             WHERE g.geracao_id = :geracao_id AND g.preview = 0
             GROUP BY g.aluno_id, a.nome
             ORDER BY a.nome ASC",
            ['geracao_id' => $geracaoId]
        ) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'aluno_id' => (int) ($r['aluno_id'] ?? 0),
                'nome' => (string) ($r['nome'] ?? ''),
                'versao' => (int) ($r['versao'] ?? 0),
                'preservado' => 0,
            ];
        }

        return $out;
    }

    /**
     * @return list<array{versao:int,vigente:int,geracao_id:?int,created_at:string,usuario_nome:?string,modo:?string}>
     */
    public function listarVersoesAluno(int $regraId, int $alunoId, string $periodoRef): array
    {
        if ($regraId <= 0 || $alunoId <= 0 || !$this->hasColumn('boletim_resultados_gerados', 'versao')) {
            return [];
        }
        $periodoRef = substr(trim($periodoRef), 0, 60);
        if ($periodoRef === '') {
            return [];
        }
        $joinGeracao = $this->hasTable('boletim_geracoes')
            ? 'LEFT JOIN boletim_geracoes ge ON ge.id = g.geracao_id'
            : '';
        $selectExtra = $this->hasTable('boletim_geracoes')
            ? ', MAX(ge.usuario_nome) AS usuario_nome, MAX(ge.modo) AS modo'
            : ', NULL AS usuario_nome, NULL AS modo';

        $rows = $this->db->fetchAll(
            "SELECT g.versao, MIN(g.id) AS id, MAX(g.vigente) AS vigente, MAX(g.geracao_id) AS geracao_id,
                    MIN(g.created_at) AS created_at {$selectExtra}
             FROM boletim_resultados_gerados g
             {$joinGeracao}
             WHERE g.regra_id = :regra_id AND g.aluno_id = :aluno_id
               AND g.periodo_ref = :periodo_ref AND g.preview = 0
             GROUP BY g.versao
             ORDER BY g.versao ASC",
            [
                'regra_id' => $regraId,
                'aluno_id' => $alunoId,
                'periodo_ref' => $periodoRef,
            ]
        ) ?: [];
        foreach ($rows as &$row) {
            if (!is_array($row)) {
                continue;
            }
            $casada = $this->casarVersaoConfig($regraId, (string) ($row['created_at'] ?? ''));
            $row['config_id'] = (int) ($casada['id'] ?? 0);
            $row['config_versao'] = (int) ($casada['versao'] ?? 0);
        }
        unset($row);

        return $rows;
    }

    /**
     * Anexa, em cada linha da listagem, as versões daquele aluno/período
     * com data e usuário de quem gravou.
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private function anexarVersoesNasLinhas(array $rows): array
    {
        if ($rows === [] || !$this->hasColumn('boletim_resultados_gerados', 'versao')) {
            foreach ($rows as &$row) {
                $row['versoes'] = [];
            }
            unset($row);
            return $rows;
        }

        $conds = [];
        $params = [];
        $i = 0;
        foreach ($rows as $row) {
            $i++;
            $conds[] = "(g.regra_id = :r{$i} AND g.aluno_id = :a{$i} AND g.periodo_ref = :p{$i})";
            $params["r{$i}"] = (int) ($row['regra_id'] ?? 0);
            $params["a{$i}"] = (int) ($row['aluno_id'] ?? 0);
            $params["p{$i}"] = (string) ($row['periodo_ref'] ?? '');
        }

        $joinGeracao = $this->hasTable('boletim_geracoes')
            ? 'LEFT JOIN boletim_geracoes ge ON ge.id = g.geracao_id'
            : '';
        $selectUsuario = $this->hasTable('boletim_geracoes')
            ? 'MAX(ge.usuario_nome) AS usuario_nome'
            : 'NULL AS usuario_nome';

        $eventos = $this->db->fetchAll(
            "SELECT g.regra_id, g.aluno_id, g.periodo_ref, g.versao,
                    MIN(g.id) AS id,
                    MAX(g.geracao_id) AS geracao_id,
                    MAX(g.vigente) AS vigente,
                    MIN(g.created_at) AS created_at,
                    {$selectUsuario}
             FROM boletim_resultados_gerados g
             {$joinGeracao}
             WHERE g.preview = 0 AND (" . implode(' OR ', $conds) . ")
             GROUP BY g.regra_id, g.aluno_id, g.periodo_ref, g.versao
             ORDER BY g.versao ASC",
            $params
        ) ?: [];

        $porChave = [];
        foreach ($eventos as $ev) {
            if (!is_array($ev)) {
                continue;
            }
            $casada = $this->casarVersaoConfig((int) ($ev['regra_id'] ?? 0), (string) ($ev['created_at'] ?? ''));
            $ev['config_id'] = (int) ($casada['id'] ?? 0);
            $ev['config_versao'] = (int) ($casada['versao'] ?? 0);
            $chave = (int) ($ev['regra_id'] ?? 0) . '|' . (int) ($ev['aluno_id'] ?? 0) . '|' . (string) ($ev['periodo_ref'] ?? '');
            $porChave[$chave][] = $ev;
        }
        foreach ($rows as &$row) {
            $chave = (int) ($row['regra_id'] ?? 0) . '|' . (int) ($row['aluno_id'] ?? 0) . '|' . (string) ($row['periodo_ref'] ?? '');
            $row['versoes'] = $porChave[$chave] ?? [];
        }
        unset($row);

        return $rows;
    }

    /**
     * @return list<int>
     */
    public function idsAlunosTravados(int $regraId, string $periodoRef): array
    {
        if ($regraId <= 0 || !$this->hasTable('boletim_alunos_travados')) {
            return [];
        }
        $periodoRef = substr(trim($periodoRef), 0, 60);
        if ($periodoRef === '') {
            return [];
        }
        $rows = $this->db->fetchAll(
            "SELECT aluno_id FROM boletim_alunos_travados
             WHERE regra_id = :regra_id AND periodo_ref = :periodo_ref",
            ['regra_id' => $regraId, 'periodo_ref' => $periodoRef]
        ) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $id = (int) ($r['aluno_id'] ?? 0);
            if ($id > 0) {
                $out[] = $id;
            }
        }

        return $out;
    }

    public function alunoEstaTravado(int $regraId, int $alunoId, string $periodoRef): bool
    {
        if ($regraId <= 0 || $alunoId <= 0 || !$this->hasTable('boletim_alunos_travados')) {
            return false;
        }
        $periodoRef = substr(trim($periodoRef), 0, 60);
        $row = $this->db->fetch(
            "SELECT 1 FROM boletim_alunos_travados
             WHERE regra_id = :regra_id AND aluno_id = :aluno_id AND periodo_ref = :periodo_ref
             LIMIT 1",
            ['regra_id' => $regraId, 'aluno_id' => $alunoId, 'periodo_ref' => $periodoRef]
        );

        return $row !== false && !empty($row);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listarAlunosTravados(int $regraId, string $periodoRef): array
    {
        if ($regraId <= 0 || !$this->hasTable('boletim_alunos_travados')) {
            return [];
        }
        $periodoRef = substr(trim($periodoRef), 0, 60);

        return $this->db->fetchAll(
            "SELECT t.aluno_id, t.motivo, t.usuario_nome, t.created_at, a.nome AS aluno_nome
             FROM boletim_alunos_travados t
             INNER JOIN alunos a ON a.id = t.aluno_id
             WHERE t.regra_id = :regra_id AND t.periodo_ref = :periodo_ref
             ORDER BY a.nome ASC",
            ['regra_id' => $regraId, 'periodo_ref' => $periodoRef]
        ) ?: [];
    }

    public function travarAluno(
        int $regraId,
        int $alunoId,
        string $periodoRef,
        ?string $motivo,
        ?int $usuarioId,
        ?string $usuarioNome
    ): bool {
        if ($regraId <= 0 || $alunoId <= 0 || !$this->hasTable('boletim_alunos_travados')) {
            return false;
        }
        $periodoRef = substr(trim($periodoRef), 0, 60);
        if ($periodoRef === '') {
            return false;
        }
        $motivo = $motivo !== null ? mb_substr(trim($motivo), 0, 255, 'UTF-8') : null;
        $this->db->query(
            "INSERT INTO boletim_alunos_travados
            (regra_id, aluno_id, periodo_ref, motivo, usuario_id, usuario_nome)
            VALUES (:regra_id, :aluno_id, :periodo_ref, :motivo, :usuario_id, :usuario_nome)
            ON DUPLICATE KEY UPDATE
                motivo = VALUES(motivo),
                usuario_id = VALUES(usuario_id),
                usuario_nome = VALUES(usuario_nome)",
            [
                'regra_id' => $regraId,
                'aluno_id' => $alunoId,
                'periodo_ref' => $periodoRef,
                'motivo' => $motivo !== '' ? $motivo : null,
                'usuario_id' => $usuarioId,
                'usuario_nome' => $usuarioNome !== null ? mb_substr($usuarioNome, 0, 150, 'UTF-8') : null,
            ]
        );

        return true;
    }

    public function destravarAluno(int $regraId, int $alunoId, string $periodoRef): bool
    {
        if ($regraId <= 0 || $alunoId <= 0 || !$this->hasTable('boletim_alunos_travados')) {
            return false;
        }
        $periodoRef = substr(trim($periodoRef), 0, 60);
        $n = $this->db->delete(
            "DELETE FROM boletim_alunos_travados
             WHERE regra_id = :regra_id AND aluno_id = :aluno_id AND periodo_ref = :periodo_ref",
            ['regra_id' => $regraId, 'aluno_id' => $alunoId, 'periodo_ref' => $periodoRef]
        );

        return (int) $n > 0;
    }

    /**
     * Código do componente marcado como "final" (layout.group = final) de uma regra,
     * usado para comparar a nota final antes/depois de uma geração em massa.
     */
    public function getComponenteFinalCodigo(int $regraId): ?string
    {
        $row = $this->db->fetch(
            "SELECT codigo FROM boletim_componentes
             WHERE regra_id = :regra_id AND ativo = 1
               AND JSON_UNQUOTE(JSON_EXTRACT(config_json, '$.layout.group')) = 'final'
             ORDER BY ordem DESC
             LIMIT 1",
            ['regra_id' => $regraId]
        );
        return $row && !empty($row['codigo']) ? (string) $row['codigo'] : null;
    }

    /**
     * Média (entre matérias) do valor da coluna final, por aluno, para o snapshot
     * já gravado de uma regra/período — usado para comparar "antes x depois" de gerar.
     * @return array<int, float> aluno_id => média do componente final
     */
    public function getMediaFinalPorAluno(int $regraId, string $periodoRef, string $codigoFinal): array
    {
        if ($codigoFinal === '') {
            return [];
        }
        $rows = $this->db->fetchAll(
            "SELECT aluno_id, JSON_UNQUOTE(JSON_EXTRACT(notas_json, :path)) AS valor
             FROM boletim_resultados_gerados
             WHERE regra_id = :regra_id AND periodo_ref = :periodo_ref AND preview = 0"
            . $this->sqlFiltroVigente(''),
            [
                'regra_id' => $regraId,
                'periodo_ref' => $periodoRef,
                'path' => '$.' . $codigoFinal,
            ]
        ) ?: [];
        $somaPorAluno = [];
        $qtdPorAluno = [];
        foreach ($rows as $r) {
            $alunoId = (int) ($r['aluno_id'] ?? 0);
            $valor = $r['valor'] ?? null;
            if ($alunoId <= 0 || $valor === null || $valor === '' || !is_numeric($valor)) {
                continue;
            }
            $somaPorAluno[$alunoId] = ($somaPorAluno[$alunoId] ?? 0) + (float) $valor;
            $qtdPorAluno[$alunoId] = ($qtdPorAluno[$alunoId] ?? 0) + 1;
        }
        $out = [];
        foreach ($somaPorAluno as $alunoId => $soma) {
            $qtd = $qtdPorAluno[$alunoId] ?? 0;
            if ($qtd > 0) {
                $out[$alunoId] = $soma / $qtd;
            }
        }
        return $out;
    }

    /**
     * Desativa o evento (soft delete): some do catálogo e das telas que filtram ativo = 1.
     */
    public function deactivateRule(int $ruleId): bool
    {
        if ($ruleId <= 0) {
            return false;
        }
        $n = (int) $this->db->update(
            "UPDATE boletim_regras SET ativo = 0 WHERE id = :id AND ativo = 1",
            ['id' => $ruleId]
        );

        return $n > 0;
    }

    /**
     * Desativa todos os documentos/eventos vinculados ao modelo de boletim.
     */
    public function desativarRegrasDoBoletim(int $boletimId): int
    {
        if ($boletimId <= 0 || !$this->hasColumn('boletim_regras', 'boletim_id')) {
            return 0;
        }

        return (int) $this->db->update(
            "UPDATE boletim_regras SET ativo = 0 WHERE boletim_id = :boletim_id AND ativo = 1",
            ['boletim_id' => $boletimId]
        );
    }

    public function updateRuleVisibility(int $ruleId, int $visAluno, int $visPais, ?int $visCoordenacao = null): bool
    {
        if ($ruleId <= 0) {
            return false;
        }

        $set = [
            'vis_aluno = :vis_aluno',
            'vis_pais = :vis_pais',
        ];
        $params = [
            'id' => $ruleId,
            'vis_aluno' => $visAluno ? 1 : 0,
            'vis_pais' => $visPais ? 1 : 0,
        ];
        if ($visCoordenacao !== null) {
            $set[] = 'vis_coordenacao = :vis_coordenacao';
            $params['vis_coordenacao'] = $visCoordenacao ? 1 : 0;
        }

        $n = (int) $this->db->update(
            "UPDATE boletim_regras
             SET " . implode(', ', $set) . "
             WHERE id = :id AND ativo = 1",
            $params
        );

        return $n > 0;
    }

    /**
     * Esconde o evento da ficha, do boletim e da sincronização.
     * A lista de Avaliações continua mostrando a linha.
     */
    public function atualizarVisibilidadeCoordenacao(int $ruleId, int $visCoordenacao): bool
    {
        if ($ruleId <= 0) {
            return false;
        }
        $n = (int) $this->db->update(
            'UPDATE boletim_regras SET vis_coordenacao = :vis WHERE id = :id AND ativo = 1',
            [
                'id' => $ruleId,
                'vis' => $visCoordenacao ? 1 : 0,
            ]
        );

        return $n > 0;
    }

    /**
     * Duplica um evento de boletim (regra + componentes) gerando um novo código único.
     * Retorna o id do novo evento, ou null se o evento original não existir.
     */
    public function duplicateRule(int $ruleId): ?int
    {
        $regra = $this->db->fetch(
            "SELECT * FROM boletim_regras WHERE id = :id AND ativo = 1",
            ['id' => $ruleId]
        );
        if (!$regra) {
            return null;
        }

        $novoNome = trim((string) $regra['nome']) . ' (cópia)';
        $novoCodigo = $this->gerarCodigoCopiaUnico((string) ($regra['codigo'] ?? ''), $novoNome);

        $this->db->beginTransaction();
        try {
            $temFinalidade = $this->hasColumn('boletim_regras', 'finalidade');
            $sqlDup = $temFinalidade
                ? "INSERT INTO boletim_regras
                (nome, codigo, descricao_curta, formula_final, formula_materias_json, extras_json, materias_ids, series_ids, turmas_ids, exibir_em, finalidade, ano_letivo, bimestre, nota_minima_aprovacao, usar_resultado_aprovacao, vis_aluno, vis_pais, vis_coordenacao, round_mode, decimal_places, default_data_inicio, default_data_fim, ativo)
                SELECT :nome, :codigo, descricao_curta, formula_final, formula_materias_json, extras_json, materias_ids, series_ids, turmas_ids, exibir_em, finalidade, ano_letivo, bimestre, nota_minima_aprovacao, usar_resultado_aprovacao, vis_aluno, vis_pais, vis_coordenacao, round_mode, decimal_places, default_data_inicio, default_data_fim, 1
                FROM boletim_regras WHERE id = :id"
                : "INSERT INTO boletim_regras
                (nome, codigo, descricao_curta, formula_final, formula_materias_json, extras_json, materias_ids, series_ids, turmas_ids, exibir_em, ano_letivo, bimestre, nota_minima_aprovacao, usar_resultado_aprovacao, vis_aluno, vis_pais, vis_coordenacao, round_mode, decimal_places, default_data_inicio, default_data_fim, ativo)
                SELECT :nome, :codigo, descricao_curta, formula_final, formula_materias_json, extras_json, materias_ids, series_ids, turmas_ids, exibir_em, ano_letivo, bimestre, nota_minima_aprovacao, usar_resultado_aprovacao, vis_aluno, vis_pais, vis_coordenacao, round_mode, decimal_places, default_data_inicio, default_data_fim, 1
                FROM boletim_regras WHERE id = :id";
            $novoId = (int) $this->db->insert(
                $sqlDup,
                ['nome' => $novoNome, 'codigo' => $novoCodigo, 'id' => $ruleId]
            );

            $this->db->insert(
                "INSERT INTO boletim_componentes
                (regra_id, codigo, nome, source_type, calc_type, peso, filtro_titulo, bloco_id, blocos_ids, config_json, materia_id, materias_ids, materia_unica, materia_unica_modo, usar_percentual, escala_max, obrigatorio, ativo, ordem)
                SELECT :novo_regra_id, codigo, nome, source_type, calc_type, peso, filtro_titulo, bloco_id, blocos_ids, config_json, materia_id, materias_ids, materia_unica, materia_unica_modo, usar_percentual, escala_max, obrigatorio, ativo, ordem
                FROM boletim_componentes WHERE regra_id = :regra_id AND ativo = 1",
                ['novo_regra_id' => $novoId, 'regra_id' => $ruleId]
            );

            $this->setBoletimId($novoId, isset($regra['boletim_id']) ? (int) $regra['boletim_id'] : null);

            $this->db->commit();
            return $novoId;
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    private function gerarCodigoCopiaUnico(string $codigoOriginal, string $nomeFallback): string
    {
        $base = $codigoOriginal !== '' ? $codigoOriginal : $this->normalizeRuleCode('', $nomeFallback);
        $base = preg_replace('/-copia(-\d+)?$/', '', (string) $base);
        $candidato = $base . '-copia';
        $i = 1;
        while ($this->db->fetch("SELECT id FROM boletim_regras WHERE codigo = :codigo", ['codigo' => $candidato])) {
            $i++;
            $candidato = $base . '-copia-' . $i;
        }
        return $candidato;
    }

    /**
     * Atualiza nome, código, bimestre, ano e datas de um evento gerado.
     *
     * @param array{nome?:string,codigo?:string,bimestre?:int,ano_letivo?:int,default_data_inicio?:?string,default_data_fim?:?string} $campos
     */
    public function atualizarEventoGerado(int $ruleId, array $campos): bool
    {
        if ($ruleId <= 0) {
            return false;
        }
        $set = [];
        $params = ['id' => $ruleId];
        if (array_key_exists('nome', $campos)) {
            $set[] = 'nome = :nome';
            $params['nome'] = trim((string) $campos['nome']);
        }
        if (array_key_exists('codigo', $campos)) {
            $set[] = 'codigo = :codigo';
            $params['codigo'] = trim((string) $campos['codigo']);
        }
        if (array_key_exists('bimestre', $campos)) {
            $set[] = 'bimestre = :bimestre';
            $params['bimestre'] = $this->normalizeBimestre((int) $campos['bimestre']);
        }
        if (array_key_exists('default_data_inicio', $campos)) {
            $set[] = 'default_data_inicio = :default_data_inicio';
            $params['default_data_inicio'] = $campos['default_data_inicio'] ?: null;
        }
        if (array_key_exists('default_data_fim', $campos)) {
            $set[] = 'default_data_fim = :default_data_fim';
            $params['default_data_fim'] = $campos['default_data_fim'] ?: null;
        }
        if (array_key_exists('ano_letivo', $campos)) {
            $ano = (int) $campos['ano_letivo'];
            $set[] = 'ano_letivo = :ano_letivo';
            $params['ano_letivo'] = $ano >= 2000 ? $ano : null;
        }
        if ($set === []) {
            return false;
        }
        $n = (int) $this->db->update(
            'UPDATE boletim_regras SET ' . implode(', ', $set) . ' WHERE id = :id AND ativo = 1',
            $params
        );
        return $n > 0;
    }

    public function codigoUnicoPara(string $base): string
    {
        $base = trim($base);
        if ($base === '') {
            $base = 'avaliacao';
        }
        $candidato = $base;
        $i = 1;
        while ($this->db->fetch('SELECT id FROM boletim_regras WHERE codigo = :codigo', ['codigo' => $candidato])) {
            $i++;
            $candidato = $base . '-' . $i;
        }
        return $candidato;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listarEventosNotasAtivos(): array
    {
        $boletim = $this->hasColumn('boletim_regras', 'boletim_id') ? 'boletim_id,' : '';
        return $this->db->fetchAll(
            "SELECT id, nome, codigo, bimestre, {$boletim} extras_json, default_data_inicio, default_data_fim, ano_letivo
             FROM boletim_regras
             WHERE ativo = 1 AND exibir_em = 'notas'
             ORDER BY nome ASC, id ASC"
        ) ?: [];
    }

    public function regraTemResultadoOficial(int $regraId): bool
    {
        if ($regraId <= 0 || !$this->hasTable('boletim_resultados_gerados')) {
            return false;
        }
        $row = $this->db->fetch(
            'SELECT COUNT(*) AS n FROM boletim_resultados_gerados
              WHERE regra_id = :id AND preview = 0',
            ['id' => $regraId]
        );
        return (int) ($row['n'] ?? 0) > 0;
    }

    /**
     * @param array<string,mixed> $patch
     */
    public function mesclarExtrasJson(int $regraId, array $patch): bool
    {
        if ($regraId <= 0 || $patch === []) {
            return false;
        }
        $row = $this->db->fetch(
            'SELECT extras_json FROM boletim_regras WHERE id = :id AND ativo = 1',
            ['id' => $regraId]
        );
        if (!is_array($row)) {
            return false;
        }
        $extras = json_decode((string) ($row['extras_json'] ?? ''), true);
        if (!is_array($extras)) {
            $extras = [];
        }
        foreach ($patch as $k => $v) {
            $extras[(string) $k] = $v;
        }
        $json = json_encode($extras, JSON_UNESCAPED_UNICODE);
        $n = (int) $this->db->update(
            'UPDATE boletim_regras SET extras_json = :extras WHERE id = :id AND ativo = 1',
            ['id' => $regraId, 'extras' => $json]
        );
        return $n > 0;
    }

    /**
     * Quadro de Notas da regra: extras_json, senão colunas dos componentes, senão outro evento do mesmo boletim.
     *
     * @param array<string,mixed>|null $regra
     */
    public function resolverGrupoRegrasNotasId(?array $regra, int $regraId = 0): int
    {
        if (!is_array($regra) && $regraId > 0) {
            $regra = $this->getRuleById($regraId);
        }
        if (!is_array($regra)) {
            return 0;
        }
        $rid = (int) ($regra['id'] ?? $regraId);
        $direto = (int) ($regra['grupo_regras_notas_id'] ?? $regra['quadro_notas_id'] ?? 0);
        if ($direto > 0) {
            return $direto;
        }
        $raw = $regra['extras_json'] ?? '';
        if (is_array($raw)) {
            $direto = (int) ($raw['grupo_regras_notas_id'] ?? $raw['quadro_notas_id'] ?? 0);
        } elseif (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $direto = (int) ($decoded['grupo_regras_notas_id'] ?? $decoded['quadro_notas_id'] ?? 0);
            }
        }
        if ($direto > 0) {
            return $direto;
        }

        $componentes = $regra['componentes'] ?? null;
        if (!is_array($componentes) && $rid > 0) {
            $componentes = $this->db->fetchAll(
                'SELECT config_json FROM boletim_componentes WHERE regra_id = :rid AND ativo = 1 ORDER BY ordem ASC, id ASC',
                ['rid' => $rid]
            ) ?: [];
        }
        if (is_array($componentes)) {
            $helper = __DIR__ . '/../../Helpers/BoletimQuadroLayoutHelper.php';
            if (is_file($helper)) {
                require_once $helper;
            }
            if (class_exists('BoletimQuadroLayoutHelper')) {
                $fromCols = (int) BoletimQuadroLayoutHelper::grupoIdDasColunas($componentes);
                if ($fromCols > 0) {
                    return $fromCols;
                }
            }
        }

        $boletimId = (int) ($regra['boletim_id'] ?? 0);
        if ($boletimId <= 0 && $this->hasColumn('boletim_regras', 'boletim_id') && $rid > 0) {
            $rowB = $this->db->fetch(
                'SELECT boletim_id FROM boletim_regras WHERE id = :id LIMIT 1',
                ['id' => $rid]
            );
            $boletimId = (int) ($rowB['boletim_id'] ?? 0);
        }
        if ($boletimId > 0 && $this->hasColumn('boletim_regras', 'boletim_id')) {
            $irmas = $this->db->fetchAll(
                "SELECT extras_json FROM boletim_regras
                 WHERE ativo = 1 AND exibir_em = 'notas' AND boletim_id = :bid AND id <> :rid
                 ORDER BY bimestre ASC, id ASC",
                ['bid' => $boletimId, 'rid' => max(0, $rid)]
            ) ?: [];
            foreach ($irmas as $irma) {
                $ex = json_decode((string) ($irma['extras_json'] ?? ''), true);
                if (!is_array($ex)) {
                    continue;
                }
                $gid = (int) ($ex['grupo_regras_notas_id'] ?? $ex['quadro_notas_id'] ?? 0);
                if ($gid > 0) {
                    return $gid;
                }
            }
        }

        return 0;
    }

    /**
     * Alias usado pelo BoletimConfigController / telas de geração.
     *
     * @param array<string,mixed> $regra
     */
    public function resolverQuadroNotasIdDaRegra(array $regra): int
    {
        return $this->resolverGrupoRegrasNotasId($regra, (int) ($regra['id'] ?? 0));
    }

    /**
     * Garante grupo_regras_notas_id / quadro_notas_id em extras_json (herda de colunas ou irmãos do boletim).
     */
    public function garantirQuadroNotasNaRegra(int $regraId): int
    {
        if ($regraId <= 0) {
            return 0;
        }
        $regra = $this->getRuleById($regraId);
        $quadroId = $this->resolverGrupoRegrasNotasId($regra, $regraId);
        if ($quadroId <= 0) {
            return 0;
        }
        $atual = 0;
        if (is_array($regra)) {
            $raw = $regra['extras_json'] ?? '';
            if (is_string($raw) && trim($raw) !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $atual = (int) ($decoded['grupo_regras_notas_id'] ?? $decoded['quadro_notas_id'] ?? 0);
                }
            }
        }
        if ($atual !== $quadroId) {
            $this->mesclarExtrasJson($regraId, [
                'grupo_regras_notas_id' => $quadroId,
                'quadro_notas_id' => $quadroId,
            ]);
        }
        return $quadroId;
    }

    public function getAvailableSeries(int $limit = 200): array
    {
        $limit = max(1, min($limit, 1000));
        return $this->db->fetchAll(
            "SELECT s.id, s.nome, s.ordem, s.curso_id, c.nome AS curso_nome
             FROM serie s
             LEFT JOIN curso c ON c.id = s.curso_id
             WHERE s.ativo = 1
             ORDER BY c.nome ASC, s.ordem ASC, s.nome ASC
             LIMIT {$limit}"
        ) ?: [];
    }

    public function getAvailableClasses(int $limit = 500): array
    {
        $limit = max(1, min($limit, 2000));
        if ($this->hasColumn('turmas', 'serie_id')) {
            return $this->db->fetchAll(
                "SELECT t.id, t.nome, t.serie_id, t.ano_letivo,
                        s.nome AS serie_nome, c.nome AS curso_nome
                 FROM turmas t
                 LEFT JOIN serie s ON s.id = t.serie_id
                 LEFT JOIN curso c ON c.id = s.curso_id
                 WHERE (t.ativo = 1 OR t.ativo IS NULL)
                 ORDER BY t.ano_letivo DESC, c.nome ASC, s.ordem ASC, s.nome ASC, t.nome ASC
                 LIMIT {$limit}"
            ) ?: [];
        }

        $serieNome = $this->hasColumn('turmas', 'serie') ? 't.serie' : 'NULL';
        return $this->db->fetchAll(
            "SELECT t.id, t.nome, NULL AS serie_id, t.ano_letivo,
                    {$serieNome} AS serie_nome, NULL AS curso_nome
             FROM turmas t
             WHERE (t.ativo = 1 OR t.ativo IS NULL)
             ORDER BY t.ano_letivo DESC, t.nome ASC
             LIMIT {$limit}"
        ) ?: [];
    }

    public function getStudentsList(int $limit = 300): array
    {
        $limit = max(1, min($limit, 10000));
        $serieSelect = $this->hasColumn('turmas', 'serie_id')
            ? 't.serie_id'
            : 'NULL AS serie_id';
        return $this->db->fetchAll(
            "SELECT a.id, a.nome, a.ra, a.turma_id, t.nome AS turma_nome, {$serieSelect}
             FROM alunos a
             LEFT JOIN turmas t ON t.id = a.turma_id
             WHERE a.ativo = 1
             ORDER BY a.nome ASC
             LIMIT {$limit}"
        );
    }

    /**
     * @param list<int> $seriesIds
     * @return list<array{id:int,nome:string,ra:?string,turma_id:int,turma_nome:?string,serie_id:?int}>
     */
    public function getStudentsListBySeries(array $seriesIds, int $limit = 3000, int $anoLetivo = 0): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $seriesIds), static function ($v) {
            return $v > 0;
        })));
        if ($ids === []) {
            return $anoLetivo > 0 ? $this->getStudentsListByYear($anoLetivo, min(5000, $limit)) : $this->getStudentsList(min(1000, $limit));
        }
        $limit = max(1, min($limit, 10000));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        if ($anoLetivo > 0 && $this->hasTable('matricula') && $this->hasColumn('turmas', 'serie_id')) {
            $params = array_merge([$anoLetivo], $ids);

            return $this->db->fetchAll(
                "SELECT a.id, a.nome, a.ra, MIN(ma.turma_id) AS turma_id, MIN(t.nome) AS turma_nome, MIN(t.serie_id) AS serie_id
                 FROM alunos a
                 INNER JOIN matricula ma ON ma.aluno_id = a.id
                   AND ma.status = 'ativa'
                   AND ma.data_saida IS NULL
                 INNER JOIN ano_letivo al ON al.id = ma.ano_letivo_id AND al.ano = ?
                 INNER JOIN turmas t ON t.id = ma.turma_id AND t.serie_id IN ($placeholders)
                 WHERE a.ativo = 1
                 GROUP BY a.id, a.nome, a.ra
                 ORDER BY a.nome ASC
                 LIMIT {$limit}",
                $params
            ) ?: [];
        }

        if ($this->hasColumn('turmas', 'serie_id')) {
            $anoSql = '';
            $params = $ids;
            if ($anoLetivo > 0 && $this->hasColumn('turmas', 'ano_letivo')) {
                $anoSql = ' AND t.ano_letivo = ?';
                $params[] = $anoLetivo;
            }
            return $this->db->fetchAll(
                "SELECT a.id, a.nome, a.ra, a.turma_id, t.nome AS turma_nome, t.serie_id
                 FROM alunos a
                 INNER JOIN turmas t ON t.id = a.turma_id
                 WHERE a.ativo = 1
                   AND t.serie_id IN ($placeholders){$anoSql}
                 ORDER BY a.nome ASC
                 LIMIT {$limit}",
                $params
            ) ?: [];
        }

        if ($this->hasColumn('turmas', 'serie') && $this->hasTable('serie')) {
            return $this->db->fetchAll(
                "SELECT a.id, a.nome, a.ra, a.turma_id, t.nome AS turma_nome, s.id AS serie_id
                 FROM alunos a
                 INNER JOIN turmas t ON t.id = a.turma_id
                 INNER JOIN serie s ON s.nome = t.serie
                 WHERE a.ativo = 1
                   AND s.id IN ($placeholders)
                 ORDER BY a.nome ASC
                 LIMIT {$limit}",
                $ids
            ) ?: [];
        }

        return $this->getStudentsList(min(1000, $limit));
    }

    /**
     * @param list<int> $turmasIds
     * @return list<array{id:int,nome:string,ra:?string,turma_id:int,turma_nome:?string,serie_id:?int}>
     */
    public function getStudentsListByYear(int $anoLetivo, int $limit = 5000): array
    {
        if ($anoLetivo <= 0 || !$this->hasTable('matricula')) {
            return $this->getStudentsList(min(1000, $limit));
        }
        $limit = max(1, min($limit, 10000));
        $serieSelect = $this->hasColumn('turmas', 'serie_id') ? 'MIN(t.serie_id) AS serie_id' : 'NULL AS serie_id';

        return $this->db->fetchAll(
            "SELECT a.id, a.nome, a.ra, MIN(ma.turma_id) AS turma_id, MIN(t.nome) AS turma_nome, {$serieSelect}
             FROM alunos a
             INNER JOIN matricula ma ON ma.aluno_id = a.id
               AND ma.status = 'ativa'
               AND ma.data_saida IS NULL
             INNER JOIN ano_letivo al ON al.id = ma.ano_letivo_id AND al.ano = ?
             INNER JOIN turmas t ON t.id = ma.turma_id
             WHERE a.ativo = 1
             GROUP BY a.id, a.nome, a.ra
             ORDER BY a.nome ASC
             LIMIT {$limit}",
            [$anoLetivo]
        ) ?: [];
    }

    /**
     * @param list<int> $turmasIds
     * @return list<array{id:int,nome:string,ra:?string,turma_id:int,turma_nome:?string,serie_id:?int}>
     */
    public function getStudentsListByClasses(array $turmasIds, int $limit = 5000, int $anoLetivo = 0): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $turmasIds), static function ($v) {
            return $v > 0;
        })));
        if ($ids === []) {
            return $anoLetivo > 0 ? $this->getStudentsListByYear($anoLetivo, min(5000, $limit)) : $this->getStudentsList(min(1000, $limit));
        }
        $limit = max(1, min($limit, 10000));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        if ($anoLetivo > 0 && $this->hasTable('matricula')) {
            $serieSelect = $this->hasColumn('turmas', 'serie_id') ? 'MIN(t.serie_id) AS serie_id' : 'NULL AS serie_id';
            $params = array_merge([$anoLetivo], $ids);

            return $this->db->fetchAll(
                "SELECT a.id, a.nome, a.ra, MIN(ma.turma_id) AS turma_id, MIN(t.nome) AS turma_nome, {$serieSelect}
                 FROM alunos a
                 INNER JOIN matricula ma ON ma.aluno_id = a.id
                   AND ma.status = 'ativa'
                   AND ma.data_saida IS NULL
                 INNER JOIN ano_letivo al ON al.id = ma.ano_letivo_id AND al.ano = ?
                 INNER JOIN turmas t ON t.id = ma.turma_id AND t.id IN ($placeholders)
                 WHERE a.ativo = 1
                 GROUP BY a.id, a.nome, a.ra
                 ORDER BY a.nome ASC
                 LIMIT {$limit}",
                $params
            ) ?: [];
        }
        $params = array_merge($ids, $ids);
        $matriculaSql = '';
        if ($this->hasTable('matricula')) {
            $matriculaSql = " OR EXISTS (
                SELECT 1 FROM matricula ma
                WHERE ma.aluno_id = a.id
                  AND ma.turma_id IN ($placeholders)
                  AND ma.status = 'ativa'
                  AND ma.data_saida IS NULL
            )";
        } else {
            $params = $ids;
        }

        $serieSelect = $this->hasColumn('turmas', 'serie_id')
            ? 't.serie_id'
            : 'NULL AS serie_id';

        return $this->db->fetchAll(
            "SELECT DISTINCT a.id, a.nome, a.ra, a.turma_id,
                    t.nome AS turma_nome, {$serieSelect}
             FROM alunos a
             LEFT JOIN turmas t ON t.id = a.turma_id
             WHERE a.ativo = 1
               AND (a.turma_id IN ($placeholders){$matriculaSql})
             ORDER BY a.nome ASC
             LIMIT {$limit}",
            $params
        ) ?: [];
    }

    /**
     * Grava as linhas da matriz por matéria para aluno/regra/período.
     * Preview: substitui só as linhas de prévia.
     * Oficial: cria uma nova versão vigente e mantém as anteriores para auditoria.
     *
     * @param list<array<string,mixed>> $colunas
     * @param list<array<string,mixed>> $linhas
     */
    public function replaceGeneratedResultsForAluno(
        int $regraId,
        int $alunoId,
        string $periodoRef,
        ?string $dataInicio,
        ?string $dataFim,
        array $colunas,
        array $linhas,
        bool $preview = false,
        ?int $geracaoId = null
    ): void {
        $this->replaceGeneratedResultsEmLote(
            $regraId,
            $periodoRef,
            $dataInicio,
            $dataFim,
            [[
                'aluno_id' => $alunoId,
                'colunas' => $colunas,
                'linhas' => $linhas,
            ]],
            $preview,
            $geracaoId
        );
    }

    /**
     * Grava resultados de vários alunos numa transação: versiona em lote e
     * INSERT de {@see TAMANHO_LOTE_INSERT_RESULTADOS} linhas por vez.
     *
     * @param list<array{aluno_id:int, colunas?:list<array<string,mixed>>, linhas?:list<array<string,mixed>>}> $itens
     */
    public function replaceGeneratedResultsEmLote(
        int $regraId,
        string $periodoRef,
        ?string $dataInicio,
        ?string $dataFim,
        array $itens,
        bool $preview = false,
        ?int $geracaoId = null
    ): void {
        $periodoRef = trim($periodoRef);
        if (strlen($periodoRef) > 60) {
            $periodoRef = substr($periodoRef, 0, 60);
        }
        if ($regraId <= 0 || $periodoRef === '' || $itens === []) {
            return;
        }

        $porAluno = [];
        foreach ($itens as $item) {
            if (!is_array($item)) {
                continue;
            }
            $alunoId = (int) ($item['aluno_id'] ?? 0);
            if ($alunoId <= 0) {
                continue;
            }
            $porAluno[$alunoId] = $item;
        }
        $alunoIds = array_keys($porAluno);
        if ($alunoIds === []) {
            return;
        }

        $versionar = !$preview && $this->hasColumn('boletim_resultados_gerados', 'versao');
        $temVersao = $this->hasColumn('boletim_resultados_gerados', 'versao');
        $temGeracaoCol = $temVersao && $this->hasColumn('boletim_resultados_gerados', 'geracao_id');
        $in = $this->sqlInIds($alunoIds, 'aid_');

        $this->db->beginTransaction();
        try {
            $baseParams = [
                'regra_id' => $regraId,
                'periodo_ref' => $periodoRef,
            ] + $in['params'];

            if ($preview) {
                $this->db->delete(
                    "DELETE FROM boletim_resultados_gerados
                     WHERE regra_id = :regra_id AND periodo_ref = :periodo_ref
                       AND preview = 1 AND aluno_id IN ({$in['sql']})",
                    $baseParams
                );
            } elseif (!$versionar) {
                $this->db->delete(
                    "DELETE FROM boletim_resultados_gerados
                     WHERE regra_id = :regra_id AND periodo_ref = :periodo_ref
                       AND aluno_id IN ({$in['sql']})",
                    $baseParams
                );
            }

            $versaoPorAluno = [];
            if ($versionar) {
                $this->db->delete(
                    "DELETE FROM boletim_resultados_gerados
                     WHERE regra_id = :regra_id AND periodo_ref = :periodo_ref
                       AND preview = 1 AND aluno_id IN ({$in['sql']})",
                    $baseParams
                );
                $maxRows = $this->db->fetchAll(
                    "SELECT aluno_id, MAX(versao) AS max_versao
                     FROM boletim_resultados_gerados
                     WHERE regra_id = :regra_id AND periodo_ref = :periodo_ref
                       AND preview = 0 AND aluno_id IN ({$in['sql']})
                     GROUP BY aluno_id",
                    $baseParams
                ) ?: [];
                foreach ($maxRows as $rowMax) {
                    $versaoPorAluno[(int) ($rowMax['aluno_id'] ?? 0)] = (int) ($rowMax['max_versao'] ?? 0) + 1;
                }
                $this->db->update(
                    "UPDATE boletim_resultados_gerados
                     SET vigente = 0
                     WHERE regra_id = :regra_id AND periodo_ref = :periodo_ref
                       AND preview = 0 AND vigente = 1 AND aluno_id IN ({$in['sql']})",
                    $baseParams
                );
                // Mesma regra, outro RANGE de datas: deixa de ser oficial para esses alunos.
                $this->db->update(
                    "UPDATE boletim_resultados_gerados
                     SET vigente = 0
                     WHERE regra_id = :regra_id AND periodo_ref <> :periodo_ref
                       AND preview = 0 AND vigente = 1 AND aluno_id IN ({$in['sql']})",
                    $baseParams
                );
            }

            $registros = [];
            foreach ($porAluno as $alunoId => $item) {
                $versao = $versaoPorAluno[$alunoId] ?? 1;
                foreach ($this->montarRegistrosResultadoAluno(
                    $regraId,
                    (int) $alunoId,
                    $periodoRef,
                    $dataInicio,
                    $dataFim,
                    is_array($item['colunas'] ?? null) ? $item['colunas'] : [],
                    is_array($item['linhas'] ?? null) ? $item['linhas'] : [],
                    $preview,
                    $geracaoId,
                    $versao,
                    $temVersao,
                    $temGeracaoCol
                ) as $registro) {
                    $registros[] = $registro;
                    if (count($registros) >= self::TAMANHO_LOTE_INSERT_RESULTADOS) {
                        $this->inserirResultadosGeradosEmLote($registros, $temVersao);
                        $registros = [];
                    }
                }
            }
            if ($registros !== []) {
                $this->inserirResultadosGeradosEmLote($registros, $temVersao);
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * @param list<int> $ids
     * @return array{sql: string, params: array<string, int>}
     */
    private function sqlInIds(array $ids, string $prefix): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function ($id) {
            return $id > 0;
        })));
        $sql = [];
        $params = [];
        foreach ($ids as $i => $id) {
            $key = $prefix . $i;
            $sql[] = ':' . $key;
            $params[$key] = $id;
        }

        return ['sql' => implode(',', $sql), 'params' => $params];
    }

    /**
     * @param list<array<string,mixed>> $colunas
     * @param list<array<string,mixed>> $linhas
     * @return list<array<string, mixed>>
     */
    private function montarRegistrosResultadoAluno(
        int $regraId,
        int $alunoId,
        string $periodoRef,
        ?string $dataInicio,
        ?string $dataFim,
        array $colunas,
        array $linhas,
        bool $preview,
        ?int $geracaoId,
        int $versao,
        bool $temVersao,
        bool $temGeracaoCol
    ): array {
        if ($linhas === []) {
            return [];
        }
        $colunasJsonTrim = $this->trimConfigJson(json_encode($colunas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $ordem = 0;
        $registros = [];
        foreach ($linhas as $lin) {
            if (!is_array($lin)) {
                continue;
            }
            $materiaId = (int) ($lin['materia_id'] ?? 0);
            $materiaNome = trim((string) ($lin['materia_nome'] ?? 'Sem matéria'));
            $notas = is_array($lin['notas'] ?? null) ? $lin['notas'] : [];
            $mediaFinal = null;
            if (isset($notas['media_final']) && is_numeric($notas['media_final'])) {
                $mediaFinal = (float) $notas['media_final'];
            } elseif (isset($lin['nota_resumo']) && is_numeric($lin['nota_resumo'])) {
                $mediaFinal = (float) $lin['nota_resumo'];
            }
            if ($mediaFinal !== null && !isset($notas['media_final'])) {
                $notas['media_final'] = $mediaFinal;
            }
            $registro = [
                'regra_id' => $regraId,
                'aluno_id' => $alunoId,
                'periodo_ref' => $periodoRef,
                'data_inicio' => $dataInicio,
                'data_fim' => $dataFim,
                'materia_id' => $materiaId > 0 ? $materiaId : null,
                'materia_nome' => $materiaNome !== '' ? $materiaNome : 'Sem matéria',
                'materia_ref' => (string) $alunoId,
                'ordem_linha' => $ordem++,
                'colunas_json' => $colunasJsonTrim,
                'notas_json' => $this->trimConfigJson(json_encode($notas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
                'media_final' => $mediaFinal,
                'preview' => $preview ? 1 : 0,
            ];
            if ($temVersao) {
                $registro['geracao_id'] = ($temGeracaoCol && $geracaoId !== null && $geracaoId > 0) ? $geracaoId : null;
                $registro['versao'] = $preview ? 0 : $versao;
                $registro['vigente'] = $preview ? 0 : 1;
            }
            $registros[] = $registro;
        }

        return $registros;
    }

    /**
     * Insere linhas de boletim_resultados_gerados em lotes (prepared statement).
     *
     * @param list<array<string, mixed>> $registros
     */
    private function inserirResultadosGeradosEmLote(array $registros, bool $comVersao): void
    {
        if ($registros === []) {
            return;
        }

        $chaves = [
            'regra_id', 'aluno_id', 'periodo_ref', 'data_inicio', 'data_fim',
            'materia_id', 'materia_nome', 'materia_ref', 'ordem_linha',
            'colunas_json', 'notas_json', 'media_final', 'preview',
        ];
        if ($comVersao) {
            $chaves[] = 'geracao_id';
            $chaves[] = 'versao';
            $chaves[] = 'vigente';
        }
        $colunasSql = implode(', ', $chaves);

        foreach (array_chunk($registros, self::TAMANHO_LOTE_INSERT_RESULTADOS) as $lote) {
            $valuesSql = [];
            $params = [];
            foreach ($lote as $i => $row) {
                $placeholders = [];
                foreach ($chaves as $chave) {
                    $nome = $chave . '_' . $i;
                    $placeholders[] = ':' . $nome;
                    $params[$nome] = $row[$chave] ?? null;
                }
                $valuesSql[] = '(' . implode(', ', $placeholders) . ')';
            }
            $this->db->insert(
                'INSERT INTO boletim_resultados_gerados (' . $colunasSql . ') VALUES ' . implode(', ', $valuesSql),
                $params
            );
        }
    }

    /**
     * Indica se já existe boletim oficial gravado (não preview) pra esse aluno
     * nesse evento/período — usado pra decidir se uma sobrescrita manual deve
     * re-gravar automaticamente o boletim oficial já publicado.
     */
    public function hasOfficialResult(int $regraId, int $alunoId, string $periodoRef): bool
    {
        if ($regraId <= 0 || $alunoId <= 0) {
            return false;
        }
        $periodoRef = trim($periodoRef);
        if (strlen($periodoRef) > 60) {
            $periodoRef = substr($periodoRef, 0, 60);
        }
        if ($periodoRef === '') {
            return false;
        }
        $row = $this->db->fetch(
            "SELECT 1 FROM boletim_resultados_gerados
             WHERE regra_id = :regra_id AND aluno_id = :aluno_id AND periodo_ref = :periodo_ref AND preview = 0"
            . $this->sqlFiltroVigente('') . "
             LIMIT 1",
            ['regra_id' => $regraId, 'aluno_id' => $alunoId, 'periodo_ref' => $periodoRef]
        );
        return $row !== false && !empty($row);
    }

    /**
     * IDs de alunos que já têm boletim oficial gravado (não preview) para regra + período.
     *
     * @return list<int>
     */
    public function listAlunoIdsWithOfficialBoletim(int $regraId, string $periodoRef): array
    {
        return $this->listAlunoIdsWithGeneratedBoletim($regraId, $periodoRef, false);
    }

    /**
     * IDs de alunos que já têm boletim gravado para regra + período.
     *
     * @return list<int>
     */
    public function listAlunoIdsWithGeneratedBoletim(int $regraId, string $periodoRef, ?bool $preview = null): array
    {
        if ($regraId <= 0) {
            return [];
        }
        $periodoRef = trim($periodoRef);
        if (strlen($periodoRef) > 60) {
            $periodoRef = substr($periodoRef, 0, 60);
        }
        if ($periodoRef === '') {
            return [];
        }
        $previewSql = '';
        $params = [
            'regra_id' => $regraId,
            'periodo_ref' => $periodoRef,
        ];
        if ($preview !== null) {
            $previewSql = ' AND preview = :preview_flag';
            $params['preview_flag'] = $preview ? 1 : 0;
        }
        if ($preview === false && $this->hasColumn('boletim_resultados_gerados', 'vigente')) {
            $previewSql .= ' AND vigente = 1';
        }
        $rows = $this->db->fetchAll(
            "SELECT DISTINCT aluno_id
             FROM boletim_resultados_gerados
             WHERE regra_id = :regra_id
               AND periodo_ref = :periodo_ref
               {$previewSql}
             ORDER BY aluno_id ASC",
            $params
        ) ?: [];
        $out = [];
        foreach ($rows as $row) {
            $id = (int) ($row['aluno_id'] ?? 0);
            if ($id > 0) {
                $out[] = $id;
            }
        }

        return $out;
    }

    /**
     * IDs de alunos com boletim oficial vigente neste evento (qualquer periodo_ref).
     *
     * @return list<int>
     */
    public function listAlunoIdsWithOfficialBoletimNaRegra(int $regraId): array
    {
        if ($regraId <= 0) {
            return [];
        }
        $vigenteSql = '';
        if ($this->hasColumn('boletim_resultados_gerados', 'vigente')) {
            $vigenteSql = ' AND vigente = 1';
        }
        $rows = $this->db->fetchAll(
            "SELECT DISTINCT aluno_id
             FROM boletim_resultados_gerados
             WHERE regra_id = :regra_id
               AND preview = 0
               {$vigenteSql}
             ORDER BY aluno_id ASC",
            ['regra_id' => $regraId]
        ) ?: [];
        $out = [];
        foreach ($rows as $row) {
            $id = (int) ($row['aluno_id'] ?? 0);
            if ($id > 0) {
                $out[] = $id;
            }
        }

        return $out;
    }

    /**
     * Nome/id para exibir em mensagens ao processar um conjunto fixo de alunos.
     *
     * @param list<int> $ids
     * @return list<array{id:int,nome:string}>
     */
    public function getStudentsByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function ($v) {
            return $v > 0;
        })));
        if ($ids === []) {
            return [];
        }
        $limit = max(1, min(count($ids), 10000));
        $ids = array_slice($ids, 0, $limit);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->db->fetchAll(
            "SELECT id, nome FROM alunos WHERE id IN ($placeholders) ORDER BY nome ASC",
            $ids
        ) ?: [];
        $byId = [];
        foreach ($rows as $r) {
            $aid = (int) ($r['id'] ?? 0);
            if ($aid > 0) {
                $byId[$aid] = [
                    'id' => $aid,
                    'nome' => trim((string) ($r['nome'] ?? '')) ?: ('Aluno #' . $aid),
                ];
            }
        }
        $out = [];
        foreach ($ids as $aid) {
            if (isset($byId[$aid])) {
                $out[] = $byId[$aid];
            } else {
                $out[] = ['id' => $aid, 'nome' => 'Aluno #' . $aid];
            }
        }

        return $out;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function getGeneratedBoletinsByAluno(int $alunoId, string $perfilVisibilidade, ?string $exibirEm = null): array
    {
        if ($alunoId <= 0) {
            return [];
        }
        $perfil = strtolower(trim($perfilVisibilidade));
        $visCol = $perfil === 'pais' ? 'r.vis_pais' : ($perfil === 'coordenacao' ? 'r.vis_coordenacao' : 'r.vis_aluno');
        $exibirFilter = null;
        if ($exibirEm !== null) {
            $tmp = strtolower(trim($exibirEm));
            if (in_array($tmp, ['notas', 'boletim'], true)) {
                $exibirFilter = $tmp;
            }
        }

        $selFinalidade = $this->hasColumn('boletim_regras', 'finalidade')
            ? 'r.finalidade'
            : "'oficial' AS finalidade";
        $selExtras = $this->hasColumn('boletim_regras', 'extras_json')
            ? 'r.extras_json AS regra_extras_json'
            : 'NULL AS regra_extras_json';
        $sql = "SELECT g.*, r.nome AS regra_nome, r.codigo AS regra_codigo, r.exibir_em, {$selFinalidade}, {$selExtras}, r.decimal_places, r.bimestre AS regra_bimestre, r.ano_letivo AS regra_ano_letivo
             FROM boletim_resultados_gerados g
             INNER JOIN boletim_regras r ON r.id = g.regra_id
             WHERE g.aluno_id = :aluno_id
               AND g.preview = 0
               AND r.ativo = 1
               AND {$visCol} = 1"
            . $this->sqlFiltroVigente('g');
        $params = ['aluno_id' => $alunoId];
        if ($exibirFilter !== null) {
            $sql .= " AND r.exibir_em = :exibir_em";
            $params['exibir_em'] = $exibirFilter;
        }
        $sql .= " ORDER BY g.updated_at DESC, g.regra_id DESC, g.ordem_linha ASC";

        $rows = $this->db->fetchAll(
            $sql,
            $params
        ) ?: [];

        $eventos = [];
        foreach ($rows as $r) {
            if ($perfil === 'coordenacao' && $this->regraOcultaNaListaAvaliacoes($r)) {
                continue;
            }
            $k = (int) ($r['regra_id'] ?? 0) . '|' . (string) ($r['periodo_ref'] ?? '');
            if (!isset($eventos[$k])) {
                $eventos[$k] = [
                    'regra_id' => (int) ($r['regra_id'] ?? 0),
                    'regra_nome' => (string) ($r['regra_nome'] ?? 'Evento'),
                    'regra_codigo' => (string) ($r['regra_codigo'] ?? ''),
                    'exibir_em' => (string) ($r['exibir_em'] ?? 'boletim'),
                    'finalidade' => $this->normalizeFinalidade((string) ($r['finalidade'] ?? 'oficial')),
                    'bimestre' => $r['regra_bimestre'] !== null ? (int) $r['regra_bimestre'] : null,
                    'ano_letivo' => $r['regra_ano_letivo'] !== null ? (int) $r['regra_ano_letivo'] : null,
                    'decimal_places' => $this->normalizeDecimalPlaces((int) ($r['decimal_places'] ?? 2)),
                    'periodo_ref' => (string) ($r['periodo_ref'] ?? ''),
                    'data_inicio' => (string) ($r['data_inicio'] ?? ''),
                    'data_fim' => (string) ($r['data_fim'] ?? ''),
                    'colunas' => [],
                    'linhas' => [],
                    'updated_at' => (string) ($r['updated_at'] ?? ''),
                ];
                $colsRaw = trim((string) ($r['colunas_json'] ?? ''));
                $decCols = $colsRaw !== '' ? json_decode($colsRaw, true) : [];
                if (is_array($decCols)) {
                    $eventos[$k]['colunas'] = $decCols;
                }
            }
            $notasRaw = trim((string) ($r['notas_json'] ?? ''));
            $decNotas = $notasRaw !== '' ? json_decode($notasRaw, true) : [];
            $eventos[$k]['linhas'][] = [
                'materia_id' => (int) ($r['materia_id'] ?? 0),
                'materia_nome' => (string) ($r['materia_nome'] ?? 'Sem matéria'),
                'notas' => is_array($decNotas) ? $decNotas : [],
            ];
        }
        foreach ($eventos as $kEvento => $eventoFiltro) {
            $eventos[$kEvento]['linhas'] = $this->filtrarLinhasSemFilhasOcultas(
                (int) ($eventoFiltro['regra_id'] ?? 0),
                is_array($eventoFiltro['linhas'] ?? null) ? $eventoFiltro['linhas'] : []
            );
        }

        $maisRecentes = [];
        foreach (array_values($eventos) as $evento) {
            $escopoKey = implode('|', [
                strtolower(trim((string) ($evento['exibir_em'] ?? 'boletim'))),
                mb_strtolower(trim((string) ($evento['regra_nome'] ?? '')), 'UTF-8'),
                (string) ((int) ($evento['ano_letivo'] ?? 0)),
                (string) ((int) ($evento['bimestre'] ?? 0)),
            ]);
            $updatedAt = strtotime((string) ($evento['updated_at'] ?? '')) ?: 0;
            $atual = $maisRecentes[$escopoKey] ?? null;
            $atualUpdatedAt = is_array($atual) ? (strtotime((string) ($atual['updated_at'] ?? '')) ?: 0) : -1;

            if (
                $atual === null
                || $updatedAt > $atualUpdatedAt
                || ($updatedAt === $atualUpdatedAt && (int) ($evento['regra_id'] ?? 0) > (int) ($atual['regra_id'] ?? 0))
            ) {
                $maisRecentes[$escopoKey] = $evento;
            }
        }

        $eventosFiltrados = array_values($maisRecentes);
        usort($eventosFiltrados, static function (array $a, array $b): int {
            $bUpdatedAt = strtotime((string) ($b['updated_at'] ?? '')) ?: 0;
            $aUpdatedAt = strtotime((string) ($a['updated_at'] ?? '')) ?: 0;
            if ($bUpdatedAt !== $aUpdatedAt) {
                return $bUpdatedAt <=> $aUpdatedAt;
            }
            return (int) ($b['regra_id'] ?? 0) <=> (int) ($a['regra_id'] ?? 0);
        });

        return $eventosFiltrados;
    }

    /**
     * Desabilitar na lista de Notas grava oculto_lista_avaliacoes no extras da regra.
     *
     * @param array<string,mixed> $row
     */
    private function regraOcultaNaListaAvaliacoes(array $row): bool
    {
        $raw = $row['regra_extras_json'] ?? ($row['extras_json'] ?? '');
        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);

        return is_array($decoded) && !empty($decoded['oculto_lista_avaliacoes']);
    }

    /**
     * Matérias filhas que não devem aparecer quando o evento pede só a linha-mãe.
     *
     * @return array{ids:array<int,true>,labels:array<string,true>}
     */
    private function filhasOcultasDaRegra(int $regraId): array
    {
        if ($regraId <= 0) {
            return ['ids' => [], 'labels' => []];
        }
        if (isset($this->filhasOcultasCache[$regraId])) {
            return $this->filhasOcultasCache[$regraId];
        }
        $ids = [];
        $labels = [];
        try {
            $rows = $this->db->fetchAll(
                'SELECT config_json FROM boletim_componentes WHERE regra_id = :rid AND ativo = 1',
                ['rid' => $regraId]
            ) ?: [];
        } catch (\Throwable $e) {
            $this->filhasOcultasCache[$regraId] = ['ids' => [], 'labels' => []];

            return $this->filhasOcultasCache[$regraId];
        }
        foreach ($rows as $row) {
            $cfg = json_decode((string) ($row['config_json'] ?? ''), true);
            if (!is_array($cfg)) {
                continue;
            }
            $gl = $cfg['group_line'] ?? null;
            if (!is_array($gl) || empty($gl['enabled'])) {
                continue;
            }
            if (empty($gl['ocultar_filhas']) && empty($gl['exemplo_sem_filhas'])) {
                continue;
            }
            $label = $this->chaveNomeMateria((string) ($gl['label'] ?? ''));
            if ($label !== '') {
                $labels[$label] = true;
            }
            foreach ((array) ($gl['materias_ids'] ?? []) as $mid) {
                $mid = (int) $mid;
                if ($mid > 0) {
                    $ids[$mid] = true;
                }
            }
        }
        $this->filhasOcultasCache[$regraId] = ['ids' => $ids, 'labels' => $labels];

        return $this->filhasOcultasCache[$regraId];
    }

    /**
     * Tira as filhas do quadro já gravado quando a linha-mãe está presente.
     *
     * @param list<array<string,mixed>> $linhas
     * @return list<array<string,mixed>>
     */
    private function filtrarLinhasSemFilhasOcultas(int $regraId, array $linhas): array
    {
        if ($linhas === []) {
            return [];
        }
        $cfg = $this->filhasOcultasDaRegra($regraId);
        $ocultas = $cfg['ids'];
        $labels = $cfg['labels'];
        if ($ocultas === [] || $labels === []) {
            return $linhas;
        }
        $temMae = false;
        foreach ($linhas as $lin) {
            if (!is_array($lin)) {
                continue;
            }
            if ((int) ($lin['materia_id'] ?? 0) > 0) {
                continue;
            }
            $nome = $this->chaveNomeMateria((string) ($lin['materia_nome'] ?? $lin['materia'] ?? ''));
            if ($nome !== '' && isset($labels[$nome])) {
                $temMae = true;
                break;
            }
        }
        if (!$temMae) {
            return $linhas;
        }
        $out = [];
        foreach ($linhas as $lin) {
            if (!is_array($lin)) {
                continue;
            }
            $mid = (int) ($lin['materia_id'] ?? 0);
            if ($mid > 0 && isset($ocultas[$mid])) {
                continue;
            }
            $out[] = $lin;
        }

        return $out;
    }

    private function chaveNomeMateria(string $nome): string
    {
        $nome = mb_strtolower(trim($nome), 'UTF-8');
        if ($nome === '') {
            return '';
        }
        $map = [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a',
            'é' => 'e', 'ê' => 'e', 'í' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ü' => 'u', 'ç' => 'c',
        ];

        return strtr($nome, $map);
    }

    public function getGeneratedBoletimByAlunoAndRegra(int $alunoId, int $regraId): ?array
    {
        if ($alunoId <= 0 || $regraId <= 0) {
            return null;
        }
        $rowRef = $this->db->fetch(
            "SELECT periodo_ref, MAX(updated_at) AS updated_at
             FROM boletim_resultados_gerados
             WHERE aluno_id = :aluno_id AND regra_id = :regra_id AND preview = 0"
            . $this->sqlFiltroVigente('') . "
             GROUP BY periodo_ref
             ORDER BY updated_at DESC
             LIMIT 1",
            [
                'aluno_id' => $alunoId,
                'regra_id' => $regraId,
            ]
        );
        if (!$rowRef) {
            return null;
        }

        $periodoRef = (string) ($rowRef['periodo_ref'] ?? '');
        if ($periodoRef === '') {
            return null;
        }

        $rows = $this->db->fetchAll(
            "SELECT g.*, r.nome AS regra_nome, r.codigo AS regra_codigo, r.decimal_places
             FROM boletim_resultados_gerados g
             INNER JOIN boletim_regras r ON r.id = g.regra_id
             WHERE g.aluno_id = :aluno_id
               AND g.regra_id = :regra_id
               AND g.periodo_ref = :periodo_ref
               AND g.preview = 0"
            . $this->sqlFiltroVigente('g') . "
             ORDER BY g.ordem_linha ASC",
            [
                'aluno_id' => $alunoId,
                'regra_id' => $regraId,
                'periodo_ref' => $periodoRef,
            ]
        ) ?: [];
        if ($rows === []) {
            return null;
        }

        $first = $rows[0];
        $ev = [
            'regra_id' => (int) ($first['regra_id'] ?? 0),
            'regra_nome' => (string) ($first['regra_nome'] ?? 'Evento'),
            'regra_codigo' => (string) ($first['regra_codigo'] ?? ''),
            'decimal_places' => $this->normalizeDecimalPlaces((int) ($first['decimal_places'] ?? 2)),
            'periodo_ref' => (string) ($first['periodo_ref'] ?? ''),
            'data_inicio' => (string) ($first['data_inicio'] ?? ''),
            'data_fim' => (string) ($first['data_fim'] ?? ''),
            'colunas' => [],
            'linhas' => [],
            'updated_at' => (string) ($first['updated_at'] ?? ''),
        ];
        $colsRaw = trim((string) ($first['colunas_json'] ?? ''));
        $decCols = $colsRaw !== '' ? json_decode($colsRaw, true) : [];
        if (is_array($decCols)) {
            $ev['colunas'] = $decCols;
        }
        foreach ($rows as $r) {
            $notasRaw = trim((string) ($r['notas_json'] ?? ''));
            $decNotas = $notasRaw !== '' ? json_decode($notasRaw, true) : [];
            $ev['linhas'][] = [
                'materia_id' => (int) ($r['materia_id'] ?? 0),
                'materia_nome' => (string) ($r['materia_nome'] ?? 'Sem matéria'),
                'notas' => is_array($decNotas) ? $decNotas : [],
            ];
        }
        $ev['linhas'] = $this->filtrarLinhasSemFilhasOcultas($regraId, $ev['linhas']);

        return $ev;
    }

    public function getManualNote(int $componenteId, int $alunoId, string $periodoRef, int $materiaId = 0): ?array
    {
        $row = $this->db->fetch(
            "SELECT * FROM boletim_notas_manuais
             WHERE componente_id = :componente_id
               AND aluno_id = :aluno_id
               AND periodo_ref = :periodo_ref
               AND materia_id = :materia_id
             LIMIT 1",
            [
                'componente_id' => $componenteId,
                'aluno_id' => $alunoId,
                'periodo_ref' => $periodoRef,
                'materia_id' => $materiaId,
            ]
        );
        return $row ?: null;
    }

    /**
     * Lançamentos manuais por matéria de um componente (ex.: sobrescrita da Média
     * Final calculada, matéria a matéria, pra um aluno que ingressou sem dados de
     * origem em algumas matérias).
     *
     * @return array<int, array<string, mixed>> chave = materia_id
     */
    public function getManualNotesByComponente(int $componenteId, int $alunoId, string $periodoRef): array
    {
        if ($componenteId <= 0 || $alunoId <= 0) {
            return [];
        }
        $rows = $this->db->fetchAll(
            "SELECT * FROM boletim_notas_manuais
             WHERE componente_id = :componente_id
               AND aluno_id = :aluno_id
               AND periodo_ref = :periodo_ref
               AND materia_id <> 0",
            [
                'componente_id' => $componenteId,
                'aluno_id' => $alunoId,
                'periodo_ref' => $periodoRef,
            ]
        ) ?: [];

        $out = [];
        foreach ($rows as $r) {
            $out[(int) ($r['materia_id'] ?? 0)] = $r;
        }
        return $out;
    }

    /**
     * @param list<int> $componenteIds
     * @param list<int> $alunoIds
     * @return array<int, array<int, array<int, array<string, mixed>>>> [componente_id][aluno_id][materia_id]
     */
    public function getManualNotesPorAlunos(array $componenteIds, array $alunoIds, string $periodoRef): array
    {
        $componenteIds = array_values(array_unique(array_filter(array_map('intval', $componenteIds), static function ($id) {
            return $id > 0;
        })));
        $alunoIds = array_values(array_unique(array_filter(array_map('intval', $alunoIds), static function ($id) {
            return $id > 0;
        })));
        $periodoRef = substr(trim($periodoRef), 0, 60);
        if ($componenteIds === [] || $alunoIds === [] || $periodoRef === '') {
            return [];
        }
        $inComp = $this->sqlInIds($componenteIds, 'c_');
        $inAluno = $this->sqlInIds($alunoIds, 'a_');
        $rows = $this->db->fetchAll(
            "SELECT * FROM boletim_notas_manuais
             WHERE periodo_ref = :periodo_ref
               AND componente_id IN ({$inComp['sql']})
               AND aluno_id IN ({$inAluno['sql']})",
            ['periodo_ref' => $periodoRef] + $inComp['params'] + $inAluno['params']
        ) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $cid = (int) ($r['componente_id'] ?? 0);
            $aid = (int) ($r['aluno_id'] ?? 0);
            $mid = (int) ($r['materia_id'] ?? 0);
            $out[$cid][$aid][$mid] = $r;
        }

        return $out;
    }

    /**
     * Lista lançamentos manuais do mesmo componente/aluno em outros períodos (útil quando a simulação usa periodo_ref diferente do lançamento).
     *
     * @return list<array{periodo_ref: string, nota: float, updated_at: ?string}>
     */
    public function listManualNotesOtherPeriods(int $componenteId, int $alunoId, string $periodoRefAtual, int $limit = 8): array
    {
        if ($componenteId <= 0 || $alunoId <= 0) {
            return [];
        }
        $periodoRefAtual = trim($periodoRefAtual);
        $limit = max(1, min(20, $limit));
        $rows = $this->db->fetchAll(
            "SELECT periodo_ref, nota, updated_at
             FROM boletim_notas_manuais
             WHERE componente_id = :componente_id
               AND aluno_id = :aluno_id
               AND periodo_ref <> :periodo_ref
             ORDER BY updated_at DESC
             LIMIT {$limit}",
            [
                'componente_id' => $componenteId,
                'aluno_id' => $alunoId,
                'periodo_ref' => $periodoRefAtual,
            ]
        ) ?: [];

        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'periodo_ref' => (string) ($r['periodo_ref'] ?? ''),
                'nota' => (float) ($r['nota'] ?? 0),
                'updated_at' => isset($r['updated_at']) ? (string) $r['updated_at'] : null,
            ];
        }

        return $out;
    }

    /**
     * Decisão 24: nota manual do boletim depois do corte do período só com exceção da turma e
     * matéria. O período vem da regra do componente (bimestre = número do período).
     */
    private function bloqueioDePrazo(int $componenteId, int $alunoId, int $materiaId): ?string
    {
        if (!\App\Core\PadraoEduca::ativo()) {
            return null; // escola sem o padrão Educa: sem data de corte
        }
        try {
            $row = $this->db->fetch(
                'SELECT r.ano_letivo, r.bimestre, a.turma_id
                 FROM boletim_componentes c
                 INNER JOIN boletim_regras r ON r.id = c.regra_id
                 INNER JOIN alunos a ON a.id = :aluno
                 WHERE c.id = :c LIMIT 1',
                ['c' => $componenteId, 'aluno' => $alunoId]
            );
        } catch (\Throwable $e) {
            return null;
        }
        $ano = (int) ($row['ano_letivo'] ?? 0);
        $periodo = (int) ($row['bimestre'] ?? 0);
        $turmaId = (int) ($row['turma_id'] ?? 0);
        if ($ano <= 0 || $periodo <= 0 || $turmaId <= 0) {
            return null;
        }
        $s = (new \App\Modulos\Fechamento\Services\PrazoLancamentoService($this->db))->situacao($turmaId, $materiaId, $ano, $periodo);

        return $s['aberto'] ? null : $s['mensagem'];
    }

    public function removerNotaManual(int $componenteId, int $alunoId, string $periodoRef, int $materiaId = 0): array
    {
        $prazo = $this->bloqueioDePrazo($componenteId, $alunoId, $materiaId);
        if ($prazo !== null) {
            return ['success' => false, 'locked' => true, 'message' => $prazo];
        }
        $existente = $this->getManualNote($componenteId, $alunoId, $periodoRef, $materiaId);
        if (!$existente) {
            return ['success' => true, 'removed' => false];
        }
        if ((int) ($existente['bloqueado'] ?? 0) === 1) {
            return ['success' => false, 'locked' => true, 'message' => 'Nota bloqueada para edição.'];
        }
        $this->db->query("DELETE FROM boletim_notas_manuais WHERE id = :id", ['id' => (int) $existente['id']]);
        return ['success' => true, 'removed' => true];
    }

    public function saveManualNote(array $payload): array
    {
        $materiaId = (int) ($payload['materia_id'] ?? 0);
        $prazo = $this->bloqueioDePrazo((int) ($payload['componente_id'] ?? 0), (int) ($payload['aluno_id'] ?? 0), $materiaId);
        if ($prazo !== null) {
            return ['success' => false, 'locked' => true, 'message' => $prazo];
        }
        $existente = $this->getManualNote((int) $payload['componente_id'], (int) $payload['aluno_id'], (string) $payload['periodo_ref'], $materiaId);
        if ($existente && (int) ($existente['bloqueado'] ?? 0) === 1) {
            return [
                'success' => false,
                'locked' => true,
                'message' => 'Nota bloqueada para edição.',
            ];
        }

        if ($existente) {
            $this->db->update(
                "UPDATE boletim_notas_manuais
                 SET nota = :nota,
                     bloqueado = :bloqueado,
                     observacao = :observacao,
                     updated_at = NOW()
                 WHERE id = :id",
                [
                    'nota' => $payload['nota'],
                    'bloqueado' => !empty($payload['bloqueado']) ? 1 : 0,
                    'observacao' => $payload['observacao'] ?? null,
                    'id' => (int) $existente['id'],
                ]
            );

            return ['success' => true, 'updated' => true, 'id' => (int) $existente['id']];
        }

        $id = $this->db->insert(
            "INSERT INTO boletim_notas_manuais
             (regra_id, componente_id, aluno_id, materia_id, periodo_ref, nota, bloqueado, observacao)
             VALUES
             (:regra_id, :componente_id, :aluno_id, :materia_id, :periodo_ref, :nota, :bloqueado, :observacao)",
            [
                'regra_id' => (int) $payload['regra_id'],
                'componente_id' => (int) $payload['componente_id'],
                'aluno_id' => (int) $payload['aluno_id'],
                'materia_id' => $materiaId,
                'periodo_ref' => (string) $payload['periodo_ref'],
                'nota' => $payload['nota'] === null ? null : (float) $payload['nota'],
                'bloqueado' => !empty($payload['bloqueado']) ? 1 : 0,
                'observacao' => $payload['observacao'] ?? null,
            ]
        );

        return ['success' => true, 'updated' => false, 'id' => (int) $id];
    }

    public function getProvasFinalizadasByAluno(int $alunoId, ?string $inicio, ?string $fim, ?string $filtroTitulo = null, ?int $materiaId = null): array
    {
                $sql = "SELECT
                    pr.prova_id,
                    pr.aluno_id,
                    pr.nota,
                    pr.finalizado_em,
                    p.materia_id,
                    m.nome AS materia_nome,
                    p.titulo,
                    p.valor_total,
                    0 AS total_questoes,
                    0 AS acertos
                FROM provas_realizacoes pr
                INNER JOIN provas p ON p.id = pr.prova_id AND p.deleted_at IS NULL
                LEFT JOIN materias m ON m.id = p.materia_id
                WHERE pr.aluno_id = :aluno_id
                  AND pr.status = 'finalizado'";

        $params = ['aluno_id' => $alunoId];

        if ($inicio !== null && $fim !== null) {
            $iniD = substr((string) $inicio, 0, 10);
            $fimD = substr((string) $fim, 0, 10);
            $sql .= " AND (
                    (pr.finalizado_em IS NOT NULL AND pr.finalizado_em BETWEEN :inicio AND :fim)
                    OR (
                        p.data_inicio IS NOT NULL AND p.data_fim IS NOT NULL
                        AND CAST(p.data_fim AS DATE) >= :ini_d
                        AND CAST(p.data_inicio AS DATE) <= :fim_d
                    )
                )";
            $params['inicio'] = $inicio;
            $params['fim'] = $fim;
            $params['ini_d'] = $iniD;
            $params['fim_d'] = $fimD;
        }

        if ($filtroTitulo !== null && trim($filtroTitulo) !== '') {
            $terms = preg_split('/[|,]+/', trim($filtroTitulo), -1, PREG_SPLIT_NO_EMPTY);
            $terms = array_values(array_filter(array_map('trim', $terms)));
            if (count($terms) === 1) {
                $sql .= ' AND p.titulo LIKE :titulo';
                $params['titulo'] = '%' . $terms[0] . '%';
            } elseif (count($terms) > 1) {
                $ors = [];
                $ti = 0;
                foreach ($terms as $t) {
                    if ($t === '') {
                        continue;
                    }
                    $key = 'titulo_f_' . $ti++;
                    $ors[] = 'p.titulo LIKE :' . $key;
                    $params[$key] = '%' . $t . '%';
                }
                if ($ors !== []) {
                    $sql .= ' AND (' . implode(' OR ', $ors) . ')';
                }
            }
        }
        if ($materiaId !== null && $materiaId > 0) {
            $sql .= " AND p.materia_id = :materia_id";
            $params['materia_id'] = $materiaId;
        }

        $sql .= " ORDER BY pr.finalizado_em DESC, pr.id DESC";

        return $this->db->fetchAll($sql, $params);
    }

    public function getProvasFinalizadasByAlunoAndBloco(int $alunoId, int $blocoId, ?string $inicio, ?string $fim, ?int $materiaId = null): array
    {
        $ignoraInvalida = $this->hasColumn('provas_questoes', 'invalidada');
        $sqlTotalQuestoes = $ignoraInvalida
            ? "(SELECT COUNT(*) FROM provas_questoes pq WHERE pq.prova_id = pr.prova_id AND COALESCE(pq.invalidada, 0) = 0)"
            : "(SELECT COUNT(*) FROM provas_questoes pq WHERE pq.prova_id = pr.prova_id)";
        $sqlAcertos = $ignoraInvalida
            ? "(SELECT COUNT(DISTINCT rr.questao_id) FROM provas_respostas rr INNER JOIN provas_questoes pq ON pq.id = rr.questao_id AND COALESCE(pq.invalidada, 0) = 0 WHERE rr.prova_id = pr.prova_id AND rr.aluno_id = pr.aluno_id AND rr.correta = 1)"
            : "(SELECT COUNT(DISTINCT rr.questao_id) FROM provas_respostas rr WHERE rr.prova_id = pr.prova_id AND rr.aluno_id = pr.aluno_id AND rr.correta = 1)";
        $sql = "SELECT
                    pr.prova_id,
                    pr.aluno_id,
                    pr.nota,
                    pr.finalizado_em,
                    p.materia_id,
                    m.nome AS materia_nome,
                    p.titulo,
                    p.valor_total,
                    {$sqlTotalQuestoes} AS total_questoes,
                    {$sqlAcertos} AS acertos
                FROM provas_realizacoes pr
                INNER JOIN provas p ON p.id = pr.prova_id AND p.deleted_at IS NULL
                LEFT JOIN materias m ON m.id = p.materia_id
                INNER JOIN provas_blocos_vinculo pbv ON pbv.prova_id = pr.prova_id
                INNER JOIN provas_blocos pb ON pb.id = pbv.bloco_id AND pb.deleted_at IS NULL
                WHERE pr.aluno_id = :aluno_id
                  AND pbv.bloco_id = :bloco_id
                  AND pr.status = 'finalizado'";

        $params = [
            'aluno_id' => $alunoId,
            'bloco_id' => $blocoId,
        ];

        if ($inicio !== null && $fim !== null) {
            $sql .= " AND (
                    (pr.finalizado_em IS NOT NULL AND pr.finalizado_em BETWEEN :inicio AND :fim)
                    OR (
                        pb.data_prova IS NOT NULL
                        AND CAST(pb.data_prova AS CHAR) <> '0000-00-00'
                        AND pb.data_prova BETWEEN DATE(:inicio2) AND DATE(:fim2)
                    )
                )";
            $params['inicio'] = $inicio;
            $params['fim'] = $fim;
            $params['inicio2'] = $inicio;
            $params['fim2'] = $fim;
        }
        if ($materiaId !== null && $materiaId > 0) {
            $sql .= " AND p.materia_id = :materia_id";
            $params['materia_id'] = $materiaId;
        }

        $sql .= " ORDER BY pr.finalizado_em DESC, pr.id DESC";
        $online = $this->db->fetchAll($sql, $params) ?: [];
        $manual = $this->hasNotasLancadasBlocosTable()
            ? $this->fetchNotasLancadasPorBlocosAluno($alunoId, [$blocoId], $inicio, $fim, $materiaId)
            : [];

        return $this->mergeProvasOnlineENotasLancadas($online, $manual);
    }

    /**
     * Provas finalizadas vinculadas a qualquer um dos blocos informados (união).
     * Inclui notas de blocos em formato lançamento na pauta (provas_blocos_notas_lancadas).
     * Provas repetidas em mais de um bloco entram uma vez (DISTINCT por realização).
     *
     * O parâmetro $filtroTitulo é ignorado: o escopo já é definido pelos blocos e o título da prova
     * raramente repete o nome do bloco (ex.: bloco "Avaliação Bimestral" com provas sem a palavra "bimestral").
     *
     * @param list<int> $blocoIds
     * @return list<array<string,mixed>>
     */
    public function getProvasFinalizadasByAlunoAndBlocos(
        int $alunoId,
        array $blocoIds,
        ?string $inicio,
        ?string $fim,
        ?string $filtroTitulo = null,
        ?int $materiaId = null
    ): array {
        $blocoIds = array_values(array_unique(array_filter(array_map('intval', $blocoIds), static function ($id) {
            return $id > 0;
        })));
        if (empty($blocoIds)) {
            return [];
        }
        if (count($blocoIds) > 80) {
            $merged = [];
            foreach (array_chunk($blocoIds, 80) as $chunkBlocos) {
                $merged = array_merge(
                    $merged,
                    $this->getProvasFinalizadasByAlunoAndBlocos(
                        $alunoId,
                        $chunkBlocos,
                        $inicio,
                        $fim,
                        $filtroTitulo,
                        $materiaId
                    )
                );
            }

            return $this->mergeProvasOnlineENotasLancadas($merged, []);
        }
        $placeholders = implode(',', array_fill(0, count($blocoIds), '?'));

        $selectNotaUnica = $this->hasColumn('provas_blocos', 'nota_unica_todas_materias')
            ? 'pb.nota_unica_todas_materias'
            : '0 AS nota_unica_todas_materias';

        $sql = "SELECT DISTINCT
                    pr.id,
                    pr.prova_id,
                    pr.aluno_id,
                    pr.nota,
                    pr.finalizado_em,
                    pb.id AS bloco_id,
                    {$selectNotaUnica},
                    p.materia_id,
                    m.nome AS materia_nome,
                    p.titulo,
                    p.valor_total,
                    0 AS total_questoes,
                    0 AS acertos
                FROM provas_realizacoes pr
                INNER JOIN provas p ON p.id = pr.prova_id AND p.deleted_at IS NULL
                LEFT JOIN materias m ON m.id = p.materia_id
                INNER JOIN provas_blocos_vinculo pbv ON pbv.prova_id = pr.prova_id
                INNER JOIN provas_blocos pb ON pb.id = pbv.bloco_id AND pb.deleted_at IS NULL
                WHERE pr.aluno_id = ?
                  AND pbv.bloco_id IN ($placeholders)
                  AND pr.status = 'finalizado'";

        if ($inicio !== null && $fim !== null) {
            $sql .= ' AND (
                    (pr.finalizado_em IS NOT NULL AND pr.finalizado_em BETWEEN ? AND ?)
                    OR (
                        pb.data_prova IS NOT NULL
                        AND CAST(pb.data_prova AS CHAR) <> \'0000-00-00\'
                        AND pb.data_prova BETWEEN DATE(?) AND DATE(?)
                    )
                )';
        }
        if ($materiaId !== null && $materiaId > 0) {
            $sql .= ' AND p.materia_id = ?';
        }
        $sql .= ' ORDER BY pr.finalizado_em DESC, pr.id DESC';

        $execParams = array_merge([$alunoId], $blocoIds);
        if ($inicio !== null && $fim !== null) {
            $execParams[] = $inicio;
            $execParams[] = $fim;
            $execParams[] = $inicio;
            $execParams[] = $fim;
        }
        if ($materiaId !== null && $materiaId > 0) {
            $execParams[] = $materiaId;
        }

        $online = $this->db->fetchAll($sql, $execParams) ?: [];
        if ($online !== []) {
            $online = $this->anexarEstatisticasQuestoesNasProvas($online, [$alunoId]);
        }
        $manual = $this->hasNotasLancadasBlocosTable()
            ? $this->fetchNotasLancadasPorBlocosAluno($alunoId, $blocoIds, $inicio, $fim, $materiaId)
            : [];

        return $this->mergeProvasOnlineENotasLancadas($online, $manual);
    }

    /**
     * Provas finalizadas de vários alunos nos mesmos blocos, agrupadas por aluno_id.
     *
     * @param list<int> $alunoIds
     * @param list<int> $blocoIds
     * @return array<int, list<array<string,mixed>>>
     */
    public function getProvasFinalizadasPorAlunosAndBlocos(
        array $alunoIds,
        array $blocoIds,
        ?string $inicio,
        ?string $fim,
        ?string $filtroTitulo = null,
        ?int $materiaId = null,
        bool $incluirEstatisticasQuestoes = false
    ): array {
        $alunoIds = array_values(array_unique(array_filter(array_map('intval', $alunoIds), static function ($id) {
            return $id > 0;
        })));
        $blocoIds = array_values(array_unique(array_filter(array_map('intval', $blocoIds), static function ($id) {
            return $id > 0;
        })));
        if ($alunoIds === [] || $blocoIds === []) {
            return [];
        }
        if (count($alunoIds) > 500) {
            $porAluno = [];
            foreach (array_chunk($alunoIds, 500) as $chunkAlunos) {
                foreach ($this->getProvasFinalizadasPorAlunosAndBlocos(
                    $chunkAlunos,
                    $blocoIds,
                    $inicio,
                    $fim,
                    $filtroTitulo,
                    $materiaId,
                    $incluirEstatisticasQuestoes
                ) as $aid => $rows) {
                    $porAluno[(int) $aid] = $rows;
                }
            }

            return $porAluno;
        }
        if (count($blocoIds) > 80) {
            $porAluno = [];
            foreach (array_chunk($blocoIds, 80) as $chunkBlocos) {
                foreach ($this->getProvasFinalizadasPorAlunosAndBlocos(
                    $alunoIds,
                    $chunkBlocos,
                    $inicio,
                    $fim,
                    $filtroTitulo,
                    $materiaId,
                    $incluirEstatisticasQuestoes
                ) as $aid => $rows) {
                    $aid = (int) $aid;
                    if (!isset($porAluno[$aid])) {
                        $porAluno[$aid] = [];
                    }
                    foreach ($rows as $row) {
                        $porAluno[$aid][] = $row;
                    }
                }
            }

            return $porAluno;
        }

        $phAlunos = implode(',', array_fill(0, count($alunoIds), '?'));
        $phBlocos = implode(',', array_fill(0, count($blocoIds), '?'));
        $selectNotaUnica = $this->hasColumn('provas_blocos', 'nota_unica_todas_materias')
            ? 'pb.nota_unica_todas_materias'
            : '0 AS nota_unica_todas_materias';

        $sql = "SELECT DISTINCT
                    pr.id,
                    pr.prova_id,
                    pr.aluno_id,
                    pr.nota,
                    pr.finalizado_em,
                    pb.id AS bloco_id,
                    {$selectNotaUnica},
                    p.materia_id,
                    m.nome AS materia_nome,
                    p.titulo,
                    p.valor_total,
                    0 AS total_questoes,
                    0 AS acertos
                FROM provas_realizacoes pr
                INNER JOIN provas p ON p.id = pr.prova_id AND p.deleted_at IS NULL
                LEFT JOIN materias m ON m.id = p.materia_id
                INNER JOIN provas_blocos_vinculo pbv ON pbv.prova_id = pr.prova_id
                INNER JOIN provas_blocos pb ON pb.id = pbv.bloco_id AND pb.deleted_at IS NULL
                WHERE pr.aluno_id IN ($phAlunos)
                  AND pbv.bloco_id IN ($phBlocos)
                  AND pr.status = 'finalizado'";

        if ($inicio !== null && $fim !== null) {
            $sql .= ' AND (
                    (pr.finalizado_em IS NOT NULL AND pr.finalizado_em BETWEEN ? AND ?)
                    OR (
                        pb.data_prova IS NOT NULL
                        AND CAST(pb.data_prova AS CHAR) <> \'0000-00-00\'
                        AND pb.data_prova BETWEEN DATE(?) AND DATE(?)
                    )
                )';
        }
        if ($materiaId !== null && $materiaId > 0) {
            $sql .= ' AND p.materia_id = ?';
        }
        $sql .= ' ORDER BY pr.aluno_id ASC, pr.finalizado_em DESC, pr.id DESC';

        $execParams = array_merge($alunoIds, $blocoIds);
        if ($inicio !== null && $fim !== null) {
            $execParams[] = $inicio;
            $execParams[] = $fim;
            $execParams[] = $inicio;
            $execParams[] = $fim;
        }
        if ($materiaId !== null && $materiaId > 0) {
            $execParams[] = $materiaId;
        }

        $online = $this->db->fetchAll($sql, $execParams) ?: [];
        if ($incluirEstatisticasQuestoes && $online !== []) {
            $online = $this->anexarEstatisticasQuestoesNasProvas($online, $alunoIds);
        }
        $manual = $this->hasNotasLancadasBlocosTable()
            ? $this->fetchNotasLancadasPorBlocosAlunos($alunoIds, $blocoIds, $inicio, $fim, $materiaId)
            : [];
        $merged = $this->mergeProvasOnlineENotasLancadas($online, $manual);
        $porAluno = [];
        foreach ($merged as $row) {
            $aid = (int) ($row['aluno_id'] ?? 0);
            if ($aid > 0) {
                $porAluno[$aid][] = $row;
            }
        }

        return $porAluno;
    }

    /**
     * Conta acertos só nas provas que já vieram no lote (não varre provas_respostas inteira).
     *
     * @param list<array<string,mixed>> $rows
     * @param list<int> $alunoIds
     * @return list<array<string,mixed>>
     */
    private function anexarEstatisticasQuestoesNasProvas(array $rows, array $alunoIds): array
    {
        $provaIds = [];
        foreach ($rows as $row) {
            $pid = (int) ($row['prova_id'] ?? 0);
            if ($pid > 0 && $pid < 2000000000) {
                $provaIds[$pid] = true;
            }
        }
        $provaIds = array_keys($provaIds);
        if ($provaIds === [] || $alunoIds === []) {
            return $rows;
        }
        $phAlunos = implode(',', array_fill(0, count($alunoIds), '?'));
        $phProvas = implode(',', array_fill(0, count($provaIds), '?'));
        $ignoraInvalida = $this->hasColumn('provas_questoes', 'invalidada');
        $sqlStats = $ignoraInvalida
            ? "SELECT r.prova_id, r.aluno_id,
                    COUNT(DISTINCT CASE WHEN COALESCE(q.invalidada, 0) = 0 THEN r.questao_id END) AS respondidas,
                    COUNT(DISTINCT CASE WHEN r.correta = 1 AND COALESCE(q.invalidada, 0) = 0 THEN r.questao_id END) AS acertos
             FROM provas_respostas r
             LEFT JOIN provas_questoes q ON q.id = r.questao_id
             WHERE r.aluno_id IN ($phAlunos) AND r.prova_id IN ($phProvas)
             GROUP BY r.prova_id, r.aluno_id"
            : "SELECT prova_id, aluno_id,
                    COUNT(DISTINCT questao_id) AS respondidas,
                    COUNT(DISTINCT CASE WHEN correta = 1 THEN questao_id END) AS acertos
             FROM provas_respostas
             WHERE aluno_id IN ($phAlunos) AND prova_id IN ($phProvas)
             GROUP BY prova_id, aluno_id";
        $stats = $this->db->fetchAll($sqlStats, array_merge($alunoIds, $provaIds)) ?: [];
        $sqlTamanhos = $ignoraInvalida
            ? "SELECT prova_id, COUNT(*) AS total_questoes
             FROM provas_questoes
             WHERE prova_id IN ($phProvas) AND COALESCE(invalidada, 0) = 0
             GROUP BY prova_id"
            : "SELECT prova_id, COUNT(*) AS total_questoes
             FROM provas_questoes
             WHERE prova_id IN ($phProvas)
             GROUP BY prova_id";
        $tamanhos = $this->db->fetchAll($sqlTamanhos, $provaIds) ?: [];
        $tamanhoPorProva = [];
        foreach ($tamanhos as $tam) {
            $pidTam = (int) ($tam['prova_id'] ?? 0);
            if ($pidTam > 0) {
                $tamanhoPorProva[$pidTam] = (int) ($tam['total_questoes'] ?? 0);
            }
        }
        $mapa = [];
        foreach ($stats as $st) {
            $chave = (int) ($st['aluno_id'] ?? 0) . ':' . (int) ($st['prova_id'] ?? 0);
            $mapa[$chave] = $st;
        }
        foreach ($rows as $i => $row) {
            $pid = (int) ($row['prova_id'] ?? 0);
            if ($pid <= 0 || $pid >= 2000000000) {
                continue;
            }
            $chave = (int) ($row['aluno_id'] ?? 0) . ':' . $pid;
            $acertos = isset($mapa[$chave]) ? (int) ($mapa[$chave]['acertos'] ?? 0) : 0;
            $respondidas = isset($mapa[$chave]) ? (int) ($mapa[$chave]['respondidas'] ?? 0) : 0;
            $cadastro = (int) ($tamanhoPorProva[$pid] ?? 0);
            $total = $cadastro > 0 ? $cadastro : $respondidas;
            if ($total <= 0) {
                continue;
            }
            if ($acertos > $total) {
                $acertos = $total;
            }
            $rows[$i]['total_questoes'] = $total;
            $rows[$i]['acertos'] = $acertos;
        }

        return $rows;
    }

    /**
     * Blocos em formato "lançamento de nota" usam {@see provas_blocos_notas_lancadas}, não provas_realizacoes.
     */
    private function hasNotasLancadasBlocosTable(): bool
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        try {
            $row = $this->db->fetch("SHOW TABLES LIKE 'provas_blocos_notas_lancadas'");
            $cache = $row !== false && $row !== null;

            return $cache;
        } catch (\Throwable $e) {
            error_log('BoletimConfig hasNotasLancadasBlocosTable: ' . $e->getMessage());
            $cache = false;

            return false;
        }
    }

    /**
     * Notas digitadas na pauta do bloco (evento lançamento_nota), no mesmo escopo de datas que provas online.
     * Inclui lançamento mesmo se a matéria não estiver mais em provas_blocos_professores
     * (comum após reimport/seed com vínculo incompleto no 1º bimestre).
     *
     * @param list<int> $blocoIds
     * @return list<array<string,mixed>>
     */
    private function fetchNotasLancadasPorBlocosAluno(
        int $alunoId,
        array $blocoIds,
        ?string $inicio,
        ?string $fim,
        ?int $materiaId
    ): array {
        $blocoIds = array_values(array_unique(array_filter(array_map('intval', $blocoIds), static function ($id) {
            return $id > 0;
        })));
        if ($blocoIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($blocoIds), '?'));
        $selectNotaUnica = $this->hasColumn('provas_blocos', 'nota_unica_todas_materias')
            ? 'pb.nota_unica_todas_materias'
            : '0 AS nota_unica_todas_materias';

        $sql = "SELECT
                    n.id,
                    n.bloco_id,
                    n.professor_id,
                    (2000000000 + n.id) AS prova_id,
                    n.aluno_id,
                    n.nota,
                    COALESCE(n.updated_at, CONCAT(pb.data_prova, ' 12:00:00')) AS finalizado_em,
                    {$selectNotaUnica},
                    pb.data_prova,
                    n.materia_id AS nota_materia_id,
                    m.nome AS nota_materia_nome,
                    n.materia_id AS materia_id,
                    m.nome AS materia_nome,
                    (
                        SELECT pbp2.materia_id
                        FROM provas_blocos_professores pbp2
                        WHERE pbp2.bloco_id = n.bloco_id
                          AND pbp2.professor_id = n.professor_id
                        ORDER BY (pbp2.materia_id = n.materia_id) DESC, pbp2.id ASC
                        LIMIT 1
                    ) AS professor_materia_id,
                    (
                        SELECT m2.nome
                        FROM provas_blocos_professores pbp2
                        INNER JOIN materias m2 ON m2.id = pbp2.materia_id
                        WHERE pbp2.bloco_id = n.bloco_id
                          AND pbp2.professor_id = n.professor_id
                        ORDER BY (pbp2.materia_id = n.materia_id) DESC, pbp2.id ASC
                        LIMIT 1
                    ) AS professor_materia_nome,
                    CONCAT(COALESCE(pb.titulo, 'Bloco'), ' (pauta)') AS titulo,
                    NULL AS valor_total,
                    0 AS total_questoes,
                    0 AS acertos
                FROM provas_blocos_notas_lancadas n
                INNER JOIN provas_blocos pb ON pb.id = n.bloco_id AND pb.deleted_at IS NULL
                LEFT JOIN materias m ON m.id = n.materia_id
                WHERE n.aluno_id = ?
                  AND n.bloco_id IN ($placeholders)
                  AND n.nota IS NOT NULL
                  AND n.materia_id > 0";
        // Sem filtro em provas_blocos_professores: a pauta pode ter nota de matéria
        // que depois saiu do vínculo do bloco (ex.: Arte no 1SM24 com lançamento órfão).

        $params = array_merge([$alunoId], $blocoIds);
        if ($inicio !== null && $fim !== null) {
            $sql .= ' AND (
                    (n.updated_at IS NOT NULL AND n.updated_at BETWEEN ? AND ?)
                    OR (
                        pb.data_prova IS NOT NULL
                        AND CAST(pb.data_prova AS CHAR) <> \'0000-00-00\'
                        AND pb.data_prova BETWEEN DATE(?) AND DATE(?)
                    )
                )';
            $params[] = $inicio;
            $params[] = $fim;
            $params[] = $inicio;
            $params[] = $fim;
        }
        if ($materiaId !== null && $materiaId > 0) {
            $sql .= ' AND n.materia_id = ?';
            $params[] = $materiaId;
        }
        $sql .= ' ORDER BY finalizado_em DESC, n.id DESC';

        try {
            return $this->db->fetchAll($sql, $params) ?: [];
        } catch (\Throwable $e) {
            error_log('BoletimConfig fetchNotasLancadasPorBlocosAluno: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * @param list<int> $alunoIds
     * @param list<int> $blocoIds
     * @return list<array<string,mixed>>
     */
    private function fetchNotasLancadasPorBlocosAlunos(
        array $alunoIds,
        array $blocoIds,
        ?string $inicio,
        ?string $fim,
        ?int $materiaId
    ): array {
        $alunoIds = array_values(array_unique(array_filter(array_map('intval', $alunoIds), static function ($id) {
            return $id > 0;
        })));
        $blocoIds = array_values(array_unique(array_filter(array_map('intval', $blocoIds), static function ($id) {
            return $id > 0;
        })));
        if ($alunoIds === [] || $blocoIds === []) {
            return [];
        }
        $phAlunos = implode(',', array_fill(0, count($alunoIds), '?'));
        $phBlocos = implode(',', array_fill(0, count($blocoIds), '?'));
        $selectNotaUnica = $this->hasColumn('provas_blocos', 'nota_unica_todas_materias')
            ? 'pb.nota_unica_todas_materias'
            : '0 AS nota_unica_todas_materias';

        $sql = "SELECT
                    n.id,
                    n.bloco_id,
                    n.professor_id,
                    (2000000000 + n.id) AS prova_id,
                    n.aluno_id,
                    n.nota,
                    COALESCE(n.updated_at, CONCAT(pb.data_prova, ' 12:00:00')) AS finalizado_em,
                    {$selectNotaUnica},
                    pb.data_prova,
                    n.materia_id AS nota_materia_id,
                    m.nome AS nota_materia_nome,
                    n.materia_id AS materia_id,
                    m.nome AS materia_nome,
                    n.materia_id AS professor_materia_id,
                    m.nome AS professor_materia_nome,
                    CONCAT(COALESCE(pb.titulo, 'Bloco'), ' (pauta)') AS titulo,
                    NULL AS valor_total,
                    0 AS total_questoes,
                    0 AS acertos
                FROM provas_blocos_notas_lancadas n
                INNER JOIN provas_blocos pb ON pb.id = n.bloco_id AND pb.deleted_at IS NULL
                LEFT JOIN materias m ON m.id = n.materia_id
                WHERE n.aluno_id IN ($phAlunos)
                  AND n.bloco_id IN ($phBlocos)
                  AND n.nota IS NOT NULL
                  AND n.materia_id > 0";
        // Idem fetch por aluno: nota na pauta vale mesmo sem linha atual em pbp.

        $params = array_merge($alunoIds, $blocoIds);
        if ($inicio !== null && $fim !== null) {
            $sql .= ' AND (
                    (n.updated_at IS NOT NULL AND n.updated_at BETWEEN ? AND ?)
                    OR (
                        pb.data_prova IS NOT NULL
                        AND CAST(pb.data_prova AS CHAR) <> \'0000-00-00\'
                        AND pb.data_prova BETWEEN DATE(?) AND DATE(?)
                    )
                )';
            $params[] = $inicio;
            $params[] = $fim;
            $params[] = $inicio;
            $params[] = $fim;
        }
        if ($materiaId !== null && $materiaId > 0) {
            $sql .= ' AND n.materia_id = ?';
            $params[] = $materiaId;
        }
        $sql .= ' ORDER BY n.aluno_id ASC, finalizado_em DESC, n.id DESC';

        try {
            $rows = $this->db->fetchAll($sql, $params) ?: [];
        } catch (\Throwable $e) {
            error_log('BoletimConfig fetchNotasLancadasPorBlocosAlunos: ' . $e->getMessage());

            return [];
        }

        $seen = [];
        $out = [];
        foreach ($rows as $row) {
            $key = (int) ($row['id'] ?? 0);
            if ($key > 0 && isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @param list<array<string,mixed>> $online
     * @param list<array<string,mixed>> $manual
     * @return list<array<string,mixed>>
     */
    private function mergeProvasOnlineENotasLancadas(array $online, array $manual): array
    {
        $merged = array_merge($online, $manual);
        usort($merged, static function ($a, $b) {
            $ta = strtotime((string) ($a['finalizado_em'] ?? '')) ?: 0;
            $tb = strtotime((string) ($b['finalizado_em'] ?? '')) ?: 0;

            return $tb <=> $ta;
        });

        return $merged;
    }

    public function getAvailableExamBlocks(int $limit = 300): array
    {
        $limit = max(1, min($limit, 1000));
        $temTipoAvaliacao = $this->hasColumn('provas_blocos', 'tipo_avaliacao_id') && $this->hasTable('provas_tipos_avaliacao');
        $selectTipo = $temTipoAvaliacao
            ? 'pb.tipo_avaliacao_id, pta.nome AS tipo_avaliacao_nome'
            : 'NULL AS tipo_avaliacao_id, NULL AS tipo_avaliacao_nome';
        $joinTipo = $temTipoAvaliacao ? 'LEFT JOIN provas_tipos_avaliacao pta ON pta.id = pb.tipo_avaliacao_id AND pta.deleted_at IS NULL' : '';

        return $this->db->fetchAll(
            "SELECT pb.id, pb.titulo, pb.data_prova, pb.ano_letivo, pb.bimestre, {$selectTipo}
             FROM provas_blocos pb
             {$joinTipo}
             WHERE pb.deleted_at IS NULL
             ORDER BY pb.data_prova DESC, pb.id DESC
             LIMIT {$limit}"
        );
    }

    private function hasColumn(string $table, string $column): bool
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table) || !preg_match('/^[a-zA-Z0-9_]+$/', $column)) {
            return false;
        }
        $cacheKey = $table . '.' . $column;
        if (array_key_exists($cacheKey, $this->colunaExisteCache)) {
            return $this->colunaExisteCache[$cacheKey];
        }
        $existe = false;
        try {
            $row = $this->db->fetch(
                "SELECT 1 AS ok FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :col
                 LIMIT 1",
                ['table' => $table, 'col' => $column]
            );
            if (!empty($row)) {
                $existe = true;
            }
        } catch (\Throwable $e) {
            // Tenant sem information_schema: cai no SHOW COLUMNS.
        }
        if (!$existe) {
            try {
                $row = $this->db->fetch("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
                $existe = !empty($row);
            } catch (\Throwable $e) {
                $existe = false;
            }
        }
        $this->colunaExisteCache[$cacheKey] = $existe;
        return $existe;
    }

    private function hasTable(string $table): bool
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            return false;
        }
        if (array_key_exists($table, $this->tabelaExisteCache)) {
            return $this->tabelaExisteCache[$table];
        }
        try {
            $row = $this->db->fetch(
                "SELECT 1 AS ok FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table
                 LIMIT 1",
                ['table' => $table]
            );
            return $this->tabelaExisteCache[$table] = !empty($row);
        } catch (\Throwable $e) {
            return $this->tabelaExisteCache[$table] = false;
        }
    }

    public function getAvailableSubjects(int $limit = 300): array
    {
        $limit = max(1, min($limit, 2000));
        $cacheKey = 'lim' . $limit;
        if (isset($this->materiasDisponiveisCache[$cacheKey])) {
            return $this->materiasDisponiveisCache[$cacheKey];
        }
        $sqlFiltroRotulo = '';
        try {
            $colPai = $this->db->fetch("SHOW COLUMNS FROM materias LIKE 'pai_id'");
            if ($colPai) {
                $sqlFiltroRotulo .= " AND m.id NOT IN (SELECT DISTINCT pai_id FROM materias WHERE pai_id IS NOT NULL AND pai_id > 0)";
            }
            $colAv = $this->db->fetch("SHOW COLUMNS FROM materias LIKE 'permite_avaliacao'");
            if ($colAv) {
                $sqlFiltroRotulo .= " AND m.permite_avaliacao = 1";
            }
        } catch (\Throwable $e) {
            $sqlFiltroRotulo = '';
        }
        $rows = $this->db->fetchAll(
            "SELECT m.id, m.nome
             FROM materias m
             WHERE 1=1{$sqlFiltroRotulo}
             ORDER BY m.nome ASC
             LIMIT {$limit}"
        ) ?: [];
        $this->materiasDisponiveisCache[$cacheKey] = $rows;

        return $rows;
    }

    /**
     * Ordem das matérias no boletim (matriz curricular). Sem matriz, usa o id de cadastro.
     *
     * @param list<int> $seriesIds
     * @param list<int> $turmasIds
     * @return array<int, int> materia_id => ordem
     */
    public function mapaOrdemBoletimMaterias(array $seriesIds = [], array $turmasIds = []): array
    {
        $seriesIds = array_values(array_unique(array_filter(array_map('intval', $seriesIds), static fn ($id) => $id > 0)));
        $turmasIds = array_values(array_unique(array_filter(array_map('intval', $turmasIds), static fn ($id) => $id > 0)));
        $cacheKey = implode(',', $seriesIds) . '|' . implode(',', $turmasIds);
        if (isset($this->mapaOrdemBoletimCache[$cacheKey])) {
            return $this->mapaOrdemBoletimCache[$cacheKey];
        }

        $out = [];
        foreach ($this->getAvailableSubjects(2000) as $m) {
            $id = (int) ($m['id'] ?? 0);
            if ($id > 0) {
                $out[$id] = 100000 + $id;
            }
        }
        $out = $this->aplicarOrdemOficialNoMapa($out);
        if (!$this->hasTable('matrizes_curriculares_componentes')) {
            $this->mapaOrdemBoletimCache[$cacheKey] = $out;
            return $out;
        }

        $rows = [];

        if ($turmasIds !== [] && $this->hasColumn('turmas', 'matriz_curricular_id')) {
            $params = [];
            $ph = [];
            foreach ($turmasIds as $i => $tid) {
                $key = 't' . $i;
                $ph[] = ':' . $key;
                $params[$key] = $tid;
            }
            $rows = $this->db->fetchAll(
                'SELECT mcc.materia_id, MIN(mcc.ordem_boletim) AS ordem
                 FROM turmas t
                 INNER JOIN matrizes_curriculares_componentes mcc ON mcc.matriz_id = t.matriz_curricular_id
                 WHERE t.id IN (' . implode(',', $ph) . ')
                 GROUP BY mcc.materia_id',
                $params
            ) ?: [];
        }

        if ($rows === [] && $seriesIds !== [] && $this->hasTable('matrizes_curriculares')) {
            $params = [];
            $ph = [];
            foreach ($seriesIds as $i => $sid) {
                $key = 's' . $i;
                $ph[] = ':' . $key;
                $params[$key] = $sid;
            }
            $rows = $this->db->fetchAll(
                'SELECT mcc.materia_id, MIN(mcc.ordem_boletim) AS ordem
                 FROM matrizes_curriculares mx
                 INNER JOIN matrizes_curriculares_componentes mcc ON mcc.matriz_id = mx.id
                 WHERE mx.serie_id IN (' . implode(',', $ph) . ')
                 GROUP BY mcc.materia_id',
                $params
            ) ?: [];
        }

        if ($rows === []) {
            $rows = $this->db->fetchAll(
                'SELECT materia_id, MIN(ordem_boletim) AS ordem
                 FROM matrizes_curriculares_componentes
                 GROUP BY materia_id'
            ) ?: [];
        }

        foreach ($rows as $r) {
            $mid = (int) ($r['materia_id'] ?? 0);
            if ($mid <= 0) {
                continue;
            }
            $out[$mid] = (int) ($r['ordem'] ?? 0);
        }

        $out = $this->aplicarOrdemOficialNoMapa($out);
        $this->mapaOrdemBoletimCache[$cacheKey] = $out;
        return $out;
    }

    /**
     * Inclui o pai oficial e usa a menor ordem dos filhos.
     *
     * @param array<int, int> $out
     * @return array<int, int>
     */
    private function aplicarOrdemOficialNoMapa(array $out): array
    {
        $pathComp = dirname(__DIR__) . '/Education/ComponenteCurricular.php';
        if (!is_file($pathComp)) {
            return $out;
        }
        require_once $pathComp;
        try {
            $comp = new \App\Models\Education\ComponenteCurricular();
            foreach ($comp->getOficiaisParaMatriz(true) as $of) {
                $oid = (int) ($of['id'] ?? 0);
                if ($oid > 0 && !isset($out[$oid])) {
                    $out[$oid] = 100000 + $oid;
                }
            }
            foreach ($comp->mapaPaiPorFilho() as $filhoId => $paiId) {
                $filhoId = (int) $filhoId;
                $paiId = (int) $paiId;
                if ($filhoId <= 0 || $paiId <= 0 || !isset($out[$filhoId])) {
                    continue;
                }
                if (!isset($out[$paiId]) || $out[$paiId] > $out[$filhoId]) {
                    $out[$paiId] = $out[$filhoId];
                }
            }
        } catch (\Throwable $e) {
            return $out;
        }
        return $out;
    }

    /**
     * Lançamento manual de blocos calculados (ex.: Média Final) precisa de um valor
     * por matéria, não só um valor global por componente (ENAC/manual segue global).
     * Adiciona materia_id (0 = sem matéria/legado) e troca a UNIQUE para incluir essa
     * coluna, sem apagar nenhuma nota já lançada.
     */
    private function ensureNotaManualMateriaColumn(): void
    {
        $exists = $this->db->fetch(
            "SELECT 1
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'boletim_notas_manuais'
               AND COLUMN_NAME = 'materia_id'
             LIMIT 1"
        );
        if (!$exists) {
            $this->db->query("ALTER TABLE boletim_notas_manuais ADD COLUMN materia_id INT NOT NULL DEFAULT 0 AFTER aluno_id");
        }

        $oldUnique = $this->db->fetch(
            "SELECT 1
             FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'boletim_notas_manuais'
               AND INDEX_NAME = 'uk_boletim_notas_manuais_item'
             LIMIT 1"
        );
        $newUnique = $this->db->fetch(
            "SELECT 1
             FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'boletim_notas_manuais'
               AND INDEX_NAME = 'uk_boletim_notas_manuais_item_materia'
             LIMIT 1"
        );
        if ($oldUnique && !$newUnique) {
            // uk_boletim_notas_manuais_item é o único índice que começa com
            // componente_id, então o MySQL usa ele pra suportar a FK
            // fk_boletim_notas_manuais_componente e recusa o DROP direto
            // (erro 1553). Cria um índice simples equivalente antes de dropar.
            $idxComponente = $this->db->fetch(
                "SELECT 1
                 FROM INFORMATION_SCHEMA.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'boletim_notas_manuais'
                   AND INDEX_NAME = 'idx_boletim_notas_manuais_componente'
                 LIMIT 1"
            );
            if (!$idxComponente) {
                $this->db->query("ALTER TABLE boletim_notas_manuais ADD INDEX idx_boletim_notas_manuais_componente (componente_id)");
            }
            $this->db->query("ALTER TABLE boletim_notas_manuais DROP INDEX uk_boletim_notas_manuais_item");
            $this->db->query("ALTER TABLE boletim_notas_manuais ADD UNIQUE KEY uk_boletim_notas_manuais_item_materia (componente_id, aluno_id, periodo_ref, materia_id)");
        }

        // Escolas antigas (tabela criada antes desta feature) ainda têm `nota
        // NOT NULL` — sem isso não dá pra gravar uma sobrescrita manual
        // explicitamente "sem nota" (ver migration 2026_08_19_boletim_nota_manual_vazia.sql).
        $notaNullable = $this->db->fetch(
            "SELECT 1
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'boletim_notas_manuais'
               AND COLUMN_NAME = 'nota'
               AND IS_NULLABLE = 'YES'
             LIMIT 1"
        );
        if (!$notaNullable) {
            $this->db->query("ALTER TABLE boletim_notas_manuais MODIFY COLUMN nota DECIMAL(8,2) NULL DEFAULT NULL");
        }
    }

    /**
     * periodo_ref nasceu pensado em códigos curtos (ex.: "B1-2026"), mas a tela de
     * simulação por intervalo de datas gera "RANGE:2026-04-01:2026-06-30" (27+
     * caracteres), que não cabe em VARCHAR(20) e quebrava a edição inline com
     * SQLSTATE 22001 (1406 Data too long) — a request falhava com 500 e o
     * fetch() do navegador não tinha JSON pra ler, parecendo que o botão "não
     * fazia nada". Alarga pra VARCHAR(60) nas 3 tabelas que guardam periodo_ref.
     */
    private function ensurePeriodoRefWidth(): void
    {
        $tabelas = ['boletim_notas_manuais', 'boletim_resultados_gerados', 'boletim_log_geracoes'];
        foreach ($tabelas as $tabela) {
            $col = $this->db->fetch(
                "SELECT CHARACTER_MAXIMUM_LENGTH AS len
                 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = :tabela
                   AND COLUMN_NAME = 'periodo_ref'",
                ['tabela' => $tabela]
            );
            if ($col && (int) ($col['len'] ?? 0) < 60) {
                $this->db->query("ALTER TABLE {$tabela} MODIFY COLUMN periodo_ref VARCHAR(60) NOT NULL");
            }
        }
    }

    private function ensureComponenteColumn(string $column, string $sqlAlter): void
    {
        $exists = $this->db->fetch(
            "SELECT 1
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'boletim_componentes'
               AND COLUMN_NAME = :column_name
             LIMIT 1",
            ['column_name' => $column]
        );

        if ($exists) {
            return;
        }

        $this->db->query($sqlAlter);
    }

    private function ensureRegraColumn(string $column, string $sqlAlter): void
    {
        $exists = $this->db->fetch(
            "SELECT 1
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'boletim_regras'
               AND COLUMN_NAME = :column_name
             LIMIT 1",
            ['column_name' => $column]
        );

        if ($exists) {
            return;
        }

        $this->db->query($sqlAlter);
    }

    private function ensureBoletimResultadoColumn(string $column, string $sqlAlter): void
    {
        $exists = $this->db->fetch(
            "SELECT 1
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'boletim_resultados_gerados'
               AND COLUMN_NAME = :column_name
             LIMIT 1",
            ['column_name' => $column]
        );

        if ($exists) {
            $this->colunaExisteCache['boletim_resultados_gerados.' . $column] = true;
            return;
        }
        $this->db->query($sqlAlter);
        $this->colunaExisteCache['boletim_resultados_gerados.' . $column] = true;
    }

    private function ensureBoletimResultadoNoUniqueByMateriaRef(): void
    {
        try {
            $idxRows = $this->db->fetchAll(
                "SELECT INDEX_NAME, COLUMN_NAME, SEQ_IN_INDEX
                 FROM INFORMATION_SCHEMA.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'boletim_resultados_gerados'
                   AND INDEX_NAME = 'uk_boletim_resultados_item'
                 ORDER BY SEQ_IN_INDEX ASC"
            ) ?: [];
            if (!empty($idxRows)) {
                $this->db->query("ALTER TABLE boletim_resultados_gerados DROP INDEX uk_boletim_resultados_item");
            }
        } catch (\Throwable $e) {
            error_log('BoletimConfig ensureBoletimResultadoNoUniqueByMateriaRef: ' . $e->getMessage());
        }
    }

    private function ensureBoletimResultadoMateriaIdNullable(): void
    {
        try {
            $col = $this->db->fetch(
                "SELECT IS_NULLABLE AS is_nullable
                 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'boletim_resultados_gerados'
                   AND COLUMN_NAME = 'materia_id'
                 LIMIT 1"
            );
            $isNullable = strtoupper(trim((string) ($col['is_nullable'] ?? 'YES')));
            if ($isNullable === 'YES') {
                return;
            }
            $this->db->query("ALTER TABLE boletim_resultados_gerados MODIFY COLUMN materia_id INT NULL");
        } catch (\Throwable $e) {
            error_log('BoletimConfig ensureBoletimResultadoMateriaIdNullable: ' . $e->getMessage());
        }
    }

    private function normalizeCalcType(string $calcType): string
    {
        $calcType = strtolower(trim($calcType));
        $allowed = ['media', 'soma', 'maior', 'ultima'];
        return in_array($calcType, $allowed, true) ? $calcType : 'media';
    }

    /**
     * @param mixed $modo
     */
    private function normalizeMateriaUnicaModo($modo): string
    {
        return strtolower(trim((string) $modo)) === 'media' ? 'media' : 'soma';
    }

    private function normalizeSourceTypeForSave(string $sourceType): string
    {
        $t = strtolower(trim($sourceType));
        if ($t === 'jornadas') {
            return 'jornadas';
        }
        if ($t === 'calculado') {
            return 'calculado';
        }
        if ($t === 'evento_boletim') {
            return 'evento_boletim';
        }
        if ($t === 'faltas_evento') {
            return 'faltas_evento';
        }
        if ($t === 'nenhuma') {
            return 'nenhuma';
        }

        return 'provas_sistema';
    }

    private function ensureSourceTypeIncludesJornadas(): void
    {
        $row = $this->db->fetch(
            "SELECT COLUMN_TYPE AS ct
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'boletim_componentes'
               AND COLUMN_NAME = 'source_type'
             LIMIT 1"
        );
        $ct = strtolower((string) ($row['ct'] ?? ''));
        if (
            $ct !== ''
            && strpos($ct, 'jornadas') !== false
            && strpos($ct, 'calculado') !== false
            && strpos($ct, 'evento_boletim') !== false
            && strpos($ct, 'faltas_evento') !== false
            && strpos($ct, 'nenhuma') !== false
        ) {
            return;
        }
        try {
            $this->db->query(
                "ALTER TABLE boletim_componentes
                 MODIFY COLUMN source_type ENUM('provas_sistema','manual','jornadas','calculado','evento_boletim','faltas_evento','nenhuma') NOT NULL DEFAULT 'provas_sistema'"
            );
        } catch (\Throwable $e) {
            error_log('BoletimConfig ensureSourceTypeIncludesJornadas: ' . $e->getMessage());
        }
    }

    /**
     * @param mixed $value
     */
    private function trimConfigJson($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_array($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $s = trim((string) $value);
        if ($s === '') {
            return null;
        }

        return strlen($s) > 65000 ? substr($s, 0, 65000) : $s;
    }

    private function trimNullableVarchar(?string $value, int $maxLen): ?string
    {
        $v = trim((string) $value);
        if ($v === '') {
            return null;
        }
        return mb_substr($v, 0, max(1, $maxLen), 'UTF-8');
    }

    /**
     * @param mixed $value
     */
    private function trimBlocosIdsCsv($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $s = trim((string) $value);

        return $s === '' ? null : substr($s, 0, 500);
    }

    public function existsRuleCode(string $codigo, ?int $exceptId = null): bool
    {
        $codigo = trim($codigo);
        if ($codigo === '') {
            return false;
        }
        $params = ['codigo' => $codigo];
        $sql = "SELECT id FROM boletim_regras WHERE codigo = :codigo AND ativo = 1";
        if ($exceptId !== null && $exceptId > 0) {
            $sql .= " AND id <> :id";
            $params['id'] = $exceptId;
        }
        $sql .= " LIMIT 1";

        $row = $this->db->fetch($sql, $params);
        return !empty($row);
    }

    private function normalizeRuleCode(?string $codigo, string $fallbackNome): ?string
    {
        $raw = trim((string) $codigo);
        if ($raw === '') {
            $raw = trim($fallbackNome);
        }
        $raw = mb_strtolower($raw, 'UTF-8');
        $map = [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c',
        ];
        $raw = strtr($raw, $map);
        $raw = preg_replace('/[^a-z0-9]+/', '-', $raw) ?? '';
        $raw = trim($raw, '-');
        if ($raw === '') {
            return null;
        }

        return substr($raw, 0, 120);
    }

    public function setBoletimId(int $regraId, ?int $boletimId): void
    {
        if ($regraId <= 0 || !$this->hasColumn('boletim_regras', 'boletim_id')) {
            return;
        }
        $this->db->update(
            "UPDATE boletim_regras SET boletim_id = :boletim_id WHERE id = :id",
            [
                'id' => $regraId,
                'boletim_id' => ($boletimId !== null && $boletimId > 0) ? $boletimId : null,
            ]
        );
    }

    /**
     * Espelha as matérias do modelo nos eventos de notas vinculados (exibir_em=notas).
     *
     * @param list<int> $materiasIds
     * @param list<int> $seriesIds
     * @param list<int> $turmasIds
     */
    public function sincronizarEscopoEventosNotasDoBoletim(
        int $boletimId,
        array $materiasIds,
        array $seriesIds = [],
        array $turmasIds = []
    ): void {
        if ($boletimId <= 0 || !$this->hasColumn('boletim_regras', 'boletim_id')) {
            return;
        }
        $materiasJson = $this->trimConfigJson(json_encode(
            array_values(array_unique(array_filter(array_map('intval', $materiasIds), static fn ($id) => $id > 0))),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));
        $seriesJson = $this->trimConfigJson(json_encode(
            array_values(array_unique(array_filter(array_map('intval', $seriesIds), static fn ($id) => $id > 0))),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));
        $turmasJson = $this->trimConfigJson(json_encode(
            array_values(array_unique(array_filter(array_map('intval', $turmasIds), static fn ($id) => $id > 0))),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));
        $this->db->update(
            "UPDATE boletim_regras
             SET materias_ids = :materias_ids,
                 series_ids = :series_ids,
                 turmas_ids = :turmas_ids
             WHERE boletim_id = :boletim_id
               AND ativo = 1
               AND exibir_em = 'notas'",
            [
                'boletim_id' => $boletimId,
                'materias_ids' => $materiasJson,
                'series_ids' => $seriesJson,
                'turmas_ids' => $turmasJson,
            ]
        );
    }

    public function desvincularEventosDoBoletim(int $boletimId): void
    {
        if ($boletimId <= 0 || !$this->hasColumn('boletim_regras', 'boletim_id')) {
            return;
        }
        $this->db->update(
            "UPDATE boletim_regras SET boletim_id = NULL WHERE boletim_id = :boletim_id",
            ['boletim_id' => $boletimId]
        );
    }

    /**
     * @return array<int,int> bimestre => regra_id (inclui códigos de recuperação 61–90)
     */
    public function fontesBimestresDoBoletim(int $boletimId): array
    {
        $out = [1 => 0, 2 => 0, 3 => 0, 4 => 0];
        if ($boletimId <= 0 || !$this->hasColumn('boletim_regras', 'boletim_id')) {
            return $out;
        }
        $rows = $this->db->fetchAll(
            "SELECT id, bimestre FROM boletim_regras
             WHERE ativo = 1 AND exibir_em = 'notas' AND boletim_id = :boletim_id
             ORDER BY updated_at ASC, id ASC",
            ['boletim_id' => $boletimId]
        ) ?: [];
        foreach ($rows as $row) {
            $bim = (int) ($row['bimestre'] ?? 0);
            if ($this->normalizeBimestre($bim) === null) {
                continue;
            }
            $out[$bim] = (int) ($row['id'] ?? 0);
        }
        return $out;
    }

    /**
     * @return array<int,int> boletim_id => quantidade
     */
    public function contarEventosNotasPorBoletim(): array
    {
        if (!$this->hasColumn('boletim_regras', 'boletim_id')) {
            return [];
        }
        $rows = $this->db->fetchAll(
            "SELECT boletim_id, COUNT(*) AS qtd
             FROM boletim_regras
             WHERE ativo = 1 AND exibir_em = 'notas' AND boletim_id IS NOT NULL
             GROUP BY boletim_id"
        ) ?: [];
        $out = [];
        foreach ($rows as $row) {
            $out[(int) ($row['boletim_id'] ?? 0)] = (int) ($row['qtd'] ?? 0);
        }
        return $out;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listarEventosNotasDoBoletim(int $boletimId): array
    {
        if ($boletimId <= 0 || !$this->hasColumn('boletim_regras', 'boletim_id')) {
            return [];
        }
        return $this->db->fetchAll(
            "SELECT id, nome, codigo, bimestre, default_data_inicio, default_data_fim, ano_letivo
             FROM boletim_regras
             WHERE ativo = 1 AND exibir_em = 'notas' AND boletim_id = :boletim_id
             ORDER BY bimestre ASC, id ASC",
            ['boletim_id' => $boletimId]
        ) ?: [];
    }

    /**
     * Primeiro evento (por bimestre) ainda sem boletim oficial gravado.
     * Evita o "Gerar boletins" cair no último período (ex.: 4º) quando o trabalho atual é o 2º.
     *
     * @param list<array<string,mixed>> $eventos
     */
    public function primeiroEventoNotasSemGeracao(array $eventos): int
    {
        $primeiro = 0;
        foreach ($eventos as $ev) {
            $id = (int) ($ev['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            if ($primeiro === 0) {
                $primeiro = $id;
            }
            if (!$this->regraTemResultadoOficial($id)) {
                return $id;
            }
        }
        return $primeiro;
    }

    /**
     * Após duplicar um evento de notas, aponta as peças para o bimestre novo
     * e solta IDs de bloco do modelo (senão o 2º/4º reaproveita as provas do 1º).
     */
    public function alinharComponentesAoBimestre(int $regraId, int $bimestre): void
    {
        $bimestreNormalizado = $this->normalizeBimestre($bimestre);
        if ($bimestreNormalizado === null) {
            $bimestreNormalizado = max(1, min(4, $bimestre));
        }
        $bimestre = $bimestreNormalizado;
        if ($regraId <= 0) {
            return;
        }
        $rows = $this->db->fetchAll(
            'SELECT id, source_type, config_json FROM boletim_componentes WHERE regra_id = :r AND ativo = 1',
            ['r' => $regraId]
        ) ?: [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $cfg = json_decode((string) ($row['config_json'] ?? ''), true);
            if (!is_array($cfg)) {
                $cfg = [];
            }
            $cfg['prova_bimestres'] = [$bimestre];
            $this->db->update(
                'UPDATE boletim_componentes
                    SET bloco_id = NULL, blocos_ids = NULL, config_json = :c
                  WHERE id = :id',
                [
                    'c' => json_encode($cfg, JSON_UNESCAPED_UNICODE),
                    'id' => $id,
                ]
            );
        }
    }

    public function getUltimaRegraNotas(): ?array
    {
        $row = $this->db->fetch(
            "SELECT id FROM boletim_regras WHERE ativo = 1 AND exibir_em = 'notas' ORDER BY updated_at DESC, id DESC LIMIT 1"
        );
        if (!$row) {
            return null;
        }
        return $this->getRuleById((int) $row['id']);
    }

    private function normalizeExibirEm(string $value): string
    {
        $v = strtolower(trim($value));
        return $v === 'notas' ? 'notas' : 'boletim';
    }

    /**
     * @param mixed $value
     */
    public function normalizeFinalidade($value): string
    {
        return strtolower(trim((string) $value)) === 'complementar' ? 'complementar' : 'oficial';
    }

    /**
     * Separa eventos gerados em notas da série, notas extra, boletim oficial e boletim complementar.
     *
     * @param list<array<string,mixed>> $eventos
     * @return array{notas: list<array<string,mixed>>, notas_extra: list<array<string,mixed>>, boletim: list<array<string,mixed>>, complementar: list<array<string,mixed>>}
     */
    public static function classificarEventosGerados(array $eventos): array
    {
        $out = ['notas' => [], 'notas_extra' => [], 'boletim' => [], 'complementar' => []];
        foreach ($eventos as $ev) {
            if (!is_array($ev)) {
                continue;
            }
            $exibir = strtolower(trim((string) ($ev['exibir_em'] ?? 'boletim')));
            $fin = strtolower(trim((string) ($ev['finalidade'] ?? 'oficial')));
            if ($exibir === 'notas') {
                if ($fin === 'complementar') {
                    $out['notas_extra'][] = $ev;
                } else {
                    $out['notas'][] = $ev;
                }
                continue;
            }
            if ($fin === 'complementar') {
                $out['complementar'][] = $ev;
            } else {
                $out['boletim'][] = $ev;
            }
        }
        return $out;
    }

    private function normalizeAnoLetivo(?int $ano): ?int
    {
        $a = (int) ($ano ?? 0);
        return ($a >= 2000 && $a <= 2100) ? $a : null;
    }

    private function normalizeBimestre(?int $bimestre): ?int
    {
        $b = (int) ($bimestre ?? 0);
        if ($b >= 1 && $b <= 4) {
            return $b;
        }
        // Mesmos códigos de Eventos Avaliativos: ciclo 61–64, par 81–82, final 90.
        if ($b >= 60 && $b <= 90) {
            return $b;
        }
        return null;
    }

    private function normalizeRoundMode(string $value): string
    {
        $v = strtolower(trim($value));
        return in_array($v, ['none', 'half', 'places'], true) ? $v : 'none';
    }

    private function normalizeNotaMinimaAprovacao(?float $value): ?float
    {
        if (!is_numeric($value)) {
            return null;
        }
        $v = (float) $value;
        if ($v < 0) {
            $v = 0;
        }
        if ($v > 10) {
            $v = 10;
        }
        return round($v, 2);
    }

    private function normalizeDecimalPlaces(int $value): int
    {
        return \App\Modulos\RegrasAcademicas\Services\EscalaNota::casasDecimais($value);
    }

    /**
     * @param list<int> $blocoIds
     * @return list<int>
     */
    public function filtrarBlocoIdsPorSemana(array $blocoIds, int $semana): array
    {
        $blocoIds = array_values(array_unique(array_filter(array_map('intval', $blocoIds), static function ($id) {
            return $id > 0;
        })));
        $cacheKey = 'sem:' . $semana . ':' . implode(',', $blocoIds);
        if (isset($this->filtroBlocosCache[$cacheKey])) {
            return $this->filtroBlocosCache[$cacheKey];
        }
        if ($blocoIds === [] || $semana < 1 || $semana > 20 || !$this->hasColumn('provas_blocos', 'semana')) {
            return $this->filtroBlocosCache[$cacheKey] = $blocoIds;
        }
        $placeholders = implode(',', array_fill(0, count($blocoIds), '?'));
        $sql = "SELECT id FROM provas_blocos
                WHERE deleted_at IS NULL AND semana = ? AND id IN ({$placeholders})";
        $params = array_merge([$semana], $blocoIds);
        $rows = $this->db->fetchAll($sql, $params) ?: [];
        $out = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $out[] = $id;
            }
        }

        return $this->filtroBlocosCache[$cacheKey] = array_values(array_unique($out));
    }

    /**
     * Mantém só blocos das turmas geradas (ou blocos sem turma, de escopo escola).
     *
     * @param list<int> $blocoIds
     * @param list<int> $turmaIds
     * @return list<int>
     */
    public function filtrarBlocoIdsPorTurmas(array $blocoIds, array $turmaIds): array
    {
        $blocoIds = array_values(array_unique(array_filter(array_map('intval', $blocoIds), static function ($id) {
            return $id > 0;
        })));
        $turmaIds = array_values(array_unique(array_filter(array_map('intval', $turmaIds), static function ($id) {
            return $id > 0;
        })));
        if ($blocoIds === [] || $turmaIds === []) {
            return $blocoIds;
        }
        $temPbt = $this->hasTable('provas_blocos_turmas');
        $temTurmaCol = $this->hasColumn('provas_blocos', 'turma_id');
        $temPbpt = $this->hasTable('provas_blocos_professores_turmas') && $this->hasTable('provas_blocos_professores');
        if (!$temPbt && !$temTurmaCol && !$temPbpt) {
            return $blocoIds;
        }

        $phB = implode(',', array_fill(0, count($blocoIds), '?'));
        $phT = implode(',', array_fill(0, count($turmaIds), '?'));
        $params = $blocoIds;
        $or = [];
        if ($temPbt) {
            $or[] = "EXISTS (
                SELECT 1 FROM provas_blocos_turmas pbt
                WHERE pbt.bloco_id = pb.id AND pbt.turma_id IN ($phT)
            )";
            $params = array_merge($params, $turmaIds);
        }
        if ($temTurmaCol) {
            $or[] = "pb.turma_id IN ($phT)";
            $params = array_merge($params, $turmaIds);
        }
        if ($temPbpt) {
            $or[] = "EXISTS (
                SELECT 1 FROM provas_blocos_professores pbp
                INNER JOIN provas_blocos_professores_turmas pbpt ON pbpt.bloco_professor_id = pbp.id
                WHERE pbp.bloco_id = pb.id AND pbpt.turma_id IN ($phT)
            )";
            $params = array_merge($params, $turmaIds);
        }
        $semEscopo = [];
        if ($temPbt) {
            $semEscopo[] = 'NOT EXISTS (SELECT 1 FROM provas_blocos_turmas pbt0 WHERE pbt0.bloco_id = pb.id)';
        }
        if ($temTurmaCol) {
            $semEscopo[] = '(pb.turma_id IS NULL OR pb.turma_id = 0)';
        }
        if ($semEscopo !== []) {
            $or[] = '(' . implode(' AND ', $semEscopo) . ')';
        }
        if ($or === []) {
            return $blocoIds;
        }

        $sql = "SELECT pb.id FROM provas_blocos pb
                WHERE pb.id IN ($phB)
                  AND pb.deleted_at IS NULL
                  AND (" . implode(' OR ', $or) . ')';
        try {
            $rows = $this->db->fetchAll($sql, $params) ?: [];
        } catch (\Throwable $e) {
            error_log('BoletimConfig filtrarBlocoIdsPorTurmas: ' . $e->getMessage());

            return $blocoIds;
        }
        $keep = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $keep[$id] = true;
            }
        }
        $out = [];
        foreach ($blocoIds as $id) {
            if (isset($keep[$id])) {
                $out[] = $id;
            }
        }

        return $out;
    }

    /**
     * @param list<int> $blocoIds
     * @param list<int> $bimestres
     * @return list<int>
     */
    public function filtrarBlocoIdsPorBimestres(array $blocoIds, array $bimestres): array
    {
        $blocoIds = array_values(array_unique(array_filter(array_map('intval', $blocoIds), static function ($id) {
            return $id > 0;
        })));
        $bims = [];
        foreach ($bimestres as $b) {
            $n = (int) $b;
            if ($n >= 1 && $n <= 4 && !in_array($n, $bims, true)) {
                $bims[] = $n;
            }
        }
        if ($blocoIds === [] || $bims === [] || !$this->hasColumn('provas_blocos', 'bimestre')) {
            return $blocoIds;
        }
        $cacheKey = 'bim:' . implode(',', $bims) . ':' . implode(',', $blocoIds);
        if (isset($this->filtroBlocosCache[$cacheKey])) {
            return $this->filtroBlocosCache[$cacheKey];
        }
        $placeholdersIds = implode(',', array_fill(0, count($blocoIds), '?'));
        $placeholdersBimsPb = implode(',', array_fill(0, count($bims), '?'));
        // Não aceita bimestre NULL/0 como curinga — isso fazia CH do 3º vazar no 1º.
        // Colag não tem o módulo: a tabela eventos_avaliativos não existe.
        $usaEvento = class_exists(\App\Core\LayoutHelper::class)
            && \App\Core\LayoutHelper::isModuleEnabled('eventos_avaliativos')
            && $this->hasTable('eventos_avaliativos')
            && $this->hasColumn('provas_blocos', 'evento_avaliativo_id');
        if ($usaEvento) {
            $placeholdersBimsEv = implode(',', array_fill(0, count($bims), '?'));
            $sql = "SELECT pb.id
                      FROM provas_blocos pb
                      LEFT JOIN eventos_avaliativos e
                        ON e.id = pb.evento_avaliativo_id AND e.deleted_at IS NULL
                     WHERE pb.deleted_at IS NULL
                       AND pb.id IN ({$placeholdersIds})
                       AND (pb.bimestre IN ({$placeholdersBimsPb})
                            OR e.bimestre IN ({$placeholdersBimsEv}))";
            $params = array_merge($blocoIds, $bims, $bims);
        } else {
            $sql = "SELECT pb.id
                      FROM provas_blocos pb
                     WHERE pb.deleted_at IS NULL
                       AND pb.id IN ({$placeholdersIds})
                       AND pb.bimestre IN ({$placeholdersBimsPb})";
            $params = array_merge($blocoIds, $bims);
        }
        $rows = $this->db->fetchAll($sql, $params) ?: [];
        $out = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $out[] = $id;
            }
        }

        return $this->filtroBlocosCache[$cacheKey] = array_values(array_unique($out));
    }

    /**
     * @param list<int> $bimestres
     * @return list<int>
     */
    public function buscarBlocoIdsPorTipoESemana(
        int $tipoAvaliacaoId,
        int $semana,
        ?string $inicio = null,
        ?string $fim = null,
        array $bimestres = []
    ): array {
        if ($tipoAvaliacaoId <= 0 || $semana < 0 || $semana > 20) {
            return [];
        }
        if (!$this->hasColumn('provas_blocos', 'tipo_avaliacao_id')
            || !$this->hasColumn('provas_blocos', 'semana')
        ) {
            return [];
        }
        $bimsKey = [];
        foreach ($bimestres as $b) {
            $n = (int) $b;
            if ($n >= 1 && $n <= 4 && !in_array($n, $bimsKey, true)) {
                $bimsKey[] = $n;
            }
        }
        $cacheKey = 'tipo:' . $tipoAvaliacaoId . ':' . $semana . ':' . (string) $inicio . ':' . (string) $fim . ':' . implode(',', $bimsKey);
        if (isset($this->filtroBlocosCache[$cacheKey])) {
            return $this->filtroBlocosCache[$cacheKey];
        }
        $sql = 'SELECT id FROM provas_blocos
                WHERE deleted_at IS NULL
                  AND tipo_avaliacao_id = :tipo';
        $params = [
            'tipo' => $tipoAvaliacaoId,
        ];
        if ($semana >= 1) {
            $sql .= ' AND semana = :semana';
            $params['semana'] = $semana;
        } else {
            $sql .= ' AND (semana IS NULL OR semana = 0)';
        }
        if ($inicio !== null && $fim !== null && $inicio !== '' && $fim !== '') {
            $sql .= ' AND (
                data_prova IS NULL
                OR CAST(data_prova AS CHAR) = \'0000-00-00\'
                OR data_prova BETWEEN DATE(:ini) AND DATE(:fim)
            )';
            $params['ini'] = $inicio;
            $params['fim'] = $fim;
        }
        $bims = [];
        foreach ($bimestres as $b) {
            $n = (int) $b;
            if ($n >= 1 && $n <= 4 && !in_array($n, $bims, true)) {
                $bims[] = $n;
            }
        }
        if ($bims !== [] && $this->hasColumn('provas_blocos', 'bimestre')) {
            $ph = [];
            foreach ($bims as $i => $n) {
                $key = 'bim' . $i;
                $ph[] = ':' . $key;
                $params[$key] = $n;
            }
            // Sem curinga NULL/0: evita misturar CH/PP de outro bimestre.
            $sql .= ' AND bimestre IN (' . implode(',', $ph) . ')';
        }
        $sql .= ' ORDER BY data_prova DESC, id DESC LIMIT 400';
        $rows = $this->db->fetchAll($sql, $params) ?: [];
        $out = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $out[] = $id;
            }
        }

        return $this->filtroBlocosCache[$cacheKey] = array_values(array_unique($out));
    }

    /**
     * @param list<int> $blocoIds
     * @return list<int>
     */
    public function filtrarBlocoIdsPorGrupoRegras(array $blocoIds, int $tipoId, int $marcaId): array
    {
        $blocoIds = array_values(array_unique(array_filter(array_map('intval', $blocoIds), static function ($id) {
            return $id > 0;
        })));
        $tipoId = $tipoId > 0 ? $tipoId : 0;
        $marcaId = $marcaId > 0 ? $marcaId : 0;
        $cacheKey = 'grn:' . $tipoId . ':' . $marcaId . ':' . implode(',', $blocoIds);
        if (isset($this->filtroBlocosCache[$cacheKey])) {
            return $this->filtroBlocosCache[$cacheKey];
        }
        if ($blocoIds === [] || ($tipoId <= 0 && $marcaId <= 0)) {
            return $this->filtroBlocosCache[$cacheKey] = $blocoIds;
        }
        $out = [];
        $placeholders = implode(',', array_fill(0, count($blocoIds), '?'));
        $temColTipo = $tipoId > 0 && $this->hasColumn('provas_blocos', 'grupo_regras_tipo_id');
        $temColMarca = $marcaId > 0 && $this->hasColumn('provas_blocos', 'grupo_regras_marca_id');
        $conds = [];
        $params = $blocoIds;
        if ($tipoId > 0 && $temColTipo) {
            $conds[] = 'grupo_regras_tipo_id = ?';
            $params[] = $tipoId;
        }
        if ($marcaId > 0 && $temColMarca) {
            $conds[] = 'grupo_regras_marca_id = ?';
            $params[] = $marcaId;
        }
        if ($conds !== []) {
            $sql = 'SELECT id FROM provas_blocos
                    WHERE deleted_at IS NULL AND id IN (' . $placeholders . ')
                      AND ' . implode(' AND ', $conds);
            foreach ($this->db->fetchAll($sql, $params) ?: [] as $row) {
                $id = (int) ($row['id'] ?? 0);
                if ($id > 0) {
                    $out[] = $id;
                }
            }
        }
        if ($this->hasTable('provas_blocos_grupos_regras')) {
            $vconds = [];
            $vparams = $blocoIds;
            if ($tipoId > 0) {
                $vconds[] = 'tipo_id = ?';
                $vparams[] = $tipoId;
            }
            if ($marcaId > 0) {
                $vconds[] = 'marca_id = ?';
                $vparams[] = $marcaId;
            }
            if ($vconds !== []) {
                $sqlV = 'SELECT bloco_id AS id FROM provas_blocos_grupos_regras
                         WHERE bloco_id IN (' . $placeholders . ') AND ' . implode(' AND ', $vconds);
                foreach ($this->db->fetchAll($sqlV, $vparams) ?: [] as $row) {
                    $id = (int) ($row['id'] ?? 0);
                    if ($id > 0) {
                        $out[] = $id;
                    }
                }
            }
        }

        return $this->filtroBlocosCache[$cacheKey] = array_values(array_unique($out));
    }

    /**
     * @param list<int> $bimestres
     * @return list<int>
     */
    public function buscarBlocoIdsPorGrupoRegras(
        int $tipoId,
        int $marcaId,
        ?string $inicio = null,
        ?string $fim = null,
        array $bimestres = []
    ): array {
        $tipoId = $tipoId > 0 ? $tipoId : 0;
        $marcaId = $marcaId > 0 ? $marcaId : 0;
        if ($tipoId <= 0 && $marcaId <= 0) {
            return [];
        }
        $temColTipo = $tipoId > 0 && $this->hasColumn('provas_blocos', 'grupo_regras_tipo_id');
        $temColMarca = $marcaId > 0 && $this->hasColumn('provas_blocos', 'grupo_regras_marca_id');
        $temVinc = $this->hasTable('provas_blocos_grupos_regras');
        if (!$temVinc && (($tipoId > 0 && !$temColTipo) || ($marcaId > 0 && !$temColMarca))) {
            return [];
        }
        $bimsKey = [];
        foreach ($bimestres as $b) {
            $n = (int) $b;
            if ($n >= 1 && $n <= 4 && !in_array($n, $bimsKey, true)) {
                $bimsKey[] = $n;
            }
        }
        $cacheKey = 'grnbusca:' . $tipoId . ':' . $marcaId . ':' . (string) $inicio . ':' . (string) $fim . ':' . implode(',', $bimsKey);
        if (isset($this->filtroBlocosCache[$cacheKey])) {
            return $this->filtroBlocosCache[$cacheKey];
        }
        $sql = 'SELECT DISTINCT pb.id FROM provas_blocos pb';
        if ($temVinc) {
            $sql .= ' LEFT JOIN provas_blocos_grupos_regras v ON v.bloco_id = pb.id';
        }
        $sql .= ' WHERE pb.deleted_at IS NULL';
        $params = [];
        $ors = [];
        $colAnd = [];
        if ($tipoId > 0 && $temColTipo) {
            $colAnd[] = 'pb.grupo_regras_tipo_id = :tipo';
            $params['tipo'] = $tipoId;
        }
        if ($marcaId > 0 && $temColMarca) {
            $colAnd[] = 'pb.grupo_regras_marca_id = :marca';
            $params['marca'] = $marcaId;
        }
        if ($colAnd !== []) {
            $ors[] = '(' . implode(' AND ', $colAnd) . ')';
        }
        if ($temVinc) {
            $vAnd = [];
            if ($tipoId > 0) {
                $vAnd[] = 'v.tipo_id = :tipo_v';
                $params['tipo_v'] = $tipoId;
            }
            if ($marcaId > 0) {
                $vAnd[] = 'v.marca_id = :marca_v';
                $params['marca_v'] = $marcaId;
            }
            if ($vAnd !== []) {
                $ors[] = '(' . implode(' AND ', $vAnd) . ')';
            }
        }
        if ($ors === []) {
            return [];
        }
        $sql .= ' AND (' . implode(' OR ', $ors) . ')';
        if ($inicio !== null && $fim !== null && $inicio !== '' && $fim !== '') {
            $sql .= ' AND (
                pb.data_prova IS NULL
                OR CAST(pb.data_prova AS CHAR) = \'0000-00-00\'
                OR pb.data_prova BETWEEN DATE(:ini) AND DATE(:fim)
            )';
            $params['ini'] = $inicio;
            $params['fim'] = $fim;
        }
        $bims = $bimsKey;
        if ($bims !== [] && $this->hasColumn('provas_blocos', 'bimestre')) {
            $ph = [];
            foreach ($bims as $i => $n) {
                $key = 'bim' . $i;
                $ph[] = ':' . $key;
                $params[$key] = $n;
            }
            $sql .= ' AND (pb.bimestre IS NULL OR pb.bimestre = 0 OR pb.bimestre IN (' . implode(',', $ph) . '))';
        }
        $sql .= ' ORDER BY pb.data_prova DESC, pb.id DESC LIMIT 400';
        $rows = $this->db->fetchAll($sql, $params) ?: [];
        $out = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $out[] = $id;
            }
        }

        return $this->filtroBlocosCache[$cacheKey] = array_values(array_unique($out));
    }
}

if (!class_exists('BoletimConfig', false) && class_exists(__NAMESPACE__ . '\\BoletimConfig', false)) {
    class_alias(__NAMESPACE__ . '\\BoletimConfig', 'BoletimConfig');
}
