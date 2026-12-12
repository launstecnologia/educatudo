<?php

namespace App\Modulos\VidaEscolar\Services;
use App\Core\PeriodoLetivo;


use App\Modulos\Boletins\Services\BoletimCadastroService;
use App\Modulos\RegrasAcademicas\Models\RegraAcademica;
use App\Modulos\RegrasAcademicas\Services\EscalaNota;
use App\Modulos\VidaEscolar\Models\VidaEscolar;
use App\Core\Database;
use App\Services\ResultadoAcademicoService;
/**
 * Fichas oficiais de boletim e histórico. A composição (provas/jornadas)
 * continua no motor legado; este serviço grava a célula do documento.
 */
class VidaEscolarService
{
    public const PERIODOS = [1 => '1º Bimestre', 2 => '2º Bimestre', 3 => '3º Bimestre', 4 => '4º Bimestre', 0 => 'FINAL'];

    private VidaEscolar $model;
    private $db;
    private ?ResultadoAcademicoService $motor = null;
    /** @var array<string, ?array<string,mixed>> */
    private array $regraAcadCache = [];
    /** @var array<string, array<string, int>> alunoId_materiaId => faltas, chave ano:bimestre */
    private array $faltasLancadasCache = [];
    /** @var array<string, bool> chave ano:bimestre — evento de faltas cadastrado */
    private array $faltasEventoExisteCache = [];
    /** @var array<string, array<string, int>|false> false = sem tabela diário; chave ano:bimestre */
    private array $faltasDiarioCache = [];
    /** @var array<string, list<array{label:string,materias_ids:list<int>}>> */
    private array $gruposLinhaCache = [];
    /** @var array<int, int>|null */
    private ?array $paiPorFilhoCache = null;
    /** @var array<int, string> */
    private array $nomeMateriaCache = [];
    private ?BoletimCadastroService $boletimCadastro = null;
    /** @var array<string, array<string,mixed>|null> */
    private array $modeloBoletimCache = [];
    /** @var array<int, array<string,mixed>|null> */
    private array $turmaCache = [];
    /** @var array<string, int> */
    private array $boletimOficialTurmaCache = [];
    /** @var array<string, int> */
    private array $boletimDicaPreload = [];
    /** @var array<string, list<array<string,mixed>>> */
    private array $componentesLayoutCache = [];

    public function __construct(?VidaEscolar $model = null)
    {
        $this->model = $model ?? new VidaEscolar();
        $this->db = Database::getInstance();
    }

    public function model(): VidaEscolar
    {
        return $this->model;
    }

    private function motor(): ResultadoAcademicoService
    {
        if ($this->motor === null) {
            $this->motor = new ResultadoAcademicoService();
        }
        return $this->motor;
    }

    public function quadroDoAluno(int $alunoId): ?array
    {
        if (!$this->model->schemaPronto() || $alunoId <= 0) {
            return null;
        }
        $fichas = $this->model->listarFichasAluno($alunoId);
        if ($fichas === []) {
            return null;
        }
        return $this->quadro((int) $fichas[0]['id']);
    }

    /**
     * Boletim oficial da vida escolar, no mesmo quadro da coordenação, para consulta.
     *
     * @return list<array{titulo:string,colunas:list<array{codigo:string,label:string}>,linhas:list<array{materia:string,notas:array<string,mixed>}>}>
     */
    public function quadrosPortal(int $alunoId): array
    {
        if ($alunoId <= 0 || !$this->model->schemaPronto()) {
            return [];
        }
        $pathPeriodo = dirname(__DIR__, 3) . '/Core/PeriodoLetivo.php';
        if (is_file($pathPeriodo) && !class_exists('PeriodoLetivo', false)) {
            require_once $pathPeriodo;
        }
        $saida = [];
        foreach ($this->model->listarFichasAluno($alunoId) as $ficha) {
            if (!is_array($ficha)) {
                continue;
            }
            $fichaId = (int) ($ficha['id'] ?? 0);
            if ($fichaId <= 0) {
                continue;
            }
            $quadro = $this->quadro($fichaId);
            if (!is_array($quadro)) {
                continue;
            }
            $ano = (int) ($ficha['ano_letivo'] ?? 0);
            $info = class_exists('PeriodoLetivo', false)
                ? PeriodoLetivo::doAno($ano > 0 ? $ano : (int) date('Y'))
                : ['quantidade' => 4, 'rotulos' => [1 => '1º Bimestre', 2 => '2º Bimestre', 3 => '3º Bimestre', 4 => '4º Bimestre']];
            $quantidade = max(1, (int) ($info['quantidade'] ?? 4));
            $rotulos = is_array($info['rotulos'] ?? null) ? $info['rotulos'] : [];
            $linhas = [];
            $periodosComDado = [];
            foreach ((array) ($quadro['grid'] ?? []) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $celulas = is_array($row['celulas'] ?? null) ? $row['celulas'] : [];
                $notas = [];
                for ($periodo = 1; $periodo <= $quantidade; $periodo++) {
                    $cel = is_array($celulas[$periodo] ?? null) ? $celulas[$periodo] : [];
                    $nota = $cel['nota'] ?? null;
                    if ($nota === null || $nota === '') {
                        $nota = $cel['conceito'] ?? null;
                    }
                    $faltas = $cel['faltas'] ?? null;
                    $notas['n' . $periodo] = is_numeric($nota) ? (float) $nota : (is_string($nota) && trim($nota) !== '' ? trim($nota) : null);
                    $notas['f' . $periodo] = is_numeric($faltas) ? (int) $faltas : null;
                    if ($notas['n' . $periodo] !== null || $notas['f' . $periodo] !== null) {
                        $periodosComDado[$periodo] = true;
                    }
                }
                $nome = trim((string) ($row['linha']['componente_nome'] ?? ''));
                $linhas[] = [
                    'materia' => $nome !== '' ? $nome : 'Sem matéria',
                    'notas' => $notas,
                ];
            }
            if ($linhas === [] || $periodosComDado === []) {
                continue;
            }
            $colunas = [];
            $unico = count($periodosComDado) === 1;
            foreach (array_keys($periodosComDado) as $periodo) {
                $colunas[] = [
                    'codigo' => 'n' . $periodo,
                    'label' => (string) ($rotulos[$periodo] ?? ($periodo . 'º')),
                ];
                $colunas[] = [
                    'codigo' => 'f' . $periodo,
                    'label' => $unico ? 'Faltas' : ('Faltas ' . $periodo . 'º'),
                ];
            }
            $turma = trim((string) ($ficha['turma_nome'] ?? ''));
            $titulo = 'Boletim' . ($ano > 0 ? ' ' . $ano : '');
            if ($turma !== '') {
                $titulo .= ' · ' . $turma;
            }
            $saida[] = [
                'titulo' => $titulo,
                'colunas' => $colunas,
                'linhas' => $linhas,
            ];
        }

        return $saida;
    }

    public static function aoVincularTurma(int $alunoId, int $turmaId, int $anoLetivo): void
    {
        try {
            $svc = new self();
            $ok = $svc->garantirFicha($alunoId, $turmaId, $anoLetivo, null);
            if (!empty($ok['success'])) {
                $svc->sincronizarDeEventosGerados(
                    $alunoId,
                    [],
                    null,
                    null,
                    (int) ($ok['id'] ?? 0) ?: null,
                    false,
                    false
                );
            }
        } catch (\Throwable $e) {
            error_log('VidaEscolar aoVincularTurma: ' . $e->getMessage());
        }
    }

    /**
     * Garante a ficha vazia do ano (matrícula / vínculo turma).
     *
     * @return array{success: bool, id?: int, criada?: bool, error?: string}
     */
    public function garantirFicha(int $alunoId, int $turmaId, int $anoLetivo, ?int $usuarioId = null): array
    {
        if (!$this->model->schemaPronto()) {
            return ['success' => false, 'error' => 'Migration da vida escolar ainda não foi aplicada.'];
        }
        if ($alunoId <= 0 || $turmaId <= 0 || $anoLetivo <= 0) {
            return ['success' => false, 'error' => 'Aluno, turma e ano letivo são obrigatórios.'];
        }

        $existente = $this->model->findFichaAlunoAno($alunoId, $anoLetivo, $turmaId);
        if ($existente) {
            $this->alinharFichaAoModelo($existente);
            return ['success' => true, 'id' => (int) $existente['id'], 'criada' => false];
        }

        $turma = $this->model->turmaPorId($turmaId);
        $matricula = $this->model->findMatriculaDaTurma($alunoId, $turmaId);
        $fichaId = $this->model->criarFicha([
            'aluno_id' => $alunoId,
            'turma_id' => $turmaId,
            'matricula_id' => $matricula['id'] ?? null,
            'ano_letivo' => $anoLetivo,
            'serie_nome' => $turma['serie'] ?? null,
            'status' => 'em_curso',
        ]);

        $componentes = $this->componentesParaNovaFicha($turmaId, $anoLetivo, $alunoId);
        $jaTemMateria = [];
        foreach ($this->model->listarLinhas($fichaId) as $linhaExistente) {
            $midExistente = (int) ($linhaExistente['materia_id'] ?? 0);
            if ($midExistente > 0) {
                $jaTemMateria[$midExistente] = true;
            }
        }
        $ordem = 0;
        foreach ($componentes as $comp) {
            $materiaId = (int) ($comp['materia_id'] ?? 0);
            if ($materiaId > 0 && isset($jaTemMateria[$materiaId])) {
                continue;
            }
            $ordem++;
            $linhaId = $this->model->criarLinha([
                'ficha_id' => $fichaId,
                'materia_id' => $materiaId > 0 ? $materiaId : null,
                'componente_nome' => (string) ($comp['componente_nome'] ?? 'Componente'),
                'carga_horaria' => null,
                'ordem' => $ordem,
            ]);
            if ($materiaId > 0) {
                $jaTemMateria[$materiaId] = true;
            }
            foreach ([1, 2, 3, 4, 0] as $periodo) {
                $this->model->criarCelula([
                    'linha_id' => $linhaId,
                    'periodo_numero' => $periodo,
                    'origem' => 'vazia',
                    'status' => 'aberta',
                ]);
            }
        }

        $this->model->registrarAuditoria([
            'ficha_id' => $fichaId,
            'acao' => 'criar_ficha',
            'valor_novo' => json_encode(['ano' => $anoLetivo, 'turma_id' => $turmaId], JSON_UNESCAPED_UNICODE),
            'usuario_id' => $usuarioId,
        ]);

        return ['success' => true, 'id' => $fichaId, 'criada' => true];
    }

