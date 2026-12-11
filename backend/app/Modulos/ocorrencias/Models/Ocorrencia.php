<?php

namespace App\Modulos\Ocorrencias\Models;

use App\Core\Database;
/**
 * EducaTudo - Modelo de Ocorrência do aluno
 * Registro central da vida escolar. Não altera nota nem frequência.
 */
class Ocorrencia
{
    public const STATUS = [
        'aberta' => 'Aberta',
        'em_acompanhamento' => 'Em acompanhamento',
        'encerrada' => 'Encerrada',
    ];

    public const GRAVIDADES = [
        'leve' => 'Leve',
        'moderado' => 'Moderado',
        'grave' => 'Grave',
    ];

    private $db;

    /** @var array<string,bool> */
    private array $colunaCache = [];

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    /**
     * Ids das ocorrências destes alunos: aluno principal (o.aluno_id) OU aluno do item
     * (alunos_ocorrencias_itens). Fonte única da regra "ocorrências do aluno".
     *
     * Usar como tabela derivada no começo do FROM:
     *   FROM (<isto>) sel_oc JOIN alunos_ocorrencias o ON o.id = sel_oc.id
     * Assim o MySQL usa os índices de aluno_id. O padrão antigo
     * `LEFT JOIN itens ... WHERE o.aluno_id = X OR oi.aluno_id = X` lia a tabela inteira.
     * Mantenha a condição original no WHERE quando ela decide quais itens entram.
     *
     * @param list<string> $placeholdersPrincipal ex.: [':a0', ':a1']
     * @param list<string> $placeholdersItem      ex.: [':i0', ':i1'] (nomes distintos: PDO não repete nome)
     */
    public static function sqlIdsDosAlunos(array $placeholdersPrincipal, array $placeholdersItem): string
    {
        return 'SELECT oc_p.id FROM alunos_ocorrencias oc_p WHERE oc_p.aluno_id IN (' . implode(', ', $placeholdersPrincipal) . ')'
            . ' UNION SELECT oc_i.ocorrencia_id FROM alunos_ocorrencias_itens oc_i WHERE oc_i.aluno_id IN (' . implode(', ', $placeholdersItem) . ')';
    }

    /**
     * Filtro de data_ocorrencia por dia (Y-m-d), em faixa, para usar o índice da coluna.
     * Aplicar DATE() na coluna impede o índice e lê a tabela toda.
     * Equivale a: DATE(col) >= ini  ⇔ col >= 'ini 00:00:00';  DATE(col) <= fim ⇔ col < 'fim+1 00:00:00'.
     * Data inválida volta para a forma antiga (mesmo resultado de antes).
     *
     * @return array{0:list<string>,1:array<string,string>}
     */
    public static function filtroPorDia(string $coluna, ?string $inicio, ?string $fim, string $prefixo = 'dia'): array
    {
        $where = [];
        $params = [];
        $inicio = trim((string) $inicio);
        $fim = trim((string) $fim);
        if ($inicio !== '') {
            $d = self::diaValido($inicio);
            if ($d !== null) {
                $where[] = "{$coluna} >= :{$prefixo}_ini";
                $params["{$prefixo}_ini"] = $d->format('Y-m-d') . ' 00:00:00';
            } else {
                $where[] = "DATE({$coluna}) >= :{$prefixo}_ini";
                $params["{$prefixo}_ini"] = $inicio;
            }
        }
        if ($fim !== '') {
            $d = self::diaValido($fim);
            if ($d !== null) {
                $where[] = "{$coluna} < :{$prefixo}_fim";
                $params["{$prefixo}_fim"] = $d->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
            } else {
                $where[] = "DATE({$coluna}) <= :{$prefixo}_fim";
                $params["{$prefixo}_fim"] = $fim;
            }
        }
        return [$where, $params];
    }

