<?php

namespace App\Modulos\ConselhoClasse\Services;


use App\Modulos\ConselhoClasse\Models\ConselhoSessao;
use App\Modulos\Diario\Models\ClassDiary;
use App\Modulos\Fechamento\Services\ResultadoAcademicoService;
use App\Modulos\Fechamento\Services\ResultadoHomologacaoService;
use App\Core\Database;
use App\Modulos\Presenca\Services\FrequencyService;
use App\Core\PeriodoLetivo;
use App\Modulos\Ocorrencias\Models\Ocorrencia;
use App\Modulos\Ocorrencias\Services\OcorrenciaService;
use App\Core\LayoutHelper;
use App\Helpers\StudentPhotoHelper;
use Throwable;

/**
 * EducaTudo - Conselho de Classe
 * Consolida fontes existentes (boletim, diário, frequência, ocorrências).
 * Não duplica nota nem falta. Não aplica regra acadêmica própria além
 * do recorte já gravado em boletim_resultados_gerados.
 */
class ConselhoService
{
    private ConselhoSessao $model;
    private FrequencyService $frequencia;
    private ClassDiary $diario;
    private $db;

    public function __construct(?ConselhoSessao $model = null, ?FrequencyService $frequencia = null, ?ClassDiary $diario = null)
    {
        $this->model = $model ?? new ConselhoSessao();
        $this->frequencia = $frequencia ?? new \App\Modulos\Presenca\Services\FrequenciaOficialService();
        $this->diario = $diario ?? new ClassDiary();
        $this->db = Database::getInstance();
    }

    public function model(): ConselhoSessao
    {
        return $this->model;
    }

    /**
     * @return array{success: bool, id?: int, error?: string}
     */
    public function criar(array $input, int $usuarioId): array
    {
        $turmaId = (int) ($input['turma_id'] ?? 0);
        $anoLetivo = (int) ($input['ano_letivo'] ?? 0);
        $bimestre = (int) ($input['bimestre'] ?? 0);
        if ($turmaId <= 0 || $anoLetivo <= 0 || !PeriodoLetivo::numeroValido($anoLetivo, $bimestre)) {
            return ['success' => false, 'error' => 'Informe turma, ano letivo e período'];
        }
        if (!$this->model->schemaPronto()) {
            return ['success' => false, 'error' => 'Execute a migration do Conselho de Classe antes de usar o módulo.'];
        }

        $turma = $this->model->turmaPorId($turmaId);
        if (!$turma || (int) ($turma['ativo'] ?? 0) !== 1) {
            return ['success' => false, 'error' => 'Turma não encontrada ou inativa'];
        }
        if ((int) ($turma['ano_letivo'] ?? 0) !== $anoLetivo) {
            return ['success' => false, 'error' => 'O ano letivo precisa ser o da turma selecionada'];
        }

        $existente = $this->model->findByTurmaPeriodo($turmaId, $anoLetivo, $bimestre);
        if ($existente) {
            return ['success' => true, 'id' => (int) $existente['id']];
        }

        $dataReuniao = trim((string) ($input['data_reuniao'] ?? ''));
        if ($dataReuniao !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataReuniao)) {
            return ['success' => false, 'error' => 'Data da reunião inválida'];
        }

        $id = $this->model->criar([
            'turma_id' => $turmaId,
            'ano_letivo' => $anoLetivo,
            'bimestre' => $bimestre,
            'data_reuniao' => $dataReuniao !== '' ? $dataReuniao : null,
            'pauta' => trim((string) ($input['pauta'] ?? '')) ?: null,
            'criado_por' => $usuarioId,
        ]);

        $this->sugerirParticipantes($id, $turmaId);

