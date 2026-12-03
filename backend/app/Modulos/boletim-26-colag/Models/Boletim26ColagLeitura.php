<?php

namespace App\Modulos\Boletim26Colag\Models;

use App\Core\Database;

/**
 * Leitura das provas, jornadas e faltas do tenant. Não grava nada.
 */
class Boletim26ColagLeitura
{
    private Database $db;

    /** @var array<string, bool> */
    private array $tabelas = [];

    /** @var array<string, bool> */
    private array $colunas = [];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function publicacaoPortal(int $ano): array
    {
        $linha = $this->db->fetch('SELECT config_value FROM config_layout WHERE config_key = ?', ['boletim_colag_portal_' . $ano]);
        $valor = json_decode((string) ($linha['config_value'] ?? ''), true);
        return is_array($valor) ? $valor : [];
    }

    public function salvarPublicacaoPortal(int $ano, array $opcoes): void
    {
        $this->db->query(
            'INSERT INTO config_layout (config_key, config_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)',
            ['boletim_colag_portal_' . $ano, json_encode($opcoes, JSON_THROW_ON_ERROR)]
        );
    }

    public function tabelaExiste(string $tabela): bool
    {
        if (isset($this->tabelas[$tabela])) {
            return $this->tabelas[$tabela];
        }
        if (!preg_match('/^[a-z0-9_]+$/', $tabela)) {
            return $this->tabelas[$tabela] = false;
        }
        try {
            $row = $this->db->fetch("SHOW TABLES LIKE '{$tabela}'");
            return $this->tabelas[$tabela] = ($row !== false && $row !== null);
        } catch (\Throwable $e) {
            return $this->tabelas[$tabela] = false;
        }
    }