    private static function diaValido(string $dia): ?\DateTimeImmutable
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $dia);
        if ($d === false || $d->format('Y-m-d') !== $dia) {
            return null;
        }
        return $d;
    }

    public function schemaEstendido(): bool
    {
        return $this->colunaExiste('status') && $this->colunaExiste('categoria_id');
    }

    public function findById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $sql = $this->selectBase()
            . " WHERE o.id = :id GROUP BY o.id LIMIT 1";
        $row = $this->db->fetch($sql, ['id' => $id]);

        return $row ?: null;
    }

    /**
     * @param array<string,mixed> $filtros
     * @return list<array<string,mixed>>
     */
    public function listar(array $filtros = [], int $limit = 200, int $offset = 0): array
    {
        [$where, $params, $from, $precisaJoins] = $this->montarFiltros($filtros);
        $ordem = " ORDER BY o.data_ocorrencia DESC, o.created_at DESC, o.id DESC";
        $pagina = " LIMIT " . max(0, (int) $limit) . " OFFSET " . max(0, (int) $offset);

        if (!$precisaJoins) {
            // Filtros só em colunas de alunos_ocorrencias: escolhe a página antes de juntar
            // nomes, turma e categoria (antes agrupava a tabela inteira para mostrar 20).
            $from = "(SELECT o.id FROM alunos_ocorrencias o{$where}{$ordem}{$pagina}) pag_oc"
                . " JOIN alunos_ocorrencias o ON o.id = pag_oc.id";
            $sql = $this->selectBase($from) . " GROUP BY o.id" . $ordem;
        } else {
            $sql = $this->selectBase($from) . $where . " GROUP BY o.id" . $ordem . $pagina;
        }

        return $this->db->fetchAll($sql, $params) ?: [];
    }

    /**
     * @param array<string,mixed> $filtros
     */
    public function contar(array $filtros = []): int
    {
        [$where, $params, $from, $precisaJoins] = $this->montarFiltros($filtros);
        if (!$precisaJoins) {
            // Os LEFT JOIN não mudam quantas ocorrências existem: contagem direta (usa índice).
            $row = $this->db->fetch("SELECT COUNT(*) AS total FROM alunos_ocorrencias o{$where}", $params);
            return (int) ($row['total'] ?? 0);
        }
        $row = $this->db->fetch(
            "SELECT COUNT(*) AS total FROM (
                SELECT o.id
                FROM {$from}
                LEFT JOIN alunos_ocorrencias_itens oi ON oi.ocorrencia_id = o.id
                LEFT JOIN alunos a ON a.id = oi.aluno_id
                LEFT JOIN alunos a2 ON a2.id = o.aluno_id
                " . $this->joinsTurma() . "
                {$where}
                GROUP BY o.id
             ) x",
            $params
        );

        return (int) ($row['total'] ?? 0);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listarPorAluno(int $alunoId, int $limit = 100): array
    {
        return $this->listar(['aluno_id' => $alunoId], $limit, 0);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listarParaPais(int $alunoId): array
    {
        return $this->listar([
            'aluno_id' => $alunoId,
            'enviar_pais' => 1,
        ], 200, 0);
    }

    /**
     * @param list<int> $alunoIds
     */
    public function create(array $data, array $alunoIds): int
    {
        $alunoIds = array_values(array_unique(array_map('intval', $alunoIds)));
        $alunoIds = array_values(array_filter($alunoIds, static fn($id) => $id > 0));
        if ($alunoIds === []) {
            throw new \InvalidArgumentException('Informe ao menos um aluno.');
        }

        $alunoPrincipal = (int) ($data['aluno_id'] ?? $alunoIds[0]);
        if (!in_array($alunoPrincipal, $alunoIds, true)) {
            $alunoPrincipal = $alunoIds[0];
        }

        $this->db->beginTransaction();
        try {
        if ($this->schemaEstendido()) {
            $id = (int) $this->db->insert(
                "INSERT INTO alunos_ocorrencias
                    (aluno_id, categoria_id, data_ocorrencia, titulo, detalhe, nivel_gravidade, status,
                     turma_id, ano_letivo_id, diario_aula_id, materia_id, local, encaminhamento,
                     retorno_em, enviar_pais, responsavel_comunicado_em, criado_por, created_at)
                 VALUES
                    (:aluno_id, :categoria_id, :data_ocorrencia, :titulo, :detalhe, :nivel_gravidade, :status,
                     :turma_id, :ano_letivo_id, :diario_aula_id, :materia_id, :local, :encaminhamento,
                     :retorno_em, :enviar_pais, :responsavel_comunicado_em, :criado_por, NOW())",
                [
                    'aluno_id' => $alunoPrincipal,
                    'categoria_id' => $data['categoria_id'] ?? null,
                    'data_ocorrencia' => $data['data_ocorrencia'],
                    'titulo' => $data['titulo'],
                    'detalhe' => $data['detalhe'],
                    'nivel_gravidade' => $data['nivel_gravidade'],
                    'status' => $data['status'] ?? 'aberta',
                    'turma_id' => $data['turma_id'] ?? null,
                    'ano_letivo_id' => $data['ano_letivo_id'] ?? null,
                    'diario_aula_id' => $data['diario_aula_id'] ?? null,
                    'materia_id' => $data['materia_id'] ?? null,
                    'local' => $data['local'] ?? null,
                    'encaminhamento' => $data['encaminhamento'] ?? null,
                    'retorno_em' => $data['retorno_em'] ?? null,
                    'enviar_pais' => (int) ($data['enviar_pais'] ?? 0),
                    'responsavel_comunicado_em' => $data['responsavel_comunicado_em'] ?? null,
                    'criado_por' => (int) $data['criado_por'],
                ]
            );
        } else {
            $id = (int) $this->db->insert(
                "INSERT INTO alunos_ocorrencias
                    (aluno_id, data_ocorrencia, titulo, detalhe, nivel_gravidade, atitude_coordenacao, retorno_em, enviar_pais, criado_por, created_at)
                 VALUES
                    (:aluno_id, :data_ocorrencia, :titulo, :detalhe, :nivel_gravidade, :atitude, :retorno_em, :enviar_pais, :criado_por, NOW())",
                [
                    'aluno_id' => $alunoPrincipal,
                    'data_ocorrencia' => $data['data_ocorrencia'],
                    'titulo' => $data['titulo'],
                    'detalhe' => $data['detalhe'],
                    'nivel_gravidade' => $data['nivel_gravidade'],
                    'atitude' => $data['atitude_coordenacao'] ?? null,
                    'retorno_em' => $data['retorno_em'] ?? null,
                    'enviar_pais' => (int) ($data['enviar_pais'] ?? 0),
                    'criado_por' => (int) $data['criado_por'],
                ]
            );
        }

        if ($this->colunaExiste('testemunhas') && array_key_exists('testemunhas', $data)) {
            $this->db->update(
                "UPDATE alunos_ocorrencias SET testemunhas = :testemunhas WHERE id = :id",
                ['testemunhas' => $data['testemunhas'] !== '' && $data['testemunhas'] !== null ? $data['testemunhas'] : null, 'id' => $id]
            );
        }

        foreach ($alunoIds as $alunoId) {
            $this->db->insert(
                "INSERT INTO alunos_ocorrencias_itens (ocorrencia_id, aluno_id, created_at)
                 VALUES (:ocorrencia_id, :aluno_id, NOW())",
                ['ocorrencia_id' => $id, 'aluno_id' => $alunoId]
            );
        }

        $this->db->commit();
        return $id;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function atualizarStatus(int $id, string $status, int $usuarioId): void
    {
        if (!$this->colunaExiste('status')) {
            return;
        }

        $params = [
            'status' => $status,
            'id' => $id,
        ];
        $setEncerramento = '';
        if ($status === 'encerrada' && $this->colunaExiste('encerrado_em')) {
            $setEncerramento = ', encerrado_em = NOW(), encerrado_por = :encerrado_por';
            $params['encerrado_por'] = $usuarioId;
        } elseif ($this->colunaExiste('encerrado_em')) {
            $setEncerramento = ', encerrado_em = NULL, encerrado_por = NULL';
        }

        $this->db->update(
            "UPDATE alunos_ocorrencias
             SET status = :status, updated_at = NOW() {$setEncerramento}
             WHERE id = :id",
            $params
        );
    }

    public function atualizarComunicacaoPais(int $id, bool $enviarPais): void
    {
        $sql = "UPDATE alunos_ocorrencias SET enviar_pais = :enviar_pais, updated_at = NOW()";
        $params = ['enviar_pais' => $enviarPais ? 1 : 0, 'id' => $id];

        if ($this->colunaExiste('responsavel_comunicado_em')) {
            if ($enviarPais) {
                $sql .= ", responsavel_comunicado_em = COALESCE(responsavel_comunicado_em, NOW())";
            } else {
                $sql .= ", responsavel_comunicado_em = NULL";
            }
        }

        $this->db->update($sql . " WHERE id = :id", $params);
    }

    public function atualizarEncaminhamento(int $id, string $encaminhamento): void
    {
        if (!$this->colunaExiste('encaminhamento')) {
            return;
        }
        $this->db->update(
            "UPDATE alunos_ocorrencias SET encaminhamento = :encaminhamento, updated_at = NOW() WHERE id = :id",
            ['encaminhamento' => $encaminhamento !== '' ? $encaminhamento : null, 'id' => $id]
        );
    }

    public function registrarHistorico(int $ocorrenciaId, int $usuarioId, string $acao, ?string $motivo = null): void
    {
        if (!$this->tabelaExiste('ocorrencias_historico')) {
            return;
        }
        $this->db->insert(
            "INSERT INTO ocorrencias_historico (ocorrencia_id, usuario_id, acao, motivo, created_at)
             VALUES (:ocorrencia_id, :usuario_id, :acao, :motivo, NOW())",
            [
                'ocorrencia_id' => $ocorrenciaId,
                'usuario_id' => $usuarioId,
                'acao' => $acao,
                'motivo' => $motivo,
            ]
        );
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function historico(int $ocorrenciaId): array
    {
        if (!$this->tabelaExiste('ocorrencias_historico')) {
            return [];
        }
        return $this->db->fetchAll(
            "SELECT h.*, u.nome AS usuario_nome
             FROM ocorrencias_historico h
             LEFT JOIN usuarios u ON u.id = h.usuario_id
             WHERE h.ocorrencia_id = :id
             ORDER BY h.created_at DESC",
            ['id' => $ocorrenciaId]
        ) ?: [];
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function categorias(bool $apenasAtivas = true): array
    {
        if (!$this->tabelaExiste('ocorrencias_categorias')) {
            return [];
        }
        $sql = "SELECT * FROM ocorrencias_categorias";
        if ($apenasAtivas) {
            $sql .= " WHERE ativo = 1";
        }
        $sql .= " ORDER BY ordem ASC, nome ASC";
        return $this->db->fetchAll($sql) ?: [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buscarCategoriaPorNome(string $nome): ?array
    {
        $nome = trim($nome);
        if ($nome === '' || !$this->tabelaExiste('ocorrencias_categorias')) {
            return null;
        }
        $row = $this->db->fetch(
            "SELECT id, nome FROM ocorrencias_categorias WHERE nome = :nome AND ativo = 1 LIMIT 1",
            ['nome' => $nome]
        );

        return is_array($row) ? $row : null;
    }

    public function categoriaExiste(int $id): bool
    {
        if ($id <= 0 || !$this->tabelaExiste('ocorrencias_categorias')) {
            return false;
        }
        $row = $this->db->fetch(
            "SELECT id FROM ocorrencias_categorias WHERE id = :id AND ativo = 1",
            ['id' => $id]
        );
        return $row !== false && $row !== null;
    }

    public function criarCategoria(string $nome): int
    {
        $nome = trim($nome);
        $slug = $this->slugCategoria($nome);
        $base = $slug;
        $n = 2;
        while ($this->db->fetch("SELECT id FROM ocorrencias_categorias WHERE slug = :slug", ['slug' => $slug])) {
            $slug = $base . '-' . $n;
            $n++;
        }
        $max = $this->db->fetch("SELECT MAX(ordem) AS m FROM ocorrencias_categorias");
        return (int) $this->db->insert(
            "INSERT INTO ocorrencias_categorias (slug, nome, ordem, ativo) VALUES (:slug, :nome, :ordem, 1)",
            [
                'slug' => $slug,
                'nome' => $nome,
                'ordem' => (int) ($max['m'] ?? 0) + 1,
            ]
        );
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function buscarAlunos(string $termo, int $turmaId = 0): array
    {
        $where = [];
        $params = [];
        if ($termo !== '') {
            $where[] = "a.nome LIKE :termo";
            $params['termo'] = '%' . $termo . '%';
        }
        if ($turmaId > 0) {
            $where[] = "a.turma_id = :turma_id";
            $params['turma_id'] = $turmaId;
        }
        if ($where === []) {
            return [];
        }
        return $this->db->fetchAll(
            "SELECT a.id, a.nome, a.turma_id, t.nome AS turma_nome, t.ano_letivo
             FROM alunos a
             LEFT JOIN turmas t ON t.id = a.turma_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY a.nome ASC
             LIMIT 20",
            $params
        ) ?: [];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function dadosAluno(int $alunoId): ?array
    {
        if ($alunoId <= 0) {
            return null;
        }
        $row = $this->db->fetch(
            "SELECT a.id, a.nome, a.turma_id, t.nome AS turma_nome, t.ano_letivo
             FROM alunos a
             LEFT JOIN turmas t ON t.id = a.turma_id
             WHERE a.id = :id LIMIT 1",
            ['id' => $alunoId]
        );
        return $row ?: null;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function turmasAtivas(): array
    {
        return $this->db->fetchAll(
            "SELECT id, nome, ano_letivo FROM turmas WHERE ativo = 1 ORDER BY ano_letivo DESC, nome ASC"
        ) ?: [];
    }

    private function selectBase(string $from = 'alunos_ocorrencias o'): string
    {
        $extra = '';
        if ($this->schemaEstendido()) {
            $extra = ", MAX(cat.nome) AS categoria_nome, MAX(cat.slug) AS categoria_slug,
                       MAX(COALESCE(t_snap.nome, t_atual.nome)) AS turma_nome,
                       MAX(m.nome) AS materia_nome";
        } else {
            $extra = ", NULL AS categoria_nome, NULL AS categoria_slug,
                       MAX(t_atual.nome) AS turma_nome, NULL AS materia_nome";
        }

        return "SELECT o.*,
                    GROUP_CONCAT(DISTINCT COALESCE(a.nome, a2.nome) ORDER BY COALESCE(a.nome, a2.nome) SEPARATOR ', ') AS alunos_nomes,
                    MAX(u.nome) AS criado_por_nome
                    {$extra}
             FROM {$from}
             LEFT JOIN alunos_ocorrencias_itens oi ON oi.ocorrencia_id = o.id
             LEFT JOIN alunos a ON a.id = oi.aluno_id
             LEFT JOIN alunos a2 ON a2.id = o.aluno_id
             " . $this->joinsTurma() . "
             LEFT JOIN usuarios u ON u.id = o.criado_por";
    }

    private function joinsTurma(): string
    {
        $joins = " LEFT JOIN turmas t_atual ON t_atual.id = COALESCE(a.turma_id, a2.turma_id)";
        if ($this->schemaEstendido()) {
            $joins .= " LEFT JOIN turmas t_snap ON t_snap.id = o.turma_id";
            $joins .= " LEFT JOIN ocorrencias_categorias cat ON cat.id = o.categoria_id";
            $joins .= " LEFT JOIN materias m ON m.id = o.materia_id";
        }
        return $joins;
    }

    /**
     * @param array<string,mixed> $filtros
     * @return array{0:string,1:array<string,mixed>,2:string,3:bool}
     *         [where, params, FROM de alunos_ocorrencias o, precisa dos LEFT JOIN no filtro]
     */
    private function montarFiltros(array $filtros): array
    {
        $where = [];
        $params = [];
        $from = 'alunos_ocorrencias o';
        $precisaJoins = false;

        $alunoId = (int) ($filtros['aluno_id'] ?? 0);
        if ($alunoId > 0) {
            // A condição continua no WHERE: ela decide quais itens (nomes) entram no GROUP_CONCAT.
            $where[] = "(o.aluno_id = :aluno_id OR oi.aluno_id = :aluno_id2)";
            $params['aluno_id'] = $alunoId;
            $params['aluno_id2'] = $alunoId;
            $from = '(' . self::sqlIdsDosAlunos([':sel_aluno'], [':sel_aluno_item']) . ') sel_oc'
                . ' JOIN alunos_ocorrencias o ON o.id = sel_oc.id';
            $params['sel_aluno'] = $alunoId;
            $params['sel_aluno_item'] = $alunoId;
            $precisaJoins = true;
        }

        if (isset($filtros['enviar_pais'])) {
            $where[] = "o.enviar_pais = :enviar_pais";
            $params['enviar_pais'] = (int) $filtros['enviar_pais'];
        }

        [$whereData, $paramsData] = self::filtroPorDia(
            'o.data_ocorrencia',
            (string) ($filtros['data_inicio'] ?? ''),
            (string) ($filtros['data_fim'] ?? ''),
            'data'
        );
        $where = array_merge($where, $whereData);
        $params = array_merge($params, $paramsData);

        if ($this->schemaEstendido()) {
            $status = trim((string) ($filtros['status'] ?? ''));
            if ($status !== '' && isset(self::STATUS[$status])) {
                $where[] = "o.status = :status";
                $params['status'] = $status;
            }
            $gravidade = trim((string) ($filtros['gravidade'] ?? $filtros['nivel_gravidade'] ?? ''));
            if ($gravidade !== '' && isset(self::GRAVIDADES[$gravidade])) {
                $where[] = "o.nivel_gravidade = :nivel_gravidade";
                $params['nivel_gravidade'] = $gravidade;
            }
            $categoriaId = (int) ($filtros['categoria_id'] ?? 0);
            if ($categoriaId > 0) {
                $where[] = "o.categoria_id = :categoria_id";
                $params['categoria_id'] = $categoriaId;
            }
            $turmaId = (int) ($filtros['turma_id'] ?? 0);
            if ($turmaId > 0) {
                $where[] = "(o.turma_id = :turma_id OR (o.turma_id IS NULL AND COALESCE(a.turma_id, a2.turma_id) = :turma_id2))";
                $params['turma_id'] = $turmaId;
                $params['turma_id2'] = $turmaId;
                $precisaJoins = true;
            }
            $materiaId = (int) ($filtros['materia_id'] ?? 0);
            if ($materiaId > 0) {
                $where[] = "o.materia_id = :materia_id";
                $params['materia_id'] = $materiaId;
            }
        }

        $whereSql = $where ? (' WHERE ' . implode(' AND ', $where)) : '';
        return [$whereSql, $params, $from, $precisaJoins];
    }

    private function slugCategoria(string $nome): string
    {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nome);
        $s = strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', (string) ($ascii !== false ? $ascii : $nome)));
        $s = trim($s, '-');
        return $s !== '' ? substr($s, 0, 40) : ('cat-' . substr(md5($nome), 0, 8));
    }

    private function colunaExiste(string $coluna): bool
    {
        if (isset($this->colunaCache[$coluna])) {
            return $this->colunaCache[$coluna];
        }
        $row = $this->db->fetch(
            "SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alunos_ocorrencias' AND COLUMN_NAME = :col",
            ['col' => $coluna]
        );
        $this->colunaCache[$coluna] = ((int) ($row['c'] ?? 0)) > 0;
        return $this->colunaCache[$coluna];
    }

    private function tabelaExiste(string $tabela): bool
    {
        return $this->db->tableExists($tabela);
    }

    public function schemaAnexos(): bool
    {
        return $this->tabelaExiste('ocorrencias_anexos');
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listarAnexos(int $ocorrenciaId): array
    {
        if ($ocorrenciaId <= 0 || !$this->tabelaExiste('ocorrencias_anexos')) {
            return [];
        }
        return $this->db->fetchAll(
            "SELECT id, ocorrencia_id, nome, mime, tamanho, created_at
             FROM ocorrencias_anexos
             WHERE ocorrencia_id = :id
             ORDER BY id ASC",
            ['id' => $ocorrenciaId]
        ) ?: [];
    }

    public function findAnexo(int $ocorrenciaId, int $anexoId): ?array
    {
        if ($ocorrenciaId <= 0 || $anexoId <= 0 || !$this->tabelaExiste('ocorrencias_anexos')) {
            return null;
        }
        $row = $this->db->fetch(
            "SELECT * FROM ocorrencias_anexos WHERE id = :id AND ocorrencia_id = :ocorrencia_id LIMIT 1",
            ['id' => $anexoId, 'ocorrencia_id' => $ocorrenciaId]
        );
        return $row ?: null;
    }

    public function inserirAnexo(int $ocorrenciaId, string $nome, string $caminho, string $mime, int $tamanho): int
    {
        if (!$this->schemaAnexos()) {
            return 0;
        }
        return (int) $this->db->insert(
            "INSERT INTO ocorrencias_anexos (ocorrencia_id, nome, caminho, mime, tamanho)
             VALUES (:ocorrencia_id, :nome, :caminho, :mime, :tamanho)",
            [
                'ocorrencia_id' => $ocorrenciaId,
                'nome' => mb_substr($nome, 0, 255),
                'caminho' => mb_substr($caminho, 0, 500),
                'mime' => mb_substr($mime, 0, 100),
                'tamanho' => $tamanho,
            ]
        );
    }
}

if (!class_exists('Ocorrencia', false) && class_exists(__NAMESPACE__ . '\\Ocorrencia', false)) {
    class_alias(__NAMESPACE__ . '\\Ocorrencia', 'Ocorrencia');
}
