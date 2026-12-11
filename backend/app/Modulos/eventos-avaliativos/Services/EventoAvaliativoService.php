<?php

namespace App\Modulos\EventosAvaliativos\Services;

use App\Core\Database;
use App\Core\PeriodoLetivo;
use App\Dominio\Escola\Models\ComponenteCurricular;
use App\Modulos\EventosAvaliativos\Models\EventoAvaliativo;
use App\Modulos\GruposRegrasNotas\Models\GrupoRegrasNotas;
use App\Modulos\GruposRegrasNotas\Services\GrupoRegrasNotasService;
use App\Modulos\Provas\Models\ExamBlock;
use App\Modulos\Provas\Models\ExamBlockManualGrade;
use App\Modulos\Provas\Models\ExamEvaluationType;
use App\Modulos\Boletins\Services\MediaCicloRecuperacaoService;
use App\Modulos\RegrasAcademicas\Models\RecuperacaoConfig;
use App\Modulos\RegrasAcademicas\Models\RegraAcademica;
use App\Modulos\RegrasAcademicas\Services\EscalaNota;
use App\Modulos\RegrasAcademicas\Services\TipoNotaRegraService;
use Throwable;

class EventoAvaliativoService
{
    private EventoAvaliativo $model;
    private $db;
    private ?bool $agendaPronta = null;

    public function __construct()
    {
        $this->model = new EventoAvaliativo();
        $this->db = Database::getInstance();
    }

    public function model(): EventoAvaliativo
    {
        return $this->model;
    }

    /**
     * @return array{success:bool,error?:string}
     */
    public function reposicionarEvento(int $id, string $direcao): array
    {
        return $this->model->moverEvento($id, $direcao);
    }

    /**
     * @return array{success:bool,error?:string}
     */
    public function reposicionarSubevento(int $eventoId, int $blocoId, string $direcao): array
    {
        return $this->model->moverSubevento($eventoId, $blocoId, $direcao);
    }

    /**
     * @param list<int|string> $idsOrdenados
     * @return array{success:bool,error?:string}
     */
    public function reordenarEventos(int $ano, int $bimestre, array $idsOrdenados): array
    {
        return $this->model->reordenarEventos($ano, $bimestre, $idsOrdenados);
    }

    /**
     * @param list<int|string> $blocoIdsOrdenados
     * @return array{success:bool,error?:string}
     */
    public function reordenarSubeventos(int $eventoId, array $blocoIdsOrdenados): array
    {
        return $this->model->reordenarSubeventos($eventoId, $blocoIdsOrdenados);
    }

    public function moduloAtivo(): bool
    {
        return \App\Core\LayoutHelper::isModuleEnabled('eventos_avaliativos');
    }

    /**
     * @return array{
     *   professores:list<array<string,mixed>>,
     *   materias:list<array<string,mixed>>,
     *   turmas:list<array<string,mixed>>,
     *   periodo:array<string,mixed>,
     *   pares_sugeridos:list<array{materia_id:int,professor_id:int,turmas:list<string>}>
     * }
     */
    public function catalogoFormulario(int $ano, int $regraId = 0, array $manterTurmaIds = []): array
    {
        $professores = $this->db->fetchAll(
            'SELECT id, nome, materias FROM professores WHERE ativo = 1 ORDER BY nome ASC'
        ) ?: [];
        $cc = new ComponenteCurricular();
        $materias = $cc->getAvaliaveis(true);
        $temCodigoMateria = $this->materiasTemColuna('codigo');
        $temSiglaMateria = $this->materiasTemColuna('sigla');
        $nomesPai = [];
        foreach ($cc->getAll(true) ?: [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $nomesPai[$id] = trim((string) ($row['nome'] ?? ''));
            }
        }
        foreach ($materias as $i => $mat) {
            if (!is_array($mat)) {
                continue;
            }
            $paiId = (int) ($mat['pai_id'] ?? 0);
            $materias[$i]['pai_id'] = $paiId;
            $materias[$i]['pai_nome'] = $paiId > 0 ? (string) ($nomesPai[$paiId] ?? '') : '';
            $materias[$i]['codigo'] = $temCodigoMateria ? trim((string) ($mat['codigo'] ?? '')) : '';
            $materias[$i]['sigla'] = $temSiglaMateria ? trim((string) ($mat['sigla'] ?? '')) : '';
        }
        [$filtroEscopo, $paramsEscopo] = $this->filtroTurmasDaRegra($regraId, $manterTurmaIds);
        $paramsTurmas = array_merge(['ano_turma' => $ano > 0 ? $ano : (int) date('Y')], $paramsEscopo);
        $filtroAno = ' AND t.ano_letivo = :ano_turma';
        $manterAno = [];
        foreach ($manterTurmaIds as $i => $turmaId) {
            $turmaId = (int) $turmaId;
            if ($turmaId > 0) {
                $chave = 'manter_ano_' . $i;
                $manterAno[] = ':' . $chave;
                $paramsTurmas[$chave] = $turmaId;
            }
        }
        if ($manterAno !== []) {
            $filtroAno = ' AND (t.ano_letivo = :ano_turma OR t.id IN (' . implode(', ', $manterAno) . '))';
        }
        $turmas = $this->db->fetchAll(
            'SELECT t.id, t.nome, t.tipo_ensino, t.serie_id, COALESCE(NULLIF(s.nome, \'\'), NULLIF(t.serie, \'\')) AS serie
             FROM turmas t
             LEFT JOIN serie s ON s.id = t.serie_id
             WHERE t.ativo = 1' . $filtroAno . $filtroEscopo . '
             ORDER BY t.nome ASC',
            $paramsTurmas
        ) ?: [];

        $paresSugeridos = $this->paresSugeridosDaGrade($turmas, $materias, $professores);

        return [
            'professores' => $professores,
            'materias' => $materias,
            'turmas' => $turmas,
            'periodo' => PeriodoLetivo::doAno($ano > 0 ? $ano : (int) date('Y')),
            'pares_sugeridos' => $paresSugeridos,
        ];
    }

    /**
     * Pares disciplina+professor+turmas a partir da grade horária já publicada.
     * Agrupa por matéria e professor; turmas do escopo em que o vínculo existe.
     *
     * @param list<array<string,mixed>> $turmas
     * @param list<array<string,mixed>> $materias
     * @param list<array<string,mixed>> $professores
     * @return list<array{materia_id:int,professor_id:int,turmas:list<string>}>
     */
    private function paresSugeridosDaGrade(array $turmas, array $materias, array $professores): array
    {
        if ($turmas === [] || !$this->db->tableExists('grade_horaria')) {
            return [];
        }

        $turmaOk = [];
        foreach ($turmas as $turma) {
            $id = (int) ($turma['id'] ?? 0);
            if ($id > 0) {
                $turmaOk[$id] = true;
            }
        }
        if ($turmaOk === []) {
            return [];
        }

        $materiaOk = [];
        foreach ($materias as $materia) {
            $id = (int) ($materia['id'] ?? 0);
            if ($id > 0) {
                $materiaOk[$id] = true;
            }
        }
        $professorOk = [];
        foreach ($professores as $professor) {
            $id = (int) ($professor['id'] ?? 0);
            if ($id > 0) {
                $professorOk[$id] = true;
            }
        }
        if ($materiaOk === [] || $professorOk === []) {
            return [];
        }

        $marcadores = [];
        $params = [];
        $i = 0;
        foreach (array_keys($turmaOk) as $turmaId) {
            $chave = 'gt_' . $i;
            $marcadores[] = ':' . $chave;
            $params[$chave] = (int) $turmaId;
            $i++;
        }

        try {
            $rows = $this->db->fetchAll(
                'SELECT DISTINCT g.turma_id, g.materia_id, g.professor_id
                 FROM grade_horaria g
                 INNER JOIN professores p ON p.id = g.professor_id AND p.ativo = 1
                 WHERE g.turma_id IN (' . implode(', ', $marcadores) . ')
                   AND g.materia_id > 0
                   AND g.professor_id > 0
                 ORDER BY g.materia_id ASC, g.professor_id ASC, g.turma_id ASC',
                $params
            ) ?: [];
        } catch (Throwable $e) {
            error_log('EventoAvaliativoService::paresSugeridosDaGrade: ' . $e->getMessage());
            return [];
        }

        $grupos = [];
        foreach ($rows as $row) {
            $turmaId = (int) ($row['turma_id'] ?? 0);
            $materiaId = (int) ($row['materia_id'] ?? 0);
            $professorId = (int) ($row['professor_id'] ?? 0);
            if ($turmaId <= 0 || empty($turmaOk[$turmaId])) {
                continue;
            }
            if ($materiaId <= 0 || empty($materiaOk[$materiaId])) {
                continue;
            }
            if ($professorId <= 0 || empty($professorOk[$professorId])) {
                continue;
            }
            $chave = $materiaId . ':' . $professorId;
            if (!isset($grupos[$chave])) {
                $grupos[$chave] = [
                    'materia_id' => $materiaId,
                    'professor_id' => $professorId,
                    'turmas' => [],
                ];
            }
            $grupos[$chave]['turmas'][(string) $turmaId] = true;
        }

        $saida = [];
        foreach ($grupos as $grupo) {
            $turmaIds = array_keys($grupo['turmas']);
            sort($turmaIds, SORT_NUMERIC);
            $saida[] = [
                'materia_id' => (int) $grupo['materia_id'],
                'professor_id' => (int) $grupo['professor_id'],
                'turmas' => array_values($turmaIds),
            ];
        }

        return $saida;
    }

    /**
     * Recuperações antigas podiam ficar sem professor no par salvo.
     * Quando a grade já resolve a matéria para um único docente no recorte das
     * turmas, reaproveita esse vínculo para poupar preenchimento manual.
     *
     * @param list<array<string,mixed>> $pares
     * @param list<array{materia_id:int,professor_id:int,turmas:list<string>}> $paresSugeridos
     * @return list<array<string,mixed>>
     */
    private function preencherProfessoresDaGradeNosPares(array $pares, array $paresSugeridos): array
    {
        if ($pares === [] || $paresSugeridos === []) {
            return $pares;
        }

        foreach ($pares as $indice => $par) {
            if (!is_array($par) || (int) ($par['professor_id'] ?? 0) > 0) {
                continue;
            }

            $materiaId = (int) ($par['materia_id'] ?? 0);
            if ($materiaId <= 0) {
                continue;
            }

            $turmasPar = $this->idsPositivos($par['turmas'] ?? []);
            $candidatos = [];
            $cobreTudo = null;

            foreach ($paresSugeridos as $sugestao) {
                $materiaSugestao = (int) ($sugestao['materia_id'] ?? 0);
                $professorSugestao = (int) ($sugestao['professor_id'] ?? 0);
                if ($materiaSugestao !== $materiaId || $professorSugestao <= 0) {
                    continue;
                }

                $turmasSugestao = $this->idsPositivos($sugestao['turmas'] ?? []);
                if ($turmasPar !== [] && array_intersect($turmasPar, $turmasSugestao) === []) {
                    continue;
                }

                $candidatos[$professorSugestao] = true;
                if ($turmasPar !== [] && $this->turmasContidas($turmasPar, $turmasSugestao)) {
                    if ($cobreTudo === null) {
                        $cobreTudo = $professorSugestao;
                    } elseif ($cobreTudo !== $professorSugestao) {
                        $cobreTudo = 0;
                    }
                }
            }

            $professorId = ($cobreTudo !== null && $cobreTudo > 0)
                ? $cobreTudo
                : (count($candidatos) === 1 ? (int) array_key_first($candidatos) : 0);
            if ($professorId > 0) {
                $pares[$indice]['professor_id'] = $professorId;
            }
        }

        return $pares;
    }