    /**
     * Cria de uma vez as fichas que ainda não existem. Mesmos campos de garantirFicha.
     *
     * @param array<int, array<string,mixed>> $alunosAno
     * @param array<string, array<string,mixed>> $fichas
     * @return array<string, array<string,mixed>>
     */
    private function garantirFichasAusentesEmLote(array $alunosAno, array $fichas, int $ano, ?int $usuarioId): array
    {
        $faltantes = [];
        foreach ($alunosAno as $aid => $aluno) {
            $turmaId = (int) ($aluno['turma_id'] ?? 0);
            if ($turmaId <= 0 || isset($fichas[$aid . ':' . $turmaId])) {
                continue;
            }
            $faltantes[(int) $aid] = $turmaId;
        }
        if ($faltantes === []) {
            return $fichas;
        }

        $turmas = $this->model->turmasPorIds(array_values($faltantes));
        foreach ($turmas as $turmaId => $turma) {
            $this->turmaCache[(int) $turmaId] = $turma;
        }
        $matriculas = $this->model->matriculasPorAlunos(array_keys($faltantes));

        $paraInserir = [];
        foreach ($faltantes as $aid => $turmaId) {
            $turma = $turmas[$turmaId] ?? null;
            $matricula = $matriculas[$aid . ':' . $turmaId] ?? null;
            $paraInserir[] = [
                'aluno_id' => $aid,
                'turma_id' => $turmaId,
                'matricula_id' => is_array($matricula) ? (int) ($matricula['id'] ?? 0) ?: null : null,
                'ano_letivo' => $ano,
                'serie_nome' => is_array($turma) ? ($turma['serie'] ?? null) : null,
                'status' => 'em_curso',
                'observacao' => null,
            ];
        }

        $abriu = !$this->db->inTransaction();
        if ($abriu) {
            $this->db->beginTransaction();
        }
        try {
            $this->model->criarFichasEmLote($paraInserir);
            $novas = $this->model->listarFichasPorAlunosAno(array_keys($faltantes), $ano);
            $linhas = [];
            $auditoria = [];
            $fichaIds = [];
            foreach ($faltantes as $aid => $turmaId) {
                $ficha = $novas[$aid . ':' . $turmaId] ?? null;
                if (!is_array($ficha) || (int) ($ficha['id'] ?? 0) <= 0) {
                    continue;
                }
                $fichas[$aid . ':' . $turmaId] = $ficha;
                $fichaId = (int) $ficha['id'];
                $fichaIds[] = $fichaId;
                $ordem = 0;
                $jaTemMateria = [];
                // Cadastro (Modelos) manda; não herda layout de modelo já excluído.
                $componentes = $this->componentesParaNovaFicha($turmaId, $ano, $aid);
                foreach ($componentes as $comp) {
                    $materiaId = (int) ($comp['materia_id'] ?? 0);
                    if ($materiaId > 0 && isset($jaTemMateria[$materiaId])) {
                        continue;
                    }
                    $ordem++;
                    if ($materiaId > 0) {
                        $jaTemMateria[$materiaId] = true;
                    }
                    $linhas[] = [
                        'ficha_id' => $fichaId,
                        'materia_id' => $materiaId > 0 ? $materiaId : null,
                        'componente_nome' => (string) ($comp['componente_nome'] ?? 'Componente'),
                        'carga_horaria' => null,
                        'ordem' => $ordem,
                    ];
                }
                $auditoria[] = [
                    'ficha_id' => $fichaId,
                    'celula_id' => null,
                    'acao' => 'criar_ficha',
                    'campo' => null,
                    'valor_anterior' => null,
                    'valor_novo' => json_encode(['ano' => $ano, 'turma_id' => $turmaId], JSON_UNESCAPED_UNICODE),
                    'motivo' => null,
                    'usuario_id' => $usuarioId > 0 ? $usuarioId : null,
                    'usuario_nome' => null,
                    'usuario_perfil' => null,
                ];
            }
            $this->model->criarLinhasEmLote($linhas);
            $celulas = [];
            foreach ($this->model->listarLinhasPorFichas($fichaIds) as $linhasFicha) {
                foreach ($linhasFicha as $linha) {
                    $linhaId = (int) ($linha['id'] ?? 0);
                    if ($linhaId <= 0) {
                        continue;
                    }
                    foreach ([1, 2, 3, 4, 0] as $periodo) {
                        $celulas[] = [
                            'linha_id' => $linhaId,
                            'periodo_numero' => $periodo,
                            'origem' => 'vazia',
                            'status' => 'aberta',
                        ];
                    }
                }
            }
            $this->model->criarCelulasVaziasEmLote($celulas);
            $this->model->registrarAuditoriaEmLote($auditoria);
            if ($abriu) {
                $this->db->commit();
            }
        } catch (\Throwable $e) {
            if ($abriu && $this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }

        return $fichas;
    }

    /**
     * Se o aluno já tem boletim gerado ou resultado homologado e ainda não
     * tem ficha na Vida escolar, cria, preenche e homologa a ficha do ano.
     *
     * @param array<string,mixed>|null $usuario
     * @return array{success:bool,id?:int,criada?:bool,error?:string}
     */
    public function materializarFichaOficialSeFaltar(int $alunoId, ?array $usuario = null): array
    {
        if (!$this->model->schemaPronto() || $alunoId <= 0) {
            return ['success' => false, 'error' => 'Migration da vida escolar ainda não foi aplicada.'];
        }
        $aluno = $this->model->alunoPorId($alunoId);
        if (!$aluno) {
            return ['success' => false, 'error' => 'Aluno não encontrado.'];
        }
        $ctx = $this->resolverContextoFicha($alunoId, $aluno);
        if ($ctx === null) {
            return ['success' => false, 'error' => 'Aluno sem turma ou ano letivo.'];
        }

        $usuario = is_array($usuario) ? $usuario : [];
        $existente = $this->model->findFichaAlunoAno($alunoId, $ctx['ano_letivo'], $ctx['turma_id']);
        if ($existente) {
            $fichaId = (int) $existente['id'];
            $temHomolog = $this->alunoTemResultadoHomologado($alunoId, $ctx['turma_id'], $ctx['ano_letivo']);
            if ($this->fichaSemNotas($fichaId) || $this->fichaSemFaltasNasNotas($fichaId)) {
                $this->sincronizarDeEventosGerados($alunoId, $usuario, null, null, $fichaId, false, false);
                if ($temHomolog) {
                    $this->homologarFicha($fichaId, $usuario);
                }
            }
            return ['success' => true, 'id' => $fichaId, 'criada' => false];
        }

        $temGerados = $this->model->listarResultadosGeradosOficiais($alunoId) !== [];
        $temHomolog = $this->alunoTemResultadoHomologado($alunoId, $ctx['turma_id'], $ctx['ano_letivo']);
        if (!$temGerados && !$temHomolog) {
            return ['success' => true, 'id' => 0, 'criada' => false];
        }

        $ok = $this->garantirFicha(
            $alunoId,
            $ctx['turma_id'],
            $ctx['ano_letivo'],
            isset($usuario['id']) ? (int) $usuario['id'] : null
        );
        if (empty($ok['success'])) {
            return $ok;
        }
        $fichaId = (int) ($ok['id'] ?? 0);
        $this->sincronizarDeEventosGerados($alunoId, $usuario, null, null, $fichaId, false, false);
        if ($temHomolog) {
            $this->homologarFicha($fichaId, $usuario);
        }

        return ['success' => true, 'id' => $fichaId, 'criada' => !empty($ok['criada'])];
    }

    /**
     * Cria a ficha da Vida Escolar para cada aluno coberto pelo boletim oficial do ano
     * e copia as notas já geradas. Não homologa: ficha homologada não é reescrita.
     *
     * @param list<int> $turmaIdsFiltro vazio = todas as turmas do boletim
     * @param array<string,mixed> $usuario
     * @return array{criadas:int,sincronizadas:int,pendentes:int,processados:int}
     */
    public function garantirFichasDoLayoutOficial(int $anoLetivo, array $turmaIdsFiltro = [], array $usuario = [], int $limite = 0): array
    {
        $vazio = ['criadas' => 0, 'sincronizadas' => 0, 'pendentes' => 0, 'processados' => 0];
        if (!$this->model->schemaPronto() || $anoLetivo <= 0) {
            return $vazio;
        }
        $layout = new \App\Modulos\EventosAvaliativos\Models\BoletimLayout();
        $turmas = $layout->turmasCobertas($anoLetivo, $turmaIdsFiltro);
        if ($turmas === []) {
            return $vazio;
        }
        $alunos = $this->model->listarAlunosDasTurmas($turmas, $anoLetivo);
        if ($alunos === []) {
            return $vazio;
        }

        $ids = [];
        foreach ($alunos as $row) {
            $ids[] = (int) $row['aluno_id'];
        }
        $fichas = $this->model->listarFichasPorAlunosAno($ids, $anoLetivo);
        $fichaIds = [];
        foreach ($fichas as $ficha) {
            $fichaIds[] = (int) ($ficha['id'] ?? 0);
        }
        $comNota = $this->model->idsFichasComNota($fichaIds);
        $fila = [];
        foreach ($alunos as $row) {
            $alunoId = (int) ($row['aluno_id'] ?? 0);
            $turmaId = (int) ($row['turma_id'] ?? 0);
            if ($alunoId <= 0 || $turmaId <= 0) {
                continue;
            }
            $ficha = $fichas[$alunoId . ':' . $turmaId] ?? null;
            if (is_array($ficha) && ($ficha['status'] ?? '') === 'homologada') {
                continue;
            }
            $fichaId = (int) (is_array($ficha) ? ($ficha['id'] ?? 0) : 0);
            if ($fichaId > 0 && isset($comNota[$fichaId])) {
                continue;
            }
            $fila[] = $row;
        }
        $restantes = count($fila);
        if ($limite > 0 && $restantes > $limite) {
            $fila = array_slice($fila, 0, $limite);
        }
        if ($fila === []) {
            return $vazio;
        }
        set_time_limit($limite > 0 ? 40 : 120);

        $usuarioId = (int) ($usuario['id'] ?? 0);
        $criadas = 0;
        $sincronizadas = 0;
        $processados = 0;
        foreach ($fila as $row) {
            $alunoId = (int) $row['aluno_id'];
            $turmaId = (int) $row['turma_id'];
            $ficha = $fichas[$alunoId . ':' . $turmaId] ?? null;
            if (!is_array($ficha)) {
                $ok = $this->garantirFicha($alunoId, $turmaId, $anoLetivo, $usuarioId > 0 ? $usuarioId : null);
                if (empty($ok['success'])) {
                    continue;
                }
                $fichaId = (int) ($ok['id'] ?? 0);
                if ($fichaId <= 0) {
                    continue;
                }
                if (!empty($ok['criada'])) {
                    $criadas++;
                }
                $ficha = $this->model->findFicha($fichaId) ?: ['id' => $fichaId, 'status' => 'em_curso'];
                $fichas[$alunoId . ':' . $turmaId] = $ficha;
            }
            $fichaId = (int) ($ficha['id'] ?? 0);
            if ($fichaId <= 0 || ($ficha['status'] ?? '') === 'homologada') {
                continue;
            }
            try {
                $sync = $this->sincronizarDeEventosGerados($alunoId, $usuario, null, null, $fichaId, false, false);
                if (empty($sync['success'])) {
                    continue;
                }
                $processados++;
                $sincronizadas += (int) ($sync['atualizadas'] ?? 0);
            } catch (\Throwable $e) {
                error_log('Vida escolar sincronizar ficha do boletim aluno #' . $alunoId . ': ' . $e->getMessage());
            }
        }

        return [
            'criadas' => $criadas,
            'sincronizadas' => $sincronizadas,
            'pendentes' => max(0, $restantes - $processados),
            'processados' => $processados,
        ];
    }

    /**
     * Regrava notas e faltas da ficha a partir dos eventos oficiais (seed/demo).
     *
     * @param array<string,mixed> $usuario
     * @return array{success:bool,id?:int,error?:string}
     */
    public function reescreverFichaDeEventos(int $fichaId, array $usuario = []): array
    {
        $ficha = $this->model->findFicha($fichaId);
        if (!$ficha) {
            return ['success' => false, 'error' => 'Ficha não encontrada.'];
        }
        $alunoId = (int) ($ficha['aluno_id'] ?? 0);
        $this->model->atualizarFicha($fichaId, ['status' => 'em_curso']);
        foreach ($this->model->listarCelulas($fichaId) as $c) {
            if (($c['origem'] ?? '') === 'externa') {
                continue;
            }
            $this->model->atualizarCelula((int) $c['id'], ['status' => 'aberta']);
        }
        $ok = $this->sincronizarDeEventosGerados($alunoId, $usuario, null, null, $fichaId, false, true, true);
        if (empty($ok['success'])) {
            return $ok;
        }
        $this->homologarFicha($fichaId, $usuario);
        return ['success' => true, 'id' => $fichaId];
    }

    /**
     * @param array<string,mixed> $aluno
     * @return array{turma_id:int,ano_letivo:int}|null
     */
    private function resolverContextoFicha(int $alunoId, array $aluno): ?array
    {
        $turmaId = (int) ($aluno['turma_id'] ?? 0);
        $ano = (int) ($aluno['turma_ano_letivo'] ?? 0);
        if ($turmaId > 0 && $ano > 0) {
            return ['turma_id' => $turmaId, 'ano_letivo' => $ano];
        }
        try {
            $mat = $this->db->fetch(
                "SELECT m.turma_id, al.ano AS ano_letivo
                 FROM matricula m
                 INNER JOIN ano_letivo al ON al.id = m.ano_letivo_id
                 WHERE m.aluno_id = :aid
                 ORDER BY (m.status = 'ativa') DESC, al.ano DESC, m.id DESC
                 LIMIT 1",
                ['aid' => $alunoId]
            );
            $tid = (int) ($mat['turma_id'] ?? 0);
            $anoM = (int) ($mat['ano_letivo'] ?? 0);
            if ($tid > 0 && $anoM > 0) {
                return ['turma_id' => $tid, 'ano_letivo' => $anoM];
            }
        } catch (\Throwable $e) {
            // matrícula ainda não migrada
        }
        return null;
    }

    /**
     * O resultado do ano deste aluno nesta turma está homologado no fechamento?
     * É o que decide o selo de homologado para a escola e para a família. A ficha
     * travada na vida escolar ou o boletim gerado não decidem.
     *
     * @param array<string,mixed> $ficha
     */
    public function resultadoDoAnoHomologado(array $ficha): bool
    {
        return $this->alunoTemResultadoHomologado(
            (int) ($ficha['aluno_id'] ?? 0),
            (int) ($ficha['turma_id'] ?? 0),
            (int) ($ficha['ano_letivo'] ?? 0)
        );
    }

    /**
     * Texto do selo do boletim do ano. Família (somente leitura): "Boletim homologado."
     * ou "Resultado parcial: ainda não homologado.". Escola: o selo só quando o fechamento
     * homologou; a ficha travada com o fechamento aberto diz isso, sem chamar de homologado.
     *
     * @param array<string,mixed> $quadro
     */
    public static function seloResultadoDoAno(array $quadro, bool $somenteLeitura): ?string
    {
        $homologado = !empty($quadro['resultado_homologado']);
        $ficha = is_array($quadro['ficha'] ?? null) ? $quadro['ficha'] : [];
        $travada = ($ficha['status'] ?? '') === 'homologada';
        if ($somenteLeitura) {
            return $homologado ? 'Boletim homologado.' : 'Resultado parcial: ainda não homologado.';
        }
        if ($homologado && $travada) {
            return 'Boletim homologado — notas travadas. Para corrigir, reabra o período abaixo (motivo obrigatório; fica na auditoria).';
        }
        if ($homologado) {
            return 'Boletim homologado.';
        }
        if ($travada) {
            return 'Notas travadas na vida escolar, mas o resultado do ano ainda não foi homologado no fechamento. Para corrigir, reabra o período abaixo (motivo obrigatório; fica na auditoria).';
        }

        return null;
    }

    private function alunoTemResultadoHomologado(int $alunoId, int $turmaId, int $anoLetivo): bool
    {
        try {
            $tem = $this->db->fetch("SHOW TABLES LIKE 'resultado_academico'");
            if (!$tem) {
                return false;
            }
            $row = $this->db->fetch(
                "SELECT id FROM resultado_academico
                  WHERE aluno_id = :aid AND turma_id = :tid AND ano_letivo = :ano
                    AND periodo_tipo = 'ano' AND status = 'homologado'
                  LIMIT 1",
                ['aid' => $alunoId, 'tid' => $turmaId, 'ano' => $anoLetivo]
            );
            return is_array($row);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function fichaSemNotas(int $fichaId): bool
    {
        foreach ($this->model->listarCelulas($fichaId) as $c) {
            if (isset($c['nota']) && $c['nota'] !== null && $c['nota'] !== '') {
                return false;
            }
        }
        return true;
    }

    /** Célula com nota e coluna de falta ainda vazia (ex.: JSON gerado com faltas:null). */
    private function fichaSemFaltasNasNotas(int $fichaId): bool
    {
        foreach ($this->model->listarCelulas($fichaId) as $c) {
            $periodo = (int) ($c['periodo_numero'] ?? -1);
            if ($periodo < 1 || $periodo > 4) {
                continue;
            }
            $temNota = isset($c['nota']) && $c['nota'] !== null && $c['nota'] !== '';
            if (!$temNota) {
                continue;
            }
            if (!isset($c['faltas']) || $c['faltas'] === null || $c['faltas'] === '') {
                return true;
            }
        }
        return false;
    }

    /**
     * Quadro componente × bimestres para tela/PDF.
     *
     * @return array<string,mixed>|null
     */
    public function quadro(int $fichaId, bool $somenteLeitura = false): ?array
    {
        $ficha = $this->model->findFicha($fichaId);
        if (!$ficha) {
            return null;
        }
        if (!$somenteLeitura) {
            $this->alinharFichaAoModelo($ficha);
            $this->garantirLinhasDeGrupo($ficha);
            if (($ficha['status'] ?? '') !== 'homologada') {
                try {
                    $this->reaplicarNotasMeioAno($ficha);
                } catch (\Throwable $e) {
                    error_log('Vida escolar notas meio do ano ficha #' . $fichaId . ': ' . $e->getMessage());
                }
            }
        }
        $linhas = $this->model->listarLinhas($fichaId);
        $celulas = $this->model->listarCelulas($fichaId);
        $porLinha = [];
        foreach ($celulas as $c) {
            $lid = (int) $c['linha_id'];
            $porLinha[$lid][(int) $c['periodo_numero']] = $c;
        }
        $idsOcultos = $this->materiaIdsOcultosPorAgrupamento(
            (int) ($ficha['aluno_id'] ?? 0),
            (int) ($ficha['ano_letivo'] ?? 0),
            $linhas,
            $porLinha
        );
        $linhas = $this->linhasUnicasDoQuadro($ficha, $linhas, $idsOcultos);
        $modelo = $this->modeloOficialDaFicha($ficha);
        $finalidadeQuadro = $this->finalidadeResultadosDaFicha(
            is_array($modelo) ? $modelo : null,
            (int) ($ficha['turma_id'] ?? 0)
        );
        $coberturaBims = $this->mapaCoberturaBimestresGerados(
            (int) ($ficha['aluno_id'] ?? 0),
            (int) ($ficha['ano_letivo'] ?? 0),
            (int) ($modelo['id'] ?? 0),
            0,
            $finalidadeQuadro
        );
        $fichaCriadaTs = strtotime((string) ($ficha['created_at'] ?? '')) ?: 0;
        // Decisão 34: a nota final vem do boletim gerado com a Regra (a mesma função do quadro, do
        // PDF, do portal e do app). Escola sem o padrão Educa (Colag, XDQ): segue como era.
        $notasFinais = \App\Core\PadraoEduca::ativo()
            ? (new \App\Modulos\VidaEscolar\Services\ProntuarioVidaEscolarService())->notasFinaisDoBoletimGerado((int) ($ficha['aluno_id'] ?? 0), $ficha)
            : null;
        $grid = [];
        $ocultarPortugues = $this->fichaItinerarioHumanidades($ficha);
        foreach ($linhas as $l) {
            if ($ocultarPortugues && $this->componenteEhLinguaPortuguesa((string) ($l['componente_nome'] ?? ''))) {
                continue;
            }
            $lid = (int) $l['id'];
            $mid = (int) ($l['materia_id'] ?? 0);
            $orfao = $fichaCriadaTs > 0 && strtotime((string) ($l['created_at'] ?? '')) > 0
                && strtotime((string) $l['created_at']) < ($fichaCriadaTs - 5);
            $celulasVisiveis = $this->celulasQuadroVisiveis(
                $porLinha[$lid] ?? [],
                $mid,
                $coberturaBims,
                $orfao,
                (string) ($l['componente_nome'] ?? '')
            );
            $grid[] = [
                'linha' => $l,
                'celulas' => $celulasVisiveis,
                'nota_final' => is_array($notasFinais) ? ($notasFinais['notas'][$mid] ?? null) : null,
            ];
        }

        $layout = $this->layoutExibicaoDaFicha($ficha);

        return [
            // Decisão 30: a peça "Situação" de um período lê o resultado do fechamento (fonte única).
            // Escola sem o padrão Educa (Colag, XDQ): null, e a peça segue como era.
            'situacao_periodo' => \App\Core\PadraoEduca::ativo() ? self::situacoesDasFaixas($ficha, $layout) : null,
            'ficha' => $ficha,
            'resultado_homologado' => $this->resultadoDoAnoHomologado($ficha),
            'grid' => $grid,
            // Decisão 34: null = escola sem o padrão Educa (fórmula antiga); false = sem boletim gerado.
            'nota_final_do_boletim' => !\App\Core\PadraoEduca::ativo() ? null : (is_array($notasFinais) ? ['casas' => $notasFinais['casas']] : false),
            'periodos' => self::PERIODOS,
            'auditoria' => $this->model->listarAuditoria($fichaId, 40),
            'log_meio_ano' => $this->model->listarAuditoriaAcao($fichaId, 'importar_meio_ano', 50),
            'modelo_nome' => is_array($modelo) ? (string) ($modelo['nome'] ?? '') : '',
            'layout_exibicao' => $layout,
            'escala_nota' => $this->escalaDaFicha($ficha, $layout),
        ];
    }

    /**
     * Decisão 30: para cada período que tem a peça "Situação" no quadro, o nome de cada matéria no
     * período (SituacaoNoPeriodo, o mesmo do fechamento). Sem a peça, nada é calculado.
     *
     * @param array<string,mixed> $ficha
     * @param array<string,mixed>|null $layout
     * @return array<int, array<string, array<string,mixed>>>
     */
    public static function situacoesDasFaixas(array $ficha, ?array $layout, ?\App\Modulos\Fechamento\Services\SituacaoNoPeriodo $fonte = null): array
    {
        $periodos = [];
        foreach ((array) ($layout['faixas'] ?? []) as $faixa) {
            foreach ((array) ($faixa['colunas'] ?? []) as $c) {
                if (($c['peca'] ?? '') === 'situacao' && (int) ($c['periodo'] ?? 0) > 0) {
                    $periodos[(int) $c['periodo']] = true;
                }
            }
        }
        $ano = (int) ($ficha['ano_letivo'] ?? 0);
        if ($periodos === [] || $ano <= 0) {
            return [];
        }
        $fonte ??= new \App\Modulos\Fechamento\Services\SituacaoNoPeriodo();
        $tipo = (string) (\App\Core\PeriodoLetivo::doAno($ano)['tipo'] ?? 'bimestre');
        $out = [];
        foreach (array_keys($periodos) as $n) {
            $out[$n] = $fonte->doAluno((int) ($ficha['aluno_id'] ?? 0), (int) ($ficha['turma_id'] ?? 0), $ano, $tipo, $n);
        }

        return $out;
    }

    /**
     * Nota final do portal. Ficha homologada e o boletim Colag não são recalculados.
     *
     * @param array<string,mixed> $regra
     * @param array<int,array<string,mixed>> $celulas
     */
    public static function notaFinalDoPortal(array $regra, array $celulas, mixed $rf, bool $homologada): ?float
    {
        if ($homologada || \App\Modulos\Boletim26Colag\Services\Boletim26ColagService::ativo()) {
            return null;
        }
        $periodo = [];
        foreach ($celulas as $numero => $celula) {
            $n = (int) $numero;
            if ($n < 1 || $n > 6 || !is_array($celula)) {
                continue;
            }
            $periodo[$n] = $celula;
        }
        if ($periodo === []) {
            return null;
        }
        $fechado = \App\Modulos\Fechamento\Services\NotaFinalSaida::doPortal($regra, $periodo, $rf);

        return $fechado['nf'];
    }

    /**
     * @param array<string,mixed> $ficha
     * @return array<string,mixed>
     */
    private function regraDoPortal(array $ficha): array
    {
        $ano = (int) ($ficha['ano_letivo'] ?? 0);
        $turmaId = (int) ($ficha['turma_id'] ?? 0);
        $chave = $ano . ':' . $turmaId;
        if (isset($this->regraAcadCache[$chave]) && is_array($this->regraAcadCache[$chave])) {
            return $this->regraAcadCache[$chave];
        }
        try {
            $turma = $turmaId > 0 ? $this->db->fetch(
                'SELECT id, curso_novo_id, serie_id, matriz_curricular_id FROM turmas WHERE id = :id',
                ['id' => $turmaId]
            ) : [];
            $regra = $this->motor()->resolverRegra(
                \App\Modulos\Fechamento\Services\ResultadoHomologacaoService::contextoDaRegra(
                    is_array($turma) ? $turma : ['id' => $turmaId],
                    $ano,
                    ['tipo' => 'ano', 'numero' => 0],
                    (int) ($ficha['aluno_id'] ?? 0)
                )
            );
        } catch (\Throwable $e) {
            $regra = null;
        }
        if (!is_array($regra)) {
            $regra = ['media_minima' => 6];
        }
        $recuperacoes = [];
        try {
            $recuperacoes = (new \App\Modulos\RegrasAcademicas\Models\RecuperacaoConfig())
                ->listarDaRegra((int) ($regra['id'] ?? 0));
        } catch (\Throwable $e) {
            $recuperacoes = [];
        }
        $this->regraAcadCache[$chave] = \App\Modulos\Fechamento\Services\CalculoResultadoService::regraDoCadastro($regra, $recuperacoes);

        return $this->regraAcadCache[$chave];
    }

    /**
     * Secretaria lança/corrige célula aberta ou reaberta. Não altera externa homologada.
     *
     * @param array<string,mixed> $input
     * @param array<string,mixed> $usuario
     * @return array{success: bool, error?: string}
     */
    public function salvarCelula(int $celulaId, array $input, array $usuario, ?int $alunoId = null): array
    {
        $cel = $this->model->findCelula($celulaId);
        if (!$cel) {
            return ['success' => false, 'error' => 'Célula não encontrada.'];
        }
        $ficha = $this->model->findFicha((int) $cel['ficha_id']);
        if (!$ficha) {
            return ['success' => false, 'error' => 'Ficha não encontrada.'];
        }
        if ($alunoId !== null && $alunoId > 0 && (int) ($ficha['aluno_id'] ?? 0) !== $alunoId) {
            return ['success' => false, 'error' => 'Célula não pertence a este aluno.'];
        }
        if (($ficha['status'] ?? '') === 'homologada' && ($cel['status'] ?? '') !== 'reaberta') {
            return ['success' => false, 'error' => 'Ficha homologada. Reabra o período com motivo para corrigir.'];
        }
        if (in_array($cel['status'] ?? '', ['fechada', 'homologada'], true)) {
            return ['success' => false, 'error' => 'Célula fechada. Reabra com motivo para alterar.'];
        }
        if (($cel['origem'] ?? '') === 'externa' && ($cel['status'] ?? '') !== 'reaberta' && ($cel['status'] ?? '') !== 'aberta') {
            return ['success' => false, 'error' => 'Resultado de outra escola não pode ser alterado pelo lançamento comum.'];
        }

        $antes = [
            'nota' => $cel['nota'],
            'conceito' => $cel['conceito'],
            'faltas' => $cel['faltas'],
            'origem' => $cel['origem'],
        ];

        $lida = EscalaNota::ler($input['nota'] ?? null);
        if (!$lida['ok']) {
            return ['success' => false, 'error' => $lida['erro']];
        }
        $nota = $lida['nota'];
        $erroEscala = EscalaNota::rejeitar($nota, $this->escalaDaFicha($ficha));
        if ($erroEscala !== null) {
            return ['success' => false, 'error' => $erroEscala];
        }
        $conceito = trim((string) ($input['conceito'] ?? '')) ?: null;
        $faltas = isset($input['faltas']) && $input['faltas'] !== '' ? (int) $input['faltas'] : null;
        $origem = (string) ($input['origem'] ?? $cel['origem'] ?? 'calculada');
        if (!in_array($origem, ['vazia', 'calculada', 'externa', 'mista'], true)) {
            $origem = 'calculada';
        }
        if ($nota === null && $conceito === null) {
            $origem = 'vazia';
        } elseif ($origem !== 'externa') {
            // Lançamento da secretaria. 'calculada' sem evento gerado é escondida na leitura da ficha e no PDF.
            $origem = 'mista';
        }

        $this->model->atualizarCelula($celulaId, [
            'nota' => $nota,
            'conceito' => $conceito,
            'faltas' => $faltas,
            'origem' => $origem,
            'escola_origem' => trim((string) ($input['escola_origem'] ?? $cel['escola_origem'] ?? '')) ?: null,
            'nota_original' => trim((string) ($input['nota_original'] ?? $cel['nota_original'] ?? '')) ?: null,
            'escala_original' => trim((string) ($input['escala_original'] ?? $cel['escala_original'] ?? '')) ?: null,
            'observacao' => trim((string) ($input['observacao'] ?? $cel['observacao'] ?? '')) ?: null,
            'versao' => (int) ($cel['versao'] ?? 1) + ((($cel['status'] ?? '') === 'reaberta') ? 1 : 0),
        ]);

        $this->recalcularFinal((int) $cel['linha_id']);

        $this->model->registrarAuditoria([
            'ficha_id' => (int) $cel['ficha_id'],
            'celula_id' => $celulaId,
            'acao' => 'salvar_celula',
            'campo' => 'nota',
            'valor_anterior' => json_encode($antes, JSON_UNESCAPED_UNICODE),
            'valor_novo' => json_encode(['nota' => $nota, 'conceito' => $conceito, 'faltas' => $faltas, 'origem' => $origem], JSON_UNESCAPED_UNICODE),
            'motivo' => trim((string) ($input['motivo'] ?? '')) ?: null,
            'usuario_id' => (int) ($usuario['id'] ?? 0) ?: null,
            'usuario_nome' => $usuario['nome'] ?? null,
            'usuario_perfil' => $usuario['tipo'] ?? null,
        ]);

        return ['success' => true];
    }

    /**
     * Fecha as células preenchidas de um bimestre (1-4).
     *
     * @return array{success: bool, error?: string, fechadas?: int}
     */
    public function fecharBimestre(int $fichaId, int $bimestre, array $usuario): array
    {
        if ($bimestre < 1 || $bimestre > 4) {
            return ['success' => false, 'error' => 'Bimestre inválido.'];
        }
        $ficha = $this->model->findFicha($fichaId);
        if (!$ficha || ($ficha['status'] ?? '') === 'homologada') {
            return ['success' => false, 'error' => 'Ficha indisponível para fechamento.'];
        }
        $n = 0;
        foreach ($this->model->listarCelulas($fichaId) as $c) {
            if ((int) $c['periodo_numero'] !== $bimestre) {
                continue;
            }
            if (($c['status'] ?? '') !== 'aberta' && ($c['status'] ?? '') !== 'reaberta') {
                continue;
            }
            if (($c['origem'] ?? '') === 'vazia') {
                continue;
            }
            $this->model->atualizarCelula((int) $c['id'], ['status' => 'fechada']);
            $n++;
        }
        $this->model->registrarAuditoria([
            'ficha_id' => $fichaId,
            'acao' => 'fechar_bimestre',
            'valor_novo' => (string) $bimestre,
            'usuario_id' => (int) ($usuario['id'] ?? 0) ?: null,
            'usuario_nome' => $usuario['nome'] ?? null,
            'usuario_perfil' => $usuario['tipo'] ?? null,
        ]);
        return ['success' => true, 'fechadas' => $n];
    }

    /**
     * Homologa a ficha do ano (trava células não vazias e gera linha de escolarização interna).
     *
     * @return array{success: bool, error?: string}
     */
    public function homologarFicha(int $fichaId, array $usuario): array
    {
        $ficha = $this->model->findFicha($fichaId);
        if (!$ficha) {
            return ['success' => false, 'error' => 'Ficha não encontrada.'];
        }
        if (($ficha['status'] ?? '') === 'homologada') {
            return ['success' => true];
        }
        foreach ($this->model->listarLinhas($fichaId) as $linha) {
            $this->recalcularFinal((int) $linha['id']);
        }
        foreach ($this->model->listarCelulas($fichaId) as $c) {
            if (($c['origem'] ?? '') === 'vazia') {
                continue;
            }
            if (($c['status'] ?? '') !== 'homologada') {
                $this->model->atualizarCelula((int) $c['id'], ['status' => 'homologada']);
            }
        }
        $this->model->atualizarFicha($fichaId, [
            'status' => 'homologada',
            'homologada_em' => date('Y-m-d H:i:s'),
            'homologada_por' => (int) ($usuario['id'] ?? 0) ?: null,
        ]);
        $this->sincronizarEscolarizacaoInterna($fichaId);
        $this->model->registrarAuditoria([
            'ficha_id' => $fichaId,
            'acao' => 'homologar',
            'usuario_id' => (int) ($usuario['id'] ?? 0) ?: null,
            'usuario_nome' => $usuario['nome'] ?? null,
            'usuario_perfil' => $usuario['tipo'] ?? null,
        ]);
        return ['success' => true];
    }

    public function sincronizarEscolarizacaoDaFicha(int $fichaId): void
    {
        $this->sincronizarEscolarizacaoInterna($fichaId);
    }

    /**
     * Reabre célula ou bimestre inteiro. Motivo obrigatório.
     *
     * @return array{success: bool, error?: string}
     */
    public function reabrir(int $fichaId, int $bimestre, string $motivo, array $usuario, ?int $celulaId = null): array
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            return ['success' => false, 'error' => 'Informe o motivo da reabertura.'];
        }
        $ficha = $this->model->findFicha($fichaId);
        if (!$ficha) {
            return ['success' => false, 'error' => 'Ficha não encontrada.'];
        }
        $alvos = [];
        foreach ($this->model->listarCelulas($fichaId) as $c) {
            if ($celulaId !== null && $celulaId > 0 && (int) $c['id'] !== $celulaId) {
                continue;
            }
            if ($celulaId === null && $bimestre >= 1 && $bimestre <= 4 && (int) $c['periodo_numero'] !== $bimestre) {
                continue;
            }
            if (!in_array($c['status'] ?? '', ['fechada', 'homologada'], true)) {
                continue;
            }
            $alvos[] = $c;
        }
        if ($alvos === []) {
            return ['success' => false, 'error' => 'Nenhuma célula homologada/fechada para reabrir.'];
        }
        if (($ficha['status'] ?? '') === 'homologada') {
            $this->model->atualizarFicha($fichaId, [
                'status' => 'em_curso',
                'versao' => (int) ($ficha['versao'] ?? 1) + 1,
            ]);
        }
        foreach ($alvos as $c) {
            $this->model->atualizarCelula((int) $c['id'], [
                'status' => 'reaberta',
                'versao' => (int) ($c['versao'] ?? 1) + 1,
            ]);
            $this->model->registrarAuditoria([
                'ficha_id' => $fichaId,
                'celula_id' => (int) $c['id'],
                'acao' => 'reabrir',
                'valor_anterior' => json_encode(['status' => $c['status'], 'nota' => $c['nota']], JSON_UNESCAPED_UNICODE),
                'motivo' => $motivo,
                'usuario_id' => (int) ($usuario['id'] ?? 0) ?: null,
                'usuario_nome' => $usuario['nome'] ?? null,
                'usuario_perfil' => $usuario['tipo'] ?? null,
            ]);
        }
        return ['success' => true];
    }

    /**
     * Copia médias e faltas dos eventos oficiais (Notas e Boletim) para a ficha.
     *
     * @return array{success: bool, atualizadas?: int, error?: string}
     */
    public function alimentarDoCalculo(int $alunoId, ?string $periodoRef = null, ?array $usuario = null, ?int $fichaId = null): array
    {
        // forcarEscrita: corrige células já abertas/fechadas (exceto externa) com a média final oficial.
        // O merge abaixo usa "primeiro id vence" (igual ao documento oficial) para não trocar 7→6
        // quando há duas gerações vigentes.
        return $this->sincronizarDeEventosGerados($alunoId, $usuario ?? [], null, $periodoRef, $fichaId, true, true, true);
    }

    /**
     * Grava na ficha todas as linhas oficiais de boletim_resultados_gerados (preview=0).
     * Evento de Notas preenche a coluna do bimestre; evento de Boletim (legado) preenche B1–B4.
     * A coluna FINAL sai da formula_media da regra acadêmica.
     *
     * @return array{success: bool, atualizadas?: int, error?: string}
     */
    public function sincronizarDeEventosGerados(
        int $alunoId,
        array $usuario = [],
        ?int $regraId = null,
        ?string $periodoRef = null,
        ?int $fichaId = null,
        bool $registrarAuditoria = true,
        bool $incluirReabertas = false,
        bool $forcarEscrita = false
    ): array {
        if (!$this->model->schemaPronto()) {
            return ['success' => false, 'error' => 'Migration da vida escolar ainda não foi aplicada.'];
        }
        $aluno = $this->model->alunoPorId($alunoId);
        if (!$aluno) {
            return ['success' => false, 'error' => 'Aluno não encontrado.'];
        }
        if ($fichaId !== null && $fichaId > 0) {
            $ficha = $this->model->findFicha($fichaId);
            if (!$ficha || (int) ($ficha['aluno_id'] ?? 0) !== $alunoId) {
                return ['success' => false, 'error' => 'Ficha não encontrada para este aluno.'];
            }
            $ano = (int) ($ficha['ano_letivo'] ?? 0);
            $turmaId = (int) ($ficha['turma_id'] ?? 0);
            if ($ano <= 0 || $turmaId <= 0) {
                return ['success' => false, 'error' => 'Ficha sem turma ou ano letivo.'];
            }
        } else {
            $ano = (int) ($aluno['turma_ano_letivo'] ?? date('Y'));
            $turmaId = (int) ($aluno['turma_id'] ?? 0);
            if ($turmaId <= 0) {
                return ['success' => false, 'error' => 'Aluno sem turma.'];
            }
            $ok = $this->garantirFicha($alunoId, $turmaId, $ano, $usuario['id'] ?? null);
            if (empty($ok['success'])) {
                return $ok;
            }
            $fichaId = (int) $ok['id'];
            $ficha = $this->model->findFicha($fichaId);
        }

        if (!is_array($ficha)) {
            return ['success' => false, 'error' => 'Ficha não encontrada para este aluno.'];
        }
        if (($ficha['status'] ?? '') === 'homologada') {
            return ['success' => true, 'atualizadas' => 0];
        }

        $this->alinharFichaAoModelo($ficha);
        $this->garantirLinhasDeGrupo($ficha);
        $linhas = $this->model->listarLinhas($fichaId);
        $porId = [];
        $porNome = [];
        foreach ($linhas as $linha) {
            $mid = (int) ($linha['materia_id'] ?? 0);
            if ($mid > 0) {
                $porId[$mid] = $linha;
            }
            $nome = mb_strtolower(trim((string) ($linha['componente_nome'] ?? '')));
            if ($nome !== '') {
                $porNome[$nome] = $linha;
            }
        }

        $n = 0;
        $linhasTocadas = [];
        $modeloFicha = $this->modeloOficialDaFicha($ficha);
        $modeloBoletimId = (int) (($modeloFicha ?? [])['id'] ?? 0);
        $boletimOficialTurmaId = $this->idBoletimOficialDaTurma(is_array($ficha) ? $ficha : []);
        // Finalidade do MODELO manda (Colag: itinerário oficial em turma extra).
        // Só cai em complementar por curso extra quando não há modelo na ficha.
        $finalidadeResultados = $this->finalidadeResultadosDaFicha(
            is_array($modeloFicha) ? $modeloFicha : null,
            (int) ($ficha['turma_id'] ?? 0)
        );
        /** @var array<int, array<int, array{nota:?float, faltas:?int, prio:int}>> */
        $propostas = [];
        foreach ($this->model->listarResultadosGeradosPorFinalidade($alunoId, $finalidadeResultados) as $row) {
            if (!$this->eventoPertenceAoAno($row, $ano)) {
                continue;
            }
            if (!$this->resultadoPertenceAoModelo($row, $modeloBoletimId, $boletimOficialTurmaId, $finalidadeResultados)) {
                continue;
            }
            $mid = (int) ($row['materia_id'] ?? 0);
            $nomeExibir = trim((string) ($row['materia_nome'] ?? ''));
            $linha = $this->resolverLinhaFichaParaResultado(
                (int) $fichaId,
                $mid,
                $nomeExibir,
                $porId,
                $porNome,
                $linhas,
                $alunoId,
                $ano,
                (int) ($row['ordem_linha'] ?? 0)
            );
            if (!$linha) {
                continue;
            }
            if ($this->resultadoEhDesdobramentoDaLinha($mid, $nomeExibir, $linha)) {
                continue;
            }
            if ((int) ($linha['id'] ?? 0) > 0 && !$this->linhaEstaNaLista($linhas, (int) $linha['id'])) {
                $linhas[] = $linha;
            }
            $linhaId = (int) $linha['id'];
            $periodosGerados = $this->periodosDaLinhaGerada($row);
            $bimRow = (int) ($row['bimestre'] ?? 0);
            if ($bimRow < 1 || $bimRow > 4) {
                $bimRow = $this->bimestreDePeriodoRef((string) ($row['periodo_ref'] ?? '')) ?? 0;
            }
            if ($bimRow >= 1 && $bimRow <= 4 && !isset($periodosGerados[$bimRow])) {
                $periodosGerados[$bimRow] = ['nota' => null, 'faltas' => null];
            }
            $rowId = (int) ($row['id'] ?? 0);
            foreach ($periodosGerados as $periodo => $vals) {
                if ($periodo < 1 || $periodo > 4) {
                    continue;
                }
                $faltas = $this->faltasParaLinhaSincronizada(
                    $alunoId,
                    $mid,
                    (int) ($linha['materia_id'] ?? 0),
                    (int) $periodo,
                    $ano,
                    isset($vals['faltas']) && $vals['faltas'] !== null ? (int) $vals['faltas'] : null,
                    (string) ($linha['componente_nome'] ?? $nomeExibir)
                );
                $nota = $vals['nota'] ?? null;
                $prioridade = $this->prioridadeNotaGerada($row, $vals, (int) $periodo);
                $qualidade = $prioridade['qualidade'];
                $prio = $prioridade['prio'];
                $prefere = $prioridade['prefere'];
                $ciclo = !empty($vals['ciclo_oficial']);
                $atual = $propostas[$linhaId][$periodo] ?? null;
                // A leitura do boletim anual vigente não cede para a média bruta do período.
                if ($atual !== null && !empty($atual['ciclo_oficial']) && !$ciclo) {
                    if ($faltas !== null && (($atual['faltas'] ?? null) === null)) {
                        $propostas[$linhaId][$periodo]['faltas'] = $faltas;
                    }
                    continue;
                }
                // Empate: mantém a primeira (id menor) — mesmo critério do DocumentoOficialService.
                // Exceção: Média Bim Final diferente do media_final gravado substitui a média parcial.
                if ($atual !== null && !$ciclo) {
                    $prioAtual = (int) ($atual['prio'] ?? 0);
                    $prefereAtual = (int) ($atual['prefere'] ?? 0);
                    if ($prioAtual > $prio || ($prioAtual === $prio && $prefereAtual >= $prefere)) {
                        if ($faltas !== null && (($atual['faltas'] ?? null) === null)) {
                            $propostas[$linhaId][$periodo]['faltas'] = $faltas;
                        }
                        continue;
                    }
                    // Qualidade inferior nunca substitui média final já escolhida.
                    if ((int) ($atual['qualidade'] ?? 0) >= 3 && $qualidade < 3) {
                        if ($faltas !== null && (($atual['faltas'] ?? null) === null)) {
                            $propostas[$linhaId][$periodo]['faltas'] = $faltas;
                        }
                        continue;
                    }
                }
                if ($atual !== null && $nota === null && ($atual['nota'] ?? null) !== null) {
                    if ($faltas !== null) {
                        $propostas[$linhaId][$periodo]['faltas'] = $faltas;
                    }
                    continue;
                }
                $propostas[$linhaId][$periodo] = [
                    'nota' => $nota,
                    'faltas' => $faltas !== null ? $faltas : ($atual['faltas'] ?? null),
                    'prio' => $prio,
                    'qualidade' => $qualidade,
                    'prefere' => $prefere,
                    'ciclo_oficial' => $ciclo,
                    'row_id' => $rowId,
                ];
            }
        }

        foreach ($propostas as $linhaId => $porPeriodo) {
            foreach ($porPeriodo as $periodo => $vals) {
                if ($this->aplicarCelulaCalculada(
                    (int) $linhaId,
                    (int) $periodo,
                    $vals['nota'] ?? null,
                    $vals['faltas'] ?? null,
                    $incluirReabertas,
                    $forcarEscrita
                )) {
                    $n++;
                    $linhasTocadas[(int) $linhaId] = true;
                }
            }
        }

        $linhas = $this->model->listarLinhas((int) $fichaId);
        // Sincronizar eventos só copia a nota do boletim já gerado.
        // Não apaga célula antiga nem o boletim gravado.
        if (!$forcarEscrita) {
            $n += $this->limparBimsSemEventoNaFicha(
                $linhas,
                $this->mapaCoberturaBimestresGerados(
                    $alunoId,
                    $ano,
                    $modeloBoletimId,
                    $boletimOficialTurmaId,
                    $finalidadeResultados
                ),
                $linhasTocadas,
                $incluirReabertas,
                false
            );
        }

        foreach (array_keys($linhasTocadas) as $linhaId) {
            $this->recalcularFinal((int) $linhaId, is_array($ficha) ? $ficha : null, $forcarEscrita);
        }

        if ($n > 0 && $registrarAuditoria) {
            $this->model->registrarAuditoria([
                'ficha_id' => $fichaId,
                'acao' => 'alimentar_calculo',
                'valor_novo' => json_encode([
                    'atualizadas' => $n,
                    'periodo_ref' => $periodoRef,
                    'regra_id' => $regraId,
                    'origem' => 'eventos_gerados',
                ], JSON_UNESCAPED_UNICODE),
                'usuario_id' => (int) ($usuario['id'] ?? 0) ?: null,
                'usuario_nome' => $usuario['nome'] ?? null,
            ]);
        }
        return ['success' => true, 'atualizadas' => $n];
    }

    /**
     * Sincroniza fichas de vários alunos após gerar boletim em lote.
     *
     * @param list<int> $alunoIds
     * @return array{success: bool, atualizadas?: int, error?: string}
     */
    public function sincronizarDeEventosGeradosEmLote(
        array $alunoIds,
        array $usuario = [],
        ?int $regraId = null,
        ?string $periodoRef = null,
        bool $forcarEscrita = false
    ): array {
        if (!$this->model->schemaPronto()) {
            return ['success' => false, 'error' => 'Migration da vida escolar ainda não foi aplicada.'];
        }
        $alunoIds = array_values(array_unique(array_filter(array_map('intval', $alunoIds), static function ($id) {
            return $id > 0;
        })));
        if ($alunoIds === []) {
            return ['success' => true, 'atualizadas' => 0];
        }

        $alunos = $this->model->alunosPorIds($alunoIds);
        $porAno = [];
        foreach ($alunos as $aid => $aluno) {
            $ano = (int) ($aluno['turma_ano_letivo'] ?? date('Y'));
            $turmaId = (int) ($aluno['turma_id'] ?? 0);
            if ($ano <= 0 || $turmaId <= 0) {
                continue;
            }
            $porAno[$ano][$aid] = $aluno;
        }

        $n = 0;
        foreach ($porAno as $ano => $alunosAno) {
            $idsAno = array_map('intval', array_keys($alunosAno));
            $this->aquecerDicasBoletim($idsAno, (int) $ano);
            $this->aquecerGruposLinha($idsAno, (int) $ano);
            $fichas = $this->model->listarFichasPorAlunosAno($idsAno, (int) $ano);
            $fichas = $this->garantirFichasAusentesEmLote(
                $alunosAno,
                $fichas,
                (int) $ano,
                isset($usuario['id']) ? (int) $usuario['id'] : null
            );

            $fichaIds = [];
            $fichaPorAluno = [];
            foreach ($alunosAno as $aid => $aluno) {
                $turmaId = (int) ($aluno['turma_id'] ?? 0);
                $ficha = $fichas[$aid . ':' . $turmaId] ?? null;
                if (!is_array($ficha) || ($ficha['status'] ?? '') === 'homologada') {
                    continue;
                }
                $fid = (int) ($ficha['id'] ?? 0);
                if ($fid <= 0) {
                    continue;
                }
                $fichaIds[] = $fid;
                $fichaPorAluno[$aid] = $ficha;
            }
            if ($fichaIds === []) {
                continue;
            }

            $linhasPorFicha = $this->model->listarLinhasPorFichas($fichaIds);
            $linhaIds = [];
            foreach ($linhasPorFicha as $linhasF) {
                foreach ($linhasF as $linha) {
                    $linhaIds[] = (int) ($linha['id'] ?? 0);
                }
            }
            $celulas = $this->model->listarCelulasPorLinhas($linhaIds);
            $resultadosPorAluno = $this->model->listarResultadosGeradosOficiaisPorAlunos(
                array_keys($fichaPorAluno),
                $regraId
            );
            $updates = [];
            $linhasTocadas = [];

            foreach ($fichaPorAluno as $aid => $ficha) {
                $fid = (int) ($ficha['id'] ?? 0);
                $linhas = $linhasPorFicha[$fid] ?? [];
                $porId = [];
                $porNome = [];
                foreach ($linhas as $linha) {
                    $mid = (int) ($linha['materia_id'] ?? 0);
                    if ($mid > 0) {
                        $porId[$mid] = $linha;
                    }
                    $nome = mb_strtolower(trim((string) ($linha['componente_nome'] ?? '')));
                    if ($nome !== '') {
                        $porNome[$nome] = $linha;
                    }
                }
                $modeloBoletimId = (int) (($this->modeloOficialDaFicha($ficha) ?? [])['id'] ?? 0);
                $boletimOficialTurmaId = $this->idBoletimOficialDaTurma($ficha);
                /** @var array<string, int> */
                $prioCelula = [];
                $prefereCelula = [];
                /** @var array<string, int> */
                $indiceUpdate = [];
                foreach ($resultadosPorAluno[$aid] ?? [] as $row) {
                    if (!$this->eventoPertenceAoAno($row, (int) $ano)) {
                        continue;
                    }
                    if (!$this->resultadoPertenceAoModelo($row, $modeloBoletimId, $boletimOficialTurmaId)) {
                        continue;
                    }
                    $mid = (int) ($row['materia_id'] ?? 0);
                    $nomeExibir = trim((string) ($row['materia_nome'] ?? ''));
                    $linha = $this->resolverLinhaFichaParaResultado(
                        $fid,
                        $mid,
                        $nomeExibir,
                        $porId,
                        $porNome,
                        $linhas,
                        $aid,
                        (int) $ano,
                        (int) ($row['ordem_linha'] ?? 0)
                    );
                    if (!$linha) {
                        continue;
                    }
                    if ($this->resultadoEhDesdobramentoDaLinha($mid, $nomeExibir, $linha)) {
                        continue;
                    }
                    $linhaId = (int) ($linha['id'] ?? 0);
                    if ($linhaId <= 0) {
                        continue;
                    }
                    if (!$this->linhaEstaNaLista($linhas, $linhaId)) {
                        $linhas[] = $linha;
                        $linhasPorFicha[$fid][] = $linha;
                        foreach ($this->model->listarCelulasPorLinhas([$linhaId]) as $chaveCelNova => $celNova) {
                            $celulas[$chaveCelNova] = $celNova;
                        }
                    }
                    $periodosGerados = $this->periodosDaLinhaGerada($row);
                    $bimRow = (int) ($row['bimestre'] ?? 0);
                    if ($bimRow < 1 || $bimRow > 4) {
                        $bimRow = $this->bimestreDePeriodoRef((string) ($row['periodo_ref'] ?? '')) ?? 0;
                    }
                    if ($bimRow >= 1 && $bimRow <= 4 && !isset($periodosGerados[$bimRow])) {
                        $periodosGerados[$bimRow] = ['nota' => null, 'faltas' => null];
                    }
                    foreach ($periodosGerados as $periodo => $vals) {
                        $periodo = (int) $periodo;
                        if ($periodo < 1 || $periodo > 4) {
                            continue;
                        }
                        $faltas = $this->faltasParaLinhaSincronizada(
                            $aid,
                            $mid,
                            (int) ($linha['materia_id'] ?? 0),
                            $periodo,
                            (int) $ano,
                            isset($vals['faltas']) && $vals['faltas'] !== null ? (int) $vals['faltas'] : null,
                            (string) ($linha['componente_nome'] ?? $nomeExibir)
                        );
                        $chaveCel = $linhaId . ':' . $periodo;
                        $cel = $celulas[$chaveCel] ?? null;
                        if (!$cel) {
                            continue;
                        }
                        $status = (string) ($cel['status'] ?? '');
                        $origemCel = (string) ($cel['origem'] ?? '');
                        if ($origemCel === 'externa' || $status === 'homologada') {
                            continue;
                        }
                        $podeSubstituirFechada = $forcarEscrita
                            && in_array($status, ['fechada', 'reaberta'], true)
                            && in_array($origemCel, ['calculada', 'vazia', ''], true);
                        if ($status !== 'aberta' && !$podeSubstituirFechada) {
                            continue;
                        }
                        $nota = $vals['nota'] ?? null;
                        if ($nota === null && $faltas === null) {
                            continue;
                        }
                        $prioridade = $this->prioridadeNotaGerada($row, $vals, $periodo);
                        $qualidade = $prioridade['qualidade'];
                        $prio = $prioridade['prio'];
                        $prefere = $prioridade['prefere'];
                        $prioAtual = $prioCelula[$chaveCel] ?? null;
                        $prefereAtual = $prefereCelula[$chaveCel] ?? 0;
                        // Empate: primeira geração (id menor) vence — igual ao documento oficial.
                        // Média Bim Final diferente do media_final gravado substitui a média parcial.
                        if ($prioAtual !== null && ($prioAtual > $prio || ($prioAtual === $prio && $prefereAtual >= $prefere))) {
                            if ($faltas !== null && ($celulas[$chaveCel]['faltas'] ?? null) === null
                                && isset($indiceUpdate[$chaveCel])) {
                                $updates[$indiceUpdate[$chaveCel]]['faltas'] = (int) $faltas;
                                $celulas[$chaveCel]['faltas'] = (int) $faltas;
                            }
                            continue;
                        }
                        $prioCelula[$chaveCel] = $prio;
                        $prefereCelula[$chaveCel] = $prefere;
                        $campos = ['id' => (int) $cel['id'], 'origem' => 'calculada'];
                        if ($nota !== null) {
                            $campos['nota'] = round((float) $nota, 2);
                            $celulas[$chaveCel]['nota'] = $campos['nota'];
                        } else {
                            $campos['nota'] = $cel['nota'] ?? null;
                        }
                        if ($faltas !== null) {
                            $campos['faltas'] = (int) $faltas;
                            $celulas[$chaveCel]['faltas'] = $campos['faltas'];
                        } else {
                            $campos['faltas'] = $cel['faltas'] ?? null;
                        }
                        $celulas[$chaveCel]['origem'] = 'calculada';
                        if (isset($indiceUpdate[$chaveCel])) {
                            $updates[$indiceUpdate[$chaveCel]] = $campos;
                        } else {
                            $indiceUpdate[$chaveCel] = count($updates);
                            $updates[] = $campos;
                        }
                        $n++;
                        $linhasTocadas[$linhaId] = $ficha;
                    }
                }
            }

            foreach ($linhasTocadas as $linhaId => $ficha) {
                $porBim = [];
                $faltasTotal = 0;
                $temFaltas = false;
                foreach ([1, 2, 3, 4] as $p) {
                    $c = $celulas[$linhaId . ':' . $p] ?? null;
                    if ($c && is_numeric($c['nota'] ?? null)) {
                        $porBim[$p] = (float) $c['nota'];
                    }
                    if ($c && $c['faltas'] !== null && $c['faltas'] !== '') {
                        $faltasTotal += (int) $c['faltas'];
                        $temFaltas = true;
                    }
                }
                $final = $celulas[$linhaId . ':0'] ?? null;
                if (!$final) {
                    continue;
                }
                $stFinal = (string) ($final['status'] ?? '');
                if ($stFinal === 'homologada' || ($final['origem'] ?? '') === 'externa') {
                    continue;
                }
                $materiaId = 0;
                foreach ($linhasPorFicha[(int) ($ficha['id'] ?? 0)] ?? [] as $ln) {
                    if ((int) ($ln['id'] ?? 0) === (int) $linhaId) {
                        $materiaId = (int) ($ln['materia_id'] ?? 0);
                        break;
                    }
                }
                $media = $this->mediaFinalDaLinha($porBim, is_array($ficha) ? $ficha : [], $materiaId);
                $updates[] = [
                    'id' => (int) $final['id'],
                    'nota' => $media,
                    'faltas' => $temFaltas ? $faltasTotal : null,
                    'origem' => $media === null ? 'vazia' : 'calculada',
                ];
            }

            $this->model->atualizarCelulasEmLote($updates);
        }

        return ['success' => true, 'atualizadas' => $n];
    }

    /**
     * Trajetória para a tela de histórico vivo.
     *
     * @return array{anos: list<array<string,mixed>>}
     */
    public function trajetoria(int $alunoId): array
    {
        $anos = [];
        foreach ($this->model->listarAnosEscolarizacao($alunoId) as $ano) {
            $ano['componentes'] = $this->model->listarComponentesAno((int) $ano['id']);
            $anos[] = $ano;
        }
        return ['anos' => $anos];
    }

    /**
     * @param array<string,mixed> $input
     * @return array{success: bool, id?: int, error?: string}
     */
    public function adicionarAnoExterno(int $alunoId, array $input, array $usuario): array
    {
        $anoLetivo = trim((string) ($input['ano_letivo'] ?? ''));
        $serie = trim((string) ($input['serie_ano'] ?? ''));
        $escola = trim((string) ($input['escola_nome'] ?? ''));
        if ($anoLetivo === '' || $serie === '' || $escola === '') {
            return ['success' => false, 'error' => 'Informe ano letivo, série e escola.'];
        }
        try {
            $anoId = $this->model->criarAnoEscolarizacao([
                'aluno_id' => $alunoId,
                'ano_letivo' => $anoLetivo,
                'serie_ano' => $serie,
                'origem' => 'externo',
                'escola_nome' => $escola,
                'escola_inep' => trim((string) ($input['escola_inep'] ?? '')) ?: null,
                'municipio' => trim((string) ($input['municipio'] ?? '')) ?: null,
                'uf' => strtoupper(substr(trim((string) ($input['uf'] ?? '')), 0, 2)) ?: null,
                'resultado' => trim((string) ($input['resultado'] ?? '')) ?: null,
                'carga_horaria_total' => ($input['carga_horaria_total'] ?? '') !== '' ? (int) $input['carga_horaria_total'] : null,
                'documento_id' => !empty($input['documento_id']) ? (int) $input['documento_id'] : null,
                'observacao' => trim((string) ($input['observacao'] ?? '')) ?: null,
            ]);
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Já existe um ano de escolarização com essa série e origem.'];
        }

        $componentes = $input['componentes'] ?? [];
        if (is_string($componentes)) {
            $componentes = json_decode($componentes, true) ?: [];
        }
        $ordem = 0;
        foreach (is_array($componentes) ? $componentes : [] as $comp) {
            $nome = trim((string) ($comp['componente_original'] ?? $comp['nome'] ?? ''));
            if ($nome === '') {
                continue;
            }
            $ordem++;
            $this->model->criarComponenteEscolarizacao([
                'ano_id' => $anoId,
                'componente_original' => $nome,
                'materia_id' => !empty($comp['materia_id']) ? (int) $comp['materia_id'] : null,
                'nota_original' => trim((string) ($comp['nota_original'] ?? $comp['nota'] ?? '')) ?: null,
                'escala_original' => trim((string) ($comp['escala_original'] ?? '')) ?: null,
                'nota_convertida' => $this->notaOuNull($comp['nota_convertida'] ?? $comp['nota'] ?? null),
                'carga_horaria' => ($comp['carga_horaria'] ?? '') !== '' ? (int) $comp['carga_horaria'] : null,
                'ordem' => $ordem,
            ]);
        }

        return ['success' => true, 'id' => $anoId];
    }

    /**
     * @param array<string,mixed> $input
     * @return array{success: bool, id?: int, error?: string}
     */
    public function salvarImportacao(int $alunoId, array $input, array $usuario): array
    {
        $id = (int) ($input['importacao_id'] ?? 0);
        $payload = [
            'anos_anteriores' => $input['anos_anteriores'] ?? [],
            'bimestres_atuais' => $input['bimestres_atuais'] ?? [],
            'ano_letivo' => (int) ($input['ano_letivo'] ?? 0),
        ];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $campos = [
            'escola_origem' => trim((string) ($input['escola_origem'] ?? '')) ?: null,
            'escola_inep' => trim((string) ($input['escola_inep'] ?? '')) ?: null,
            'municipio' => trim((string) ($input['municipio'] ?? '')) ?: null,
            'uf' => strtoupper(substr(trim((string) ($input['uf'] ?? '')), 0, 2)) ?: null,
            'data_transferencia' => $this->dataOuNull($input['data_transferencia'] ?? null),
            'data_entrada' => $this->dataOuNull($input['data_entrada'] ?? null),
            'documento_id' => !empty($input['documento_id']) ? (int) $input['documento_id'] : null,
            'payload_json' => $json,
            'status' => 'em_conferencia',
        ];
        if ($id > 0) {
            $imp = $this->model->findImportacao($id);
            if (!$imp || (int) $imp['aluno_id'] !== $alunoId) {
                return ['success' => false, 'error' => 'Importação não encontrada.'];
            }
            if (($imp['status'] ?? '') === 'validada') {
                return ['success' => false, 'error' => 'Importação já validada.'];
            }
            $this->model->atualizarImportacao($id, $campos);
            return ['success' => true, 'id' => $id];
        }
        $id = $this->model->criarImportacao(array_merge($campos, [
            'aluno_id' => $alunoId,
            'status' => 'rascunho',
            'criado_por' => (int) ($usuario['id'] ?? 0) ?: null,
        ]));
        $this->model->atualizarImportacao($id, ['status' => 'em_conferencia']);
        return ['success' => true, 'id' => $id];
    }

    /**
     * Aplica anos anteriores na escolarização e bimestres do ano na ficha.
     *
     * @return array{success: bool, error?: string, resumo?: array<string,int>}
     */
    public function validarImportacao(int $importacaoId, array $usuario, int $fichaIdPreferida = 0): array
    {
        $imp = $this->model->findImportacao($importacaoId);
        if (!$imp) {
            return ['success' => false, 'error' => 'Importação não encontrada.'];
        }
        if (($imp['status'] ?? '') === 'validada') {
            return ['success' => true];
        }
        $payload = json_decode((string) ($imp['payload_json'] ?? ''), true);
        if (!is_array($payload)) {
            return ['success' => false, 'error' => 'Não há dados conferidos para validar.'];
        }
        $alunoId = (int) $imp['aluno_id'];
        $escola = (string) ($imp['escola_origem'] ?? 'Escola de origem');
        $anos = is_array($payload['anos_anteriores'] ?? null) ? $payload['anos_anteriores'] : [];
        $bims = is_array($payload['bimestres_atuais'] ?? null) ? $payload['bimestres_atuais'] : [];
        if ($anos === [] && $bims === []) {
            return ['success' => false, 'error' => 'Inclua ao menos um ano anterior ou um bimestre do ano atual.'];
        }

        $nAnos = 0;
        foreach ($anos as $ano) {
            $res = $this->adicionarAnoExterno($alunoId, array_merge($ano, [
                'escola_nome' => $ano['escola_nome'] ?? $escola,
                'escola_inep' => $imp['escola_inep'],
                'municipio' => $imp['municipio'],
                'uf' => $imp['uf'],
                'documento_id' => $imp['documento_id'],
            ]), $usuario);
            if (!empty($res['success'])) {
                $nAnos++;
            }
        }

        $nCel = 0;
        $periodosAplicados = [];
        $aluno = $this->model->alunoPorId($alunoId);
        $turmaId = (int) ($aluno['turma_id'] ?? 0);
        $anoAtual = $this->anoLetivoReal(is_array($aluno) ? $aluno : [], (int) ($payload['ano_letivo'] ?? 0));
        if ($bims !== []) {
            $fichaIdAlvo = $this->fichaDoBoletimNaTela($alunoId, $fichaIdPreferida);
            if ($fichaIdAlvo <= 0) {
                if ($turmaId <= 0) {
                    return ['success' => false, 'error' => 'Aluno sem turma para lançar as notas no boletim.'];
                }
                $g = $this->garantirFicha($alunoId, $turmaId, $anoAtual, $usuario['id'] ?? null);
                if (empty($g['success'])) {
                    return ['success' => false, 'error' => $g['error'] ?? 'Não foi possível abrir a ficha do boletim.'];
                }
                $fichaIdAlvo = (int) ($g['id'] ?? 0);
            }
            $aplicado = $this->aplicarBimestresExternos($fichaIdAlvo, $bims, $escola, (int) ($imp['documento_id'] ?? 0), $usuario, $anoAtual);
            if (!empty($aplicado['erro'])) {
                return ['success' => false, 'error' => (string) $aplicado['erro']];
            }
            $nCel = (int) ($aplicado['n'] ?? 0);
            $periodosAplicados = is_array($aplicado['periodos'] ?? null) ? $aplicado['periodos'] : [];
            if ($nCel === 0) {
                return ['success' => false, 'error' => 'Nenhuma nota entrou no boletim. Confira se o componente existe na turma.'];
            }
        }

        $resumo = [
            'anos_anteriores' => $nAnos,
            'celulas_externas' => $nCel,
            'periodos' => $periodosAplicados,
        ];
        $this->model->atualizarImportacao($importacaoId, [
            'status' => 'validada',
            'validada_por' => (int) ($usuario['id'] ?? 0) ?: null,
            'validada_em' => date('Y-m-d H:i:s'),
            'resumo_json' => json_encode($resumo, JSON_UNESCAPED_UNICODE),
        ]);
        return ['success' => true, 'resumo' => $resumo];
    }

    /**
     * Itens no formato do histórico oficial (emissão).
     *
     * @return list<array<string,mixed>>
     */
    public function itensParaHistoricoOficial(int $alunoId): array
    {
        $out = [];
        foreach ($this->model->listarAnosEscolarizacao($alunoId) as $ano) {
            $comps = $this->model->listarComponentesAno((int) $ano['id']);
            foreach ($comps as $c) {
                $nota = $c['nota_convertida'] ?? $c['nota_original'] ?? null;
                $out[] = [
                    'ano_letivo' => (string) $ano['ano_letivo'],
                    'serie_ano' => (string) $ano['serie_ano'],
                    'componente' => (string) $c['componente_original'],
                    'materia_id' => $c['materia_id'] ?? null,
                    'resultado_valor' => $nota !== null && $nota !== '' ? (string) $nota : null,
                    'carga_horaria' => $c['carga_horaria'] ?? null,
                    'frequencia_percentual' => $c['frequencia_percentual'] ?? null,
                    'origem' => (($ano['origem'] ?? '') === 'interno') ? 'Interno' : 'Externo',
                    'escola_origem' => $ano['escola_nome'] ?? null,
                    '_resultado_ano' => $this->mapearResultadoHistorico((string) ($ano['resultado'] ?? '')),
                ];
            }
        }
        return $out;
    }

    /**
     * A ficha aberta na tela do aluno, quando o lançamento veio desse boletim.
     */
    private function fichaDoBoletimNaTela(int $alunoId, int $fichaId): int
    {
        if ($alunoId <= 0 || $fichaId <= 0) {
            return 0;
        }
        $ficha = $this->model->findFicha($fichaId);
        if (!is_array($ficha) || (int) ($ficha['aluno_id'] ?? 0) !== $alunoId) {
            return 0;
        }
        if (($ficha['status'] ?? '') === 'homologada') {
            return 0;
        }
        $this->alinharFichaAoModelo($ficha);
        $this->garantirLinhasDeGrupo($ficha);

        return $fichaId;
    }

    /**
     * Copia para as linhas visíveis do boletim as notas já validadas de quem
     * chegou no meio do ano. O evento de notas deixa 0,0 nesses bimestres;
     * a nota da escola anterior precisa ficar no lugar.
     *
     * @param array<string,mixed> $ficha
     */
    private function reaplicarNotasMeioAno(array $ficha): void
    {
        $fichaId = (int) ($ficha['id'] ?? 0);
        $alunoId = (int) ($ficha['aluno_id'] ?? 0);
        if ($fichaId <= 0 || $alunoId <= 0 || ($ficha['status'] ?? '') === 'homologada') {
            return;
        }
        $itens = $this->notasMeioAnoValidadas($alunoId);
        if ($itens === []) {
            return;
        }
        $linhas = $this->model->listarLinhas($fichaId);
        $porLinha = [];
        foreach ($this->model->listarCelulas($fichaId) as $c) {
            if (!is_array($c)) {
                continue;
            }
            $porLinha[(int) ($c['linha_id'] ?? 0)][(int) ($c['periodo_numero'] ?? 0)] = $c;
        }
        $visiveis = $this->linhasUnicasDoQuadro(
            $ficha,
            $linhas,
            $this->materiaIdsOcultosPorAgrupamento($alunoId, (int) ($ficha['ano_letivo'] ?? 0), $linhas, $porLinha)
        );
        $gravado = [];
        $linhasTocadas = [];
        $anoFicha = (int) ($ficha['ano_letivo'] ?? 0);
        foreach ($itens as $item) {
            $anoItem = (int) ($item['ano_letivo'] ?? 0);
            if ($anoItem >= 2000 && $anoFicha >= 2000 && $anoItem !== $anoFicha) {
                continue;
            }
            $periodo = (int) ($item['periodo_numero'] ?? 0);
            if ($periodo < 1 || $periodo > 4) {
                continue;
            }
            $traco = $this->notaEhTraco($item['nota'] ?? null);
            $tracoFaltas = $this->notaEhTraco($item['faltas'] ?? null);
            $nota = $traco ? null : $this->notaOuNull($item['nota'] ?? null);
            $faltas = $tracoFaltas || ($item['faltas'] ?? '') === '' || $item['faltas'] === null
                ? null
                : (int) $item['faltas'];
            if (!$traco && !$tracoFaltas && $nota === null && $faltas === null) {
                continue;
            }
            foreach ($this->linhasDaNotaExterna($visiveis, (int) ($item['materia_id'] ?? 0), (string) ($item['componente'] ?? '')) as $linha) {
                $linhaId = (int) ($linha['id'] ?? 0);
                $chave = $linhaId . ':' . $periodo;
                if ($linhaId <= 0 || isset($gravado[$chave])) {
                    continue;
                }
                $cel = $porLinha[$linhaId][$periodo] ?? null;
                if (!$cel) {
                    $this->model->criarCelula([
                        'linha_id' => $linhaId,
                        'periodo_numero' => $periodo,
                        'origem' => 'vazia',
                        'status' => 'aberta',
                    ]);
                    $cel = $this->model->findCelulaLinhaPeriodo($linhaId, $periodo);
                }
                if (!is_array($cel)) {
                    continue;
                }
                $homologada = (string) ($cel['status'] ?? '') === 'homologada';
                if (!$this->celulaAceitaNotaDeOutraEscola($cel) && !(($traco || $tracoFaltas) && !$homologada)) {
                    $gravado[$chave] = true;
                    continue;
                }
                $gravado[$chave] = true;
                $campos = [
                    'origem' => 'externa',
                    'status' => 'fechada',
                    'escola_origem' => trim((string) ($item['escola'] ?? '')) ?: null,
                    'documento_id' => (int) ($item['documento_id'] ?? 0) > 0 ? (int) $item['documento_id'] : null,
                ];
                if ($traco) {
                    $campos['nota'] = null;
                    $campos['nota_original'] = '-';
                } elseif ($nota !== null) {
                    $campos['nota'] = $nota;
                    $campos['nota_original'] = trim((string) ($item['nota'] ?? '')) ?: null;
                }
                if ($tracoFaltas) {
                    $campos['faltas'] = null;
                } elseif ($faltas !== null) {
                    $campos['faltas'] = $faltas;
                }
                $this->model->atualizarCelula((int) $cel['id'], $campos);
                $linhasTocadas[$linhaId] = true;
            }
        }
        foreach (array_keys($linhasTocadas) as $linhaId) {
            $this->recalcularFinal((int) $linhaId, $ficha);
        }
    }

    /**
     * Importações já validadas, da mais recente para a mais antiga.
     *
     * @return list<array{materia_id:int,componente:string,periodo_numero:int,nota:string,faltas:string,escola:string,documento_id:int,ano_letivo:int}>
     */
    private function notasMeioAnoValidadas(int $alunoId): array
    {
        if ($alunoId <= 0) {
            return [];
        }
        $out = [];
        $vistos = [];
        foreach ($this->model->listarImportacoes($alunoId) as $imp) {
            if (!is_array($imp) || (string) ($imp['status'] ?? '') !== 'validada') {
                continue;
            }
            $payload = json_decode((string) ($imp['payload_json'] ?? ''), true);
            if (!is_array($payload)) {
                continue;
            }
            $escola = trim((string) ($imp['escola_origem'] ?? ''));
            $doc = (int) ($imp['documento_id'] ?? 0);
            $bims = is_array($payload['bimestres_atuais'] ?? null) ? $payload['bimestres_atuais'] : [];
            foreach ($bims as $b) {
                if (!is_array($b)) {
                    continue;
                }
                $periodo = (int) ($b['periodo_numero'] ?? $b['bimestre'] ?? 0);
                $nome = trim((string) ($b['componente'] ?? $b['componente_original'] ?? ''));
                $mid = (int) ($b['materia_id'] ?? 0);
                $nota = trim((string) ($b['nota'] ?? ''));
                $faltas = trim((string) ($b['faltas'] ?? ''));
                $aulas = trim((string) ($b['aulas'] ?? ''));
                if ($periodo < 1 || $periodo > 4 || ($nota === '' && $faltas === '' && $aulas === '')) {
                    continue;
                }
                $chave = $mid . '|' . self::chaveOrdemAlfabetica($nome) . '|' . $periodo;
                if (isset($vistos[$chave])) {
                    continue;
                }
                $vistos[$chave] = true;
                $out[] = [
                    'materia_id' => $mid,
                    'componente' => $nome,
                    'periodo_numero' => $periodo,
                    'nota' => $nota,
                    'faltas' => $faltas,
                    'aulas' => $aulas,
                    'escola' => $escola,
                    'documento_id' => $doc,
                    'ano_letivo' => (int) ($payload['ano_letivo'] ?? 0),
                ];
            }
        }

        return $out;
    }

    /**
     * Notas já validadas de quem chegou no meio do ano, por matéria e período.
     * A primeira importação validada (a mais recente) prevalece. Zero explícito permanece.
     *
     * @return array<int, array<int, float>>
     */
    public function notasExternasPorMateria(int $alunoId, int $anoLetivo = 0): array
    {
        $out = [];
        foreach ($this->notasMeioAnoValidadas($alunoId) as $item) {
            $ano = (int) ($item['ano_letivo'] ?? 0);
            if ($anoLetivo >= 2000 && $ano >= 2000 && $ano !== $anoLetivo) {
                continue;
            }
            $mid = (int) ($item['materia_id'] ?? 0);
            $periodo = (int) ($item['periodo_numero'] ?? 0);
            if ($mid <= 0 || $periodo < 1 || $periodo > 4 || isset($out[$mid][$periodo])) {
                continue;
            }
            if ($this->notaEhTraco($item['nota'] ?? null)) {
                continue;
            }
            $nota = $this->notaOuNull($item['nota'] ?? null);
            if ($nota === null) {
                continue;
            }
            $out[$mid][$periodo] = $nota;
        }

        return $out;
    }

    /**
     * Item 7 (decisões 11 e 15): faltas e aulas da escola de origem por matéria e período, das
     * importações validadas de "Chegou no meio do ano". Aulas vazias = período fora da conta.
     *
     * @return array<int, array<int, array{faltas:?float,aulas:?int}>>
     */
    public function faltasExternasPorMateria(int $alunoId, int $anoLetivo = 0): array
    {
        $out = [];
        foreach ($this->notasMeioAnoValidadas($alunoId) as $item) {
            $ano = (int) ($item['ano_letivo'] ?? 0);
            if ($anoLetivo >= 2000 && $ano >= 2000 && $ano !== $anoLetivo) {
                continue;
            }
            $mid = (int) ($item['materia_id'] ?? 0);
            $periodo = (int) ($item['periodo_numero'] ?? 0);
            if ($mid <= 0 || $periodo < 1 || $periodo > 4 || isset($out[$mid][$periodo])) {
                continue;
            }
            $faltas = trim((string) ($item['faltas'] ?? ''));
            $aulas = trim((string) ($item['aulas'] ?? ''));
            if ($faltas === '' && $aulas === '') {
                continue;
            }
            $out[$mid][$periodo] = [
                'faltas' => is_numeric(str_replace(',', '.', $faltas)) ? (float) str_replace(',', '.', $faltas) : null,
                'aulas' => ctype_digit($aulas) ? (int) $aulas : null,
            ];
        }

        return $out;
    }

    /**
     * Linha do componente, a do pai oficial e qualquer linha com o mesmo nome.
     *
     * @param list<array<string,mixed>> $linhas
     * @return list<array<string,mixed>>
     */
    private function linhasDaNotaExterna(array $linhas, int $materiaId, string $nome): array
    {
        $out = [];
        foreach ($linhas as $l) {
            if (!is_array($l)) {
                continue;
            }
            $id = (int) ($l['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $mid = (int) ($l['materia_id'] ?? 0);
            $bate = ($materiaId > 0 && $mid === $materiaId)
                || $this->nomesBoletimIguais($nome, (string) ($l['componente_nome'] ?? ''));
            if ($bate) {
                $out[$id] = $l;
            }
        }

        return array_values($out);
    }

    private function nomesBoletimIguais(string $a, string $b): bool
    {
        if (trim($a) === '' || trim($b) === '') {
            return false;
        }

        return self::chaveOrdemAlfabetica($a) === self::chaveOrdemAlfabetica($b);
    }

    /**
     * Só entra nota de outra escola em célula aberta que ainda está vazia ou com o 0,0 do evento.
     * Nota já lançada nesta escola (qualquer valor diferente de zero) permanece.
     *
     * @param array<string,mixed>|null $cel
     */
    private function celulaAceitaNotaDeOutraEscola(?array $cel): bool
    {
        if ($cel === null) {
            return true;
        }
        if (in_array((string) ($cel['status'] ?? ''), ['fechada', 'homologada'], true)) {
            return false;
        }
        if ((string) ($cel['origem'] ?? '') === 'externa') {
            return false;
        }
        $nota = $cel['nota'] ?? null;
        if ($nota === null || $nota === '') {
            return true;
        }

        return is_numeric($nota) && abs((float) $nota) < 0.001;
    }

    /**
     * @param list<array<string,mixed>> $bims
     * @param array<string,mixed> $usuario
     * @return array{n:int,itens:list<array<string,mixed>>,periodos:list<int>,erro:?string}
     */
    private function aplicarBimestresExternos(int $fichaId, array $bims, string $escola, int $documentoId, array $usuario, int $anoLetivo = 0): array
    {
        $vazio = ['n' => 0, 'itens' => [], 'periodos' => [], 'erro' => null];
        $ficha = $this->model->findFicha($fichaId);
        if (!$ficha) {
            $vazio['erro'] = 'Ficha do boletim não encontrada.';
            return $vazio;
        }
        if (($ficha['status'] ?? '') === 'homologada') {
            $vazio['erro'] = 'Boletim homologado. Reabra o ano para lançar notas de outra escola.';
            return $vazio;
        }
        $linhas = $this->model->listarLinhas($fichaId);
        $n = 0;
        $itens = [];
        $periodos = [];
        $perfil = trim((string) ($usuario['perfil_admin'] ?? $usuario['tipo'] ?? ''));
        foreach ($bims as $item) {
            $nomeOriginal = trim((string) ($item['componente'] ?? $item['componente_original'] ?? ''));
            $mid = (int) ($item['materia_id'] ?? 0);
            $periodo = (int) ($item['periodo_numero'] ?? $item['bimestre'] ?? 0);
            if ($periodo < 1 || $periodo > 4) {
                continue;
            }
            $alvos = $this->linhasDaNotaExterna($linhas, $mid, $nomeOriginal);
            if ($alvos === []) {
                continue;
            }
            foreach ($alvos as $linha) {
            $cel = $this->model->findCelulaLinhaPeriodo((int) $linha['id'], $periodo);
            if (!$cel) {
                $this->model->criarCelula([
                    'linha_id' => (int) $linha['id'],
                    'periodo_numero' => $periodo,
                    'origem' => 'vazia',
                    'status' => 'aberta',
                ]);
                $cel = $this->model->findCelulaLinhaPeriodo((int) $linha['id'], $periodo);
            }
            if (!$cel || ($cel['status'] ?? '') === 'homologada') {
                continue;
            }
            $nota = $this->notaOuNull($item['nota'] ?? $item['nota_convertida'] ?? null);
            $faltasBrutas = $item['faltas'] ?? '';
            $tracoFaltas = $this->notaEhTraco($faltasBrutas);
            $faltas = $tracoFaltas || $faltasBrutas === '' ? null : (int) $faltasBrutas;
            // Item 7 (correção 2): as aulas da origem também aparecem no log.
            $aulasBrutas = trim((string) ($item['aulas'] ?? ''));
            $aulasOrigem = ctype_digit($aulasBrutas) ? (int) $aulasBrutas : null;
            $notaOriginal = trim((string) ($item['nota_original'] ?? $item['nota'] ?? '')) ?: null;
            $this->model->atualizarCelula((int) $cel['id'], [
                'nota' => $nota,
                'conceito' => trim((string) ($item['conceito'] ?? '')) ?: null,
                'faltas' => $faltas,
                'origem' => 'externa',
                'status' => 'fechada',
                'escola_origem' => $escola,
                'documento_id' => $documentoId > 0 ? $documentoId : null,
                'nota_original' => $notaOriginal,
                'escala_original' => trim((string) ($item['escala_original'] ?? '')) ?: null,
            ]);
            $this->recalcularFinal((int) $linha['id']);
            $this->model->registrarAuditoria([
                'ficha_id' => $fichaId,
                'celula_id' => (int) $cel['id'],
                'acao' => 'importar_externa',
                'valor_anterior' => json_encode([
                    'nota' => $cel['nota'] ?? null,
                    'faltas' => $cel['faltas'] ?? null,
                    'origem' => $cel['origem'] ?? null,
                ], JSON_UNESCAPED_UNICODE),
                'valor_novo' => json_encode(['nota' => $nota, 'faltas' => $faltas, 'aulas' => $aulasOrigem, 'escola' => $escola, 'periodo' => $periodo], JSON_UNESCAPED_UNICODE),
                'usuario_id' => (int) ($usuario['id'] ?? 0) ?: null,
                'usuario_nome' => $usuario['nome'] ?? null,
                'usuario_perfil' => $perfil !== '' ? $perfil : null,
            ]);
            $itens[] = [
                'componente' => $nomeOriginal !== '' ? $nomeOriginal : (string) ($linha['componente_nome'] ?? ''),
                'materia_id' => $mid,
                'periodo' => $periodo,
                'nota' => $notaOriginal ?? ($nota !== null ? (string) $nota : ''),
                'faltas' => $faltas,
                'aulas' => $aulasOrigem,
            ];
            $periodos[$periodo] = $periodo;
            $n++;
            }
        }
        if ($n > 0) {
            sort($periodos);
            $periodos = array_values($periodos);
            $this->model->registrarAuditoria([
                'ficha_id' => $fichaId,
                'acao' => 'importar_meio_ano',
                'campo' => 'bimestres',
                'motivo' => 'Notas de outra escola lançadas no boletim',
                'valor_novo' => json_encode([
                    'escola' => $escola,
                    'ano_letivo' => $anoLetivo > 0 ? $anoLetivo : (int) ($ficha['ano_letivo'] ?? 0),
                    'periodos' => $periodos,
                    'itens' => $itens,
                ], JSON_UNESCAPED_UNICODE),
                'usuario_id' => (int) ($usuario['id'] ?? 0) ?: null,
                'usuario_nome' => $usuario['nome'] ?? null,
                'usuario_perfil' => $perfil !== '' ? $perfil : null,
            ]);
        }
        return ['n' => $n, 'itens' => $itens, 'periodos' => array_values($periodos), 'erro' => null];
    }

    /**
     * @param array<string,mixed> $aluno
     */
    private function anoLetivoReal(array $aluno, int $preferido = 0): int
    {
        foreach ([$preferido, (int) ($aluno['turma_ano_calendario'] ?? 0), (int) ($aluno['turma_ano_letivo'] ?? 0)] as $ano) {
            if ($ano >= 2000 && $ano <= 2100) {
                return $ano;
            }
        }

        return (int) date('Y');
    }

    /**
     * Nome da escola gravado no histórico de escolarização: o cadastro da escola primeiro;
     * depois o layout (escola_nome, nome_escola, system_title). A marca "EducaTudo" não conta como nome.
     *
     * @param array<string,string> $layout
     */
    public static function nomeEscolaParaHistorico(string $tenantNome, array $layout): string
    {
        foreach ([$tenantNome, $layout['escola_nome'] ?? '', $layout['nome_escola'] ?? '', $layout['system_title'] ?? ''] as $nome) {
            $nome = trim((string) preg_replace('/\s+/u', ' ', (string) $nome));
            if ($nome !== '' && !in_array(mb_strtolower($nome), ['educatudo', 'educa tudo'], true)) {
                return $nome;
            }
        }
        return '';
    }

    private function sincronizarEscolarizacaoInterna(int $fichaId): void
    {
        $ficha = $this->model->findFicha($fichaId);
        if (!$ficha) {
            return;
        }
        $alunoId = (int) $ficha['aluno_id'];
        $anoLetivo = (string) (int) $ficha['ano_letivo'];
        $serie = (string) ($ficha['serie_nome'] ?: $ficha['turma_serie'] ?: 'Série');
        $existente = null;
        foreach ($this->model->listarAnosEscolarizacao($alunoId) as $a) {
            if ((string) $a['ano_letivo'] === $anoLetivo && ($a['origem'] ?? '') === 'interno') {
                $existente = $a;
                break;
            }
        }
        // A tabela "configuracoes" não existe nos bancos das escolas: o nome vem do cadastro da escola
        // (TENANT_NOME, definido pelo master) e, sem ele, do layout.
        $tenantNome = defined('TENANT_NOME') ? (string) TENANT_NOME : '';
        $layout = [];
        if (trim($tenantNome) === '') {
            try {
                foreach ($this->db->fetchAll("SELECT config_key, config_value FROM config_layout WHERE config_key IN ('escola_nome','nome_escola','system_title')") ?: [] as $r) {
                    $layout[(string) $r['config_key']] = (string) $r['config_value'];
                }
            } catch (\Throwable $e) {
                $layout = [];
            }
        }
        $escola = self::nomeEscolaParaHistorico($tenantNome, $layout);
        $resultado = $this->resultadoDaFicha($ficha);
        $observacao = $this->observacaoConselhoDaFicha($ficha);
        if ($existente) {
            $patch = [
                'resultado' => $resultado,
                'ficha_id' => $fichaId,
            ];
            if ($observacao !== null) {
                $patch['observacao'] = $observacao;
            }
            $this->model->atualizarAnoEscolarizacao((int) $existente['id'], $patch);
            return;
        }
        $anoId = $this->model->criarAnoEscolarizacao([
            'aluno_id' => $alunoId,
            'ano_letivo' => $anoLetivo,
            'serie_ano' => $serie,
            'origem' => 'interno',
            'escola_nome' => $escola !== '' ? $escola : 'Esta instituição',
            'ficha_id' => $fichaId,
            'resultado' => $resultado,
            'observacao' => $observacao,
        ]);
        $ordem = 0;
        foreach ($this->quadro($fichaId)['grid'] ?? [] as $row) {
            $final = $row['celulas'][0] ?? null;
            $nota = is_array($final) ? ($final['nota'] ?? null) : null;
            $ordem++;
            $this->model->criarComponenteEscolarizacao([
                'ano_id' => $anoId,
                'componente_original' => (string) ($row['linha']['componente_nome'] ?? ''),
                'materia_id' => $row['linha']['materia_id'] ?? null,
                'nota_convertida' => $nota,
                'nota_original' => $nota !== null ? (string) $nota : null,
                'carga_horaria' => $row['linha']['carga_horaria'] ?? null,
                'ordem' => $ordem,
            ]);
        }
    }

    private function recalcularFinal(int $linhaId, ?array $ficha = null, bool $forcarEscrita = false): void
    {
        $porBim = [];
        $faltasTotal = 0;
        $temFaltas = false;
        foreach ([1, 2, 3, 4] as $p) {
            $c = $this->model->findCelulaLinhaPeriodo($linhaId, $p);
            if ($c && is_numeric($c['nota'] ?? null)) {
                $porBim[$p] = (float) $c['nota'];
            }
            if ($c && $c['faltas'] !== null && $c['faltas'] !== '') {
                $faltasTotal += (int) $c['faltas'];
                $temFaltas = true;
            }
        }
        $final = $this->model->findCelulaLinhaPeriodo($linhaId, 0);
        if (!$final) {
            return;
        }
        if (in_array($final['status'] ?? '', ['homologada'], true)) {
            $faltaVazia = ($final['faltas'] ?? null) === null || $final['faltas'] === '';
            if ($temFaltas && $faltaVazia) {
                $this->model->atualizarCelula((int) $final['id'], ['faltas' => $faltasTotal]);
            }
            return;
        }
        if (($final['origem'] ?? '') === 'externa') {
            return;
        }
        if ($ficha === null) {
            $linha = $this->model->findLinha($linhaId);
            $fichaId = (int) ($linha['ficha_id'] ?? 0);
            $ficha = $fichaId > 0 ? $this->model->findFicha($fichaId) : null;
        }
        $materiaId = 0;
        if ($ficha) {
            $linha = $this->model->findLinha($linhaId);
            $materiaId = (int) ($linha['materia_id'] ?? 0);
        }
        $media = $this->mediaFinalDaLinha($porBim, is_array($ficha) ? $ficha : [], $materiaId);
        $this->model->atualizarCelula((int) $final['id'], [
            'nota' => $media,
            'faltas' => $temFaltas ? $faltasTotal : null,
            'origem' => $media === null ? 'vazia' : 'calculada',
        ]);
    }

    /**
     * @param array<int, float> $porBim
     * @param array<string,mixed> $ficha
     */
    private function mediaFinalDaLinha(array $porBim, array $ficha, int $materiaId): ?float
    {
        if ($porBim === []) {
            return null;
        }
        $mediaSimples = round(array_sum($porBim) / count($porBim), 2);
        $regra = $this->regraAcademicaDaFicha($ficha, $materiaId);
        $formula = trim((string) ($regra['formula_media'] ?? ''));
        if ($formula === '' || preg_match('/^\s*\(\s*B1\s*\+\s*B2\s*\+\s*B3\s*\+\s*B4\s*\)\s*\/\s*4\s*$/i', $formula)) {
            return $mediaSimples;
        }
        $valores = [];
        foreach ([1, 2, 3, 4] as $p) {
            if (isset($porBim[$p])) {
                $valores['B' . $p] = $porBim[$p];
                $valores['b' . $p] = $porBim[$p];
            }
        }
        $tokens = [];
        if (preg_match_all('/\bB([1-4])\b/i', $formula, $m)) {
            foreach ($m[1] as $n) {
                $tokens[(int) $n] = true;
            }
        }
        foreach (array_keys($tokens) as $p) {
            if (!isset($porBim[$p])) {
                return $mediaSimples;
            }
        }
        try {
            $avaliado = $this->motor()->avaliarFormula($formula, $valores);
            if (!empty($avaliado['ok']) && isset($avaliado['valor']) && is_numeric($avaliado['valor'])) {
                return round((float) $avaliado['valor'], 2);
            }
        } catch (\Throwable $e) {
            error_log('VidaEscolar formula_media: ' . $e->getMessage());
        }
        return $mediaSimples;
    }

    /**
     * @param array<string,mixed> $ficha
     * @return array<string,mixed>|null
     */
    private function regraAcademicaDaFicha(array $ficha, int $materiaId = 0): ?array
    {
        if ($ficha === []) {
            return null;
        }
        $chave = (int) ($ficha['id'] ?? 0) . ':' . $materiaId;
        if (array_key_exists($chave, $this->regraAcadCache)) {
            return $this->regraAcadCache[$chave];
        }
        $turmaId = (int) ($ficha['turma_id'] ?? 0);
        $turma = $this->turmaPorIdCache($turmaId);
        if (!is_array($turma)) {
            $turma = [];
        }
        if ((int) ($turma['id'] ?? 0) <= 0) {
            $turma['id'] = $turmaId;
        }
        if ((int) ($turma['matriz_curricular_id'] ?? 0) <= 0 && (int) ($ficha['matriz_curricular_id'] ?? 0) > 0) {
            $turma['matriz_curricular_id'] = (int) $ficha['matriz_curricular_id'];
        }
        if (\App\Modulos\Boletim26Colag\Services\Boletim26ColagService::ativo()) {
            $contexto = [
                'ano_letivo' => (int) ($ficha['ano_letivo'] ?? 0),
                'curso_id' => (int) ($turma['curso_novo_id'] ?? $turma['curso_id'] ?? 0) ?: null,
                'serie_id' => (int) ($turma['serie_id'] ?? 0) ?: null,
                'matriz_curricular_id' => (int) ($turma['matriz_curricular_id'] ?? 0) ?: null,
                'materia_id' => $materiaId > 0 ? $materiaId : null,
                'periodo_tipo' => 'bimestre',
            ];
        } else {
            $contexto = \App\Modulos\Fechamento\Services\ResultadoHomologacaoService::contextoDaRegra(
                $turma,
                (int) ($ficha['ano_letivo'] ?? 0),
                ['tipo' => 'ano', 'numero' => 0],
                (int) ($ficha['aluno_id'] ?? 0)
            );
            if ($materiaId > 0) {
                $contexto['materia_id'] = $materiaId;
            }
        }
        try {
            $this->regraAcadCache[$chave] = $this->motor()->resolverRegra($contexto);
        } catch (\Throwable $e) {
            $this->regraAcadCache[$chave] = null;
        }
        return $this->regraAcadCache[$chave];
    }

    /**
     * @param array<string,mixed> $ficha
     */
    private function resultadoDaFicha(array $ficha): string
    {
        $alunoId = (int) ($ficha['aluno_id'] ?? 0);
        $turmaId = (int) ($ficha['turma_id'] ?? 0);
        $ano = (int) ($ficha['ano_letivo'] ?? 0);
        if ($alunoId > 0 && $turmaId > 0 && $ano > 0) {
            try {
                $homolog = $this->db->fetch(
                    "SELECT situacao FROM resultado_academico
                      WHERE aluno_id = :aid AND turma_id = :tid AND ano_letivo = :ano
                        AND periodo_tipo = 'ano' AND status = 'homologado'
                      LIMIT 1",
                    ['aid' => $alunoId, 'tid' => $turmaId, 'ano' => $ano]
                );
                if (is_array($homolog)) {
                    $rotuloHomolog = $this->rotuloResultadoVida((string) ($homolog['situacao'] ?? ''));
                    if ($rotuloHomolog !== '') {
                        return $rotuloHomolog;
                    }
                }
            } catch (\Throwable $e) {
                // schema ainda não aplicado
            }
        }

        $notas = [];
        $quadro = $this->quadro((int) $ficha['id']);
        foreach (is_array($quadro['grid'] ?? null) ? $quadro['grid'] : [] as $row) {
            $final = $row['celulas'][0] ?? null;
            if (is_array($final) && is_numeric($final['nota'] ?? null)) {
                $notas[] = (float) $final['nota'];
            }
        }
        $media = $notas === [] ? null : round(array_sum($notas) / count($notas), 2);
        $regra = $this->regraAcademicaDaFicha($ficha);
        try {
            $avaliado = $this->motor()->avaliar([
                'media' => $media,
                'tem_nota' => $media !== null,
                'aluno_id' => $alunoId,
                'turma_id' => $turmaId,
            ], $regra ?? []);
        } catch (\Throwable $e) {
            return $media === null ? 'Em andamento' : 'Aprovado';
        }
        $sit = (string) ($avaliado['situacao'] ?? '');
        $rotuloMap = $this->rotuloResultadoVida($sit);
        if ($rotuloMap !== '') {
            return $rotuloMap;
        }
        $rotulo = trim((string) ($avaliado['rotulo'] ?? ''));
        return $rotulo !== '' ? $rotulo : 'Em andamento';
    }

    /**
     * @param array<string,mixed> $ficha
     */
    private function observacaoConselhoDaFicha(array $ficha): ?string
    {
        $alunoId = (int) ($ficha['aluno_id'] ?? 0);
        $turmaId = (int) ($ficha['turma_id'] ?? 0);
        $ano = (int) ($ficha['ano_letivo'] ?? 0);
        if ($alunoId <= 0 || $turmaId <= 0 || $ano <= 0) {
            return null;
        }
        try {
            $del = $this->db->fetch(
                "SELECT d.justificativa, d.resultado_decisao
                 FROM conselho_deliberacoes d
                 INNER JOIN conselho_sessoes s ON s.id = d.sessao_id
                 WHERE s.turma_id = :turma AND s.ano_letivo = :ano AND d.aluno_id = :aluno
                 ORDER BY " . \App\Modulos\ConselhoClasse\Services\ConselhoService::ordemDaSessaoDoAno('s') . ", d.id DESC
                 LIMIT 1",
                ['turma' => $turmaId, 'ano' => $ano, 'aluno' => $alunoId]
            );
        } catch (\Throwable $e) {
            return null;
        }
        if (!is_array($del)) {
            return null;
        }
        $just = trim((string) ($del['justificativa'] ?? ''));
        if ($just === '') {
            return null;
        }
        return 'Conselho de Classe: ' . $just;
    }

    private function rotuloResultadoVida(string $sit): string
    {
        $map = [
            'aprovado' => 'Aprovado',
            'aprovado_recuperacao' => 'Aprovado',
            'aprovado_conselho' => 'Aprovado',
            'aproveitamento' => 'Aproveitamento de estudos',
            'reprovado_rendimento' => 'Retido',
            'reprovado_frequencia' => 'Retido',
            'recuperacao' => 'Recuperação',
            'exame_final' => 'Exame final',
            'progressao_parcial' => 'Progressão parcial',
            'dependencia' => 'Dependência',
            'transferido' => 'Transferido',
            'desistente' => 'Desistente',
            'falecido' => 'Falecido',
            'saida_sem_motivo' => 'Saída sem motivo informado',
            'nao_compareceu' => 'Não compareceu',
            'deixou_de_frequentar' => 'Deixou de frequentar',
            'nao_avaliado' => 'Não avaliado',
            'resultado_pendente' => 'Resultado pendente',
            'em_andamento' => 'Em andamento',
        ];
        return $map[$sit] ?? '';
    }

    /**
     * Extrai nota/faltas por bimestre do resultado gerado.
     * Evento com bimestre 1–4 só atualiza aquele bim (evita o JSON
     * cumulativo do 3º sobrescrever o 1º/2º corretos da origem).
     * A nota do bimestre prioriza a Média Bim Final (pós-ENAC).
     * Na linha agrupada, media_final gravada pode ser só a média parcial.
     *
     * @param array<string,mixed> $row
     * @return array<int, array{nota:?float, faltas:?int}>
     */
    private function periodosDaLinhaGerada(array $row): array
    {
        if (!class_exists('BoletimQuadroLayoutHelper', false)) {
        }

        $notas = json_decode((string) ($row['notas_json'] ?? ''), true);
        $notas = is_array($notas) ? $notas : [];
        $notasLower = [];
        foreach ($notas as $nk => $nv) {
            $notasLower[strtolower((string) $nk)] = $nv;
        }
        $colunas = json_decode((string) ($row['colunas_json'] ?? ''), true);
        $colunas = is_array($colunas) ? $colunas : [];
        $out = [];
        $bimEvento = (int) ($row['bimestre'] ?? 0);
        if ($bimEvento < 1 || $bimEvento > 4) {
            $bimEvento = $this->bimestreDePeriodoRef((string) ($row['periodo_ref'] ?? '')) ?? 0;
        }
        $aplicar = static function (int $periodo, ?float $nota, ?int $faltas, bool $somenteSeVazio = false, int $qualidade = 0) use (&$out, $bimEvento): void {
            if ($periodo < 1 || $periodo > 4) {
                return;
            }
            // Evento de um bimestre não pode alterar os demais.
            if ($bimEvento >= 1 && $bimEvento <= 4 && $periodo !== $bimEvento) {
                return;
            }
            if (!isset($out[$periodo])) {
                $out[$periodo] = ['nota' => null, 'faltas' => null, 'qualidade' => 0];
            }
            if ($nota !== null) {
                $qualidadeAtual = (int) ($out[$periodo]['qualidade'] ?? 0);
                if ($somenteSeVazio && ($out[$periodo]['nota'] ?? null) !== null) {
                    // não sobrescreve
                } elseif ($qualidade > 0 && $qualidadeAtual > $qualidade) {
                    // mantém fonte melhor (média final > parcial)
                } else {
                    $out[$periodo]['nota'] = $nota;
                    if ($qualidade > 0) {
                        $out[$periodo]['qualidade'] = $qualidade;
                    }
                }
            }
            if ($faltas !== null) {
                if (!$somenteSeVazio || ($out[$periodo]['faltas'] ?? null) === null) {
                    $out[$periodo]['faltas'] = $faltas;
                }
            }
        };
        $periodoDe = static function (string $grupo, string $codigo): ?int {
            $grupo = strtolower(trim($grupo));
            $codigo = strtolower(trim($codigo));
            if (preg_match('/^b([1-4])$/', $grupo, $m)) {
                return (int) $m[1];
            }
            if (preg_match('/^b([1-4])([_\s]|$)/', $codigo, $m)) {
                return (int) $m[1];
            }
            if (preg_match('/(?:^|_)b([1-4])(?:_|$)/', $codigo, $m)) {
                return (int) $m[1];
            }
            return null;
        };
        $resolverPeriodo = static function (array $col) use ($periodoDe, $bimEvento): ?int {
            $cod = strtolower(trim((string) ($col['codigo'] ?? '')));
            $grupo = strtolower(trim((string) ($col['layout_group'] ?? '')));
            $periodo = $periodoDe($grupo, $cod);
            if ($periodo === null && $bimEvento >= 1 && $bimEvento <= 4) {
                $periodo = $bimEvento;
            }
            return $periodo;
        };
        $valorColuna = static function (array $col) use ($notas, $notasLower) {
            $codOrig = trim((string) ($col['codigo'] ?? ''));
            if ($codOrig === '') {
                return null;
            }
            $val = $notas[$codOrig] ?? $notasLower[strtolower($codOrig)] ?? null;
            return is_numeric($val) ? (float) $val : null;
        };
        // 1) Resultado oficial do período (média final / média bim final pós-ENAC).
        // Preferência: coluna Média Bim Final > códigos media_final > layout resultado.
        foreach ($colunas as $col) {
            if (!is_array($col) || !\App\Helpers\BoletimQuadroLayoutHelper::colunaEhResultadoResumo($col)) {
                continue;
            }
            $periodo = $resolverPeriodo($col);
            $val = $valorColuna($col);
            if ($periodo === null || $val === null) {
                continue;
            }
            $cod = strtolower(trim((string) ($col['codigo'] ?? '')));
            $lt = strtolower(trim((string) ($col['layout_type'] ?? '')));
            $nomeFold = strtr(mb_strtolower(trim((string) ($col['nome'] ?? ''))), [
                'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'é' => 'e', 'ê' => 'e',
                'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
            ]);
            $nomeFold = trim((string) preg_replace('/[^a-z0-9]+/', ' ', $nomeFold));
            $ehMediaBimFinal = $cod === 'media_bim_final'
                || $cod === 'resultado_final'
                || str_contains($nomeFold, 'media bim final')
                || str_contains($nomeFold, 'resultado final');
            $prio = 1;
            // Média Bim Final (nome ou código) fica acima do media_final gravado.
            // Em Língua Portuguesa o código media_final pode ser a média antes do ENAC.
            if ($ehMediaBimFinal) {
                $prio = 4;
            } elseif ($cod === 'media_final' || $cod === 'media_bim_final' || (bool) preg_match('/(?:^|_)media_(?:bim_)?final$/', $cod)) {
                $prio = 3;
            } elseif ($lt === 'resultado') {
                $prio = 2;
            }
            $ja = $out[$periodo]['nota_prio'] ?? 0;
            if ($ja > $prio) {
                continue;
            }
            $qualidadeCol = $prio >= 4 ? 4 : ($prio >= 3 ? 3 : ($prio >= 2 ? 2 : 1));
            $aplicar($periodo, $val, null, false, $qualidadeCol);
            $out[$periodo]['nota_prio'] = $prio;
        }
        foreach ($out as $p => $vals) {
            unset($out[$p]['nota_prio']);
        }

        // 2) Média final persistida do evento. Se a Média Bim Final já entrou,
        // ela não cede para um media_final que ainda é a média parcial.
        if ($bimEvento >= 1 && $bimEvento <= 4) {
            $jaQual = (int) ($out[$bimEvento]['qualidade'] ?? 0);
            if ($jaQual < 4 && isset($notasLower['media_bim_final']) && is_numeric($notasLower['media_bim_final'])) {
                $aplicar($bimEvento, (float) $notasLower['media_bim_final'], null, false, 4);
            } elseif ($jaQual < 4 && isset($notasLower['resultado_final']) && is_numeric($notasLower['resultado_final'])) {
                $aplicar($bimEvento, (float) $notasLower['resultado_final'], null, false, 4);
            } elseif ($jaQual < 4 && is_numeric($row['media_final'] ?? null)) {
                $aplicar($bimEvento, (float) $row['media_final'], null, false, 3);
            } elseif ($jaQual < 4 && isset($notasLower['media_final']) && is_numeric($notasLower['media_final'])) {
                $aplicar($bimEvento, (float) $notasLower['media_final'], null, false, 3);
            }
        }

        // 3) Média parcial e faltas (não sobrescrevem a média final já definida).
        foreach ($colunas as $col) {
            if (!is_array($col)) {
                continue;
            }
            $codOrig = trim((string) ($col['codigo'] ?? ''));
            if ($codOrig === '') {
                continue;
            }
            if (\App\Helpers\BoletimQuadroLayoutHelper::colunaEhResultadoResumo($col)) {
                continue;
            }
            $cod = strtolower($codOrig);
            $tipo = strtolower(trim((string) ($col['layout_type'] ?? '')));
            if (in_array($tipo, ['rec', 'resultado', 'semana_nq', 'media_sem', 'n', 'q', 'other'], true)) {
                continue;
            }
            $ehFalta = $tipo === 'faltas' || ($tipo === '' && str_contains($cod, 'falt'));
            $ehMedia = $tipo === 'media' || ($tipo === '' && str_contains($cod, 'media'));
            if (!$ehFalta && !$ehMedia) {
                continue;
            }
            $periodo = $resolverPeriodo($col);
            if ($periodo === null) {
                continue;
            }
            $val = $valorColuna($col);
            if ($val === null) {
                continue;
            }
            if ($ehFalta) {
                $aplicar($periodo, null, (int) round($val), true, 0);
            } else {
                $aplicar($periodo, $val, null, true, 2);
            }
        }

        $bimsAlvo = ($bimEvento >= 1 && $bimEvento <= 4) ? [$bimEvento] : [1, 2, 3, 4];
        foreach ($bimsAlvo as $b) {
            foreach (['b' . $b . '_media', 'media_b' . $b] as $k) {
                if (isset($notasLower[$k]) && is_numeric($notasLower[$k])) {
                    $aplicar($b, (float) $notasLower[$k], null, true, 2);
                }
            }
            foreach (['b' . $b . '_faltas', 'faltas_b' . $b] as $k) {
                if (isset($notasLower[$k]) && is_numeric($notasLower[$k])) {
                    $aplicar($b, null, (int) round((float) $notasLower[$k]), true, 0);
                }
            }
        }

        if ($bimEvento >= 1 && $bimEvento <= 4 && ($out[$bimEvento]['faltas'] ?? null) === null) {
            foreach (['faltas', 'faltas_bim'] as $k) {
                if (isset($notasLower[$k]) && is_numeric($notasLower[$k])) {
                    $aplicar($bimEvento, null, (int) round((float) $notasLower[$k]), true, 0);
                    break;
                }
            }
        }

        $temNotaNoAlvo = false;
        foreach ($bimsAlvo as $b) {
            if (($out[$b]['nota'] ?? null) !== null) {
                $temNotaNoAlvo = true;
                break;
            }
        }
            if (!$temNotaNoAlvo && $bimEvento >= 1 && $bimEvento <= 4) {
            $media = null;
            $qualidade = 1;
            foreach (['media_bim_final' => 4, 'resultado_final' => 4, 'media_final' => 3, 'media_bim' => 2, 'media' => 2] as $k => $q) {
                if (isset($notasLower[$k]) && is_numeric($notasLower[$k])) {
                    $media = (float) $notasLower[$k];
                    $qualidade = $q;
                    break;
                }
            }
            if ($media !== null) {
                $aplicar($bimEvento, $media, null, false, $qualidade);
            }
        }

        // A coluna Resultado Final (antes "Média Bim Final") é a nota da ficha.
        // Não cede para a coluna "Média" (6,00) nem para media_final gravado.
        if ($bimEvento >= 1 && $bimEvento <= 4) {
            $notaBimFinal = null;
            $notaMedia = null;
            foreach ($colunas as $col) {
                if (!is_array($col)) {
                    continue;
                }
                $nomeFold = strtr(mb_strtolower(trim((string) ($col['nome'] ?? ''))), [
                    'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'é' => 'e', 'ê' => 'e',
                    'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
                ]);
                $nomeFold = trim((string) preg_replace('/[^a-z0-9]+/', ' ', $nomeFold));
                $codCol = strtolower(trim((string) ($col['codigo'] ?? '')));
                $val = $valorColuna($col);
                if ($val === null) {
                    continue;
                }
                if (str_contains($nomeFold, 'media bim final') || str_contains($nomeFold, 'resultado final')
                    || in_array($codCol, ['media_bim_final', 'resultado_final'], true)) {
                    $notaBimFinal = $val;
                } elseif ($nomeFold === 'media') {
                    $notaMedia = $val;
                }
            }
            if ($notaBimFinal !== null) {
                $aplicar($bimEvento, $notaBimFinal, null, false, 4);
                $out[$bimEvento]['coluna_bim_final'] = true;
                if ($notaMedia !== null && abs($notaBimFinal - $notaMedia) >= 0.001) {
                    $out[$bimEvento]['diverge_media'] = true;
                }
            }
        }

        // Boletim anual: a média do período é a última coluna calculada do grupo,
        // a mesma leitura do fechamento. O código media_final pode ser outra coluna.
        if ($bimEvento < 1 && $colunas !== [] && !\App\Modulos\Boletim26Colag\Services\Boletim26ColagService::ativo()) {
            foreach (\App\Modulos\Fechamento\Services\LeituraCicloAnual::mediasDosPeriodos($notas, $colunas) as $periodoLido => $infoLida) {
                $periodoLido = (int) $periodoLido;
                if ($periodoLido < 1 || !is_numeric($infoLida['valor'] ?? null)) {
                    continue;
                }
                $out[$periodoLido] = [
                    'nota' => (float) $infoLida['valor'],
                    'faltas' => $out[$periodoLido]['faltas'] ?? null,
                    'qualidade' => 4,
                    'ciclo_oficial' => true,
                ];
            }
        }

        return $out;
    }

    /**
     * O resultado final do evento bimestral é a fonte do documento anual.
     * Uma cópia anual antiga não pode vencer a fonte atualizada, inclusive zero.
     *
     * @return array{prio:int,qualidade:int,prefere:int}
     */
    private function prioridadeNotaGerada(array $row, array $valores, int $periodo): array
    {
        $bimestre = (int) ($row['bimestre'] ?? 0);
        if ($bimestre < 1 || $bimestre > 4) {
            $bimestre = $this->bimestreDePeriodoRef((string) ($row['periodo_ref'] ?? '')) ?? 0;
        }
        $exibir = strtolower(trim((string) ($row['exibir_em'] ?? '')));
        $temMediaFinal = is_numeric($row['media_final'] ?? null);
        $nota = isset($valores['nota']) ? (float) $valores['nota'] : null;
        $qualidade = (int) ($valores['qualidade'] ?? 0);
        if ($qualidade <= 0) {
            $qualidade = $this->qualidadeNotaExtraida($nota, $row, $temMediaFinal);
        }
        $prio = ($bimestre >= 1 && $bimestre <= 4 ? 10 : 0)
            + ($exibir === 'notas' ? 5 : ($exibir === 'boletim' ? 2 : 0))
            + ($temMediaFinal ? 20 : 0)
            + ($qualidade * 100);
        $igualMediaFinal = $temMediaFinal && $nota !== null
            && abs($nota - (float) $row['media_final']) < 0.001;
        if ($igualMediaFinal && $qualidade < 4) {
            $prio += 30;
        }
        if (!empty($valores['diverge_media'])) {
            $prio += 200;
        }
        // Só o resultado final da fonte ganha da cópia anual. Uma nota parcial
        // ou ausente continua sem substituir um resultado final disponível.
        if ($exibir === 'notas' && $bimestre === $periodo && $nota !== null && $qualidade >= 3) {
            $prio += 1000;
        }

        return [
            'prio' => $prio,
            'qualidade' => $qualidade,
            'prefere' => $qualidade >= 4 ? ($igualMediaFinal ? 1 : 2) : 0,
        ];
    }

    /**
     * Qualidade da nota extraída: 3 = média final, 2 = média parcial, 1 = fraca.
     */
    private function qualidadeNotaExtraida(?float $nota, array $row, bool $temMediaFinalRow): int
    {
        if ($nota === null) {
            return 0;
        }
        if ($temMediaFinalRow && abs($nota - (float) $row['media_final']) < 0.001) {
            return 3;
        }
        $notas = json_decode((string) ($row['notas_json'] ?? ''), true);
        if (!is_array($notas)) {
            return $temMediaFinalRow ? 2 : 1;
        }
        foreach (['media_bim_final', 'resultado_final'] as $kOficial) {
            if (isset($notas[$kOficial]) && is_numeric($notas[$kOficial])
                && abs($nota - (float) $notas[$kOficial]) < 0.001
                && !($temMediaFinalRow && abs($nota - (float) $row['media_final']) < 0.001)) {
                return 4;
            }
        }
        foreach (['media_final', 'media_bim_final', 'resultado_final'] as $k) {
            if (isset($notas[$k]) && is_numeric($notas[$k]) && abs($nota - (float) $notas[$k]) < 0.001) {
                return 3;
            }
        }
        foreach (['media_bim', 'media'] as $k) {
            if (isset($notas[$k]) && is_numeric($notas[$k]) && abs($nota - (float) $notas[$k]) < 0.001) {
                return 2;
            }
        }

        return 1;
    }

    /**
     * Faltas da linha oficial. Na linha agrupada (Língua Portuguesa) o resultado
     * vem com materia_id nulo; as faltas estão no componente ou nas filhas.
     */
    private function faltasParaLinhaSincronizada(
        int $alunoId,
        int $materiaIdResultado,
        int $materiaIdLinha,
        int $bimestre,
        int $anoLetivo,
        ?int $faltasJa,
        string $nomeLinha
    ): ?int {
        if ($faltasJa !== null) {
            return $faltasJa;
        }
        $candidatos = [];
        if ($materiaIdResultado > 0) {
            $candidatos[] = $materiaIdResultado;
        }
        if ($materiaIdLinha > 0 && $materiaIdLinha !== $materiaIdResultado) {
            $candidatos[] = $materiaIdLinha;
        }
        $achouZero = false;
        foreach ($candidatos as $mid) {
            $faltas = $this->faltasLancadasSoDaMateria($alunoId, $mid, $bimestre, $anoLetivo);
            if ($faltas === null) {
                continue;
            }
            if ($faltas > 0) {
                return $faltas;
            }
            $achouZero = true;
        }
        $nomeKey = mb_strtolower(trim($nomeLinha));
        $soma = null;
        $filhasVistas = [];
        if ($nomeKey !== '') {
            foreach ($this->gruposLinhaDoAluno($alunoId, $anoLetivo) as $g) {
                $label = mb_strtolower(trim((string) ($g['label'] ?? '')));
                if ($label === '' || $label !== $nomeKey) {
                    continue;
                }
                foreach ((array) ($g['materias_ids'] ?? []) as $fid) {
                    $fid = (int) $fid;
                    if ($fid <= 0 || isset($filhasVistas[$fid])) {
                        continue;
                    }
                    $filhasVistas[$fid] = true;
                    $faltasFilha = $this->faltasLancadasSoDaMateria($alunoId, $fid, $bimestre, $anoLetivo);
                    if ($faltasFilha === null || $faltasFilha <= 0) {
                        continue;
                    }
                    $soma = ($soma ?? 0) + $faltasFilha;
                }
                break;
            }
        }
        if ($soma !== null && $soma > 0) {
            return $soma;
        }
        if ($achouZero) {
            return 0;
        }

        return $this->faltasLancadasAlunoMateria($alunoId, 0, $bimestre, $anoLetivo);
    }

    /**
     * Falta lançada nesta matéria, sem o total legado (aluno sem matéria)
     * e sem cair no diário.
     */
    private function faltasLancadasSoDaMateria(int $alunoId, int $materiaId, int $bimestre, int $anoLetivo): ?int
    {
        if ($alunoId <= 0 || $materiaId <= 0 || $bimestre < 1 || $bimestre > 4 || $anoLetivo < 2000) {
            return null;
        }
        $cacheKey = $anoLetivo . ':' . $bimestre;
        if (!isset($this->faltasLancadasCache[$cacheKey])) {
            $this->faltasLancadasCache[$cacheKey] = $this->carregarFaltasLancadas($anoLetivo, $bimestre);
        }
        $chave = $alunoId . '_' . $materiaId;
        $map = $this->faltasLancadasCache[$cacheKey];
        if (!array_key_exists($chave, $map)) {
            return null;
        }

        return $map[$chave];
    }

    private function faltasLancadasAlunoMateria(int $alunoId, int $materiaId, int $bimestre, int $anoLetivo): ?int
    {
        if ($alunoId <= 0 || $bimestre < 1 || $bimestre > 4 || $anoLetivo < 2000) {
            return null;
        }
        $cacheKey = $anoLetivo . ':' . $bimestre;
        if (!isset($this->faltasLancadasCache[$cacheKey])) {
            $this->faltasLancadasCache[$cacheKey] = $this->carregarFaltasLancadas($anoLetivo, $bimestre);
        }
        $map = $this->faltasLancadasCache[$cacheKey];
        $porMateria = $alunoId . '_' . $materiaId;
        if ($materiaId > 0 && array_key_exists($porMateria, $map)) {
            return $map[$porMateria];
        }
        $legado = $alunoId . '_0';
        if (array_key_exists($legado, $map)) {
            return $map[$legado];
        }

        $diario = $this->faltasDoDiarioAlunoMateria($alunoId, $materiaId, $bimestre, $anoLetivo);
        if ($diario !== null) {
            return $diario;
        }

        if (!empty($this->faltasEventoExisteCache[$cacheKey])) {
            return 0;
        }

        return null;
    }

    /**
     * @return array<string, int>
     */
    private function carregarFaltasLancadas(int $anoLetivo, int $bimestre): array
    {
        $cacheKey = $anoLetivo . ':' . $bimestre;
        $this->faltasEventoExisteCache[$cacheKey] = false;
        $path = dirname(__DIR__, 3) . '/Models/Education/SchoolAbsence.php';
        if (!class_exists('SchoolAbsence', false) && is_file($path)) {
            require_once $path;
        }
        if (!class_exists('SchoolAbsence', false)) {
            return [];
        }
        $absence = new \App\Models\Education\SchoolAbsence();
        $eventoId = $absence->idEventoPorAnoBimestre($anoLetivo, $bimestre);
        $this->faltasEventoExisteCache[$cacheKey] = $eventoId > 0;
        if ($eventoId <= 0) {
            return [];
        }
        $out = [];
        foreach ($absence->getLancamentosMapByEvento($eventoId) as $chave => $item) {
            if (!is_array($item) || !is_numeric($item['faltas'] ?? null)) {
                continue;
            }
            $out[(string) $chave] = (int) round((float) $item['faltas']);
        }

        return $out;
    }

    private function faltasDoDiarioAlunoMateria(int $alunoId, int $materiaId, int $bimestre, int $anoLetivo): ?int
    {
        if ($materiaId <= 0) {
            return null;
        }
        $cacheKey = $anoLetivo . ':' . $bimestre;
        if (!array_key_exists($cacheKey, $this->faltasDiarioCache)) {
            $this->faltasDiarioCache[$cacheKey] = $this->carregarFaltasDoDiario($anoLetivo, $bimestre);
        }
        $map = $this->faltasDiarioCache[$cacheKey];
        if ($map === false) {
            return null;
        }
        $chave = $alunoId . '_' . $materiaId;
        if (array_key_exists($chave, $map)) {
            return $map[$chave];
        }

        return 0;
    }

    /**
     * @return array<string, int>|false false quando o diário não existe neste tenant
     */
    private function carregarFaltasDoDiario(int $anoLetivo, int $bimestre)
    {
        try {
            $tem = $this->db->fetch("SHOW TABLES LIKE 'diario_frequencias'");
            if (!$tem) {
                return false;
            }
        } catch (\Throwable $e) {
            return false;
        }
        $bimestre = max(1, min(4, $bimestre));
        $mesInicio = ($bimestre - 1) * 3 + 1;
        $mesFim = $mesInicio + 2;
        $inicio = sprintf('%04d-%02d-01', $anoLetivo, $mesInicio);
        $fim = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $anoLetivo, $mesFim)));
        $rows = $this->db->fetchAll(
            "SELECT df.aluno_id, da.materia_id, COUNT(*) AS n
             FROM diario_frequencias df
             INNER JOIN diario_aulas da ON da.id = df.diario_aula_id
             WHERE df.situacao = 'falta'
               AND da.status <> 'cancelada'
               AND da.data_aula BETWEEN :inicio AND :fim
             GROUP BY df.aluno_id, da.materia_id",
            ['inicio' => $inicio, 'fim' => $fim]
        ) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $aid = (int) ($r['aluno_id'] ?? 0);
            $mid = (int) ($r['materia_id'] ?? 0);
            if ($aid <= 0 || $mid <= 0) {
                continue;
            }
            $out[$aid . '_' . $mid] = (int) ($r['n'] ?? 0);
        }

