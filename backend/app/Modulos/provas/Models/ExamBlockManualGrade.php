<?php

namespace App\Modulos\Provas\Models;
/**
 * Notas lançadas manualmente em eventos de prova (formato lancamento_nota).
 */


use App\Helpers\AlunoLancamentoNotaHelper;
use App\Core\Database;
use App\Core\PeriodoLetivo;
use App\Modulos\RegrasAcademicas\Models\RecuperacaoConfig;
use App\Modulos\Fechamento\Models\FechamentoPeriodo;
use App\Services\TipoNotaRegraService;
class ExamBlockManualGrade
{
    private $db;

    /** @var string|null fragmento SQL extra (cache por requisição); null = ainda não calculado */
    private static $filtroPortalAlunoPaisSql = null;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Portal aluno/pais: não listar blocos bimestrais ou com visivel_no_portal_aluno = 0.
     * Se existir coluna visivel_no_portal_aluno, usa ela; senão, exclui bimestre 1–4 quando houver coluna bimestre.
     */
    private function getFiltroSqlVisibilidadePortalAlunoPais(): string
    {
        if (self::$filtroPortalAlunoPaisSql !== null) {
            return self::$filtroPortalAlunoPaisSql;
        }
        try {
            $rows = $this->db->fetchAll(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'provas_blocos'
                   AND COLUMN_NAME IN ('visivel_no_portal_aluno','bimestre')"
            );
            $names = [];
            foreach ($rows ?: [] as $r) {
                $cn = (string) ($r['COLUMN_NAME'] ?? '');
                if ($cn !== '') {
                    $names[] = $cn;
                }
            }
            if (in_array('visivel_no_portal_aluno', $names, true)) {
                self::$filtroPortalAlunoPaisSql = ' AND pb.visivel_no_portal_aluno = 1';
            } elseif (in_array('bimestre', $names, true)) {
                self::$filtroPortalAlunoPaisSql = ' AND (pb.bimestre IS NULL OR pb.bimestre NOT BETWEEN 1 AND 4)';
            } else {
                self::$filtroPortalAlunoPaisSql = '';
            }
        } catch (\Exception $e) {
            self::$filtroPortalAlunoPaisSql = '';
        }

        return self::$filtroPortalAlunoPaisSql;
    }