    /**
     * @param list<int> $turmasMenores
     * @param list<int> $turmasMaiores
     */
    private function turmasContidas(array $turmasMenores, array $turmasMaiores): bool
    {
        if ($turmasMenores === []) {
            return false;
        }

        $mapa = array_fill_keys($turmasMaiores, true);
        foreach ($turmasMenores as $turmaId) {
            if (!isset($mapa[$turmaId])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string,mixed> $post
     * @param list<array{materia_id:int,professor_id:int,turmas:list<string>}> $paresSugeridos
     * @return array<string,mixed>
     */
    private function preencherProfessoresDaGradeNoPost(array $post, array $paresSugeridos): array
    {
        if ($paresSugeridos === []) {
            return $post;
        }

        if (is_array($post['pares_padrao'] ?? null)) {
            $post['pares_padrao'] = $this->preencherProfessoresDaGradeNosPares($post['pares_padrao'], $paresSugeridos);
        }

        if (!is_array($post['subeventos'] ?? null)) {
            return $post;
        }

        foreach ($post['subeventos'] as $indice => $subevento) {
            if (!is_array($subevento) || !is_array($subevento['pares'] ?? null)) {
                continue;
            }
            $post['subeventos'][$indice]['pares'] = $this->preencherProfessoresDaGradeNosPares($subevento['pares'], $paresSugeridos);
        }

        return $post;
    }

    /**
     * Restringe as turmas ao escopo (séries / curso) da regra de aprovação.
     * Regra inexistente ou sem série e sem curso: sem restrição.
     *
     * Turmas em $manterTurmaIds (já vinculadas ao evento em edição) continuam listadas.
     *
     * @param list<int> $manterTurmaIds
     * @return array{0:string,1:array<string,int>} fragmento SQL (começa com " AND ") e parâmetros nomeados
     */
    private function filtroTurmasDaRegra(int $regraId, array $manterTurmaIds = []): array
    {
        [$sql, $params] = $this->escopoTurmasDaRegra($regraId);
        if ($sql === '') {
            return ['', []];
        }
        $manter = [];
        foreach ($manterTurmaIds as $i => $turmaId) {
            $turmaId = (int) $turmaId;
            if ($turmaId > 0) {
                $chave = 'manter_turma_' . $i;
                $manter[] = ':' . $chave;
                $params[$chave] = $turmaId;
            }
        }
        if ($manter !== []) {
            $sql = ' AND (' . substr($sql, 5) . ' OR t.id IN (' . implode(', ', $manter) . '))';
        }

        return [$sql, $params];
    }

    /**
     * @return array{0:string,1:array<string,int>}
     */
    private function escopoTurmasDaRegra(int $regraId): array
    {
        if ($regraId <= 0) {
            return ['', []];
        }
        try {
            $modelo = new RegraAcademica();
            $regra = $modelo->findById($regraId);
            if ($regra === null) {
                return ['', []];
            }
            $series = $modelo->listarSeriesIds($regraId);
            if ($series === [] && (int) ($regra['serie_id'] ?? 0) > 0) {
                $series = [(int) $regra['serie_id']];
            }
            $cursoId = (int) ($regra['curso_id'] ?? 0);
        } catch (Throwable $e) {
            error_log('EventoAvaliativoService::escopoTurmasDaRegra: ' . $e->getMessage());
            return ['', []];
        }

        if ($series !== []) {
            $marcadores = [];
            $params = [];
            foreach (array_values($series) as $i => $serieId) {
                $chave = 'escopo_serie_' . $i;
                $marcadores[] = ':' . $chave;
                $params[$chave] = (int) $serieId;
            }
            return [' AND t.serie_id IN (' . implode(', ', $marcadores) . ')', $params];
        }
        if ($cursoId > 0) {
            if ($this->turmasTemColuna('curso_novo_id')) {
                return [
                    ' AND (t.serie_id IN (SELECT id FROM serie WHERE curso_id = :escopo_curso_serie)'
                    . ' OR t.curso_novo_id = :escopo_curso_turma)',
                    ['escopo_curso_serie' => $cursoId, 'escopo_curso_turma' => $cursoId],
                ];
            }

            return [
                ' AND t.serie_id IN (SELECT id FROM serie WHERE curso_id = :escopo_curso_serie)',
                ['escopo_curso_serie' => $cursoId],
            ];
        }

        return ['', []];
    }

    /**
     * Confere (com cache por requisição) se a coluna existe em `turmas` neste tenant.
     */
    private function turmasTemColuna(string $coluna): bool
    {
        static $cache = [];
        if (array_key_exists($coluna, $cache)) {
            return $cache[$coluna];
        }
        try {
            $row = $this->db->fetch(
                'SELECT 1 AS ok FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c LIMIT 1',
                ['t' => 'turmas', 'c' => $coluna]
            );
            $cache[$coluna] = !empty($row['ok']);
        } catch (Throwable $e) {
            error_log('EventoAvaliativoService::turmasTemColuna: ' . $e->getMessage());
            $cache[$coluna] = false;
        }

        return $cache[$coluna];
    }

    /**
     * @return list<int>
     */
    private function turmasDoEvento(int $eventoId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT DISTINCT pbt.turma_id
               FROM provas_blocos_turmas pbt
               INNER JOIN provas_blocos pb ON pb.id = pbt.bloco_id
              WHERE pb.evento_avaliativo_id = :id AND pb.deleted_at IS NULL',
            ['id' => $eventoId]
        ) ?: [];
        $ids = [];
        foreach ($rows as $row) {
            $turmaId = (int) ($row['turma_id'] ?? 0);
            if ($turmaId > 0) {
                $ids[] = $turmaId;
            }
        }
        return $ids;
    }

    /**
     * Mantém só as turmas do catálogo; as já vinculadas ao evento (edição) continuam aceitas.
     *
     * @param list<int> $turmaIds
     * @param list<array<string,mixed>> $turmasCatalogo
     * @param list<int> $jaVinculadas
     * @return list<int>
     */
    private function turmasForaDoEscopo(array $turmaIds, array $turmasCatalogo, array $jaVinculadas = []): array
    {
        $aceitas = [];
        foreach ($turmasCatalogo as $turma) {
            $aceitas[(int) ($turma['id'] ?? 0)] = true;
        }
        foreach ($jaVinculadas as $turmaId) {
            $aceitas[(int) $turmaId] = true;
        }
        return array_values(array_filter($turmaIds, static fn (int $id): bool => !isset($aceitas[$id])));
    }

    /**
     * @param array<string,mixed> $post
     * @return array{success:bool,id?:int,error?:string}
     */
    public function criar(array $post, int $criadoPor): array
    {
        if (!$this->model->tabelasProntas()) {
            return ['success' => false, 'error' => 'Rode a migration 2026_10_26_eventos_avaliativos.sql no painel Master.'];
        }

        try {
            return $this->criarEvento($post, $criadoPor);
        } catch (Throwable $e) {
            $this->logarFalhaCriar($e);
            return ['success' => false, 'error' => $this->mensagemErroCriar($e)];
        }
    }

    private function logarFalhaCriar(Throwable $e): void
    {
        $this->logarFalha($e, 'criar');
    }

    private function logarFalha(Throwable $e, string $operacao): void
    {
        error_log(sprintf(
            'EventoAvaliativoService::%s: %s: %s em %s:%d | %s',
            $operacao,
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            $e->getTraceAsString()
        ));
    }

    /**
     * Traduz exceções (SQL ou de negócio) em mensagem clara para o admin.
     */
    private function mensagemErroCriar(Throwable $e): string
    {
        return $this->mensagemErro($e, 'Não foi possível criar o evento. Confira professores, matérias e datas.');
    }

    private function mensagemErro(Throwable $e, string $padrao): string
    {
        $msg = $e->getMessage();
        $min = mb_strtolower($msg);

        if (str_contains($min, 'professor_id') && (str_contains($min, 'null') || str_contains($min, 'cannot be'))) {
            return 'Selecione o professor de cada matéria. O banco desta escola ainda exige professor '
                . '(rode a migration 2026_09_28 no painel Master para permitir professor opcional).';
        }
        if (str_contains($min, 'duplicate') || str_contains($min, 'uk_provas_tipos')) {
            return 'Já existe um tipo/evento com este nome. Use outro nome ou edite o existente.';
        }
        if (str_contains($min, 'unknown column')) {
            $coluna = '';
            if (preg_match("/unknown column '([^']+)'/i", $msg, $m)) {
                $coluna = ' (' . $m[1] . ')';
            }
            return 'O banco desta escola está desatualizado: falta uma coluna' . $coluna
                . '. Rode as migrations pendentes no painel Master (ex.: 2026_09_28, 2026_10_26, 2026_10_28).';
        }
        if (
            str_contains($msg, 'calendário')
            || str_contains($msg, 'recuperação')
            || str_contains($msg, 'migration')
            || str_contains($msg, 'Selecione o professor')
        ) {
            return $msg;
        }

        return $padrao;
    }

    /**
     * @param array<string,mixed> $post
     * @return array{success:bool,id?:int,error?:string}
     */
    private function criarEvento(array $post, int $criadoPor): array
    {
        $nome = trim((string) ($post['nome'] ?? ''));
        if ($nome === '') {
            return ['success' => false, 'error' => 'Informe o nome do evento.'];
        }
        if (mb_strlen($nome) > 120) {
            return ['success' => false, 'error' => 'O nome do evento pode ter no máximo 120 caracteres.'];
        }

        $ano = (int) ($post['ano_letivo'] ?? 0);
        $bimestre = (int) ($post['bimestre'] ?? 0);
        if ($ano < 2000) {
            return ['success' => false, 'error' => 'Informe o ano letivo.'];
        }
        if (!$this->periodoAceito($ano, $bimestre)) {
            return ['success' => false, 'error' => PeriodoLetivo::mensagemNumeroInvalido($ano)];
        }

        $regraId = (int) ($post['regra'] ?? $post['regra_id'] ?? 0);
        try {
            if (!isset($post['escala_max']) || trim((string) $post['escala_max']) === '') {
                $post['escala_max'] = number_format($this->escalaMaximaPadrao($ano, $regraId), 2, '.', '');
            }
        } catch (Throwable $e) {
            $post['escala_max'] = '10.00';
        }

        $config = $this->normalizarConfig($post);
        if (isset($config['error'])) {
            return ['success' => false, 'error' => $config['error']];
        }
        if ($config['formato'] === 'online_questoes') {
            $post['canal_origem'] = 'online';
            $post['origem'] = 'prova_online';
        } elseif ($config['formato'] === 'prova_impressa') {
            $post['canal_origem'] = 'impressa';
            $post['origem'] = 'prova_online';
            if (($post['modo_offline'] ?? '') === '') {
                $post['modo_offline'] = 'lancamento_direto';
            }
        } else {
            $post['canal_origem'] = 'offline';
            if (($post['modo_offline'] ?? '') === '') {
                $post['modo_offline'] = 'lancamento_direto';
            }
        }

        $turmaIds = $this->idsPositivos($post['turmas'] ?? []);
        if ($turmaIds === []) {
            return ['success' => false, 'error' => 'Selecione pelo menos uma turma.'];
        }

        $catalogo = $this->catalogoFormulario($ano, $regraId);
        $foraDoEscopo = $this->turmasForaDoEscopo($turmaIds, $catalogo['turmas'], []);
        if ($foraDoEscopo !== []) {
            return ['success' => false, 'error' => 'Há turmas selecionadas fora do escopo da regra de aprovação. Atualize a página e escolha apenas as turmas listadas.'];
        }
        $professoresValidos = [];
        foreach ($catalogo['professores'] as $professor) {
            $professoresValidos[(int) ($professor['id'] ?? 0)] = true;
        }
        $materiasValidas = [];
        foreach ($catalogo['materias'] as $materia) {
            $materiasValidas[(int) ($materia['id'] ?? 0)] = true;
        }
        $post = $this->preencherProfessoresDaGradeNoPost(
            $post,
            is_array($catalogo['pares_sugeridos'] ?? null) ? $catalogo['pares_sugeridos'] : []
        );
        $subeventos = $this->normalizarSubeventos(
            $post['subeventos'] ?? [],
            $post['pares_padrao'] ?? [],
            $turmaIds,
            $config['professor_opcional'],
            $config['exige_questoes'],
            $professoresValidos,
            $materiasValidas,
            $config['formato'] !== 'lancamento_nota'
        );
        if (isset($subeventos['error'])) {
            return ['success' => false, 'error' => $subeventos['error']];
        }

        $tipos = new ExamEvaluationType();

        $regras = new TipoNotaRegraService();
        $tipoData = $regras->normalizar($post);
        $qtd = count($subeventos['itens']);
        $tipoData['nome'] = $nome;
        $tipoData['ativo'] = 1;
        if (($tipoData['origem'] ?? '') === 'eventos' && empty($tipoData['quantidade_eventos_esperada'])) {
            $tipoData['quantidade_eventos_esperada'] = $qtd;
        }

        $liberarNota = $this->liberarNotaDoPost($post);
        if (isset($liberarNota['error'])) {
            return ['success' => false, 'error' => $liberarNota['error']];
        }
        $sigla = $this->siglaDoPost($post);
        if (isset($sigla['error'])) {
            return ['success' => false, 'error' => $sigla['error']];
        }
        $calendario = $this->prepararCalendario(
            $this->pedidoCalendario($post),
            $ano,
            $nome,
            $turmaIds,
            $subeventos['itens']
        );
        if (isset($calendario['error'])) {
            return ['success' => false, 'error' => $calendario['error']];
        }

        $tipoId = 0;
        $grupoId = 0;
        $blocosCriados = [];
        $eventoId = 0;

        try {
            $tipoId = $tipos->create($tipoData);
            if ($tipoId <= 0) {
                return ['success' => false, 'error' => 'Não foi possível criar o tipo de nota.'];
            }

            $quadro = $this->criarQuadro($nome, (string) ($tipoData['descricao'] ?? ''), $subeventos['itens'], $tipoId, !empty($post['incluir_media']));
            if (empty($quadro['success'])) {
                $this->desfazerTipo($tipos, $tipoId);
                return ['success' => false, 'error' => (string) ($quadro['error'] ?? 'Não foi possível criar o quadro.')];
            }
            $grupoId = (int) $quadro['id'];
            $marcas = $quadro['marcas'];

            $blocos = new ExamBlock();
            foreach ($subeventos['itens'] as $i => $sub) {
                $marca = $marcas[$i] ?? null;
                if ($marca === null) {
                    throw new \RuntimeException('Coluna do quadro não encontrada para ' . $sub['titulo'] . '.');
                }
                $dadosBloco = [
                    'titulo' => $sub['titulo'],
                    'descricao' => $tipoData['descricao'],
                    'ano_letivo' => $ano,
                    'bimestre' => $bimestre,
                    'tipo_avaliacao_id' => $tipoId,
                    'semana' => (int) $marca['numero'],
                    'data_prova' => $sub['data'],
                    'hora_inicio' => $sub['hora_inicio'] ?? $config['hora_inicio'],
                    'hora_fim' => $sub['hora_fim'] ?? $config['hora_fim'],
                    'criado_por' => $criadoPor,
                    'professores' => $sub['pares'],
                    'turmas' => $turmaIds,
                    'tipo_prova' => $config['tipo_prova'],
                    'formato_evento' => $config['formato'],
                    'configuracao_nota' => $config['configuracao'],
                    'prazo_entrega_professor' => $config['prazo'],
                    'liberar_gabarito' => 'imediatamente',
                    'ativo' => 1,
                    'liberado' => 0,
                    'visivel_no_portal_aluno' => $config['visivel_portal'],
                    'nota_unica_todas_materias' => $config['nota_unica'],
                    'grupo_regras_notas_id' => $grupoId,
                    'grupo_regras_marca_id' => (int) $marca['id'],
                    'grupos_regras_vinculos' => [[
                        'grupo_id' => $grupoId,
                        'tipo_id' => null,
                        'marca_id' => (int) $marca['id'],
                    ]],
                ];
                if ($this->model->temColunaOrdemBloco()) {
                    $dadosBloco['ordem'] = $i + 1;
                }
                $blocoId = $blocos->create($dadosBloco);
                $blocosCriados[] = (int) $blocoId;
                $this->substituirAgendas((int) $blocoId, $sub['agendas'] ?? []);
            }

            $eventoId = $this->model->criar([
                'nome' => $nome,
                'descricao' => $tipoData['descricao'],
                'ano_letivo' => $ano,
                'bimestre' => $bimestre,
                'tipo_avaliacao_id' => $tipoId,
                'grupo_regras_notas_id' => $grupoId,
                'criado_por' => $criadoPor,
                'liberar_nota_aluno' => $liberarNota['valor'],
                'sigla' => $sigla['valor'],
                'rascunho' => !empty($post['rascunho']) ? 1 : 0,
            ]);
            foreach ($blocosCriados as $indiceBloco => $blocoId) {
                $this->model->vincularBloco($eventoId, $blocoId, $indiceBloco + 1);
            }
            $gravado = $this->gravarCalendario($eventoId, $calendario);
            if (isset($gravado['error'])) {
                throw new \RuntimeException((string) $gravado['error']);
            }
            if ($this->recuperacaoAutomaticaPronta() && $this->codigoDoPeriodoDaRecuperacao($bimestre) > 0) {
                // Decisão 27: evento novo de recuperação do período tem a lista automática.
                $this->db->query('UPDATE eventos_avaliativos SET lista_automatica = 1 WHERE id = :id', ['id' => $eventoId]);
                $this->sincronizarListaAutomatica($eventoId);
            } else {
                $alunosRec = $this->gravarAlunosRecuperacao($eventoId, $bimestre, $turmaIds, $post);
                if (isset($alunosRec['error'])) {
                    throw new \RuntimeException((string) $alunosRec['error']);
                }
            }
        } catch (Throwable $e) {
            $this->logarFalhaCriar($e);
            $this->desfazerBlocos($blocosCriados, $criadoPor);
            if ($eventoId > 0) {
                $this->model->marcarExcluido($eventoId);
                $this->retirarDoCalendario($eventoId);
            }
            if ($grupoId > 0) {
                $this->desfazerQuadro($grupoId);
            }
            if ($tipoId > 0) {
                $this->desfazerTipo($tipos, $tipoId);
            }
            return ['success' => false, 'error' => $this->mensagemErroCriar($e)];
        }

        return ['success' => true, 'id' => $eventoId];
    }

    /**
     * Resumo dos vínculos do evento para a confirmação de exclusão (sem dados de aluno).
     *
     * @return array{ok:bool,possui_vinculos?:bool,exige_confirmacao_forte?:bool,vinculos?:array<string,int>,resumo?:list<string>,error?:string}
     */
    public function consultarVinculos(int $id): array
    {
        $id = (int) $id;
        if ($id <= 0 || $this->model->findById($id) === null) {
            return ['ok' => false, 'error' => 'Evento não encontrado.'];
        }
        $vinculos = $this->model->contarVinculos($id);
        $resumo = [];
        if ($vinculos['notas_lancadas'] > 0) {
            $resumo[] = $vinculos['notas_lancadas'] . ($vinculos['notas_lancadas'] === 1 ? ' nota lançada' : ' notas lançadas');
        }
        if ($vinculos['subeventos'] > 0) {
            $resumo[] = $vinculos['subeventos'] . ($vinculos['subeventos'] === 1 ? ' subevento (data)' : ' subeventos (datas)');
        }
        if ($vinculos['provas'] > 0) {
            $resumo[] = $vinculos['provas'] . ($vinculos['provas'] === 1 ? ' prova vinculada' : ' provas vinculadas');
        }
        if ($vinculos['calendario'] > 0) {
            $resumo[] = $vinculos['calendario'] . ($vinculos['calendario'] === 1 ? ' compromisso no calendário' : ' compromissos no calendário');
        }
        if (($vinculos['alunos_recuperacao'] ?? 0) > 0) {
            $totalConvocacoes = (int) ($vinculos['alunos_recuperacao'] ?? 0);
            $totalAlunosConvocados = (int) ($vinculos['alunos_recuperacao_alunos'] ?? $totalConvocacoes);
            if ($totalConvocacoes !== $totalAlunosConvocados) {
                $resumo[] = $totalConvocacoes . ($totalConvocacoes === 1 ? ' convocação de recuperação' : ' convocações de recuperação');
            } else {
                $resumo[] = $totalAlunosConvocados . ($totalAlunosConvocados === 1 ? ' aluno convocado' : ' alunos convocados');
            }
        }

        return [
            'ok' => true,
            'possui_vinculos' => $resumo !== [],
            // Subevento sozinho não exige EXCLUIR+senha (todo evento tem data).
            'exige_confirmacao_forte' => (
                ($vinculos['notas_lancadas'] ?? 0) > 0
                || ($vinculos['alunos_recuperacao'] ?? 0) > 0
                || ($vinculos['calendario'] ?? 0) > 0
                || ($vinculos['provas'] ?? 0) > 0
            ),
            'vinculos' => $vinculos,
            'resumo' => $resumo,
        ];
    }

    /**
     * Soft-delete. Com nota lançada exige $forcar (confirmação validada no Controller).
     * Não apaga as notas: só some o evento das listagens.
     *
     * @return array{success:bool,error?:string,precisa_confirmacao?:bool,vinculos?:array<string,int>}
     */
    public function excluir(int $id, int $usuarioId, bool $forcar = false): array
    {
        $evento = $this->model->findById($id);
        if ($evento === null) {
            return ['success' => false, 'error' => 'Evento não encontrado.'];
        }
        if (!$forcar) {
            $consulta = $this->consultarVinculos($id);
            if (!empty($consulta['exige_confirmacao_forte'])) {
                return [
                    'success' => false,
                    'precisa_confirmacao' => true,
                    'error' => 'Este evento tem vínculos (notas, calendário ou convocações). Confirme a exclusão digitando EXCLUIR e sua senha.',
                    'vinculos' => $consulta['vinculos'] ?? $this->model->contarVinculos($id),
                ];
            }
        }

        return $this->apagarEvento($evento, $usuarioId);
    }

    public function exclusaoDoSubeventoEncerra(int $eventoId, int $blocoId): bool
    {
        if ($eventoId <= 0 || $blocoId <= 0) {
            return false;
        }
        foreach ($this->model->listarSubeventos($eventoId) as $sub) {
            if ((int) ($sub['id'] ?? 0) !== $blocoId) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{success:bool,error?:string,evento_encerrado?:bool,precisa_confirmacao?:bool}
     */
    public function excluirSubevento(int $eventoId, int $blocoId, int $usuarioId, bool $confirmarEncerramento = false, bool $forcar = false): array
    {
        $evento = $this->model->findById($eventoId);
        if ($evento === null) {
            return ['success' => false, 'error' => 'Evento não encontrado.'];
        }
        $sub = $this->model->buscarSubevento($eventoId, $blocoId);
        if ($sub === null) {
            return ['success' => false, 'error' => 'Subevento não encontrado.'];
        }
        if ($this->model->blocoTemNota($blocoId)) {
            $titulo = trim((string) ($sub['titulo'] ?? ''));
            if ($titulo === '') {
                $titulo = 'este subevento';
            }
            return ['success' => false, 'error' => 'Não é possível excluir "' . $titulo . '" porque já tem nota lançada.'];
        }

        $encerra = $this->exclusaoDoSubeventoEncerra($eventoId, $blocoId);
        if ($encerra && !$confirmarEncerramento) {
            return ['success' => false, 'error' => 'Informe sua senha para confirmar a exclusão.'];
        }
        if ($encerra && !$forcar) {
            $consulta = $this->consultarVinculos($eventoId);
            if (!empty($consulta['exige_confirmacao_forte'])) {
                return [
                    'success' => false,
                    'precisa_confirmacao' => true,
                    'error' => 'Este evento tem vínculos (notas, calendário ou convocações). Confirme a exclusão digitando EXCLUIR e sua senha.',
                ];
            }
        }

        try {
            (new ExamBlock())->delete($blocoId, $usuarioId);
        } catch (Throwable $e) {
            error_log('EventoAvaliativoService::excluirSubevento: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Não foi possível excluir o subevento.'];
        }

        if (!$encerra || $this->model->listarSubeventos($eventoId) !== []) {
            return ['success' => true];
        }

        $encerrado = $this->apagarEvento($evento, $usuarioId);
        if (empty($encerrado['success'])) {
            return $encerrado;
        }

        return ['success' => true, 'evento_encerrado' => true];
    }

    /**
     * @param array<string,mixed> $evento
     * @return array{success:bool,error?:string}
     */
    private function apagarEvento(array $evento, int $usuarioId): array
    {
        $id = (int) ($evento['id'] ?? 0);
        if ($id <= 0) {
            return ['success' => false, 'error' => 'Evento não encontrado.'];
        }
        try {
            $blocos = new ExamBlock();
            foreach ($this->model->listarSubeventos($id) as $sub) {
                $blocos->delete((int) $sub['id'], $usuarioId);
            }
            $this->model->marcarExcluido($id);
            $tipoId = (int) ($evento['tipo_avaliacao_id'] ?? 0);
            if ($tipoId > 0) {
                (new ExamEvaluationType())->softDelete($tipoId);
            }
            $grupoId = (int) ($evento['grupo_regras_notas_id'] ?? 0);
            if ($grupoId > 0) {
                $this->desfazerQuadro($grupoId);
            }
            $this->retirarDoCalendario($id);
            $this->model->limparAlunos($id);
        } catch (Throwable $e) {
            error_log('EventoAvaliativoService::apagarEvento: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Não foi possível excluir o evento.'];
        }

        return ['success' => true];
    }

    /**
     * Período de origem para o botão "Duplicar de …" (letivo ou recuperação).
     *
     * @return array{periodo:int,rotulo:string}|null
     */
    public function periodoOrigemDuplicacao(int $ano, int $periodo, int $regraId = 0): ?array
    {
        if ($ano < 2000 || $periodo <= 0) {
            return null;
        }
        if (PeriodoLetivo::numeroValido($ano, $periodo)) {
            if ($periodo < 2 || !PeriodoLetivo::numeroValido($ano, $periodo - 1)) {
                return null;
            }

            return [
                'periodo' => $periodo - 1,
                'rotulo' => PeriodoLetivo::rotulo($ano, $periodo - 1),
            ];
        }

        $ehCiclo = $periodo > RecuperacaoConfig::CODIGO_CICLO_BASE + 1 && $periodo < RecuperacaoConfig::CODIGO_PAR_BASE;
        $ehPar = $periodo > RecuperacaoConfig::CODIGO_PAR_BASE + 1 && $periodo < RecuperacaoConfig::CODIGO_FINAL;
        if (!$ehCiclo && !$ehPar) {
            return null;
        }
        $anterior = $periodo - 1;
        $recuperacao = new RecuperacaoConfig();
        if (!$recuperacao->codigoAceito($ano, $periodo, $regraId) || !$recuperacao->codigoAceito($ano, $anterior, $regraId)) {
            return null;
        }
        $rotulo = $recuperacao->rotuloDoCodigo($ano, $anterior, $regraId);

        return [
            'periodo' => $anterior,
            'rotulo' => $rotulo !== null && $rotulo !== '' ? $rotulo : 'a recuperação anterior',
        ];
    }

    /**
     * Copia os eventos do período anterior para o período atual, como rascunho.
     *
     * @return array{success:bool,criados?:int,error?:string}
     */
    public function duplicarDoPeriodoAnterior(int $ano, int $periodo, int $usuarioId, int $regraId = 0): array
    {
        if (!$this->model->tabelasProntas()) {
            return ['success' => false, 'error' => 'Rode a migration 2026_10_26_eventos_avaliativos.sql no painel Master.'];
        }
        if (!$this->model->temColunaRascunho()) {
            return ['success' => false, 'error' => 'Rode a migration 2026_10_28_evento_rascunho.sql no painel Master.'];
        }
        $origemInfo = $this->periodoOrigemDuplicacao($ano, $periodo, $regraId);
        if ($origemInfo === null) {
            return ['success' => false, 'error' => 'A duplicação começa no segundo período (ou na segunda recuperação).'];
        }

        $periodoOrigem = (int) $origemInfo['periodo'];
        $origem = $this->model->listar($ano, $periodoOrigem);
        if ($origem === []) {
            $rotulo = trim((string) ($origemInfo['rotulo'] ?? ''));
            return ['success' => false, 'error' => 'Não há eventos em ' . ($rotulo !== '' ? $rotulo : 'o período anterior') . ' para duplicar.'];
        }

        $jaExistem = [];
        foreach ($this->model->listar($ano, $periodo) as $atual) {
            $nomeAtual = mb_strtolower(trim((string) ($atual['nome'] ?? '')));
            if ($nomeAtual !== '') {
                $jaExistem[$nomeAtual] = true;
            }
        }

        $criados = 0;
        $erro = '';
        foreach ($origem as $evento) {
            $nome = trim((string) ($evento['nome'] ?? ''));
            if ($nome === '' || isset($jaExistem[mb_strtolower($nome)])) {
                continue;
            }
            $post = $this->postParaDuplicar((int) ($evento['id'] ?? 0), $ano, $periodo);
            if ($post === null) {
                $erro = 'Não foi possível ler "' . $nome . '".';
                continue;
            }
            if ($regraId > 0) {
                $post['regra'] = $regraId;
            }
            $resultado = $this->criar($post, $usuarioId);
            if (empty($resultado['success'])) {
                $erro = (string) ($resultado['error'] ?? 'Não foi possível duplicar "' . $nome . '".');
                continue;
            }
            $jaExistem[mb_strtolower($nome)] = true;
            $criados++;
        }

        if ($criados === 0) {
            return ['success' => false, 'error' => $erro !== '' ? $erro : 'Os eventos do período anterior já estão neste período.'];
        }

        return ['success' => true, 'criados' => $criados];
    }

    /**
     * Ferramenta temporária de DEV: copia notas lançadas dos subeventos do período anterior
     * para os eventos de mesmo nome no período atual (pareados por ordem / título).
     *
     * @return array{success:bool,copiadas?:int,pares?:int,error?:string}
     */
    public function duplicarNotasDoPeriodoAnterior(int $ano, int $periodo, int $regraId = 0): array
    {
        if (!$this->model->tabelasProntas()) {
            return ['success' => false, 'error' => 'Rode a migration 2026_10_26_eventos_avaliativos.sql no painel Master.'];
        }
        $origemInfo = $this->periodoOrigemDuplicacao($ano, $periodo, $regraId);
        if ($origemInfo === null) {
            return ['success' => false, 'error' => 'A duplicação de notas começa no segundo período (ou na segunda recuperação).'];
        }

        $origem = $this->model->listar($ano, (int) $origemInfo['periodo']);
        $destino = $this->model->listar($ano, $periodo);
        if ($origem === [] || $destino === []) {
            return ['success' => false, 'error' => 'Não há eventos nos dois períodos para parear notas.'];
        }

        $origemPorNome = [];
        foreach ($origem as $evento) {
            $chave = mb_strtolower(trim((string) ($evento['nome'] ?? '')));
            if ($chave !== '' && !isset($origemPorNome[$chave])) {
                $origemPorNome[$chave] = (int) ($evento['id'] ?? 0);
            }
        }

        $notas = new ExamBlockManualGrade();
        if (!$notas->tableExists()) {
            return ['success' => false, 'error' => 'Tabela de notas lançadas não existe neste tenant.'];
        }

        $copiadas = 0;
        $pares = 0;
        foreach ($destino as $eventoDest) {
            $chave = mb_strtolower(trim((string) ($eventoDest['nome'] ?? '')));
            $origemId = (int) ($origemPorNome[$chave] ?? 0);
            $destinoId = (int) ($eventoDest['id'] ?? 0);
            if ($origemId <= 0 || $destinoId <= 0) {
                continue;
            }
            $subsOrigem = $this->model->listarSubeventos($origemId);
            $subsDestino = $this->model->listarSubeventos($destinoId);
            if ($subsOrigem === [] || $subsDestino === []) {
                continue;
            }

            $origemPorTitulo = [];
            foreach ($subsOrigem as $i => $sub) {
                $titulo = mb_strtolower(trim((string) ($sub['titulo'] ?? '')));
                if ($titulo !== '' && !isset($origemPorTitulo[$titulo])) {
                    $origemPorTitulo[$titulo] = (int) ($sub['id'] ?? 0);
                }
            }
            $mesmoTamanho = count($subsOrigem) === count($subsDestino);

            foreach ($subsDestino as $i => $subDest) {
                $titulo = mb_strtolower(trim((string) ($subDest['titulo'] ?? '')));
                $blocoOrigem = (int) ($origemPorTitulo[$titulo] ?? 0);
                if ($blocoOrigem <= 0 && $mesmoTamanho) {
                    $blocoOrigem = (int) ($subsOrigem[$i]['id'] ?? 0);
                }
                $blocoDestino = (int) ($subDest['id'] ?? 0);
                if ($blocoOrigem <= 0 || $blocoDestino <= 0) {
                    continue;
                }
                $n = $notas->copiarNotasDeBlocoParaBloco($blocoOrigem, $blocoDestino);
                if ($n > 0) {
                    $copiadas += $n;
                    $pares++;
                }
            }
        }

        if ($copiadas === 0) {
            return ['success' => false, 'error' => 'Nenhuma nota foi copiada. Confira se os eventos têm o mesmo nome e se o período anterior tem lançamentos.'];
        }

        return ['success' => true, 'copiadas' => $copiadas, 'pares' => $pares];
    }

    /**
     * @return array<string,mixed>|null
     */
    private function postParaDuplicar(int $eventoId, int $ano, int $periodo): ?array
    {
        $dados = $this->dadosParaEdicao($eventoId);
        if ($dados === null) {
            return null;
        }
        $subeventos = [];
        foreach (is_array($dados['subeventos'] ?? null) ? $dados['subeventos'] : [] as $sub) {
            if (!is_array($sub)) {
                continue;
            }
            $item = [
                'titulo' => (string) ($sub['titulo'] ?? ''),
                'data' => (string) ($sub['data'] ?? ''),
                'hora_inicio' => (string) ($sub['hora_inicio'] ?? ''),
                'hora_fim' => (string) ($sub['hora_fim'] ?? ''),
            ];
            if (!empty($sub['ajuste'])) {
                $item['ajuste_proprio'] = 1;
                $item['pares'] = $this->paresParaPost(is_array($sub['pares'] ?? null) ? $sub['pares'] : []);
            }
            $subeventos[] = $item;
        }

        return [
            'nome' => (string) ($dados['nome'] ?? ''),
            'ano_letivo' => $ano,
            'bimestre' => $periodo,
            'sigla' => (string) ($dados['sigla'] ?? ''),
            'liberar_nota_aluno' => 0,
            'canal_origem' => (string) ($dados['canal'] ?? 'offline'),
            'configuracao_nota' => (string) ($dados['configuracao_nota'] ?? 'professor_por_questao'),
            'visivel_no_portal_aluno' => 0,
            'nota_unica_todas_materias' => !empty($dados['nota_unica']) ? 1 : 0,
            'prazo_entrega_professor' => (string) ($dados['prazo'] ?? ''),
            'modo_offline' => (string) ($dados['modo_offline'] ?? 'lancamento_direto'),
            'registro_evento' => (string) ($dados['registro_evento'] ?? 'nota'),
            'criterio_fechamento' => (string) ($dados['criterio_fechamento'] ?? 'ultima'),
            'escala_max' => (string) ($dados['escala_max'] ?? '10.00'),
            'criterio_professores' => (string) ($dados['criterio_professores'] ?? 'nenhum'),
            'hora_inicio' => (string) ($dados['hora_inicio'] ?? ''),
            'hora_fim' => (string) ($dados['hora_fim'] ?? ''),
            'turmas' => is_array($dados['turmas'] ?? null) ? $dados['turmas'] : [],
            'pares_padrao' => $this->paresParaPost(is_array($dados['pares'] ?? null) ? $dados['pares'] : []),
            'subeventos' => $subeventos,
            'rascunho' => 1,
        ];
    }

    /**
     * @param list<array<string,mixed>> $pares
     * @return list<array<string,mixed>>
     */
    private function paresParaPost(array $pares): array
    {
        $saida = [];
        foreach ($pares as $par) {
            if (!is_array($par)) {
                continue;
            }
            $saida[] = [
                'professor_id' => (int) ($par['professor_id'] ?? 0),
                'materia_id' => (int) ($par['materia_id'] ?? 0),
                'turmas' => array_map('intval', is_array($par['turmas'] ?? null) ? $par['turmas'] : []),
                'quantidade_questoes' => (int) ($par['qtd'] ?? $par['quantidade_questoes'] ?? 0),
            ];
        }
        return $saida;
    }

    /**
     * Escala exibida na edição: valor gravado no tipo, ou o da regra quando o tipo
     * ficou no padrão 10 (create antigo não persistia escala_max).
     *
     * @param array<string,mixed> $tipo
     */
    private function escalaParaEdicao(array $tipo, int $ano, int $regraId): string
    {
        $padrao = $this->escalaMaximaPadrao($ano, $regraId);
        if (!array_key_exists('escala_max', $tipo) || $tipo['escala_max'] === null || $tipo['escala_max'] === '') {
            return number_format($padrao, 2, '.', '');
        }
        $bruta = $tipo['escala_max'];
        if (is_string($bruta)) {
            $bruta = str_replace(',', '.', trim($bruta));
        }
        if (!is_numeric($bruta)) {
            return number_format($padrao, 2, '.', '');
        }
        $salva = round((float) $bruta, 2);
        // Create antigo gravava o DEFAULT 10 mesmo com a regra em 100.
        if (abs($salva - 10.0) < 0.001 && abs($padrao - 10.0) > 0.001) {
            return number_format($padrao, 2, '.', '');
        }

        return number_format($salva, 2, '.', '');
    }

    /**
     * @return array<string,mixed>|null
     */
    public function dadosParaEdicao(int $id, int $regraId = 0): ?array
    {
        $evento = $this->model->findById($id);
        if ($evento === null) {
            return null;
        }

        $tipo = (new ExamEvaluationType())->findById((int) ($evento['tipo_avaliacao_id'] ?? 0)) ?: [];
        $blocos = $this->db->fetchAll(
            'SELECT id, titulo, data_prova, hora_inicio, hora_fim, formato_evento,
                    configuracao_nota, prazo_entrega_professor, visivel_no_portal_aluno,
                    nota_unica_todas_materias
               FROM provas_blocos
              WHERE evento_avaliativo_id = :id AND deleted_at IS NULL
              ORDER BY ' . $this->model->sqlOrdemBloco(),
            ['id' => $id]
        ) ?: [];
        $turmaRows = $this->db->fetchAll(
            'SELECT DISTINCT pbt.turma_id
               FROM provas_blocos_turmas pbt
               INNER JOIN provas_blocos pb ON pb.id = pbt.bloco_id
              WHERE pb.evento_avaliativo_id = :id AND pb.deleted_at IS NULL',
            ['id' => $id]
        ) ?: [];
        $turmaIds = [];
        foreach ($turmaRows as $row) {
            $turmaId = (int) ($row['turma_id'] ?? 0);
            if ($turmaId > 0) {
                $turmaIds[$turmaId] = $turmaId;
            }
        }
        $turmaIds = array_values($turmaIds);
        $parRows = $this->db->fetchAll(
            'SELECT pbp.id, pbp.bloco_id, pbp.professor_id, pbp.materia_id, pbp.quantidade_questoes,
                    pbpt.turma_id
               FROM provas_blocos_professores pbp
               INNER JOIN provas_blocos pb ON pb.id = pbp.bloco_id
               LEFT JOIN provas_blocos_professores_turmas pbpt ON pbpt.bloco_professor_id = pbp.id
              WHERE pb.evento_avaliativo_id = :id AND pb.deleted_at IS NULL
              ORDER BY pbp.bloco_id ASC, pbp.id ASC',
            ['id' => $id]
        ) ?: [];
        $paresPorBloco = $this->paresPorBloco($parRows, $turmaIds);
        $catalogo = $this->catalogoFormulario((int) ($evento['ano_letivo'] ?? 0), $regraId, $turmaIds);
        $paresSugeridos = is_array($catalogo['pares_sugeridos'] ?? null) ? $catalogo['pares_sugeridos'] : [];

        $agendasPorBloco = $this->agendasPorBloco(array_map(static function (array $bloco): int {
            return (int) ($bloco['id'] ?? 0);
        }, $blocos));

        $primeiro = $blocos[0] ?? [];
        $formato = (string) ($primeiro['formato_evento'] ?? 'lancamento_nota');
        $padrao = [];
        $assinaturaPadrao = null;
        $subeventos = [];
        foreach ($blocos as $bloco) {
            $blocoId = (int) ($bloco['id'] ?? 0);
            $pares = $this->preencherProfessoresDaGradeNosPares($paresPorBloco[$blocoId] ?? [], $paresSugeridos);
            $assinatura = $this->assinaturaPares($pares);
            if ($assinaturaPadrao === null) {
                $assinaturaPadrao = $assinatura;
                $padrao = $pares;
            }
            $ajuste = $assinatura !== $assinaturaPadrao;
            $agenda = $this->apresentarAgenda($agendasPorBloco[$blocoId] ?? []);
            $subeventos[] = [
                'id' => $blocoId,
                'titulo' => (string) ($bloco['titulo'] ?? ''),
                'data' => $this->dataIso($bloco['data_prova'] ?? ''),
                'hora_inicio' => $this->horaCurta($bloco['hora_inicio'] ?? ''),
                'hora_fim' => $this->horaCurta($bloco['hora_fim'] ?? ''),
                'ajuste' => $ajuste,
                'pares' => $ajuste ? $pares : [],
                'agenda_modo' => $agenda['modo'],
                'agendas' => $agenda['grupos'],
            ];
        }

        $escala = $this->escalaParaEdicao($tipo, (int) ($evento['ano_letivo'] ?? 0), $regraId);
        $alunosRecuperacao = $this->model->alunosDoEvento((int) $evento['id']);
        $alunosRecuperacaoDistintos = [];
        foreach ($alunosRecuperacao as $itemRecuperacao) {
            $alunoId = (int) ($itemRecuperacao['aluno_id'] ?? 0);
            if ($alunoId > 0) {
                $alunosRecuperacaoDistintos[$alunoId] = true;
            }
        }

        return [
            'id' => (int) $evento['id'],
            'nome' => (string) ($evento['nome'] ?? ''),
            'ano_letivo' => (int) ($evento['ano_letivo'] ?? 0),
            'bimestre' => (int) ($evento['bimestre'] ?? 0),
            'canal' => $formato === 'online_questoes' ? 'online' : ($formato === 'prova_impressa' ? 'impressa' : 'offline'),
            'configuracao_nota' => (string) ($primeiro['configuracao_nota'] ?? 'professor_por_questao'),
            'visivel_portal' => !empty($primeiro['visivel_no_portal_aluno']) ? 1 : 0,
            'liberar_nota_aluno' => !empty($evento['liberar_nota_aluno']) ? 1 : 0,
            'sigla' => strtoupper(trim((string) ($evento['sigla'] ?? ''))),
            'nota_unica' => !empty($primeiro['nota_unica_todas_materias']) ? 1 : 0,
            'prazo' => $this->prazoCampo($primeiro['prazo_entrega_professor'] ?? ''),
            'modo_offline' => count($subeventos) > 1 ? 'eventos' : 'lancamento_direto',
            'registro_evento' => (string) ($tipo['registro_evento'] ?? 'nota'),
            'criterio_fechamento' => (string) ($tipo['criterio_fechamento'] ?? 'ultima'),
            'escala_max' => $escala,
            'criterio_professores' => (string) ($tipo['criterio_professores_mesmo_componente'] ?? 'nenhum'),
            'hora_inicio' => $this->horaCurta($primeiro['hora_inicio'] ?? ''),
            'hora_fim' => $this->horaCurta($primeiro['hora_fim'] ?? ''),
            'turmas' => $turmaIds,
            'alunos_recuperacao' => $alunosRecuperacao,
            'alunos_recuperacao_total' => count($alunosRecuperacao),
            'alunos_recuperacao_alunos' => count($alunosRecuperacaoDistintos),
            'pares' => $padrao,
            'subeventos' => $subeventos,
            'no_calendario' => $this->estaNoCalendario((int) $evento['id']) ? 1 : 0,
        ];
    }

    /**
     * @param array<string,mixed> $post
     * @return array{success:bool,error?:string}
     */
    public function atualizar(int $id, array $post, int $usuarioId): array
    {
        try {
            return $this->atualizarEvento($id, $post, $usuarioId);
        } catch (Throwable $e) {
            $this->logarFalha($e, 'atualizar');
            return ['success' => false, 'error' => $this->mensagemErro(
                $e,
                'Não foi possível salvar o evento. Confira professores, matérias e datas.'
            )];
        }
    }

    /**
     * @param array<string,mixed> $post
     * @return array{success:bool,error?:string}
     */
    private function atualizarEvento(int $id, array $post, int $usuarioId): array
    {
        $evento = $this->model->findById($id);
        if ($evento === null) {
            return ['success' => false, 'error' => 'Evento não encontrado.'];
        }

        $nome = trim((string) ($post['nome'] ?? ''));
        if ($nome === '') {
            return ['success' => false, 'error' => 'Informe o nome do evento.'];
        }
        if (mb_strlen($nome) > 120) {
            return ['success' => false, 'error' => 'O nome do evento pode ter no máximo 120 caracteres.'];
        }

        $ano = (int) ($post['ano_letivo'] ?? 0);
        $bimestre = (int) ($post['bimestre'] ?? 0);
        if ($ano < 2000) {
            return ['success' => false, 'error' => 'Informe o ano letivo.'];
        }
        if (!$this->periodoAceito($ano, $bimestre)) {
            return ['success' => false, 'error' => PeriodoLetivo::mensagemNumeroInvalido($ano)];
        }

        $subsExistentes = $this->model->listarSubeventos($id);
        $jaEraImpressa = false;
        foreach ($subsExistentes as $subExistente) {
            if ((string) ($subExistente['formato_evento'] ?? '') === 'prova_impressa') {
                $jaEraImpressa = true;
                break;
            }
        }
        if ($jaEraImpressa) {
            $post['_permitir_prova_impressa_existente'] = 1;
        }

        $config = $this->normalizarConfig($post);
        if (isset($config['error'])) {
            return ['success' => false, 'error' => $config['error']];
        }
        if ($config['formato'] === 'online_questoes') {
            $post['canal_origem'] = 'online';
            $post['origem'] = 'prova_online';
        } elseif ($config['formato'] === 'prova_impressa') {
            $post['canal_origem'] = 'impressa';
            $post['origem'] = 'prova_online';
            if (($post['modo_offline'] ?? '') === '') {
                $post['modo_offline'] = 'lancamento_direto';
            }
        } else {
            $post['canal_origem'] = 'offline';
            if (($post['modo_offline'] ?? '') === '') {
                $post['modo_offline'] = 'lancamento_direto';
            }
        }

        $turmaIds = $this->idsPositivos($post['turmas'] ?? []);
        if ($turmaIds === []) {
            return ['success' => false, 'error' => 'Selecione pelo menos uma turma.'];
        }

        $regraId = (int) ($post['regra'] ?? $post['regra_id'] ?? 0);
        try {
            if (!isset($post['escala_max']) || trim((string) $post['escala_max']) === '') {
                $post['escala_max'] = number_format($this->escalaMaximaPadrao($ano, $regraId), 2, '.', '');
            }
        } catch (Throwable $e) {
            if (!isset($post['escala_max']) || trim((string) $post['escala_max']) === '') {
                $post['escala_max'] = '10.00';
            }
        }
        $catalogo = $this->catalogoFormulario($ano, $regraId);
        $foraDoEscopo = $this->turmasForaDoEscopo($turmaIds, $catalogo['turmas'], $this->turmasDoEvento($id));
        if ($foraDoEscopo !== []) {
            return ['success' => false, 'error' => 'Há turmas selecionadas fora do escopo da regra de aprovação. Atualize a página e escolha apenas as turmas listadas.'];
        }
        $professoresValidos = [];
        foreach ($catalogo['professores'] as $professor) {
            $professoresValidos[(int) ($professor['id'] ?? 0)] = true;
        }
        $materiasValidas = [];
        foreach ($catalogo['materias'] as $materia) {
            $materiasValidas[(int) ($materia['id'] ?? 0)] = true;
        }
        $post = $this->preencherProfessoresDaGradeNoPost(
            $post,
            is_array($catalogo['pares_sugeridos'] ?? null) ? $catalogo['pares_sugeridos'] : []
        );
        $subeventos = $this->normalizarSubeventos(
            $post['subeventos'] ?? [],
            $post['pares_padrao'] ?? [],
            $turmaIds,
            $config['professor_opcional'],
            $config['exige_questoes'],
            $professoresValidos,
            $materiasValidas,
            $config['formato'] !== 'lancamento_nota'
        );
        if (isset($subeventos['error'])) {
            return ['success' => false, 'error' => $subeventos['error']];
        }

        $existentes = $this->db->fetchAll(
            'SELECT id, titulo, descricao, ativo, liberado, hora_inicio, hora_fim, grupo_regras_marca_id, tipo_avaliacao_id
               FROM provas_blocos
              WHERE evento_avaliativo_id = :id AND deleted_at IS NULL',
            ['id' => $id]
        ) ?: [];
        $mapa = [];
        foreach ($existentes as $bloco) {
            $blocoId = (int) ($bloco['id'] ?? 0);
            if ($blocoId > 0) {
                $mapa[$blocoId] = $bloco;
            }
        }

        $vistos = [];
        foreach ($subeventos['itens'] as $i => $sub) {
            $blocoId = (int) ($sub['id'] ?? 0);
            if ($blocoId <= 0 || !isset($mapa[$blocoId]) || isset($vistos[$blocoId])) {
                $subeventos['itens'][$i]['id'] = 0;
                continue;
            }
            $vistos[$blocoId] = true;
        }

        foreach ($mapa as $blocoId => $bloco) {
            if (isset($vistos[$blocoId])) {
                continue;
            }
            if ($this->model->blocoTemNota($blocoId)) {
                $titulo = trim((string) ($bloco['titulo'] ?? ''));
                if ($titulo === '') {
                    $titulo = 'Sub-evento #' . $blocoId;
                }
                return ['success' => false, 'error' => 'Não é possível remover "' . $titulo . '" porque já tem nota lançada.'];
            }
        }

        $tipos = new ExamEvaluationType();
        $tipoId = (int) ($evento['tipo_avaliacao_id'] ?? 0);
        $tipoAtual = $tipoId > 0 ? ($tipos->findById($tipoId) ?: []) : [];
        $regras = new TipoNotaRegraService();
        $tipoData = $regras->normalizar($post);
        $tipoData['nome'] = $nome;
        $tipoData['ativo'] = 1;
        if (empty($tipoData['descricao']) && !empty($tipoAtual['descricao'])) {
            $tipoData['descricao'] = $tipoAtual['descricao'];
        }
        $qtd = count($subeventos['itens']);
        if (($tipoData['origem'] ?? '') === 'eventos' && empty($tipoData['quantidade_eventos_esperada'])) {
            $tipoData['quantidade_eventos_esperada'] = $qtd;
        }

        $liberarNota = $this->liberarNotaDoPost($post);
        if (isset($liberarNota['error'])) {
            return ['success' => false, 'error' => $liberarNota['error']];
        }
        $sigla = $this->siglaDoPost($post);
        if (isset($sigla['error'])) {
            return ['success' => false, 'error' => $sigla['error']];
        }
        $calendario = $this->prepararCalendario(
            $this->pedidoCalendario($post),
            $ano,
            $nome,
            $turmaIds,
            $subeventos['itens']
        );
        if (isset($calendario['error'])) {
            return ['success' => false, 'error' => $calendario['error']];
        }

        $grupoId = (int) ($evento['grupo_regras_notas_id'] ?? 0);
        $blocos = new ExamBlock();
        $criados = [];

        try {
            if ($tipoId > 0) {
                $tipos->update($tipoId, $tipoData);
            } else {
                $tipoId = (int) $tipos->create($tipoData);
                if ($tipoId > 0) {
                    $this->model->definirTipoAvaliacao($id, $tipoId);
                }
            }
            $this->model->atualizar($id, [
                'nome' => $nome,
                'descricao' => $tipoData['descricao'] ?? null,
                'ano_letivo' => $ano,
                'bimestre' => $bimestre,
                'liberar_nota_aluno' => $liberarNota['valor'],
                'sigla' => $sigla['valor'],
            ]);
            $this->renomearQuadro($grupoId, $nome);

            foreach ($subeventos['itens'] as $i => $sub) {
                $blocoId = (int) ($sub['id'] ?? 0);
                $semana = $i + 1;
                if ($blocoId > 0 && isset($mapa[$blocoId])) {
                    $atual = $mapa[$blocoId];
                    $horaInicio = $sub['hora_inicio'] ?? $this->horaCurta($atual['hora_inicio'] ?? '');
                    $horaFim = $sub['hora_fim'] ?? $this->horaCurta($atual['hora_fim'] ?? '');
                    $tipoBloco = (int) ($atual['tipo_avaliacao_id'] ?? 0);
                    if ($tipoBloco <= 0) {
                        $tipoBloco = $tipoId;
                    }
                    $dadosUpdate = [
                        'titulo' => $sub['titulo'],
                        'descricao' => $atual['descricao'] ?? ($tipoData['descricao'] ?? null),
                        'data_prova' => $sub['data'],
                        'hora_inicio' => $horaInicio !== '' ? $horaInicio : ($config['hora_inicio'] ?? null),
                        'hora_fim' => $horaFim !== '' ? $horaFim : ($config['hora_fim'] ?? null),
                        'professores' => $sub['pares'],
                        'turmas' => $turmaIds,
                        'tipo_prova' => $config['tipo_prova'],
                        'formato_evento' => $config['formato'],
                        'configuracao_nota' => $config['configuracao'],
                        'prazo_entrega_professor' => $config['prazo'],
                        'liberar_gabarito' => 'imediatamente',
                        'ativo' => (int) ($atual['ativo'] ?? 1) ? 1 : 0,
                        'liberado' => (int) ($atual['liberado'] ?? 0) ? 1 : 0,
                        'visivel_no_portal_aluno' => $config['visivel_portal'],
                        'nota_unica_todas_materias' => $config['nota_unica'],
                        'ano_letivo' => $ano,
                        'bimestre' => $bimestre,
                        'tipo_avaliacao_id' => $tipoBloco > 0 ? $tipoBloco : null,
                        'semana' => $semana,
                    ];
                    if ($this->model->temColunaOrdemBloco()) {
                        $dadosUpdate['ordem'] = $i + 1;
                    }
                    $blocos->update($blocoId, $dadosUpdate);
                    $this->renomearColunaQuadro((int) ($atual['grupo_regras_marca_id'] ?? 0), $sub['titulo']);
                    $this->substituirAgendas($blocoId, $sub['agendas'] ?? []);
                    continue;
                }

                $dadosNovo = [
                    'titulo' => $sub['titulo'],
                    'descricao' => $tipoData['descricao'] ?? null,
                    'ano_letivo' => $ano,
                    'bimestre' => $bimestre,
                    'tipo_avaliacao_id' => $tipoId > 0 ? $tipoId : null,
                    'semana' => $semana,
                    'data_prova' => $sub['data'],
                    'hora_inicio' => $sub['hora_inicio'] ?? $config['hora_inicio'],
                    'hora_fim' => $sub['hora_fim'] ?? $config['hora_fim'],
                    'criado_por' => $usuarioId,
                    'professores' => $sub['pares'],
                    'turmas' => $turmaIds,
                    'tipo_prova' => $config['tipo_prova'],
                    'formato_evento' => $config['formato'],
                    'configuracao_nota' => $config['configuracao'],
                    'prazo_entrega_professor' => $config['prazo'],
                    'liberar_gabarito' => 'imediatamente',
                    'ativo' => 1,
                    'liberado' => 0,
                    'visivel_no_portal_aluno' => $config['visivel_portal'],
                    'nota_unica_todas_materias' => $config['nota_unica'],
                    'grupo_regras_notas_id' => $grupoId > 0 ? $grupoId : null,
                ];
                if ($this->model->temColunaOrdemBloco()) {
                    $dadosNovo['ordem'] = $i + 1;
                }
                $novoId = (int) $blocos->create($dadosNovo);
                if ($novoId <= 0) {
                    throw new \RuntimeException('Não foi possível incluir a data ' . $sub['titulo'] . '.');
                }
                $criados[] = $novoId;
                $this->model->vincularBloco($id, $novoId, $i + 1);
                $this->substituirAgendas($novoId, $sub['agendas'] ?? []);
            }

            foreach (array_keys($mapa) as $blocoId) {
                if (isset($vistos[$blocoId])) {
                    continue;
                }
                $blocos->delete($blocoId, $usuarioId);
            }
        } catch (Throwable $e) {
            $this->logarFalha($e, 'atualizar');
            try {
                $this->desfazerBlocos($criados, $usuarioId);
            } catch (Throwable $e2) {
                error_log('EventoAvaliativoService::atualizar (desfazer): ' . $e2->getMessage());
            }
            return ['success' => false, 'error' => $this->mensagemErro(
                $e,
                'Não foi possível salvar o evento. Confira professores, matérias e datas.'
            )];
        }

        $gravado = $this->gravarCalendario($id, $calendario);
        if (isset($gravado['error'])) {
            return ['success' => false, 'error' => $gravado['error']];
        }
        $alunosRec = $this->gravarAlunosRecuperacao($id, $bimestre, $turmaIds, $post);
        if (isset($alunosRec['error'])) {
            return ['success' => false, 'error' => $alunosRec['error']];
        }
        if (!empty($evento['rascunho'])) {
            $this->model->publicar($id);
        }

        return ['success' => true];
    }

    /**
     * Alunos das turmas, com a média do ciclo (se flagada no boletim) ou a menor nota do período.
     *
     * @param list<int> $turmaIds
     * @return array{
     *   media:float,
     *   escala_max?:float,
     *   media_ciclo_configurada?:bool,
     *   media_ciclo_pendente?:bool,
     *   media_ciclo_codigo?:?string,
     *   alunos:list<array{id:int,nome:string,turma_id:int,turma:string,nota:?float,abaixo:bool}>
     * }|array{error:string}
     */
    public function candidatosRecuperacao(int $ano, int $codigoPeriodo, array $turmaIds, int $regraId = 0, int $eventoId = 0): array
    {
        $turmaIds = array_values(array_unique(array_filter(array_map('intval', $turmaIds), static function (int $id): bool {
            return $id > 0;
        })));
        if ($ano < 2000 || $codigoPeriodo < RecuperacaoConfig::CODIGO_CICLO_BASE || $turmaIds === []) {
            return ['media' => 6.0, 'alunos' => []];
        }
        $periodoRec = $this->codigoDoPeriodoDaRecuperacao($codigoPeriodo);
        if ($periodoRec > 0) {
            // Decisão 27: na recuperação do período quem decide é a média do período da Regra.
            return $this->candidatosPelaMediaDoPeriodo($ano, $periodoRec, $codigoPeriodo, $turmaIds, $regraId, $eventoId);
        }
        $media = $this->mediaMinima($ano, $regraId);
        $escalaMax = $this->escalaMaximaPadrao($ano, $regraId);
        $periodos = $this->periodosDaRecuperacao($codigoPeriodo);
        $svcMediaCiclo = new MediaCicloRecuperacaoService();
        $mediaCiclo = $svcMediaCiclo->resolverNotas($ano, $codigoPeriodo, $turmaIds);
        $usarMediaCiclo = !empty($mediaCiclo['configurada']);
        $mediaCicloPendente = $usarMediaCiclo && !empty($mediaCiclo['pendente']);
        $mediaCicloMotivo = (string) ($mediaCiclo['motivo'] ?? ($usarMediaCiclo ? 'ok' : 'sem_metrica'));
        // Sem Média do Ciclo no boletim: não lista (pode salvar o evento sem vincular).
        if (!$usarMediaCiclo) {
            return [
                'media' => $media,
                'alunos' => [],
                'escala_max' => $escalaMax,
                'media_ciclo_configurada' => false,
                'media_ciclo_pendente' => false,
                'media_ciclo_codigo' => null,
                'media_ciclo_motivo' => $mediaCicloMotivo !== '' ? $mediaCicloMotivo : 'sem_metrica',
            ];
        }
        try {
            $rows = [];
            if ($this->tabelaExisteSimples('notas_tipo_finais')) {
                $rows = $this->linhasCandidatosRecuperacao($ano, $turmaIds, $periodos, false, $escalaMax);
            }
            if ($rows === [] && $this->tabelaExisteSimples('provas_blocos_notas_lancadas')) {
                $rows = $this->linhasCandidatosRecuperacao($ano, $turmaIds, $periodos, true, $escalaMax);
            }
        } catch (Throwable $e) {
            error_log('EventoAvaliativoService::candidatosRecuperacao: ' . $e->getMessage());
            return ['error' => 'Não foi possível listar os alunos desta recuperação.'];
        }
        $alunos = [];
        $vistos = [];
        foreach ($rows as $row) {
            $materiaId = (int) ($row['materia_id'] ?? 0);
            $alunoId = (int) ($row['id'] ?? 0);
            $notaNum = $svcMediaCiclo->notaAlunoMateria($mediaCiclo, $alunoId, $materiaId);
            // Sem média do ciclo calculada: usa a nota do período só para listar/sugerir abaixo.
            if ($notaNum === null && $mediaCicloPendente) {
                $notaPeriodo = $row['menor_nota'] ?? $row['nota'] ?? $row['nota_final'] ?? null;
                if (is_numeric($notaPeriodo)) {
                    $notaNum = round((float) $notaPeriodo, 2);
                }
            }
            $turmaId = (int) ($row['turma_lista_id'] ?? $row['turma_id'] ?? 0);
            $chave = $alunoId . '|' . $materiaId;
            $vistos[$chave] = true;
            $alunos[] = [
                'id' => $alunoId,
                'nome' => (string) ($row['nome'] ?? ''),
                'turma_id' => $turmaId,
                'turma' => (string) ($row['turma_nome'] ?? ''),
                'materia_id' => $materiaId,
                'materia' => (string) ($row['materia_nome'] ?? ''),
                'nota' => $notaNum,
                // Com média pendente a nota do período é só referência — não auto-marca abaixo.
                'abaixo' => !$mediaCicloPendente && $notaNum !== null && $notaNum < $media,
            ];
        }
        if (!$mediaCicloPendente) {
            $alunos = array_merge(
                $alunos,
                $this->linhasExtrasMediaCiclo($mediaCiclo, $vistos, $media, $turmaIds)
            );
        }
        return [
            'media' => $media,
            'alunos' => $alunos,
            'escala_max' => $escalaMax,
            'media_ciclo_configurada' => true,
            'media_ciclo_pendente' => $mediaCicloPendente,
            'media_ciclo_codigo' => $mediaCiclo['codigo'] ?? null,
            'media_ciclo_motivo' => $mediaCicloPendente ? $mediaCicloMotivo : 'ok',
        ];
    }

    /**
     * Decisão 27: candidatos pela média do período da Regra (antes da recuperação). A Média do
     * Ciclo do boletim vem só como informação (nota_ciclo). Com o evento: quem está na lista, e a
     * marca "acima da média após correção" de quem tem nota de recuperação e já passou da média.
     *
     * @param list<int> $turmaIds
     * @return array<string,mixed>
     */
    private function candidatosPelaMediaDoPeriodo(int $ano, int $periodo, int $codigoPeriodo, array $turmaIds, int $regraId, int $eventoId): array
    {
        $rec = new \App\Modulos\Fechamento\Services\RecuperacaoDoPeriodoService($this->db);
        $medias = [];
        try {
            foreach ($turmaIds as $turmaId) {
                foreach ($rec->mediasDoPeriodo($turmaId, $ano, $periodo) as $chave => $m) {
                    $medias[$chave] = $m + ['turma_id' => $turmaId];
                }
            }
        } catch (Throwable $e) {
            error_log('EventoAvaliativoService::candidatosPelaMediaDoPeriodo: ' . $e->getMessage());
            return ['error' => 'Não foi possível calcular a média do período desta recuperação.'];
        }
        $ciclo = [];
        $svcCiclo = new MediaCicloRecuperacaoService();
        try {
            $ciclo = $svcCiclo->resolverNotas($ano, $codigoPeriodo, $turmaIds);
        } catch (Throwable $e) {
            $ciclo = [];
        }
        $naLista = [];
        $comNota = [];
        $automatica = $eventoId > 0 && $this->eventoTemListaAutomatica($eventoId);
        if ($eventoId > 0) {
            foreach ($this->model->alunosDoEvento($eventoId) as $par) {
                $naLista[$par['aluno_id'] . '|' . $par['materia_id']] = (string) $par['motivo'];
            }
            $comNota = $rec->comNotaNoEvento($eventoId);
        }
        $alunoIds = [];
        $materiaIds = [];
        foreach ($medias as $m) {
            $alunoIds[(int) $m['aluno_id']] = true;
            $materiaIds[(int) $m['materia_id']] = true;
        }
        $nomesAluno = $this->mapaNomesAlunosTurmas(array_keys($alunoIds), $turmaIds);
        $nomesMateria = $this->mapaNomesMaterias(array_keys($materiaIds));
        $minima = null;
        $alunos = [];
        foreach ($medias as $chave => $m) {
            $info = $nomesAluno[(int) $m['aluno_id']] ?? null;
            if ($info === null) {
                continue;
            }
            $minima ??= (float) $m['minima'];
            $notaCiclo = !empty($ciclo['configurada']) ? $svcCiclo->notaAlunoMateria($ciclo, (int) $m['aluno_id'], (int) $m['materia_id']) : null;
            $alunos[] = [
                'id' => (int) $m['aluno_id'],
                'nome' => (string) ($info['nome'] ?? ''),
                'turma_id' => (int) ($info['turma_id'] ?? $m['turma_id']),
                'turma' => (string) ($info['turma'] ?? ''),
                'materia_id' => (int) $m['materia_id'],
                'materia' => (string) ($nomesMateria[(int) $m['materia_id']] ?? ''),
                'nota' => (float) $m['media'],
                'abaixo' => (bool) $m['abaixo'],
                'nota_ciclo' => $notaCiclo,
                'na_lista' => isset($naLista[$chave]),
                'motivo' => $naLista[$chave] ?? '',
                'marca' => isset($naLista[$chave]) && !$m['abaixo'] && isset($comNota[$chave])
                    ? \App\Modulos\Fechamento\Services\RecuperacaoDoPeriodoService::TEXTO_MARCA_ACIMA
                    : null,
            ];
        }

        return [
            'media' => $minima ?? $this->mediaMinima($ano, $regraId),
            'alunos' => $alunos,
            'escala_max' => $this->escalaMaximaPadrao($ano, $regraId),
            'criterio' => 'media_do_periodo',
            'lista_automatica' => $automatica,
            'media_ciclo_configurada' => !empty($ciclo['configurada']),
            'media_ciclo_pendente' => false,
            'media_ciclo_codigo' => $ciclo['codigo'] ?? null,
            'media_ciclo_motivo' => 'informacao',
        ];
    }

    /**
     * Pares aluno×matéria presentes na média do ciclo e ausentes das notas do período.
     *
     * @param array{notas?:array<string,float>} $mediaCiclo
     * @param array<string,bool> $vistos
     * @param list<int> $turmaIds
     * @return list<array{id:int,nome:string,turma_id:int,turma:string,materia_id:int,materia:string,nota:?float,abaixo:bool}>
     */
    private function linhasExtrasMediaCiclo(array $mediaCiclo, array $vistos, float $media, array $turmaIds): array
    {
        $mapa = is_array($mediaCiclo['notas'] ?? null) ? $mediaCiclo['notas'] : [];
        $faltantes = [];
        $alunoIds = [];
        $materiaIds = [];
        foreach ($mapa as $chave => $nota) {
            if (isset($vistos[$chave]) || !is_numeric($nota)) {
                continue;
            }
            $partes = explode('|', (string) $chave, 2);
            $alunoId = (int) ($partes[0] ?? 0);
            $materiaId = (int) ($partes[1] ?? 0);
            if ($alunoId <= 0 || $materiaId <= 0) {
                continue;
            }
            $faltantes[$chave] = (float) $nota;
            $alunoIds[$alunoId] = true;
            $materiaIds[$materiaId] = true;
        }
        if ($faltantes === []) {
            return [];
        }

        $nomesAluno = $this->mapaNomesAlunosTurmas(array_keys($alunoIds), $turmaIds);
        $nomesMateria = $this->mapaNomesMaterias(array_keys($materiaIds));
        $out = [];
        foreach ($faltantes as $chave => $notaNum) {
            $partes = explode('|', $chave, 2);
            $alunoId = (int) $partes[0];
            $materiaId = (int) $partes[1];
            $info = $nomesAluno[$alunoId] ?? null;
            if ($info === null) {
                continue;
            }
            $notaArred = round($notaNum, 2);
            $out[] = [
                'id' => $alunoId,
                'nome' => (string) ($info['nome'] ?? ''),
                'turma_id' => (int) ($info['turma_id'] ?? 0),
                'turma' => (string) ($info['turma'] ?? ''),
                'materia_id' => $materiaId,
                'materia' => (string) ($nomesMateria[$materiaId] ?? ''),
                'nota' => $notaArred,
                'abaixo' => $notaArred < $media,
            ];
        }

        return $out;
    }

    /**
     * @param list<int> $alunoIds
     * @param list<int> $turmaIds
     * @return array<int,array{nome:string,turma_id:int,turma:string}>
     */
    private function mapaNomesAlunosTurmas(array $alunoIds, array $turmaIds): array
    {
        $alunoIds = array_values(array_unique(array_filter(array_map('intval', $alunoIds))));
        $turmaIds = array_values(array_unique(array_filter(array_map('intval', $turmaIds))));
        if ($alunoIds === [] || $turmaIds === []) {
            return [];
        }
        $params = [];
        $phAluno = [];
        foreach ($alunoIds as $i => $id) {
            $k = 'a' . $i;
            $phAluno[] = ':' . $k;
            $params[$k] = $id;
        }
        $phTurma = [];
        foreach ($turmaIds as $i => $id) {
            $k = 't' . $i;
            $phTurma[] = ':' . $k;
            $params[$k] = $id;
        }
        try {
            $rows = $this->db->fetchAll(
                'SELECT a.id, a.nome, t.id AS turma_id, t.nome AS turma_nome
                   FROM alunos a
                   INNER JOIN turmas t ON t.id = a.turma_id
                  WHERE a.id IN (' . implode(', ', $phAluno) . ')
                    AND a.turma_id IN (' . implode(', ', $phTurma) . ')',
                $params
            ) ?: [];
        } catch (Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $out[$id] = [
                'nome' => (string) ($row['nome'] ?? ''),
                'turma_id' => (int) ($row['turma_id'] ?? 0),
                'turma' => (string) ($row['turma_nome'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * @param list<int> $materiaIds
     * @return array<int,string>
     */
    private function mapaNomesMaterias(array $materiaIds): array
    {
        $materiaIds = array_values(array_unique(array_filter(array_map('intval', $materiaIds))));
        if ($materiaIds === []) {
            return [];
        }
        $params = [];
        $ph = [];
        foreach ($materiaIds as $i => $id) {
            $k = 'm' . $i;
            $ph[] = ':' . $k;
            $params[$k] = $id;
        }
        try {
            $rows = $this->db->fetchAll(
                'SELECT id, nome FROM materias WHERE id IN (' . implode(', ', $ph) . ')',
                $params
            ) ?: [];
        } catch (Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $out[$id] = (string) ($row['nome'] ?? '');
            }
        }

        return $out;
    }

    /**
     * Por matéria: se a regra é 0–100 e aquela matéria só tem notas ≤ 10
     * (lançamento antigo), multiplica por 10. Assim uma matéria já em 0–100
     * não impede a conversão das demais.
     *
     * @param list<array<string,mixed>> $rows
     * @return array<int,float> materia_id => fator
     */
    private function fatoresAjusteEscalaPorMateria(array $rows, float $escalaMax): array
    {
        if ($escalaMax < 100.0 || $rows === []) {
            return [];
        }
        $maxPorMateria = [];
        foreach ($rows as $row) {
            $materiaId = (int) ($row['materia_id'] ?? 0);
            if ($materiaId <= 0) {
                continue;
            }
            $bruta = $row['menor_nota'] ?? null;
            if ($bruta === null || $bruta === '') {
                continue;
            }
            $valor = (float) $bruta;
            if (!isset($maxPorMateria[$materiaId]) || $valor > $maxPorMateria[$materiaId]) {
                $maxPorMateria[$materiaId] = $valor;
            }
        }
        $fatores = [];
        foreach ($maxPorMateria as $materiaId => $maxNota) {
            $fatores[$materiaId] = ($maxNota <= 10.0 + 0.001) ? 10.0 : 1.0;
        }

        return $fatores;
    }

    /**
     * @param list<int> $turmaIds
     * @param list<int> $periodos
     * @return list<array<string,mixed>>
     */
    private function linhasCandidatosRecuperacao(
        int $ano,
        array $turmaIds,
        array $periodos,
        bool $usarNotasLancadas,
        float $escalaRegra = 10.0
    ): array {
        $params = ['ano' => $ano, 'ano_mat' => $ano];
        $turmasPh = [];
        $turmasMateria = [];
        $turmasNota = [];
        $turmasAluno = [];
        foreach ($turmaIds as $i => $turmaId) {
            $chave = 't' . $i;
            $chaveMat = 'mt' . $i;
            $chaveNota = 'nt' . $i;
            $chaveAluno = 'at' . $i;
            $turmasPh[] = ':' . $chave;
            $turmasMateria[] = ':' . $chaveMat;
            $turmasNota[] = ':' . $chaveNota;
            $turmasAluno[] = ':' . $chaveAluno;
            $params[$chave] = $turmaId;
            $params[$chaveMat] = $turmaId;
            $params[$chaveNota] = $turmaId;
            $params[$chaveAluno] = $turmaId;
        }
        $inTurmas = implode(', ', $turmasPh);
        $inTurmasMat = implode(', ', $turmasMateria);
        $inTurmasNota = implode(', ', $turmasNota);
        $inTurmasAluno = implode(', ', $turmasAluno);

        $filtroPeriodoMaterias = '';
        $filtroPeriodoNotas = '';
        if ($periodos !== []) {
            $periodosNota = [];
            $periodosMateria = [];
            foreach ($periodos as $i => $periodo) {
                $chaveNota = 'pn' . $i;
                $chaveMateria = 'pm' . $i;
                $periodosNota[] = ':' . $chaveNota;
                $periodosMateria[] = ':' . $chaveMateria;
                $params[$chaveNota] = $periodo;
                $params[$chaveMateria] = $periodo;
            }
            $inPeriodoNota = implode(', ', $periodosNota);
            $inPeriodoMat = implode(', ', $periodosMateria);
            if ($usarNotasLancadas) {
                $filtroPeriodoMaterias = ' AND pb2.bimestre IN (' . $inPeriodoMat . ')';
                $filtroPeriodoNotas = ' AND pb.bimestre IN (' . $inPeriodoNota . ')';
            } else {
                $filtroPeriodoMaterias = ' AND n2.periodo IN (' . $inPeriodoMat . ')';
                $filtroPeriodoNotas = ' AND n.periodo IN (' . $inPeriodoNota . ')';
            }
        }

        $temMatricula = $this->tabelaExisteSimples('matricula');
        $sqlAlunos = 'SELECT a0.id AS aluno_id, a0.nome, tv.id AS turma_id, tv.nome AS turma_nome
                        FROM alunos a0
                        INNER JOIN turmas tv ON tv.id = a0.turma_id
                       WHERE a0.turma_id IN (' . $inTurmasAluno . ')
                         AND a0.ativo = 1
                         AND (a0.status IS NULL OR a0.status IN (\'ACTIVE\', \'PENDING\'))';
        if ($temMatricula) {
            $sqlAlunos .= '
                       UNION
                      SELECT a1.id AS aluno_id, a1.nome, tm.id AS turma_id, tm.nome AS turma_nome
                        FROM matricula m
                        INNER JOIN alunos a1 ON a1.id = m.aluno_id
                        INNER JOIN turmas tm ON tm.id = m.turma_id
                       WHERE m.turma_id IN (' . $inTurmas . ')
                         AND m.status = \'ativa\'
                         AND m.data_saida IS NULL
                         AND a1.ativo = 1
                         AND (a1.status IS NULL OR a1.status IN (\'ACTIVE\', \'PENDING\'))';
        }

        $converterEscala = $escalaRegra >= 100.0 && $this->colunaEscalaMaxTipoExiste();
        $exprNotaFinal = $converterEscala
            ? 'CASE WHEN COALESCE(pta.escala_max, 10) <= 10.001 THEN n.nota_final * 10 ELSE n.nota_final END'
            : 'n.nota_final';
        $exprNotaLancada = $converterEscala
            ? 'CASE WHEN COALESCE(pta.escala_max, 10) <= 10.001 THEN n.nota * 10 ELSE n.nota END'
            : 'n.nota';
        $joinTipoFinal = $converterEscala
            ? ' LEFT JOIN provas_tipos_avaliacao pta ON pta.id = n.tipo_avaliacao_id AND pta.deleted_at IS NULL'
            : '';
        $joinTipoBloco = $converterEscala
            ? ' LEFT JOIN provas_tipos_avaliacao pta ON pta.id = pb.tipo_avaliacao_id AND pta.deleted_at IS NULL'
            : '';

        if ($usarNotasLancadas) {
            $sqlMaterias = 'SELECT DISTINCT n2.materia_id
                              FROM provas_blocos_notas_lancadas n2
                              INNER JOIN provas_blocos pb2 ON pb2.id = n2.bloco_id AND pb2.deleted_at IS NULL
                             WHERE pb2.ano_letivo = :ano_mat
                               AND n2.turma_id IN (' . $inTurmasMat . ')
                               AND n2.materia_id > 0
                               AND n2.nota IS NOT NULL' . $filtroPeriodoMaterias;
            $joinNota = 'LEFT JOIN (
                            SELECT n.aluno_id, n.materia_id, n.turma_id, MIN(' . $exprNotaLancada . ') AS menor_nota
                              FROM provas_blocos_notas_lancadas n
                              INNER JOIN provas_blocos pb ON pb.id = n.bloco_id AND pb.deleted_at IS NULL'
                              . $joinTipoBloco . '
                             WHERE pb.ano_letivo = :ano
                               AND n.turma_id IN (' . $inTurmasNota . ')
                               AND n.nota IS NOT NULL' . $filtroPeriodoNotas . '
                             GROUP BY n.aluno_id, n.materia_id, n.turma_id
                         ) n ON n.aluno_id = aluno_turma.aluno_id
                            AND n.materia_id = mat.id
                            AND n.turma_id = aluno_turma.turma_id';
        } else {
            $sqlMaterias = 'SELECT DISTINCT n2.materia_id
                              FROM notas_tipo_finais n2
                             WHERE n2.ano_letivo = :ano_mat
                               AND n2.turma_id IN (' . $inTurmasMat . ')
                               AND n2.materia_id > 0' . $filtroPeriodoMaterias;
            $joinNota = 'LEFT JOIN (
                            SELECT n.aluno_id, n.materia_id, n.turma_id, MIN(' . $exprNotaFinal . ') AS menor_nota
                              FROM notas_tipo_finais n'
                              . $joinTipoFinal . '
                             WHERE n.ano_letivo = :ano
                               AND n.turma_id IN (' . $inTurmasNota . ')' . $filtroPeriodoNotas . '
                             GROUP BY n.aluno_id, n.materia_id, n.turma_id
                         ) n ON n.aluno_id = aluno_turma.aluno_id
                            AND n.materia_id = mat.id
                            AND n.turma_id = aluno_turma.turma_id';
        }

        $sql = 'SELECT aluno_turma.aluno_id AS id, aluno_turma.nome AS nome,
                       aluno_turma.turma_id AS turma_lista_id, aluno_turma.turma_nome AS turma_nome,
                       mat.id AS materia_id, mat.nome AS materia_nome, n.menor_nota
                  FROM (' . $sqlAlunos . ') aluno_turma
                  INNER JOIN (
                        ' . $sqlMaterias . '
                  ) materias_periodo ON 1 = 1
                  INNER JOIN materias mat ON mat.id = materias_periodo.materia_id
                  ' . $joinNota . '
                 ORDER BY mat.nome ASC, aluno_turma.turma_nome ASC, aluno_turma.nome ASC';

        return $this->db->fetchAll($sql, $params) ?: [];
    }

    private function tabelaExisteSimples(string $tabela): bool
    {
        if (!preg_match('/^[a-z0-9_]+$/i', $tabela)) {
            return false;
        }
        try {
            return $this->db->fetch('SHOW TABLES LIKE \'' . $tabela . '\'') !== false;
        } catch (Throwable $e) {
            return false;
        }
    }

    private function colunaEscalaMaxTipoExiste(): bool
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        try {
            $row = $this->db->fetch(
                'SELECT 1 AS ok FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_NAME = :t AND COLUMN_NAME = :c LIMIT 1',
                ['t' => 'provas_tipos_avaliacao', 'c' => 'escala_max']
            );
            $cache = !empty($row['ok']);
        } catch (Throwable $e) {
            $cache = false;
        }

        return $cache;
    }

    /**
     * @param list<int> $turmaIds
     * @param array<string,mixed> $post
     * @return array{ok:bool}|array{error:string}
     */
    private function gravarAlunosRecuperacao(int $eventoId, int $codigoPeriodo, array $turmaIds, array $post): array
    {
        if ($codigoPeriodo < RecuperacaoConfig::CODIGO_CICLO_BASE) {
            return ['ok' => true];
        }
        if ($this->eventoTemListaAutomatica($eventoId)) {
            return $this->gravarMudancaNaListaAutomatica($eventoId, $turmaIds, $post);
        }
        if (empty($post['definir_alunos_recuperacao'])) {
            if ($this->model->tabelaAlunosPronta()) {
                $this->model->limparAlunos($eventoId);
            }
            return ['ok' => true];
        }
        if (!$this->model->colunaMateriaPronta()) {
            return ['error' => 'Rode a migration 2026_10_29_eventos_avaliativos_alunos_materia.sql no painel Master.'];
        }
        $pares = $this->paresRecuperacao($post['alunos_recuperacao'] ?? []);
        if ($pares === []) {
            return ['error' => 'Marque pelo menos um aluno da recuperação.'];
        }
        $permitidas = array_fill_keys($turmaIds, true);
        $placeholders = [];
        $params = [];
        $alunosPedidos = [];
        foreach ($pares as $i => $par) {
            $chave = 'a' . $i;
            $placeholders[] = ':' . $chave;
            $params[$chave] = $par[0];
            $alunosPedidos[$par[0]] = true;
        }
        $rows = $this->db->fetchAll(
            'SELECT id, turma_id FROM alunos WHERE id IN (' . implode(', ', $placeholders) . ')',
            $params
        );
        $turmaDoAluno = [];
        foreach ($rows ?: [] as $row) {
            $alunoId = (int) ($row['id'] ?? 0);
            $turmaId = (int) ($row['turma_id'] ?? 0);
            if ($alunoId > 0 && isset($permitidas[$turmaId])) {
                $turmaDoAluno[$alunoId] = $turmaId;
            }
        }
        $validos = [];
        foreach ($pares as $par) {
            if (isset($turmaDoAluno[$par[0]])) {
                $validos[] = $par;
            }
        }
        if (count($validos) !== count($pares) || count($turmaDoAluno) !== count($alunosPedidos)) {
            return ['error' => 'Os alunos da recuperação precisam estar nas turmas deste evento.'];
        }
        $motivos = is_array($post['motivo_recuperacao'] ?? null) ? $post['motivo_recuperacao'] : [];
        foreach ($validos as $i => $par) {
            $chave = $par[0] . ':' . $par[1];
            $validos[$i][2] = trim((string) ($motivos[$chave] ?? ''));
        }
        $this->model->substituirPares($eventoId, $validos);
        return ['ok' => true];
    }

    /**
     * @param mixed $raw
     * @return list<array{0:int,1:int}>
     */
    private function paresRecuperacao($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $pares = [];
        foreach ($raw as $item) {
            $partes = explode(':', trim((string) $item), 2);
            $alunoId = (int) ($partes[0] ?? 0);
            $materiaId = (int) ($partes[1] ?? 0);
            if ($alunoId <= 0 || $materiaId <= 0) {
                continue;
            }
            $pares[$alunoId . ':' . $materiaId] = [$alunoId, $materiaId];
        }
        return array_values($pares);
    }

    private function mediaMinima(int $ano, int $regraId): float
    {
        try {
            if ($regraId > 0) {
                $row = $this->db->fetch(
                    'SELECT media_minima FROM regras_academicas WHERE id = :id LIMIT 1',
                    ['id' => $regraId]
                );
            } else {
                $row = $this->db->fetch(
                    'SELECT media_minima FROM regras_academicas WHERE ano_letivo = :ano ORDER BY id ASC LIMIT 1',
                    ['ano' => $ano]
                );
            }
        } catch (Throwable $e) {
            return 6.0;
        }
        if (!is_array($row)) {
            return 6.0;
        }
        $media = $row['media_minima'] ?? null;
        if (!is_numeric($media)) {
            return 6.0;
        }
        return (float) $media;
    }

    /**
     * Teto numérico padrão (10 ou 100) conforme a escala da regra de aprovação.
     */
    public function escalaMaximaPadrao(int $ano, int $regraId = 0): float
    {
        try {
            $coluna = $this->db->fetch(
                'SELECT 1 AS ok FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c LIMIT 1',
                ['t' => 'regras_academicas', 'c' => 'escala']
            );
            if (empty($coluna['ok'])) {
                return 10.0;
            }
            if ($regraId > 0) {
                $row = $this->db->fetch(
                    'SELECT escala FROM regras_academicas WHERE id = :id LIMIT 1',
                    ['id' => $regraId]
                );
            } else {
                $row = $this->db->fetch(
                    'SELECT escala FROM regras_academicas WHERE ano_letivo = :ano ORDER BY id ASC LIMIT 1',
                    ['ano' => $ano]
                );
            }
            if (!is_array($row)) {
                return 10.0;
            }
            $escala = (string) ($row['escala'] ?? '10');
            $max = EscalaNota::maximo($escala);

            return $max !== null ? (float) $max : 10.0;
        } catch (Throwable $e) {
            return 10.0;
        }
    }

    /**
     * Teto efetivo para lançamento: tipo do evento/bloco, com fallback da regra
     * quando o tipo ficou no DEFAULT 10 (creates antigos). Opcionalmente corrige o tipo.
     *
     * @param array<string,mixed> $blocoOuEvento provas_blocos ou eventos_avaliativos
     */
    public function escalaMaximaDoBlocoOuEvento(array $blocoOuEvento, bool $corrigirTipo = true): float
    {
        $tipoId = (int) ($blocoOuEvento['tipo_avaliacao_id'] ?? 0);
        $ano = (int) ($blocoOuEvento['ano_letivo'] ?? 0);
        $eventoId = (int) ($blocoOuEvento['evento_avaliativo_id'] ?? 0);

        if ($eventoId > 0) {
            $evento = $this->model->findById($eventoId);
            if (is_array($evento)) {
                $tipoEvento = (int) ($evento['tipo_avaliacao_id'] ?? 0);
                if ($tipoEvento > 0) {
                    $tipoId = $tipoEvento;
                }
                $anoEvento = (int) ($evento['ano_letivo'] ?? 0);
                if ($anoEvento > 0) {
                    $ano = $anoEvento;
                }
            }
        }

        return $this->escalaMaximaEfetiva($tipoId, $ano, 0, $corrigirTipo);
    }

    /**
     * Resolve escala do tipo + regra (mesma lógica da tela de edição).
     */
    public function escalaMaximaEfetiva(int $tipoId, int $ano, int $regraId = 0, bool $corrigirTipo = false): float
    {
        $padrao = $ano > 0 ? $this->escalaMaximaPadrao($ano, $regraId) : 10.0;
        $max = $padrao;

        if ($tipoId > 0) {
            $tipo = (new ExamEvaluationType())->findById($tipoId);
            if (is_array($tipo) && array_key_exists('escala_max', $tipo) && $tipo['escala_max'] !== null && $tipo['escala_max'] !== '') {
                $bruta = $tipo['escala_max'];
                if (is_string($bruta)) {
                    $bruta = str_replace(',', '.', trim($bruta));
                }
                if (is_numeric($bruta)) {
                    $salva = round((float) $bruta, 2);
                    if ($salva > 0) {
                        $max = $salva;
                    }
                }
            }
        }

        // Create antigo gravava DEFAULT 10 mesmo com a regra em 100.
        if (abs($max - 10.0) < 0.001 && abs($padrao - 10.0) > 0.001) {
            $max = $padrao;
            if ($corrigirTipo && $tipoId > 0) {
                try {
                    (new ExamEvaluationType())->definirEscalaMax($tipoId, $padrao);
                } catch (Throwable $e) {
                    // Não bloqueia o lançamento se a correção falhar.
                }
            }
        }

        if ($max <= 0) {
            return 10.0;
        }
        if ($max > 100) {
            return 100.0;
        }

        return $max;
    }

    /**
     * @return list<int>
     */
    /** Decisão 27: número do período da recuperação do período (ciclo), ou 0. */
    private function codigoDoPeriodoDaRecuperacao(int $codigo): int
    {
        if (!\App\Core\PadraoEduca::ativo()) {
            return 0; // escopo do Item 2: sem o padrão Educa, a recuperação segue a Média do Ciclo, como era
        }
        if ($codigo >= RecuperacaoConfig::CODIGO_CICLO_BASE + 1 && $codigo < RecuperacaoConfig::CODIGO_PAR_BASE) {
            return $codigo - RecuperacaoConfig::CODIGO_CICLO_BASE;
        }

        return 0;
    }

    private function recuperacaoAutomaticaPronta(): bool
    {
        if (!\App\Core\PadraoEduca::ativo()) {
            return false;
        }
        try {
            return (bool) $this->db->fetch("SHOW COLUMNS FROM eventos_avaliativos LIKE 'lista_automatica'")
                && $this->model->colunaMateriaPronta();
        } catch (Throwable $e) {
            return false;
        }
    }

    public function eventoTemListaAutomatica(int $eventoId): bool
    {
        if ($eventoId <= 0 || !$this->recuperacaoAutomaticaPronta()) {
            return false;
        }
        $row = $this->db->fetch('SELECT lista_automatica FROM eventos_avaliativos WHERE id = :id', ['id' => $eventoId]);

        return (int) ($row['lista_automatica'] ?? 0) === 1;
    }

    /**
     * @return array{ano:int,periodo:int,turmas:list<int>,materias:array<int,bool>,congelada:bool,congeladas:array<int,bool>,alunos_congelados:array<int,bool>}|null
     */
    private function contextoDaListaAutomatica(int $eventoId): ?array
    {
        $evento = $this->db->fetch('SELECT ano_letivo, bimestre FROM eventos_avaliativos WHERE id = :id', ['id' => $eventoId]);
        $ano = (int) ($evento['ano_letivo'] ?? 0);
        $periodo = $this->codigoDoPeriodoDaRecuperacao((int) ($evento['bimestre'] ?? 0));
        if ($ano <= 0 || $periodo <= 0) {
            return null;
        }
        $turmas = $this->turmasDoEvento($eventoId);
        $materias = [];
        foreach ($this->db->fetchAll(
            'SELECT DISTINCT pbp.materia_id FROM provas_blocos_professores pbp
             INNER JOIN provas_blocos pb ON pb.id = pbp.bloco_id
             WHERE pb.evento_avaliativo_id = :id AND pb.deleted_at IS NULL',
            ['id' => $eventoId]
        ) ?: [] as $r) {
            $materias[(int) $r['materia_id']] = true;
        }
        // Regra 3 e ajuste 3: o período homologado congela a lista daquela turma; as outras seguem.
        $congeladas = [];
        $alunosCongelados = [];
        try {
            $fp = new \App\Modulos\Fechamento\Models\FechamentoPeriodo();
            $tipo = (string) (\App\Core\PeriodoLetivo::doAno($ano)['tipo'] ?? \App\Core\PeriodoLetivo::tipoPadrao());
            $resultado = null;
            foreach ($turmas as $t) {
                if (!$fp->estaTravado((int) $t, $ano, $tipo, $periodo)) {
                    continue;
                }
                $congeladas[(int) $t] = true;
                $resultado ??= new \App\Modulos\Fechamento\Models\ResultadoAcademico();
                foreach ($resultado->alunosDaTurma((int) $t, $ano) as $aluno) {
                    $alunosCongelados[(int) ($aluno['id'] ?? $aluno['aluno_id'] ?? 0)] = true;
                }
            }
        } catch (Throwable $e) {
            $congeladas = [];
            $alunosCongelados = [];
        }
        unset($alunosCongelados[0]);
        $turmasInt = array_map('intval', $turmas);

        return [
            'ano' => $ano, 'periodo' => $periodo, 'turmas' => $turmasInt, 'materias' => $materias,
            'congelada' => $turmasInt !== [] && count($congeladas) === count($turmasInt),
            'congeladas' => $congeladas,
            'alunos_congelados' => $alunosCongelados,
        ];
    }

    /**
     * Decisão 27: refaz a lista automática pela média do período da Regra (abaixoDaMediaNoPeriodo),
     * sem tirar quem tem nota de recuperação lançada nem quem foi posto à mão, e sem repor quem a
     * coordenação tirou. Período homologado: não mexe.
     *
     * @return array{ok:bool,congelada?:bool,entraram?:int,sairam?:int}
     */
    public function sincronizarListaAutomatica(int $eventoId, int $usuarioId = 0): array
    {
        if (!$this->eventoTemListaAutomatica($eventoId)) {
            return ['ok' => true];
        }
        $ctx = $this->contextoDaListaAutomatica($eventoId);
        if ($ctx === null) {
            return ['ok' => true];
        }
        if ($ctx['congelada']) {
            return ['ok' => true, 'congelada' => true];
        }
        $rec = new \App\Modulos\Fechamento\Services\RecuperacaoDoPeriodoService($this->db);
        $abaixo = [];
        foreach ($ctx['turmas'] as $turmaId) {
            if (isset($ctx['congeladas'][$turmaId])) {
                continue;
            }
            foreach ($rec->abaixoDaMediaNoPeriodo($turmaId, $ctx['ano'], $ctx['periodo']) as $chave => $m) {
                if ($ctx['materias'] === [] || isset($ctx['materias'][(int) $m['materia_id']])) {
                    $abaixo[$chave] = $m;
                }
            }
        }
        $atuais = [];
        foreach ($this->model->alunosDoEvento($eventoId) as $par) {
            $atuais[$par['aluno_id'] . '|' . $par['materia_id']] = (string) $par['motivo'];
        }
        $r = \App\Modulos\Fechamento\Services\RecuperacaoDoPeriodoService::sincronizarPorTurma($abaixo, $atuais, $rec->comNotaNoEvento($eventoId), $rec->tiradosAMao($eventoId), $ctx['alunos_congelados']);
        if ($r['entraram'] === [] && $r['sairam'] === []) {
            return ['ok' => true, 'entraram' => 0, 'sairam' => 0];
        }
        $pares = [];
        foreach ($r['lista'] as $chave => $item) {
            [$a, $m] = array_map('intval', explode('|', $chave, 2));
            $pares[] = [$a, $m, mb_substr($item['motivo'], 0, 255)];
        }
        $this->model->substituirPares($eventoId, $pares);
        foreach ($r['entraram'] as $chave) {
            $rec->registrar($eventoId, $chave, 'entrou_automatico', (string) $r['lista'][$chave]['motivo'], $usuarioId);
        }
        foreach ($r['sairam'] as $chave) {
            $rec->registrar($eventoId, $chave, 'saiu_automatico', 'média do período atingiu a mínima, sem nota de recuperação', $usuarioId);
        }

        return ['ok' => true, 'entraram' => count($r['entraram']), 'sairam' => count($r['sairam'])];
    }

    /**
     * Regra 2: pôr ou tirar aluno de uma lista automática pede motivo e vai para o log.
     * Regra 3: período homologado não muda.
     *
     * @param list<int> $turmaIds
     * @param array<string,mixed> $post
     * @return array{ok:bool}|array{error:string}
     */
    private function gravarMudancaNaListaAutomatica(int $eventoId, array $turmaIds, array $post): array
    {
        $atuais = [];
        foreach ($this->model->alunosDoEvento($eventoId) as $par) {
            $atuais[$par['aluno_id'] . '|' . $par['materia_id']] = (string) $par['motivo'];
        }
        $pedidos = [];
        if (!empty($post['definir_alunos_recuperacao'])) {
            foreach ($this->paresRecuperacao($post['alunos_recuperacao'] ?? []) as $par) {
                $pedidos[$par[0] . '|' . $par[1]] = true;
            }
        } else {
            $pedidos = array_fill_keys(array_keys($atuais), true);
        }
        $motivo = trim((string) ($post['motivo_alteracao_lista'] ?? ''));
        $erro = \App\Modulos\Fechamento\Services\RecuperacaoDoPeriodoService::validarMudancaManual(array_keys($atuais), array_keys($pedidos), $motivo);
        if ($erro !== null) {
            return ['error' => $erro];
        }
        $postos = array_diff(array_keys($pedidos), array_keys($atuais));
        $tirados = array_diff(array_keys($atuais), array_keys($pedidos));
        if ($postos === [] && $tirados === []) {
            $this->sincronizarListaAutomatica($eventoId);
            return ['ok' => true];
        }
        $ctx = $this->contextoDaListaAutomatica($eventoId);
        if ($ctx !== null && \App\Modulos\Fechamento\Services\RecuperacaoDoPeriodoService::mudancasEmTurmaCongelada(array_keys($atuais), array_keys($pedidos), $ctx['alunos_congelados']) !== []) {
            return ['error' => 'O período desta recuperação está homologado numa das turmas: a lista dessa turma não muda mais.'];
        }
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $pares = [];
        foreach (array_keys($pedidos) as $chave) {
            [$a, $m] = array_map('intval', explode('|', $chave, 2));
            $pares[] = [$a, $m, mb_substr($atuais[$chave] ?? ('Posto pela coordenação: ' . $motivo), 0, 255)];
        }
        $this->model->substituirPares($eventoId, $pares);
        $rec = new \App\Modulos\Fechamento\Services\RecuperacaoDoPeriodoService($this->db);
        foreach ($postos as $chave) {
            $rec->registrar($eventoId, $chave, 'posto', $motivo, $usuarioId);
        }
        foreach ($tirados as $chave) {
            $rec->registrar($eventoId, $chave, 'tirado', $motivo, $usuarioId);
        }
        $this->sincronizarListaAutomatica($eventoId, $usuarioId);

        return ['ok' => true];
    }

    private function periodosDaRecuperacao(int $codigo): array
    {
        if ($codigo >= RecuperacaoConfig::CODIGO_CICLO_BASE + 1 && $codigo < RecuperacaoConfig::CODIGO_PAR_BASE) {
            return [$codigo - RecuperacaoConfig::CODIGO_CICLO_BASE];
        }
        if ($codigo > RecuperacaoConfig::CODIGO_PAR_BASE && $codigo < RecuperacaoConfig::CODIGO_FINAL) {
            $par = $codigo - RecuperacaoConfig::CODIGO_PAR_BASE;
            $inicio = (($par - 1) * 2) + 1;
            return [$inicio, $inicio + 1];
        }
        return [];
    }

    /**
     * @param array<string,mixed> $post
     * @return array{formato:string,configuracao:string,tipo_prova:string,visivel_portal:int,nota_unica:int,prazo:?string,hora_inicio:?string,hora_fim:?string,professor_opcional:bool,exige_questoes:bool}|array{error:string}
     */
    private function normalizarConfig(array $post): array
    {
        $canal = (string) ($post['canal_origem'] ?? '');
        if ($canal === 'online') {
            $formato = 'online_questoes';
        } elseif ($canal === 'impressa') {
            $formato = 'prova_impressa';
        } elseif ($canal === 'offline') {
            $formato = 'lancamento_nota';
        } else {
            $formato = (string) ($post['formato_evento'] ?? 'lancamento_nota');
            if (!in_array($formato, ['online_questoes', 'lancamento_nota', 'prova_impressa'], true)) {
                $formato = 'lancamento_nota';
            }
        }
        if (
            $formato === 'prova_impressa'
            && empty($post['_permitir_prova_impressa_existente'])
            && !\App\Core\LayoutHelper::isModuleEnabled('prova_impressa')
        ) {
            return ['error' => 'O módulo Prova Impressa está desativado para esta escola.'];
        }
        $configuracao = (string) ($post['configuracao_nota'] ?? 'professor_por_questao');
        if (!in_array($configuracao, ['professor_por_questao', 'coordenacao_calcula'], true)) {
            $configuracao = 'professor_por_questao';
        }
        $tipoProva = (string) ($post['tipo_prova'] ?? 'original');
        if (!in_array($tipoProva, ['original', 'substitutiva'], true)) {
            $tipoProva = 'original';
        }

        $professorOpcional = $configuracao === 'coordenacao_calcula';
        $exigePrazo = $configuracao === 'professor_por_questao';
        $prazo = null;
        if ($exigePrazo) {
            $prazo = $this->normalizarDataHora((string) ($post['prazo_entrega_professor'] ?? ''));
            if ($prazo === null) {
                return ['error' => 'Informe o prazo para o professor.'];
            }
        }

        $horaInicio = $this->normalizarHora((string) ($post['hora_inicio'] ?? ''));
        $horaFim = $this->normalizarHora((string) ($post['hora_fim'] ?? ''));
        $comProva = $formato === 'online_questoes' || $formato === 'prova_impressa';
        if ($comProva && ($horaInicio !== null || $horaFim !== null) && ($horaInicio === null || $horaFim === null || $horaInicio >= $horaFim)) {
            return ['error' => $formato === 'prova_impressa'
                ? 'Informe o horário de início e de término da prova impressa.'
                : 'Informe o horário de início e de término da prova online.'];
        }

        return [
            'formato' => $formato,
            'configuracao' => $configuracao,
            'tipo_prova' => $tipoProva,
            'visivel_portal' => $formato === 'online_questoes' && !empty($post['visivel_no_portal_aluno']) ? 1 : 0,
            'nota_unica' => ($formato === 'lancamento_nota' && $configuracao === 'coordenacao_calcula' && !empty($post['nota_unica_todas_materias'])) ? 1 : 0,
            'prazo' => $prazo,
            'hora_inicio' => $horaInicio,
            'hora_fim' => $horaFim,
            'professor_opcional' => $professorOpcional,
            'exige_questoes' => $comProva && $configuracao === 'professor_por_questao',
        ];
    }

    /**
     * @param mixed $raw
     * @param mixed $paresPadrao
     * @param list<int> $turmasEvento
     * @param array<int,bool> $professoresValidos
     * @param array<int,bool> $materiasValidas
     * @return array{itens:list<array{titulo:string,data:string,hora_inicio:?string,hora_fim:?string,pares:list<array{professor_id:?int,materia_id:int,turmas:list<int>,quantidade_questoes?:int}>}>}|array{error:string}
     */
    private function normalizarSubeventos($raw, $paresPadrao, array $turmasEvento, bool $professorOpcional, bool $exigeQuestoes, array $professoresValidos, array $materiasValidas, bool $exigeHorario = false): array
    {
        if (!is_array($raw)) {
            return ['error' => 'Inclua pelo menos um sub-evento, com nome e data.'];
        }
        $permitidas = array_fill_keys($turmasEvento, true);
        $padrao = $this->normalizarPares($paresPadrao, 'Professores e matérias', $permitidas, $professorOpcional, $exigeQuestoes, $professoresValidos, $materiasValidas);
        if (isset($padrao['error'])) {
            return $padrao;
        }
        $itens = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $titulo = trim((string) ($row['titulo'] ?? ''));
            $data = trim((string) ($row['data'] ?? ''));
            if ($titulo === '' && $data === '') {
                continue;
            }
            if ($titulo === '') {
                return ['error' => 'Todo sub-evento precisa de um nome.'];
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
                return ['error' => 'Informe a data de "' . $titulo . '".'];
            }
            if (!empty($row['ajuste_proprio'])) {
                $pares = $this->normalizarPares($row['pares'] ?? [], $titulo, $permitidas, $professorOpcional, $exigeQuestoes, $professoresValidos, $materiasValidas);
                if (isset($pares['error'])) {
                    return $pares;
                }
                $paresItens = $pares['itens'];
            } else {
                $paresItens = $padrao['itens'];
            }
            $horaInicio = $this->normalizarHora((string) ($row['hora_inicio'] ?? ''));
            $horaFim = $this->normalizarHora((string) ($row['hora_fim'] ?? ''));
            $agenda = $this->normalizarAgenda($row, $titulo, $permitidas, $horaInicio, $horaFim);
            if (isset($agenda['error'])) {
                return $agenda;
            }
            if ($exigeHorario && ($horaInicio === null || $horaFim === null)) {
                $primeiroHorario = $agenda['itens'][0] ?? null;
                if (is_array($primeiroHorario)) {
                    $horaInicio = $primeiroHorario['hora_inicio'] ?? null;
                    $horaFim = $primeiroHorario['hora_fim'] ?? null;
                }
            }
            if ($exigeHorario && ($horaInicio === null || $horaFim === null || $horaInicio >= $horaFim)) {
                return ['error' => 'Informe o horário de início e de término de "' . $titulo . '".'];
            }
            $blocoId = (int) ($row['id'] ?? 0);
            $itens[] = [
                'id' => $blocoId > 0 ? $blocoId : 0,
                'titulo' => mb_substr($titulo, 0, 150),
                'data' => $data,
                'hora_inicio' => $horaInicio,
                'hora_fim' => $horaFim,
                'pares' => $paresItens,
                'agendas' => $agenda['itens'],
            ];
        }
        if ($itens === []) {
            return ['error' => 'Inclua pelo menos um sub-evento, com nome e data.'];
        }
        if (count($itens) > GrupoRegrasNotas::NUMERO_MAX) {
            return ['error' => 'Um evento pode ter no máximo ' . GrupoRegrasNotas::NUMERO_MAX . ' sub-eventos.'];
        }
        return ['itens' => $itens];
    }

    /**
     * @param mixed $raw
     * @param array<int,bool> $turmasPermitidas
     * @param array<int,bool> $professoresValidos
     * @param array<int,bool> $materiasValidas
     * @return array{itens:list<array{professor_id:?int,materia_id:int,turmas:list<int>,quantidade_questoes?:int}>}|array{error:string}
     */
    private function normalizarPares($raw, string $titulo, array $turmasPermitidas, bool $professorOpcional, bool $exigeQuestoes, array $professoresValidos, array $materiasValidas): array
    {
        if (!is_array($raw)) {
            return ['error' => 'Em "' . $titulo . '", adicione pelo menos uma matéria.'];
        }
        $itens = [];
        $vistos = [];
        foreach ($raw as $par) {
            if (!is_array($par)) {
                continue;
            }
            $materiaId = (int) ($par['materia_id'] ?? 0);
            $professorId = (int) ($par['professor_id'] ?? 0);
            if ($materiaId <= 0 && $professorId <= 0) {
                continue;
            }
            if ($materiaId <= 0 || !isset($materiasValidas[$materiaId])) {
                return ['error' => 'Em "' . $titulo . '", selecione a matéria.'];
            }
            if ($professorId <= 0 && !$professorOpcional) {
                return ['error' => 'Em "' . $titulo . '", selecione o professor.'];
            }
            if ($professorId > 0 && !isset($professoresValidos[$professorId])) {
                return ['error' => 'Em "' . $titulo . '", o professor selecionado não está ativo.'];
            }
            $turmas = [];
            foreach ($this->idsPositivos($par['turmas'] ?? []) as $turmaId) {
                if (isset($turmasPermitidas[$turmaId])) {
                    $turmas[$turmaId] = $turmaId;
                }
            }
            if ($turmas === []) {
                return ['error' => 'Em "' . $titulo . '", marque as turmas desta disciplina.'];
            }
            $chave = ($professorId > 0 ? $professorId : 0) . ':' . $materiaId;
            if (isset($vistos[$chave])) {
                $idx = $vistos[$chave];
                $mapaTurmas = [];
                foreach ($itens[$idx]['turmas'] as $turmaExistente) {
                    $turmaExistente = (int) $turmaExistente;
                    if ($turmaExistente > 0) {
                        $mapaTurmas[$turmaExistente] = $turmaExistente;
                    }
                }
                foreach ($turmas as $turmaId) {
                    $mapaTurmas[$turmaId] = $turmaId;
                }
                $itens[$idx]['turmas'] = array_values($mapaTurmas);
                continue;
            }
            $vistos[$chave] = count($itens);
            $item = [
                'professor_id' => $professorId > 0 ? $professorId : null,
                'materia_id' => $materiaId,
                'turmas' => array_values($turmas),
            ];
            if ($exigeQuestoes) {
                $qtd = (int) ($par['quantidade_questoes'] ?? 0);
                if ($qtd < 1) {
                    return ['error' => 'Em "' . $titulo . '", informe o número de questões.'];
                }
                $item['quantidade_questoes'] = $qtd;
            }
            $itens[] = $item;
        }
        if ($itens === []) {
            return ['error' => 'Em "' . $titulo . '", adicione pelo menos uma matéria.'];
        }
        return ['itens' => $itens];
    }

    /**
     * Notas já lançadas dos eventos marcados para o aluno ver na hora.
     * Não calcula média e não grava snapshot.
     *
     * @return list<array{titulo:string,colunas:list<array{id:int,titulo:string}>,linhas:list<array{materia:string,notas:array<int,string>}>}>
     */
    public function notasAoVivoDoAluno(int $alunoId, int $turmaId): array
    {
        if ($alunoId <= 0 || !$this->model->temColunaLiberarNota()) {
            return [];
        }
        $blocos = [];
        if ($turmaId > 0) {
            $rows = $this->db->fetchAll(
                'SELECT e.id AS evento_id, e.nome AS evento_nome, e.ano_letivo, e.bimestre,
                        pb.id AS bloco_id, pb.titulo, pb.data_prova, pb.semana
                   FROM eventos_avaliativos e
                   INNER JOIN provas_blocos pb ON pb.evento_avaliativo_id = e.id AND pb.deleted_at IS NULL
                   INNER JOIN provas_blocos_turmas pbt ON pbt.bloco_id = pb.id AND pbt.turma_id = :turma
                  WHERE e.deleted_at IS NULL AND e.liberar_nota_aluno = 1' . $this->sqlSemRascunho('e') . '
                  ORDER BY e.ano_letivo DESC, e.bimestre ASC, ' . $this->model->sqlOrdemEvento('e') . ', ' . $this->model->sqlOrdemBloco('pb'),
                ['turma' => $turmaId]
            ) ?: [];
            foreach ($rows as $row) {
                $blocoId = (int) ($row['bloco_id'] ?? 0);
                if ($blocoId > 0) {
                    $blocos[$blocoId] = $row;
                }
            }
        }
        $notas = $this->db->fetchAll(
            'SELECT pb.id AS bloco_id, pb.titulo, pb.data_prova, pb.semana,
                    e.id AS evento_id, e.nome AS evento_nome, e.ano_letivo, e.bimestre,
                    n.id AS nota_id, n.materia_id, n.nota, m.nome AS materia_nome,
                    ' . $this->sqlSiglaDoComponente() . ' AS materia_sigla
               FROM provas_blocos_notas_lancadas n
               INNER JOIN provas_blocos pb ON pb.id = n.bloco_id AND pb.deleted_at IS NULL
               INNER JOIN eventos_avaliativos e ON e.id = pb.evento_avaliativo_id
                    AND e.deleted_at IS NULL AND e.liberar_nota_aluno = 1' . $this->sqlSemRascunho('e') . '
               LEFT JOIN materias m ON m.id = n.materia_id
              WHERE n.aluno_id = :aluno AND n.nota IS NOT NULL
              ORDER BY n.id ASC',
            ['aluno' => $alunoId]
        ) ?: [];
        $porBlocoMateria = [];
        foreach ($notas as $nota) {
            $blocoId = (int) ($nota['bloco_id'] ?? 0);
            $materiaId = (int) ($nota['materia_id'] ?? 0);
            if ($blocoId <= 0) {
                continue;
            }
            if (!isset($blocos[$blocoId])) {
                $blocos[$blocoId] = $nota;
            }
            $porBlocoMateria[$blocoId . ':' . $materiaId] = $nota;
        }
        if ($blocos === []) {
            return [];
        }

        $periodos = [];
        foreach ($blocos as $bloco) {
            $ano = (int) ($bloco['ano_letivo'] ?? 0);
            $bimestre = (int) ($bloco['bimestre'] ?? 0);
            $chave = $ano . ':' . $bimestre;
            if (!isset($periodos[$chave])) {
                $periodos[$chave] = [
                    'ano' => $ano,
                    'bimestre' => $bimestre,
                    'titulo' => $this->rotuloPeriodoAoVivo($ano, $bimestre),
                    'colunas' => [],
                    'materias' => [],
                ];
            }
            $blocoId = (int) ($bloco['bloco_id'] ?? 0);
            $titulo = trim((string) ($bloco['titulo'] ?? ''));
            if ($titulo === '') {
                $titulo = trim((string) ($bloco['evento_nome'] ?? 'Nota'));
            }
            $periodos[$chave]['colunas'][$blocoId] = [
                'id' => $blocoId,
                'titulo' => $titulo,
                'evento' => trim((string) ($bloco['evento_nome'] ?? '')),
                'ordem' => sprintf('%04d-%s-%010d', (int) ($bloco['semana'] ?? 0), (string) ($bloco['data_prova'] ?? ''), $blocoId),
            ];
        }
        foreach ($porBlocoMateria as $nota) {
            $ano = (int) ($nota['ano_letivo'] ?? 0);
            $bimestre = (int) ($nota['bimestre'] ?? 0);
            $chave = $ano . ':' . $bimestre;
            if (!isset($periodos[$chave])) {
                continue;
            }
            $materiaId = (int) ($nota['materia_id'] ?? 0);
            $materia = trim((string) ($nota['materia_nome'] ?? ''));
            if ($materia === '') {
                $materia = 'Sem matéria';
            }
            $blocoId = (int) ($nota['bloco_id'] ?? 0);
            $periodos[$chave]['materias'][$materiaId]['materia'] = $materia;
            $sigla = trim((string) ($nota['materia_sigla'] ?? ''));
            if ($sigla !== '') {
                $periodos[$chave]['materias'][$materiaId]['sigla'] = $sigla;
            }
            $periodos[$chave]['materias'][$materiaId]['notas'][$blocoId] = $this->formatarNotaAoVivo($nota['nota']);
        }

        $saida = [];
        foreach ($periodos as $periodo) {
            $colunas = array_values($periodo['colunas']);
            usort($colunas, static function (array $a, array $b): int {
                return strcmp((string) $a['ordem'], (string) $b['ordem']);
            });
            $repetidos = [];
            foreach ($colunas as $coluna) {
                $repetidos[$coluna['titulo']] = ($repetidos[$coluna['titulo']] ?? 0) + 1;
            }
            $colunasProntas = [];
            foreach ($colunas as $coluna) {
                $titulo = (string) $coluna['titulo'];
                if (($repetidos[$titulo] ?? 0) > 1 && $coluna['evento'] !== '' && $coluna['evento'] !== $titulo) {
                    $titulo = $coluna['evento'] . ' · ' . $titulo;
                }
                $colunasProntas[] = ['id' => (int) $coluna['id'], 'titulo' => $titulo];
            }
            $linhas = array_values($periodo['materias']);
            usort($linhas, static function (array $a, array $b): int {
                return strcasecmp((string) ($a['materia'] ?? ''), (string) ($b['materia'] ?? ''));
            });
            $saida[] = [
                'ano' => (int) $periodo['ano'],
                'bimestre' => (int) $periodo['bimestre'],
                'titulo' => (string) $periodo['titulo'],
                'colunas' => $colunasProntas,
                'linhas' => $linhas,
            ];
        }
        usort($saida, static function (array $a, array $b): int {
            if ((int) $a['ano'] !== (int) $b['ano']) {
                return (int) $b['ano'] <=> (int) $a['ano'];
            }
            return (int) $a['bimestre'] <=> (int) $b['bimestre'];
        });
        return $saida;
    }

    /**
     * @param array<string,mixed> $post
     * @return array{valor:int}|array{error:string}
     */
    private function liberarNotaDoPost(array $post): array
    {
        $ligado = !empty($post['liberar_nota_aluno']) ? 1 : 0;
        if ($ligado === 1 && !$this->model->temColunaLiberarNota()) {
            return ['error' => 'Rode a migration 2026_10_27_eventos_liberar_nota_aluno.sql no painel Master.'];
        }
        return ['valor' => $ligado];
    }

    /**
     * @param array<string,mixed> $post
     * @return array{valor:?string}|array{error:string}
     */
    private function siglaDoPost(array $post): array
    {
        $sigla = strtoupper(trim((string) ($post['sigla'] ?? '')));
        $sigla = preg_replace('/\s+/u', '', $sigla) ?? '';
        if ($sigla === '') {
            return ['valor' => null];
        }
        if (!preg_match('/^[A-Z0-9]{1,12}$/', $sigla)) {
            return ['error' => 'A sigla usa até 12 letras ou números. Ex.: PB.'];
        }
        if (!$this->model->temColunaSigla()) {
            return ['error' => 'Rode a migration 2026_10_27_eventos_sigla.sql no painel Master.'];
        }
        return ['valor' => $sigla];
    }

    private function sqlSiglaDoComponente(): string
    {
        try {
            $coluna = $this->db->fetchAll("SHOW COLUMNS FROM `materias` LIKE 'sigla'");
            if (!empty($coluna)) {
                return 'm.sigla';
            }
        } catch (Throwable $e) {
            // Sem a coluna, a família vê o nome completo do componente.
        }
        return 'NULL';
    }

    private function materiasTemColuna(string $coluna): bool
    {
        $coluna = preg_replace('/[^a-z_]/', '', strtolower($coluna)) ?? '';
        if ($coluna === '') {
            return false;
        }
        try {
            return $this->db->fetch("SHOW COLUMNS FROM materias LIKE :coluna", ['coluna' => $coluna]) !== false;
        } catch (Throwable $e) {
            return false;
        }
    }

    private function sqlSemRascunho(string $alias): string
    {
        if (!$this->model->temColunaRascunho()) {
            return '';
        }
        $alias = preg_replace('/[^a-z]/', '', $alias) ?? '';
        if ($alias === '') {
            return '';
        }
        return ' AND ' . $alias . '.rascunho = 0';
    }

    private function rotuloPeriodoAoVivo(int $ano, int $bimestre): string
    {
        $especial = (new RecuperacaoConfig())->rotuloDoCodigo($ano, $bimestre);
        $periodo = $especial !== null && $especial !== '' ? $especial : PeriodoLetivo::rotulo($ano, $bimestre);
        if ($periodo === '') {
            $periodo = $bimestre > 0 ? $bimestre . 'º período' : 'Período';
        }
        return trim($ano . ' · ' . $periodo);
    }

    /**
     * @param mixed $nota
     */
    private function formatarNotaAoVivo($nota): string
    {
        if (!is_numeric($nota)) {
            return '';
        }
        $texto = number_format((float) $nota, 2, ',', '.');
        return rtrim(rtrim($texto, '0'), ',');
    }

    private function periodoAceito(int $ano, int $bimestre): bool
    {
        return (new RecuperacaoConfig())->codigoAceito($ano, $bimestre) || PeriodoLetivo::numeroValido($ano, $bimestre);
    }

    private function normalizarDataHora(string $valor): ?string
    {
        $valor = str_replace('T', ' ', trim($valor));
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $valor) === 1) {
            return $valor . ':00';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $valor) === 1) {
            return $valor;
        }
        return null;
    }

    private function normalizarHora(string $valor): ?string
    {
        $valor = trim($valor);
        if (preg_match('/^\d{2}:\d{2}$/', $valor) === 1) {
            return $valor . ':00';
        }
        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $valor) === 1) {
            return $valor;
        }
        return null;
    }

    /**
     * @param list<array{titulo:string,data:string}> $subeventos
     * @return array{success:bool,id?:int,marcas?:list<array<string,mixed>>,error?:string}
     */
    private function criarQuadro(string $nome, string $descricao, array $subeventos, int $tipoId, bool $incluirMedia): array
    {
        $colunas = [];
        foreach ($subeventos as $i => $sub) {
            $numero = $i + 1;
            $colunas[] = [
                'chave' => 's' . $numero,
                'codigo' => 's' . $numero,
                'nome' => $sub['titulo'],
                'numero' => $numero,
                'papel' => 'lancamento',
                'tipo_nota_id' => $tipoId,
            ];
        }
        if ($incluirMedia && count($subeventos) > 1) {
            $colunas[] = [
                'chave' => 'media',
                'codigo' => 'media',
                'nome' => 'Média',
                'numero' => 0,
                'papel' => 'calculada',
                'vai_para_boletim' => 1,
            ];
        }

        $service = new GrupoRegrasNotasService();
        $salvo = $service->salvar([
            'nome' => $nome,
            'descricao' => $descricao !== '' ? $descricao : null,
            'ativo' => 1,
            'colunas' => $colunas,
            'tipos' => [],
        ]);
        if (empty($salvo['success'])) {
            return ['success' => false, 'error' => (string) ($salvo['error'] ?? 'Não foi possível criar o quadro.')];
        }

        $grupoId = (int) $salvo['id'];
        $marcas = [];
        foreach ($service->model()->listarMarcas($grupoId) as $marca) {
            $numero = (int) ($marca['numero'] ?? 0);
            if ($numero >= 1 && $numero <= GrupoRegrasNotas::NUMERO_MAX) {
                $marcas[$numero] = $marca;
            }
        }
        ksort($marcas);
        $marcas = array_values($marcas);
        if (count($marcas) !== count($subeventos)) {
            $this->desfazerQuadro($grupoId);
            return ['success' => false, 'error' => 'O quadro não ficou com uma coluna para cada sub-evento.'];
        }

        return ['success' => true, 'id' => $grupoId, 'marcas' => $marcas];
    }

    /**
     * @param mixed $raw
     * @return list<int>
     */
    private function idsPositivos($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $ids = [];
        foreach ($raw as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }

    private function desfazerTipo(ExamEvaluationType $tipos, int $tipoId): void
    {
        if ($tipoId <= 0) {
            return;
        }
        try {
            $this->db->query(
                "UPDATE provas_tipos_avaliacao
                    SET nome = CONCAT(LEFT(nome, 100), ' #', id),
                        deleted_at = NOW(),
                        ativo = 0
                  WHERE id = :id AND deleted_at IS NULL",
                ['id' => $tipoId]
            );
        } catch (Throwable $e) {
            error_log('EventoAvaliativoService::desfazerTipo: ' . $e->getMessage());
            try {
                $tipos->softDelete($tipoId);
            } catch (Throwable $e2) {
                error_log('EventoAvaliativoService::desfazerTipo: ' . $e2->getMessage());
            }
        }
    }

    private function desfazerQuadro(int $grupoId): void
    {
        try {
            $res = (new GrupoRegrasNotasService())->excluirGrupo($grupoId);
            if (empty($res['success'])) {
                $tabela = (new GrupoRegrasNotas())->nomeTabela('quadro');
                $this->db->query(
                    'UPDATE `' . $tabela . '` SET ativo = 0 WHERE id = :id',
                    ['id' => $grupoId]
                );
            }
        } catch (Throwable $e) {
            error_log('EventoAvaliativoService::desfazerQuadro: ' . $e->getMessage());
        }
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @param list<int> $turmasEvento
     * @return array<int, list<array{professor_id:string,materia_id:string,turmas:list<string>,qtd:string}>>
     */
    private function paresPorBloco(array $rows, array $turmasEvento): array
    {
        $turmasPadrao = array_map('strval', $turmasEvento);
        $agrupado = [];
        foreach ($rows as $row) {
            $blocoId = (int) ($row['bloco_id'] ?? 0);
            $parId = (int) ($row['id'] ?? 0);
            if ($blocoId <= 0 || $parId <= 0) {
                continue;
            }
            if (!isset($agrupado[$blocoId][$parId])) {
                $qtd = (int) ($row['quantidade_questoes'] ?? 0);
                $agrupado[$blocoId][$parId] = [
                    'professor_id' => (int) ($row['professor_id'] ?? 0) > 0 ? (string) (int) $row['professor_id'] : '',
                    'materia_id' => (int) ($row['materia_id'] ?? 0) > 0 ? (string) (int) $row['materia_id'] : '',
                    'qtd' => $qtd > 0 ? (string) $qtd : '',
                    'turmas' => [],
                ];
            }
            $turmaId = (int) ($row['turma_id'] ?? 0);
            if ($turmaId > 0) {
                $agrupado[$blocoId][$parId]['turmas'][(string) $turmaId] = (string) $turmaId;
            }
        }

        $saida = [];
        foreach ($agrupado as $blocoId => $pares) {
            $lista = [];
            foreach ($pares as $par) {
                $turmas = array_values($par['turmas']);
                sort($turmas, SORT_STRING);
                if ($turmas === []) {
                    $turmas = $turmasPadrao;
                }
                $par['turmas'] = $turmas;
                $lista[] = $par;
            }
            $saida[$blocoId] = $lista;
        }
        return $saida;
    }

    /**
     * @param list<array{professor_id:string,materia_id:string,turmas:list<string>,qtd:string}> $pares
     */
    private function assinaturaPares(array $pares): string
    {
        $partes = [];
        foreach ($pares as $par) {
            $turmas = $par['turmas'];
            sort($turmas, SORT_STRING);
            $partes[] = ($par['professor_id'] !== '' ? $par['professor_id'] : '0')
                . ':' . ($par['materia_id'] !== '' ? $par['materia_id'] : '0')
                . ':' . implode(',', $turmas)
                . ':' . ($par['qtd'] ?? '');
        }
        sort($partes, SORT_STRING);
        return implode('|', $partes);
    }

    private function dataIso($valor): string
    {
        $valor = trim((string) $valor);
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $valor, $m) === 1) {
            return $m[1];
        }
        return '';
    }

    private function horaCurta($valor): string
    {
        $valor = trim((string) $valor);
        if (preg_match('/^(\d{2}:\d{2})/', $valor, $m) === 1) {
            return $m[1];
        }
        return '';
    }

    private function prazoCampo($valor): string
    {
        $valor = trim((string) $valor);
        if (preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})/', $valor, $m) === 1) {
            return $m[1] . 'T' . $m[2];
        }
        return '';
    }

    private function renomearQuadro(int $grupoId, string $nome): void
    {
        if ($grupoId <= 0 || $nome === '') {
            return;
        }
        $tabela = (new GrupoRegrasNotas())->nomeTabela('quadro');
        if (!in_array($tabela, ['quadros_notas', 'grupos_regras_notas'], true)) {
            return;
        }
        try {
            $this->db->query(
                'UPDATE `' . $tabela . '` SET nome = :nome WHERE id = :id',
                ['nome' => mb_substr($nome, 0, 120), 'id' => $grupoId]
            );
        } catch (Throwable $e) {
            error_log('EventoAvaliativoService::renomearQuadro: ' . $e->getMessage());
        }
    }

    private function renomearColunaQuadro(int $marcaId, string $nome): void
    {
        if ($marcaId <= 0 || $nome === '') {
            return;
        }
        $tabela = (new GrupoRegrasNotas())->nomeTabela('colunas');
        if (!in_array($tabela, ['quadros_notas_colunas', 'grupos_regras_notas_marcas'], true)) {
            return;
        }
        try {
            $this->db->query(
                'UPDATE `' . $tabela . '` SET nome = :nome WHERE id = :id',
                ['nome' => mb_substr($nome, 0, 150), 'id' => $marcaId]
            );
        } catch (Throwable $e) {
            error_log('EventoAvaliativoService::renomearColunaQuadro: ' . $e->getMessage());
        }
    }

    /**
     * @param array<string,mixed> $post
     */
    private function pedidoCalendario(array $post): bool
    {
        return !empty($post['disponibilizar_calendario']) && empty($post['rascunho']);
    }

    private function colunaCalendarioPronta(): bool
    {
        try {
            $row = $this->db->fetch("SHOW COLUMNS FROM calendario_letivo_eventos LIKE 'evento_avaliativo_id'");
            return $row !== false && !empty($row);
        } catch (Throwable $e) {
            return false;
        }
    }

    public function estaNoCalendario(int $eventoId): bool
    {
        if ($eventoId <= 0 || !$this->colunaCalendarioPronta()) {
            return false;
        }
        $row = $this->db->fetch(
            'SELECT id FROM calendario_letivo_eventos WHERE evento_avaliativo_id = :id LIMIT 1',
            ['id' => $eventoId]
        );
        return $row !== false && !empty($row);
    }

    /**
     * @param list<int> $turmaIds
     * @param list<array<string,mixed>> $subeventos
     * @return array{publicar:bool,linhas?:list<array{calendario_id:int,data:string,descricao:string}>,error?:string}
     */
    private function prepararCalendario(bool $pedido, int $ano, string $nome, array $turmaIds, array $subeventos): array
    {
        if (!$pedido) {
            return ['publicar' => false];
        }
        if (!$this->colunaCalendarioPronta()) {
            return ['error' => 'Rode a migration 2026_10_29_evento_calendario_letivo.sql no painel Master.'];
        }

        $mapaTurmas = $this->mapaTurmasCalendario($turmaIds);
        $porCurso = [];
        foreach ($subeventos as $sub) {
            $titulo = trim((string) ($sub['titulo'] ?? ''));
            $agendas = is_array($sub['agendas'] ?? null) ? $sub['agendas'] : [];
            $ocupadas = [];
            foreach ($agendas as $agenda) {
                if (!is_array($agenda)) {
                    continue;
                }
                $turmaId = (int) ($agenda['turma_id'] ?? 0);
                $data = trim((string) ($agenda['data'] ?? ''));
                if ($turmaId <= 0 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) !== 1) {
                    continue;
                }
                $ocupadas[$turmaId] = true;
                $this->marcarDataCalendario($porCurso, $mapaTurmas, $turmaId, $data, $titulo);
            }
            $dataPadrao = trim((string) ($sub['data'] ?? ''));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataPadrao) !== 1) {
                continue;
            }
            foreach ($turmaIds as $turmaId) {
                if (isset($ocupadas[$turmaId])) {
                    continue;
                }
                $this->marcarDataCalendario($porCurso, $mapaTurmas, (int) $turmaId, $dataPadrao, $titulo);
            }
        }
        if ($porCurso === []) {
            return ['error' => 'Informe a data do evento para colocá-lo no calendário letivo.'];
        }

        $cursos = $this->cursosDasTurmas($turmaIds);
        if ($cursos === []) {
            return ['error' => 'As turmas marcadas não estão em um curso, então não há calendário letivo para elas.'];
        }

        $linhas = [];
        foreach ($cursos as $curso) {
            $cursoId = (int) ($curso['id'] ?? 0);
            $calendarioId = $this->calendarioDoCurso($ano, $cursoId);
            if ($calendarioId <= 0) {
                $nomeCurso = trim((string) ($curso['nome'] ?? ''));
                return ['error' => 'O curso ' . ($nomeCurso !== '' ? $nomeCurso : 'selecionado') . ' não tem calendário letivo em ' . $ano . '.'];
            }
            $datas = $porCurso[$cursoId] ?? [];
            ksort($datas);
            $totalCurso = 0;
            foreach ($mapaTurmas as $turma) {
                if ((int) ($turma['curso_id'] ?? 0) === $cursoId) {
                    $totalCurso++;
                }
            }
            foreach ($datas as $data => $info) {
                $nomesTurma = array_values($info['turmas'] ?? []);
                sort($nomesTurma, SORT_NATURAL | SORT_FLAG_CASE);
                $texto = $this->descricaoCalendario($nome, array_values($info['titulos'] ?? []));
                if ($nomesTurma !== [] && count($nomesTurma) < $totalCurso) {
                    $texto = mb_substr($texto . ' (' . implode(', ', $nomesTurma) . ')', 0, 255);
                }
                $linhas[] = [
                    'calendario_id' => $calendarioId,
                    'data' => (string) $data,
                    'descricao' => $texto,
                ];
            }
        }

        return ['publicar' => true, 'linhas' => $linhas];
    }

    /**
     * @param array{publicar:bool,linhas?:list<array{calendario_id:int,data:string,descricao:string}>} $plano
     * @return array{error?:string}
     */
    private function gravarCalendario(int $eventoId, array $plano): array
    {
        if ($eventoId <= 0) {
            return [];
        }
        if (empty($plano['publicar'])) {
            $this->retirarDoCalendario($eventoId);
            return [];
        }
        if (!$this->colunaCalendarioPronta()) {
            return ['error' => 'Rode a migration 2026_10_29_evento_calendario_letivo.sql no painel Master.'];
        }

        $novos = [];
        try {
            foreach ($plano['linhas'] ?? [] as $linha) {
                $novos[] = (int) $this->db->insert(
                    'INSERT INTO calendario_letivo_eventos
                        (calendario_id, evento_avaliativo_id, data_inicio, data_fim, tipo, descricao, visivel_aluno, visivel_professor, visivel_pais)
                     VALUES (:c, :evento, :inicio, :fim, :tipo, :descricao, 1, 1, 1)',
                    [
                        'c' => (int) $linha['calendario_id'],
                        'evento' => $eventoId,
                        'inicio' => (string) $linha['data'],
                        'fim' => (string) $linha['data'],
                        'tipo' => 'avaliacao',
                        'descricao' => (string) $linha['descricao'],
                    ]
                );
            }
        } catch (Throwable $e) {
            error_log('EventoAvaliativoService::gravarCalendario: ' . $e->getMessage());
            $this->apagarCompromissos($novos);
            return ['error' => 'Não foi possível colocar o evento no calendário letivo.'];
        }

        $this->retirarDoCalendario($eventoId, $novos);
        return [];
    }

    /**
     * @param list<int> $manter
     */
    private function retirarDoCalendario(int $eventoId, array $manter = []): void
    {
        if ($eventoId <= 0 || !$this->colunaCalendarioPronta()) {
            return;
        }
        $params = ['id' => $eventoId];
        $sql = 'DELETE FROM calendario_letivo_eventos WHERE evento_avaliativo_id = :id';
        $marcas = [];
        foreach (array_values($manter) as $i => $compromissoId) {
            $compromissoId = (int) $compromissoId;
            if ($compromissoId <= 0) {
                continue;
            }
            $chave = 'mantem' . $i;
            $marcas[] = ':' . $chave;
            $params[$chave] = $compromissoId;
        }
        if ($marcas !== []) {
            $sql .= ' AND id NOT IN (' . implode(', ', $marcas) . ')';
        }
        $this->db->query($sql, $params);
    }

    /**
     * @param list<int> $ids
     */
    private function apagarCompromissos(array $ids): void
    {
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id <= 0) {
                continue;
            }
            $this->db->query('DELETE FROM calendario_letivo_eventos WHERE id = :id', ['id' => $id]);
        }
    }

    /**
     * @param list<int> $turmaIds
     * @return list<array{id:int,nome:string}>
     */
    private function cursosDasTurmas(array $turmaIds): array
    {
        $params = [];
        $marcas = [];
        foreach (array_values($turmaIds) as $i => $turmaId) {
            $turmaId = (int) $turmaId;
            if ($turmaId <= 0) {
                continue;
            }
            $chave = 'turma' . $i;
            $marcas[] = ':' . $chave;
            $params[$chave] = $turmaId;
        }
        if ($marcas === []) {
            return [];
        }

        $rows = $this->db->fetchAll(
            'SELECT DISTINCT c.id, c.nome
               FROM turmas t
               INNER JOIN serie s ON s.id = t.serie_id
               INNER JOIN curso c ON c.id = s.curso_id
              WHERE t.id IN (' . implode(', ', $marcas) . ')
              ORDER BY c.nome ASC',
            $params
        ) ?: [];

        $cursos = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $cursos[] = ['id' => $id, 'nome' => (string) ($row['nome'] ?? '')];
        }
        return $cursos;
    }

    private function calendarioDoCurso(int $ano, int $cursoId): int
    {
        if ($ano <= 0 || $cursoId <= 0) {
            return 0;
        }
        $row = $this->db->fetch(
            'SELECT c.id
               FROM calendario_letivo c
               INNER JOIN calendario_letivo_vinculos v ON v.calendario_id = c.id
              WHERE c.ano = :ano AND v.curso_id = :curso
              ORDER BY c.id ASC
              LIMIT 1',
            ['ano' => $ano, 'curso' => $cursoId]
        );
        return (int) ($row['id'] ?? 0);
    }

    /**
     * @param array<string,mixed> $row
     * @param array<int,bool> $permitidas
     * @return array{itens:list<array{turma_id:int,data:string,hora_inicio:?string,hora_fim:?string}>}|array{error:string}
     */
    private function normalizarAgenda(array $row, string $titulo, array $permitidas, ?string $horaPadraoInicio, ?string $horaPadraoFim): array
    {
        $modo = (string) ($row['agenda_modo'] ?? 'todas');
        if (!in_array($modo, ['todas', 'serie', 'turma'], true)) {
            $modo = 'todas';
        }
        if ($modo === 'todas') {
            return ['itens' => []];
        }
        if (!$this->agendaPronta()) {
            return ['error' => 'Rode a migration 2026_10_29_provas_blocos_agendas.sql no painel Master para usar data e horário por série ou turma.'];
        }
        $bruto = $row['agendas'] ?? [];
        if (!is_array($bruto)) {
            return ['error' => 'Informe a data e o horário de "' . $titulo . '" para cada ' . ($modo === 'serie' ? 'série' : 'turma') . '.'];
        }
        $rotulo = $modo === 'serie' ? 'série' : 'turma';
        $vistos = [];
        $itens = [];
        foreach ($bruto as $grupo) {
            if (!is_array($grupo)) {
                continue;
            }
            $data = trim((string) ($grupo['data'] ?? ''));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) !== 1) {
                return ['error' => 'Informe a data de "' . $titulo . '" para cada ' . $rotulo . '.'];
            }
            $inicio = $this->normalizarHora((string) ($grupo['hora_inicio'] ?? ''));
            $fim = $this->normalizarHora((string) ($grupo['hora_fim'] ?? ''));
            if ($inicio === null) {
                $inicio = $horaPadraoInicio;
            }
            if ($fim === null) {
                $fim = $horaPadraoFim;
            }
            if ($inicio === null || $fim === null || $inicio >= $fim) {
                return ['error' => 'Informe o horário de início e de término de "' . $titulo . '" para cada ' . $rotulo . '.'];
            }
            $ids = [];
            foreach ($this->idsPositivos($grupo['turmas'] ?? []) as $turmaId) {
                if (!isset($permitidas[$turmaId])) {
                    continue;
                }
                if (isset($vistos[$turmaId])) {
                    return ['error' => 'A mesma série ou turma não pode ter duas datas em "' . $titulo . '".'];
                }
                $ids[] = $turmaId;
            }
            if ($ids === [] && $data === '' && $inicio === null && $fim === null) {
                continue;
            }
            if ($ids === []) {
                return ['error' => 'Escolha a ' . $rotulo . ' da data em "' . $titulo . '".'];
            }
            foreach ($ids as $turmaId) {
                $vistos[$turmaId] = true;
                $itens[] = [
                    'turma_id' => $turmaId,
                    'data' => $data,
                    'hora_inicio' => $inicio,
                    'hora_fim' => $fim,
                ];
            }
        }
        if ($itens === []) {
            return ['error' => 'Adicione ao menos uma ' . $rotulo . ' com data e horário em "' . $titulo . '".'];
        }
        if ($modo === 'turma') {
            foreach (array_keys($permitidas) as $turmaId) {
                if (!isset($vistos[(int) $turmaId])) {
                    return ['error' => 'Toda turma de "' . $titulo . '" precisa de data e horário.'];
                }
            }
        }
        return ['itens' => $itens];
    }

    /**
     * @param list<array{turma_id:int,data:string,hora_inicio:?string,hora_fim:?string}> $itens
     */
    private function substituirAgendas(int $blocoId, array $itens): void
    {
        if ($blocoId <= 0 || !$this->agendaPronta()) {
            return;
        }
        $propria = !$this->db->inTransaction();
        if ($propria) {
            $this->db->beginTransaction();
        }
        try {
            $this->db->query('DELETE FROM provas_blocos_agendas WHERE bloco_id = :id', ['id' => $blocoId]);
            foreach ($itens as $item) {
                $turmaId = (int) ($item['turma_id'] ?? 0);
                $data = (string) ($item['data'] ?? '');
                if ($turmaId <= 0 || $data === '') {
                    continue;
                }
                $this->db->insert(
                    'INSERT INTO provas_blocos_agendas (bloco_id, turma_id, data_prova, hora_inicio, hora_fim)
                     VALUES (:bloco, :turma, :data, :inicio, :fim)',
                    [
                        'bloco' => $blocoId,
                        'turma' => $turmaId,
                        'data' => $data,
                        'inicio' => $item['hora_inicio'] ?? null,
                        'fim' => $item['hora_fim'] ?? null,
                    ]
                );
            }
            if ($propria) {
                $this->db->commit();
            }
        } catch (Throwable $e) {
            if ($propria && $this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    private function agendaPronta(): bool
    {
        if ($this->agendaPronta !== null) {
            return $this->agendaPronta;
        }
        try {
            $row = $this->db->fetch("SHOW TABLES LIKE 'provas_blocos_agendas'");
            $this->agendaPronta = is_array($row) && $row !== [];
        } catch (Throwable $e) {
            $this->agendaPronta = false;
        }
        return $this->agendaPronta;
    }

    /**
     * @param list<int> $blocoIds
     * @return array<int, list<array<string,mixed>>>
     */
    private function agendasPorBloco(array $blocoIds): array
    {
        $params = [];
        $marcas = [];
        foreach (array_values($blocoIds) as $i => $blocoId) {
            $blocoId = (int) $blocoId;
            if ($blocoId <= 0) {
                continue;
            }
            $chave = 'bloco' . $i;
            $marcas[] = ':' . $chave;
            $params[$chave] = $blocoId;
        }
        if ($marcas === [] || !$this->agendaPronta()) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT a.bloco_id, a.turma_id, a.data_prova, a.hora_inicio, a.hora_fim, t.serie_id
               FROM provas_blocos_agendas a
               INNER JOIN turmas t ON t.id = a.turma_id
              WHERE a.bloco_id IN (' . implode(', ', $marcas) . ')
              ORDER BY t.nome ASC',
            $params
        ) ?: [];
        $porBloco = [];
        foreach ($rows as $row) {
            $blocoId = (int) ($row['bloco_id'] ?? 0);
            if ($blocoId <= 0) {
                continue;
            }
            $porBloco[$blocoId][] = $row;
        }
        return $porBloco;
    }

    /**
     * @param list<array<string,mixed>> $linhas
     * @return array{modo:string,grupos:list<array{turmas:list<int>,data:string,hora_inicio:string,hora_fim:string}>}
     */
    private function apresentarAgenda(array $linhas): array
    {
        if ($linhas === []) {
            return ['modo' => 'todas', 'grupos' => []];
        }
        $porSerie = [];
        foreach ($linhas as $linha) {
            $assinatura = $this->dataIso($linha['data_prova'] ?? '')
                . '|' . $this->horaCurta($linha['hora_inicio'] ?? '')
                . '|' . $this->horaCurta($linha['hora_fim'] ?? '');
            $serieId = (int) ($linha['serie_id'] ?? 0);
            $porSerie[$serieId][$assinatura] = true;
        }
        $modo = 'serie';
        foreach ($porSerie as $chaves) {
            if (count($chaves) > 1) {
                $modo = 'turma';
            }
        }
        $grupos = [];
        foreach ($linhas as $linha) {
            $turmaId = (int) ($linha['turma_id'] ?? 0);
            if ($turmaId <= 0) {
                continue;
            }
            $chave = $modo === 'turma'
                ? 't' . $turmaId
                : 's' . (int) ($linha['serie_id'] ?? 0);
            if (!isset($grupos[$chave])) {
                $grupos[$chave] = [
                    'turmas' => [],
                    'data' => $this->dataIso($linha['data_prova'] ?? ''),
                    'hora_inicio' => $this->horaCurta($linha['hora_inicio'] ?? ''),
                    'hora_fim' => $this->horaCurta($linha['hora_fim'] ?? ''),
                ];
            }
            $grupos[$chave]['turmas'][] = $turmaId;
        }
        return ['modo' => $modo, 'grupos' => array_values($grupos)];
    }

    /**
     * @param list<int> $turmaIds
     * @return array<int, array{nome:string,curso_id:int}>
     */
    private function mapaTurmasCalendario(array $turmaIds): array
    {
        $params = [];
        $marcas = [];
        foreach (array_values($turmaIds) as $i => $turmaId) {
            $turmaId = (int) $turmaId;
            if ($turmaId <= 0) {
                continue;
            }
            $chave = 'turma' . $i;
            $marcas[] = ':' . $chave;
            $params[$chave] = $turmaId;
        }
        if ($marcas === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT t.id, t.nome, c.id AS curso_id
               FROM turmas t
               INNER JOIN serie s ON s.id = t.serie_id
               INNER JOIN curso c ON c.id = s.curso_id
              WHERE t.id IN (' . implode(', ', $marcas) . ')',
            $params
        ) ?: [];
        $mapa = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $mapa[$id] = [
                'nome' => (string) ($row['nome'] ?? ''),
                'curso_id' => (int) ($row['curso_id'] ?? 0),
            ];
        }
        return $mapa;
    }

    /**
     * @param array<int, array<string, array{titulos:array<string,string>,turmas:array<string,string>}>> $porCurso
     * @param array<int, array{nome:string,curso_id:int}> $mapaTurmas
     */
    private function marcarDataCalendario(array &$porCurso, array $mapaTurmas, int $turmaId, string $data, string $titulo): void
    {
        $turma = $mapaTurmas[$turmaId] ?? null;
        if ($turma === null) {
            return;
        }
        $cursoId = (int) ($turma['curso_id'] ?? 0);
        if ($cursoId <= 0 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) !== 1) {
            return;
        }
        if (!isset($porCurso[$cursoId][$data])) {
            $porCurso[$cursoId][$data] = ['titulos' => [], 'turmas' => []];
        }
        if ($titulo !== '') {
            $porCurso[$cursoId][$data]['titulos'][$titulo] = $titulo;
        }
        $nomeTurma = trim((string) ($turma['nome'] ?? ''));
        if ($nomeTurma !== '') {
            $porCurso[$cursoId][$data]['turmas'][$nomeTurma] = $nomeTurma;
        }
    }

    /**
     * @param list<string> $titulos
     */
    private function descricaoCalendario(string $nome, array $titulos): string
    {
        $nome = trim($nome);
        $extra = [];
        foreach ($titulos as $titulo) {
            $titulo = trim($titulo);
            if ($titulo !== '' && mb_strtolower($titulo) !== mb_strtolower($nome)) {
                $extra[] = $titulo;
            }
        }
        $texto = $extra === [] ? $nome : $nome . ' — ' . implode(', ', $extra);
        if ($texto === '') {
            $texto = 'Avaliação';
        }
        return mb_substr($texto, 0, 255);
    }

    /**
     * @param list<int> $blocoIds
     */
    /**
     * Horário das provas de cada compromisso do calendário, separado por série e turma.
     *
     * @param list<array<string,mixed>> $eventos
     * @param list<int> $cursoIds
     * @param list<int> $serieIds
     * @return array<int, list<array{titulo:string,inicio:string,fim:string,materias:list<string>,series:list<array{nome:string,turmas:list<string>}>}>>
     */
    public function gradesDosCompromissos(array $eventos, array $cursoIds, array $serieIds): array
    {
        $cursoIds = $this->idsPositivos($cursoIds);
        $serieIds = $this->idsPositivos($serieIds);
        $compromissos = [];
        $origens = [];
        foreach ($eventos as $evento) {
            $id = (int) ($evento['id'] ?? 0);
            $origem = (int) ($evento['evento_avaliativo_id'] ?? 0);
            $data = substr((string) ($evento['data_inicio'] ?? ''), 0, 10);
            if ($id <= 0 || $origem <= 0 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) !== 1) {
                continue;
            }
            $compromissos[$id] = ['origem' => $origem, 'data' => $data];
            $origens[$origem] = $origem;
        }
        if ($origens === []) {
            return [];
        }

        $linhas = $this->linhasDeProva(array_values($origens));
        if ($linhas === []) {
            return [];
        }
        $blocoIds = [];
        foreach ($linhas as $linha) {
            $blocoIds[(int) $linha['bloco_id']] = (int) $linha['bloco_id'];
        }
        $agendas = $this->agendaPorTurma(array_values($blocoIds));
        $materias = $this->materiasPorBloco(array_values($blocoIds));
        $saida = [];
        foreach ($compromissos as $compromissoId => $compromisso) {
            $grupos = [];
            foreach ($linhas as $linha) {
                if ((int) $linha['evento_avaliativo_id'] !== $compromisso['origem']) {
                    continue;
                }
                $cursoId = (int) ($linha['curso_id'] ?? 0);
                $serieId = (int) ($linha['serie_id'] ?? 0);
                if (!$this->turmaCabeNoCalendario($cursoId, $serieId, $cursoIds, $serieIds)) {
                    continue;
                }
                $blocoId = (int) $linha['bloco_id'];
                $turmaId = (int) $linha['turma_id'];
                $agenda = $agendas[$blocoId][$turmaId] ?? null;
                $data = $agenda['data'] ?? (string) $linha['data_prova'];
                if ($data !== $compromisso['data']) {
                    continue;
                }
                $inicio = $agenda['inicio'] ?? $this->horaCurta($linha['hora_inicio'] ?? '');
                $fim = $agenda['fim'] ?? $this->horaCurta($linha['hora_fim'] ?? '');
                $chave = $blocoId . '|' . $inicio . '|' . $fim;
                if (!isset($grupos[$chave])) {
                    $grupos[$chave] = [
                        'titulo' => trim((string) ($linha['titulo'] ?? '')) ?: 'Avaliação',
                        'inicio' => $inicio,
                        'fim' => $fim,
                        'ordem' => $inicio . '|' . $fim,
                        'materias' => $materias[$blocoId] ?? [],
                        'series' => [],
                    ];
                }
                $serieNome = trim((string) ($linha['serie_nome'] ?? ''));
                if ($serieNome === '') {
                    $serieNome = 'Sem série';
                }
                $serieChave = $serieId . '|' . $serieNome;
                if (!isset($grupos[$chave]['series'][$serieChave])) {
                    $grupos[$chave]['series'][$serieChave] = [
                        'nome' => $serieNome,
                        'ordem' => (int) ($linha['serie_ordem'] ?? 0),
                        'turmas' => [],
                    ];
                }
                $turmaNome = trim((string) ($linha['turma_nome'] ?? ''));
                if ($turmaNome !== '') {
                    $grupos[$chave]['series'][$serieChave]['turmas'][$turmaNome] = $turmaNome;
                }
            }
            $provas = [];
            foreach ($grupos as $grupo) {
                $series = array_values($grupo['series']);
                usort($series, static function (array $a, array $b): int {
                    $ordem = ((int) $a['ordem']) <=> ((int) $b['ordem']);
                    return $ordem !== 0 ? $ordem : strnatcasecmp((string) $a['nome'], (string) $b['nome']);
                });
                $seriesLimpas = [];
                foreach ($series as $serie) {
                    $turmas = array_values($serie['turmas']);
                    usort($turmas, 'strnatcasecmp');
                    $seriesLimpas[] = ['nome' => (string) $serie['nome'], 'turmas' => $turmas];
                }
                $provas[] = [
                    'titulo' => (string) $grupo['titulo'],
                    'inicio' => (string) $grupo['inicio'],
                    'fim' => (string) $grupo['fim'],
                    'ordem' => (string) $grupo['ordem'],
                    'materias' => $grupo['materias'],
                    'series' => $seriesLimpas,
                ];
            }
            usort($provas, static function (array $a, array $b): int {
                $ordem = strcmp((string) $a['ordem'], (string) $b['ordem']);
                return $ordem !== 0 ? $ordem : strnatcasecmp((string) $a['titulo'], (string) $b['titulo']);
            });
            foreach ($provas as &$prova) {
                unset($prova['ordem']);
            }
            unset($prova);
            if ($provas !== []) {
                $saida[$compromissoId] = $provas;
            }
        }

        return $saida;
    }

    /**
     * @param list<int> $cursoIds
     * @param list<int> $serieIds
     */
    private function turmaCabeNoCalendario(int $cursoId, int $serieId, array $cursoIds, array $serieIds): bool
    {
        if ($cursoIds === [] && $serieIds === []) {
            return true;
        }
        if ($cursoId > 0 && in_array($cursoId, $cursoIds, true)) {
            return true;
        }
        return $serieId > 0 && in_array($serieId, $serieIds, true);
    }

    /**
     * @param list<int> $origens
     * @return list<array<string,mixed>>
     */
    private function linhasDeProva(array $origens): array
    {
        [$marcas, $params] = $this->marcasNomeadas('origem', $origens);
        if ($marcas === []) {
            return [];
        }
        try {
            return $this->db->fetchAll(
                'SELECT pb.id AS bloco_id, pb.evento_avaliativo_id, pb.titulo, pb.data_prova, pb.hora_inicio, pb.hora_fim,
                        t.id AS turma_id, t.nome AS turma_nome, s.id AS serie_id, s.nome AS serie_nome, s.ordem AS serie_ordem,
                        c.id AS curso_id
                   FROM provas_blocos pb
                   INNER JOIN provas_blocos_turmas pbt ON pbt.bloco_id = pb.id
                   INNER JOIN turmas t ON t.id = pbt.turma_id
                   LEFT JOIN serie s ON s.id = t.serie_id
                   LEFT JOIN curso c ON c.id = s.curso_id
                  WHERE pb.deleted_at IS NULL
                    AND pb.evento_avaliativo_id IN (' . implode(', ', $marcas) . ')',
                $params
            ) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * @param list<int> $blocoIds
     * @return array<int, array<int, array{data:string,inicio:string,fim:string}>>
     */
    private function agendaPorTurma(array $blocoIds): array
    {
        if (!$this->agendaPronta()) {
            return [];
        }
        [$marcas, $params] = $this->marcasNomeadas('agenda', $blocoIds);
        if ($marcas === []) {
            return [];
        }
        try {
            $rows = $this->db->fetchAll(
                'SELECT bloco_id, turma_id, data_prova, hora_inicio, hora_fim
                   FROM provas_blocos_agendas
                  WHERE bloco_id IN (' . implode(', ', $marcas) . ')',
                $params
            ) ?: [];
        } catch (Throwable $e) {
            return [];
        }
        $mapa = [];
        foreach ($rows as $row) {
            $blocoId = (int) ($row['bloco_id'] ?? 0);
            $turmaId = (int) ($row['turma_id'] ?? 0);
            $data = substr((string) ($row['data_prova'] ?? ''), 0, 10);
            if ($blocoId <= 0 || $turmaId <= 0 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) !== 1) {
                continue;
            }
            $mapa[$blocoId][$turmaId] = [
                'data' => $data,
                'inicio' => $this->horaCurta($row['hora_inicio'] ?? ''),
                'fim' => $this->horaCurta($row['hora_fim'] ?? ''),
            ];
        }

        return $mapa;
    }

    /**
     * @param list<int> $blocoIds
     * @return array<int, list<string>>
     */
    private function materiasPorBloco(array $blocoIds): array
    {
        [$marcas, $params] = $this->marcasNomeadas('materia', $blocoIds);
        if ($marcas === []) {
            return [];
        }
        try {
            $rows = $this->db->fetchAll(
                'SELECT DISTINCT pbp.bloco_id, m.nome
                   FROM provas_blocos_professores pbp
                   INNER JOIN materias m ON m.id = pbp.materia_id
                  WHERE pbp.bloco_id IN (' . implode(', ', $marcas) . ')
                  ORDER BY m.nome ASC',
                $params
            ) ?: [];
        } catch (Throwable $e) {
            return [];
        }
        $mapa = [];
        foreach ($rows as $row) {
            $blocoId = (int) ($row['bloco_id'] ?? 0);
            $nome = trim((string) ($row['nome'] ?? ''));
            if ($blocoId <= 0 || $nome === '') {
                continue;
            }
            $mapa[$blocoId][$nome] = $nome;
        }
        foreach ($mapa as $blocoId => $nomes) {
            $lista = array_values($nomes);
            usort($lista, 'strnatcasecmp');
            $mapa[$blocoId] = $lista;
        }

        return $mapa;
    }

    /**
     * @param list<int> $ids
     * @return array{0:list<string>,1:array<string,int>}
     */
    private function marcasNomeadas(string $prefixo, array $ids): array
    {
        $marcas = [];
        $params = [];
        foreach (array_values($ids) as $i => $id) {
            $id = (int) $id;
            if ($id <= 0) {
                continue;
            }
            $chave = $prefixo . $i;
            $marcas[] = ':' . $chave;
            $params[$chave] = $id;
        }

        return [$marcas, $params];
    }

    private function desfazerBlocos(array $blocoIds, int $usuarioId): void
    {
        $blocos = new ExamBlock();
        foreach ($blocoIds as $blocoId) {
            if ($blocoId <= 0) {
                continue;
            }
            try {
                $blocos->delete($blocoId, $usuarioId);
            } catch (Throwable $e) {
                error_log('EventoAvaliativoService::desfazerBlocos: ' . $e->getMessage());
            }
        }
    }
}