        return ['success' => true, 'id' => $id];
    }

    /**
     * @return array{success: bool, error?: string}
     */
    public function abrir(int $sessaoId, int $usuarioId): array
    {
        $sessao = $this->model->findById($sessaoId);
        if (!$sessao) {
            return ['success' => false, 'error' => 'Conselho não encontrado'];
        }
        $status = (string) $sessao['status'];
        if (!in_array($status, ['em_preparacao', 'reaberto'], true)) {
            return ['success' => false, 'error' => 'Este Conselho não pode ser aberto neste status'];
        }
        $this->model->marcarAberto($sessaoId, $usuarioId);
        return ['success' => true];
    }

    /**
     * @return array{success: bool, error?: string}
     */
    public function finalizar(int $sessaoId, int $usuarioId): array
    {
        $sessao = $this->model->findById($sessaoId);
        if (!$sessao) {
            return ['success' => false, 'error' => 'Conselho não encontrado'];
        }
        $status = (string) $sessao['status'];
        if (!in_array($status, ['em_andamento', 'reaberto'], true)) {
            return ['success' => false, 'error' => 'Finalize apenas um Conselho em andamento ou reaberto'];
        }
        $this->model->marcarFinalizado($sessaoId, $usuarioId);
        return ['success' => true];
    }

    /**
     * @return array{success: bool, error?: string}
     */
    public function reabrir(int $sessaoId, int $usuarioId): array
    {
        $sessao = $this->model->findById($sessaoId);
        if (!$sessao) {
            return ['success' => false, 'error' => 'Conselho não encontrado'];
        }
        if ((string) $sessao['status'] !== 'finalizado') {
            return ['success' => false, 'error' => 'Só é possível reabrir um Conselho finalizado'];
        }
        $this->model->marcarReaberto($sessaoId, $usuarioId);
        return ['success' => true];
    }

    public function podeRegistrar(array $sessao): bool
    {
        return in_array((string) ($sessao['status'] ?? ''), ['em_andamento', 'reaberto'], true);
    }

    /**
     * Painel inicial: turmas do ano/bimestre com status, alunos e pendências.
     *
     * @return list<array<string,mixed>>
     */
    public function painel(int $anoLetivo, int $bimestre, int $turmaId = 0): array
    {
        try {
            $linhas = $this->model->listarPainel($anoLetivo, $bimestre, $turmaId);
        } catch (Throwable $e) {
            error_log('ConselhoService::painel listar: ' . $e->getMessage());
            return [];
        }
        foreach ($linhas as &$linha) {
            $tid = (int) $linha['turma_id'];
            try {
                $pendencias = $this->contarPendencias($tid, $anoLetivo, $bimestre);
            } catch (Throwable $e) {
                error_log('ConselhoService::painel pendencias turma=' . $tid . ': ' . $e->getMessage());
                $pendencias = ['total' => 0, 'diarios' => 0, 'notas' => 0, 'frequencia' => 0];
            }
            $linha['pendencias'] = $pendencias;
            $linha['status_exibicao'] = $linha['sessao_id']
                ? (string) $linha['status']
                : 'nao_iniciado';
        }
        unset($linha);
        return $linhas;
    }

    /**
     * Matriz do Conselho: alunos × componentes, frequência e situação.
     *
     * @return array<string,mixed>
     */
    public function matriz(array $sessao): array
    {
        $turmaId = (int) $sessao['turma_id'];
        $anoLetivo = (int) $sessao['ano_letivo'];
        $bimestre = (int) $sessao['bimestre'];
        $alunos = $this->model->alunosDaTurma($turmaId);
        $notas = $this->notasDoBoletim($turmaId, $anoLetivo, $bimestre);
        $frequencias = $this->frequenciasPorAluno($turmaId, $anoLetivo, $bimestre);
        $deliberacoes = $this->model->deliberacoesVigentes((int) $sessao['id']);
        $componentes = $notas['componentes'];

        $regraConselho = $this->regraDoConselho($turmaId, $anoLetivo, $bimestre, (float) $notas['nota_minima']);
        $linhas = [];
        foreach ($alunos as $aluno) {
            $alunoId = (int) $aluno['id'];
            $aluno = StudentPhotoHelper::enrichStudent($aluno, false);
            $notasAluno = $notas['por_aluno'][$alunoId] ?? [];
            $freq = $frequencias[$alunoId] ?? null;
            $preliminar = $this->resultadoPreliminar(
                $notasAluno,
                $freq,
                $notas['nota_minima'],
                !empty($aluno['transferido']),
                $regraConselho
            );
            $deliberacao = $deliberacoes[$alunoId] ?? null;
            $linhas[] = [
                'aluno' => $aluno,
                'componentes' => $notasAluno,
                'frequencia' => $freq,
                'resultado_preliminar' => $preliminar,
                'deliberacao' => $deliberacao,
                'resultado_homologado' => $deliberacao
                    ? (string) $deliberacao['resultado_decisao']
                    : null,
            ];
        }

        return [
            'componentes' => $componentes,
            'nota_minima' => $notas['nota_minima'],
            'linhas' => $linhas,
            'pendencias' => $this->contarPendencias($turmaId, $anoLetivo, $bimestre),
            'participantes' => $this->model->listarParticipantes((int) $sessao['id']),
            'professores_turma' => $this->model->professoresDaTurma($turmaId),
        ];
    }

    /**
     * Ficha do aluno no Conselho — só leitura das fontes + histórico do próprio Conselho.
     *
     * @return array<string,mixed>|null
     */
    public function fichaAluno(array $sessao, int $alunoId): ?array
    {
        $aluno = $this->model->alunoDaTurma($alunoId, (int) $sessao['turma_id']);
        if (!$aluno) {
            return null;
        }
        $aluno = StudentPhotoHelper::enrichStudent($aluno, false);

        $matriz = $this->matriz($sessao);
        $linha = null;
        foreach ($matriz['linhas'] as $item) {
            if ((int) $item['aluno']['id'] === $alunoId) {
                $linha = $item;
                break;
            }
        }

        $ocorrencias = [];
        if ($this->moduloOcorrenciasHabilitado() && $this->model->tabelaExiste('alunos_ocorrencias')) {
            $ocorrencias = (new Ocorrencia())->listarPorAluno($alunoId, 50);
        }

        return [
            'aluno' => $aluno,
            'linha' => $linha,
            'componentes' => $matriz['componentes'],
            'nota_minima' => $matriz['nota_minima'],
            'deliberacoes' => $this->model->listarDeliberacoes((int) $sessao['id'], $alunoId),
            'encaminhamentos' => $this->model->listarEncaminhamentos((int) $sessao['id'], $alunoId),
            'observacoes' => $this->model->listarObservacoes((int) $sessao['id'], $alunoId),
            'ocorrencias' => $ocorrencias,
        ];
    }

    /**
     * @return array{success: bool, error?: string}
     */
    public function deliberar(int $sessaoId, array $input, int $usuarioId): array
    {
        $sessao = $this->model->findById($sessaoId);
        if (!$sessao) {
            return ['success' => false, 'error' => 'Conselho não encontrado'];
        }
        if (!$this->podeRegistrar($sessao)) {
            return ['success' => false, 'error' => 'Deliberação só é permitida com o Conselho em andamento ou reaberto'];
        }

        $alunoId = (int) ($input['aluno_id'] ?? 0);
        $aluno = $this->model->alunoDaTurma($alunoId, (int) $sessao['turma_id']);
        if (!$aluno) {
            return ['success' => false, 'error' => 'Aluno não pertence a esta turma'];
        }

        $decisao = trim((string) ($input['resultado_decisao'] ?? ''));
        if (!isset(ConselhoSessao::RESULTADOS[$decisao])) {
            return ['success' => false, 'error' => 'Decisão inválida'];
        }
        $justificativa = trim((string) ($input['justificativa'] ?? ''));
        if ($justificativa === '') {
            return ['success' => false, 'error' => 'Informe a justificativa da deliberação'];
        }

        $ficha = $this->fichaAluno($sessao, $alunoId);
        $anterior = (string) (($ficha['linha']['resultado_preliminar']['codigo'] ?? '') ?: 'sem_dados');

        $this->model->inserirDeliberacao([
            'sessao_id' => $sessaoId,
            'aluno_id' => $alunoId,
            'materia_id' => (int) ($input['materia_id'] ?? 0),
            'resultado_anterior' => $anterior,
            'resultado_decisao' => $decisao,
            'justificativa' => $justificativa,
            'texto_documento' => trim((string) ($input['texto_documento'] ?? '')),
            'registrado_por' => $usuarioId,
        ]);

        return ['success' => true];
    }

    /**
     * @return array{success: bool, error?: string}
     */
    public function encaminhar(int $sessaoId, array $input, int $usuarioId): array
    {
        $sessao = $this->model->findById($sessaoId);
        if (!$sessao) {
            return ['success' => false, 'error' => 'Conselho não encontrado'];
        }
        if (!$this->podeRegistrar($sessao)) {
            return ['success' => false, 'error' => 'Encaminhamento só é permitido com o Conselho em andamento ou reaberto'];
        }

        $alunoId = (int) ($input['aluno_id'] ?? 0);
        if (!$this->model->alunoDaTurma($alunoId, (int) $sessao['turma_id'])) {
            return ['success' => false, 'error' => 'Aluno não pertence a esta turma'];
        }

        $tipo = trim((string) ($input['tipo'] ?? ''));
        if (!isset(ConselhoSessao::ENCAMINHAMENTOS[$tipo])) {
            return ['success' => false, 'error' => 'Tipo de encaminhamento inválido'];
        }
        $detalhe = trim((string) ($input['detalhe'] ?? ''));
        if ($detalhe === '') {
            return ['success' => false, 'error' => 'Descreva o encaminhamento'];
        }

        $ocorrenciaId = null;
        if (!empty($input['gerar_ocorrencia']) && $this->moduloOcorrenciasHabilitado() && $this->model->tabelaExiste('alunos_ocorrencias')) {
            $result = (new OcorrenciaService())->criar([
                'aluno_id' => $alunoId,
                'titulo' => 'Encaminhamento do Conselho de Classe (' . $this->periodoLabel((int) $sessao['bimestre']) . ') — ' . (ConselhoSessao::ENCAMINHAMENTOS[$tipo] ?? $tipo),
                'detalhe' => $detalhe,
                'nivel_gravidade' => 'moderado',
                'data_ocorrencia' => date('Y-m-d H:i:s'),
                'categoria_id' => $this->categoriaPedagogicaId(),
            ], $usuarioId, 'admin');
            if (!empty($result['success'])) {
                $ocorrenciaId = (int) ($result['id'] ?? 0) ?: null;
            }
        }

        $this->model->inserirEncaminhamento([
            'sessao_id' => $sessaoId,
            'aluno_id' => $alunoId,
            'tipo' => $tipo,
            'detalhe' => $detalhe,
            'ocorrencia_id' => $ocorrenciaId,
            'criado_por' => $usuarioId,
        ]);

        return ['success' => true];
    }

    /**
     * @return array{success: bool, error?: string}
     */
    public function salvarParticipantes(int $sessaoId, array $input): array
    {
        $sessao = $this->model->findById($sessaoId);
        if (!$sessao) {
            return ['success' => false, 'error' => 'Conselho não encontrado'];
        }
        if ((string) $sessao['status'] === 'finalizado') {
            return ['success' => false, 'error' => 'Reabra o Conselho para alterar participantes'];
        }

        $nomes = $input['nome'] ?? [];
        $cargos = $input['cargo'] ?? [];
        $presentes = $input['presente'] ?? [];
        $professores = $input['professor_id'] ?? [];
        if (!is_array($nomes)) {
            return ['success' => false, 'error' => 'Lista de participantes inválida'];
        }

        $linhas = [];
        foreach ($nomes as $idx => $nome) {
            $cargo = (string) ($cargos[$idx] ?? 'professor');
            $linhas[] = [
                'nome' => $nome,
                'cargo' => isset(ConselhoSessao::CARGOS[$cargo]) ? $cargo : 'outro',
                'presente' => !empty($presentes[$idx]) ? 1 : 0,
                'professor_id' => $professores[$idx] ?? null,
            ];
        }
        $this->model->substituirParticipantes($sessaoId, $linhas);
        return ['success' => true];
    }

    /**
     * @return array{success: bool, error?: string}
     */
    public function gerarAta(int $sessaoId, array $input, int $usuarioId): array
    {
        $sessao = $this->model->findById($sessaoId);
        if (!$sessao) {
            return ['success' => false, 'error' => 'Conselho não encontrado'];
        }
        if ((string) $sessao['status'] === 'em_preparacao') {
            return ['success' => false, 'error' => 'Coloque o Conselho em andamento antes de gerar a ata'];
        }
        if ((string) $sessao['status'] === 'finalizado' && $this->model->getAta($sessaoId)) {
            return ['success' => false, 'error' => 'Reabra o Conselho para alterar a ata já gerada'];
        }

        $matriz = $this->matriz($sessao);
        $snapshot = [
            'sessao' => [
                'id' => (int) $sessao['id'],
                'turma' => (string) $sessao['turma_nome'],
                'ano_letivo' => (int) $sessao['ano_letivo'],
                'bimestre' => (int) $sessao['bimestre'],
                'status' => (string) $sessao['status'],
                'data_reuniao' => $sessao['data_reuniao'] ?? null,
            ],
            'participantes' => $matriz['participantes'],
            'linhas' => array_map(static function (array $linha): array {
                return [
                    'aluno_id' => (int) $linha['aluno']['id'],
                    'aluno_nome' => (string) $linha['aluno']['nome'],
                    'resultado_preliminar' => $linha['resultado_preliminar']['codigo'] ?? null,
                    'resultado_homologado' => $linha['resultado_homologado'],
                    'frequencia' => $linha['frequencia']['percentual'] ?? null,
                ];
            }, $matriz['linhas']),
            'deliberacoes' => $this->model->listarDeliberacoes($sessaoId),
            'encaminhamentos' => $this->model->listarEncaminhamentos($sessaoId),
        ];

        $this->model->salvarAta($sessaoId, [
            'pauta' => trim((string) ($input['pauta'] ?? $sessao['pauta'] ?? '')) ?: null,
            'sintese' => trim((string) ($input['sintese'] ?? '')) ?: null,
            'decisoes' => trim((string) ($input['decisoes'] ?? '')) ?: null,
            'conteudo_json' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
            'gerada_por' => $usuarioId,
        ]);
        if (trim((string) ($input['pauta'] ?? '')) !== '') {
            $this->model->atualizarDados(
                $sessaoId,
                $sessao['data_reuniao'] ?? null,
                trim((string) $input['pauta'])
            );
        }
        return ['success' => true];
    }

    /**
     * @return array{success: bool, error?: string}
     */
    public function registrarObservacao(int $sessaoId, int $alunoId, int $professorId, string $texto): array
    {
        $sessao = $this->model->findById($sessaoId);
        if (!$sessao) {
            return ['success' => false, 'error' => 'Conselho não encontrado'];
        }
        if (!$this->model->professorTemTurma($professorId, (int) $sessao['turma_id'])) {
            return ['success' => false, 'error' => 'Conselho fora das suas turmas'];
        }
        if (!$this->podeRegistrar($sessao)) {
            return ['success' => false, 'error' => 'Observação só pode ser registrada com o Conselho em andamento ou reaberto'];
        }
        if (!$this->model->alunoDaTurma($alunoId, (int) $sessao['turma_id'])) {
            return ['success' => false, 'error' => 'Aluno inválido nesta turma'];
        }
        $texto = trim($texto);
        if ($texto === '') {
            return ['success' => false, 'error' => 'Escreva a observação'];
        }
        $this->model->salvarObservacao($sessaoId, $alunoId, $professorId, $texto);
        return ['success' => true];
    }

    public function periodoLabel(int $bimestre, int $anoLetivo = 0): string
    {
        $lab = PeriodoLetivo::rotulo($anoLetivo, $bimestre);
        return $lab !== '' ? $lab : ($bimestre . 'º período');
    }

    public static function statusLabel(string $status): string
    {
        if ($status === 'nao_iniciado') {
            return 'Não iniciado';
        }
        return ConselhoSessao::STATUS[$status] ?? $status;
    }

    public static function statusBadge(string $status): string
    {
        return match ($status) {
            'finalizado' => 'ativo',
            'em_andamento' => 'info',
            'reaberto' => 'pendente',
            'em_preparacao' => 'rascunho',
            default => 'neutro',
        };
    }

    /**
     * Hook para o boletim: publicação só deve esperar Conselho se a escola
     * passar a exigir. Sem essa config, sempre libera.
     */
    public function boletimPodePublicar(int $turmaId, int $anoLetivo, int $bimestre, bool $exigirConselho = false): bool
    {
        if (!$exigirConselho) {
            return true;
        }
        $sessao = $this->model->findByTurmaPeriodo($turmaId, $anoLetivo, $bimestre);
        return $sessao !== null && (string) $sessao['status'] === 'finalizado';
    }

    private function sugerirParticipantes(int $sessaoId, int $turmaId): void
    {
        $linhas = [];
        foreach ($this->model->professoresDaTurma($turmaId) as $prof) {
            $linhas[] = [
                'professor_id' => (int) $prof['id'],
                'nome' => (string) $prof['nome'],
                'cargo' => 'professor',
                'presente' => 1,
            ];
        }
        if ($linhas !== []) {
            $this->model->substituirParticipantes($sessaoId, $linhas);
        }
    }

    /**
     * @return array{total:int, diarios:int, notas:int, frequencia:int}
     */
    private function contarPendencias(int $turmaId, int $anoLetivo, int $bimestre): array
    {
        $esperados = $this->model->contarDiariosEsperados($turmaId);
        $fechados = $this->model->contarDiariosFechados($turmaId, $anoLetivo, $bimestre);
        $diarios = max(0, $esperados - $fechados);
        if ($this->periodoAntesDoDiario($turmaId, $anoLetivo, $bimestre)) {
            $diarios = 0;
        }

        $alunos = $this->model->alunosDaTurma($turmaId);
        $notas = $this->notasDoBoletim($turmaId, $anoLetivo, $bimestre);
        $freqs = $this->frequenciasPorAluno($turmaId, $anoLetivo, $bimestre);
        $semNota = 0;
        $baixaFreq = 0;
        foreach ($alunos as $aluno) {
            if (!empty($aluno['transferido'])) {
                continue;
            }
            $id = (int) $aluno['id'];
            if (empty($notas['por_aluno'][$id])) {
                $semNota++;
            }
            $pct = $freqs[$id]['percentual'] ?? null;
            if ($pct !== null && $pct < FrequencyService::MINIMO_LEGAL) {
                $baixaFreq++;
            }
        }

        return [
            'total' => $diarios + $semNota + $baixaFreq,
            'diarios' => $diarios,
            'notas' => $semNota,
            'frequencia' => $baixaFreq,
        ];
    }

    /**
     * Período encerrado antes do início do diário da turma não gera chamada pendente.
     */
    private function periodoAntesDoDiario(int $turmaId, int $anoLetivo, int $bimestre): bool
    {
        if ($turmaId <= 0) {
            return false;
        }
        try {
            $periodo = $this->diario->periodoDoBimestre($anoLetivo, $bimestre);
            $fim = (string) ($periodo['fim'] ?? '');
            $row = $this->db->fetch(
                'SELECT inicio_diario FROM turmas WHERE id = :id LIMIT 1',
                ['id' => $turmaId]
            );
        } catch (Throwable $e) {
            return false;
        }
        $inicioDiario = is_array($row) ? trim((string) ($row['inicio_diario'] ?? '')) : '';
        if ($fim === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicioDiario)) {
            return false;
        }

        return $fim < $inicioDiario;
    }

    /**
     * Consome o snapshot já gerado do boletim. Não recalcula fórmula.
     *
     * @return array{componentes:list<array{id:?int,nome:string,sigla:string}>, por_aluno:array<int,array<string,array<string,mixed>>>, nota_minima:float}
     */
    private function notasDoBoletim(int $turmaId, int $anoLetivo, int $bimestre): array
    {
        $vazio = ['componentes' => [], 'por_aluno' => [], 'nota_minima' => 6.0];
        $tipo = (string) (PeriodoLetivo::doAno($anoLetivo)['tipo'] ?? 'bimestre');
        try {
            $lido = (new ResultadoHomologacaoService())->notasPublicadasDoPeriodo($turmaId, $anoLetivo, $tipo, $bimestre);
        } catch (Throwable $e) {
            error_log('ConselhoService::notasDoBoletim: ' . $e->getMessage());
            return $vazio;
        }

        $componentes = is_array($lido['componentes'] ?? null) ? $lido['componentes'] : [];
        $porAluno = is_array($lido['por_aluno'] ?? null) ? $lido['por_aluno'] : [];
        $notaMinima = is_numeric($lido['nota_minima'] ?? null) ? (float) $lido['nota_minima'] : 6.0;

        $siglas = $this->siglasDasMaterias(array_map(static fn (array $comp): int => (int) ($comp['id'] ?? 0), $componentes));
        foreach ($componentes as &$comp) {
            $sigla = trim((string) ($siglas[(int) ($comp['id'] ?? 0)] ?? ''));
            $comp['sigla'] = $sigla !== '' ? $sigla : $this->abreviarComponente((string) $comp['nome']);
        }
        unset($comp);

        $vazio['componentes'] = $componentes;
        $vazio['por_aluno'] = $porAluno;
        $vazio['nota_minima'] = $notaMinima;
        return $vazio;
    }

    /**
     * @param list<int> $ids
     * @return array<int,string>
     */
    private function siglasDasMaterias(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === [] || !$this->model->tabelaExiste('materias')) {
            return [];
        }
        $placeholders = [];
        $params = [];
        foreach ($ids as $i => $id) {
            $chave = 'id' . $i;
            $placeholders[] = ':' . $chave;
            $params[$chave] = $id;
        }
        try {
            $rows = $this->db->fetchAll(
                'SELECT id, sigla FROM materias WHERE id IN (' . implode(', ', $placeholders) . ')',
                $params
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[(int) ($row['id'] ?? 0)] = trim((string) ($row['sigla'] ?? ''));
        }

        return $out;
    }

    private function abreviarComponente(string $nome): string
    {
        $nome = trim($nome);
        if ($nome === '') {
            return '';
        }
        $partes = preg_split('/\s+/u', $nome) ?: [];
        $ignorar = ['de', 'da', 'do', 'das', 'dos', 'e', 'em', 'a', 'o'];
        $iniciais = '';
        foreach ($partes as $parte) {
            if (in_array(mb_strtolower($parte), $ignorar, true)) {
                continue;
            }
            $iniciais .= mb_strtoupper(mb_substr($parte, 0, 1));
        }
        if (mb_strlen($iniciais) >= 2) {
            return mb_substr($iniciais, 0, 6);
        }
        $base = mb_strtoupper((string) preg_replace('/[^\p{L}]/u', '', $nome));

        return mb_substr($base, 0, 3);
    }

    /**
     * @return array<int,array{percentual:?float,faltas:int,total_aulas:int}>
     */
    private function frequenciasPorAluno(int $turmaId, int $anoLetivo, int $bimestre): array
    {
        try {
            $periodo = $this->diario->periodoDoBimestre($anoLetivo, $bimestre);
            $lista = $this->frequencia->alunosPercentual($turmaId, $periodo['inicio'], $periodo['fim']);
        } catch (Throwable $e) {
            error_log('ConselhoService::frequenciasPorAluno: ' . $e->getMessage());
            return [];
        }
        $out = [];
        foreach ($lista as $item) {
            $out[(int) $item['aluno_id']] = [
                'percentual' => $item['percentual'],
                'faltas' => (int) ($item['faltas'] ?? 0),
                'total_aulas' => (int) ($item['total_aulas'] ?? 0),
            ];
        }
        return $out;
    }

    /**
     * @param array<string,array<string,mixed>> $notasAluno
     * @param array<string,mixed>|null $freq
     * @param array<string,mixed> $regra
     * @return array{codigo:string,label:string,detalhe:string,abaixo:list<string>}
     */
    private function resultadoPreliminar(array $notasAluno, ?array $freq, float $notaMinima, bool $transferido, array $regra = []): array
    {
        if ($transferido) {
            return [
                'codigo' => 'transferido',
                'label' => 'Transferido',
                'detalhe' => 'Aluno saiu da turma no período.',
                'abaixo' => [],
            ];
        }

        $abaixo = [];
        $temNota = false;
        $motor = new ResultadoAcademicoService();
        if (!isset($regra['media_minima']) || !is_numeric($regra['media_minima'])) {
            $regra['media_minima'] = $notaMinima;
        }
        $regra['usar_frequencia'] = 0;
        foreach ($notasAluno as $comp) {
            if (!isset($comp['media']) || $comp['media'] === null) {
                continue;
            }
            $temNota = true;
            $avaliado = $motor->avaliar([
                'media' => $comp['media'],
                'recuperacao' => $comp['recuperacao'] ?? null,
                'media_antes_rec' => $comp['media_antes_rec'] ?? null,
                'tem_nota' => true,
                'periodo_intermediario' => true,
            ], $regra);
            if (in_array((string) ($avaliado['situacao'] ?? ''), ['recuperacao', 'segue_periodo', 'exame_final'], true)) {
                $abaixo[] = (string) ($comp['nome'] ?? 'Componente');
            }
        }

        $pct = $freq['percentual'] ?? null;
        $baixaFreq = $pct !== null && $pct < FrequencyService::MINIMO_LEGAL;

        if (!$temNota) {
            return [
                'codigo' => 'sem_notas',
                'label' => 'Sem notas',
                'detalhe' => 'Boletim ainda não gerado para este aluno neste período.',
                'abaixo' => [],
            ];
        }

        if ($abaixo !== []) {
            $nomes = implode(', ', $abaixo);
            return [
                'codigo' => 'recuperacao',
                'label' => 'Recuperação',
                'detalhe' => 'Abaixo do critério: ' . $nomes,
                'abaixo' => $abaixo,
            ];
        }

        if ($baixaFreq) {
            return [
                'codigo' => 'baixa_frequencia',
                'label' => 'Baixa frequência',
                'detalhe' => 'Frequência ' . number_format((float) $pct, 1, ',', '.') . '% (mínimo legal 75%).',
                'abaixo' => [],
            ];
        }

        return [
            'codigo' => 'aprovado',
            'label' => 'Aprovado',
            'detalhe' => 'Médias e frequência dentro do critério do boletim gerado.',
            'abaixo' => [],
        ];
    }

    /**
     * Mesma regra que o Fechamento usa neste ano, curso e período.
     *
     * @return array<string,mixed>
     */
    private function regraDoConselho(int $turmaId, int $anoLetivo, int $bimestre, float $notaMinima): array
    {
        $tipo = (string) (PeriodoLetivo::doAno($anoLetivo)['tipo'] ?? 'bimestre');
        $turma = [];
        try {
            $row = $this->db->fetch(
                'SELECT serie_id, curso_novo_id, curso_id, matriz_curricular_id
                 FROM turmas WHERE id = :id',
                ['id' => $turmaId]
            );
            $turma = is_array($row) ? $row : [];
        } catch (Throwable $e) {
            $turma = [];
        }
        $motor = new ResultadoAcademicoService();
        $regra = $motor->resolverRegra([
            'ano_letivo' => $anoLetivo,
            'curso_id' => (int) ($turma['curso_novo_id'] ?? $turma['curso_id'] ?? 0) ?: null,
            'serie_id' => (int) ($turma['serie_id'] ?? 0) ?: null,
            'matriz_curricular_id' => (int) ($turma['matriz_curricular_id'] ?? 0) ?: null,
            'periodo_tipo' => $tipo,
            'periodo_numero' => $bimestre,
        ]);
        if (!is_array($regra)) {
            $regra = $motor->regraFallbackDoBoletim(['nota_minima_aprovacao' => $notaMinima]);
        }
        if (!isset($regra['media_minima']) || !is_numeric($regra['media_minima'])) {
            $regra['media_minima'] = $notaMinima;
        }

        return $regra;
    }

    /**
     * Ocorrências recentes dos alunos que entram na fila do Conselho.
     *
     * @param list<int> $alunoIds
     * @return array<int, list<array{id:int,titulo:string,data:string}>>
     */
    public function ocorrenciasRecentes(array $alunoIds): array
    {
        $alunoIds = array_values(array_unique(array_filter(array_map('intval', $alunoIds), static function ($id) {
            return $id > 0;
        })));
        if ($alunoIds === [] || !$this->moduloOcorrenciasHabilitado() || !$this->model->tabelaExiste('alunos_ocorrencias')) {
            return [];
        }
        $ph = [];
        $phItem = [];
        $phSel = [];
        $phSelItem = [];
        $idsSet = [];
        foreach ($alunoIds as $i => $id) {
            $ph[] = ':a' . $i;
            $phItem[] = ':i' . $i;
            $phSel[] = ':sa' . $i;
            $phSelItem[] = ':si' . $i;
            $idsSet[$id] = true;
        }
        $comItens = $this->model->tabelaExiste('alunos_ocorrencias_itens');
        $sql = $comItens
            ? 'SELECT o.id, o.aluno_id, oi.aluno_id AS item_aluno_id, o.titulo, o.data_ocorrencia
               FROM (' . \App\Modulos\Ocorrencias\Models\Ocorrencia::sqlIdsDosAlunos($phSel, $phSelItem) . ') sel_oc
               JOIN alunos_ocorrencias o ON o.id = sel_oc.id
               LEFT JOIN alunos_ocorrencias_itens oi
                 ON oi.ocorrencia_id = o.id AND oi.aluno_id IN (' . implode(',', $phItem) . ')
               WHERE o.aluno_id IN (' . implode(',', $ph) . ')
                  OR oi.aluno_id IS NOT NULL
               ORDER BY o.data_ocorrencia DESC, o.id DESC
               LIMIT 240'
            : 'SELECT id, aluno_id, NULL AS item_aluno_id, titulo, data_ocorrencia
               FROM alunos_ocorrencias
               WHERE aluno_id IN (' . implode(',', $ph) . ')
               ORDER BY data_ocorrencia DESC, id DESC
               LIMIT 240';
        $paramsSql = [];
        foreach ($alunoIds as $i => $id) {
            $paramsSql['a' . $i] = $id;
            if ($comItens) {
                $paramsSql['i' . $i] = $id;
                $paramsSql['sa' . $i] = $id;
                $paramsSql['si' . $i] = $id;
            }
        }
        try {
            $rows = $this->db->fetchAll($sql, $paramsSql) ?: [];
        } catch (Throwable $e) {
            error_log('ConselhoService::ocorrenciasRecentes: ' . $e->getMessage());
            return [];
        }
        $porAluno = [];
        $vistos = [];
        foreach ($rows as $row) {
            $ocorrenciaId = (int) ($row['id'] ?? 0);
            $candidatos = [];
            $principal = (int) ($row['aluno_id'] ?? 0);
            $item = (int) ($row['item_aluno_id'] ?? 0);
            if (isset($idsSet[$principal])) {
                $candidatos[] = $principal;
            }
            if ($item > 0 && isset($idsSet[$item]) && $item !== $principal) {
                $candidatos[] = $item;
            }
            foreach ($candidatos as $alunoId) {
                $marca = $alunoId . ':' . $ocorrenciaId;
                if (isset($vistos[$marca]) || count($porAluno[$alunoId] ?? []) >= 6) {
                    continue;
                }
                $vistos[$marca] = true;
                $porAluno[$alunoId][] = [
                    'id' => $ocorrenciaId,
                    'titulo' => (string) ($row['titulo'] ?? ''),
                    'data' => (string) ($row['data_ocorrencia'] ?? ''),
                ];
            }
        }

        return $porAluno;
    }

    private function moduloOcorrenciasHabilitado(): bool
    {
        return LayoutHelper::isModuleEnabled('ocorrencias');
    }

    private function categoriaPedagogicaId(): int
    {
        if (!$this->model->tabelaExiste('ocorrencias_categorias')) {
            return 0;
        }
        $row = $this->db->fetch(
            "SELECT id FROM ocorrencias_categorias WHERE slug = 'pedagogica' AND ativo = 1 LIMIT 1"
        );
        return (int) ($row['id'] ?? 0);
    }
}

if (!class_exists('ConselhoService', false) && class_exists(__NAMESPACE__ . '\\ConselhoService', false)) {
    class_alias(__NAMESPACE__ . '\\ConselhoService', 'ConselhoService');
}