        return $out;
    }

    private function aplicarCelulaCalculada(
        int $linhaId,
        int $periodo,
        ?float $nota,
        ?int $faltas,
        bool $incluirReabertas = false,
        bool $forcarEscrita = false
    ): bool {
        if ($nota === null && $faltas === null) {
            return false;
        }
        $cel = $this->model->findCelulaLinhaPeriodo($linhaId, $periodo);
        if (!$cel) {
            $this->model->criarCelula([
                'linha_id' => $linhaId,
                'periodo_numero' => $periodo,
                'origem' => 'vazia',
                'status' => 'aberta',
            ]);
            $cel = $this->model->findCelulaLinhaPeriodo($linhaId, $periodo);
        }
        if (!$cel) {
            return false;
        }
        $status = (string) ($cel['status'] ?? '');
        $origemCel = (string) ($cel['origem'] ?? '');
        $permitidos = $incluirReabertas ? ['aberta', 'reaberta'] : ['aberta'];
        if ($origemCel === 'externa' || $status === 'homologada') {
            return false;
        }
        $podeSubstituirFechada = $forcarEscrita
            && in_array($status, ['fechada', 'reaberta'], true)
            && in_array($origemCel, ['calculada', 'vazia', ''], true);
        if (!$podeSubstituirFechada && !in_array($status, $permitidos, true)) {
            $faltaVazia = ($cel['faltas'] ?? null) === null || $cel['faltas'] === '';
            if ($faltas === null || !$faltaVazia) {
                return false;
            }
            $this->model->atualizarCelula((int) $cel['id'], ['faltas' => $faltas]);
            return true;
        }
        $notaIgual = $nota === null
            || (is_numeric($cel['nota'] ?? null) && abs((float) $cel['nota'] - round($nota, 2)) < 0.001);
        $faltasIgual = $faltas === null || (int) ($cel['faltas'] ?? -1) === (int) $faltas;
        if ($notaIgual && $faltasIgual && $origemCel === 'calculada') {
            return false;
        }
        $campos = ['origem' => 'calculada'];
        if ($nota !== null) {
            $campos['nota'] = round($nota, 2);
        }
        if ($faltas !== null) {
            $campos['faltas'] = $faltas;
        }
        $this->model->atualizarCelula((int) $cel['id'], $campos);
        return true;
    }

    /**
     * Apaga nota calculada aberta em bimestre que não tem evento gerado.
     *
     * @param list<array<string,mixed>> $linhas
     * @param array{materias: array<int, array<int, true>>, nomes: array<string, array<int, true>>} $cobertura
     * @param array<int, true> $linhasTocadas
     */
    private function limparBimsSemEventoNaFicha(
        array $linhas,
        array $cobertura,
        array &$linhasTocadas,
        bool $incluirReabertas,
        bool $forcarEscrita
    ): int {
        $n = 0;
        $permitidos = $incluirReabertas ? ['aberta', 'reaberta'] : ['aberta'];
        $bimsGerados = $cobertura['materias'] ?? [];
        $bimsPorNome = $cobertura['nomes'] ?? [];
        foreach ($linhas as $linha) {
            if (!is_array($linha)) {
                continue;
            }
            $linhaId = (int) ($linha['id'] ?? 0);
            $mid = (int) ($linha['materia_id'] ?? 0);
            $nomeKey = mb_strtolower(trim((string) ($linha['componente_nome'] ?? '')));
            if ($linhaId <= 0) {
                continue;
            }
            foreach ([1, 2, 3, 4] as $periodo) {
                $coberto = ($mid > 0 && isset($bimsGerados[$mid][$periodo]))
                    || ($nomeKey !== '' && isset($bimsPorNome[$nomeKey][$periodo]));
                if ($coberto) {
                    continue;
                }
                $cel = $this->model->findCelulaLinhaPeriodo($linhaId, $periodo);
                if (!$cel || (string) ($cel['origem'] ?? '') === 'externa') {
                    continue;
                }
                if ((string) ($cel['origem'] ?? '') !== 'calculada') {
                    continue;
                }
                $status = (string) ($cel['status'] ?? '');
                if (!$forcarEscrita && !in_array($status, $permitidos, true)) {
                    continue;
                }
                $this->model->atualizarCelula((int) $cel['id'], [
                    'nota' => null,
                    'conceito' => null,
                    'faltas' => null,
                    'origem' => 'vazia',
                ]);
                $n++;
                $linhasTocadas[$linhaId] = true;
            }
        }

        return $n;
    }

    /**
     * @param array<string,mixed> $row
     */
    private function eventoPertenceAoAno(array $row, int $anoFicha): bool
    {
        $anoRow = (int) ($row['ano_letivo'] ?? 0);
        if ($anoRow > 0) {
            return $anoRow === $anoFicha;
        }
        $ref = (string) ($row['periodo_ref'] ?? '');
        if (preg_match('/(20\d{2})/', $ref, $m)) {
            return (int) $m[1] === $anoFicha;
        }
        return true;
    }

    public function bimestreDePeriodoRef(?string $ref): ?int
    {
        $ref = strtoupper(trim((string) $ref));
        if ($ref === '') {
            return null;
        }
        if (preg_match('/B\s*([1-4])/', $ref, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/(^|[^0-9])([1-4])([^0-9]|$)/', $ref, $m)) {
            return (int) $m[2];
        }
        return null;
    }

    public function bimestreAtual(): int
    {
        $mes = (int) date('n');
        if ($mes <= 3) {
            return 1;
        }
        if ($mes <= 6) {
            return 2;
        }
        if ($mes <= 9) {
            return 3;
        }
        return 4;
    }

    private function mapearResultadoHistorico(string $resultado): string
    {
        $r = mb_strtolower(trim($resultado));
        if (str_contains($r, 'reten') || str_contains($r, 'reprov')) {
            return 'Retido';
        }
        if (str_contains($r, 'transf')) {
            return 'Transferido';
        }
        if (str_contains($r, 'conselho')) {
            return 'Aprovado_Conselho';
        }
        if ($r === '' || str_contains($r, 'curs')) {
            return 'Cursando';
        }
        return 'Aprovado';
    }

    /**
     * Evento do filho (Literatura) não cria linha nova nem grava em cima da
     * linha oficial do pai (Língua Portuguesa). A nota oficial vem da linha
     * agrupada do boletim.
     */
    private function resultadoEhDesdobramentoDaLinha(int $materiaIdResultado, string $nomeResultado, array $linha): bool
    {
        $linhaMid = (int) ($linha['materia_id'] ?? 0);
        if ($linhaMid <= 0) {
            return false;
        }
        if ($materiaIdResultado > 0 && $materiaIdResultado === $linhaMid) {
            return false;
        }
        $nomeLinha = mb_strtolower(trim((string) ($linha['componente_nome'] ?? '')));
        $nomeRes = mb_strtolower(trim($nomeResultado));
        if ($nomeRes !== '' && $nomeRes === $nomeLinha) {
            return false;
        }
        if ($materiaIdResultado > 0) {
            $pai = $this->paiIdDaMateria($materiaIdResultado);
            if ($pai === $linhaMid) {
                return true;
            }
        }
        foreach ($this->filhosDaMateria($linhaMid) as $fid) {
            if ($materiaIdResultado === $fid) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<int, array<string,mixed>> $porId
     */
    private function linhaOficialDoPaiNaFicha(
        int $materiaId,
        string $nomeKey,
        array $porId,
        int $alunoId,
        int $anoLetivo
    ): ?array {
        if ($materiaId > 0) {
            $pai = $this->paiIdDaMateria($materiaId);
            if ($pai > 0 && isset($porId[$pai])) {
                return $porId[$pai];
            }
        }
        if ($alunoId <= 0 || $anoLetivo <= 0) {
            return null;
        }
        foreach ($this->gruposLinhaDoAluno($alunoId, $anoLetivo) as $g) {
            $label = mb_strtolower(trim((string) ($g['label'] ?? '')));
            $idsGrupo = array_map('intval', (array) ($g['materias_ids'] ?? []));
            $bateNome = $nomeKey !== '' && $label === $nomeKey;
            $bateId = $materiaId > 0 && in_array($materiaId, $idsGrupo, true);
            if (!$bateNome && !$bateId) {
                continue;
            }
            foreach ($idsGrupo as $fid) {
                $pai = $this->paiIdDaMateria($fid);
                if ($pai > 0 && isset($porId[$pai])) {
                    return $porId[$pai];
                }
            }
        }
        return null;
    }

    private function paiIdDaMateria(int $materiaId): int
    {
        if ($materiaId <= 0) {
            return 0;
        }
        return (int) ($this->mapaPaiPorFilho()[$materiaId] ?? 0);
    }

    /**
     * Aluno, pais e secretaria leem a mesma ficha. Se Gramática, Leitura ou
     * Literatura ainda estiverem no lugar de Língua Portuguesa, grava o resultado final.
     */
    public function recolherDesdobramentosSePrecisar(int $fichaId): void
    {
        if (!$this->precisaRecolherDesdobramentos($fichaId)) {
            return;
        }
        $ficha = $this->model->findFicha($fichaId);
        $alunoId = (int) (is_array($ficha) ? ($ficha['aluno_id'] ?? 0) : 0);
        if ($alunoId <= 0) {
            return;
        }
        try {
            (new \App\Controllers\Admin\BoletimConfigController(true))->atualizarBoletinsOficiaisDoAluno($alunoId);
        } catch (\Throwable $e) {
            error_log('Vida escolar recolher desdobramentos aluno #' . $alunoId . ': ' . $e->getMessage());
        }
    }

    /**
     * A ficha ainda mostra desdobramento (Gramática, Leitura, Literatura) porque
     * a linha oficial (Língua Portuguesa) não tem o resultado final.
     */
    public function precisaRecolherDesdobramentos(int $fichaId): bool
    {
        if ($fichaId <= 0) {
            return false;
        }
        $ficha = $this->model->findFicha($fichaId);
        if (!is_array($ficha) || ($ficha['status'] ?? '') === 'homologada') {
            return false;
        }
        $linhas = $this->model->listarLinhas($fichaId);
        $porLinha = [];
        foreach ($this->model->listarCelulas($fichaId) as $c) {
            if (!is_array($c)) {
                continue;
            }
            $porLinha[(int) ($c['linha_id'] ?? 0)][(int) ($c['periodo_numero'] ?? 0)] = $c;
        }
        $alunoId = (int) ($ficha['aluno_id'] ?? 0);
        $ano = (int) ($ficha['ano_letivo'] ?? 0);
        foreach ($linhas as $l) {
            if (!is_array($l)) {
                continue;
            }
            $mid = (int) ($l['materia_id'] ?? 0);
            if ($mid <= 0 || (!$this->paiIdDaMateria($mid) && !$this->materiaEstaEmGrupo($mid, $alunoId, $ano))) {
                continue;
            }
            $lid = (int) ($l['id'] ?? 0);
            if (!$this->celulasLinhaTemValor($porLinha[$lid] ?? [])) {
                continue;
            }
            if (!$this->linhaOficialDoFilhoTemValor($mid, $linhas, $porLinha, $alunoId, $ano)) {
                return true;
            }
        }

        return false;
    }

    private function materiaEstaEmGrupo(int $materiaId, int $alunoId, int $anoLetivo): bool
    {
        if ($materiaId <= 0) {
            return false;
        }
        foreach ($this->gruposLinhaDoAluno($alunoId, $anoLetivo) as $g) {
            foreach ((array) ($g['materias_ids'] ?? []) as $id) {
                if ((int) $id === $materiaId) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Pai quando a matéria é desdobramento; a própria matéria quando é oficial. */
    private function materiaOficialId(int $materiaId): int
    {
        if ($materiaId <= 0) {
            return 0;
        }
        $pai = $this->paiIdDaMateria($materiaId);

        return $pai > 0 ? $pai : $materiaId;
    }

    private function nomeDaMateria(int $materiaId): string
    {
        if ($materiaId <= 0) {
            return '';
        }
        if (array_key_exists($materiaId, $this->nomeMateriaCache)) {
            return $this->nomeMateriaCache[$materiaId];
        }
        $nome = '';
        try {
            $row = $this->db->fetch('SELECT nome FROM materias WHERE id = :id LIMIT 1', ['id' => $materiaId]);
            $nome = trim((string) ($row['nome'] ?? ''));
        } catch (\Throwable $e) {
            $nome = '';
        }
        $this->nomeMateriaCache[$materiaId] = $nome;

        return $nome;
    }

    /**
     * Garante a linha do grupo (Língua Portuguesa) para o resultado final cair nela,
     * e não numa filha (Gramática, Leitura, Literatura).
     *
     * @param array<string,mixed> $ficha
     */
    private function garantirLinhasDeGrupo(array $ficha): void
    {
        $fichaId = (int) ($ficha['id'] ?? 0);
        if ($fichaId <= 0 || ($ficha['status'] ?? '') === 'homologada') {
            return;
        }
        $alunoId = (int) ($ficha['aluno_id'] ?? 0);
        $ano = (int) ($ficha['ano_letivo'] ?? 0);
        $grupos = $this->gruposLinhaDoAluno($alunoId, $ano);
        if ($grupos === []) {
            return;
        }
        $linhas = $this->model->listarLinhas($fichaId);
        $nomes = [];
        $ordemMax = 0;
        foreach ($linhas as $ln) {
            if (!is_array($ln)) {
                continue;
            }
            $nome = mb_strtolower(trim((string) ($ln['componente_nome'] ?? '')));
            if ($nome !== '') {
                $nomes[$nome] = true;
            }
            $ordemMax = max($ordemMax, (int) ($ln['ordem'] ?? 0));
        }
        foreach ($grupos as $g) {
            $label = trim((string) ($g['label'] ?? ''));
            $key = mb_strtolower($label);
            if ($key === '' || isset($nomes[$key])) {
                continue;
            }
            $paiId = 0;
            foreach ((array) ($g['materias_ids'] ?? []) as $fid) {
                $pai = $this->paiIdDaMateria((int) $fid);
                if ($pai > 0) {
                    $paiId = $pai;
                    $nomePai = $this->nomeDaMateria($pai);
                    if ($nomePai !== '') {
                        $label = $nomePai;
                        $key = mb_strtolower($label);
                    }
                    break;
                }
            }
            if ($key !== '' && isset($nomes[$key])) {
                continue;
            }
            $ordemMax++;
            $this->criarLinhaFichaCompleta($fichaId, $paiId > 0 ? $paiId : null, $label, $ordemMax);
            if ($key !== '') {
                $nomes[$key] = true;
            }
        }
    }

    /**
     * @return list<int>
     */
    private function filhosDaMateria(int $paiId): array
    {
        if ($paiId <= 0) {
            return [];
        }
        $ids = [];
        foreach ($this->mapaPaiPorFilho() as $filhoId => $pai) {
            if ($pai === $paiId) {
                $ids[] = (int) $filhoId;
            }
        }
        return $ids;
    }

    /**
     * @return array<int, int>
     */
    private function mapaPaiPorFilho(): array
    {
        if ($this->paiPorFilhoCache !== null) {
            return $this->paiPorFilhoCache;
        }
        try {
            $this->paiPorFilhoCache = (new \App\Models\Education\ComponenteCurricular())->mapaPaiPorFilho();
        } catch (\Throwable $e) {
            $this->paiPorFilhoCache = [];
        }
        return $this->paiPorFilhoCache;
    }

    /**
     * Encaixa a linha do boletim gerado na ficha. Linha agrupada (group_line,
     * materia_id nulo) é criada com o nome do grupo (ex.: Língua Portuguesa).
     *
     * @param array<int, array<string,mixed>> $porId
     * @param array<string, array<string,mixed>> $porNome
     * @param list<array<string,mixed>> $linhasExistentes
     * @return array<string,mixed>|null
     */
    private function resolverLinhaFichaParaResultado(
        int $fichaId,
        int $materiaId,
        string $materiaNome,
        array &$porId,
        array &$porNome,
        array $linhasExistentes,
        int $alunoId = 0,
        int $anoLetivo = 0,
        int $ordemGerada = 0
    ): ?array {
        $nomeKey = mb_strtolower(trim($materiaNome));
        if ($materiaId > 0 && $this->paiIdDaMateria($materiaId) > 0) {
            return $this->linhaOficialDoPaiNaFicha($materiaId, $nomeKey, $porId, $alunoId, $anoLetivo);
        }
        $linha = $this->encontrarLinhaFicha($materiaId, $nomeKey, $porId, $porNome, $linhasExistentes);
        if (!$linha) {
            $linha = $this->linhaOficialDoPaiNaFicha($materiaId, $nomeKey, $porId, $alunoId, $anoLetivo);
        }
        if ($linha) {
            return $linha;
        }
        $nomeExibir = trim($materiaNome);
        if ($fichaId <= 0 || $nomeExibir === '') {
            return null;
        }
        if (!$this->podeCriarLinhaComponente($fichaId, $materiaId, $linhasExistentes)) {
            return null;
        }
        $ordemMax = 0;
        $ordemGrupo = null;
        $filhosGrupo = [];
        if ($materiaId <= 0 && $alunoId > 0 && $anoLetivo > 0 && $nomeKey !== '') {
            foreach ($this->gruposLinhaDoAluno($alunoId, $anoLetivo) as $g) {
                if (mb_strtolower(trim((string) ($g['label'] ?? ''))) === $nomeKey) {
                    $filhosGrupo = array_fill_keys(array_map('intval', (array) ($g['materias_ids'] ?? [])), true);
                    break;
                }
            }
        }
        foreach ($linhasExistentes as $ln) {
            if (!is_array($ln)) {
                continue;
            }
            $ordemLn = (int) ($ln['ordem'] ?? 0);
            $ordemMax = max($ordemMax, $ordemLn);
            $midLn = (int) ($ln['materia_id'] ?? 0);
            if ($midLn > 0 && isset($filhosGrupo[$midLn])) {
                $ordemGrupo = $ordemGrupo === null ? $ordemLn : min($ordemGrupo, $ordemLn);
            }
        }
        foreach ($porNome as $ln) {
            if (!is_array($ln)) {
                continue;
            }
            $ordemMax = max($ordemMax, (int) ($ln['ordem'] ?? 0));
        }
        if ($ordemGrupo !== null) {
            $ordem = $ordemGrupo;
        } elseif ($ordemGerada > 0) {
            $ordem = $ordemGerada;
        } else {
            $ordem = $ordemMax + 1;
        }
        $nova = $this->criarLinhaFichaCompleta(
            $fichaId,
            $materiaId > 0 ? $materiaId : null,
            $nomeExibir,
            $ordem
        );
        if (!$nova) {
            return null;
        }
        if ($materiaId > 0) {
            $porId[$materiaId] = $nova;
        }
        if ($nomeKey !== '') {
            $porNome[$nomeKey] = $nova;
        }

        return $nova;
    }

    /**
     * @return array<string,mixed>|null
     */
    private function criarLinhaFichaCompleta(int $fichaId, ?int $materiaId, string $nome, int $ordem): ?array
    {
        $nome = trim($nome);
        if ($fichaId <= 0 || $nome === '') {
            return null;
        }
        $linhaId = $this->model->criarLinha([
            'ficha_id' => $fichaId,
            'materia_id' => ($materiaId !== null && $materiaId > 0) ? $materiaId : null,
            'componente_nome' => $nome,
            'carga_horaria' => null,
            'ordem' => $ordem,
        ]);
        if ($linhaId <= 0) {
            return null;
        }
        foreach ([1, 2, 3, 4, 0] as $periodo) {
            $this->model->criarCelula([
                'linha_id' => $linhaId,
                'periodo_numero' => $periodo,
                'origem' => 'vazia',
                'status' => 'aberta',
            ]);
        }

        return $this->model->findLinha($linhaId);
    }

    /**
     * @param list<array<string,mixed>> $linhas
     */
    private function linhaEstaNaLista(array $linhas, int $linhaId): bool
    {
        if ($linhaId <= 0) {
            return false;
        }
        foreach ($linhas as $ln) {
            if (is_array($ln) && (int) ($ln['id'] ?? 0) === $linhaId) {
                return true;
            }
        }

        return false;
    }

    /**
     * Uma linha por matéria do modelo de boletim (ou da matriz, se não houver modelo).
     *
     * @param array<string,mixed> $ficha
     * @param list<array<string,mixed>> $linhas
     * @param array<int, true> $idsOcultos
     * @return list<array<string,mixed>>
     */
    private function linhasUnicasDoQuadro(array $ficha, array $linhas, array $idsOcultos): array
    {
        $idsPermitidos = $this->materiaIdsDoModeloDaFicha($ficha);
        $labelsGrupo = [];
        foreach ($this->gruposLinhaDoAluno((int) ($ficha['aluno_id'] ?? 0), (int) ($ficha['ano_letivo'] ?? 0)) as $g) {
            $label = mb_strtolower(trim((string) ($g['label'] ?? '')));
            if ($label !== '') {
                $labelsGrupo[$label] = true;
            }
        }
        $porMateria = [];
        $semMateria = [];
        foreach ($linhas as $l) {
            if (!is_array($l)) {
                continue;
            }
            $mid = (int) ($l['materia_id'] ?? 0);
            if ($mid > 0 && isset($idsOcultos[$mid])) {
                continue;
            }
            if ($mid > 0 && $idsPermitidos !== [] && !isset($idsPermitidos[$mid])) {
                $nomeOficial = mb_strtolower(trim((string) ($l['componente_nome'] ?? '')));
                $ehLinhaOficial = $nomeOficial !== '' && isset($labelsGrupo[$nomeOficial]);
                if (!$ehLinhaOficial) {
                    foreach ($this->filhosDaMateria($mid) as $fid) {
                        if (isset($idsPermitidos[$fid])) {
                            $ehLinhaOficial = true;
                            break;
                        }
                    }
                }
                if (!$ehLinhaOficial) {
                    continue;
                }
            }
            if ($mid > 0) {
                $prev = $porMateria[$mid] ?? null;
                if ($prev === null || (int) ($l['id'] ?? 0) > (int) ($prev['id'] ?? 0)) {
                    $porMateria[$mid] = $l;
                }
                continue;
            }
            $nomeLinha = mb_strtolower(trim((string) ($l['componente_nome'] ?? '')));
            if ($idsPermitidos !== [] && ($nomeLinha === '' || !isset($labelsGrupo[$nomeLinha]))) {
                continue;
            }
            $semMateria[] = $l;
        }
        $nomesUsados = [];
        foreach ($porMateria as $l) {
            $n = mb_strtolower(trim((string) ($l['componente_nome'] ?? '')));
            if ($n !== '') {
                $nomesUsados[$n] = true;
            }
        }
        $out = array_values($porMateria);
        foreach ($semMateria as $l) {
            $n = mb_strtolower(trim((string) ($l['componente_nome'] ?? '')));
            if ($n !== '' && isset($nomesUsados[$n])) {
                continue;
            }
            $out[] = $l;
            if ($n !== '') {
                $nomesUsados[$n] = true;
            }
        }
        usort($out, static function ($a, $b) {
            $cmp = strcmp(
                self::chaveOrdemAlfabetica((string) ($a['componente_nome'] ?? '')),
                self::chaveOrdemAlfabetica((string) ($b['componente_nome'] ?? ''))
            );
            if ($cmp !== 0) {
                return $cmp;
            }

            return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
        });

        return $out;
    }

    private static function chaveOrdemAlfabetica(string $nome): string
    {
        $nome = mb_strtolower(trim($nome));

        return strtr($nome, [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a',
            'é' => 'e', 'ê' => 'e',
            'í' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u',
            'ç' => 'c',
        ]);
    }

    /**
     * @param array<string,mixed> $ficha
     * @return array<int, true>
     */
    private function materiaIdsDoModeloDaFicha(array $ficha): array
    {
        $modelo = $this->modeloOficialDaFicha($ficha);
        if (is_array($modelo)) {
            $ids = [];
            foreach ($this->boletimCadastro()->componentesParaFicha($modelo) as $c) {
                $id = (int) ($c['materia_id'] ?? 0);
                if ($id > 0) {
                    $ids[$id] = true;
                }
            }
            if ($ids !== []) {
                return $ids;
            }
        }

        return $this->materiaIdsMatrizDaTurma((int) ($ficha['turma_id'] ?? 0));
    }

    /**
     * @return array<int, true>
     */
    private function materiaIdsMatrizDaTurma(int $turmaId): array
    {
        if ($turmaId <= 0) {
            return [];
        }
        $ids = [];
        foreach ($this->model->componentesDaTurma($turmaId) as $c) {
            $id = (int) ($c['materia_id'] ?? 0);
            if ($id > 0) {
                $ids[$id] = true;
            }
        }

        return $ids;
    }

    /**
     * @param array<string,mixed> $ficha
     * @param array<string,mixed>|null $layout
     */
    private function escalaDaFicha(array $ficha, ?array $layout = null): string
    {
        if ($layout === null) {
            $layout = $this->layoutExibicaoDaFicha($ficha);
        }
        $escala = is_array($layout) ? trim((string) ($layout['escala'] ?? '')) : '';
        if ($escala === '') {
            $regra = $this->regraAcademicaDaFicha($ficha);
            $escala = is_array($regra) ? trim((string) ($regra['escala'] ?? '')) : '';
        }
        if (!isset(RegraAcademica::ESCALAS[$escala])) {
            $escala = '10';
        }

        return $escala;
    }

    /**
     * Layout de colunas só vale se houver modelo de boletim ativo no cadastro.
     * Modelo excluído não pode aparecer no detalhe do aluno via layout órfão.
     *
     * @param array<string,mixed> $ficha
     * @return array<string,mixed>|null
     */
    private function layoutExibicaoDaFicha(array $ficha): ?array
    {
        // Decisão 33: o boletim ligado à turma e ao ano da ficha, nunca pelo nome do cadastro.
        try {
            $turmaId = (int) ($ficha['turma_id'] ?? 0);
            $turma = $turmaId > 0 ? $this->model->turmaPorId($turmaId) : null;
            $serieId = (int) (is_array($turma) ? ($turma['serie_id'] ?? 0) : 0);

            return (new \App\Modulos\EventosAvaliativos\Models\BoletimLayout())->exibicaoOficial(
                (int) ($ficha['ano_letivo'] ?? 0),
                $turmaId,
                $serieId
            );
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function boletimCadastro(): BoletimCadastroService
    {
        if ($this->boletimCadastro === null) {
            $this->boletimCadastro = new BoletimCadastroService();
        }

        return $this->boletimCadastro;
    }

    /**
     * @param array<string,mixed> $ficha
     * @return array<string,mixed>|null
     */
    private function modeloOficialDaFicha(array $ficha): ?array
    {
        $turmaId = (int) ($ficha['turma_id'] ?? 0);
        $ano = (int) ($ficha['ano_letivo'] ?? 0);
        $alunoId = (int) ($ficha['aluno_id'] ?? 0);
        $preferido = $alunoId > 0 ? $this->boletimIdDicaDoAluno($alunoId, $ano) : 0;
        $cursoTipo = $this->cursoTipoDaTurma($turmaId);
        $finalidadePref = $cursoTipo === 'extra' ? 'complementar' : 'oficial';
        $chave = $turmaId . ':' . $ano . ':' . $preferido . ':' . $finalidadePref;
        if (array_key_exists($chave, $this->modeloBoletimCache)) {
            return $this->modeloBoletimCache[$chave];
        }
        $turma = $this->turmaPorIdCache($turmaId);
        $serieId = (int) ($turma['serie_id'] ?? 0);
        $cadastro = $this->boletimCadastro();
        $modelo = $cadastro->encontrarModeloParaTurma(
            $turmaId,
            $serieId,
            $ano,
            $finalidadePref,
            $preferido > 0 ? $preferido : null
        );
        if ($modelo === null && $finalidadePref === 'complementar') {
            $modelo = $cadastro->encontrarModeloParaTurma(
                $turmaId,
                $serieId,
                $ano,
                'oficial',
                $preferido > 0 ? $preferido : null
            );
        }
        $this->modeloBoletimCache[$chave] = $modelo;

        return $this->modeloBoletimCache[$chave];
    }

    private function cursoTipoDaTurma(int $turmaId): string
    {
        if ($turmaId <= 0) {
            return 'regular';
        }
        try {
            $row = $this->db->fetch(
                "SELECT COALESCE(c.tipo, 'regular') AS curso_tipo
                 FROM turmas t
                 LEFT JOIN curso c ON c.id = t.curso_novo_id
                 WHERE t.id = :id
                 LIMIT 1",
                ['id' => $turmaId]
            );
            $tipo = strtolower(trim((string) (is_array($row) ? ($row['curso_tipo'] ?? 'regular') : 'regular')));

            return $tipo === 'extra' ? 'extra' : 'regular';
        } catch (\Throwable $e) {
            return 'regular';
        }
    }

    private function fichaItinerarioHumanidades(array $ficha): bool
    {
        if ($this->cursoTipoDaTurma((int) ($ficha['turma_id'] ?? 0)) !== 'extra') {
            return false;
        }
        $turma = $this->turmaPorIdCache((int) ($ficha['turma_id'] ?? 0));
        $nome = mb_strtolower(trim((string) (is_array($turma) ? ($turma['nome'] ?? '') : '')), 'UTF-8');
        $nome = strtr($nome, [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a',
            'é' => 'e', 'ê' => 'e', 'í' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
        ]);

        return str_contains($nome, 'humanidade');
    }

    private function componenteEhLinguaPortuguesa(string $nome): bool
    {
        $nome = mb_strtolower(trim($nome), 'UTF-8');
        $nome = strtr($nome, [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a',
            'é' => 'e', 'ê' => 'e', 'í' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
        ]);
        $nome = trim((string) (preg_replace('/[^a-z0-9]+/', ' ', $nome) ?? $nome));

        return $nome === 'portugues' || str_contains($nome, 'lingua portuguesa');
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function componentesLayoutDaTurma(int $turmaId, int $anoLetivo): array
    {
        $chaveLayout = $turmaId . ':' . $anoLetivo;
        if (array_key_exists($chaveLayout, $this->componentesLayoutCache)) {
            return $this->componentesLayoutCache[$chaveLayout];
        }
        $turmaLayout = $this->turmaPorIdCache($turmaId);
        $serieLayout = (int) (is_array($turmaLayout) ? ($turmaLayout['serie_id'] ?? 0) : 0);
        $doLayout = (new \App\Modulos\EventosAvaliativos\Models\BoletimLayout())->componentesOficial($anoLetivo, $turmaId, $serieLayout);
        $this->componentesLayoutCache[$chaveLayout] = $doLayout;

        return $doLayout;
    }

    /**
     * @return list<array{materia_id:int,componente_nome:string,ordem?:int}>
     */
    private function componentesParaNovaFicha(int $turmaId, int $anoLetivo, int $alunoId = 0): array
    {
        $turma = $this->turmaPorIdCache($turmaId);
        $serieId = (int) (is_array($turma) ? ($turma['serie_id'] ?? 0) : 0);
        $preferido = $alunoId > 0 ? $this->boletimIdDicaDoAluno($alunoId, $anoLetivo) : 0;
        $finalidadePref = $this->cursoTipoDaTurma($turmaId) === 'extra' ? 'complementar' : 'oficial';
        $cadastro = $this->boletimCadastro();
        $modelo = $cadastro->encontrarModeloParaTurma(
            $turmaId,
            $serieId,
            $anoLetivo,
            $finalidadePref,
            $preferido > 0 ? $preferido : null
        );
        if ($modelo === null && $finalidadePref === 'complementar') {
            $modelo = $cadastro->encontrarModeloParaTurma(
                $turmaId,
                $serieId,
                $anoLetivo,
                'oficial',
                $preferido > 0 ? $preferido : null
            );
        }
        if (is_array($modelo)) {
            $comps = $cadastro->componentesParaFicha($modelo);
            if ($comps !== []) {
                return $comps;
            }
        }

        // Sem modelo ativo no cadastro, não usa layout órfão (modelo excluído).
        return $this->model->componentesDaTurma($turmaId);
    }

    /**
     * Garante na ficha as matérias do modelo oficial (não apaga linhas extras).
     *
     * @param array<string,mixed> $ficha
     */
    private function alinharFichaAoModelo(array $ficha): void
    {
        $fichaId = (int) ($ficha['id'] ?? 0);
        if ($fichaId <= 0 || ($ficha['status'] ?? '') === 'homologada') {
            return;
        }
        $modelo = $this->modeloOficialDaFicha($ficha);
        if (!is_array($modelo)) {
            return;
        }
        $comps = $this->boletimCadastro()->componentesParaFicha($modelo);
        if ($comps === []) {
            return;
        }
        $linhas = $this->model->listarLinhas($fichaId);
        $jaTem = [];
        foreach ($linhas as $ln) {
            $mid = (int) ($ln['materia_id'] ?? 0);
            if ($mid > 0) {
                $jaTem[$mid] = true;
            }
        }
        foreach ($comps as $comp) {
            $mid = $this->materiaOficialId((int) ($comp['materia_id'] ?? 0));
            if ($mid <= 0 || isset($jaTem[$mid])) {
                continue;
            }
            $nome = $this->nomeDaMateria($mid);
            if ($nome === '') {
                $nome = (string) ($comp['componente_nome'] ?? 'Componente');
            }
            $nova = $this->criarLinhaFichaCompleta(
                $fichaId,
                $mid,
                $nome,
                (int) ($comp['ordem'] ?? 0)
            );
            if ($nova) {
                $jaTem[$mid] = true;
            }
        }
    }

    private function boletimIdDicaDoAluno(int $alunoId, int $anoLetivo): int
    {
        if ($alunoId <= 0) {
            return 0;
        }
        $preload = $alunoId . ':' . $anoLetivo;
        if (array_key_exists($preload, $this->boletimDicaPreload)) {
            return $this->boletimDicaPreload[$preload];
        }
        $notas = 0;
        $qualquer = 0;
        foreach ($this->model->listarResultadosGeradosOficiais($alunoId) as $row) {
            $bid = (int) ($row['boletim_id'] ?? 0);
            if ($bid <= 0 || !$this->eventoPertenceAoAno($row, $anoLetivo)) {
                continue;
            }
            if ($qualquer <= 0) {
                $qualquer = $bid;
            }
            if ((string) ($row['exibir_em'] ?? '') === 'notas') {
                $notas = $bid;
                break;
            }
        }

        return $notas > 0 ? $notas : $qualquer;
    }

    /**
     * @param array<string,mixed> $row
     */
    private function resultadoPertenceAoModelo(
        array $row,
        int $boletimId,
        int $boletimOficialTurmaId = 0,
        string $finalidade = 'oficial'
    ): bool {
        if ($boletimId <= 0) {
            // Sem modelo na ficha: oficial ainda aceita legado; complementar precisa do id.
            return $finalidade !== 'complementar';
        }
        $rowBoletim = (int) ($row['boletim_id'] ?? 0);
        if ($rowBoletim === $boletimId) {
            return true;
        }
        // Complementar já veio filtrado por finalidade no SQL.
        // Legado pré-cadastro de boletins (boletim_id NULL) entra na ficha do modelo atual.
        if ($finalidade === 'complementar') {
            return $rowBoletim <= 0;
        }
        if ($rowBoletim <= 0) {
            return true;
        }
        // Boletim já gerado do modelo oficial da turma, quando a dica da ficha veio do evento de notas.
        return strtolower(trim((string) ($row['exibir_em'] ?? ''))) === 'boletim'
            && $boletimOficialTurmaId > 0
            && $rowBoletim === $boletimOficialTurmaId;
    }

    /**
     * Finalidade dos resultados a sincronizar: a do modelo da ficha.
     * Turma extra sem modelo cadastrado ainda assume complementar.
     *
     * @param array<string,mixed>|null $modelo
     * @return 'oficial'|'complementar'
     */
    private function finalidadeResultadosDaFicha(?array $modelo, int $turmaId): string
    {
        if (is_array($modelo) && $modelo !== []) {
            return (($modelo['finalidade'] ?? '') === 'complementar') ? 'complementar' : 'oficial';
        }

        return $this->cursoTipoDaTurma($turmaId) === 'extra' ? 'complementar' : 'oficial';
    }

    /**
     * Copia notas geradas para a ficha se ela ainda estiver sem notas (oficial ou itinerário/extra).
     *
     * @param array<string,mixed> $usuario
     * @return array{success:bool,atualizadas?:int,error?:string}
     */
    public function sincronizarFichaSeVazia(int $alunoId, int $fichaId, array $usuario = []): array
    {
        if ($alunoId <= 0 || $fichaId <= 0 || !$this->model->schemaPronto()) {
            return ['success' => false, 'error' => 'Ficha inválida.'];
        }
        $ficha = $this->model->findFicha($fichaId);
        if (!$ficha || (int) ($ficha['aluno_id'] ?? 0) !== $alunoId) {
            return ['success' => false, 'error' => 'Ficha não encontrada para este aluno.'];
        }
        if (($ficha['status'] ?? '') === 'homologada') {
            return ['success' => true, 'atualizadas' => 0];
        }
        if (!$this->fichaSemNotas($fichaId) && !$this->fichaSemFaltasNasNotas($fichaId)) {
            return ['success' => true, 'atualizadas' => 0];
        }

        return $this->sincronizarDeEventosGerados(
            $alunoId,
            $usuario,
            null,
            null,
            $fichaId,
            false,
            false
        );
    }

    /**
     * Cria ficha (e sincroniza se vazia) para cada matrícula ativa — regular e itinerário/extra.
     */
    public function garantirFichasMatriculasAtivas(int $alunoId, array $usuario = []): void
    {
        if ($alunoId <= 0 || !$this->model->schemaPronto()) {
            return;
        }
        if (!class_exists(\App\Dominio\Pessoas\Services\AlunoTurmaResolver::class)) {
            return;
        }
        $resolver = new \App\Dominio\Pessoas\Services\AlunoTurmaResolver();
        foreach ($resolver->listarMatriculasAtivas($alunoId) as $mat) {
            if (!is_array($mat)) {
                continue;
            }
            $turmaId = (int) ($mat['turma_id'] ?? 0);
            $ano = (int) ($mat['ano_letivo_ano'] ?? 0);
            if ($turmaId <= 0 || $ano <= 0) {
                continue;
            }
            $ok = $this->garantirFicha(
                $alunoId,
                $turmaId,
                $ano,
                isset($usuario['id']) ? (int) $usuario['id'] : null
            );
            $fichaId = (int) ($ok['id'] ?? 0);
            if ($fichaId <= 0 || empty($ok['success'])) {
                continue;
            }
            try {
                $this->sincronizarFichaSeVazia($alunoId, $fichaId, $usuario);
            } catch (\Throwable $e) {
                error_log(
                    'Vida escolar sync ficha #' . $fichaId
                    . ' (matrícula ativa aluno #' . $alunoId . '): ' . $e->getMessage()
                );
            }
        }
    }

    /**
     * @param array<string,mixed> $ficha
     */
    private function idBoletimOficialDaTurma(array $ficha): int
    {
        $turmaId = (int) ($ficha['turma_id'] ?? 0);
        $ano = (int) ($ficha['ano_letivo'] ?? 0);
        $chave = $turmaId . ':' . $ano;
        if (array_key_exists($chave, $this->boletimOficialTurmaCache)) {
            return $this->boletimOficialTurmaCache[$chave];
        }
        $turma = $this->turmaPorIdCache($turmaId);
        $serieId = (int) ($turma['serie_id'] ?? 0);
        $modelo = $this->boletimCadastro()->encontrarOficialParaTurma($turmaId, $serieId, $ano, null);
        $this->boletimOficialTurmaCache[$chave] = (int) ((is_array($modelo) ? ($modelo['id'] ?? 0) : 0));

        return $this->boletimOficialTurmaCache[$chave];
    }

    /**
     * Cobertura de bimestres gerados: por materia_id e por nome (group_line,
     * ex.: Língua Portuguesa com materia_id nulo no resultado).
     * Itinerário/extra usa finalidade complementar — mapa só-oficial apagava as notas.
     *
     * @param 'oficial'|'complementar' $finalidade
     * @return array{materias: array<int, array<int, true>>, nomes: array<string, array<int, true>>}
     */
    private function mapaCoberturaBimestresGerados(
        int $alunoId,
        int $anoLetivo,
        int $boletimId = 0,
        int $boletimOficialTurmaId = 0,
        string $finalidade = 'oficial'
    ): array {
        $materias = [];
        $nomes = [];
        if ($alunoId <= 0 || $anoLetivo <= 0) {
            return ['materias' => $materias, 'nomes' => $nomes];
        }
        $finalidade = $finalidade === 'complementar' ? 'complementar' : 'oficial';
        $grupos = $this->gruposLinhaDoAluno($alunoId, $anoLetivo);
        foreach ($this->model->listarResultadosGeradosPorFinalidade($alunoId, $finalidade) as $row) {
            if (!$this->eventoPertenceAoAno($row, $anoLetivo)) {
                continue;
            }
            if (!$this->resultadoPertenceAoModelo($row, $boletimId, $boletimOficialTurmaId, $finalidade)) {
                continue;
            }
            $bimsLinha = [];
            foreach (array_keys($this->periodosDaLinhaGerada($row)) as $bim) {
                $bim = (int) $bim;
                if ($bim >= 1 && $bim <= 4) {
                    $bimsLinha[] = $bim;
                }
            }
            if ($bimsLinha === []) {
                continue;
            }
            $mid = (int) ($row['materia_id'] ?? 0);
            $nomeKey = mb_strtolower(trim((string) ($row['materia_nome'] ?? '')));
            $idsCobertos = [];
            if ($mid > 0) {
                $idsCobertos[$mid] = true;
            }
            if ($nomeKey !== '') {
                foreach ($bimsLinha as $bim) {
                    $nomes[$nomeKey][$bim] = true;
                }
                foreach ($grupos as $g) {
                    $label = mb_strtolower(trim((string) ($g['label'] ?? '')));
                    if ($label === '' || $label !== $nomeKey) {
                        continue;
                    }
                    foreach ((array) ($g['materias_ids'] ?? []) as $fid) {
                        $fid = (int) $fid;
                        if ($fid <= 0) {
                            continue;
                        }
                        $idsCobertos[$fid] = true;
                        $pai = $this->paiIdDaMateria($fid);
                        if ($pai > 0) {
                            $idsCobertos[$pai] = true;
                        }
                    }
                }
            }
            foreach (array_keys($idsCobertos) as $idCoberto) {
                foreach ($bimsLinha as $bim) {
                    $materias[(int) $idCoberto][$bim] = true;
                }
            }
        }

        return ['materias' => $materias, 'nomes' => $nomes];
    }

    /**
     * Esconde nota de demonstração (linha antiga / bimestre sem evento gerado).
     *
     * @param array<int, array<string,mixed>> $celulas
     * @param array{materias: array<int, array<int, true>>, nomes: array<string, array<int, true>>} $cobertura
     * @return array<int, array<string,mixed>>
     */
    private function celulasQuadroVisiveis(
        array $celulas,
        int $materiaId,
        array $cobertura,
        bool $linhaOrfa,
        string $componenteNome = ''
    ): array {
        $bimsGerados = $cobertura['materias'] ?? [];
        $bimsPorNome = $cobertura['nomes'] ?? [];
        $nomeKey = mb_strtolower(trim($componenteNome));
        $alterou = false;
        foreach ($celulas as $periodo => $c) {
            if (!is_array($c)) {
                continue;
            }
            $p = (int) $periodo;
            if ($p === 0) {
                continue;
            }
            $origem = (string) ($c['origem'] ?? '');
            if ($origem === 'externa') {
                continue;
            }
            $temEventoBim = ($materiaId > 0 && isset($bimsGerados[$materiaId][$p]))
                || ($nomeKey !== '' && isset($bimsPorNome[$nomeKey][$p]));
            if ($temEventoBim) {
                continue;
            }
            $status = (string) ($c['status'] ?? '');
            $aberta = in_array($status, ['aberta', 'reaberta'], true);
            // Célula aberta ou reaberta mostra o que foi lançado. Só esconde sobra de demonstração já fechada.
            $apagarDemo = $origem === 'calculada' && !$aberta && $linhaOrfa;
            if (!$apagarDemo) {
                continue;
            }
            $alterou = true;
            $celulas[$periodo]['nota'] = null;
            $celulas[$periodo]['conceito'] = null;
            if ($linhaOrfa || $origem === 'calculada') {
                $celulas[$periodo]['faltas'] = null;
            }
            if ($celulas[$periodo]['nota'] === null && ($celulas[$periodo]['faltas'] ?? null) === null) {
                $celulas[$periodo]['origem'] = 'vazia';
            }
        }

        if ($alterou) {
            return $this->finalQuadroAPartirDosBims($celulas);
        }

        return $celulas;
    }

    /**
     * @param array<int, array<string,mixed>> $celulas
     * @return array<int, array<string,mixed>>
     */
    private function finalQuadroAPartirDosBims(array $celulas): array
    {
        if (!isset($celulas[0]) || !is_array($celulas[0])) {
            return $celulas;
        }
        $notas = [];
        $faltas = 0;
        $temFaltas = false;
        foreach ([1, 2, 3, 4] as $p) {
            $c = $celulas[$p] ?? null;
            if (!is_array($c)) {
                continue;
            }
            if (is_numeric($c['nota'] ?? null)) {
                $notas[] = (float) $c['nota'];
            }
            if (($c['faltas'] ?? null) !== null && $c['faltas'] !== '') {
                $faltas += (int) $c['faltas'];
                $temFaltas = true;
            }
        }
        if ($notas === []) {
            $celulas[0]['nota'] = null;
            $celulas[0]['origem'] = 'vazia';
        } else {
            $celulas[0]['nota'] = array_sum($notas) / count($notas);
            $celulas[0]['origem'] = 'calculada';
        }
        $celulas[0]['faltas'] = $temFaltas ? $faltas : null;

        return $celulas;
    }

    /**
     * @param array<int, array<string,mixed>> $porId
     * @param array<string, array<string,mixed>> $porNome
     * @param list<array<string,mixed>> $linhasExistentes
     * @return array<string,mixed>|null
     */
    private function encontrarLinhaFicha(
        int $materiaId,
        string $nomeKey,
        array $porId,
        array $porNome,
        array $linhasExistentes
    ): ?array {
        $escolhida = null;
        if ($materiaId > 0) {
            foreach ($linhasExistentes as $ln) {
                if (!is_array($ln) || (int) ($ln['materia_id'] ?? 0) !== $materiaId) {
                    continue;
                }
                if ($escolhida === null || (int) ($ln['id'] ?? 0) > (int) ($escolhida['id'] ?? 0)) {
                    $escolhida = $ln;
                }
            }
            if ($escolhida) {
                return $escolhida;
            }
            if (isset($porId[$materiaId])) {
                return $porId[$materiaId];
            }

            return null;
        }
        if ($nomeKey !== '' && isset($porNome[$nomeKey])) {
            return $porNome[$nomeKey];
        }

        return null;
    }

    /**
     * @param list<array<string,mixed>> $linhasExistentes
     */
    private function podeCriarLinhaComponente(int $fichaId, int $materiaId, array $linhasExistentes): bool
    {
        if ($materiaId > 0 && $this->paiIdDaMateria($materiaId) > 0) {
            return false;
        }
        foreach ($linhasExistentes as $ln) {
            if (!is_array($ln)) {
                continue;
            }
            if ($materiaId > 0 && (int) ($ln['materia_id'] ?? 0) === $materiaId) {
                return false;
            }
        }
        $ficha = $this->model->findFicha($fichaId);
        if (!is_array($ficha)) {
            return $materiaId > 0;
        }
        $idsPermitidos = $this->materiaIdsDoModeloDaFicha($ficha);
        if ($idsPermitidos === []) {
            return $materiaId > 0;
        }
        if ($materiaId <= 0) {
            return false;
        }

        return isset($idsPermitidos[$materiaId]);
    }

    /**
     * Desdobramentos (Gramática, Leitura, Literatura) não entram no boletim.
     * A linha oficial é o pai ou o grupo (Língua Portuguesa). Some quando essa
     * linha já tem o resultado final; se ela ainda está vazia, o filho com nota
     * permanece até a sincronização gravar a linha oficial.
     *
     * @param list<array<string,mixed>> $linhas
     * @param array<int, array<int, array<string,mixed>>> $porLinha
     * @return array<int, true>
     */
    private function materiaIdsOcultosPorAgrupamento(
        int $alunoId,
        int $anoLetivo,
        array $linhas,
        array $porLinha
    ): array {
        if ($alunoId <= 0 || $anoLetivo <= 0) {
            return [];
        }
        $grupos = $this->gruposLinhaDoAluno($alunoId, $anoLetivo);
        $nomesNaFicha = [];
        foreach ($linhas as $l) {
            if (!is_array($l)) {
                continue;
            }
            $n = mb_strtolower(trim((string) ($l['componente_nome'] ?? '')));
            if ($n !== '') {
                $nomesNaFicha[$n] = true;
            }
        }
        $ocultar = [];
        foreach ($grupos as $g) {
            $label = mb_strtolower(trim((string) ($g['label'] ?? '')));
            if ($label === '' || !isset($nomesNaFicha[$label])) {
                continue;
            }
            foreach ((array) ($g['materias_ids'] ?? []) as $mid) {
                $mid = (int) $mid;
                if ($mid > 0) {
                    $ocultar[$mid] = true;
                }
            }
        }
        foreach ($linhas as $l) {
            if (!is_array($l)) {
                continue;
            }
            $paiFicha = (int) ($l['materia_id'] ?? 0);
            if ($paiFicha <= 0) {
                continue;
            }
            foreach ($this->filhosDaMateria($paiFicha) as $fid) {
                $ocultar[$fid] = true;
            }
        }
        if ($ocultar === []) {
            return [];
        }
        $out = [];
        foreach ($linhas as $l) {
            if (!is_array($l)) {
                continue;
            }
            $mid = (int) ($l['materia_id'] ?? 0);
            if ($mid <= 0 || !isset($ocultar[$mid])) {
                continue;
            }
            $lid = (int) ($l['id'] ?? 0);
            if ($this->celulasLinhaTemValor($porLinha[$lid] ?? [])
                && !$this->linhaOficialDoFilhoTemValor($mid, $linhas, $porLinha, $alunoId, $anoLetivo)
            ) {
                continue;
            }
            $out[$mid] = true;
        }

        return $out;
    }

    /**
     * @param list<array<string,mixed>> $linhas
     * @param array<int, array<int, array<string,mixed>>> $porLinha
     */
    private function linhaOficialDoFilhoTemValor(
        int $filhoId,
        array $linhas,
        array $porLinha,
        int $alunoId,
        int $anoLetivo
    ): bool {
        $pai = $this->paiIdDaMateria($filhoId);
        $labels = [];
        if ($pai > 0) {
            $nomePai = mb_strtolower($this->nomeDaMateria($pai));
            if ($nomePai !== '') {
                $labels[$nomePai] = true;
            }
        }
        foreach ($this->gruposLinhaDoAluno($alunoId, $anoLetivo) as $g) {
            $ids = array_map('intval', (array) ($g['materias_ids'] ?? []));
            if (!in_array($filhoId, $ids, true)) {
                continue;
            }
            $label = mb_strtolower(trim((string) ($g['label'] ?? '')));
            if ($label !== '') {
                $labels[$label] = true;
            }
        }
        foreach ($linhas as $l) {
            if (!is_array($l)) {
                continue;
            }
            $mid = (int) ($l['materia_id'] ?? 0);
            $nome = mb_strtolower(trim((string) ($l['componente_nome'] ?? '')));
            $bate = ($pai > 0 && $mid === $pai) || ($nome !== '' && isset($labels[$nome]));
            if (!$bate) {
                continue;
            }
            if ($this->celulasLinhaTemValor($porLinha[(int) ($l['id'] ?? 0)] ?? [])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{label:string,materias_ids:list<int>}>
     */
    private function gruposLinhaDoAluno(int $alunoId, int $anoLetivo): array
    {
        $cacheKey = $alunoId . ':' . $anoLetivo;
        if (isset($this->gruposLinhaCache[$cacheKey])) {
            return $this->gruposLinhaCache[$cacheKey];
        }
        $this->gruposLinhaCache[$cacheKey] = $this->montarGruposLinha(
            $this->model->listarConfigJsonGruposLinhaDoAluno($alunoId, $anoLetivo)
        );

        return $this->gruposLinhaCache[$cacheKey];
    }

    /**
     * @param list<string> $configs
     * @return list<array{label:string,materias_ids:list<int>}>
     */
    private function montarGruposLinha(array $configs): array
    {
        $out = [];
        $vistos = [];
        foreach ($configs as $raw) {
            $grp = $this->parseGroupLineConfigJson((string) $raw);
            if ($grp === null) {
                continue;
            }
            $chave = mb_strtolower($grp['label']) . ':' . implode(',', $grp['materias_ids']);
            if (isset($vistos[$chave])) {
                continue;
            }
            $vistos[$chave] = true;
            $out[] = $grp;
        }

        return $out;
    }

    /**
     * @param list<int> $alunoIds
     */
    private function aquecerDicasBoletim(array $alunoIds, int $anoLetivo): void
    {
        $pendentes = [];
        foreach ($alunoIds as $alunoId) {
            $alunoId = (int) $alunoId;
            if ($alunoId > 0 && !array_key_exists($alunoId . ':' . $anoLetivo, $this->boletimDicaPreload)) {
                $pendentes[] = $alunoId;
            }
        }
        if ($pendentes === []) {
            return;
        }
        $porAluno = [];
        foreach ($this->model->listarDicasBoletimPorAlunos($pendentes) as $row) {
            $porAluno[(int) ($row['aluno_id'] ?? 0)][] = $row;
        }
        foreach ($pendentes as $alunoId) {
            $notas = 0;
            $qualquer = 0;
            foreach ($porAluno[$alunoId] ?? [] as $row) {
                $bid = (int) ($row['boletim_id'] ?? 0);
                if ($bid <= 0 || !$this->eventoPertenceAoAno($row, $anoLetivo)) {
                    continue;
                }
                if ($qualquer <= 0) {
                    $qualquer = $bid;
                }
                if ((string) ($row['exibir_em'] ?? '') === 'notas') {
                    $notas = $bid;
                    break;
                }
            }
            $this->boletimDicaPreload[$alunoId . ':' . $anoLetivo] = $notas > 0 ? $notas : $qualquer;
        }
    }

    /**
     * @param list<int> $alunoIds
     */
    private function aquecerGruposLinha(array $alunoIds, int $anoLetivo): void
    {
        $pendentes = [];
        foreach ($alunoIds as $alunoId) {
            $alunoId = (int) $alunoId;
            if ($alunoId > 0 && !isset($this->gruposLinhaCache[$alunoId . ':' . $anoLetivo])) {
                $pendentes[] = $alunoId;
            }
        }
        if ($pendentes === []) {
            return;
        }
        $porAluno = $this->model->listarConfigJsonGruposLinhaPorAlunos($pendentes, $anoLetivo);
        foreach ($pendentes as $alunoId) {
            $this->gruposLinhaCache[$alunoId . ':' . $anoLetivo] = $this->montarGruposLinha($porAluno[$alunoId] ?? []);
        }
    }

    /**
     * @return array<string,mixed>|null
     */
    private function turmaPorIdCache(int $turmaId): ?array
    {
        if ($turmaId <= 0) {
            return null;
        }
        if (!array_key_exists($turmaId, $this->turmaCache)) {
            $this->turmaCache[$turmaId] = $this->model->turmaPorId($turmaId);
        }

        return $this->turmaCache[$turmaId];
    }

    /**
     * @return array{label:string,materias_ids:list<int>}|null
     */
    /**
     * Linhas do formulário "Chegou no meio do ano": os componentes da matriz da turma, com a
     * matéria-mãe logo antes das partes dela (Item 0-C, 10/12/2026). A escola lança onde o
     * documento de origem tem nota: na mãe, nas partes ou nas duas.
     *
     * @return list<array{id:int,nome:string,pai:int,mae:bool}>
     */
    public function componentesDoFormularioDeOrigem(int $turmaId): array
    {
        $linhas = $this->model->componentesDaMatrizComPartes($turmaId);
        $nomes = [];
        $pais = [];
        foreach ($linhas as $c) {
            $mid = (int) ($c['materia_id'] ?? 0);
            $pai = (int) ($c['pai_id'] ?? 0) ?: $this->paiIdDaMateria($mid);
            if ($mid <= 0 || $pai <= 0) {
                continue;
            }
            $pais[$mid] = $pai;
            $nomePai = trim((string) ($c['pai_nome'] ?? ''));
            $nomes[$pai] ??= $nomePai !== '' ? $nomePai : $this->nomeDaMateria($pai);
        }

        return self::linhasComMaes($linhas, $pais, $nomes);
    }

    /**
     * @param list<array<string,mixed>> $componentesTurma
     * @param array<int,int> $paiPorFilho
     * @param array<int,string> $nomes
     * @return list<array{id:int,nome:string,pai:int,mae:bool}>
     */
    public static function linhasComMaes(array $componentesTurma, array $paiPorFilho, array $nomes): array
    {
        $naTurma = [];
        foreach ($componentesTurma as $c) {
            $naTurma[(int) ($c['materia_id'] ?? 0)] = true;
        }
        $out = [];
        $maesPostas = [];
        foreach ($componentesTurma as $c) {
            $mid = (int) ($c['materia_id'] ?? 0);
            $nome = trim((string) ($c['componente_nome'] ?? ''));
            if ($mid <= 0 && $nome === '') {
                continue;
            }
            $pai = (int) ($paiPorFilho[$mid] ?? 0);
            if ($pai > 0 && !isset($naTurma[$pai]) && !isset($maesPostas[$pai])) {
                $maesPostas[$pai] = true;
                $out[] = ['id' => $pai, 'nome' => (string) ($nomes[$pai] ?? ('Matéria #' . $pai)), 'pai' => 0, 'mae' => true];
            }
            $out[] = ['id' => $mid, 'nome' => $nome !== '' ? $nome : ('Matéria #' . $mid), 'pai' => isset($naTurma[$pai]) ? 0 : $pai, 'mae' => false];
        }

        return $out;
    }

    /**
     * Fórmula da linha de grupo (matéria-mãe) no boletim do aluno: "media" ou "soma".
     * Sem linha de grupo cadastrada para essas partes, vale "media" (decisão do reteste 2).
     *
     * @param list<int> $partesIds
     */
    public function modoDaLinhaDeGrupo(int $alunoId, int $anoLetivo, array $partesIds): string
    {
        $partes = array_flip(array_map('intval', $partesIds));
        foreach ($this->model->listarConfigJsonGruposLinhaDoAluno($alunoId, $anoLetivo) as $raw) {
            $cfg = json_decode((string) $raw, true);
            $grp = is_array($cfg) && is_array($cfg['group_line'] ?? null) ? $cfg['group_line'] : null;
            if ($grp === null || empty($grp['enabled'])) {
                continue;
            }
            foreach ((array) ($grp['materias_ids'] ?? []) as $mid) {
                if (isset($partes[(int) $mid])) {
                    return strtolower(trim((string) ($grp['mode'] ?? $grp['modo_padrao'] ?? 'media'))) === 'soma' ? 'soma' : 'media';
                }
            }
        }

        return 'media';
    }

    private function parseGroupLineConfigJson(string $raw): ?array
    {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }
        $grp = $decoded['group_line'] ?? null;
        if (!is_array($grp) || empty($grp['enabled'])) {
            return null;
        }
        $label = trim((string) ($grp['label'] ?? $grp['nome'] ?? ''));
        if ($label === '') {
            $label = trim((string) ($grp['key'] ?? ''));
        }
        $ids = [];
        foreach ((array) ($grp['materias_ids'] ?? []) as $v) {
            $id = (int) $v;
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        $ids = array_values(array_unique($ids));
        if ($label === '' || $ids === []) {
            return null;
        }

        return ['label' => $label, 'materias_ids' => $ids];
    }

    /**
     * @param array<int, array<string,mixed>> $celulas
     */
    private function celulasLinhaTemValor(array $celulas): bool
    {
        foreach ($celulas as $c) {
            if (!is_array($c)) {
                continue;
            }
            if (($c['nota'] ?? null) !== null && $c['nota'] !== '') {
                return true;
            }
            if (trim((string) ($c['conceito'] ?? '')) !== '') {
                return true;
            }
            if (($c['faltas'] ?? null) !== null && $c['faltas'] !== '') {
                return true;
            }
        }

        return false;
    }

    private function notaEhTraco($v): bool
    {
        return in_array(trim((string) $v), ['-', '—', '–', '−', '--'], true);
    }

    private function notaOuNull($v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_string($v)) {
            $v = str_replace(',', '.', trim($v));
        }
        return is_numeric($v) ? round((float) $v, 2) : null;
    }

    private function dataOuNull($v): ?string
    {
        $v = trim((string) $v);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }
}

if (!class_exists('VidaEscolarService', false) && class_exists(__NAMESPACE__ . '\\VidaEscolarService', false)) {
    class_alias(__NAMESPACE__ . '\\VidaEscolarService', 'VidaEscolarService');
}