    public function colunaExiste(string $tabela, string $coluna): bool
    {
        $chave = $tabela . '.' . $coluna;
        if (isset($this->colunas[$chave])) {
            return $this->colunas[$chave];
        }
        if (!$this->tabelaExiste($tabela) || !preg_match('/^[a-z0-9_]+$/', $coluna)) {
            return $this->colunas[$chave] = false;
        }
        try {
            $rows = $this->db->fetchAll('SHOW COLUMNS FROM `' . $tabela . '` LIKE \'' . $coluna . '\'');
            return $this->colunas[$chave] = !empty($rows);
        } catch (\Throwable $e) {
            return $this->colunas[$chave] = false;
        }
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listarTurmas(): array
    {
        if (!$this->tabelaExiste('turmas')) {
            return [];
        }
        $temSerieId = $this->colunaExiste('turmas', 'serie_id') && $this->tabelaExiste('serie');
        $joinSerie = $temSerieId ? 'LEFT JOIN serie s ON s.id = t.serie_id' : '';
        if ($temSerieId) {
            $selSerie = 's.nome AS serie_nome';
        } elseif ($this->colunaExiste('turmas', 'serie')) {
            $selSerie = 't.serie AS serie_nome';
        } else {
            $selSerie = 'NULL AS serie_nome';
        }
        $joinCurso = '';
        $selCurso = 'NULL AS curso_nome';
        $temCurso = $this->tabelaExiste('curso');
        $temTipoCurso = $temCurso && $this->colunaExiste('curso', 'tipo');
        if ($temSerieId && $temCurso && $this->colunaExiste('serie', 'curso_id')) {
            $joinCurso = 'LEFT JOIN curso c ON c.id = s.curso_id';
            $selCurso = 'c.nome AS curso_nome';
        }
        $joinCursoTurma = '';
        $selCursoTipo = "'regular' AS curso_tipo";
        if ($temTipoCurso && $this->colunaExiste('turmas', 'curso_novo_id')) {
            $joinCursoTurma = 'LEFT JOIN curso cx ON cx.id = t.curso_novo_id';
            $selCursoTipo = $joinCurso !== ''
                ? "CASE WHEN cx.tipo = 'extra' OR c.tipo = 'extra' THEN 'extra' ELSE 'regular' END AS curso_tipo"
                : "CASE WHEN cx.tipo = 'extra' THEN 'extra' ELSE 'regular' END AS curso_tipo";
        } elseif ($temTipoCurso && $joinCurso !== '') {
            $selCursoTipo = "CASE WHEN c.tipo = 'extra' THEN 'extra' ELSE 'regular' END AS curso_tipo";
        }
        $selTipo = $this->colunaExiste('turmas', 'tipo_ensino') ? 't.tipo_ensino' : 'NULL AS tipo_ensino';
        $ativo = $this->colunaExiste('turmas', 'ativo') ? ' WHERE (t.ativo = 1 OR t.ativo IS NULL)' : '';
        try {
            return $this->db->fetchAll(
                "SELECT t.id, t.nome, {$selSerie}, {$selCurso}, {$selTipo}, {$selCursoTipo}
                   FROM turmas t
                   {$joinSerie}
                   {$joinCurso}
                   {$joinCursoTurma}
                   {$ativo}
                  ORDER BY t.nome ASC"
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @param list<int> $blocoIds
     * @return list<array<string,mixed>>
     */
    public function provasDoBimestre(int $turmaId, int $bimestre, int $ano): array
    {
        if ($turmaId <= 0 || $bimestre < 1 || $bimestre > 4 || !$this->tabelaExiste('provas_blocos')) {
            return [];
        }
        $ors = [];
        $params = [
            'bim' => $bimestre,
            'ano' => $ano,
            'ano_data' => $ano,
            'turma' => $turmaId,
        ];
        if ($this->tabelaExiste('provas_blocos_turmas')) {
            $ors[] = 'EXISTS (SELECT 1 FROM provas_blocos_turmas pbt WHERE pbt.bloco_id = pb.id AND pbt.turma_id = :turma)';
        }
        if ($this->tabelaExiste('provas_blocos_professores') && $this->tabelaExiste('provas_blocos_professores_turmas')) {
            $ors[] = 'EXISTS (
                SELECT 1 FROM provas_blocos_professores pbp
                INNER JOIN provas_blocos_professores_turmas pbpt ON pbpt.bloco_professor_id = pbp.id
                WHERE pbp.bloco_id = pb.id AND pbpt.turma_id = :turma_prof
            )';
            $params['turma_prof'] = $turmaId;
        }
        if ($this->colunaExiste('provas_blocos', 'turma_id')) {
            $ors[] = 'pb.turma_id = :turma_col';
            $params['turma_col'] = $turmaId;
        }
        if ($ors === []) {
            return [];
        }
        $selectSemana = $this->colunaExiste('provas_blocos', 'semana') ? 'pb.semana' : 'NULL AS semana';
        $selectAno = $this->colunaExiste('provas_blocos', 'ano_letivo') ? 'pb.ano_letivo' : 'NULL AS ano_letivo';
        $selectBim = $this->colunaExiste('provas_blocos', 'bimestre') ? 'pb.bimestre' : 'NULL AS bimestre';
        $selectFormato = $this->colunaExiste('provas_blocos', 'formato_evento') ? 'pb.formato_evento' : 'NULL AS formato_evento';
        $joinTipo = '';
        $selectTipo = 'NULL AS tipo_nome';
        if ($this->tabelaExiste('provas_tipos_avaliacao') && $this->colunaExiste('provas_blocos', 'tipo_avaliacao_id')) {
            $joinTipo = 'LEFT JOIN provas_tipos_avaliacao pta ON pta.id = pb.tipo_avaliacao_id AND pta.deleted_at IS NULL';
            $selectTipo = 'pta.nome AS tipo_nome';
        }
        $sql = "SELECT pb.id, pb.titulo, pb.data_prova, {$selectSemana}, {$selectAno}, {$selectBim}, {$selectFormato}, {$selectTipo}
                  FROM provas_blocos pb
                  {$joinTipo}
                 WHERE pb.deleted_at IS NULL
                   AND {$selectBim} = :bim
                   AND (
                        {$selectAno} IS NULL OR {$selectAno} = 0 OR {$selectAno} = :ano
                        OR YEAR(pb.data_prova) = :ano_data
                   )
                   AND (" . implode(' OR ', $ors) . ')
                 ORDER BY pb.data_prova ASC, pb.id ASC';
        if (!$this->colunaExiste('provas_blocos', 'bimestre')) {
            return [];
        }
        $sql = str_replace($selectBim . ' = :bim', 'pb.bimestre = :bim', $sql);
        if (!$this->colunaExiste('provas_blocos', 'ano_letivo')) {
            $sql = "SELECT pb.id, pb.titulo, pb.data_prova, {$selectSemana}, NULL AS ano_letivo, pb.bimestre, {$selectFormato}, {$selectTipo}
                      FROM provas_blocos pb
                      {$joinTipo}
                     WHERE pb.deleted_at IS NULL
                       AND pb.bimestre = :bim
                       AND (pb.data_prova IS NULL OR YEAR(pb.data_prova) = :ano_data)
                       AND (" . implode(' OR ', $ors) . ')
                     ORDER BY pb.data_prova ASC, pb.id ASC';
            unset($params['ano']);
        }
        try {
            return $this->db->fetchAll($sql, $params) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @param list<int> $blocoIds
     * @return array<int, list<int>>
     */
    public function materiasPorBloco(array $blocoIds): array
    {
        $blocoIds = $this->ids($blocoIds);
        if ($blocoIds === [] || !$this->tabelaExiste('provas_blocos_professores')) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($blocoIds), '?'));
        try {
            $rows = $this->db->fetchAll(
                "SELECT bloco_id, materia_id FROM provas_blocos_professores WHERE bloco_id IN ($ph) AND materia_id > 0",
                $blocoIds
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $bid = (int) ($row['bloco_id'] ?? 0);
            $mid = (int) ($row['materia_id'] ?? 0);
            if ($bid > 0 && $mid > 0) {
                $out[$bid][$mid] = $mid;
            }
        }
        foreach ($out as $bid => $ids) {
            $out[$bid] = array_values($ids);
        }

        return $out;
    }

    /**
     * @param list<int> $blocoIds
     * @return list<array{bloco_id:int,materia_id:int,nota:float}>
     */
    public function notasLancadas(int $alunoId, array $blocoIds): array
    {
        $blocoIds = $this->ids($blocoIds);
        if ($alunoId <= 0 || $blocoIds === [] || !$this->tabelaExiste('provas_blocos_notas_lancadas')) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($blocoIds), '?'));
        try {
            $rows = $this->db->fetchAll(
                "SELECT bloco_id, materia_id, SUM(nota) AS nota
                   FROM provas_blocos_notas_lancadas
                  WHERE aluno_id = ? AND nota IS NOT NULL AND bloco_id IN ($ph)
                  GROUP BY bloco_id, materia_id",
                array_merge([$alunoId], $blocoIds)
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_numeric($row['nota'] ?? null)) {
                continue;
            }
            $out[] = [
                'bloco_id' => (int) ($row['bloco_id'] ?? 0),
                'materia_id' => (int) ($row['materia_id'] ?? 0),
                'nota' => (float) $row['nota'],
            ];
        }

        return $out;
    }

    /**
     * Acertos e questões das provas online ligadas aos blocos.
     *
     * @param list<int> $blocoIds
     * @return list<array{bloco_id:int,materia_id:int,n:int,q:int,nota:?float}>
     */
    public function acertosPorBloco(int $alunoId, array $blocoIds): array
    {
        $blocoIds = $this->ids($blocoIds);
        if ($alunoId <= 0 || $blocoIds === [] || !$this->tabelaExiste('provas_blocos_vinculo') || !$this->tabelaExiste('provas')) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($blocoIds), '?'));
        $invalida = $this->colunaExiste('provas_questoes', 'invalidada')
            ? ' AND COALESCE(pq.invalidada, 0) = 0'
            : '';
        $invalidaJoin = $this->colunaExiste('provas_questoes', 'invalidada')
            ? ' AND COALESCE(pq.invalidada, 0) = 0'
            : '';
        try {
            $rows = $this->db->fetchAll(
                "SELECT pbv.bloco_id, p.materia_id, p.id AS prova_id, pr.nota,
                        (SELECT COUNT(*) FROM provas_questoes pq WHERE pq.prova_id = p.id{$invalida}) AS questoes,
                        (SELECT COUNT(DISTINCT rr.questao_id)
                           FROM provas_respostas rr
                           INNER JOIN provas_questoes pq ON pq.id = rr.questao_id{$invalidaJoin}
                          WHERE rr.prova_id = p.id AND rr.aluno_id = pr.aluno_id AND rr.correta = 1) AS acertos
                   FROM provas_blocos_vinculo pbv
                   INNER JOIN provas p ON p.id = pbv.prova_id AND p.deleted_at IS NULL
                   INNER JOIN provas_realizacoes pr ON pr.prova_id = p.id AND pr.aluno_id = ? AND pr.status = 'finalizado'
                  WHERE pbv.bloco_id IN ($ph)",
                array_merge([$alunoId], $blocoIds)
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'bloco_id' => (int) ($row['bloco_id'] ?? 0),
                'materia_id' => (int) ($row['materia_id'] ?? 0),
                'n' => (int) ($row['acertos'] ?? 0),
                'q' => (int) ($row['questoes'] ?? 0),
                'nota' => is_numeric($row['nota'] ?? null) ? (float) $row['nota'] : null,
            ];
        }

        return $out;
    }

    /**
     * Cada professor da matéria, com a nota que ele lançou para o aluno no bimestre.
     *
     * @return list<array{bloco_id:int,professor_id:int,materia_id:int,turma_id:int,nota:float,titulo:string,tipo_nome:string,semana:int,formato_evento:string}>
     */
    public function notasPorProfessorNoBimestre(int $alunoId, int $bimestre, int $ano): array
    {
        if ($alunoId <= 0 || $bimestre < 1 || !$this->tabelaExiste('provas_blocos_notas_lancadas') || !$this->tabelaExiste('provas_blocos')) {
            return [];
        }
        if (!$this->colunaExiste('provas_blocos', 'bimestre')) {
            return [];
        }
        $selectSemana = $this->colunaExiste('provas_blocos', 'semana') ? 'pb.semana' : '0 AS semana';
        $selectFormato = $this->colunaExiste('provas_blocos', 'formato_evento') ? 'pb.formato_evento' : 'NULL AS formato_evento';
        $selectTurma = $this->colunaExiste('provas_blocos_notas_lancadas', 'turma_id') ? 'n.turma_id' : '0 AS turma_id';
        $joinTipo = '';
        $selectTipo = 'NULL AS tipo_nome';
        if ($this->tabelaExiste('provas_tipos_avaliacao') && $this->colunaExiste('provas_blocos', 'tipo_avaliacao_id')) {
            $joinTipo = 'LEFT JOIN provas_tipos_avaliacao pta ON pta.id = pb.tipo_avaliacao_id AND pta.deleted_at IS NULL';
            $selectTipo = 'pta.nome AS tipo_nome';
        }
        $anoSql = '';
        $params = ['aluno' => $alunoId, 'bim' => $bimestre];
        if ($this->colunaExiste('provas_blocos', 'ano_letivo')) {
            $anoSql = ' AND (pb.ano_letivo IS NULL OR pb.ano_letivo = 0 OR pb.ano_letivo = :ano OR YEAR(pb.data_prova) = :ano_data)';
            $params['ano'] = $ano;
            $params['ano_data'] = $ano;
        }
        try {
            $rows = $this->db->fetchAll(
                "SELECT n.bloco_id, n.professor_id, n.materia_id, {$selectTurma}, n.nota, pb.titulo, {$selectSemana}, {$selectFormato}, {$selectTipo}
                   FROM provas_blocos_notas_lancadas n
                   INNER JOIN provas_blocos pb ON pb.id = n.bloco_id AND pb.deleted_at IS NULL
                   {$joinTipo}
                  WHERE n.aluno_id = :aluno AND n.nota IS NOT NULL AND pb.bimestre = :bim {$anoSql}",
                $params
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_numeric($row['nota'] ?? null)) {
                continue;
            }
            $out[] = [
                'bloco_id' => (int) ($row['bloco_id'] ?? 0),
                'professor_id' => (int) ($row['professor_id'] ?? 0),
                'materia_id' => (int) ($row['materia_id'] ?? 0),
                'turma_id' => (int) ($row['turma_id'] ?? 0),
                'nota' => (float) $row['nota'],
                'titulo' => (string) ($row['titulo'] ?? ''),
                'tipo_nome' => (string) ($row['tipo_nome'] ?? ''),
                'semana' => (int) ($row['semana'] ?? 0),
                'formato_evento' => (string) ($row['formato_evento'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * Professores da matéria que dão aula na turma do aluno.
     *
     * @param list<int> $blocoIds
     * @return list<array{bloco_id:int,professor_id:int,materia_id:int}>
     */
    public function professoresDaMateriaNaTurma(array $blocoIds, int $turmaId): array
    {
        $blocoIds = $this->ids($blocoIds);
        if ($blocoIds === [] || $turmaId <= 0 || !$this->tabelaExiste('provas_blocos_professores') || !$this->tabelaExiste('provas_blocos_professores_turmas')) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($blocoIds), '?'));
        try {
            $rows = $this->db->fetchAll(
                "SELECT pbp.bloco_id, pbp.professor_id, pbp.materia_id
                   FROM provas_blocos_professores pbp
                   INNER JOIN provas_blocos_professores_turmas pbpt ON pbpt.bloco_professor_id = pbp.id
                  WHERE pbp.professor_id > 0 AND pbp.materia_id > 0
                    AND pbpt.turma_id = ?
                    AND pbp.bloco_id IN ($ph)",
                array_merge([$turmaId], $blocoIds)
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'bloco_id' => (int) ($row['bloco_id'] ?? 0),
                'professor_id' => (int) ($row['professor_id'] ?? 0),
                'materia_id' => (int) ($row['materia_id'] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * Notas já validadas de quem chegou no meio do ano.
     *
     * @return list<array{materia_id:int,componente:string,periodo:int,nota:?float,faltas:?int,ano:int,traco:bool}>
     */
    public function notasChegadaMeioAno(int $alunoId): array
    {
        if ($alunoId <= 0 || !$this->tabelaExiste('vida_escolar_importacoes')) {
            return [];
        }
        try {
            $rows = $this->db->fetchAll(
                "SELECT payload_json
                   FROM vida_escolar_importacoes
                  WHERE aluno_id = :aluno AND status = 'validada'
                  ORDER BY id DESC",
                ['aluno' => $alunoId]
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        $vistos = [];
        foreach ($rows as $row) {
            $payload = json_decode((string) ($row['payload_json'] ?? ''), true);
            if (!is_array($payload) || !array_key_exists('bimestres_atuais', $payload)) {
                continue;
            }
            $ano = (int) ($payload['ano_letivo'] ?? 0);
            $bims = is_array($payload['bimestres_atuais'] ?? null) ? $payload['bimestres_atuais'] : [];
            foreach ($bims as $bim) {
                if (!is_array($bim)) {
                    continue;
                }
                $periodo = (int) ($bim['periodo_numero'] ?? $bim['bimestre'] ?? 0);
                $mid = (int) ($bim['materia_id'] ?? 0);
                $nome = trim((string) ($bim['componente'] ?? $bim['componente_original'] ?? ''));
                $notaBruta = trim((string) ($bim['nota'] ?? ''));
                $faltasBruta = trim((string) ($bim['faltas'] ?? ''));
                if ($periodo < 1 || $periodo > 4 || ($notaBruta === '' && $faltasBruta === '')) {
                    continue;
                }
                $chave = $mid . '|' . mb_strtolower($nome) . '|' . $periodo . '|' . $ano;
                if (isset($vistos[$chave])) {
                    continue;
                }
                $vistos[$chave] = true;
                $nota = str_replace(',', '.', $notaBruta);
                $traco = in_array($notaBruta, ['-', '—', '–', '−', '--'], true);
                $tracoFaltas = in_array($faltasBruta, ['-', '—', '–', '−', '--'], true);
                $out[] = [
                    'materia_id' => $mid,
                    'componente' => $nome,
                    'periodo' => $periodo,
                    'nota' => !$traco && is_numeric($nota) ? (float) $nota : null,
                    'faltas' => !$tracoFaltas && is_numeric($faltasBruta) ? (int) $faltasBruta : null,
                    'ano' => $ano,
                    'traco' => $traco,
                    'traco_faltas' => $tracoFaltas,
                ];
            }
            break;
        }

        return $out;
    }

    /**
     * Componentes vinculados à turma: grade e professores dos blocos.
     *
     * @return list<int>
     */
    public function materiasIdsDaTurma(int $turmaId): array
    {
        if ($turmaId <= 0 || !$this->tabelaExiste('materias')) {
            return [];
        }
        $ids = [];
        if ($this->tabelaExiste('grade_horaria') && $this->colunaExiste('grade_horaria', 'turma_id') && $this->colunaExiste('grade_horaria', 'materia_id')) {
            try {
                $rows = $this->db->fetchAll(
                    'SELECT DISTINCT g.materia_id
                       FROM grade_horaria g
                      WHERE g.turma_id = :turma AND g.materia_id > 0',
                    ['turma' => $turmaId]
                ) ?: [];
                foreach ($rows as $row) {
                    $id = (int) ($row['materia_id'] ?? 0);
                    if ($id > 0) {
                        $ids[$id] = $id;
                    }
                }
            } catch (\Throwable $e) {
                $ids = [];
            }
        }
        if ($this->tabelaExiste('provas_blocos_professores') && $this->tabelaExiste('provas_blocos_professores_turmas') && $this->colunaExiste('provas_blocos_professores', 'materia_id')) {
            try {
                $rows = $this->db->fetchAll(
                    'SELECT DISTINCT pbp.materia_id
                       FROM provas_blocos_professores pbp
                       INNER JOIN provas_blocos_professores_turmas pbpt ON pbpt.bloco_professor_id = pbp.id
                      WHERE pbpt.turma_id = :turma AND pbp.materia_id > 0',
                    ['turma' => $turmaId]
                ) ?: [];
                foreach ($rows as $row) {
                    $id = (int) ($row['materia_id'] ?? 0);
                    if ($id > 0) {
                        $ids[$id] = $id;
                    }
                }
            } catch (\Throwable $e) {
                // a grade sozinha ainda serve
            }
        }

        return array_values($ids);
    }

    /**
     * Alunos e disciplinas do evento avaliativo ligado a esta turma de itinerário.
     * null quando o evento não tem lista: vale a matrícula na turma.
     *
     * @return array{alunos:array<int,true>,materias:array<int,array<int,true>>}|null
     */
    public function convocacaoDoItinerario(int $turmaId, int $ano): ?array
    {
        if ($turmaId <= 0 || !$this->tabelaExiste('eventos_avaliativos_alunos') || !$this->tabelaExiste('provas_blocos')) {
            return null;
        }
        if (!$this->colunaExiste('provas_blocos', 'evento_avaliativo_id') || !$this->colunaExiste('provas_blocos', 'formato_evento')) {
            return null;
        }
        $ano = ($ano >= 2000 && $ano <= 2100) ? $ano : (int) date('Y');
        $ors = [];
        $params = ['ano' => $ano, 'ano_data' => $ano, 'turma' => $turmaId];
        if ($this->tabelaExiste('provas_blocos_turmas')) {
            $ors[] = 'EXISTS (SELECT 1 FROM provas_blocos_turmas pbt WHERE pbt.bloco_id = pb.id AND pbt.turma_id = :turma)';
        }
        if ($this->tabelaExiste('provas_blocos_professores') && $this->tabelaExiste('provas_blocos_professores_turmas')) {
            $ors[] = 'EXISTS (
                SELECT 1 FROM provas_blocos_professores pbp
                INNER JOIN provas_blocos_professores_turmas pbpt ON pbpt.bloco_professor_id = pbp.id
                WHERE pbp.bloco_id = pb.id AND pbpt.turma_id = :turma_prof
            )';
            $params['turma_prof'] = $turmaId;
        }
        if ($this->colunaExiste('provas_blocos', 'turma_id')) {
            $ors[] = 'pb.turma_id = :turma_col';
            $params['turma_col'] = $turmaId;
        }
        if ($ors === []) {
            return null;
        }
        $anoSql = '1 = 1';
        if ($this->colunaExiste('provas_blocos', 'ano_letivo')) {
            $anoSql = '(pb.ano_letivo IS NULL OR pb.ano_letivo = 0 OR pb.ano_letivo = :ano OR YEAR(pb.data_prova) = :ano_data)';
        } else {
            unset($params['ano']);
            $anoSql = '(pb.data_prova IS NULL OR YEAR(pb.data_prova) = :ano_data)';
        }
        $materia = $this->colunaExiste('eventos_avaliativos_alunos', 'materia_id') ? 'a.materia_id' : '0 AS materia_id';
        try {
            $rows = $this->db->fetchAll(
                "SELECT DISTINCT a.aluno_id, {$materia}
                   FROM eventos_avaliativos_alunos a
                   INNER JOIN provas_blocos pb ON pb.evento_avaliativo_id = a.evento_id AND pb.deleted_at IS NULL
                  WHERE pb.formato_evento = 'lancamento_nota'
                    AND {$anoSql}
                    AND (" . implode(' OR ', $ors) . ')',
                $params
            ) ?: [];
        } catch (\Throwable $e) {
            return null;
        }
        if ($rows === []) {
            return null;
        }
        $alunos = [];
        $materias = [];
        foreach ($rows as $row) {
            $alunoId = (int) ($row['aluno_id'] ?? 0);
            if ($alunoId <= 0) {
                continue;
            }
            $alunos[$alunoId] = true;
            $materiaId = (int) ($row['materia_id'] ?? 0);
            $materias[$alunoId][$materiaId > 0 ? $materiaId : 0] = true;
        }
        if ($alunos === []) {
            return null;
        }

        return ['alunos' => $alunos, 'materias' => $materias];
    }

    /**
     * @param list<int> $ids
     * @return list<int>
     */
    private function ids(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), static function ($id) {
            return $id > 0;
        })));
    }
}