    public function tableExists(): bool
    {
        try {
            return $this->db->fetch("SHOW TABLES LIKE 'provas_blocos_notas_lancadas'") !== false;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Quando o aluno muda de turma, as linhas de nota (evento lançamento) ainda guardam o turma_id antigo;
     * o relatório da coordenação e o mapa do professor usam esse campo — atualiza para a turma atual.
     */
    public function migrarTurmaIdEmNotasLancadasParaAluno(int $alunoId, int $turmaAntigaId, int $turmaNovaId): void
    {
        if (!$this->tableExists() || $alunoId <= 0 || $turmaAntigaId <= 0 || $turmaNovaId <= 0 || $turmaAntigaId === $turmaNovaId) {
            return;
        }
        try {
            $this->db->query(
                'UPDATE provas_blocos_notas_lancadas SET turma_id = :novo, updated_at = NOW() WHERE aluno_id = :aluno AND turma_id = :antigo',
                ['novo' => $turmaNovaId, 'aluno' => $alunoId, 'antigo' => $turmaAntigaId]
            );
        } catch (\Exception $e) {
            error_log('ExamBlockManualGrade::migrarTurmaIdEmNotasLancadasParaAluno: ' . $e->getMessage());
        }
    }

    /**
     * @return array<string, array{nota: ?float, observacao: string}>
     *   Chave: "{turma_id}_{aluno_id}"
     */
    public function fetchMap(int $blocoId, int $professorId, int $materiaId): array
    {
        if (!$this->tableExists()) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT turma_id, aluno_id, nota, observacao
             FROM provas_blocos_notas_lancadas
             WHERE bloco_id = :bloco_id AND professor_id = :professor_id AND materia_id = :materia_id',
            [
                'bloco_id' => $blocoId,
                'professor_id' => $professorId,
                'materia_id' => $materiaId,
            ]
        );
        $out = [];
        foreach ($rows ?: [] as $r) {
            $k = (int) ($r['turma_id'] ?? 0) . '_' . (int) ($r['aluno_id'] ?? 0);
            $n = $r['nota'];
            $out[$k] = [
                'nota' => $n === null || $n === '' ? null : (float) $n,
                'observacao' => (string) ($r['observacao'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * Agregados por professor/matéria (painel coordenação — lançamento de notas).
     *
     * @return array<string, array{com_nota:int, media_nota:?float, abaixo_seis:int}>
     *   Chave: "{professor_id}_{materia_id}"
     */
    public function fetchAgregadosPorBloco(int $blocoId): array
    {
        if (!$this->tableExists()) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT professor_id, materia_id,
                    SUM(CASE WHEN nota IS NOT NULL THEN 1 ELSE 0 END) AS com_nota,
                    AVG(nota) AS media_nota,
                    SUM(CASE WHEN nota IS NOT NULL AND nota < 6 THEN 1 ELSE 0 END) AS abaixo_seis
             FROM provas_blocos_notas_lancadas
             WHERE bloco_id = :bloco_id
             GROUP BY professor_id, materia_id',
            ['bloco_id' => $blocoId]
        );
        $out = [];
        foreach ($rows ?: [] as $r) {
            $pid = (int) ($r['professor_id'] ?? 0);
            $mid = (int) ($r['materia_id'] ?? 0);
            if ($pid <= 0 || $mid <= 0) {
                continue;
            }
            $k = $pid . '_' . $mid;
            $out[$k] = [
                'com_nota' => (int) ($r['com_nota'] ?? 0),
                'media_nota' => isset($r['media_nota']) && $r['media_nota'] !== null && $r['media_nota'] !== ''
                    ? round((float) $r['media_nota'], 2) : null,
                'abaixo_seis' => (int) ($r['abaixo_seis'] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * Lista notas do bloco para um professor/matéria (coordenação).
     *
     * @return list<array<string, mixed>>
     */
    public function fetchNotasDetalheAdmin(int $blocoId, int $professorId, int $materiaId): array
    {
        if (!$this->tableExists()) {
            return [];
        }

        $temMatricula = $this->tabelaAuxiliarExiste('matricula');
        $transferidoSelect = $temMatricula
            ? ", CASE
                    WHEN EXISTS (
                        SELECT 1 FROM matricula ma
                        WHERE ma.aluno_id = n.aluno_id AND ma.turma_id = n.turma_id
                          AND ma.status = 'ativa' AND ma.data_saida IS NULL
                    ) THEN 0
                    WHEN EXISTS (
                        SELECT 1 FROM matricula mt
                        WHERE mt.aluno_id = n.aluno_id AND mt.turma_id = n.turma_id
                          AND mt.status = 'transferido'
                    ) THEN 1
                    ELSE 0
                 END AS transferido"
            : ', 0 AS transferido';

        $rows = $this->db->fetchAll(
            'SELECT n.turma_id, n.aluno_id, n.nota, n.observacao,
                    t.nome AS turma_nome, a.nome AS aluno_nome, a.ativo' . $transferidoSelect . '
             FROM provas_blocos_notas_lancadas n
             INNER JOIN alunos a ON a.id = n.aluno_id
             INNER JOIN turmas t ON t.id = n.turma_id
             WHERE n.bloco_id = :bid AND n.professor_id = :pid AND n.materia_id = :mid
             ORDER BY t.nome ASC, a.nome ASC',
            [
                'bid' => $blocoId,
                'pid' => $professorId,
                'mid' => $materiaId,
            ]
        ) ?: [];

        return $this->filtrarAlunosTesteNasNotas($rows);
    }

    /**
     * Copia linhas de nota de um bloco para outro (ferramenta temporária de DEV).
     * Não sobrescreve linhas já existentes no destino; não passa por upsertLinhas.
     * Herda professor_id/materia_id/turma_id da origem (turma antiga se o aluno mudou).
     */
    public function copiarNotasDeBlocoParaBloco(int $origemBlocoId, int $destinoBlocoId): int
    {
        if (!$this->tableExists() || $origemBlocoId <= 0 || $destinoBlocoId <= 0 || $origemBlocoId === $destinoBlocoId) {
            return 0;
        }
        // Item 2: a cópia respeita a homologação e o corte do bloco de destino (decisão 24).
        // Escola sem o padrão Educa: copia como antes.
        $paresOrigem = !\App\Core\PadraoEduca::ativo() ? [] : ($this->db->fetchAll(
            'SELECT DISTINCT turma_id, materia_id FROM provas_blocos_notas_lancadas WHERE bloco_id = :id',
            ['id' => $origemBlocoId]
        ) ?: []);
        foreach ($this->bloqueiosPorTurma($destinoBlocoId, $paresOrigem) as $motivo) {
            throw new \RuntimeException($motivo);
        }
        $antes = (int) ($this->db->fetch(
            'SELECT COUNT(*) AS total FROM provas_blocos_notas_lancadas WHERE bloco_id = :id',
            ['id' => $destinoBlocoId]
        )['total'] ?? 0);
        $this->db->query(
            'INSERT IGNORE INTO provas_blocos_notas_lancadas
                (bloco_id, professor_id, materia_id, turma_id, aluno_id, nota, observacao)
             SELECT :destino, o.professor_id, o.materia_id, o.turma_id, o.aluno_id, o.nota, o.observacao
               FROM provas_blocos_notas_lancadas o
              WHERE o.bloco_id = :origem',
            [
                'destino' => $destinoBlocoId,
                'origem' => $origemBlocoId,
            ]
        );
        $depois = (int) ($this->db->fetch(
            'SELECT COUNT(*) AS total FROM provas_blocos_notas_lancadas WHERE bloco_id = :id',
            ['id' => $destinoBlocoId]
        )['total'] ?? 0);

        return max(0, $depois - $antes);
    }

    /**
     * Todas as linhas de nota do bloco (relatório coordenação).
     *
     * @return list<array<string, mixed>>
     */
    public function fetchTodasNotasBlocoAdmin(int $blocoId): array
    {
        if (!$this->tableExists()) {
            return [];
        }

        $temMatricula = $this->tabelaAuxiliarExiste('matricula');
        $transferidoSelect = $temMatricula
            ? ", CASE
                    WHEN EXISTS (
                        SELECT 1 FROM matricula ma
                        WHERE ma.aluno_id = n.aluno_id AND ma.turma_id = n.turma_id
                          AND ma.status = 'ativa' AND ma.data_saida IS NULL
                    ) THEN 0
                    WHEN EXISTS (
                        SELECT 1 FROM matricula mt
                        WHERE mt.aluno_id = n.aluno_id AND mt.turma_id = n.turma_id
                          AND mt.status = 'transferido'
                    ) THEN 1
                    ELSE 0
                 END AS transferido"
            : ', 0 AS transferido';

        $rows = $this->db->fetchAll(
            'SELECT n.professor_id, n.materia_id, n.turma_id, n.aluno_id, n.nota, n.observacao, n.updated_at,
                    pr.nome AS professor_nome, m.nome AS materia_nome,
                    a.nome AS aluno_nome, a.ativo, t.nome AS turma_nome' . $transferidoSelect . '
             FROM provas_blocos_notas_lancadas n
             LEFT JOIN professores pr ON pr.id = n.professor_id
             LEFT JOIN materias m ON m.id = n.materia_id
             LEFT JOIN alunos a ON a.id = n.aluno_id
             LEFT JOIN turmas t ON t.id = n.turma_id
             WHERE n.bloco_id = :bloco_id
             ORDER BY m.nome ASC, pr.nome ASC, t.nome ASC, a.nome ASC',
            ['bloco_id' => $blocoId]
        ) ?: [];

        return $this->filtrarAlunosTesteNasNotas($rows);
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private function filtrarAlunosTesteNasNotas(array $rows): array
    {
        if (!class_exists('AlunoLancamentoNotaHelper', false)) {
        }

        return AlunoLancamentoNotaHelper::filtrarAlunosExibicao($rows, 'aluno_nome');
    }

    private function tabelaAuxiliarExiste(string $tabela): bool
    {
        static $cache = [];
        if (array_key_exists($tabela, $cache)) {
            return $cache[$tabela];
        }
        if (!preg_match('/^[a-z0-9_]+$/i', $tabela)) {
            $cache[$tabela] = false;
            return false;
        }
        try {
            $cache[$tabela] = $this->db->fetch("SHOW TABLES LIKE '{$tabela}'") !== false;
        } catch (\Exception $e) {
            $cache[$tabela] = false;
        }

        return $cache[$tabela];
    }

    /**
     * Notas lançadas manualmente visíveis no portal do aluno e na tela de notas do responsável.
     * Respeita provas_blocos.visivel_no_portal_aluno (se existir) ou oculta bimestre 1–4.
     *
     * @return list<array<string, mixed>>
     */
    public function fetchNotasPorAluno(int $alunoId): array
    {
        if (!$this->tableExists() || $alunoId <= 0) {
            return [];
        }

        $filtroPortal = $this->getFiltroSqlVisibilidadePortalAlunoPais();

        return $this->db->fetchAll(
            'SELECT n.nota, n.observacao, n.updated_at,
                    pb.id AS bloco_id, pb.titulo AS bloco_titulo, pb.data_prova AS bloco_data_prova,
                    m.nome AS materia_nome
             FROM provas_blocos_notas_lancadas n
             INNER JOIN provas_blocos pb ON pb.id = n.bloco_id AND pb.deleted_at IS NULL
             LEFT JOIN materias m ON m.id = n.materia_id
             WHERE n.aluno_id = :aluno_id' . $filtroPortal . '
             ORDER BY COALESCE(n.updated_at, pb.data_prova) DESC, pb.id DESC
             LIMIT 200',
            ['aluno_id' => $alunoId]
        ) ?: [];
    }

    public function countComNota(int $blocoId, int $professorId, int $materiaId): int
    {
        if (!$this->tableExists()) {
            return 0;
        }
        $row = $this->db->fetch(
            'SELECT COUNT(*) AS c FROM provas_blocos_notas_lancadas
             WHERE bloco_id = :bloco_id AND professor_id = :professor_id AND materia_id = :materia_id
               AND nota IS NOT NULL',
            [
                'bloco_id' => $blocoId,
                'professor_id' => $professorId,
                'materia_id' => $materiaId,
            ]
        );

        return (int) ($row['c'] ?? 0);
    }

    /**
     * Combinações de evento/professor/matéria que possuem notas disponíveis para importação.
     *
     * @return list<array<string, mixed>>
     */
    public function fetchFontesImportacao(int $blocoDestinoId): array
    {
        if (!$this->tableExists()) {
            return [];
        }

        return $this->db->fetchAll(
            "SELECT pb.id AS bloco_id, pb.titulo AS bloco_titulo, pb.data_prova, pb.bimestre, pb.created_at,
                    n.professor_id, n.materia_id,
                    pr.nome AS professor_nome, m.nome AS materia_nome,
                    COUNT(DISTINCT n.aluno_id) AS total_notas
             FROM provas_blocos_notas_lancadas n
             INNER JOIN provas_blocos pb ON pb.id = n.bloco_id AND pb.deleted_at IS NULL
             INNER JOIN professores pr ON pr.id = n.professor_id
             INNER JOIN materias m ON m.id = n.materia_id
             WHERE n.bloco_id <> :destino_id
               AND n.nota IS NOT NULL
             GROUP BY pb.id, pb.titulo, pb.data_prova, pb.bimestre, pb.created_at,
                      n.professor_id, n.materia_id, pr.nome, m.nome
             ORDER BY COALESCE(pb.data_prova, pb.created_at) DESC, pb.titulo ASC, m.nome ASC, pr.nome ASC",
            ['destino_id' => $blocoDestinoId]
        ) ?: [];
    }

    /**
     * @return list<array{turma_id:int,aluno_id:int,nota:float,observacao:string}>
     */
    public function fetchNotasParaImportacao(int $blocoId, int $professorId, int $materiaId): array
    {
        if (!$this->tableExists()) {
            return [];
        }

        return $this->db->fetchAll(
            'SELECT turma_id, aluno_id, nota, observacao
             FROM provas_blocos_notas_lancadas
             WHERE bloco_id = :bloco_id AND professor_id = :professor_id
               AND materia_id = :materia_id AND nota IS NOT NULL
             ORDER BY aluno_id ASC',
            [
                'bloco_id' => $blocoId,
                'professor_id' => $professorId,
                'materia_id' => $materiaId,
            ]
        ) ?: [];
    }

    /**
     * @param list<array{turma_id:int, aluno_id:int, nota:?float, observacao?:string}> $linhas
     */
    public function upsertLinhas(int $blocoId, int $professorId, int $materiaId, array $linhas, ?int $alteradoPor = null): void
    {
        if (!$this->tableExists() || empty($linhas)) {
            return;
        }
        $this->assertPeriodoEditavel($blocoId, $linhas);
        foreach ($linhas as $linha) {
            $tid = (int) ($linha['turma_id'] ?? 0);
            $aid = (int) ($linha['aluno_id'] ?? 0);
            if ($tid <= 0 || $aid <= 0) {
                continue;
            }
            // Se a nota da matéria/aluno ficou com outro professor_id (vínculo antigo), realinha.
            $this->realinharProfessorNotaMateriaAluno($blocoId, $professorId, $materiaId, $tid, $aid);
        }
        $atuais = $this->fetchMap($blocoId, $professorId, $materiaId);
        $alunosFechar = [];
        foreach ($linhas as $linha) {
            $tid = (int) ($linha['turma_id'] ?? 0);
            $aid = (int) ($linha['aluno_id'] ?? 0);
            if ($tid <= 0 || $aid <= 0) {
                continue;
            }
            $nota = $linha['nota'] ?? null;
            if ($nota !== null && (!is_numeric($nota) || (float) $nota < 0)) {
                continue;
            }
            $obs = isset($linha['observacao']) ? substr((string) $linha['observacao'], 0, 500) : null;
            $notaNova = $nota === '' || $nota === null ? null : round((float) $nota, 2);
            $obsNova = ($obs !== null && $obs !== '') ? $obs : null;

            $chave = $tid . '_' . $aid;
            $ant = $atuais[$chave] ?? ['nota' => null, 'observacao' => ''];
            $notaAnt = $ant['nota'];
            $obsAnt = trim((string) ($ant['observacao'] ?? ''));
            $obsAntNull = $obsAnt !== '' ? $obsAnt : null;
            $mudouNota = $this->notasDiferentes($notaAnt, $notaNova);
            $mudouObs = $obsAntNull !== $obsNova;
            if ($mudouNota || $mudouObs) {
                $this->registrarLogAlteracao(
                    $blocoId,
                    $professorId,
                    $materiaId,
                    $tid,
                    $aid,
                    $notaAnt,
                    $notaNova,
                    $obsAntNull,
                    $obsNova,
                    $alteradoPor
                );
            }
            $jaExistia = array_key_exists($chave, $atuais);
            $atuais[$chave] = [
                'nota' => $notaNova,
                'observacao' => (string) ($obsNova ?? ''),
            ];

            // Campo vazio = sem lançamento (traço no boletim). Não grava linha com nota NULL.
            // Zero só permanece se o professor digitou 0 de propósito.
            if ($notaNova === null && $obsNova === null) {
                if ($jaExistia) {
                    $this->db->query(
                        'DELETE FROM provas_blocos_notas_lancadas
                          WHERE bloco_id = :bloco_id AND professor_id = :professor_id
                            AND materia_id = :materia_id AND turma_id = :turma_id AND aluno_id = :aluno_id',
                        [
                            'bloco_id' => $blocoId,
                            'professor_id' => $professorId,
                            'materia_id' => $materiaId,
                            'turma_id' => $tid,
                            'aluno_id' => $aid,
                        ]
                    );
                }
                $alunosFechar[$aid] = $tid;
                continue;
            }

            $this->db->query(
                'INSERT INTO provas_blocos_notas_lancadas (bloco_id, professor_id, materia_id, turma_id, aluno_id, nota, observacao)
                 VALUES (:bloco_id, :professor_id, :materia_id, :turma_id, :aluno_id, :nota, :observacao)
                 ON DUPLICATE KEY UPDATE nota = VALUES(nota), observacao = VALUES(observacao), updated_at = CURRENT_TIMESTAMP',
                [
                    'bloco_id' => $blocoId,
                    'professor_id' => $professorId,
                    'materia_id' => $materiaId,
                    'turma_id' => $tid,
                    'aluno_id' => $aid,
                    'nota' => $notaNova,
                    'observacao' => $obsNova,
                ]
            );
            $alunosFechar[$aid] = $tid;
        }
        $this->atualizarNotaFinalDoTipo($blocoId, $alunosFechar, $materiaId);
    }

    /**
     * Move nota da mesma matéria/turma/aluno para o professor do vínculo atual,
     * quando ainda não existe linha nesse professor (evita progresso 0% após troca de vínculo).
     */
    private function realinharProfessorNotaMateriaAluno(
        int $blocoId,
        int $professorId,
        int $materiaId,
        int $turmaId,
        int $alunoId
    ): void {
        if ($blocoId <= 0 || $professorId <= 0 || $materiaId <= 0 || $turmaId <= 0 || $alunoId <= 0) {
            return;
        }
        try {
            $destino = $this->db->fetch(
                'SELECT id FROM provas_blocos_notas_lancadas
                 WHERE bloco_id = :bid AND professor_id = :pid AND materia_id = :mid
                   AND turma_id = :tid AND aluno_id = :aid
                 LIMIT 1',
                [
                    'bid' => $blocoId,
                    'pid' => $professorId,
                    'mid' => $materiaId,
                    'tid' => $turmaId,
                    'aid' => $alunoId,
                ]
            );
            if ($destino) {
                return;
            }
            // Não “rouba” nota de outro professor da mesma matéria (caso comum: 2+ professores no evento).
            // Só realinha linha órfã sem nota (ex.: vínculo antigo vazio).
            $origem = $this->db->fetch(
                'SELECT id, nota FROM provas_blocos_notas_lancadas
                 WHERE bloco_id = :bid AND materia_id = :mid
                   AND turma_id = :tid AND aluno_id = :aid AND professor_id <> :pid
                 ORDER BY CASE WHEN nota IS NOT NULL THEN 0 ELSE 1 END, updated_at DESC
                 LIMIT 1',
                [
                    'bid' => $blocoId,
                    'mid' => $materiaId,
                    'tid' => $turmaId,
                    'aid' => $alunoId,
                    'pid' => $professorId,
                ]
            );
            if (!$origem || empty($origem['id'])) {
                return;
            }
            if ($origem['nota'] !== null && $origem['nota'] !== '') {
                return;
            }
            $this->db->query(
                'UPDATE provas_blocos_notas_lancadas
                 SET professor_id = :pid, updated_at = NOW()
                 WHERE id = :id',
                [
                    'pid' => $professorId,
                    'id' => (int) $origem['id'],
                ]
            );
        } catch (\Exception $e) {
            error_log('ExamBlockManualGrade::realinharProfessorNotaMateriaAluno: ' . $e->getMessage());
        }
    }

    public function logTableExists(): bool
    {
        try {
            return $this->db->fetch("SHOW TABLES LIKE 'provas_blocos_notas_lancadas_log'") !== false;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function fetchLogPorBloco(int $blocoId, ?int $limite = 100, int $offset = 0): array
    {
        if (!$this->logTableExists() || $blocoId <= 0) {
            return [];
        }
        $limiteSql = '';
        if ($limite !== null) {
            $lim = max(1, min(500, (int) $limite));
            $off = max(0, (int) $offset);
            $limiteSql = ' LIMIT ' . $lim . ' OFFSET ' . $off;
        }
        $rows = $this->db->fetchAll(
            "SELECT l.*,
                    COALESCE(p.nome, IF(l.professor_id = 0, 'Coordenação', CONCAT('Professor #', l.professor_id))) AS professor_nome,
                    COALESCE(u.nome, 'Sistema') AS alterado_por_nome,
                    COALESCE(a.nome, CONCAT('Aluno #', l.aluno_id)) AS aluno_nome,
                    COALESCE(m.nome, CONCAT('Matéria #', l.materia_id)) AS materia_nome,
                    COALESCE(t.nome, CONCAT('Turma #', l.turma_id)) AS turma_nome
             FROM provas_blocos_notas_lancadas_log l
             LEFT JOIN professores p ON p.id = l.professor_id
             LEFT JOIN usuarios u ON u.id = l.alterado_por
             LEFT JOIN alunos a ON a.id = l.aluno_id
             LEFT JOIN materias m ON m.id = l.materia_id
             LEFT JOIN turmas t ON t.id = l.turma_id
             WHERE l.bloco_id = :bloco
             ORDER BY l.criado_em DESC, l.id DESC{$limiteSql}",
            ['bloco' => $blocoId]
        ) ?: [];

        return $this->filtrarAlunosTesteNasNotas($rows);
    }

    private function notasDiferentes(?float $a, ?float $b): bool
    {
        if ($a === null && $b === null) {
            return false;
        }
        if ($a === null || $b === null) {
            return true;
        }

        return abs((float) $a - (float) $b) > 0.0001;
    }

    private function registrarLogAlteracao(
        int $blocoId,
        int $professorId,
        int $materiaId,
        int $turmaId,
        int $alunoId,
        ?float $notaAnterior,
        ?float $notaNova,
        ?string $obsAnterior,
        ?string $obsNova,
        ?int $alteradoPor
    ): void {
        if (!$this->logTableExists()) {
            return;
        }
        try {
            $this->db->query(
                'INSERT INTO provas_blocos_notas_lancadas_log
                 (bloco_id, professor_id, materia_id, turma_id, aluno_id,
                  nota_anterior, nota_nova, observacao_anterior, observacao_nova, alterado_por)
                 VALUES
                 (:bloco_id, :professor_id, :materia_id, :turma_id, :aluno_id,
                  :nota_anterior, :nota_nova, :observacao_anterior, :observacao_nova, :alterado_por)',
                [
                    'bloco_id' => $blocoId,
                    'professor_id' => $professorId,
                    'materia_id' => $materiaId,
                    'turma_id' => $turmaId,
                    'aluno_id' => $alunoId,
                    'nota_anterior' => $notaAnterior,
                    'nota_nova' => $notaNova,
                    'observacao_anterior' => $obsAnterior,
                    'observacao_nova' => $obsNova,
                    'alterado_por' => $alteradoPor !== null && $alteradoPor > 0 ? $alteradoPor : null,
                ]
            );
        } catch (\Exception $e) {
            error_log('ExamBlockManualGrade::registrarLogAlteracao: ' . $e->getMessage());
        }
    }

    /**
     * @param array<int,int> $alunosFechar aluno_id => turma_id
     */
    private function atualizarNotaFinalDoTipo(int $blocoId, array $alunosFechar, int $materiaId): void
    {
        if ($alunosFechar === []) {
            return;
        }
        if (!class_exists(\App\Services\TipoNotaRegraService::class) && !class_exists(\App\Modulos\RegrasAcademicas\Services\TipoNotaRegraService::class)) {
            return;
        }
        try {
            $svcClass = class_exists(\App\Modulos\RegrasAcademicas\Services\TipoNotaRegraService::class)
                ? \App\Modulos\RegrasAcademicas\Services\TipoNotaRegraService::class
                : \App\Services\TipoNotaRegraService::class;
            $svc = new $svcClass();
            foreach ($alunosFechar as $alunoId => $turmaId) {
                $svc->atualizarAposLancamento($blocoId, (int) $alunoId, (int) $turmaId, $materiaId);
            }
        } catch (\Throwable $e) {
            error_log('ExamBlockManualGrade::atualizarNotaFinalDoTipo: ' . $e->getMessage());
        }
    }

    /**
     * @param list<array<string,mixed>> $linhas
     */
    private function assertPeriodoEditavel(int $blocoId, array $linhas): void
    {
        foreach ($this->bloqueiosPorTurma($blocoId, $linhas) as $motivo) {
            throw new \RuntimeException($motivo);
        }
    }

    /** @return array<int,string> */
    public function bloqueiosPorTurma(int $blocoId, array $linhas): array
    {
        if (!$linhas) {
            return [];
        }
        $temFechamento = $this->db->tableExists('fechamento_periodo');
        $model = $temFechamento ? new FechamentoPeriodo() : null;
        $prazo = new \App\Modulos\Fechamento\Services\PrazoLancamentoService($this->db);
        $bloco = $this->db->fetch(
            'SELECT ano_letivo, bimestre FROM provas_blocos WHERE id = :id LIMIT 1',
            ['id' => $blocoId]
        );
        $bloqueios = [];
        $ano = (int) ($bloco['ano_letivo'] ?? date('Y'));
        $bim = (int) ($bloco['bimestre'] ?? 0);
        $info = PeriodoLetivo::doAno($ano);
        $quantidade = (int) $info['quantidade'];
        $ciclo = $bim - RecuperacaoConfig::CODIGO_CICLO_BASE;
        $par = $bim - RecuperacaoConfig::CODIGO_PAR_BASE;
        $periodos = [$bim];
        if ($ciclo > 0 && $ciclo <= $quantidade) {
            $periodos = [$ciclo];
        } elseif ($par > 0 && $par <= ceil($quantidade / 2)) {
            $periodos = range(2 * $par - 1, min(2 * $par, $quantidade));
        }
        $vistos = [];
        $paresVistos = [];
        foreach ($linhas as $linha) {
            $tid = (int) ($linha['turma_id'] ?? 0);
            if ($tid <= 0 || isset($bloqueios[$tid])) {
                continue;
            }
            if ($model !== null && !isset($vistos[$tid])) {
                $vistos[$tid] = true;
                foreach ($periodos as $numero) {
                    $tipo = $numero >= 1 && $numero <= $quantidade ? $info['tipo'] : 'ano';
                    $res = $model->assertEditavel($tid, $ano, $tipo, $tipo === 'ano' ? 0 : $numero);
                    if (empty($res['ok'])) {
                        $bloqueios[$tid] = (string) ($res['error'] ?? 'Período homologado.');
                        break;
                    }
                }
                if (isset($bloqueios[$tid])) {
                    continue;
                }
            }
            // Decisão 24: depois do corte do período, só com exceção da turma e matéria.
            // O "Desbloquear edição" da coordenação não fura o corte.
            $mid = (int) ($linha['materia_id'] ?? 0);
            if (isset($paresVistos[$tid . ':' . $mid])) {
                continue;
            }
            $paresVistos[$tid . ':' . $mid] = true;
            foreach ($periodos as $numero) {
                if ($numero < 1 || $numero > $quantidade) {
                    continue;
                }
                $s = $prazo->situacao($tid, $mid, $ano, $numero);
                if (!$s['aberto']) {
                    $bloqueios[$tid] = $s['mensagem'];
                    break;
                }
            }
        }
        return $bloqueios;
    }
}

if (!class_exists('ExamBlockManualGrade', false) && class_exists(__NAMESPACE__ . '\\ExamBlockManualGrade', false)) {
    class_alias(__NAMESPACE__ . '\\ExamBlockManualGrade', 'ExamBlockManualGrade');
}
