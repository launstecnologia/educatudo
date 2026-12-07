<?php

namespace App\Modulos\Boletins\Services;
/**
 * Tools de grounding do Assistente de Boletim (catálogos do tenant).
 * Usado pelo chat in-app e pelo MCP (mesma superfície).
 */


use App\Models\System\BoletimConfig;
use App\Helpers\BoletimQuadroLayoutHelper;
use App\Core\Database;
use App\Models\Exams\ExamBlock;
use App\Models\Exams\ExamEvaluationType;
use App\Modulos\GruposRegrasNotas\Services\GrupoRegrasNotasService;
use App\Models\Education\JourneyBoletimLancamento;
use App\Models\Education\SchoolAbsence;

class BoletimAssistenteFerramentas
{
    private BoletimConfig $boletimConfig;
    private $db;

    public function __construct(?BoletimConfig $boletimConfig = null)
    {
        $this->boletimConfig = $boletimConfig ?? new BoletimConfig();
        $this->boletimConfig->ensureSchema();
        $this->db = Database::getInstance();
    }

    /**
     * @return list<array{id:int,nome:string,descricao:?string,chave_quadro:?string,origem:?string,registro_evento:?string,criterio_fechamento:?string,escala_max:?float,criterio_professores_mesmo_componente:?string,media_professores_mesmo_componente:bool}>
     */
    public function listarTiposAvaliacao(): array
    {
        if (!class_exists('ExamEvaluationType', false)) {
        }
        $rows = (new ExamEvaluationType())->getAllActive();
        $out = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $chave = isset($row['chave_quadro']) ? strtolower(trim((string) $row['chave_quadro'])) : '';
            $out[] = [
                'id' => $id,
                'nome' => trim((string) ($row['nome'] ?? '')),
                'descricao' => isset($row['descricao']) ? trim((string) $row['descricao']) : null,
                'chave_quadro' => $chave !== '' ? $chave : null,
                'origem' => isset($row['origem']) ? (string) $row['origem'] : null,
                'registro_evento' => isset($row['registro_evento']) ? (string) $row['registro_evento'] : null,
                'criterio_fechamento' => isset($row['criterio_fechamento']) ? (string) $row['criterio_fechamento'] : null,
                'escala_max' => isset($row['escala_max']) ? (float) $row['escala_max'] : null,
                'criterio_professores_mesmo_componente' => isset($row['criterio_professores_mesmo_componente'])
                    ? (string) $row['criterio_professores_mesmo_componente']
                    : null,
                'media_professores_mesmo_componente' => !empty($row['media_professores_mesmo_componente']),
            ];
        }
        return $out;
    }

    /**
     * @return list<array{id:int,nome:string,serie_id:?int,serie_nome:?string,curso_nome:?string,ano_letivo:?int}>
     */
    public function listarTurmas(int $limit = 500): array
    {
        $out = [];
        foreach ($this->boletimConfig->getAvailableClasses($limit) as $turma) {
            $id = (int) ($turma['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $out[] = [
                'id' => $id,
                'nome' => trim((string) ($turma['nome'] ?? '')),
                'serie_id' => isset($turma['serie_id']) ? (int) $turma['serie_id'] : null,
                'serie_nome' => isset($turma['serie_nome']) ? trim((string) $turma['serie_nome']) : null,
                'curso_nome' => isset($turma['curso_nome']) ? trim((string) $turma['curso_nome']) : null,
                'ano_letivo' => isset($turma['ano_letivo']) ? (int) $turma['ano_letivo'] : null,
            ];
        }
        return $out;
    }

    /**
     * Séries ativas do cadastro, mesmo sem turma no recorte das primeiras turmas.
     *
     * @return list<array{id:int,nome:string,curso_nome:string}>
     */
    public function listarSeries(int $limit = 1000): array
    {
        $out = [];
        foreach ($this->boletimConfig->getAvailableSeries($limit) as $serie) {
            $id = (int) ($serie['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $out[] = [
                'id' => $id,
                'nome' => trim((string) ($serie['nome'] ?? ('Série #' . $id))),
                'curso_nome' => trim((string) ($serie['curso_nome'] ?? '')),
            ];
        }

        return $out;
    }

    /**
     * @return list<array{id:int,nome:string,ordem:int}>
     */
    public function listarMaterias(int $limit = 300): array
    {
        $ordem = $this->boletimConfig->mapaOrdemBoletimMaterias();
        $out = [];
        foreach ($this->boletimConfig->getAvailableSubjects($limit) as $materia) {
            $id = (int) ($materia['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $out[] = [
                'id' => $id,
                'nome' => trim((string) ($materia['nome'] ?? '')),
                'ordem' => (int) ($ordem[$id] ?? (100000 + $id)),
            ];
        }
        usort($out, static function (array $a, array $b): int {
            if ((int) $a['ordem'] !== (int) $b['ordem']) {
                return (int) $a['ordem'] <=> (int) $b['ordem'];
            }

            return ((int) $a['id']) <=> ((int) $b['id']);
        });

        return $out;
    }

    /**
     * Catálogo para casar OCR/print: inclui unidades/agrupadores (ex.: História pai de História 1/2).
     *
     * @return list<array{id:int,nome:string,ordem:int,eh_agrupador:bool}>
     */
    public function listarMateriasParaCasamentoModelo(int $limit = 600): array
    {
        $limit = max(1, min($limit, 2000));
        $ordem = $this->boletimConfig->mapaOrdemBoletimMaterias();
        $sql = "SELECT m.id, m.nome,
                       CASE WHEN EXISTS (
                           SELECT 1 FROM materias f WHERE f.pai_id = m.id LIMIT 1
                       ) THEN 1 ELSE 0 END AS eh_agrupador
                FROM materias m
                ORDER BY m.nome ASC
                LIMIT {$limit}";
        try {
            $rows = $this->db->fetchAll($sql) ?: [];
        } catch (\Throwable $e) {
            // Fallback sem coluna pai_id
            $rows = $this->db->fetchAll(
                "SELECT m.id, m.nome, 0 AS eh_agrupador FROM materias m ORDER BY m.nome ASC LIMIT {$limit}"
            ) ?: [];
        }

        $out = [];
        foreach ($rows as $materia) {
            $id = (int) ($materia['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $out[] = [
                'id' => $id,
                'nome' => trim((string) ($materia['nome'] ?? '')),
                'ordem' => (int) ($ordem[$id] ?? (100000 + $id)),
                'eh_agrupador' => !empty($materia['eh_agrupador']),
            ];
        }
        usort($out, static function (array $a, array $b): int {
            if ((int) $a['ordem'] !== (int) $b['ordem']) {
                return (int) $a['ordem'] <=> (int) $b['ordem'];
            }
            return ((int) $a['id']) <=> ((int) $b['id']);
        });

        return $out;
    }

    /**
     * @return list<array{id:int,nome:string,turma_nome:?string}>
     */
    public function listarAlunos(int $limit = 300): array
    {
        $out = [];
        foreach ($this->boletimConfig->getStudentsList($limit) as $aluno) {
            $id = (int) ($aluno['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $out[] = [
                'id' => $id,
                'nome' => trim((string) ($aluno['nome'] ?? '')),
                'ra' => isset($aluno['ra']) ? trim((string) $aluno['ra']) : null,
                'turma_id' => isset($aluno['turma_id']) ? (int) $aluno['turma_id'] : null,
                'turma_nome' => isset($aluno['turma_nome']) ? trim((string) $aluno['turma_nome']) : null,
                'serie_id' => isset($aluno['serie_id']) ? (int) $aluno['serie_id'] : null,
            ];
        }
        return $out;
    }

    /**
     * Lista jornadas candidatas para o escopo do boletim (compacto).
     *
     * @return list<array{id:int,nome:string,materia_nome:?string,bimestre:?int,ano_letivo:?int}>
     */
    public function listarJornadas(int $limit = 150): array
    {
        $limit = max(1, min($limit, 300));

        try {
            $jb = new JourneyBoletimLancamento();
            $turmas = $jb->listarTurmasAtivas();
            $turmaIds = [];
            foreach ($turmas as $t) {
                $tid = (int) ($t['id'] ?? 0);
                if ($tid > 0) {
                    $turmaIds[] = $tid;
                }
            }
            $turmaIds = array_values(array_unique($turmaIds));
            if ($turmaIds === []) {
                return [];
            }
            $rows = $jb->listarJornadasCandidatas($turmaIds, null, null);
        } catch (\Throwable $e) {
            error_log('BoletimAssistenteFerramentas::listarJornadas: ' . $e->getMessage());
            return [];
        }

        $out = [];
        foreach ($rows as $j) {
            $id = (int) ($j['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $out[] = [
                'id' => $id,
                'nome' => trim((string) ($j['titulo'] ?? $j['nome'] ?? ('Jornada #' . $id))),
                'materia_nome' => isset($j['materia_nome']) ? trim((string) $j['materia_nome']) : null,
                'bimestre' => isset($j['bimestre']) && $j['bimestre'] !== '' && $j['bimestre'] !== null
                    ? (int) $j['bimestre']
                    : null,
                'ano_letivo' => isset($j['ano_letivo']) && $j['ano_letivo'] !== '' && $j['ano_letivo'] !== null
                    ? (int) $j['ano_letivo']
                    : null,
            ];
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }

    /**
     * @param list<int> $bimestres
     * @return list<int>
     */
    public function resolverIdsJornadaPorBimestre(array $bimestres, int $anoLetivo = 0): array
    {
        $bims = array_values(array_unique(array_filter(array_map('intval', $bimestres), static fn ($b) => $b >= 1 && $b <= 4)));
        if ($bims === []) {
            return [];
        }
        try {
            return (new JourneyBoletimLancamento())->listarIdsPorBimestre($bims, $anoLetivo);
        } catch (\Throwable $e) {
            error_log('BoletimAssistenteFerramentas::resolverIdsJornadaPorBimestre: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Catálogo do assistente: jornadas com bimestre, sem cortar pelas mais novas nem pela turma.
     *
     * @return list<array{id:int,nome:string,materia_nome:?string,bimestre:?int,ano_letivo:?int}>
     */
    public function listarJornadasDoBoletim(): array
    {
        try {
            $rows = (new JourneyBoletimLancamento())->listarResumoParaBoletim();
        } catch (\Throwable $e) {
            error_log('BoletimAssistenteFerramentas::listarJornadasDoBoletim: ' . $e->getMessage());
            return [];
        }
        $out = [];
        foreach ($rows as $j) {
            $id = (int) ($j['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $out[] = [
                'id' => $id,
                'nome' => trim((string) ($j['titulo'] ?? '')) !== ''
                    ? trim((string) $j['titulo'])
                    : ('Jornada #' . $id),
                'materia_nome' => null,
                'bimestre' => (int) ($j['bimestre'] ?? 0),
                'ano_letivo' => isset($j['ano_letivo']) && (int) $j['ano_letivo'] > 0
                    ? (int) $j['ano_letivo']
                    : null,
            ];
        }

        return $out;
    }

    /**
     * @return list<array{id:int,nome:string,codigo:?string,ano_letivo:?int,bimestre:?int,exibir_em:?string,finalidade:string,formula_final:?string}>
     */
    public function listarRegras(int $limit = 100): array
    {
        $out = [];
        foreach ($this->boletimConfig->listAllRules($limit) as $regra) {
            $id = (int) ($regra['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $out[] = [
                'id' => $id,
                'nome' => trim((string) ($regra['nome'] ?? '')),
                'codigo' => isset($regra['codigo']) ? trim((string) $regra['codigo']) : null,
                'ano_letivo' => isset($regra['ano_letivo']) ? (int) $regra['ano_letivo'] : null,
                'bimestre' => isset($regra['bimestre']) ? (int) $regra['bimestre'] : null,
                'exibir_em' => isset($regra['exibir_em']) ? (string) $regra['exibir_em'] : null,
                'finalidade' => strtolower(trim((string) ($regra['finalidade'] ?? 'oficial'))) === 'complementar'
                    ? 'complementar'
                    : 'oficial',
                'formula_final' => isset($regra['formula_final']) ? trim((string) $regra['formula_final']) : null,
            ];
        }
        return $out;
    }

    public function obterRegra(int $regraId): ?array
    {
        if ($regraId <= 0) {
            return null;
        }
        $regra = $this->boletimConfig->getRuleById($regraId);
        if (!$regra) {
            return null;
        }
        return $this->normalizarRegraParaAssistente($regra);
    }

    /**
     * Evento de notas já ligado ao modelo (mesmo ano/bimestre, ou o único).
     */
    public function sugerirRegraIdDoBoletim(int $boletimId, int $anoLetivo = 0, int $bimestre = 0): int
    {
        if ($boletimId <= 0) {
            return 0;
        }
        $eventos = $this->boletimConfig->listarEventosNotasDoBoletim($boletimId);
        if ($eventos === []) {
            return 0;
        }
        $anoLetivo = (int) $anoLetivo;
        $bimestre = (int) $bimestre;
        if ($anoLetivo > 0 && $bimestre > 0) {
            foreach ($eventos as $ev) {
                $idExato = (int) ($ev['id'] ?? 0);
                if ($idExato <= 0) {
                    continue;
                }
                if ((int) ($ev['ano_letivo'] ?? 0) === $anoLetivo && (int) ($ev['bimestre'] ?? 0) === $bimestre) {
                    return $idExato;
                }
            }

            return 0;
        }
        $melhor = 0;
        $melhorPts = -1;
        foreach ($eventos as $ev) {
            $id = (int) ($ev['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $pts = 1;
            $anoEv = (int) ($ev['ano_letivo'] ?? 0);
            $bimEv = (int) ($ev['bimestre'] ?? 0);
            if ($anoLetivo > 0 && $anoEv === $anoLetivo) {
                $pts += 10;
            }
            if ($bimestre > 0 && $bimEv === $bimestre) {
                $pts += 20;
            }
            if ($pts > $melhorPts) {
                $melhorPts = $pts;
                $melhor = $id;
            }
        }
        if (count($eventos) === 1) {
            return (int) ($eventos[0]['id'] ?? 0);
        }
        if ($melhorPts >= 11) {
            return $melhor;
        }

        return 0;
    }

    public function obterRegraPorCodigo(string $codigo): ?array
    {
        $codigo = trim($codigo);
        if ($codigo === '') {
            return null;
        }
        $regra = $this->boletimConfig->getRuleByCode($codigo);
        if (!$regra) {
            return null;
        }
        return $this->normalizarRegraParaAssistente($regra);
    }

    /**
     * @return list<array{id:int,nome:string,bimestre:?int,bimestre_rotulo:?string,ano_letivo:?int}>
     */
    public function listarFaltasEventos(int $limit = 300): array
    {
        if (!class_exists('SchoolAbsence', false)) {
        }
        $out = [];
        foreach ((new SchoolAbsence())->listEventos($limit) as $ev) {
            $id = (int) ($ev['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $rotulo = trim((string) ($ev['bimestre'] ?? ''));
            $bim = 0;
            if (preg_match('/([1-4])/', $rotulo, $m)) {
                $bim = (int) $m[1];
            }
            $out[] = [
                'id' => $id,
                'nome' => trim((string) ($ev['nome'] ?? '')),
                'bimestre' => $bim > 0 ? $bim : null,
                'bimestre_rotulo' => $rotulo !== '' ? $rotulo : null,
                'ano_letivo' => isset($ev['ano_letivo']) ? (int) $ev['ano_letivo'] : null,
            ];
        }

        return $out;
    }

    public function obterFaltasEvento(int $eventoId): ?array
    {
        if ($eventoId <= 0) {
            return null;
        }
        if (!class_exists('SchoolAbsence', false)) {
        }
        $ev = (new SchoolAbsence())->getEventoById($eventoId);
        if (!$ev) {
            return null;
        }
        $rotulo = trim((string) ($ev['bimestre'] ?? ''));
        $bim = 0;
        if (preg_match('/([1-4])/', $rotulo, $m)) {
            $bim = (int) $m[1];
        }

        return [
            'id' => (int) ($ev['id'] ?? 0),
            'nome' => trim((string) ($ev['nome'] ?? '')),
            'bimestre' => $bim > 0 ? $bim : null,
            'bimestre_rotulo' => $rotulo !== '' ? $rotulo : null,
            'ano_letivo' => isset($ev['ano_letivo']) ? (int) $ev['ano_letivo'] : null,
        ];
    }

    /**
     * Eventos de prova (blocos) com tipo de avaliação.
     *
     * @return list<array{id:int,titulo:string,tipo_avaliacao_id:?int,tipo_avaliacao_nome:?string,data_prova:?string,ano_letivo:?int,bimestre:?int}>
     */
    public function listarEventosProva(?int $tipoAvaliacaoId = null, int $limit = 200, int $anoLetivo = 0): array
    {
        $porAno = $anoLetivo >= 2000 && $anoLetivo <= 2100;
        $porTipo = $tipoAvaliacaoId !== null && $tipoAvaliacaoId > 0;
        $teto = $porAno ? 50000 : (($porTipo) ? 4000 : 500);
        $limit = max(1, min($limit, $teto));
        $temTipo = $this->temColuna('provas_blocos', 'tipo_avaliacao_id')
            && $this->temTabela('provas_tipos_avaliacao');

        $selectTipoId = $temTipo ? 'pb.tipo_avaliacao_id' : 'NULL AS tipo_avaliacao_id';
        $selectTipoNome = $temTipo ? 'pta.nome AS tipo_avaliacao_nome' : 'NULL AS tipo_avaliacao_nome';
        $selectChave = ($temTipo && $this->temColuna('provas_tipos_avaliacao', 'chave_quadro'))
            ? 'pta.chave_quadro'
            : 'NULL AS chave_quadro';
        $selectSemana = $this->temColuna('provas_blocos', 'semana') ? 'pb.semana' : 'NULL AS semana';
        $joinTipo = $temTipo
            ? 'LEFT JOIN provas_tipos_avaliacao pta ON pta.id = pb.tipo_avaliacao_id AND pta.deleted_at IS NULL'
            : '';

        $sql = "SELECT pb.id, pb.titulo, pb.data_prova, pb.ano_letivo, pb.bimestre,
                       {$selectTipoId}, {$selectTipoNome}, {$selectChave}, {$selectSemana}
                FROM provas_blocos pb
                {$joinTipo}
                WHERE pb.deleted_at IS NULL";
        $params = [];
        if ($temTipo && $tipoAvaliacaoId !== null && $tipoAvaliacaoId > 0) {
            $sql .= ' AND pb.tipo_avaliacao_id = :tipo_id';
            $params['tipo_id'] = $tipoAvaliacaoId;
        }
        if ($anoLetivo >= 2000 && $anoLetivo <= 2100 && $this->temColuna('provas_blocos', 'ano_letivo')) {
            $sql .= ' AND (
                pb.ano_letivo = :ano
                OR pb.ano_letivo IS NULL
                OR pb.ano_letivo = 0
                OR YEAR(pb.data_prova) = :ano_data
            )';
            $params['ano'] = $anoLetivo;
            $params['ano_data'] = $anoLetivo;
        }
        $sql .= " ORDER BY pb.data_prova DESC, pb.id DESC LIMIT {$limit}";

        $rows = $this->db->fetchAll($sql, $params) ?: [];
        $out = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $semanaEv = isset($row['semana']) ? (int) $row['semana'] : 0;
            $chaveEv = isset($row['chave_quadro']) ? strtolower(trim((string) $row['chave_quadro'])) : '';
            $out[] = [
                'id' => $id,
                'titulo' => trim((string) ($row['titulo'] ?? '')),
                'tipo_avaliacao_id' => isset($row['tipo_avaliacao_id']) ? (int) $row['tipo_avaliacao_id'] : null,
                'tipo_avaliacao_nome' => isset($row['tipo_avaliacao_nome']) ? trim((string) $row['tipo_avaliacao_nome']) : null,
                'chave_quadro' => $chaveEv !== '' ? $chaveEv : null,
                'semana' => ($semanaEv >= 1 && $semanaEv <= 8) ? $semanaEv : null,
                'bloco' => null,
                'semana_rotulo' => null,
                'data_prova' => isset($row['data_prova']) ? (string) $row['data_prova'] : null,
                'ano_letivo' => isset($row['ano_letivo']) ? (int) $row['ano_letivo'] : null,
                'bimestre' => isset($row['bimestre']) ? (int) $row['bimestre'] : null,
            ];
        }

        return $this->anexarBlocoSemanaQuadro($out);
    }

    /**
     * Mantém só as provas da turma do boletim. Prova de outra série sai.
     *
     * @param list<int> $blocoIds
     * @param list<int> $turmaIds
     * @return list<int>
     */
    public function filtrarBlocoIdsPorTurmas(array $blocoIds, array $turmaIds): array
    {
        return $this->boletimConfig->filtrarBlocoIdsPorTurmas($blocoIds, $turmaIds);
    }

    /**
     * Eventos avaliativos do tenant, com sub-eventos, para o assistente de notas.
     *
     * @return list<array<string,mixed>>
     */
    public function listarEventosAvaliativosParaBoletim(): array
    {
        if (!$this->temTabela('eventos_avaliativos') || !$this->temColuna('provas_blocos', 'evento_avaliativo_id')) {
            return [];
        }
        $selectCriterio = $this->temColuna('provas_tipos_avaliacao', 'criterio_professores_mesmo_componente')
            ? 'pta.criterio_professores_mesmo_componente'
            : 'NULL AS criterio_professores_mesmo_componente';
        $selectSigla = $this->temColuna('eventos_avaliativos', 'sigla')
            ? 'e.sigla'
            : 'NULL AS sigla';
        $joinTipo = $this->temTabela('provas_tipos_avaliacao')
            ? 'LEFT JOIN provas_tipos_avaliacao pta ON pta.id = e.tipo_avaliacao_id AND pta.deleted_at IS NULL'
            : '';
        $selectFechamento = ($joinTipo !== '' && $this->temColuna('provas_tipos_avaliacao', 'criterio_fechamento'))
            ? 'pta.criterio_fechamento'
            : 'NULL AS criterio_fechamento';
        $eventos = $this->db->fetchAll(
            'SELECT e.id, e.nome, ' . $selectSigla . ', e.descricao, e.ano_letivo, e.bimestre, e.tipo_avaliacao_id,
                    ' . $selectCriterio . ', ' . $selectFechamento . ',
                    (SELECT COUNT(*) FROM provas_blocos pb
                      WHERE pb.evento_avaliativo_id = e.id AND pb.deleted_at IS NULL) AS total_subeventos,
                    (SELECT GROUP_CONCAT(DISTINCT t.nome ORDER BY t.nome SEPARATOR \', \')
                       FROM provas_blocos pb4
                       INNER JOIN provas_blocos_turmas pbt ON pbt.bloco_id = pb4.id
                       INNER JOIN turmas t ON t.id = pbt.turma_id
                      WHERE pb4.evento_avaliativo_id = e.id AND pb4.deleted_at IS NULL) AS turmas_nomes
               FROM eventos_avaliativos e
               ' . $joinTipo . '
              WHERE e.deleted_at IS NULL AND e.ativo = 1' . ($this->temColuna('eventos_avaliativos', 'rascunho') ? ' AND e.rascunho = 0' : '') . '
              ORDER BY e.ano_letivo DESC, e.bimestre ASC, '
            . ($this->temColuna('eventos_avaliativos', 'ordem') ? 'e.ordem ASC, e.id ASC' : 'e.nome ASC, e.id ASC') . '
              LIMIT 400'
        ) ?: [];
        $selectTipoBloco = $this->temColuna('provas_blocos', 'tipo_avaliacao_id')
            ? 'pb.tipo_avaliacao_id'
            : 'NULL AS tipo_avaliacao_id';
        $ordemBlocos = $this->temColuna('provas_blocos', 'ordem')
            ? 'pb.ordem ASC, pb.semana ASC, pb.data_prova ASC, pb.id ASC'
            : 'pb.semana ASC, pb.data_prova ASC, pb.id ASC';
        $blocos = $this->db->fetchAll(
            'SELECT pb.id, pb.evento_avaliativo_id, pb.titulo, pb.data_prova, pb.semana, ' . $selectTipoBloco . '
               FROM provas_blocos pb
               INNER JOIN eventos_avaliativos e ON e.id = pb.evento_avaliativo_id
              WHERE e.deleted_at IS NULL AND e.ativo = 1 AND pb.deleted_at IS NULL' . ($this->temColuna('eventos_avaliativos', 'rascunho') ? ' AND e.rascunho = 0' : '') . '
              ORDER BY ' . $ordemBlocos
        ) ?: [];
        $porEvento = [];
        foreach ($blocos as $bloco) {
            $eventoId = (int) ($bloco['evento_avaliativo_id'] ?? 0);
            if ($eventoId <= 0) {
                continue;
            }
            $porEvento[$eventoId][] = [
                'id' => (int) ($bloco['id'] ?? 0),
                'titulo' => trim((string) ($bloco['titulo'] ?? '')),
                'data_prova' => isset($bloco['data_prova']) ? (string) $bloco['data_prova'] : '',
                'semana' => (int) ($bloco['semana'] ?? 0),
                'tipo_avaliacao_id' => (int) ($bloco['tipo_avaliacao_id'] ?? 0),
            ];
        }
        $out = [];
        foreach ($eventos as $evento) {
            $id = (int) ($evento['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $out[] = [
                'id' => $id,
                'nome' => trim((string) ($evento['nome'] ?? '')),
                'sigla' => strtoupper(trim((string) ($evento['sigla'] ?? ''))),
                'descricao' => trim((string) ($evento['descricao'] ?? '')),
                'ano_letivo' => (int) ($evento['ano_letivo'] ?? 0),
                'bimestre' => (int) ($evento['bimestre'] ?? 0),
                'tipo_avaliacao_id' => (int) ($evento['tipo_avaliacao_id'] ?? 0),
                'criterio_fechamento' => strtolower(trim((string) ($evento['criterio_fechamento'] ?? ''))),
                'total_subeventos' => (int) ($evento['total_subeventos'] ?? 0),
                'turmas_nomes' => trim((string) ($evento['turmas_nomes'] ?? '')),
                'criterio_professores' => $this->criterioProfessoresDoEvento($evento),
                'subeventos' => $porEvento[$id] ?? [],
            ];
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $evento
     */
    private function criterioProfessoresDoEvento(array $evento): string
    {
        $criterio = strtolower(trim((string) ($evento['criterio_professores_mesmo_componente'] ?? '')));
        if (in_array($criterio, ['nenhum', 'media', 'soma'], true)) {
            return $criterio;
        }
        return 'nenhum';
    }

    /**
     * Completa bloco e semana (S1…S8) pelo vínculo do quadro de notas.
     *
     * @param list<array<string,mixed>> $eventos
     * @return list<array<string,mixed>>
     */
    private function anexarBlocoSemanaQuadro(array $eventos): array
    {
        if ($eventos === []) {
            return $eventos;
        }
        $path = __DIR__ . '/../Models/Exams/ExamBlock.php';
        if (!class_exists('ExamBlock', false) && is_file($path)) {
            require_once $path;
        }
        if (!class_exists('ExamBlock', false)) {
            return $eventos;
        }
        $ids = [];
        foreach ($eventos as $ev) {
            $id = (int) ($ev['id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        try {
            $rotulos = (new ExamBlock())->rotulosQuadroPorBlocoIds($ids);
        } catch (\Throwable $e) {
            error_log('BoletimAssistenteFerramentas::anexarBlocoSemanaQuadro: ' . $e->getMessage());
            return $eventos;
        }
        foreach ($eventos as $i => $ev) {
            $id = (int) ($ev['id'] ?? 0);
            $lista = $rotulos[$id] ?? [];
            if (!is_array($lista) || $lista === []) {
                continue;
            }
            $rotulo = $lista[0];
            $bloco = trim((string) ($rotulo['bloco'] ?? ''));
            $semanaRotulo = strtoupper(trim((string) ($rotulo['semana'] ?? '')));
            if ($bloco !== '') {
                $eventos[$i]['bloco'] = $bloco;
            }
            if (preg_match('/^S(\d+)$/', $semanaRotulo, $m)) {
                $n = (int) $m[1];
                if ($n >= 1 && $n <= 8) {
                    $eventos[$i]['semana'] = $n;
                    $eventos[$i]['semana_rotulo'] = $semanaRotulo;
                }
            }
        }

        return $eventos;
    }

    /**
     * Ano letivo marcado como ativo na escola; se não houver, o calendário atual.
     */
    public function anoLetivoAtivo(): int
    {
        $atual = (int) date('Y');
        if (!$this->temTabela('ano_letivo')) {
            return $atual;
        }
        try {
            $row = $this->db->fetch(
                'SELECT ano FROM ano_letivo WHERE ativo = 1 AND ano IS NOT NULL AND ano <= :ano ORDER BY ano DESC LIMIT 1',
                ['ano' => \App\Core\PeriodoLetivo::anoEmCurso()]
            );
            $ano = (int) ($row['ano'] ?? 0);
            if ($ano >= 2000 && $ano <= 2100) {
                return $ano;
            }
        } catch (\Throwable $e) {
            // fallback silencioso
        }
        return $atual;
    }

    /**
     * Ano padrão do assistente: prefere o ano com provas (e o ativo da escola),
     * para não filtrar eventos de 2025 quando o calendário já está em 2026.
     */
    public function anoLetivoPadrao(?int $preferido = null): int
    {
        $preferido = ($preferido !== null && $preferido >= 2000 && $preferido <= 2100)
            ? $preferido
            : 0;
        $porAno = $this->contagemEventosProvaPorAno();
        if ($preferido > 0 && ($porAno[$preferido] ?? 0) > 0) {
            return $preferido;
        }
        $ativo = $this->anoLetivoAtivo();
        if ($ativo > 0 && ($porAno[$ativo] ?? 0) > 0) {
            return $ativo;
        }
        if ($porAno !== []) {
            $melhor = (int) max(array_keys($porAno));
            if ($melhor >= 2000) {
                return $melhor;
            }
        }
        if ($preferido > 0) {
            return $preferido;
        }
        return $ativo > 0 ? $ativo : (int) date('Y');
    }

    /**
     * @return array<int,int> ano_letivo => quantidade de blocos
     */
    public function contagemEventosProvaPorAno(): array
    {
        if (!$this->temColuna('provas_blocos', 'ano_letivo')) {
            return [];
        }
        try {
            $sql = 'SELECT ano_letivo, COUNT(*) AS total
                    FROM provas_blocos
                    WHERE ano_letivo IS NOT NULL AND ano_letivo > 0';
            if ($this->temColuna('provas_blocos', 'deleted_at')) {
                $sql .= ' AND deleted_at IS NULL';
            }
            $sql .= ' GROUP BY ano_letivo';
            $rows = $this->db->fetchAll($sql) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $ano = (int) ($row['ano_letivo'] ?? 0);
            $n = (int) ($row['total'] ?? 0);
            if ($ano >= 2000 && $ano <= 2100 && $n > 0) {
                $out[$ano] = $n;
            }
        }
        return $out;
    }

    /**
     * Resolve tipo de avaliação (id ou nome parcial) → IDs de eventos/blocos no período.
     *
     * @param mixed $tipoAvaliacaoIdOuNome
     * @param list<int> $bimestres
     * @return array{tipo:?array{id:int,nome:string},blocos_ids:list<int>,eventos:list<array>}
     */
    public function resolverBlocosPorTipo(
        $tipoAvaliacaoIdOuNome,
        ?string $dataInicio = null,
        ?string $dataFim = null,
        int $limit = 100,
        ?int $semana = null,
        array $bimestres = [],
        int $anoLetivo = 0
    ): array {
        $tipo = $this->resolverTipoAvaliacao($tipoAvaliacaoIdOuNome);
        if ($tipo === null) {
            return ['tipo' => null, 'blocos_ids' => [], 'eventos' => []];
        }

        $eventos = [];
        $vistos = [];
        foreach ($this->idsTiposDaMesmaPeca($tipo) as $tipoId) {
            foreach ($this->listarEventosProva($tipoId, max($limit, 4000), $anoLetivo) as $ev) {
                $idEv = (int) ($ev['id'] ?? 0);
                if ($idEv <= 0 || isset($vistos[$idEv])) {
                    continue;
                }
                $vistos[$idEv] = true;
                $eventos[] = $ev;
            }
        }
        $ini = $this->normalizarData($dataInicio);
        $fim = $this->normalizarData($dataFim);
        // Com bimestre marcado, a peça usa os eventos daquele bimestre (os que aparecem marcados).
        // A janela de datas do evento de notas não pode tirar a prova de 21/06 só porque o período não cobre esse dia.
        if ($ini !== null && $fim !== null && $bimestres === []) {
            $eventos = array_values(array_filter($eventos, static function ($ev) use ($ini, $fim) {
                $d = substr((string) ($ev['data_prova'] ?? ''), 0, 10);
                if ($d === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                    return true;
                }
                return $d >= $ini && $d <= $fim;
            }));
        }
        $semanaFiltro = ($semana !== null && $semana >= 1 && $semana <= 8) ? $semana : 0;
        if ($semanaFiltro > 0) {
            $eventos = array_values(array_filter($eventos, static function ($ev) use ($semanaFiltro) {
                return (int) ($ev['semana'] ?? 0) === $semanaFiltro;
            }));
        }
        $bims = [];
        foreach ($bimestres as $b) {
            $n = (int) $b;
            if ($n >= 1 && $n <= 4 && !in_array($n, $bims, true)) {
                $bims[] = $n;
            }
        }
        if ($bims !== []) {
            $eventos = array_values(array_filter($eventos, static function ($ev) use ($bims) {
                $bimEv = (int) ($ev['bimestre'] ?? 0);
                if ($bimEv <= 0) {
                    return true;
                }
                return in_array($bimEv, $bims, true);
            }));
        }

        $ids = [];
        foreach ($eventos as $ev) {
            $ids[] = (int) $ev['id'];
        }

        return [
            'tipo' => $tipo,
            'blocos_ids' => array_values(array_unique(array_filter($ids))),
            'eventos' => $eventos,
        ];
    }

    /**
     * Tipos com o mesmo papel (semanal, bimestral, ENAC), não só o id da peça.
     *
     * @param array{id:int,nome:string} $tipo
     * @return list<int>
     */
    private function idsTiposDaMesmaPeca(array $tipo): array
    {
        $papel = $this->papelDoTipo($tipo['nome'] ?? '', null);
        $ids = [(int) $tipo['id']];
        if ($papel === '') {
            return $ids;
        }
        foreach ($this->listarTiposAvaliacao() as $t) {
            $id = (int) ($t['id'] ?? 0);
            if ($id <= 0 || in_array($id, $ids, true)) {
                continue;
            }
            if ($this->papelDoTipo((string) ($t['nome'] ?? ''), $t['chave_quadro'] ?? null) === $papel) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    private function papelDoTipo(string $nome, $chave): string
    {
        $ch = strtolower(trim((string) $chave));
        $txt = mb_strtolower(trim($nome));
        if ($ch === 'bimestral' || $ch === 'prova_bim' || str_contains($txt, 'bimestral')) {
            return 'bimestral';
        }
        if ($ch === 'semanal' || str_contains($txt, 'semanal')) {
            return 'semanal';
        }
        if ($ch === 'enac' || str_contains($txt, 'enac')) {
            return 'enac';
        }

        return '';
    }

    /**
     * @param mixed $tipoAvaliacaoIdOuNome
     * @return array{id:int,nome:string}|null
     */
    public function resolverTipoAvaliacao($tipoAvaliacaoIdOuNome): ?array
    {
        if (is_int($tipoAvaliacaoIdOuNome) || (is_string($tipoAvaliacaoIdOuNome) && ctype_digit($tipoAvaliacaoIdOuNome))) {
            $id = (int) $tipoAvaliacaoIdOuNome;
            foreach ($this->listarTiposAvaliacao() as $t) {
                if ((int) $t['id'] === $id) {
                    return ['id' => $id, 'nome' => $t['nome']];
                }
            }
            return null;
        }

        $needle = mb_strtolower(trim((string) $tipoAvaliacaoIdOuNome));
        if ($needle === '') {
            return null;
        }

        $exato = null;
        $parcial = null;
        foreach ($this->listarTiposAvaliacao() as $t) {
            $nome = mb_strtolower($t['nome']);
            if ($nome === $needle) {
                $exato = ['id' => (int) $t['id'], 'nome' => $t['nome']];
                break;
            }
            if ($parcial === null && (str_contains($nome, $needle) || str_contains($needle, $nome))) {
                $parcial = ['id' => (int) $t['id'], 'nome' => $t['nome']];
            }
        }
        return $exato ?? $parcial;
    }

    /**
     * Enriquece componentes: tipo → blocos_ids; valida enums básicos.
     *
     * @return array{ok:bool,erros:list<string>,rascunho:array}
     */
    public function validarEEnriquecerRascunho(array $rascunho): array
    {
        $erros = [];
        $componentes = $rascunho['componentes'] ?? [];
        if (!is_array($componentes) || $componentes === []) {
            $erros[] = 'Informe ao menos um componente (ex.: prova semanal, bimestral).';
        }

        $dataIni = $this->normalizarData($rascunho['default_data_inicio'] ?? null);
        $dataFim = $this->normalizarData($rascunho['default_data_fim'] ?? null);
        if ($dataIni !== null) {
            $rascunho['default_data_inicio'] = $dataIni;
        }
        if ($dataFim !== null) {
            $rascunho['default_data_fim'] = $dataFim;
        }

        $codigos = [];
        $novos = [];
        foreach ((array) $componentes as $idx => $comp) {
            if (!is_array($comp)) {
                $erros[] = "Componente #{$idx} inválido.";
                continue;
            }
            $codigo = $this->slugCodigo((string) ($comp['codigo'] ?? ''));
            if ($codigo === '') {
                $codigo = 'comp' . ($idx + 1);
            }
            if (isset($codigos[$codigo])) {
                $erros[] = "Código duplicado: {$codigo}";
            }
            $codigos[$codigo] = true;

            $source = (string) ($comp['source_type'] ?? 'provas_sistema');
            $sourcesOk = ['provas_sistema', 'jornadas', 'calculado', 'evento_boletim', 'faltas_evento', 'nenhuma'];
            if (!in_array($source, $sourcesOk, true)) {
                // legado manual → provas_sistema (nota via lançamento/evento)
                $source = $source === 'manual' ? 'provas_sistema' : 'provas_sistema';
            }

            $calc = (string) ($comp['calc_type'] ?? 'media');
            if (!in_array($calc, ['media', 'soma', 'maior', 'ultima'], true)) {
                $calc = 'media';
            }

            $config = is_array($comp['config'] ?? null) ? $comp['config'] : [];
            $groupLine = is_array($config['group_line'] ?? null) ? $config['group_line'] : [];
            $groupLineMode = (string) ($groupLine['mode'] ?? 'media');
            $config['group_line'] = [
                'enabled' => !empty($groupLine['enabled']),
                'key' => trim((string) ($groupLine['key'] ?? '')),
                'label' => trim((string) ($groupLine['label'] ?? '')),
                'mode' => in_array($groupLineMode, ['media', 'soma'], true)
                    ? $groupLineMode
                    : 'media',
                'divisor' => max(1, (int) ($groupLine['divisor'] ?? 1)),
                'materias_ids' => $this->normalizarIds($groupLine['materias_ids'] ?? []),
                'aplicar_em' => strtolower(trim((string) ($groupLine['aplicar_em'] ?? 'ambos'))) === 'boletim'
                    ? 'boletim'
                    : 'ambos',
                'arredondamento' => $this->normalizarArredondamentoGrupoLinha($groupLine['arredondamento'] ?? 'todos'),
            ];
            $modosGl = [];
            foreach ((array) ($groupLine['modos'] ?? []) as $pecaGl => $modoGl) {
                $pecaGl = strtolower(trim((string) $pecaGl));
                if ($pecaGl === '' || preg_match('/^[a-z][a-z0-9_]{0,40}$/', $pecaGl) !== 1) {
                    continue;
                }
                $modosGl[$pecaGl] = strtolower(trim((string) $modoGl)) === 'soma' ? 'soma' : 'media';
                if (count($modosGl) >= 20) {
                    break;
                }
            }
            if ($modosGl !== []) {
                $config['group_line']['modos'] = $modosGl;
            }
            $modoPadraoGl = strtolower(trim((string) ($groupLine['modo_padrao'] ?? '')));
            if ($modoPadraoGl === 'media' || $modoPadraoGl === 'soma') {
                $config['group_line']['modo_padrao'] = $modoPadraoGl;
            }
            $agIdGl = (int) ($groupLine['agrupamento_id'] ?? 0);
            if ($agIdGl > 0) {
                $config['group_line']['agrupamento_id'] = $agIdGl;
            }
            $layoutGroup = strtolower(trim((string) ($config['layout_group'] ?? $comp['layout_group'] ?? '')));
            $layoutType = strtolower(trim((string) ($config['layout_type'] ?? $comp['layout_type'] ?? '')));
            if (in_array($layoutGroup, BoletimQuadroLayoutHelper::gruposPermitidos(), true)) {
                $config['layout_group'] = $layoutGroup;
            } else {
                unset($config['layout_group']);
            }
            if (in_array($layoutType, BoletimQuadroLayoutHelper::tiposPermitidos(), true)) {
                $config['layout_type'] = $layoutType;
            } else {
                unset($config['layout_type']);
            }
            $semanaComp = (int) ($config['semana'] ?? $comp['semana'] ?? 0);
            if ($semanaComp >= 1 && $semanaComp <= 8) {
                $config['semana'] = $semanaComp;
            } else {
                unset($config['semana']);
                $semanaComp = 0;
            }
            $agregarNq = $this->normalizarCodigosAgregarNq($config['agregar_nq'] ?? $comp['agregar_nq'] ?? []);
            if ($agregarNq !== []) {
                $config['agregar_nq'] = $agregarNq;
            } else {
                unset($config['agregar_nq']);
            }

            $blocosIds = $this->normalizarIds($comp['blocos_ids'] ?? []);
            $tipoId = isset($comp['tipo_avaliacao_id']) ? (int) $comp['tipo_avaliacao_id'] : 0;
            $tipoNome = trim((string) ($comp['tipo_avaliacao_nome'] ?? $config['tipo_avaliacao_nome'] ?? ''));
            $blocosIdsManual = !empty($config['blocos_ids_manual']);
            if ($tipoId <= 0 && isset($config['tipo_avaliacao_id'])) {
                $tipoId = (int) $config['tipo_avaliacao_id'];
            }
            if ($blocosIds === [] && !$blocosIdsManual && ($tipoId > 0 || $tipoNome !== '')) {
                $bimsResolve = [];
                foreach ((array) ($config['prova_bimestres'] ?? []) as $b) {
                    $n = (int) $b;
                    if ($n >= 1 && $n <= 4 && !in_array($n, $bimsResolve, true)) {
                        $bimsResolve[] = $n;
                    }
                }
                $resolvido = $this->resolverBlocosPorTipo(
                    $tipoId > 0 ? $tipoId : $tipoNome,
                    $dataIni,
                    $dataFim,
                    100,
                    $semanaComp > 0 ? $semanaComp : null,
                    $bimsResolve
                );
                if ($resolvido['tipo'] !== null) {
                    $tipoId = (int) $resolvido['tipo']['id'];
                    $tipoNome = $resolvido['tipo']['nome'];
                    $blocosIds = $resolvido['blocos_ids'];
                    $config['tipo_avaliacao_id'] = $tipoId;
                    $config['tipo_avaliacao_nome'] = $tipoNome;
                }
            }

            if ($source === 'evento_boletim') {
                $slugEv = trim((string) ($config['regra_codigo'] ?? $comp['regra_codigo'] ?? ''));
                $config['regra_codigo'] = $slugEv;
                $config['componente_codigo'] = trim((string) ($config['componente_codigo'] ?? $comp['componente_codigo'] ?? ''));
                if ($slugEv === '') {
                    $erros[] = "Bloco \"{$codigo}\" precisa do código do evento de Notas (média final já criada).";
                } else {
                    $refEv = $this->obterRegraPorCodigo($slugEv);
                    if ($refEv === null) {
                        $erros[] = "Bloco \"{$codigo}\" aponta para evento inexistente ({$slugEv}).";
                    } else {
                        $finRascunho = strtolower(trim((string) ($rascunho['finalidade'] ?? 'oficial'))) === 'complementar'
                            ? 'complementar'
                            : 'oficial';
                        $finFonte = strtolower(trim((string) ($refEv['finalidade'] ?? 'oficial'))) === 'complementar'
                            ? 'complementar'
                            : 'oficial';
                        if ($finRascunho !== $finFonte) {
                            $tipoEsperado = $finRascunho === 'complementar' ? 'Notas extra' : 'Notas da série';
                            $erros[] = "Bloco \"{$codigo}\" aponta para um evento que não é {$tipoEsperado}. O boletim extra só puxa Notas extra, e o oficial só puxa Notas da série.";
                        }
                    }
                }
            }

            if ($source === 'faltas_evento') {
                $evFaltas = (int) ($config['faltas_evento_id'] ?? $comp['faltas_evento_id'] ?? 0);
                $config['faltas_evento_id'] = $evFaltas;
                if ($evFaltas <= 0) {
                    $erros[] = "Bloco \"{$codigo}\" precisa do evento de faltas.";
                } elseif ($this->obterFaltasEvento($evFaltas) === null) {
                    $erros[] = "Bloco \"{$codigo}\" aponta para evento de faltas inexistente.";
                }
            }

            if ($source === 'calculado') {
                $exp = trim((string) ($config['expressao'] ?? $comp['expressao'] ?? ''));
                $config['expressao'] = $exp;
                $modeFm = strtolower(trim((string) ($config['formula_mode'] ?? 'single')));
                $config['formula_mode'] = $modeFm === 'per_materia' ? 'per_materia' : 'single';
                if ($exp === '' && $agregarNq === []) {
                    $erros[] = "Bloco calculado \"{$codigo}\" precisa de config.expressao (ex.: (semanal + bimestral) / 2) ou config.agregar_nq (média por acertos/questões das semanas).";
                }
            }

            if ($source === 'jornadas') {
                $config['jornada_ids'] = $this->normalizarIds($config['jornada_ids'] ?? $comp['jornada_ids'] ?? []);
                $bimsCfg = [];
                foreach ((array) ($config['jornada_bimestres'] ?? []) as $b) {
                    $b = (int) $b;
                    if ($b >= 1 && $b <= 4) {
                        $bimsCfg[] = $b;
                    }
                }
                if ($bimsCfg !== []) {
                    $config['jornada_bimestres'] = array_values(array_unique($bimsCfg));
                    if ($config['jornada_ids'] === []) {
                        $config['jornada_ids'] = $this->resolverIdsJornadaPorBimestre(
                            $config['jornada_bimestres'],
                            (int) ($rascunho['ano_letivo'] ?? 0)
                        );
                        if ($config['jornada_ids'] === []) {
                            $erros[] = "Nenhuma jornada encontrada para o(s) bimestre(s) do bloco \"{$codigo}\".";
                        }
                    }
                } else {
                    unset($config['jornada_bimestres']);
                }
                $config['faixas_percentuais'] = $this->normalizarFaixasPercentuaisJornada(
                    $config['faixas_percentuais'] ?? []
                );
                if ($config['faixas_percentuais'] === []) {
                    unset($config['faixas_percentuais']);
                }
            }

            if ($source === 'provas_sistema') {
                $bimsProva = [];
                foreach ((array) ($config['prova_bimestres'] ?? []) as $b) {
                    $n = (int) $b;
                    if ($n >= 1 && $n <= 4) {
                        $bimsProva[] = $n;
                    }
                }
                if ($bimsProva !== []) {
                    $config['prova_bimestres'] = array_values(array_unique($bimsProva));
                } else {
                    unset($config['prova_bimestres']);
                }
            }

            $filtroTitulo = trim((string) ($comp['filtro_titulo'] ?? ''));
            // Se resolveu por tipo/blocos, não força filtro de título
            if ($blocosIds !== [] || $semanaComp > 0) {
                $filtroTitulo = '';
            } elseif ($filtroTitulo === '' && $tipoNome !== '') {
                // fallback frágil: palavra do tipo (ex.: "Semanal")
                $filtroTitulo = $this->extrairPalavraFiltro($tipoNome);
            }

            $novos[] = [
                'codigo' => $codigo,
                'nome' => trim((string) ($comp['nome'] ?? $codigo)) ?: $codigo,
                'source_type' => $source,
                'calc_type' => $calc,
                'peso' => isset($comp['peso']) ? (float) $comp['peso'] : 1.0,
                'filtro_titulo' => $filtroTitulo,
                'bloco_id' => $blocosIds[0] ?? null,
                'blocos_ids' => $blocosIds,
                'tipo_avaliacao_id' => $tipoId > 0 ? $tipoId : null,
                'tipo_avaliacao_nome' => $tipoNome !== '' ? $tipoNome : null,
                'materias_ids' => $this->normalizarIds($comp['materias_ids'] ?? []),
                'materia_unica' => !empty($comp['materia_unica']) ? 1 : 0,
                'usar_percentual' => !empty($comp['usar_percentual']) ? 1 : 0,
                'escala_max' => isset($comp['escala_max']) ? (float) $comp['escala_max'] : 10.0,
                'obrigatorio' => !empty($comp['obrigatorio']) ? 1 : 0,
                'config' => $config,
            ];
        }

        $rascunho['componentes'] = $novos;
        $rascunho = $this->garantirBlocoCalculadoMedia($rascunho);
        $novos = $rascunho['componentes'];
        $rascunho['turmas_ids'] = $this->normalizarIds($rascunho['turmas_ids'] ?? []);
        $rascunho['materias_ids'] = $this->normalizarIds($rascunho['materias_ids'] ?? []);
        $rascunho['series_ids'] = $this->normalizarIds($rascunho['series_ids'] ?? []);

        $formula = trim((string) ($rascunho['formula_final'] ?? ''));
        $rascunho['formula_final'] = $formula;
        $rascunho['modo'] = (($rascunho['modo'] ?? '') === 'editar') ? 'editar' : 'criar';
        if (($rascunho['modo'] ?? '') === 'criar') {
            $rascunho['regra_id'] = null;
        } else {
            $rascunho['regra_id'] = isset($rascunho['regra_id']) ? (int) $rascunho['regra_id'] : null;
        }

        $exibir = (string) ($rascunho['exibir_em'] ?? 'boletim');
        $rascunho['exibir_em'] = in_array($exibir, ['notas', 'boletim'], true) ? $exibir : 'boletim';
        $finalidade = strtolower(trim((string) ($rascunho['finalidade'] ?? 'oficial')));
        $rascunho['finalidade'] = $finalidade === 'complementar' ? 'complementar' : 'oficial';
        $rmRasc = strtolower(trim((string) ($rascunho['round_mode'] ?? 'none')));
        $rascunho['round_mode'] = in_array($rmRasc, ['none', 'half', 'places'], true) ? $rmRasc : 'none';

        return [
            'ok' => $erros === [],
            'erros' => $erros,
            'rascunho' => $rascunho,
        ];
    }

    /**
     * Se a média final está só em formula_final e o usuário espera um 3º bloco,
     * materializa um componente source_type=calculado (visível em "Blocos da regra").
     */
    private function garantirBlocoCalculadoMedia(array $rascunho): array
    {
        $comps = is_array($rascunho['componentes'] ?? null) ? $rascunho['componentes'] : [];
        $temCalculado = false;
        foreach ($comps as $c) {
            if (($c['source_type'] ?? '') === 'calculado') {
                $temCalculado = true;
                break;
            }
        }
        if ($temCalculado) {
            return $rascunho;
        }

        $formula = trim((string) ($rascunho['formula_final'] ?? ''));
        if ($formula === '') {
            return $rascunho;
        }

        // Se a fórmula é só o código de um bloco já existente, não cria coluna calculada extra.
        foreach ($comps as $c) {
            if (!is_array($c)) {
                continue;
            }
            $cod = trim((string) ($c['codigo'] ?? ''));
            if ($cod !== '' && strcasecmp($cod, $formula) === 0) {
                return $rascunho;
            }
        }

        // Expressão sem operadores: provavelmente referência simples, não "bloco de média".
        if (!preg_match('/[+\-*\/()]|max\s*\(|min\s*\(/i', $formula)) {
            return $rascunho;
        }

        $codigoMedia = 'media_final';
        foreach ($comps as $c) {
            if (($c['codigo'] ?? '') === $codigoMedia) {
                $codigoMedia = 'media_bimestre';
                break;
            }
        }

        $comps[] = [
            'codigo' => $codigoMedia,
            'nome' => 'Média',
            'source_type' => 'calculado',
            'calc_type' => 'media',
            'peso' => 1.0,
            'filtro_titulo' => '',
            'bloco_id' => null,
            'blocos_ids' => [],
            'materias_ids' => [],
            'usar_percentual' => 0,
            'escala_max' => 10.0,
            'obrigatorio' => 0,
            'config' => [
                'expressao' => $formula,
                'formula_mode' => 'single',
                'group_line' => [
                    'enabled' => false,
                    'key' => '',
                    'label' => '',
                    'mode' => 'media',
                    'divisor' => 1,
                    'materias_ids' => [],
                    'arredondamento' => 'todos',
                ],
            ],
        ];
        $rascunho['componentes'] = $comps;
        $rascunho['formula_final'] = $codigoMedia;

        return $rascunho;
    }

    /**
     * Formato portável para copiar/colar entre chats (RECEITA_BOLETIM v1).
     */
    public function formatarReceitaTexto(array $estadoOuRascunho): string
    {
        $e = $estadoOuRascunho;
        $lines = [];
        $lines[] = '# RECEITA_BOLETIM v1';
        $lines[] = '# Cole isto em outro Assistente de Boletim (mesma escola) para montar igual. Edite o que quiser antes de colar.';
        $lines[] = '# IDs (turmas, matérias, blocos) são desta escola — em outra escola resolva de novo pelos nomes/tipos.';
        $lines[] = 'nome: ' . $this->escaparReceitaValor($e['nome'] ?? '');
        $lines[] = 'codigo: ' . $this->escaparReceitaValor($e['codigo'] ?? '');
        $lines[] = 'descricao_curta: ' . $this->escaparReceitaValor($e['descricao_curta'] ?? '');
        $lines[] = 'ano_letivo: ' . (isset($e['ano_letivo']) && $e['ano_letivo'] !== '' && $e['ano_letivo'] !== null ? (int) $e['ano_letivo'] : '');
        $lines[] = 'bimestre: ' . (isset($e['bimestre']) && $e['bimestre'] !== '' && $e['bimestre'] !== null ? (int) $e['bimestre'] : '');
        $lines[] = 'exibir_em: ' . $this->escaparReceitaValor($e['exibir_em'] ?? 'boletim');
        $lines[] = 'finalidade: ' . $this->escaparReceitaValor($e['finalidade'] ?? 'oficial');
        $lines[] = 'turmas_ids: ' . $this->formatarListaIdsReceita($e['turmas_ids'] ?? []);
        $lines[] = 'materias_ids: ' . $this->formatarListaIdsReceita($e['materias_ids'] ?? []);
        $lines[] = 'series_ids: ' . $this->formatarListaIdsReceita($e['series_ids'] ?? []);
        $lines[] = 'round_mode: ' . $this->escaparReceitaValor($e['round_mode'] ?? 'none');
        $lines[] = 'nota_minima_aprovacao: ' . (isset($e['nota_minima_aprovacao']) ? (string) $e['nota_minima_aprovacao'] : '');
        $lines[] = 'formula_final: ' . $this->escaparReceitaValor($e['formula_final'] ?? '');
        $lines[] = 'default_data_inicio: ' . $this->escaparReceitaValor($e['default_data_inicio'] ?? '');
        $lines[] = 'default_data_fim: ' . $this->escaparReceitaValor($e['default_data_fim'] ?? '');
        $lines[] = '';

        $comps = is_array($e['componentes'] ?? null) ? $e['componentes'] : [];
        foreach ($comps as $c) {
            if (!is_array($c)) {
                continue;
            }
            $cfg = is_array($c['config'] ?? null) ? $c['config'] : [];
            $lines[] = '[[componente]]';
            $lines[] = 'nome: ' . $this->escaparReceitaValor($c['nome'] ?? '');
            $lines[] = 'codigo: ' . $this->escaparReceitaValor($c['codigo'] ?? '');
            $lines[] = 'source_type: ' . $this->escaparReceitaValor($c['source_type'] ?? 'provas_sistema');
            $lines[] = 'calc_type: ' . $this->escaparReceitaValor($c['calc_type'] ?? 'media');
            $lines[] = 'peso: ' . (isset($c['peso']) ? (string) $c['peso'] : '1');
            $lines[] = 'filtro_titulo: ' . $this->escaparReceitaValor($c['filtro_titulo'] ?? '');
            $lines[] = 'blocos_ids: ' . $this->formatarListaIdsReceita($c['blocos_ids'] ?? []);
            $lines[] = 'materias_ids: ' . $this->formatarListaIdsReceita($c['materias_ids'] ?? []);
            $lines[] = 'materia_unica: ' . (!empty($c['materia_unica']) ? '1' : '0');
            $lines[] = 'usar_percentual: ' . (!empty($c['usar_percentual']) ? '1' : '0');
            $lines[] = 'escala_max: ' . (isset($c['escala_max']) ? (string) $c['escala_max'] : '10');
            $lines[] = 'obrigatorio: ' . (!empty($c['obrigatorio']) ? '1' : '0');
            $tipoId = 0;
            if (!empty($c['tipo_avaliacao_id'])) {
                $tipoId = (int) $c['tipo_avaliacao_id'];
            } elseif (!empty($cfg['tipo_avaliacao_id'])) {
                $tipoId = (int) $cfg['tipo_avaliacao_id'];
            }
            $lines[] = 'tipo_avaliacao_id: ' . ($tipoId > 0 ? $tipoId : '');
            $lines[] = 'tipo_avaliacao_nome: ' . $this->escaparReceitaValor($c['tipo_avaliacao_nome'] ?? $cfg['tipo_avaliacao_nome'] ?? '');
            $semanaRec = (int) ($cfg['semana'] ?? $c['semana'] ?? 0);
            if ($semanaRec >= 1 && $semanaRec <= 8) {
                $lines[] = 'semana: ' . $semanaRec;
            }
            $lgRec = trim((string) ($cfg['layout_group'] ?? $c['layout_group'] ?? ''));
            $ltRec = trim((string) ($cfg['layout_type'] ?? $c['layout_type'] ?? ''));
            if ($lgRec !== '') {
                $lines[] = 'layout_group: ' . $this->escaparReceitaValor($lgRec);
            }
            if ($ltRec !== '') {
                $lines[] = 'layout_type: ' . $this->escaparReceitaValor($ltRec);
            }
            $agRec = $this->normalizarCodigosAgregarNq($cfg['agregar_nq'] ?? []);
            if ($agRec !== []) {
                $lines[] = 'agregar_nq: [' . implode(', ', $agRec) . ']';
            }
            $regraCodRec = trim((string) ($cfg['regra_codigo'] ?? $c['regra_codigo'] ?? ''));
            if ($regraCodRec !== '') {
                $lines[] = 'regra_codigo: ' . $this->escaparReceitaValor($regraCodRec);
            }
            $compCodRec = trim((string) ($cfg['componente_codigo'] ?? $c['componente_codigo'] ?? ''));
            if ($compCodRec !== '') {
                $lines[] = 'componente_codigo: ' . $this->escaparReceitaValor($compCodRec);
            }
            $faltasIdRec = (int) ($cfg['faltas_evento_id'] ?? $c['faltas_evento_id'] ?? 0);
            if ($faltasIdRec > 0) {
                $lines[] = 'faltas_evento_id: ' . $faltasIdRec;
            }
            $lines[] = 'expressao: ' . $this->escaparReceitaValor($cfg['expressao'] ?? $c['expressao'] ?? '');
            $lines[] = 'formula_mode: ' . $this->escaparReceitaValor($cfg['formula_mode'] ?? 'single');
            if (!empty($cfg['jornada_ids']) && is_array($cfg['jornada_ids'])) {
                $lines[] = 'jornada_ids: ' . $this->formatarListaIdsReceita($cfg['jornada_ids']);
            }
            if (!empty($cfg['group_line']['enabled'])) {
                $gl = $cfg['group_line'];
                $lines[] = 'group_line_enabled: 1';
                $lines[] = 'group_line_key: ' . $this->escaparReceitaValor($gl['key'] ?? '');
                $lines[] = 'group_line_label: ' . $this->escaparReceitaValor($gl['label'] ?? '');
                $lines[] = 'group_line_mode: ' . $this->escaparReceitaValor($gl['mode'] ?? 'media');
                $lines[] = 'group_line_materias_ids: ' . $this->formatarListaIdsReceita($gl['materias_ids'] ?? []);
                $lines[] = 'group_line_aplicar_em: ' . $this->escaparReceitaValor($gl['aplicar_em'] ?? 'ambos');
                $lines[] = 'group_line_arredondamento: ' . $this->escaparReceitaValor(
                    $this->normalizarArredondamentoGrupoLinha($gl['arredondamento'] ?? 'todos')
                );
                $agIdRec = (int) ($gl['agrupamento_id'] ?? 0);
                if ($agIdRec > 0) {
                    $lines[] = 'group_line_agrupamento_id: ' . $agIdRec;
                }
            }
            $lines[] = '';
        }

        return rtrim(implode("\n", $lines)) . "\n";
    }

    /**
     * @return array{ok:bool,rascunho?:array,aviso?:string}|null null = não é receita
     */
    public function tentarParseReceita(string $texto): ?array
    {
        $texto = trim($texto);
        if ($texto === '') {
            return null;
        }

        $ehReceitaV1 = (bool) preg_match('/#\s*RECEITA_BOLETIM\b/i', $texto)
            || (bool) preg_match('/\[\[componente\]\]/i', $texto);
        $ehMarkdownEstruturado = (bool) preg_match('/^\s*-\s*Nome\s*:/im', $texto)
            && (bool) preg_match('/Componentes\s*:/i', $texto);

        if (!$ehReceitaV1 && !$ehMarkdownEstruturado) {
            return null;
        }

        if ($ehReceitaV1) {
            return $this->parseReceitaV1($texto);
        }

        return $this->parseReceitaMarkdownSolta($texto);
    }

    /**
     * @return array{ok:bool,rascunho?:array,aviso?:string}
     */
    private function parseReceitaV1(string $texto): array
    {
        $blocos = preg_split('/\n(?=\[\[componente\]\])/i', $texto) ?: [$texto];
        $cabecalho = array_shift($blocos);
        $meta = $this->parseLinhasChaveValor((string) $cabecalho);

        $componentes = [];
        foreach ($blocos as $bloco) {
            $kv = $this->parseLinhasChaveValor($bloco);
            if (($kv['codigo'] ?? '') === '' && ($kv['nome'] ?? '') === '') {
                continue;
            }
            $config = [
                'expressao' => trim((string) ($kv['expressao'] ?? '')),
                'formula_mode' => trim((string) ($kv['formula_mode'] ?? 'single')) ?: 'single',
            ];
            if (isset($kv['tipo_avaliacao_id']) && (int) $kv['tipo_avaliacao_id'] > 0) {
                $config['tipo_avaliacao_id'] = (int) $kv['tipo_avaliacao_id'];
            }
            if (!empty($kv['tipo_avaliacao_nome'])) {
                $config['tipo_avaliacao_nome'] = trim((string) $kv['tipo_avaliacao_nome']);
            }
            $semanaKv = (int) ($kv['semana'] ?? 0);
            if ($semanaKv >= 1 && $semanaKv <= 8) {
                $config['semana'] = $semanaKv;
            }
            $lgKv = strtolower(trim((string) ($kv['layout_group'] ?? '')));
            $ltKv = strtolower(trim((string) ($kv['layout_type'] ?? '')));
            if (in_array($lgKv, BoletimQuadroLayoutHelper::gruposPermitidos(), true)) {
                $config['layout_group'] = $lgKv;
            }
            if (in_array($ltKv, BoletimQuadroLayoutHelper::tiposPermitidos(), true)) {
                $config['layout_type'] = $ltKv;
            }
            $agKv = $this->normalizarCodigosAgregarNq($kv['agregar_nq'] ?? []);
            if ($agKv !== []) {
                $config['agregar_nq'] = $agKv;
            }
            $regraCodKv = trim((string) ($kv['regra_codigo'] ?? ''));
            if ($regraCodKv !== '') {
                $config['regra_codigo'] = $regraCodKv;
            }
            $compCodKv = trim((string) ($kv['componente_codigo'] ?? ''));
            if ($compCodKv !== '') {
                $config['componente_codigo'] = $compCodKv;
            }
            $faltasIdKv = (int) ($kv['faltas_evento_id'] ?? 0);
            if ($faltasIdKv > 0) {
                $config['faltas_evento_id'] = $faltasIdKv;
            }
            if (!empty($kv['jornada_ids'])) {
                $config['jornada_ids'] = $this->parseListaIdsReceita($kv['jornada_ids']);
            }
            if (!empty($kv['group_line_enabled'])) {
                $config['group_line'] = [
                    'enabled' => true,
                    'key' => trim((string) ($kv['group_line_key'] ?? '')),
                    'label' => trim((string) ($kv['group_line_label'] ?? '')),
                    'mode' => trim((string) ($kv['group_line_mode'] ?? 'media')) ?: 'media',
                    'divisor' => 1,
                    'materias_ids' => $this->parseListaIdsReceita($kv['group_line_materias_ids'] ?? '[]'),
                    'aplicar_em' => strtolower(trim((string) ($kv['group_line_aplicar_em'] ?? 'ambos'))) === 'boletim'
                        ? 'boletim'
                        : 'ambos',
                    'arredondamento' => $this->normalizarArredondamentoGrupoLinha(
                        $kv['group_line_arredondamento'] ?? 'todos'
                    ),
                ];
                $agIdKv = (int) ($kv['group_line_agrupamento_id'] ?? 0);
                if ($agIdKv > 0) {
                    $config['group_line']['agrupamento_id'] = $agIdKv;
                }
            }
            $componentes[] = [
                'nome' => trim((string) ($kv['nome'] ?? '')),
                'codigo' => trim((string) ($kv['codigo'] ?? '')),
                'source_type' => trim((string) ($kv['source_type'] ?? 'provas_sistema')),
                'calc_type' => trim((string) ($kv['calc_type'] ?? 'media')),
                'peso' => isset($kv['peso']) ? (float) $kv['peso'] : 1.0,
                'filtro_titulo' => trim((string) ($kv['filtro_titulo'] ?? '')),
                'blocos_ids' => $this->parseListaIdsReceita($kv['blocos_ids'] ?? '[]'),
                'materias_ids' => $this->parseListaIdsReceita($kv['materias_ids'] ?? '[]'),
                'materia_unica' => !empty($kv['materia_unica']) ? 1 : 0,
                'usar_percentual' => !empty($kv['usar_percentual']) ? 1 : 0,
                'escala_max' => isset($kv['escala_max']) ? (float) $kv['escala_max'] : 10.0,
                'obrigatorio' => !empty($kv['obrigatorio']) ? 1 : 0,
                'tipo_avaliacao_id' => isset($kv['tipo_avaliacao_id']) ? (int) $kv['tipo_avaliacao_id'] : null,
                'tipo_avaliacao_nome' => trim((string) ($kv['tipo_avaliacao_nome'] ?? '')),
                'config' => $config,
            ];
        }

        $rascunho = [
            'modo' => 'criar',
            'nome' => trim((string) ($meta['nome'] ?? 'Evento importado')),
            'codigo' => trim((string) ($meta['codigo'] ?? '')),
            'descricao_curta' => trim((string) ($meta['descricao_curta'] ?? '')),
            'ano_letivo' => isset($meta['ano_letivo']) && $meta['ano_letivo'] !== '' ? (int) $meta['ano_letivo'] : null,
            'bimestre' => isset($meta['bimestre']) && $meta['bimestre'] !== '' ? (int) $meta['bimestre'] : null,
            'exibir_em' => trim((string) ($meta['exibir_em'] ?? 'boletim')) ?: 'boletim',
            'finalidade' => strtolower(trim((string) ($meta['finalidade'] ?? 'oficial'))) === 'complementar'
                ? 'complementar'
                : 'oficial',
            'turmas_ids' => $this->parseListaIdsReceita($meta['turmas_ids'] ?? '[]'),
            'materias_ids' => $this->parseListaIdsReceita($meta['materias_ids'] ?? '[]'),
            'series_ids' => $this->parseListaIdsReceita($meta['series_ids'] ?? '[]'),
            'round_mode' => trim((string) ($meta['round_mode'] ?? 'none')) ?: 'none',
            'nota_minima_aprovacao' => isset($meta['nota_minima_aprovacao']) && $meta['nota_minima_aprovacao'] !== ''
                ? (float) $meta['nota_minima_aprovacao']
                : null,
            'formula_final' => trim((string) ($meta['formula_final'] ?? '')),
            'default_data_inicio' => trim((string) ($meta['default_data_inicio'] ?? '')),
            'default_data_fim' => trim((string) ($meta['default_data_fim'] ?? '')),
            'componentes' => $componentes,
        ];

        $validado = $this->validarEEnriquecerRascunho($rascunho);
        $avisoParts = [];
        if (!empty($validado['erros']) && is_array($validado['erros'])) {
            $avisoParts[] = implode(' ', $validado['erros']);
        }
        foreach ($validado['rascunho']['componentes'] as $c) {
            if (($c['source_type'] ?? '') === 'calculado' && trim((string) ($c['config']['expressao'] ?? '')) === '') {
                $avisoParts[] = 'Há bloco(s) calculado(s) sem expressao. Complete a fórmula (ex.: (c1 + c2) / 2).';
                break;
            }
        }

        return [
            'ok' => $validado['rascunho']['componentes'] !== [],
            'rascunho' => $validado['rascunho'],
            'aviso' => implode(' ', array_filter($avisoParts)),
        ];
    }

    /**
     * @return array{ok:bool,rascunho?:array,aviso?:string}
     */
    private function parseReceitaMarkdownSolta(string $texto): array
    {
        $meta = [];
        if (preg_match('/-\s*Nome\s*:\s*(.+)$/mi', $texto, $m)) {
            $meta['nome'] = trim($m[1]);
        }
        if (preg_match('/-\s*C[oó]digo\s*:\s*(.+)$/mi', $texto, $m)) {
            $meta['codigo'] = trim($m[1]);
        }
        if (preg_match('/-\s*Ano Letivo\s*:\s*(\d+)/mi', $texto, $m)) {
            $meta['ano_letivo'] = (int) $m[1];
        }
        if (preg_match('/-\s*Bimestre\s*:\s*(\d+)/mi', $texto, $m)) {
            $meta['bimestre'] = (int) $m[1];
        }
        if (preg_match('/-\s*Exibir em\s*:\s*(\w+)/mi', $texto, $m)) {
            $meta['exibir_em'] = strtolower(trim($m[1]));
        }
        if (preg_match('/-\s*Finalidade\s*:\s*(\w+)/mi', $texto, $m)) {
            $meta['finalidade'] = strtolower(trim($m[1]));
        }
        if (preg_match('/-\s*Turmas IDs\s*:\s*(\[[^\]]*\])/mi', $texto, $m)) {
            $meta['turmas_ids'] = $m[1];
        }
        if (preg_match('/-\s*Mat[eé]rias IDs\s*:\s*(\[[^\]]*\])/mi', $texto, $m)) {
            $meta['materias_ids'] = $m[1];
        }
        if (preg_match('/-\s*S[eé]ries IDs\s*:\s*(\[[^\]]*\])/mi', $texto, $m)) {
            $meta['series_ids'] = $m[1];
        }
        if (preg_match('/-\s*Modo de Arredondamento\s*:\s*(\w+)/mi', $texto, $m)) {
            $meta['round_mode'] = strtolower(trim($m[1]));
        }
        if (preg_match('/-\s*Nota M[ií]nima[^\n:]*:\s*([0-9.,]+)/mi', $texto, $m)) {
            $meta['nota_minima_aprovacao'] = str_replace(',', '.', $m[1]);
        }

        $componentes = [];
        if (preg_match_all(
            '/\d+\.\s*\*\*([^*]+)\*\*\s*((?:.|\n)*?)(?=\n\s*\d+\.\s*\*\*|\z)/u',
            $texto,
            $matches,
            PREG_SET_ORDER
        )) {
            foreach ($matches as $i => $match) {
                $bloco = $match[0];
                $nome = trim($match[1]);
                $codigo = 'c' . ($i + 1);
                if (preg_match('/C[oó]digo\s*:\s*([^\s\n]+)/ui', $bloco, $cm)) {
                    $codigo = trim($cm[1]);
                }
                $source = 'provas_sistema';
                if (preg_match('/Tipo de Avalia[cç][aã]o\s*:\s*([^\s\n]+)/ui', $bloco, $sm)) {
                    $source = strtolower(trim($sm[1]));
                }
                $calc = 'media';
                if (preg_match('/Tipo de C[aá]lculo\s*:\s*([^\s\n]+)/ui', $bloco, $cam)) {
                    $calc = strtolower(trim($cam[1]));
                }
                $blocosIds = [];
                if (preg_match('/Blocos IDs\s*:\s*(\[[^\]]*\])/ui', $bloco, $bm)) {
                    $blocosIds = $this->parseListaIdsReceita($bm[1]);
                }
                $mats = [];
                if (preg_match('/Mat[eé]rias IDs\s*:\s*(\[[^\]]*\])/ui', $bloco, $mm)) {
                    $mats = $this->parseListaIdsReceita($mm[1]);
                }
                $expressao = '';
                if (preg_match('/[Ee]xpress[aã]o\s*:\s*(.+)$/mui', $bloco, $em)) {
                    $expressao = trim($em[1]);
                }
                $componentes[] = [
                    'nome' => $nome,
                    'codigo' => $codigo,
                    'source_type' => $source,
                    'calc_type' => $calc,
                    'blocos_ids' => $blocosIds,
                    'materias_ids' => $mats,
                    'usar_percentual' => $source === 'provas_sistema' ? 1 : 0,
                    'config' => [
                        'expressao' => $expressao,
                        'formula_mode' => 'single',
                    ],
                ];
            }
        }

        $rascunho = [
            'modo' => 'criar',
            'nome' => $meta['nome'] ?? 'Evento importado',
            'codigo' => $meta['codigo'] ?? '',
            'ano_letivo' => $meta['ano_letivo'] ?? null,
            'bimestre' => $meta['bimestre'] ?? null,
            'exibir_em' => $meta['exibir_em'] ?? 'boletim',
            'finalidade' => $meta['finalidade'] ?? 'oficial',
            'turmas_ids' => $this->parseListaIdsReceita($meta['turmas_ids'] ?? '[]'),
            'materias_ids' => $this->parseListaIdsReceita($meta['materias_ids'] ?? '[]'),
            'series_ids' => $this->parseListaIdsReceita($meta['series_ids'] ?? '[]'),
            'round_mode' => $meta['round_mode'] ?? 'none',
            'nota_minima_aprovacao' => isset($meta['nota_minima_aprovacao']) ? (float) $meta['nota_minima_aprovacao'] : null,
            'formula_final' => '',
            'componentes' => $componentes,
        ];

        $validado = $this->validarEEnriquecerRascunho($rascunho);
        $faltam = [];
        foreach ($validado['rascunho']['componentes'] as $c) {
            if (($c['source_type'] ?? '') === 'calculado' && trim((string) ($c['config']['expressao'] ?? '')) === '') {
                $faltam[] = (string) ($c['codigo'] ?? $c['nome'] ?? 'calculado');
            }
        }
        $avisoParts = [];
        if (!empty($validado['erros']) && is_array($validado['erros'])) {
            $avisoParts[] = implode(' ', $validado['erros']);
        }
        $avisoParts[] = $faltam !== []
            ? 'Receita parcialmente importada. Falta expressao nos calculados: ' . implode(', ', $faltam)
                . '. Ex.: Média Parcial → expressao: (c1 + c2) / 2. Use "Copiar receita" para o formato completo.'
            : 'Receita markdown importada. Prefira o botão "Copiar receita" da próxima vez.';

        return [
            'ok' => $validado['rascunho']['componentes'] !== [],
            'rascunho' => $validado['rascunho'],
            'aviso' => implode(' ', array_filter($avisoParts)),
        ];
    }

    /** @return array<string,string> */
    private function parseLinhasChaveValor(string $texto): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $texto) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, '[[')) {
                continue;
            }
            if (!preg_match('/^([a-zA-Z0-9_]+)\s*:\s*(.*)$/', $line, $m)) {
                continue;
            }
            $out[$m[1]] = trim($m[2]);
        }
        return $out;
    }

    private function formatarListaIdsReceita($raw): string
    {
        $ids = $this->normalizarIds(is_array($raw) ? $raw : $this->parseListaIdsReceita((string) $raw));
        return '[' . implode(', ', $ids) . ']';
    }

    /** @return list<int> */
    private function parseListaIdsReceita($raw): array
    {
        if (is_array($raw)) {
            return $this->normalizarIds($raw);
        }
        $s = trim((string) $raw);
        if ($s === '' || $s === '[]') {
            return [];
        }
        if (isset($s[0]) && $s[0] === '[') {
            $dec = json_decode($s, true);
            return is_array($dec) ? $this->normalizarIds($dec) : [];
        }
        return $this->normalizarIds(preg_split('/[,\s]+/', $s) ?: []);
    }

    private function escaparReceitaValor($v): string
    {
        $s = trim((string) $v);
        return str_replace(["\n", "\r"], ' ', $s);
    }

    /**
     * Catálogo compacto para o system prompt (evita estourar tokens).
     */
    public function montarContextoCatalogo(): array
    {
        $tipos = [];
        $turmas = [];
        $materias = [];
        $regras = [];
        $eventos = [];
        $quadro = [
            'semanas_com_evento' => [],
            'tipos_por_chave' => [],
            'grupos_materias' => ['A' => [], 'B' => []],
            'dica' => '',
        ];
        try {
            $tipos = $this->listarTiposAvaliacao();
        } catch (\Throwable $e) {
            error_log('BoletimAssistenteFerramentas catalogo tipos: ' . $e->getMessage());
        }
        try {
            $turmas = array_slice($this->listarTurmas(200), 0, 80);
        } catch (\Throwable $e) {
            error_log('BoletimAssistenteFerramentas catalogo turmas: ' . $e->getMessage());
        }
        try {
            $materias = array_slice($this->listarMaterias(500), 0, 300);
        } catch (\Throwable $e) {
            error_log('BoletimAssistenteFerramentas catalogo materias: ' . $e->getMessage());
        }
        try {
            $regras = array_slice($this->listarRegras(50), 0, 40);
        } catch (\Throwable $e) {
            error_log('BoletimAssistenteFerramentas catalogo regras: ' . $e->getMessage());
        }
        try {
            $eventos = array_slice($this->listarEventosProva(null, 40), 0, 40);
        } catch (\Throwable $e) {
            error_log('BoletimAssistenteFerramentas catalogo eventos: ' . $e->getMessage());
        }
        try {
            $quadro = $this->montarContextoQuadroSemanal();
        } catch (\Throwable $e) {
            error_log('BoletimAssistenteFerramentas catalogo quadro: ' . $e->getMessage());
        }
        $jornadasCat = [];
        try {
            foreach (array_slice($this->listarJornadas(80), 0, 80) as $j) {
                $jornadasCat[] = [
                    'id' => (int) ($j['id'] ?? 0),
                    'nome' => (string) ($j['nome'] ?? ''),
                    'bimestre' => isset($j['bimestre']) ? (int) $j['bimestre'] : null,
                    'ano_letivo' => isset($j['ano_letivo']) ? (int) $j['ano_letivo'] : null,
                ];
            }
        } catch (\Throwable $e) {
            error_log('BoletimAssistenteFerramentas catalogo jornadas: ' . $e->getMessage());
        }

        $faltasEventos = [];
        try {
            foreach ($this->listarFaltasEventos(80) as $fe) {
                $faltasEventos[] = [
                    'id' => (int) ($fe['id'] ?? 0),
                    'nome' => (string) ($fe['nome'] ?? ''),
                    'bimestre' => isset($fe['bimestre']) ? (int) $fe['bimestre'] : null,
                    'ano_letivo' => isset($fe['ano_letivo']) ? (int) $fe['ano_letivo'] : null,
                ];
            }
        } catch (\Throwable $e) {
            error_log('BoletimAssistenteFerramentas catalogo faltas: ' . $e->getMessage());
        }

        return [
            'tipos_avaliacao' => $tipos,
            'turmas' => $turmas,
            'materias' => $materias,
            'regras_existentes' => $regras,
            'eventos_prova_recentes' => $eventos,
            'quadro_semanal' => $quadro,
            'jornadas' => $jornadasCat,
            'faltas_eventos' => $faltasEventos,
        ];
    }

    private function normalizarRegraParaAssistente(array $regra): array
    {
        $componentes = [];
        foreach ((array) ($regra['componentes'] ?? []) as $c) {
            $blocos = [];
            if (!empty($c['blocos_ids'])) {
                $blocos = $this->normalizarIds(is_array($c['blocos_ids']) ? $c['blocos_ids'] : explode(',', (string) $c['blocos_ids']));
            } elseif (!empty($c['bloco_id'])) {
                $blocos = [(int) $c['bloco_id']];
            }
            $config = [];
            if (!empty($c['config_json'])) {
                $dec = json_decode((string) $c['config_json'], true);
                if (is_array($dec)) {
                    $config = $dec;
                }
            }
            $componentes[] = [
                'codigo' => (string) ($c['codigo'] ?? ''),
                'nome' => (string) ($c['nome'] ?? ''),
                'source_type' => (string) ($c['source_type'] ?? 'provas_sistema'),
                'calc_type' => (string) ($c['calc_type'] ?? 'media'),
                'filtro_titulo' => (string) ($c['filtro_titulo'] ?? ''),
                'blocos_ids' => $blocos,
                'materias_ids' => $this->decodeIdsJson($c['materias_ids'] ?? null),
                'materia_unica' => !empty($c['materia_unica']) ? 1 : 0,
                'materia_unica_modo' => strtolower(trim((string) ($c['materia_unica_modo'] ?? 'soma'))) === 'media' ? 'media' : 'soma',
                'usar_percentual' => !empty($c['usar_percentual']) ? 1 : 0,
                'escala_max' => isset($c['escala_max']) ? (float) $c['escala_max'] : 10.0,
                'obrigatorio' => !empty($c['obrigatorio']) ? 1 : 0,
                'config' => $config,
                'tipo_avaliacao_id' => isset($config['tipo_avaliacao_id']) ? (int) $config['tipo_avaliacao_id'] : null,
                'tipo_avaliacao_nome' => isset($config['tipo_avaliacao_nome']) ? (string) $config['tipo_avaliacao_nome'] : null,
            ];
        }

        return [
            'id' => (int) ($regra['id'] ?? 0),
            'nome' => (string) ($regra['nome'] ?? ''),
            'codigo' => (string) ($regra['codigo'] ?? ''),
            'formula_final' => (string) ($regra['formula_final'] ?? ''),
            'exibir_em' => (string) ($regra['exibir_em'] ?? 'boletim'),
            'finalidade' => strtolower(trim((string) ($regra['finalidade'] ?? 'oficial'))) === 'complementar'
                ? 'complementar'
                : 'oficial',
            'boletim_id' => isset($regra['boletim_id']) ? (int) $regra['boletim_id'] : 0,
            'grupo_regras_notas_id' => $this->grupoRegrasNotasIdDaRegra($regra),
            'ano_letivo' => isset($regra['ano_letivo']) ? (int) $regra['ano_letivo'] : null,
            'bimestre' => isset($regra['bimestre']) ? (int) $regra['bimestre'] : null,
            'default_data_inicio' => (string) ($regra['default_data_inicio'] ?? ''),
            'default_data_fim' => (string) ($regra['default_data_fim'] ?? ''),
            'turmas_ids' => $this->decodeIdsJson($regra['turmas_ids'] ?? null),
            'materias_ids' => $this->decodeIdsJson($regra['materias_ids'] ?? null),
            'series_ids' => $this->decodeIdsJson($regra['series_ids'] ?? null),
            'round_mode' => (string) ($regra['round_mode'] ?? 'none'),
            'decimal_places' => \App\Modulos\RegrasAcademicas\Services\EscalaNota::casasDecimais($regra['decimal_places'] ?? 2),
            'nota_minima_aprovacao' => isset($regra['nota_minima_aprovacao']) ? (float) $regra['nota_minima_aprovacao'] : null,
            // Sem extras_json o assistente perde REC/PF/eventos_avaliativos_ids ao reabrir.
            'extras_json' => is_string($regra['extras_json'] ?? null)
                ? (string) $regra['extras_json']
                : (is_array($regra['extras_json'] ?? null)
                    ? (string) json_encode($regra['extras_json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : (is_array($regra['extras'] ?? null)
                        ? (string) json_encode($regra['extras'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        : null)),
            'componentes' => $componentes,
        ];
    }

    /**
     * @param array<string,mixed> $regra
     */
    private function grupoRegrasNotasIdDaRegra(array $regra): int
    {
        $direto = (int) ($regra['grupo_regras_notas_id'] ?? $regra['quadro_notas_id'] ?? 0);
        if ($direto > 0) {
            return $direto;
        }
        $raw = $regra['extras_json'] ?? $regra['extras'] ?? null;
        if (is_array($raw)) {
            return (int) ($raw['grupo_regras_notas_id'] ?? $raw['quadro_notas_id'] ?? 0);
        }
        if (!is_string($raw) || trim($raw) === '') {
            return 0;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return 0;
        }
        return (int) ($decoded['grupo_regras_notas_id'] ?? $decoded['quadro_notas_id'] ?? 0);
    }

    /** @return list<int> */
    private function decodeIdsJson($raw): array
    {
        if (is_array($raw)) {
            return $this->normalizarIds($raw);
        }
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $raw = trim($raw);
        $dec = json_decode($raw, true);
        if (is_array($dec)) {
            return $this->normalizarIds($dec);
        }
        if (preg_match('/^\d+(?:\s*,\s*\d+)*$/', $raw)) {
            return $this->normalizarIds(explode(',', $raw));
        }
        if (ctype_digit($raw)) {
            return [(int) $raw];
        }
        return [];
    }

    /**
     * Aceita lista [{percentual_min, nota}] ou mapa { "90": 10 }.
     *
     * @param mixed $raw
     * @return list<array{percentual_min:int,nota:float}>
     */
    private function normalizarFaixasPercentuaisJornada($raw): array
    {
        if (!is_array($raw) || $raw === []) {
            return [];
        }
        $out = [];
        $isLista = array_is_list($raw) || (isset($raw[0]) && is_array($raw[0]));
        if ($isLista) {
            foreach ($raw as $fx) {
                if (!is_array($fx)) {
                    continue;
                }
                $p = (int) ($fx['percentual_min'] ?? 0);
                if ($p < 0 || $p > 100 || !is_numeric($fx['nota'] ?? null)) {
                    continue;
                }
                $out[] = ['percentual_min' => $p, 'nota' => max(0.0, (float) $fx['nota'])];
            }
        } else {
            foreach ($raw as $k => $v) {
                $p = (int) $k;
                if ($p < 0 || $p > 100 || !is_numeric($v)) {
                    continue;
                }
                $out[] = ['percentual_min' => $p, 'nota' => max(0.0, (float) $v)];
            }
        }
        usort($out, static function (array $a, array $b): int {
            return (int) $b['percentual_min'] <=> (int) $a['percentual_min'];
        });
        return $out;
    }

    /** @return list<int> */
    private function normalizarIds($raw): array
    {
        if (!is_array($raw)) {
            if (is_string($raw) && $raw !== '') {
                $raw = preg_split('/[,\s]+/', $raw) ?: [];
            } else {
                return [];
            }
        }
        $ids = [];
        foreach ($raw as $v) {
            $id = (int) $v;
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        return array_values(array_unique($ids));
    }

    /** @param mixed $raw */
    private function normalizarArredondamentoGrupoLinha($raw): string
    {
        $v = strtolower(trim((string) $raw));
        if ($v === 'mãe') {
            $v = 'mae';
        }
        if ($v === 'filhas' || $v === 'mae') {
            return $v;
        }
        return 'todos';
    }

    private function slugCodigo(string $codigo): string
    {
        $codigo = trim(mb_strtolower($codigo));
        $codigo = preg_replace('/[^a-z0-9_]+/', '_', $codigo) ?? '';
        return trim($codigo, '_');
    }

    private function extrairPalavraFiltro(string $tipoNome): string
    {
        $t = mb_strtolower($tipoNome);
        foreach (['semanal', 'bimestral', 'enac', 'trabalho', 'simulado', 'recuperacao', 'recuperação'] as $p) {
            if (str_contains($t, $p)) {
                return str_replace('ç', 'c', $p);
            }
        }
        $parts = preg_split('/\s+/', $t) ?: [];
        return $parts[count($parts) - 1] ?? $t;
    }

    private function normalizarData($v): ?string
    {
        $s = trim((string) $v);
        if ($s === '') {
            return null;
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $s, $m)) {
            return $m[3] . '-' . $m[2] . '-' . $m[1];
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
            return $s;
        }
        return null;
    }

    /**
     * Rascunho completo do quadro semanal (S1–S8 N/Q, média semanal, prova bim, ENAC, rec).
     *
     * @param array<string,mixed> $opcoes
     * @return array<string,mixed>
     */
    public function montarRascunhoQuadroSemanal(array $opcoes = []): array
    {
        $ano = (int) ($opcoes['ano_letivo'] ?? date('Y'));
        if ($ano < 2000) {
            $ano = (int) date('Y');
        }
        $bim = (int) ($opcoes['bimestre'] ?? 1);
        if ($bim < 1 || $bim > 4) {
            $bim = 1;
        }
        $semanasA = $this->normalizarListaSemanas($opcoes['semanas_a'] ?? [], []);
        $semanasB = $this->normalizarListaSemanas($opcoes['semanas_b'] ?? [], []);
        $tipos = $this->indexarTiposQuadro();
        $tipoSemanal = $tipos['semanal'] ?? null;

        $soComEvento = !empty($opcoes['so_semanas_com_evento']);
        $semanasEvento = [];
        if ($soComEvento) {
            foreach ($this->listarEventosProva($tipoSemanal['id'] ?? null, 200) as $ev) {
                $s = (int) ($ev['semana'] ?? 0);
                if ($s >= 1 && $s <= BoletimQuadroLayoutHelper::SEMANA_MAX) {
                    $semanasEvento[$s] = true;
                }
            }
            if ($semanasEvento !== []) {
                $semanasA = array_values(array_filter($semanasA, static fn ($s) => isset($semanasEvento[$s])));
                $semanasB = array_values(array_filter($semanasB, static fn ($s) => isset($semanasEvento[$s])));
            }
        }

        $componentes = [];
        $codigosSemana = [];
        foreach ($semanasA as $s) {
            $cod = 's' . $s;
            $componentes[] = $this->componenteSemanaQuadro($cod, 'S' . $s, $s, 'quadro_a', $tipoSemanal);
            $codigosSemana[] = $cod;
        }
        foreach ($semanasB as $s) {
            $cod = 's' . $s;
            $componentes[] = $this->componenteSemanaQuadro($cod, 'S' . $s, $s, 'quadro_b', $tipoSemanal);
            $codigosSemana[] = $cod;
        }

        $componentes[] = [
            'codigo' => 'media_sem',
            'nome' => 'Média Sem',
            'source_type' => 'calculado',
            'calc_type' => 'media',
            'peso' => 1,
            'filtro_titulo' => '',
            'blocos_ids' => [],
            'materias_ids' => [],
            'materia_unica' => 0,
            'usar_percentual' => 0,
            'escala_max' => 10,
            'obrigatorio' => 0,
            'config' => [
                'expressao' => '',
                'formula_mode' => 'single',
                'agregar_nq' => $codigosSemana,
                'layout_group' => 'quadro_comum',
                'layout_type' => 'media_sem',
            ],
        ];

        $partesMedia = ['media_sem'];
        $pecasFiltro = null;
        if (array_key_exists('pecas', $opcoes) && is_array($opcoes['pecas'])) {
            $pecasFiltro = [];
            foreach ($opcoes['pecas'] as $p) {
                $p = strtolower(trim((string) $p));
                if ($p !== '') {
                    $pecasFiltro[] = $p;
                }
            }
        }
        $querPeca = static function (string $chave) use ($pecasFiltro): bool {
            if ($pecasFiltro === null) {
                return true;
            }
            return in_array($chave, $pecasFiltro, true);
        };

        $provaBim = $tipos['prova_bim'] ?? $tipos['bimestral'] ?? null;
        if ($provaBim !== null && $querPeca('bimestral')) {
            $componentes[] = $this->componenteTipoQuadro(
                'prova_bim',
                'Prova Bim',
                $provaBim,
                false,
                'quadro_comum',
                'media'
            );
            $partesMedia[] = 'prova_bim';
        }
        foreach ([
            'enac' => ['enac', 'ENAC'],
            'participacao' => ['part', 'Part'],
            'trabalho' => ['trab', 'Trab'],
        ] as $chave => [$cod, $nome]) {
            if (!isset($tipos[$chave]) || !$querPeca($chave)) {
                continue;
            }
            $componentes[] = $this->componenteTipoQuadro(
                $cod,
                $nome,
                $tipos[$chave],
                false,
                'quadro_comum',
                'media'
            );
            $partesMedia[] = $cod;
        }

        $nPartes = count($partesMedia);
        $expBim = $nPartes === 1
            ? $partesMedia[0]
            : '(' . implode(' + ', $partesMedia) . ') / ' . $nPartes;
        $componentes[] = [
            'codigo' => 'media_bim',
            'nome' => 'Média Bim',
            'source_type' => 'calculado',
            'calc_type' => 'media',
            'peso' => 1,
            'filtro_titulo' => '',
            'blocos_ids' => [],
            'materias_ids' => [],
            'materia_unica' => 0,
            'usar_percentual' => 0,
            'escala_max' => 10,
            'obrigatorio' => 0,
            'config' => [
                'expressao' => $expBim,
                'formula_mode' => 'single',
                'layout_group' => 'quadro_comum',
                'layout_type' => 'media',
            ],
        ];

        $formulaFinal = 'media_bim';
        if (isset($tipos['recuperacao']) && $querPeca('recuperacao')) {
            $componentes[] = $this->componenteTipoQuadro(
                'rec',
                'Rec',
                $tipos['recuperacao'],
                false,
                'quadro_comum',
                'rec'
            );
            $componentes[] = [
                'codigo' => 'media_final',
                'nome' => 'Resultado Final',
                'source_type' => 'calculado',
                'calc_type' => 'media',
                'peso' => 1,
                'filtro_titulo' => '',
                'blocos_ids' => [],
                'materias_ids' => [],
                'materia_unica' => 0,
                'usar_percentual' => 0,
                'escala_max' => 10,
                'obrigatorio' => 0,
                'config' => [
                    'expressao' => 'max(media_bim, rec)',
                    'formula_mode' => 'single',
                    'layout_group' => 'quadro_comum',
                    'layout_type' => 'resultado',
                ],
            ];
            $formulaFinal = 'media_final';
        }

        $nome = trim((string) ($opcoes['nome'] ?? ''));
        if ($nome === '') {
            $nome = sprintf('Quadro semanal — %dº bimestre %d', $bim, $ano);
        }

        return [
            'modo' => ($opcoes['modo'] ?? 'criar') === 'editar' ? 'editar' : 'criar',
            'regra_id' => !empty($opcoes['regra_id']) ? (int) $opcoes['regra_id'] : null,
            'nome' => $nome,
            'codigo' => trim((string) ($opcoes['codigo'] ?? '')),
            'descricao_curta' => 'Quadro S1–S8 (N/Q), média semanal por acertos, prova bimestral, ENAC/trabalho se houver e recuperação na média final.',
            'formula_final' => $formulaFinal,
            'exibir_em' => (string) ($opcoes['exibir_em'] ?? 'boletim'),
            'ano_letivo' => $ano,
            'bimestre' => $bim,
            'default_data_inicio' => (string) ($opcoes['default_data_inicio'] ?? ''),
            'default_data_fim' => (string) ($opcoes['default_data_fim'] ?? ''),
            'turmas_ids' => $this->normalizarIds($opcoes['turmas_ids'] ?? []),
            'materias_ids' => $this->normalizarIds($opcoes['materias_ids'] ?? []),
            'series_ids' => $this->normalizarIds($opcoes['series_ids'] ?? []),
            'round_mode' => in_array(strtolower(trim((string) ($opcoes['round_mode'] ?? 'none'))), ['none', 'half', 'places'], true)
                ? strtolower(trim((string) ($opcoes['round_mode'] ?? 'none')))
                : 'none',
            'nota_minima_aprovacao' => isset($opcoes['nota_minima_aprovacao'])
                ? (float) $opcoes['nota_minima_aprovacao']
                : 6.0,
            'componentes' => $componentes,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function montarContextoQuadroSemanal(): array
    {
        $tipos = $this->indexarTiposQuadro();
        $semanas = [];
        foreach ($this->listarEventosProva(null, 200) as $ev) {
            $s = (int) ($ev['semana'] ?? 0);
            if ($s >= 1 && $s <= 8) {
                $semanas[$s] = true;
            }
        }
        ksort($semanas);

        return [
            'semanas_com_evento' => array_map('intval', array_keys($semanas)),
            'tipos_por_chave' => $tipos,
            'grupos_materias' => $this->listarGruposMateriasQuadro(),
            'dica' => 'Quadro: colunas s1..s8 com config.semana + tipo semanal e usar_percentual=1 (mostra N/Q). Prova bim/ENAC/Trab = nota do evento (calc_type=ultima, usar_percentual=0). media_sem usa agregar_nq das semanas. materia_unica=1 junta a mesma matéria de professores diferentes. ENAC/Part/Trab/Rec só se o tipo existir no catálogo. Códigos sem hífen.',
        ];
    }

    /** @return list<string> */
    private function normalizarCodigosAgregarNq($raw): array
    {
        if (is_string($raw)) {
            $raw = trim($raw, "[] \t");
            $raw = preg_split('/[,\s;]+/', $raw) ?: [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $v) {
            $cod = $this->slugCodigo((string) $v);
            if ($cod !== '') {
                $out[] = $cod;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @param list<int>|mixed $raw
     * @param list<int> $fallback
     * @return list<int>
     */
    private function normalizarListaSemanas($raw, array $fallback): array
    {
        if (!is_array($raw)) {
            return $fallback;
        }
        $out = [];
        foreach ($raw as $v) {
            $s = (int) $v;
            if ($s >= 1 && $s <= BoletimQuadroLayoutHelper::SEMANA_MAX) {
                $out[] = $s;
            }
        }
        $out = array_values(array_unique($out));
        sort($out);

        return $out !== [] ? $out : $fallback;
    }

    /**
     * @return array<string,array{id:int,nome:string,chave_quadro:?string}>
     */
    private function indexarTiposQuadro(): array
    {
        $out = [];
        foreach ($this->listarTiposAvaliacao() as $t) {
            $id = (int) ($t['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $item = [
                'id' => $id,
                'nome' => (string) ($t['nome'] ?? ''),
                'chave_quadro' => $t['chave_quadro'] ?? null,
            ];
            $chave = strtolower(trim((string) ($t['chave_quadro'] ?? '')));
            if ($chave === 'prova_bim') {
                $chave = 'bimestral';
            } elseif ($chave === 'trab') {
                $chave = 'trabalho';
            } elseif ($chave === 'part' || $chave === 'participa') {
                $chave = 'participacao';
            } elseif ($chave === 'rec' || $chave === 'recupera') {
                $chave = 'recuperacao';
            }
            if ($chave !== '' && !isset($out[$chave])) {
                $out[$chave] = $item;
            }
            if ($chave === 'bimestral' && !isset($out['prova_bim'])) {
                $out['prova_bim'] = $item;
            }
            $nome = mb_strtolower((string) ($t['nome'] ?? ''));
            if ($chave !== '') {
                continue;
            }
            $mapa = [
                'recupera' => 'recuperacao',
                'enac' => 'enac',
                'participa' => 'participacao',
                'trabalho' => 'trabalho',
                'bimestral' => 'prova_bim',
                'prova bim' => 'prova_bim',
                'semanal' => 'semanal',
            ];
            foreach ($mapa as $needle => $dest) {
                if (!isset($out[$dest]) && str_contains($nome, $needle)) {
                    $out[$dest] = $item;
                }
            }
        }

        return $out;
    }

    /**
     * @param array{id:int,nome:string}|null $tipo
     * @return array<string,mixed>
     */
    private function componenteSemanaQuadro(string $codigo, string $nome, int $semana, string $grupo, ?array $tipo): array
    {
        $cfg = [
            'semana' => $semana,
            'layout_group' => $grupo,
            'layout_type' => 'semana_nq',
        ];
        $tipoId = (int) ($tipo['id'] ?? 0);
        $tipoNome = trim((string) ($tipo['nome'] ?? 'Semanal'));
        if ($tipoId > 0) {
            $cfg['tipo_avaliacao_id'] = $tipoId;
            $cfg['tipo_avaliacao_nome'] = $tipoNome;
        }

        return [
            'codigo' => $codigo,
            'nome' => $nome,
            'source_type' => 'provas_sistema',
            'calc_type' => 'media',
            'peso' => 1,
            'filtro_titulo' => '',
            'blocos_ids' => [],
            'materias_ids' => [],
            'materia_unica' => 1,
            'usar_percentual' => 1,
            'escala_max' => 10,
            'obrigatorio' => 0,
            'tipo_avaliacao_id' => $tipoId > 0 ? $tipoId : null,
            'tipo_avaliacao_nome' => $tipoNome,
            'config' => $cfg,
        ];
    }

    /**
     * @param array{id:int,nome:string} $tipo
     * @return array<string,mixed>
     */
    private function componenteTipoQuadro(
        string $codigo,
        string $nome,
        array $tipo,
        bool $usarPercentual,
        string $grupo,
        string $layoutType
    ): array {
        $tipoId = (int) ($tipo['id'] ?? 0);
        $tipoNome = trim((string) ($tipo['nome'] ?? $nome));

        return [
            'codigo' => $codigo,
            'nome' => $nome,
            'source_type' => 'provas_sistema',
            'calc_type' => 'ultima',
            'peso' => 1,
            'filtro_titulo' => '',
            'blocos_ids' => [],
            'materias_ids' => [],
            'materia_unica' => 1,
            'usar_percentual' => $usarPercentual ? 1 : 0,
            'escala_max' => 10,
            'obrigatorio' => 0,
            'tipo_avaliacao_id' => $tipoId > 0 ? $tipoId : null,
            'tipo_avaliacao_nome' => $tipoNome,
            'config' => [
                'tipo_avaliacao_id' => $tipoId,
                'tipo_avaliacao_nome' => $tipoNome,
                'layout_group' => $grupo,
                'layout_type' => $layoutType,
            ],
        ];
    }

    /**
     * @return array{A:list<array{id:int,nome:string}>,B:list<array{id:int,nome:string}>}
     */
    private function listarGruposMateriasQuadro(): array
    {
        $out = ['A' => [], 'B' => []];
        $path = __DIR__ . '/../Modulos/grupos-regras-notas/Services/GrupoRegrasNotasService.php';
        if (!class_exists('GrupoRegrasNotasService', false) && is_file($path)) {
            require_once $path;
        }
        if (!class_exists('GrupoRegrasNotasService', false)) {
            return $out;
        }
        try {
            return (new GrupoRegrasNotasService())->materiasQuadroPadrao();
        } catch (\Throwable $e) {
            return $out;
        }
    }

    private function temColuna(string $table, string $column): bool
    {
        try {
            $row = $this->db->fetch(
                "SELECT 1 AS ok FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c LIMIT 1",
                ['t' => $table, 'c' => $column]
            );
            return !empty($row);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function temTabela(string $table): bool
    {
        try {
            $row = $this->db->fetch(
                "SELECT 1 AS ok FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t LIMIT 1",
                ['t' => $table]
            );
            return !empty($row);
        } catch (\Throwable $e) {
            return false;
        }
    }
}

if (!class_exists('BoletimAssistenteFerramentas', false) && class_exists(__NAMESPACE__ . '\\BoletimAssistenteFerramentas', false)) {
    class_alias(__NAMESPACE__ . '\\BoletimAssistenteFerramentas', 'BoletimAssistenteFerramentas');
}
