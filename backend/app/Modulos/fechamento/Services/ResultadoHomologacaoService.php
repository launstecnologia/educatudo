<?php

namespace App\Modulos\Fechamento\Services;

use App\Core\PadraoEduca;
use App\Modulos\Boletim26Colag\Services\Boletim26ColagService;
use App\Modulos\VidaEscolar\Services\VidaEscolarService;
use App\Modulos\Diario\Models\ClassDiary;
use App\Modulos\Presenca\Services\FrequencyService;
use App\Core\Database;
use App\Modulos\Fechamento\Services\FechamentoGates;
use App\Modulos\Fechamento\Services\FechamentoMaquinaEstados;
use App\Modulos\Fechamento\Models\FechamentoPeriodo;
use App\Modulos\Fechamento\Services\FechamentoService;
use App\Core\PeriodoLetivo;
use App\Models\Education\ResultadoAcademico;

/**
 * EducaTudo - Fechamento e homologação do resultado acadêmico.
 *
 * Consome boletim gerado, frequência do diário, regras acadêmicas, conselho
 * e situações especiais. A nota final e a frequência saem de CalculoResultadoService.
 */
class ResultadoHomologacaoService
{
    /** Pendência de quem não tem nota no ano, com o caminho da transferência recebida. */
    public const PENDENCIA_NOTAS = 'Notas incompletas. Se o aluno chegou transferido, lance as notas da escola de origem no perfil do aluno (Vida escolar › Trajetória).';

    private ResultadoAcademico $model;
    private ResultadoAcademicoService $motor;
    private FrequencyService $frequencia;
    private ClassDiary $diario;
    private $db;
    /** @var array<string,bool> */
    private array $snapshotPeriodoCache = [];
    /** @var array<int, list<array<string,mixed>>> */
    private array $colunasRegraCache = [];
    /** @var array<int,?int> */
    private array $cargaHorariaCache = [];
    /** @var array<int, array<int,bool>> */
    private array $idsMatrizPermitidosCache = [];
    /** @var array<int, list<array<string,mixed>>> */
    private array $recuperacoesCache = [];
    private ?FechamentoPeriodo $periodoModel = null;
    /** Decisão 30: prévia de um aluno só (previewAluno); null = a turma inteira. */
    private ?int $somenteAluno = null;

    public function __construct(
        ?ResultadoAcademico $model = null,
        ?ResultadoAcademicoService $motor = null,
        ?FrequencyService $frequencia = null,
        ?ClassDiary $diario = null
    ) {
        $this->model = $model ?? new ResultadoAcademico();
        $this->motor = $motor ?? new ResultadoAcademicoService();
        // Item 6: frequência oficial (lançamento do período ou diário, D7).
        $this->frequencia = $frequencia ?? new \App\Modulos\Presenca\Services\FrequenciaOficialService();
        $this->diario = $diario ?? new ClassDiary();
        $this->db = Database::getInstance();
    }

    public function model(): ResultadoAcademico
    {
        return $this->model;
    }

    public function motor(): ResultadoAcademicoService
    {
        return $this->motor;
    }

    /** A frequência oficial usada no cálculo (com as contagens do diário já feitas nesta requisição). */
    public function frequencia(): FrequencyService
    {
        return $this->frequencia;
    }

    /**
     * @return array{
     *   turma:array<string,mixed>,
     *   periodo:array{tipo:string,numero:int,label:string,inicio:string,fim:string},
     *   config:array{exigir_conselho:bool,exigir_frequencia:bool,exigir_notas:bool},
     *   linhas:list<array<string,mixed>>,
     *   resumo:array<string,int>,
     *   pode_homologar:bool
     * }
     */
    /**
     * Decisão 30: a linha do fechamento de um aluno no período, pelo mesmo cálculo da prévia da
     * turma (só com ele). Fonte do status do período no boletim e no documento. Só leitura.
     *
     * @return array<string,mixed>|null
     */
    public function previewAluno(int $turmaId, int $anoLetivo, string $periodoTipo, int $periodoNumero, int $alunoId): ?array
    {
        $antes = $this->somenteAluno;
        $this->somenteAluno = $alunoId;
        try {
            $preview = $this->previewTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        } finally {
            $this->somenteAluno = $antes;
        }
        foreach ((array) ($preview['linhas'] ?? []) as $linha) {
            if ((int) ($linha['aluno']['id'] ?? 0) === $alunoId) {
                return $linha;
            }
        }

        return null;
    }

    public function previewTurma(int $turmaId, int $anoLetivo, string $periodoTipo = 'ano', int $periodoNumero = 0, bool $somenteResumo = false): array
    {
        $turma = $this->turma($turmaId);
        $periodo = $this->resolverPeriodo($anoLetivo, $periodoTipo, $periodoNumero);
        $config = $this->model->getConfigFechamento();
        $alunos = $this->model->alunosDaTurma($turmaId, $anoLetivo);
        if ($this->somenteAluno !== null) {
            $so = $this->somenteAluno;
            $alunos = array_values(array_filter($alunos, static fn ($a): bool => (int) ($a['id'] ?? 0) === $so));
        }
        $alunoIds = [];
        foreach ($alunos as $alunoDaTurma) {
            $idAluno = (int) ($alunoDaTurma['id'] ?? 0);
            if ($idAluno > 0) {
                $alunoIds[$idAluno] = $idAluno;
            }
        }
        $notas = $this->notasDoBoletim(
            $turmaId,
            $anoLetivo,
            $periodoTipo,
            $periodoNumero,
            $somenteResumo,
            array_values($alunoIds)
        );
        $idsPermitidosMatriz = $this->idsPermitidosDaMatriz((int) ($turma['matriz_curricular_id'] ?? 0));
        $notas = $this->filtrarNotasPorMatriz($notas, $idsPermitidosMatriz);
        $notas = $this->incluirMateriasMae($notas, array_values($alunoIds), $anoLetivo);
        $freqs = $this->frequenciasPorAluno($turmaId, $periodo['inicio'], $periodo['fim']);
        $freqsPorComponente = $this->frequencia->contagemPorAlunoEComponente($turmaId, $periodo['inicio'], $periodo['fim']);
        $conselho = $this->conselhoDaTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        $homologados = $this->indexarPorAluno(
            $this->model->listarDaTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero)
        );
        $especiaisTurma = $this->indexarEspeciais(
            $this->model->listarEspeciaisTurma($turmaId, $anoLetivo)
        );

        $linhas = [];
        $resumo = [
            'total' => 0,
            'homologados' => 0,
            'pendencias' => 0,
            'elegiveis' => 0,
            'aprovados' => 0,
            'aprovados_recuperacao' => 0,
            'reprovados' => 0,
            'recuperacao' => 0,
            'frequencia_periodo' => 0,
            'outros' => 0,
        ];

        $resumo['chamadas_pendentes'] = $this->contarChamadasPendentes($turmaId, $periodo['inicio'], $periodo['fim']);
        $config['chamadas_pendentes'] = $resumo['chamadas_pendentes'];
        foreach ($alunos as $aluno) {
            $linha = $this->montarLinhaPreview(
                $aluno,
                $turma,
                $anoLetivo,
                $periodo,
                $notas,
                $freqs,
                $conselho,
                $homologados,
                $especiaisTurma[(int) $aluno['id']] ?? [],
                $config,
                $somenteResumo,
                $freqsPorComponente[(int) ($aluno['id'] ?? 0)] ?? []
            );
            if (!$somenteResumo) {
                $linhas[] = $linha;
            }
            // Transferido/encerrado entra na lista com TR, mas não no total "Alunos".
            if (empty($aluno['transferido']) && (string) ($linha['situacao'] ?? '') !== 'transferido') {
                $resumo['total']++;
            }
            $persistido = ($linha['status'] ?? '') === 'homologado' || !empty($linha['_persistido_homologado']);
            if ($persistido) {
                $resumo['homologados']++;
            }
            if (!empty($linha['pendencias_criticas'])) {
                $resumo['pendencias']++;
            } elseif (!$persistido
                && FechamentoGates::situacaoPermiteHomologar((string) ($linha['situacao'] ?? ''))) {
                $resumo['elegiveis']++;
            }
            $resumo[self::grupoDoResumo((string) ($linha['situacao'] ?? ''), (string) ($periodo['tipo'] ?? 'ano'), (int) ($periodo['numero'] ?? 0))]++;
        }


        $pode = $resumo['pendencias'] === 0
            && $resumo['total'] > 0
            && (int) $resumo['recuperacao'] === 0;

        return [
            'turma' => $turma,
            'periodo' => $periodo,
            'config' => $config,
            'linhas' => $linhas,
            'resumo' => $resumo,
            'pode_homologar' => $pode,
            'aviso_recuperacao_boletim' => $this->avisoRecuperacaoAusenteNoBoletim(
                $turmaId,
                $anoLetivo,
                $periodoTipo,
                $periodoNumero
            ),
        ];
    }

    /**
     * Item 2: o fechamento anual da turma (depois da Recuperação Final), por aluno, para o
     * conselho do ano. É o mesmo cálculo da tela de fechamento; o conselho não recalcula.
     * A fila sai de CalculoResultadoService::entradaNoConselhoDoAno() sobre estas linhas.
     *
     * @return array<int,array<string,mixed>>
     */
    public function fechamentoDoAnoPorAluno(int $turmaId, int $anoLetivo): array
    {
        $out = [];
        foreach ((array) ($this->previewTurma($turmaId, $anoLetivo, 'ano', 0)['linhas'] ?? []) as $linha) {
            $id = (int) ($linha['aluno']['id'] ?? 0);
            if ($id > 0) {
                $out[$id] = $linha;
            }
        }

        return $out;
    }

    /**
     * Se a Média do Ciclo do boletim aponta para a REC do período e o boletim
     * vigente não inclui essa recuperação, o Fechamento avisa (P1-6 / B8).
     */
    private function avisoRecuperacaoAusenteNoBoletim(
        int $turmaId,
        int $anoLetivo,
        string $periodoTipo,
        int $periodoNumero
    ): ?string {
        if ($turmaId <= 0 || $anoLetivo <= 0 || $periodoNumero < 1) {
            return null;
        }
        $periodoTipo = strtolower(trim($periodoTipo));
        if (!in_array($periodoTipo, ['bimestre', 'trimestre', 'semestre'], true)) {
            return null;
        }
        if (!$this->model->tabelaExiste('boletim_regras') || !$this->model->tabelaExiste('boletim_componentes')) {
            return null;
        }

        $serieTurma = 0;
        try {
            $turmaRow = $this->db->fetch(
                'SELECT serie_id FROM turmas WHERE id = :id LIMIT 1',
                ['id' => $turmaId]
            );
            $serieTurma = (int) ($turmaRow['serie_id'] ?? 0);
        } catch (\Throwable $e) {
            $serieTurma = 0;
        }

        if ($periodoTipo === 'semestre') {
            $destino = 's' . min(2, max(1, $periodoNumero));
            $bimestreEventoRec = $destino === 's2' ? 82 : 81;
            $codigosRec = [
                $destino . '_rec',
                'rec' . $periodoNumero,
                'recuperacao',
                'rec',
            ];
        } else {
            $destino = 'b' . $periodoNumero;
            $bimestreEventoRec = 60 + $periodoNumero;
            $codigosRec = [
                'rec' . $periodoNumero,
                'b' . $periodoNumero . '_rec',
                'recuperacao',
                'rec',
            ];
        }

        try {
            $regras = $this->db->fetchAll(
                "SELECT r.id, r.nome, r.turmas_ids, r.series_ids, r.extras_json
                   FROM boletim_regras r
                  WHERE r.ativo = 1
                    AND r.ano_letivo = :ano
                    AND (r.exibir_em IS NULL OR r.exibir_em = '' OR r.exibir_em = 'boletim')
                  ORDER BY r.id DESC
                  LIMIT 40",
                ['ano' => $anoLetivo]
            ) ?: [];
        } catch (\Throwable $e) {
            return null;
        }

        $regraComMediaCiclo = null;
        foreach ($regras as $regra) {
            if (!is_array($regra)) {
                continue;
            }
            $turmas = $this->idsJsonLista($regra['turmas_ids'] ?? null);
            $series = $this->idsJsonLista($regra['series_ids'] ?? null);
            if ($turmas !== [] && !in_array($turmaId, $turmas, true)) {
                continue;
            }
            if ($turmas === [] && $series !== [] && ($serieTurma <= 0 || !in_array($serieTurma, $series, true))) {
                continue;
            }
            $comps = [];
            try {
                $comps = $this->db->fetchAll(
                    'SELECT codigo, source_type, config_json
                       FROM boletim_componentes
                      WHERE regra_id = :id AND ativo = 1',
                    ['id' => (int) ($regra['id'] ?? 0)]
                ) ?: [];
            } catch (\Throwable $e) {
                $comps = [];
            }
            $apontaRec = false;
            $temColunaRec = false;
            foreach ($comps as $c) {
                if (!is_array($c)) {
                    continue;
                }
                $codigo = strtolower(trim((string) ($c['codigo'] ?? '')));
                if ($codigo !== '' && in_array($codigo, $codigosRec, true)) {
                    $temColunaRec = true;
                }
                $cfg = [];
                $raw = trim((string) ($c['config_json'] ?? ''));
                if ($raw !== '') {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        $cfg = $decoded;
                    }
                }
                if (empty($cfg['media_ciclo'])) {
                    continue;
                }
                $dest = strtolower(trim((string) (
                    $cfg['media_ciclo_destino']
                    ?? $cfg['layout_group']
                    ?? ''
                )));
                if ($dest === $destino) {
                    $apontaRec = true;
                }
            }
            if (!$apontaRec) {
                continue;
            }
            $extras = json_decode((string) ($regra['extras_json'] ?? ''), true);
            $idsEventos = is_array($extras['eventos_avaliativos_ids'] ?? null)
                ? array_values(array_filter(array_map('intval', $extras['eventos_avaliativos_ids'])))
                : [];
            $temEventoRec = false;
            if ($idsEventos !== [] && $this->model->tabelaExiste('eventos_avaliativos')) {
                try {
                    $placeholders = [];
                    $params = ['bim' => $bimestreEventoRec, 'ano' => $anoLetivo];
                    foreach ($idsEventos as $i => $eid) {
                        $k = 'e' . $i;
                        $placeholders[] = ':' . $k;
                        $params[$k] = $eid;
                    }
                    $row = $this->db->fetch(
                        'SELECT id FROM eventos_avaliativos
                          WHERE deleted_at IS NULL
                            AND ano_letivo = :ano
                            AND bimestre = :bim
                            AND id IN (' . implode(',', $placeholders) . ')
                          LIMIT 1',
                        $params
                    );
                    $temEventoRec = !empty($row['id']);
                } catch (\Throwable $e) {
                    $temEventoRec = false;
                }
            }
            if ($temColunaRec || $temEventoRec) {
                return null;
            }
            $regraComMediaCiclo = $regra;
            break;
        }

        if ($regraComMediaCiclo === null) {
            return null;
        }

        $rotulo = PeriodoLetivo::rotulo($anoLetivo, $periodoNumero);
        if ($rotulo === '') {
            $rotulo = $periodoNumero . 'º período';
        }

        return 'A recuperação do ' . $rotulo
            . ' não está no boletim vigente. Inclua-a para que conte no resultado.';
    }

    /**
     * @param mixed $raw
     * @return list<int>
     */
    private function idsJsonLista($raw): array
    {
        if (is_array($raw)) {
            $lista = $raw;
        } elseif (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            $lista = is_array($decoded) ? $decoded : [];
        } else {
            return [];
        }
        $out = [];
        foreach ($lista as $v) {
            if (is_array($v)) {
                $id = (int) ($v['id'] ?? $v['turma_id'] ?? 0);
            } else {
                $id = (int) $v;
            }
            if ($id > 0) {
                $out[$id] = $id;
            }
        }

        return array_values($out);
    }

    /**
     * Homologa alunos da turma (ou um subconjunto). Não homologa quem tem pendência crítica.
     *
     * @param list<int> $alunoIds IDs selecionados. Vazio só é aceito com $todosElegiveis = true.
     * @return array{success:bool,error?:string,homologados?:int,ignorados?:int}
     */
    public function homologarTurma(
        int $turmaId,
        int $anoLetivo,
        string $periodoTipo,
        int $periodoNumero,
        int $usuarioId,
        array $alunoIds = [],
        bool $todosElegiveis = false
    ): array {
        $filtro = [];
        foreach ($alunoIds as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $filtro[$id] = true;
            }
        }
        if ($filtro === [] && !$todosElegiveis) {
            return ['success' => false, 'error' => 'Selecione ao menos um aluno, ou use Homologar todos os elegíveis.'];
        }

        if ($this->periodoEstaTravado($turmaId, $anoLetivo, $periodoTipo, $periodoNumero)) {
            return [
                'success' => false,
                'error' => 'Período homologado. Use Retificar no painel de Fechamento, com justificativa, antes de homologar de novo.',
            ];
        }

        $preview = $this->previewTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);

        $homologados = 0;
        $ignorados = 0;
        $alunosHomologados = [];
        foreach ($preview['linhas'] as $linha) {
            $alunoId = (int) ($linha['aluno']['id'] ?? 0);
            if ($alunoId <= 0) {
                continue;
            }
            if ($filtro !== [] && !isset($filtro[$alunoId])) {
                continue;
            }
            if (($linha['status'] ?? '') === 'homologado' && !empty($linha['_homologado'])) {
                $ignorados++;
                continue;
            }
            if (!empty($linha['pendencias_criticas'])) {
                $ignorados++;
                continue;
            }
            if (!FechamentoGates::situacaoPermiteHomologar((string) ($linha['situacao'] ?? ''))) {
                $ignorados++;
                continue;
            }
            $this->gravarHomologacao($linha, $usuarioId);
            $alunosHomologados[] = $alunoId;
            $homologados++;
        }

        if ($homologados === 0) {
            $total = (int) ($preview['resumo']['total'] ?? count($preview['linhas'] ?? []));
            $jaHomologados = (int) ($preview['resumo']['homologados'] ?? 0);
            $emRec = (int) ($preview['resumo']['recuperacao'] ?? 0);
            if ($total <= 0) {
                return [
                    'success' => false,
                    'error' => 'Nenhum aluno nesta turma para o ano/período enviado. Confira o filtro (ex.: 2025) e tente de novo.',
                ];
            }
            if ($jaHomologados >= $total && $emRec === 0
                && (int) ($preview['resumo']['pendencias'] ?? 0) === 0) {
                $this->sincronizarFechamentoPeriodo($turmaId, $anoLetivo, $periodoTipo, $periodoNumero, $usuarioId);
                if (!$this->periodoEstaTravado($turmaId, $anoLetivo, $periodoTipo, $periodoNumero)) {
                    return [
                        'success' => false,
                        'error' => 'Os alunos estão homologados, mas o período não pôde ser concluído.',
                    ];
                }
                return [
                    'success' => true,
                    'homologados' => 0,
                    'ignorados' => $ignorados,
                    'periodo_concluido' => true,
                ];
            }
            return [
                'success' => false,
                'error' => $emRec > 0
                    ? FechamentoGates::mensagemAlunosEmRecuperacao($emRec)
                    : ('Nenhum aluno elegível para homologar (' . $total . ' na turma, ' . $ignorados . ' ignorados).'),
            ];
        }

        $this->sincronizarFechamentoPeriodo($turmaId, $anoLetivo, $periodoTipo, $periodoNumero, $usuarioId);
        $this->sincronizarVidaEscolarAlunos($alunosHomologados, $usuarioId);

        return ['success' => true, 'homologados' => $homologados, 'ignorados' => $ignorados];
    }

    /**
     * Reabertura de aluno homologado foi substituída por retificação do período.
     *
     * @return array{success:bool,error?:string}
     */
    public function reabrir(int $resultadoId, int $usuarioId, string $motivo): array
    {
        $doc = $this->model->findById($resultadoId);
        if (!$doc) {
            return ['success' => false, 'error' => 'Resultado não encontrado.'];
        }
        return [
            'success' => false,
            'error' => 'Resultado homologado não pode ser reaberto. Use Retificar no painel de Fechamento da turma, com justificativa e auditoria.',
        ];
    }

    /**
     * Payload oficial para documentos. Usa snapshot se homologado.
     *
     * @return array<string,mixed>|null
     */
    public function payloadAluno(int $alunoId, int $turmaId, int $anoLetivo, string $periodoTipo = 'ano', int $periodoNumero = 0): ?array
    {
        $vigente = $this->model->findVigente($alunoId, $turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        $periodoSnap = $this->periodoUsaSnapshot(['id' => $turmaId], $anoLetivo, ['tipo' => $periodoTipo, 'numero' => $periodoNumero]);
        if ($periodoSnap && $vigente && (string) $vigente['status'] === 'homologado' && !empty($vigente['snapshot_json'])) {
            $snap = json_decode((string) $vigente['snapshot_json'], true);
            if (is_array($snap)) {
                $snap['_homologado'] = true;
                $snap['_resultado_id'] = (int) $vigente['id'];
                $snap['_versao'] = (int) ($vigente['versao'] ?? 1);
                $snap['status'] = 'homologado';
                if (empty($snap['turma']) || !is_array($snap['turma'])) {
                    $snap['turma'] = $this->turma($turmaId) ?: [];
                    $snap['turma_id'] = $turmaId;
                }
                return $snap;
            }
        }

        $preview = $this->previewTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        foreach ($preview['linhas'] as $linha) {
            if ((int) ($linha['aluno']['id'] ?? 0) === $alunoId) {
                $linha['_homologado'] = false;
                $linha['_resultado_id'] = isset($vigente['id']) ? (int) $vigente['id'] : 0;
                $linha['_versao'] = isset($vigente['versao']) ? (int) $vigente['versao'] : 0;
                $linha['turma'] = $preview['turma'];
                $linha['periodo'] = $preview['periodo'];
                return $linha;
            }
        }
        return null;
    }

    /**
     * @return array{success:bool,error?:string,id?:int}
     */
    public function salvarEspecial(array $input, int $usuarioId): array
    {
        $alunoId = (int) ($input['aluno_id'] ?? 0);
        $ano = (int) ($input['ano_letivo'] ?? 0);
        $tipo = (string) ($input['tipo'] ?? '');
        if ($alunoId <= 0 || $ano <= 0 || !isset(ResultadoAcademico::ESPECIAIS[$tipo])) {
            return ['success' => false, 'error' => 'Informe aluno, ano letivo e tipo válido.'];
        }
        $turmaId = (int) ($input['turma_id'] ?? 0);
        $naTurma = false;
        foreach ($this->model->alunosDaTurma($turmaId, $ano) as $a) {
            if ((int) ($a['id'] ?? 0) === $alunoId) {
                $naTurma = true;
                break;
            }
        }
        if (!$naTurma) {
            return ['success' => false, 'error' => 'O aluno não pertence a esta turma.'];
        }
        $materiaId = (int) ($input['materia_id'] ?? 0);
        if (in_array($tipo, ['nao_compareceu', 'deixou_de_frequentar'], true) && !$this->model->tipoEspecialDisponivel($tipo)) {
            return ['success' => false, 'error' => 'Esta situação ainda não está disponível nesta escola. Aplique a migração 2026_12_12_situacoes_sem_calculo.sql.'];
        }
        $id = $this->model->criarEspecial([
            'aluno_id' => $alunoId,
            'turma_id' => (int) ($input['turma_id'] ?? 0) ?: null,
            'ano_letivo' => $ano,
            'materia_id' => $materiaId > 0 ? $materiaId : null,
            'tipo' => $tipo,
            'observacao' => trim((string) ($input['observacao'] ?? '')) ?: null,
            'criado_por' => $usuarioId,
        ]);
        return ['success' => true, 'id' => $id];
    }

    public function periodoLabel(string $tipo, int $numero): string
    {
        return self::rotuloDoPeriodo($tipo, $numero);
    }

    /**
     * Nomes do resultado no período (decisão 23): o resultado do aluno só existe no ano; no período
     * as telas internas mostram se ele atingiu a média. A regra pode dar outro nome a cada um.
     */
    public const ROTULOS_NO_PERIODO = [
        'atingiu_media_periodo' => 'Atingiu a média no período',
        'atingiu_media_apos_recuperacao' => 'Atingiu a média após recuperação',
        'abaixo_media_periodo' => 'Abaixo da média no período',
        'frequencia_abaixo_periodo' => 'Frequência abaixo do mínimo no período',
    ];

    /**
     * Fonte única do resultado no período (decisão 23 e defeito 1): a que grupo do período uma
     * situação calculada pertence. O nome (rotuloDoResultado), o cartão do fechamento
     * (grupoDoResumo) e a lista de quem entra na recuperação do período leem daqui.
     * Devolve null no ano ou para situação que não é resultado (pendência, sem cálculo).
     */
    public static function chaveNoPeriodo(string $codigo, string $tipo, int $numero): ?string
    {
        if ($tipo === 'ano' || $numero <= 0) {
            return null;
        }
        return match ($codigo) {
            'aprovado' => 'atingiu_media_periodo',
            'aprovado_recuperacao' => 'atingiu_media_apos_recuperacao',
            // "segue_periodo": a recuperação do período foi feita e a nota continua abaixo.
            'reprovado_rendimento', 'retido', 'reprovado', 'sem_rf', 'segue_periodo' => 'abaixo_media_periodo',
            'reprovado_frequencia', 'reprovado_freq', 'retido_freq' => 'frequencia_abaixo_periodo',
            default => null,
        };
    }

    /**
     * Ajuste 1 e decisão 23: no fechamento de um período não existe "Aprovado" nem "Reprovado";
     * o nome vem de chaveNoPeriodo(). A situação (o código) não muda; só o nome mostrado.
     * No ano, o nome fica como está.
     *
     * @param array<string,mixed>|null $regra
     */
    public static function rotuloDoResultado(string $codigo, string $rotulo, string $tipo, int $numero, ?array $regra = null): string
    {
        if (!PadraoEduca::ativo()) {
            return self::rotuloDoResultadoSemPadraoEduca($codigo, $rotulo, $tipo, $numero, $regra);
        }
        $chave = self::chaveNoPeriodo($codigo, $tipo, $numero);
        if ($chave === null) {
            return $rotulo;
        }
        // "segue_periodo" já é um nome de período: se a escola deu nome próprio a ela, o nome fica.
        if ($codigo === 'segue_periodo'
            && ResultadoAcademicoService::rotuloDoCodigo('segue_periodo', $regra) !== ResultadoAcademicoService::SITUACOES['segue_periodo']) {
            return ResultadoAcademicoService::rotuloDoCodigo('segue_periodo', $regra);
        }
        $proprio = ResultadoAcademicoService::rotuloDoCodigo($chave, $regra);

        return $proprio !== $chave ? $proprio : self::ROTULOS_NO_PERIODO[$chave];
    }

    /** Nome do período do fechamento; o período "ano" (número 0) é o "Ano letivo". */
    public static function rotuloDoPeriodo(string $tipo, int $numero): string
    {
        if ($tipo === 'ano' || $numero <= 0) {
            return 'Ano letivo';
        }
        $mapa = [
            'bimestre' => 'º Bimestre',
            'trimestre' => 'º Trimestre',
            'semestre' => 'º Semestre',
        ];
        $suf = $mapa[$tipo] ?? 'º período';
        return $numero . $suf;
    }

    private function sincronizarFechamentoPeriodo(
        int $turmaId,
        int $anoLetivo,
        string $periodoTipo,
        int $periodoNumero,
        int $usuarioId
    ): void {
        try {
            $preview = $this->previewTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
            (new FechamentoService(null, $this))->sincronizarAposHomologacaoAlunos(
                $turmaId,
                $anoLetivo,
                $periodoTipo,
                $periodoNumero,
                $preview,
                $usuarioId
            );
        } catch (\Throwable $e) {
            error_log('ResultadoHomologacaoService::sincronizarFechamentoPeriodo: ' . $e->getMessage());
        }
    }

    /**
     * @param list<int> $alunoIds
     */
    private function sincronizarVidaEscolarAlunos(array $alunoIds, int $usuarioId): void
    {
        if ($alunoIds === []) {
            return;
        }
        try {
            if (!class_exists('LayoutHelper', false)) {
            }
            if (!\App\Core\LayoutHelper::isModuleEnabled('vida_escolar')) {
                return;
            }
            $vida = new \App\Modulos\VidaEscolar\Services\VidaEscolarService();
            $usuario = ['id' => $usuarioId];
            foreach ($alunoIds as $alunoId) {
                $aid = (int) $alunoId;
                if ($aid <= 0) {
                    continue;
                }
                $vida->materializarFichaOficialSeFaltar($aid, $usuario);
            }
        } catch (\Throwable $e) {
            error_log('ResultadoHomologacaoService::sincronizarVidaEscolarAlunos: ' . $e->getMessage());
        }
    }

    public function marcarAlunosReabertosPorRetificacao(
        int $turmaId,
        int $anoLetivo,
        string $periodoTipo,
        int $periodoNumero,
        int $usuarioId,
        string $motivo
    ): int {
        return $this->model->marcarReabertoDoPeriodo(
            $turmaId,
            $anoLetivo,
            $periodoTipo,
            $periodoNumero,
            $usuarioId,
            $motivo
        );
    }

    public function invalidarCachePeriodo(): void
    {
        $this->snapshotPeriodoCache = [];
    }

    private function periodoModel(): FechamentoPeriodo
    {
        return $this->periodoModel ??= new FechamentoPeriodo();
    }

    private function periodoEstaTravado(
        int $turmaId,
        int $anoLetivo,
        string $periodoTipo,
        int $periodoNumero
    ): bool {
        try {
            $model = $this->periodoModel();
            return $model->schemaPronto()
                && $model->estaTravado($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Snapshot congelado só enquanto o período vigente está HOMOLOGADO.
     *
     * @param array<string,mixed> $turma
     * @param array<string,mixed> $periodo
     */
    private function periodoUsaSnapshot(array $turma, int $anoLetivo, array $periodo): bool
    {
        $turmaId = (int) ($turma['id'] ?? 0);
        $tipo = (string) ($periodo['tipo'] ?? 'ano');
        $numero = (int) ($periodo['numero'] ?? 0);
        $chave = $turmaId . ':' . $anoLetivo . ':' . $tipo . ':' . $numero;
        if (array_key_exists($chave, $this->snapshotPeriodoCache)) {
            return $this->snapshotPeriodoCache[$chave];
        }
        try {
            $model = $this->periodoModel();
            if (!$model->schemaPronto()) {
                return $this->snapshotPeriodoCache[$chave] = true;
            }
            $row = $model->findVigente($turmaId, $anoLetivo, $tipo, $numero);
            if (!$row) {
                return $this->snapshotPeriodoCache[$chave] = true;
            }
            $st = FechamentoMaquinaEstados::normalizar((string) ($row['status'] ?? ''));
            if ($st === FechamentoMaquinaEstados::HOMOLOGADO) {
                return $this->snapshotPeriodoCache[$chave] = true;
            }
            if ($st === FechamentoMaquinaEstados::RETIFICADO || !empty($row['retificado_de_id'])) {
                return $this->snapshotPeriodoCache[$chave] = false;
            }
            return $this->snapshotPeriodoCache[$chave] = true;
        } catch (\Throwable $e) {
            return $this->snapshotPeriodoCache[$chave] = true;
        }
    }

    /**
     * @param array<string,mixed> $linha
     */
    private function gravarHomologacao(array $linha, int $usuarioId): void
    {
        $aluno = $linha['aluno'] ?? [];
        $periodo = $linha['periodo'] ?? [];
        $avaliado = $linha['avaliado'] ?? [];
        $snapshot = json_encode($linha, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $id = $this->model->upsertVigente([
            'aluno_id' => (int) $aluno['id'],
            'turma_id' => (int) ($linha['turma_id'] ?? 0),
            'ano_letivo' => (int) ($periodo['ano_letivo'] ?? 0),
            'periodo_tipo' => (string) ($periodo['tipo'] ?? 'ano'),
            'periodo_numero' => (int) ($periodo['numero'] ?? 0),
            'versao' => (int) ($linha['versao_proxima'] ?? 1),
            'status' => 'homologado',
            'situacao' => (string) ($avaliado['situacao'] ?? 'em_andamento'),
            'rotulo' => (string) ($avaliado['rotulo'] ?? 'Em andamento'),
            'media_final' => $avaliado['media_final'] ?? null,
            'frequencia_percentual' => $linha['frequencia']['percentual'] ?? null,
            'faltas' => $linha['frequencia']['faltas'] ?? null,
            'regra_id' => $avaliado['regra_id'] ?? null,
            'regra_versao' => $avaliado['regra_versao'] ?? null,
            'conselho_sessao_id' => $linha['conselho']['sessao_id'] ?? null,
            'conselho_resultado' => $linha['conselho']['resultado'] ?? null,
            'snapshot_json' => $snapshot,
            'homologado_em' => date('Y-m-d H:i:s'),
            'homologado_por' => $usuarioId,
            'reaberto_em' => null,
            'reaberto_por' => null,
            'reaberto_motivo' => null,
        ]);

        $this->model->substituirItens($id, $linha['componentes'] ?? []);
        $this->model->registrarHistorico($id, [
            'versao' => (int) ($linha['versao_proxima'] ?? 1),
            'status' => 'homologado',
            'situacao' => (string) ($avaliado['situacao'] ?? ''),
            'rotulo' => (string) ($avaliado['rotulo'] ?? ''),
            'snapshot_json' => $snapshot,
            'motivo' => 'Homologação',
            'usuario_id' => $usuarioId,
        ]);
    }

    /**
     * @param array<string,mixed> $aluno
     * @param array<string,mixed> $turma
     * @param array{tipo:string,numero:int,label:string,inicio:string,fim:string,ano_letivo:int} $periodo
     * @param array{componentes:list,por_aluno:array,nota_minima:float} $notas
     * @param array<int,array<string,mixed>> $freqs
     * @param array{sessao:?array,por_aluno:array<int,string>} $conselho
     * @param array<int,array<string,mixed>> $homologados
     * @param list<array<string,mixed>> $especiais
     * @param array{exigir_conselho:bool,exigir_frequencia:bool,exigir_notas:bool} $config
     * @param array<int,array{aulas:float,faltas:float}> $freqsComponente
     * @return array<string,mixed>
     */
    private function montarLinhaPreview(
        array $aluno,
        array $turma,
        int $anoLetivo,
        array $periodo,
        array $notas,
        array $freqs,
        array $conselho,
        array $homologados,
        array $especiais,
        array $config,
        bool $somenteResumo = false,
        array $freqsComponente = []
    ): array {
        $alunoId = (int) $aluno['id'];
        $transferido = !empty($aluno['transferido']);
        // Item 7 (decisões 12 e 16): a situação de quem saiu vem do motivo da saída.
        $situacaoSaida = $transferido ? $this->situacaoDaSaida((int) $turma['id'], $alunoId) : null;
        $semCalculo = $transferido || CalculoResultadoService::situacaoSemCalculo($this->especialGeral($especiais));
        $homolog = $homologados[$alunoId] ?? null;
        $usarSnapshot = $this->periodoUsaSnapshot($turma, $anoLetivo, $periodo);
        if ($usarSnapshot && is_array($homolog) && (string) ($homolog['status'] ?? '') === 'homologado' && !empty($homolog['snapshot_json'])) {
            $snap = json_decode((string) $homolog['snapshot_json'], true);
            if (is_array($snap)) {
                $snap['status'] = 'homologado';
                $snap['resultado_id'] = (int) ($homolog['id'] ?? 0);
                $snap['turma'] = is_array($snap['turma'] ?? null) ? $snap['turma'] : $turma;
                $snap['turma_id'] = (int) ($snap['turma_id'] ?? $turma['id'] ?? 0);
                $snap['periodo'] = is_array($snap['periodo'] ?? null) ? $snap['periodo'] : $periodo;
                $snap['pendencias'] = [];
                $snap['pendencias_criticas'] = [];
                $snap['_homologado'] = true;
                $snap['_persistido_homologado'] = true;
                $snap['_resultado_id'] = (int) ($homolog['id'] ?? 0);
                if (!isset($snap['notas_completas'])) {
                    $snap['notas_completas'] = true;
                }
                // Numeração da chamada é viva na turma; não fica presa ao snapshot antigo.
                $alunoSnap = is_array($snap['aluno'] ?? null) ? $snap['aluno'] : [];
                $nChamada = (int) ($aluno['numero_chamada'] ?? 0);
                if ($nChamada > 0) {
                    $alunoSnap['numero_chamada'] = $nChamada;
                }
                if ($alunoSnap !== []) {
                    if ((int) ($alunoSnap['id'] ?? 0) <= 0) {
                        $alunoSnap['id'] = (int) ($aluno['id'] ?? 0);
                    }
                    $snap['aluno'] = $alunoSnap;
                } else {
                    $snap['aluno'] = $aluno;
                }
                if ($this->periodoAnual($periodo)) {
                    $snap = $this->completarLinhaComBoletimColag(
                        $snap,
                        (int) ($turma['id'] ?? 0),
                        $anoLetivo,
                        $notas
                    );
                }
                // Snapshot homologado permanece intacto: não recorta pela matriz atual.

                return $snap;
            }
        }
        $compsAluno = $notas['por_aluno'][$alunoId] ?? [];
        $freq = $freqs[$alunoId] ?? ['percentual' => null, 'faltas' => 0, 'total_aulas' => 0];
        $listaFreq = [];
        foreach ($freqsComponente as $materiaId => $contagem) {
            if (!is_array($contagem)) {
                continue;
            }
            $listaFreq[] = [
                'chave' => (int) $materiaId,
                'aulas' => (float) ($contagem['aulas'] ?? 0),
                'faltas' => (float) ($contagem['faltas'] ?? 0),
            ];
        }
        $homolog = $homologados[$alunoId] ?? null;
        $conselhoResultado = $conselho['por_aluno'][$alunoId] ?? null;
        $especialGeral = $this->especialGeral($especiais);
        $especialPorMateria = $this->especialPorMateria($especiais);
        $statusHomologadoPersistido = is_array($homolog) && (string) ($homolog['status'] ?? '') === 'homologado';
        $idsPermitidosMatriz = $statusHomologadoPersistido
            ? []
            : $this->idsPermitidosDaMatriz((int) ($turma['matriz_curricular_id'] ?? 0));

        $contexto = self::contextoDaRegra($turma, $anoLetivo, $periodo, $alunoId);
        $regra = $this->motor->resolverRegra($contexto);
        if ($regra === null) {
            $regra = $this->motor->regraFallbackDoBoletim(['nota_minima_aprovacao' => $notas['nota_minima'] ?? 6]);
        }
        $modoFreq = (string) (CalculoResultadoService::regraDoCadastro(is_array($regra) ? $regra : [])['frequencia_modo'] ?? 'total');
        $freqSeparada = CalculoResultadoService::separarFrequencias($listaFreq, $modoFreq);
        if ($freqSeparada['decisao'] !== null) {
            $freq['percentual'] = $freqSeparada['decisao'];
        }

        $componentes = [];
        $medias = [];
        $temNota = false;
        $ordem = 0;
        $avisosLinha = [];
        // Decisões 8 e 9 (Item 0-C): nota de origem só na matéria-mãe. A mãe decide o ano e as
        // partes ficam "—"; nos períodos daqui, a mãe é a combinação das partes.
        $maesAluno = $semCalculo || $especialGeral === 'dispensado'
            ? []
            : self::maesComOrigem((array) ($notas['maes'] ?? []), (array) ($notas['externas'][$alunoId] ?? []));
        $parteDaMae = [];
        foreach ($maesAluno as $paiId => $mae) {
            foreach ($mae['partes'] as $parteId) {
                $parteDaMae[(int) $parteId] = (int) $paiId;
            }
        }
        $periodosDasPartes = [];
        foreach ($notas['componentes'] as $comp) {
            $chave = mb_strtolower((string) ($comp['nome'] ?? ''));
            $cel = $compsAluno[$chave] ?? null;
            $mid = (int) ($comp['id'] ?? ($cel['materia_id'] ?? 0));
            if ($idsPermitidosMatriz !== [] && !$this->materiaPermitidaNaMatriz($mid, $idsPermitidosMatriz)) {
                continue;
            }
            $esp = $especialPorMateria[$mid] ?? $especialGeral;
            // Componente dispensado (ou aluno sem cálculo no ano) não tem média, mesmo com nota lançada.
            $semMedia = $esp === 'dispensado' || CalculoResultadoService::situacaoSemCalculo($esp);
            $paiCobre = $parteDaMae[$mid] ?? null;
            if ($paiCobre !== null) {
                if (!$semMedia) {
                    $periodosDasPartes[$paiCobre][] = is_array($cel) && is_array($cel['periodos'] ?? null) ? $cel['periodos'] : [];
                }
                $semMedia = true;
            }
            $media = !$semMedia && is_array($cel) && is_numeric($cel['media'] ?? null) ? (float) $cel['media'] : null;
            if ($media !== null) {
                $temNota = true;
                $medias[] = $media;
            }
            $recItem = is_array($cel) && isset($cel['recuperacao']) && is_numeric($cel['recuperacao'])
                ? (float) $cel['recuperacao']
                : null;
            $mediaAntesItem = is_array($cel) && isset($cel['media_antes_rec']) && is_numeric($cel['media_antes_rec'])
                ? (float) $cel['media_antes_rec']
                : null;
            $freqComponente = $freqSeparada['por_chave'][$mid] ?? null;
            // A matéria mostra o status dela: a frequência geral decide só a linha do aluno, como no
            // ano. Com a regra que reprova por matéria, vale a frequência da matéria. (Colag como estava.)
            $freqNaLinha = PadraoEduca::ativo() && !Boletim26ColagService::ativo() && $modoFreq !== 'componente';
            $entradaItem = [
                'media' => $media,
                'media_antes_rec' => $mediaAntesItem,
                'recuperacao' => $recItem,
                'tem_nota' => $media !== null,
                'periodo_intermediario' => $this->periodoNumerado((string) ($periodo['tipo'] ?? ''), (int) ($periodo['numero'] ?? 0)),
                'frequencia_percentual' => (Boletim26ColagService::ativo() || !PadraoEduca::ativo()) ? $freq['percentual'] : ($freqNaLinha ? null : ($freqComponente ?? $freq['percentual'])),
                'frequencia_na_linha' => $freqNaLinha,
                'situacao_matricula' => $situacaoSaida,
                'situacao_especial' => $esp,
                'conselho' => $conselhoResultado === 'aprovado_conselho' && Boletim26ColagService::ativo(),
                'aluno_id' => $alunoId,
                'turma_id' => (int) $turma['id'],
                'materia_id' => $mid > 0 ? $mid : null,
                'data_inicio' => $periodo['inicio'],
                'data_fim' => $periodo['fim'],
            ];
            $avaliadoItem = $this->motor->avaliar($entradaItem, $regra);
            $mediasPeriodo = [];
            $mtsPeriodo = [];
            $rfConvocado = null;
            $periodosCel = !$semMedia && is_array($cel['periodos'] ?? null) ? $cel['periodos'] : [];
            if ($periodosCel !== [] && is_array($regra) && !Boletim26ColagService::ativo()) {
                $regraCalc = CalculoResultadoService::regraDoCadastro(
                    $regra,
                    $this->recuperacoesDa((int) ($regra['id'] ?? 0))
                );
                $numeros = array_keys($periodosCel);
                $regraCalc['periodos'] = $numeros !== [] ? max($numeros) : $regraCalc['periodos'];
                $fechado = NotaFinalSaida::doFechamento($regraCalc, $periodosCel, $recItem);
                if ($fechado['nf'] !== null) {
                    $mediasPeriodo = is_array($fechado['mf'] ?? null) ? $fechado['mf'] : [];
                    $mtsPeriodo = is_array($fechado['mt'] ?? null) ? $fechado['mt'] : [];
                    $rfConvocado = (bool) ($fechado['convocado'] ?? false);
                    $avaliadoItem['media_final'] = $fechado['nf'];
                    $maNova = $fechado['ma'];
                    if ($medias !== []) {
                        $medias[array_key_last($medias)] = $maNova ?? $medias[array_key_last($medias)];
                    } elseif ($maNova !== null) {
                        $medias[] = $maNova;
                        $temNota = true;
                    }
                    $media = $maNova;
                    if (($avaliadoItem['situacao'] ?? '') !== 'aprovado_conselho') {
                        $avaliadoItem['situacao'] = $fechado['codigo'];
                        $avaliadoItem['rotulo'] = $fechado['rotulo'];
                    }
                    foreach ($fechado['avisos'] as $aviso) {
                        $avisosLinha[] = (string) ($comp['nome'] ?? 'Componente') . ': ' . $aviso;
                    }
                }
            }
            $ordem++;
            if ($periodosCel === [] && $media !== null && is_array($regra) && !Boletim26ColagService::ativo() && PadraoEduca::ativo()) {
                // Defeito 6: no período, a coluna "Média" é a MT arredondada pela regra; "Final" é a MF.
                $media = $this->motor->arredondarPelaRegra($media, $regra) ?? $media;
            }
            $componentes[] = [
                'materia_id' => $mid > 0 ? $mid : null,
                'materia_nome' => (string) ($comp['nome'] ?? 'Componente'),
                'carga_horaria' => $somenteResumo ? null : $this->cargaHoraria($mid),
                'media' => $media,
                'recuperacao' => $recItem,
                'memoria' => is_array($cel) ? trim((string) ($cel['memoria'] ?? '')) : '',
                'media_final' => $avaliadoItem['media_final'],
                'faltas' => isset($freqsComponente[$mid]) ? (int) $freqsComponente[$mid]['faltas'] : ($freq['faltas'] ?? null),
                'frequencia_percentual' => $freqComponente,
                'frequencia_decisao' => $freq['percentual'],
                'situacao' => $avaliadoItem['situacao'],
                'rotulo' => $avaliadoItem['rotulo'],
                'periodos' => $periodosCel,
                'medias_periodo' => $mediasPeriodo,
                'mts_periodo' => $mtsPeriodo,
                'rf_convocado' => $rfConvocado,
                'situacao_especial' => $esp,
                'observacao' => null,
                'ordem' => $ordem,
            ];
            if ($paiCobre !== null) {
                $ultimo = array_key_last($componentes);
                $componentes[$ultimo]['media'] = null;
                $componentes[$ultimo]['media_final'] = null;
                $componentes[$ultimo]['situacao'] = 'coberta_mae';
                $componentes[$ultimo]['rotulo'] = '—';
                $componentes[$ultimo]['coberta_pela_mae'] = (string) $maesAluno[$paiCobre]['nome'];
            }
        }

        if ($maesAluno !== []) {
            $regraMae = CalculoResultadoService::regraDoCadastro(
                is_array($regra) ? $regra : [],
                $this->recuperacoesDa((int) ($regra['id'] ?? 0))
            );
            $numeroPeriodo = $this->periodoNumerado((string) ($periodo['tipo'] ?? ''), (int) ($periodo['numero'] ?? 0))
                ? (int) ($periodo['numero'] ?? 0)
                : 0;
            foreach ($maesAluno as $paiId => $mae) {
                $linhaMae = self::componenteDaMae(
                    (int) $paiId,
                    $mae,
                    $periodosDasPartes[$paiId] ?? [],
                    $regraMae,
                    $numeroPeriodo,
                    $freq['percentual']
                );
                if (is_numeric($linhaMae['media'])) {
                    $temNota = true;
                    $medias[] = (float) $linhaMae['media'];
                }
                $avisosLinha[] = self::avisoDaMae($mae);
                $pos = count($componentes);
                foreach ($componentes as $i => $c) {
                    if (($c['coberta_pela_mae'] ?? null) === $mae['nome']) {
                        $pos = $i;
                        break;
                    }
                }
                array_splice($componentes, $pos, 0, [$linhaMae]);
            }
            foreach (array_keys($componentes) as $i) {
                $componentes[$i]['ordem'] = $i + 1;
            }
        }

        // Item 2: a situação de antes do conselho fica guardada; a fila do conselho do ano lê dela.
        foreach (array_keys($componentes) as $i) {
            $componentes[$i]['situacao_antes_conselho'] = (string) ($componentes[$i]['situacao'] ?? '');
        }

        // A decisão do conselho muda só a situação, pela fonte única (D6). A nota final já está acima.
        // O tenant Colag fica com o comportamento anterior até decisão própria (Item 1, 10/12/2026).
        $efeitoConselho = null;
        if ((string) $conselhoResultado !== '' && !Boletim26ColagService::ativo()) {
            $freqMinAno = isset($regra['frequencia_minima']) && is_numeric($regra['frequencia_minima'])
                ? (float) $regra['frequencia_minima']
                : 75.0;
            $freqAno = isset($freq['percentual']) && is_numeric($freq['percentual']) ? (float) $freq['percentual'] : null;
            // Decisão 20: o trinco é o da lei (75% da frequência geral). Abaixo dele, só a aprovação
            // gravada com a liberação da escola (contraria_lei) vale. O mínimo maior da escola não trava.
            $contrariaLei = !empty($conselho['contraria_lei'][$alunoId]);
            $trincoAberto = !CalculoResultadoService::abaixoDaLei($freqAno) || $contrariaLei;
            $abaixoDaEscola = !empty($regra['usar_frequencia']) && $freqAno !== null && $freqAno < $freqMinAno;
            if ($contrariaLei && $conselhoResultado === 'aprovado_conselho') {
                $avisosLinha[] = 'Aprovado pelo conselho com frequência abaixo de ' . CalculoResultadoService::minimoLegalTexto() . '. ' . CalculoResultadoService::AVISO_LDB;
            }
            $codigos = [];
            foreach ($componentes as $i => $comp) {
                $codigos[$i] = (string) ($comp['situacao'] ?? '');
            }
            $efeitoConselho = CalculoResultadoService::aplicarDecisaoConselho($codigos, (string) $conselhoResultado, $trincoAberto, $abaixoDaEscola);
            foreach ($efeitoConselho['componentes'] as $i => $codigo) {
                if ($codigo !== $codigos[$i]) {
                    $componentes[$i]['situacao'] = $codigo;
                    $componentes[$i]['rotulo'] = $this->motor->rotuloSituacao($codigo, is_array($regra) ? $regra : null);
                }
            }
        }

        $mediaGeral = $medias !== [] ? round(array_sum($medias) / count($medias), 2) : null;
        $avaliado = $this->motor->avaliar([
            'media' => $mediaGeral,
            'tem_nota' => $temNota,
            'periodo_intermediario' => $this->periodoNumerado((string) ($periodo['tipo'] ?? ''), (int) ($periodo['numero'] ?? 0)),
            'frequencia_percentual' => $freq['percentual'],
            'situacao_matricula' => $situacaoSaida,
            'situacao_especial' => $especialGeral,
            'conselho' => $conselhoResultado === 'aprovado_conselho' && Boletim26ColagService::ativo(),
            'aluno_id' => $alunoId,
            'turma_id' => (int) $turma['id'],
            'data_inicio' => $periodo['inicio'],
            'data_fim' => $periodo['fim'],
        ], $regra);

        if ($conselhoResultado && $conselhoResultado !== 'manter' && $conselhoResultado !== 'aprovado_conselho') {
            // Ajuste 3: "Aprovado", "Recuperação" e "Transferido" não são decisão do conselho do ano;
            // as antigas ficam gravadas, sem efeito. O Colag fica com o comportamento anterior.
            $map = Boletim26ColagService::ativo() ? [
                'aprovado' => 'aprovado',
                'recuperacao' => 'recuperacao',
                'retido' => 'reprovado_rendimento',
                'transferido' => 'transferido',
            ] : ['retido' => 'reprovado_rendimento'];
            if (isset($map[$conselhoResultado])) {
                $avaliado['situacao'] = $map[$conselhoResultado];
                $avaliado['rotulo'] = $this->motor->rotuloSituacao($avaliado['situacao'], $regra);
            }
            if (($efeitoConselho['resultado'] ?? null) === 'retido') {
                $avaliado['rotulo'] = $this->motor->rotuloSituacao('retido', $regra);
            }
        }

        $conselhoDefinitivo = Boletim26ColagService::ativo()
            ? in_array((string) $conselhoResultado, ['aprovado', 'aprovado_conselho', 'retido', 'transferido'], true)
            : $conselhoResultado === 'retido';
        if (!$semCalculo && $especialGeral !== 'dispensado' && !$conselhoDefinitivo) {
            $sitReprovado = null;
            $sitProcessual = null;
            $temRecPass = false;
            $temSegue = false;
            foreach ($componentes as $comp) {
                $cs = (string) ($comp['situacao'] ?? '');
                if ($cs === 'reprovado_rendimento' || $cs === 'reprovado_frequencia') {
                    $sitReprovado = $cs;
                    break;
                }
                if ($cs === 'segue_periodo') {
                    $temSegue = true;
                }
                if ($sitProcessual === null && !FechamentoGates::situacaoPermiteHomologar($cs)) {
                    $sitProcessual = $cs;
                }
                if ($cs === 'aprovado_recuperacao') {
                    $temRecPass = true;
                }
            }
            if ($sitReprovado !== null) {
                $avaliado['situacao'] = $sitReprovado;
                $avaliado['rotulo'] = $this->motor->rotuloSituacao($sitReprovado, $regra);
            } elseif ($sitProcessual !== null) {
                $avaliado['situacao'] = $sitProcessual;
                $avaliado['rotulo'] = $this->motor->rotuloSituacao($sitProcessual, $regra);
            } elseif ($temSegue) {
                $avaliado['situacao'] = 'segue_periodo';
                $avaliado['rotulo'] = $this->motor->rotuloSituacao('segue_periodo', $regra);
            } elseif ($temRecPass && in_array((string) ($avaliado['situacao'] ?? ''), ['aprovado', 'recuperacao', 'exame_final', 'em_andamento', 'segue_periodo'], true)) {
                $avaliado['situacao'] = 'aprovado_recuperacao';
                $avaliado['rotulo'] = $this->motor->rotuloSituacao('aprovado_recuperacao', $regra);
            }
        }

        // O efeito só aprova com o trinco legal aberto (decisão 20); o mínimo maior da escola não trava.
        if (($efeitoConselho['resultado'] ?? null) === 'aprovado_conselho') {
            $avaliado['situacao'] = 'aprovado_conselho';
            $avaliado['rotulo'] = $this->motor->rotuloSituacao('aprovado_conselho', is_array($regra) ? $regra : null);
        }

        $status = 'em_andamento';
        $versaoProxima = 1;
        $usouSituacaoGravada = false;
        $persistidoHomologado = false;
        if (is_array($homolog)) {
            $status = (string) ($homolog['status'] ?? 'em_andamento');
            $persistidoHomologado = $status === 'homologado';
            $versaoProxima = (int) ($homolog['versao'] ?? 1);
            if ($status === 'reaberto') {
                $versaoProxima++;
            }
            $sitGravada = (string) ($homolog['situacao'] ?? '');
            if ($usarSnapshot && $status === 'homologado') {
                $avaliado['situacao'] = $sitGravada;
                $avaliado['rotulo'] = (string) ($homolog['rotulo'] ?? '');
                $avaliado['media_final'] = $homolog['media_final'];
                $usouSituacaoGravada = true;
                $temNota = true;
            } elseif (!$usarSnapshot && $status === 'homologado') {
                $status = 'reaberto';
                $versaoProxima++;
            }
            // Defeito 2 (decisão 19): no período, "Aprovado pelo Conselho" gravado por um conselho de
            // período não é resultado. O reaberto mostra o calculado; a decisão antiga fica como registro.
            $conselhoGravadoNoPeriodo = $sitGravada === 'aprovado_conselho'
                && $this->periodoNumerado((string) ($periodo['tipo'] ?? ''), (int) ($periodo['numero'] ?? 0))
                && !Boletim26ColagService::ativo()
                && PadraoEduca::ativo();
            if ($conselhoGravadoNoPeriodo && $status !== 'homologado') {
                $avisosLinha[] = 'Registro anterior: sem efeito no resultado (' . $this->motor->rotuloSituacao('aprovado_conselho', is_array($regra) ? $regra : null) . ')';
            }
            // Defeito 5 (decisão 10): a matrícula que saiu tem a situação da saída em qualquer
            // período; ela vem antes da situação gravada no período reaberto.
            if ($status !== 'homologado' && !$conselhoGravadoNoPeriodo && ($situacaoSaida === null || !PadraoEduca::ativo()) && FechamentoGates::situacaoPermiteHomologar($sitGravada)) {
                // Reaberto para re-homologar: mantém aprovado/reprovado já gravado.
                $avaliado['situacao'] = $sitGravada;
                $avaliado['rotulo'] = (string) ($homolog['rotulo'] !== null && $homolog['rotulo'] !== ''
                    ? $homolog['rotulo']
                    : $this->motor->rotuloSituacao($sitGravada, $regra));
                if (isset($homolog['media_final']) && is_numeric($homolog['media_final'])) {
                    $avaliado['media_final'] = (float) $homolog['media_final'];
                }
                $usouSituacaoGravada = true;
                $temNota = true;
            }
        }

        // Item 0-C: componente ativo sem nota não fecha o ano. A lista vem da fonte única.
        $faltamNotas = $temNota && !$semCalculo && $especialGeral !== 'dispensado' && !$usouSituacaoGravada
            ? self::componentesSemNota(['aluno' => $aluno, 'componentes' => $componentes, 'situacao' => (string) ($avaliado['situacao'] ?? '')])
            : [];
        if ($faltamNotas !== []) {
            $avaliado['situacao'] = 'notas_incompletas';
            $avaliado['rotulo'] = $this->motor->rotuloSituacao('notas_incompletas', is_array($regra) ? $regra : null);
        }

        $pendencias = [];
        $pendenciasCriticas = [];
        if (!empty($periodo['sem_datas']) && ($periodo['tipo'] ?? '') === 'ano') {
            $pendencias[] = 'Ano Letivo sem datas';
            $pendenciasCriticas[] = 'ano_letivo';
        }
        if ($config['exigir_notas'] && !$temNota && !$semCalculo && $especialGeral !== 'dispensado') {
            $pendencias[] = self::PENDENCIA_NOTAS;
            $pendenciasCriticas[] = 'notas';
        } elseif ($config['exigir_notas'] && $faltamNotas !== []) {
            $pendencias[] = 'Notas incompletas: ' . implode(', ', $faltamNotas);
            $pendenciasCriticas[] = 'notas';
        }
        if (!$semCalculo && !$persistidoHomologado) {
            $motivoFrequencia = FechamentoGates::pendenciaFrequencia($config, $freq['percentual'] ?? null);
            if ($motivoFrequencia !== null) {
                $pendencias[] = $motivoFrequencia;
                $pendenciasCriticas[] = 'frequencia';
            }
        }
        if ($config['exigir_conselho'] && empty($conselho['sessao_finalizada']) && !$semCalculo && !$usouSituacaoGravada) {
            $pendencias[] = 'Conselho pendente';
            $pendenciasCriticas[] = 'conselho';
        }
        if (!$semCalculo && $faltamNotas === [] && !FechamentoGates::situacaoPermiteHomologar((string) ($avaliado['situacao'] ?? ''))) {
            $pendencias[] = FechamentoGates::rotuloPendenciaProcessual((string) ($avaliado['situacao'] ?? ''));
            $pendenciasCriticas[] = 'recuperacao';
        }

        // Ajuste 1: no período não existe "Reprovado"; o nome sai da fonte única do período.
        $tipoPeriodo = (string) ($periodo['tipo'] ?? 'ano');
        $numeroPeriodo = (int) ($periodo['numero'] ?? 0);
        $avaliado['rotulo'] = self::rotuloDoResultado((string) ($avaliado['situacao'] ?? ''), (string) ($avaliado['rotulo'] ?? ''), $tipoPeriodo, $numeroPeriodo, is_array($regra) ? $regra : null);
        foreach ($componentes as $i => $comp) {
            if (isset($comp['rotulo'])) {
                $componentes[$i]['rotulo'] = self::rotuloDoResultado((string) ($comp['situacao'] ?? ''), (string) $comp['rotulo'], $tipoPeriodo, $numeroPeriodo, is_array($regra) ? $regra : null);
            }
        }

        return [
            'aluno' => $aluno,
            'turma' => $turma,
            'turma_id' => (int) $turma['id'],
            'periodo' => $periodo,
            'status' => $status,
            'resultado_id' => is_array($homolog) ? (int) $homolog['id'] : 0,
            'versao_proxima' => $versaoProxima,
            'homologado_em' => is_array($homolog) ? ($homolog['homologado_em'] ?? null) : null,
            'notas_completas' => $temNota,
            // Defeito 7 (decisão 10): quem saiu não tem "Notas incompletas"; a coluna mostra a saída.
            'notas_saida' => PadraoEduca::ativo() ? self::notasDaSaida($situacaoSaida) : null,
            'componentes' => $componentes,
            'frequencia' => $freq,
            'avisos' => $avisosLinha,
            'conselho' => [
                'sessao_id' => $conselho['sessao']['id'] ?? null,
                'resultado' => $conselhoResultado,
                'finalizado' => !empty($conselho['sessao_finalizada']),
            ],
            'avaliado' => $avaliado,
            'regra' => [
                'id' => (int) ($regra['id'] ?? ($avaliado['regra_id'] ?? 0)),
                'nome' => (string) ($regra['nome'] ?? ''),
                'versao' => (int) ($regra['versao'] ?? ($avaliado['regra_versao'] ?? 0)),
                'media_minima' => is_numeric($regra['media_minima'] ?? null)
                    ? (float) $regra['media_minima']
                    : (is_numeric($notas['nota_minima'] ?? null) ? (float) $notas['nota_minima'] : null),
                'frequencia_minima' => $regra['frequencia_minima'] ?? null,
                'usar_frequencia' => (int) ($regra['usar_frequencia'] ?? 0),
                'conselho_abaixo_ldb' => (int) ($regra['conselho_abaixo_ldb'] ?? 0),
                'situacoes_json' => $regra['situacoes_json'] ?? null,
                // Aviso de risco (decisão 21): a conta da média parcial e os limites da escola.
                'calculo' => CalculoResultadoService::regraDoCadastro(is_array($regra) ? $regra : []),
                'risco' => RiscoAcademicoService::limites(is_array($regra) ? $regra : []),
            ],
            'nota_minima' => is_numeric($notas['nota_minima'] ?? null) ? (float) $notas['nota_minima'] : null,
            'situacao' => $avaliado['situacao'],
            'rotulo' => $avaliado['rotulo'],
            'pendencias' => $pendencias,
            'pendencias_criticas' => $pendenciasCriticas,
            '_homologado' => $status === 'homologado',
            '_persistido_homologado' => $persistidoHomologado,
        ];
    }

    /**
     * @return array{tipo:string,numero:int,label:string,inicio:string,fim:string,ano_letivo:int}
     */
    public function resolverPeriodo(int $anoLetivo, string $periodoTipo, int $periodoNumero): array
    {
        if (!isset(ResultadoAcademico::PERIODO_TIPOS[$periodoTipo])) {
            $periodoTipo = 'ano';
        }
        $semDatas = false;
        if ($periodoTipo === 'ano') {
            $periodoNumero = 0;
            $cadastro = $this->datasDoAnoLetivo($anoLetivo);
            $intervalo = CalculoResultadoService::intervaloDoAnoLetivo(
                isset($cadastro['data_inicio']) ? (string) $cadastro['data_inicio'] : null,
                isset($cadastro['data_fim']) ? (string) $cadastro['data_fim'] : null,
                $anoLetivo
            );
            $inicio = $intervalo['inicio'];
            $fim = $intervalo['fim'];
            $semDatas = ($intervalo['origem'] ?? '') !== 'ano_letivo';
        } else {
            if (!class_exists('PeriodoLetivo', false)) {
            }
            $periodoNumero = max(1, min(PeriodoLetivo::quantidade($periodoTipo), $periodoNumero));
            $p = PeriodoLetivo::intervalo($anoLetivo, $periodoNumero, $periodoTipo);
            $inicio = $p['inicio'];
            $fim = $p['fim'];
        }

        return [
            'tipo' => $periodoTipo,
            'numero' => $periodoNumero,
            'label' => $this->periodoLabel($periodoTipo, $periodoNumero),
            'inicio' => $inicio,
            'fim' => $fim,
            'ano_letivo' => $anoLetivo,
            'sem_datas' => $semDatas,
        ];
    }

    /**
     * @return array{data_inicio?:string,data_fim?:string}
     */
    private function datasDoAnoLetivo(int $ano): array
    {
        if ($ano <= 0) {
            return [];
        }
        try {
            $row = $this->db->fetch(
                'SELECT data_inicio, data_fim FROM ano_letivo WHERE ano = :ano ORDER BY id DESC LIMIT 1',
                ['ano' => $ano]
            );
        } catch (\Throwable $e) {
            return [];
        }

        return is_array($row) ? $row : [];
    }

    /**
     * Início e fim do ano letivo cadastrado. Sem as duas datas, cai no ano civil.
     *
     * @return array{inicio:string,fim:string,origem:string}
     */
    public function intervaloAnual(int $ano): array
    {
        $cadastro = $this->datasDoAnoLetivo($ano);

        return CalculoResultadoService::intervaloDoAnoLetivo(
            isset($cadastro['data_inicio']) ? (string) $cadastro['data_inicio'] : null,
            isset($cadastro['data_fim']) ? (string) $cadastro['data_fim'] : null,
            $ano
        );
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function recuperacoesDa(int $regraId): array
    {
        if ($regraId <= 0) {
            return [];
        }
        if (isset($this->recuperacoesCache[$regraId])) {
            return $this->recuperacoesCache[$regraId];
        }
        try {
            $this->recuperacoesCache[$regraId] = (new \App\Modulos\RegrasAcademicas\Models\RecuperacaoConfig())->listarDaRegra($regraId);
        } catch (\Throwable $e) {
            $this->recuperacoesCache[$regraId] = [];
        }

        return $this->recuperacoesCache[$regraId];
    }

    /**
     * Contexto da regra de aprovação. O fechamento do ano não é um bimestre:
     * o tipo "ano" alcança a regra trimestral, bimestral ou semestral da turma.
     *
     * @param array<string,mixed> $turma
     * @param array<string,mixed> $periodo
     * @return array<string,mixed>
     */
    public static function contextoDaRegra(array $turma, int $anoLetivo, array $periodo, int $alunoId = 0): array
    {
        $tipo = strtolower(trim((string) ($periodo['tipo'] ?? '')));
        $numero = (int) ($periodo['numero'] ?? 0);
        if ($tipo === '' || $tipo === 'ano') {
            $tipo = 'ano';
            $numero = 0;
        }

        return [
            'ano_letivo' => $anoLetivo,
            'curso_id' => (int) ($turma['curso_novo_id'] ?? $turma['curso_id'] ?? 0) ?: null,
            'serie_id' => (int) ($turma['serie_id'] ?? 0) ?: null,
            'matriz_curricular_id' => (int) ($turma['matriz_curricular_id'] ?? 0) ?: null,
            'periodo_tipo' => $tipo,
            'periodo_numero' => $numero > 0 ? $numero : null,
            'aluno_id' => $alunoId,
            'turma_id' => (int) ($turma['id'] ?? 0),
        ];
    }

    /**
     * Compara o ano aberto com a nota que o boletim já gravou.
     * Homologado entra separado e não é proposta de alteração.
     * O tenant Colag não é calculado.
     *
     * @return array{abertas:list<array<string,mixed>>,homologadas:list<array<string,mixed>>}
     */
    public function simularAnoAberto(int $turmaId, int $ano): array
    {
        $vazio = ['abertas' => [], 'homologadas' => []];
        if (Boletim26ColagService::ativo() || $turmaId <= 0 || $ano <= 0) {
            return $vazio;
        }
        $homologados = [];
        try {
            $rows = $this->db->fetchAll(
                "SELECT aluno_id FROM resultado_academico
                  WHERE turma_id = :turma AND ano_letivo = :ano
                    AND periodo_tipo = 'ano' AND status = 'homologado'",
                ['turma' => $turmaId, 'ano' => $ano]
            );
            foreach ($rows ?: [] as $row) {
                $homologados[(int) ($row['aluno_id'] ?? 0)] = true;
            }
        } catch (\Throwable $e) {
            $homologados = [];
        }
        $nomes = [];
        try {
            $rows = $this->db->fetchAll(
                'SELECT a.id, a.nome
                   FROM alunos a
                   INNER JOIN matricula m ON m.aluno_id = a.id
                   INNER JOIN ano_letivo al ON al.id = m.ano_letivo_id
                  WHERE m.turma_id = :turma AND al.ano = :ano',
                ['turma' => $turmaId, 'ano' => $ano]
            );
            foreach ($rows ?: [] as $row) {
                $nomes[(int) ($row['id'] ?? 0)] = (string) ($row['nome'] ?? '');
            }
        } catch (\Throwable $e) {
            $nomes = [];
        }
        $notas = $this->notasDoBoletim($turmaId, $ano, 'ano', 0, false);
        $turmaRow = $this->db->fetch(
            'SELECT id, curso_novo_id, serie_id, matriz_curricular_id FROM turmas WHERE id = :id',
            ['id' => $turmaId]
        ) ?: ['id' => $turmaId];
        $regra = $this->motor->resolverRegra(self::contextoDaRegra($turmaRow, $ano, ['tipo' => 'ano', 'numero' => 0]));
        if (!is_array($regra) || (int) ($regra['id'] ?? 0) <= 0) {
            return [
                'abertas' => [[
                    'aluno_id' => 0,
                    'aluno' => '',
                    'componente' => '',
                    'campo' => 'regra',
                    'de' => '',
                    'para' => 'nao_encontrada',
                ]],
                'homologadas' => [],
            ];
        }
        $regraCalc = CalculoResultadoService::regraDoCadastro($regra, $this->recuperacoesDa((int) $regra['id']));
        $periodo = $this->resolverPeriodo($ano, 'ano', 0);
        $mapNova = [];
        $mapAntiga = [];
        try {
            foreach ($this->frequencia->alunosPercentual($turmaId, $periodo['inicio'], $periodo['fim']) as $item) {
                $mapNova[(int) ($item['aluno_id'] ?? 0)] = $item['percentual'] ?? null;
            }
            foreach ($this->frequencia->alunosPercentual($turmaId, sprintf('%04d-01-01', $ano), sprintf('%04d-12-31', $ano)) as $item) {
                $mapAntiga[(int) ($item['aluno_id'] ?? 0)] = $item['percentual'] ?? null;
            }
        } catch (\Throwable $e) {
            $mapNova = [];
            $mapAntiga = [];
        }
        $saida = $vazio;
        $freqVista = [];
        foreach ($notas['por_aluno'] as $alunoId => $comps) {
            $alunoId = (int) $alunoId;
            if (!is_array($comps)) {
                continue;
            }
            $lista = isset($homologados[$alunoId]) ? 'homologadas' : 'abertas';
            foreach ($comps as $comp) {
                if (!is_array($comp) || !is_numeric($comp['media'] ?? null)) {
                    continue;
                }
                $antiga = (float) $comp['media'];
                $nova = $antiga;
                $fechado = null;
                $periodos = is_array($comp['periodos'] ?? null) ? $comp['periodos'] : [];
                if ($periodos !== []) {
                    $fechado = NotaFinalSaida::doFechamento($regraCalc, $periodos, $comp['recuperacao'] ?? null);
                    if ($fechado['nf'] !== null) {
                        $nova = (float) $fechado['nf'];
                    }
                }
                $item = [
                    'aluno_id' => $alunoId,
                    'aluno' => $nomes[$alunoId] ?? '',
                    'componente' => (string) ($comp['nome'] ?? ''),
                    'campo' => 'nota_final',
                    'de' => $antiga,
                    'para' => $nova,
                ];
                if (abs($antiga - $nova) < 0.05) {
                    continue;
                }
                $saida[$lista][] = $item;
                if (is_array($fechado) && ($fechado['rotulo'] ?? '') !== '') {
                    $item['campo'] = 'situacao';
                    $item['de'] = '';
                    $item['para'] = (string) $fechado['rotulo'];
                    $saida[$lista][] = $item;
                }
            }
            if (isset($freqVista[$alunoId])) {
                continue;
            }
            $freqVista[$alunoId] = true;
            $deFreq = $mapAntiga[$alunoId] ?? null;
            $paraFreq = $mapNova[$alunoId] ?? null;
            if (!is_numeric($deFreq) || !is_numeric($paraFreq) || abs((float) $deFreq - (float) $paraFreq) < 0.1) {
                continue;
            }
            $saida[$lista][] = [
                'aluno_id' => $alunoId,
                'aluno' => $nomes[$alunoId] ?? '',
                'componente' => '',
                'campo' => 'frequencia',
                'de' => $deFreq,
                'para' => $paraFreq,
            ];
        }

        return $saida;
    }

    /**
     * @return array<string,mixed>
     */
    private function turma(int $turmaId): array
    {
        $row = $this->db->fetch(
            'SELECT * FROM turmas WHERE id = :id LIMIT 1',
            ['id' => $turmaId]
        );
        return $row ?: ['id' => $turmaId, 'nome' => 'Turma'];
    }

    private function contarChamadasPendentes(int $turmaId, string $inicio, string $fim): ?int
    {
        if ($turmaId <= 0 || $inicio === '' || $fim === '') {
            return null;
        }
        try {
            if ($this->frequencia instanceof \App\Modulos\Presenca\Services\FrequenciaOficialService) {
                // Item 6: horário de componente com lançamento do período não é chamada pendente.
                return count(\App\Modulos\Presenca\Services\FrequenciaOficialService::semCobertura(
                    $this->diario->slotsSemDiario($turmaId, $inicio, $fim, true, true),
                    $this->frequencia->coberturas($turmaId, $inicio, $fim)
                ));
            }
            return $this->diario->contarChamadasVencidas($turmaId, $inicio, $fim);
        } catch (\Throwable $e) {
            error_log('Não foi possível conferir as chamadas do período: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Itinerário e extra ficam no boletim complementar. A ata usa o boletim oficial.
     */
    private function sqlSoBoletimOficial(): string
    {
        try {
            $col = $this->db->fetch("SHOW COLUMNS FROM boletim_regras LIKE 'finalidade'");
            if ($col) {
                return " AND (r.finalidade IS NULL OR r.finalidade = '' OR r.finalidade = 'oficial')";
            }
        } catch (\Throwable $e) {
            return '';
        }

        return '';
    }

    /** Médias anuais publicadas antes do exame, por aluno e matéria. */
    public function mediasParaExame(int $turmaId, int $ano): array
    {
        $resultado = $this->notasDoBoletim($turmaId, $ano, 'ano', 0, true);
        $medias = [];
        foreach ($resultado['por_aluno'] as $aluno => $componentes) {
            foreach ($componentes as $item) {
                $materia = (int) ($item['materia_id'] ?? 0);
                if ($materia > 0 && !empty($item['memoria']) && is_numeric($item['media'] ?? null)) {
                    $medias[$aluno . '|' . $materia] = (float) $item['media'];
                }
            }
        }
        return $medias;
    }

    /**
     * @return array{componentes:list<array{id:?int,nome:string}>,por_aluno:array<int,array<string,array<string,mixed>>>,nota_minima:float}
     */
    private function notasDoBoletim(int $turmaId, int $anoLetivo, string $periodoTipo, int $periodoNumero, bool $somenteResumo = false, array $alunoIds = []): array
    {
        $vazio = ['componentes' => [], 'por_aluno' => [], 'nota_minima' => 6.0];
        if (!$this->model->tabelaExiste('boletim_resultados_gerados') || !$this->model->tabelaExiste('boletim_regras')) {
            return $vazio;
        }

        $params = ['turma_id' => $turmaId, 'ano_regra' => $anoLetivo, 'ano_matricula' => $anoLetivo];
        $periodoNumerado = $this->periodoNumerado($periodoTipo, $periodoNumero);
        $whereBim = '';
        if ($periodoNumerado) {
            // O boletim anual (bimestre vazio) guarda todos os períodos no mesmo JSON.
            $whereBim = ' AND (r.bimestre = :bimestre OR r.bimestre IS NULL OR r.bimestre = 0)';
            $params['bimestre'] = $periodoNumero;
        }
        $whereOficial = $this->sqlSoBoletimOficial();

        $rows = $this->db->fetchAll(
            "SELECT g.aluno_id, g.materia_id, g.materia_nome, g.media_final, g.notas_json,
                    g.regra_id, r.nota_minima_aprovacao, r.bimestre
             FROM boletim_resultados_gerados g
             INNER JOIN boletim_regras r ON r.id = g.regra_id
             INNER JOIN alunos a ON a.id = g.aluno_id
             WHERE g.preview = 0 AND g.vigente = 1 AND r.ano_letivo = :ano_regra {$whereBim} {$whereOficial}
               AND g.aluno_id IN (
                    SELECT m.aluno_id
                    FROM matricula m
                    INNER JOIN ano_letivo al ON al.id = m.ano_letivo_id
                    WHERE m.turma_id = :turma_id AND al.ano = :ano_matricula
                      AND m.status IN ('ativa', 'concluido', 'transferido')
               )
             ORDER BY g.updated_at DESC, g.ordem_linha ASC, g.id ASC",
            $params
        ) ?: [];

        $componentes = [];
        $vistosComp = [];
        $porAluno = [];
        $notaMinima = 6.0;
        $minimaDoPeriodo = null;
        $minimaAnual = null;
        $vistoCel = [];
        $vistoBim = [];
        $accAno = [];
        $snapshots = [];
        $agregarAno = !$periodoNumerado;
        foreach ($rows as $row) {
            $nome = trim((string) ($row['materia_nome'] ?? ''));
            if ($nome === '' || in_array($nome, ['—', '-', '–', 'Sem componente'], true)) {
                continue;
            }
            $chave = mb_strtolower($nome);
            if (!isset($vistosComp[$chave])) {
                $vistosComp[$chave] = true;
                $componentes[] = [
                    'id' => isset($row['materia_id']) && $row['materia_id'] !== null ? (int) $row['materia_id'] : null,
                    'nome' => $nome,
                ];
            }
            if (isset($row['nota_minima_aprovacao']) && is_numeric($row['nota_minima_aprovacao'])) {
                $bimDaLinha = (int) ($row['bimestre'] ?? 0);
                $valorMinimo = (float) $row['nota_minima_aprovacao'];
                if ($periodoNumerado && $bimDaLinha === $periodoNumero && $minimaDoPeriodo === null) {
                    $minimaDoPeriodo = $valorMinimo;
                } elseif ((!$periodoNumerado || $bimDaLinha < 1) && $minimaAnual === null) {
                    $minimaAnual = $valorMinimo;
                }
            }
            $alunoId = (int) $row['aluno_id'];
            $celKey = $alunoId . '|' . $chave;
            $camposNota = $this->extrairCamposNotaJson((string) ($row['notas_json'] ?? ''));
            $media = $row['media_final'];
            if ($media === null || $media === '') {
                $media = $camposNota['media'];
            }
            $cel = [
                'aluno_id' => $alunoId,
                'chave' => $chave,
                'nome' => $nome,
                'materia_id' => isset($row['materia_id']) && $row['materia_id'] !== null ? (int) $row['materia_id'] : null,
                'media' => is_numeric($media) ? (float) $media : null,
                'recuperacao' => $camposNota['recuperacao'],
                'media_antes_rec' => $camposNota['media_antes_rec'],
                'bimestre' => (int) ($row['bimestre'] ?? 0),
            ];
            if ($agregarAno) {
                $bimNumero = (int) ($row['bimestre'] ?? 0);
                if ($bimNumero < 1 || $bimNumero > 4) {
                    $this->guardarSnapshotAnual($snapshots, $row, $cel);
                    continue;
                }
                $bimKey = $celKey . '|' . $bimNumero;
                if (isset($vistoBim[$bimKey])) {
                    continue;
                }
                $vistoBim[$bimKey] = true;
                $accAno[$celKey][] = $cel;
                continue;
            }
            $bimNumero = (int) ($row['bimestre'] ?? 0);
            if ($bimNumero !== $periodoNumero) {
                $this->guardarSnapshotAnual($snapshots, $row, $cel);
                continue;
            }
            if (isset($vistoCel[$celKey])) {
                continue;
            }
            $vistoCel[$celKey] = true;
            $porAluno[$alunoId][$chave] = [
                'nome' => $nome,
                'materia_id' => $cel['materia_id'],
                'media' => $cel['media'],
                'recuperacao' => $cel['recuperacao'],
                'media_antes_rec' => $cel['media_antes_rec'],
            ];
        }

        $notaMinima = $minimaDoPeriodo ?? $minimaAnual ?? $notaMinima;

        if ($periodoNumerado) {
            $porAluno = $this->aplicarPeriodoDoSnapshot($porAluno, $snapshots, $anoLetivo, $periodoNumero, $alunoIds);
        } elseif ($agregarAno) {
            $porAluno = $this->agregarNotasAnuais($accAno, $notaMinima);
            // O painel pede só o resumo de todas as turmas. O demonstrativo Colag
            // é pesado e trava a lista; a ata e a turma pedem a média completa.
            if (!$somenteResumo && Boletim26ColagService::ativo()) {
                $porAluno = self::incluirAlunosSemBoletimGerado($porAluno, $alunoIds, $componentes);
                $porAluno = $this->aplicarMediasDoBoletimColag($porAluno, $turmaId, $anoLetivo);
            } elseif (!Boletim26ColagService::ativo()) {
                // Fora do Colag, o boletim anual vigente prevalece sobre a média bruta da ficha.
                $porAluno = $this->aplicarSnapshotAnual($porAluno, $snapshots, $anoLetivo, $alunoIds);
            }
        }

        return ['componentes' => $componentes, 'por_aluno' => $porAluno, 'nota_minima' => $notaMinima];
    }

    /**
     * @return array<int,bool>
     */
    private function idsPermitidosDaMatriz(int $matrizId): array
    {
        if ($matrizId <= 0) {
            return [];
        }
        if (isset($this->idsMatrizPermitidosCache[$matrizId])) {
            return $this->idsMatrizPermitidosCache[$matrizId];
        }
        if (!$this->model->tabelaExiste('matrizes_curriculares_componentes')) {
            return $this->idsMatrizPermitidosCache[$matrizId] = [];
        }

        try {
            $rows = $this->db->fetchAll(
                'SELECT materia_id
                   FROM matrizes_curriculares_componentes
                  WHERE matriz_id = :matriz_id',
                ['matriz_id' => $matrizId]
            ) ?: [];
        } catch (\Throwable $e) {
            return $this->idsMatrizPermitidosCache[$matrizId] = [];
        }

        $ids = [];
        foreach ($rows as $row) {
            $id = (int) ($row['materia_id'] ?? 0);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if ($ids === []) {
            return $this->idsMatrizPermitidosCache[$matrizId] = [];
        }

        try {
            $idsExpandidos = (new \App\Models\Education\ComponenteCurricular())->expandirIdsComFilhos(array_values($ids));
        } catch (\Throwable $e) {
            $idsExpandidos = array_values($ids);
        }

        $permitidos = [];
        foreach ($idsExpandidos as $idExpandido) {
            $idExpandido = (int) $idExpandido;
            if ($idExpandido > 0) {
                $permitidos[$idExpandido] = true;
            }
        }

        return $this->idsMatrizPermitidosCache[$matrizId] = $permitidos;
    }

    /**
     * @param array<int,bool> $idsPermitidosMatriz
     */
    private function materiaPermitidaNaMatriz(int $materiaId, array $idsPermitidosMatriz): bool
    {
        if ($idsPermitidosMatriz === []) {
            return true;
        }
        if ($materiaId <= 0) {
            return false;
        }

        return isset($idsPermitidosMatriz[$materiaId]);
    }

    /**
     * @param array{componentes:list<array{id:?int,nome:string}>,por_aluno:array<int,array<string,array<string,mixed>>>,nota_minima:float} $notas
     * @param array<int,bool> $idsPermitidosMatriz
     * @return array{componentes:list<array{id:?int,nome:string}>,por_aluno:array<int,array<string,array<string,mixed>>>,nota_minima:float}
     */
    private function filtrarNotasPorMatriz(array $notas, array $idsPermitidosMatriz): array
    {
        if ($idsPermitidosMatriz === []) {
            return $notas;
        }

        $componentesFiltrados = [];
        foreach ((array) ($notas['componentes'] ?? []) as $componente) {
            if (!is_array($componente)) {
                continue;
            }
            $materiaId = (int) ($componente['id'] ?? $componente['materia_id'] ?? 0);
            if ($this->materiaPermitidaNaMatriz($materiaId, $idsPermitidosMatriz)) {
                $componentesFiltrados[] = $componente;
            }
        }
        $notas['componentes'] = $componentesFiltrados;

        $porAlunoFiltrado = [];
        foreach ((array) ($notas['por_aluno'] ?? []) as $alunoId => $componentesAluno) {
            if (!is_array($componentesAluno)) {
                continue;
            }
            foreach ($componentesAluno as $chave => $celula) {
                if (!is_array($celula)) {
                    continue;
                }
                $materiaId = (int) ($celula['materia_id'] ?? 0);
                if ($this->materiaPermitidaNaMatriz($materiaId, $idsPermitidosMatriz)) {
                    $porAlunoFiltrado[(int) $alunoId][$chave] = $celula;
                }
            }
        }
        $notas['por_aluno'] = $porAlunoFiltrado;

        return $notas;
    }

    /**
     * O boletim anual não entra como um período a mais na média.
     *
     * @param array<string, array<string,mixed>> $snapshots
     * @param array<string,mixed> $row
     * @param array<string,mixed> $cel
     */
    private function guardarSnapshotAnual(array &$snapshots, array $row, array $cel): void
    {
        $chave = (string) ($cel['chave'] ?? '');
        $alunoId = (int) ($cel['aluno_id'] ?? 0);
        if ($chave === '' || $alunoId <= 0) {
            return;
        }
        $indice = $alunoId . '|' . $chave;
        $regraId = (int) ($row['regra_id'] ?? 0);
        $colunas = $this->colunasDaRegra($regraId);
        $notas = json_decode((string) ($row['notas_json'] ?? ''), true);
        $peso = is_array($notas) ? count($notas) : 0;
        $atual = $snapshots[$indice]['peso'] ?? -1;
        if ($peso < $atual) {
            return;
        }
        $snapshots[$indice] = [
            'cel' => $cel,
            'notas' => is_array($notas) ? $notas : [],
            'colunas' => $colunas,
            'peso' => $peso,
        ];
    }

    /**
     * @param array<int, array<string, array<string,mixed>>> $porAluno
     * @param array<string, array<string,mixed>> $snapshots
     * @return array<int, array<string, array<string,mixed>>>
     */
    private function aplicarSnapshotAnual(array $porAluno, array $snapshots, int $anoLetivo, array $alunoIds = []): array
    {
        if ($snapshots === []) {
            return $porAluno;
        }
        $comLinha = [];
        foreach ($snapshots as $item) {
            $comLinha[(int) ($item['cel']['aluno_id'] ?? 0)] = true;
        }
        $vida = new VidaEscolarService();
        $externas = [];
        foreach (array_unique(array_merge(array_keys($comLinha), array_map('intval', $alunoIds))) as $alunoId) {
            if ($alunoId > 0) {
                $externas[$alunoId] = $vida->notasExternasPorMateria($alunoId, $anoLetivo);
            }
        }

        return self::notasDoAnoComOrigem($porAluno, $snapshots, $alunoIds, $externas);
    }

    /**
     * Em que card do fechamento a situação do aluno entra. Só conta como aprovado quem tem
     * resultado calculado; aproveitamento sem nota, transferido, "Não compareceu" e
     * "Deixou de frequentar" ficam em "outros".
     */
    /** @var array<int,array<int,array<string,mixed>>> turma → aluno → situação na turma */
    private array $saidasPorTurma = [];

    /**
     * Situação do resultado para quem saiu da turma, pelo motivo da matrícula (TR/RM: transferido;
     * AB/DS/CA: desistente; FA: falecido; NC: não compareceu). Sem motivo em lugar nenhum:
     * "Saída sem motivo informado" (decisão 18), com pendência.
     */
    /**
     * Defeito 7 (decisão 10): o que a coluna "Notas" mostra para a matrícula que saiu, no lugar de
     * "Notas incompletas": o nome da situação da saída (Transferido, Falecido, Não compareceu, Saída
     * sem motivo informado). Desistência, abandono e cancelamento aparecem como "Deixou de frequentar".
     */
    public static function notasDaSaida(?string $situacaoSaida): ?string
    {
        if ($situacaoSaida === null || $situacaoSaida === '') {
            return null;
        }
        $situacao = $situacaoSaida === 'desistente' ? 'deixou_de_frequentar' : $situacaoSaida;

        return ResultadoAcademicoService::SITUACOES[$situacao] ?? ResultadoAcademicoService::SITUACOES['deixou_de_frequentar'];
    }

    private function situacaoDaSaida(int $turmaId, int $alunoId): string
    {
        if (!isset($this->saidasPorTurma[$turmaId])) {
            try {
                $this->saidasPorTurma[$turmaId] = (new \App\Dominio\Pessoas\Services\SituacaoNaTurma())->daTurma($turmaId);
            } catch (\Throwable $e) {
                $this->saidasPorTurma[$turmaId] = [];
            }
        }

        return \App\Dominio\Pessoas\Services\SituacaoNaTurma::situacaoDoResultado(
            $this->saidasPorTurma[$turmaId][$alunoId]['motivo'] ?? null
        );
    }

    /**
     * Escola sem o padrão Educa (escopo do Item 2): o nome no período como era antes da decisão 23
     * (ajuste 1 da volta 1): só "Reprovado"/"Retido" viram "Abaixo da média no período" e a
     * reprovação por frequência vira "Frequência abaixo do mínimo no período".
     *
     * @param array<string,mixed>|null $regra
     */
    private static function rotuloDoResultadoSemPadraoEduca(string $codigo, string $rotulo, string $tipo, int $numero, ?array $regra): string
    {
        if ($tipo === 'ano' || $numero <= 0) {
            return $rotulo;
        }
        $chave = null;
        if ($codigo === 'segue_periodo') {
            if (ResultadoAcademicoService::rotuloDoCodigo('segue_periodo', $regra) !== ResultadoAcademicoService::SITUACOES['segue_periodo']) {
                return $rotulo;
            }
            $chave = 'abaixo_media_periodo';
        } elseif (in_array($codigo, ['reprovado_rendimento', 'retido', 'reprovado', 'sem_rf'], true)) {
            $chave = 'abaixo_media_periodo';
        } elseif (in_array($codigo, ['reprovado_frequencia', 'reprovado_freq', 'retido_freq'], true)) {
            $chave = 'frequencia_abaixo_periodo';
        }
        if ($chave === null) {
            return $rotulo;
        }
        $proprio = ResultadoAcademicoService::rotuloDoCodigo($chave, $regra);

        return $proprio !== $chave ? $proprio : self::ROTULOS_NO_PERIODO[$chave];
    }

    /** Cartão "Frequência abaixo do mínimo no período": só no período e só com o padrão Educa. */
    public static function temCartaoDeFrequenciaNoPeriodo(string $tipo, int $numero): bool
    {
        return PadraoEduca::ativo() && self::chaveNoPeriodo('reprovado_frequencia', $tipo, $numero) !== null;
    }

    /**
     * Defeito 8: os cartões de resultado do fechamento, um por nome que a linha mostra. No período
     * são os nomes da decisão 23 (rotuloDoResultado), cada um com o seu grupo de grupoDoResumo();
     * no ano, Aprovados e Reprovados. A tela da turma desenha esta lista; não monta a sua.
     *
     * @param array<string,int> $resumo
     * @param array<string,mixed>|null $regra
     * @return list<array{rotulo:string,valor:int,classe:string}>
     */
    public static function cartoesDoResultado(array $resumo, string $tipo, int $numero, ?array $regra = null): array
    {
        $noPeriodo = PadraoEduca::ativo() && self::chaveNoPeriodo('aprovado', $tipo, $numero) !== null;
        $cartoes = [[
            'rotulo' => self::rotuloDoResultado('aprovado', 'Aprovados', $tipo, $numero, $regra),
            'valor' => (int) ($resumo['aprovados'] ?? 0),
            'classe' => 'text-emerald-700',
        ]];
        if ($noPeriodo) {
            $cartoes[] = [
                'rotulo' => self::rotuloDoResultado('aprovado_recuperacao', '', $tipo, $numero, $regra),
                'valor' => (int) ($resumo['aprovados_recuperacao'] ?? 0),
                'classe' => 'text-emerald-700',
            ];
        }
        $cartoes[] = [
            'rotulo' => self::rotuloDoResultado('reprovado', 'Reprovados', $tipo, $numero, $regra),
            'valor' => (int) ($resumo['reprovados'] ?? 0),
            'classe' => 'text-rose-700',
        ];
        if (self::temCartaoDeFrequenciaNoPeriodo($tipo, $numero)) {
            $cartoes[] = [
                'rotulo' => self::rotuloDoResultado('reprovado_frequencia', '', $tipo, $numero, $regra),
                'valor' => (int) ($resumo['frequencia_periodo'] ?? 0),
                'classe' => 'text-rose-700',
            ];
        }
        return $cartoes;
    }

    public static function grupoDoResumo(string $situacao, string $tipo = 'ano', int $numero = 0): string
    {
        // Defeito 1: no período o cartão conta pelo mesmo grupo que dá o nome da linha.
        // Escola sem o padrão Educa: os cartões como eram (só pela situação).
        $chave = PadraoEduca::ativo() ? self::chaveNoPeriodo($situacao, $tipo, $numero) : null;
        if ($chave !== null) {
            // Defeito 8: cada nome do período tem o seu cartão ("após recuperação" separado).
            return match ($chave) {
                'atingiu_media_periodo' => 'aprovados',
                'atingiu_media_apos_recuperacao' => 'aprovados_recuperacao',
                'abaixo_media_periodo' => 'reprovados',
                default => 'frequencia_periodo',
            };
        }
        return match ($situacao) {
            'aprovado', 'aprovado_recuperacao', 'aprovado_conselho' => 'aprovados',
            'reprovado_rendimento', 'reprovado_frequencia' => 'reprovados',
            'recuperacao', 'exame_final' => 'recuperacao',
            default => 'outros',
        };
    }

    /**
     * Só leitura. Quem, nas turmas ativas do ano, ainda não homologado e sem a pendência de
     * notas de hoje, passa a ter "Notas incompletas" pela regra do componente sem nota
     * (Item 0-C, 10/12/2026). Usa a mesma prévia do fechamento; não grava nada.
     *
     * @return array{ano_letivo:int,turmas_abertas:int,alunos_abertos:int,novos:list<array<string,mixed>>,erros:list<array{turma:string,erro:string}>}
     */
    public function contagemComponenteSemNota(int $anoLetivo): array
    {
        $out = ['ano_letivo' => $anoLetivo, 'turmas_abertas' => 0, 'alunos_abertos' => 0, 'novos' => [], 'erros' => []];
        foreach ($this->model->turmasAtivas($anoLetivo) as $turma) {
            $turmaId = (int) ($turma['id'] ?? 0);
            if ($turmaId <= 0) {
                continue;
            }
            try {
                $preview = $this->previewTurma($turmaId, $anoLetivo, 'ano', 0, false);
            } catch (\Throwable $e) {
                $out['erros'][] = ['turma' => (string) ($turma['nome'] ?? ('#' . $turmaId)), 'erro' => $e->getMessage()];
                continue;
            }
            $abertos = 0;
            foreach ((array) ($preview['linhas'] ?? []) as $linha) {
                if (($linha['status'] ?? '') === 'homologado' || !empty($linha['_persistido_homologado'])) {
                    continue;
                }
                $abertos++;
                if (in_array('notas', (array) ($linha['pendencias_criticas'] ?? []), true)) {
                    continue;
                }
                $faltam = self::componentesSemNota($linha);
                if ($faltam === []) {
                    continue;
                }
                $aluno = (array) ($linha['aluno'] ?? []);
                $out['novos'][] = [
                    'turma_id' => $turmaId,
                    'turma' => (string) ($turma['nome'] ?? ''),
                    'aluno_id' => (int) ($aluno['id'] ?? 0),
                    'aluno' => (string) ($aluno['nome'] ?? ''),
                    'rotulo_hoje' => (string) ($linha['rotulo'] ?? ''),
                    'componentes' => $faltam,
                ];
            }
            if ($abertos > 0) {
                $out['turmas_abertas']++;
                $out['alunos_abertos'] += $abertos;
            }
        }

        return $out;
    }

    /**
     * Mães que têm nota de origem para este aluno.
     *
     * @param array<int,array{nome:string,modo:string,partes:list<int>}> $maes
     * @param array<int,array<int,float>> $externasAluno matéria → período → nota
     * @return array<int,array{nome:string,modo:string,partes:list<int>,origem:array<int,float>}>
     */
    public static function maesComOrigem(array $maes, array $externasAluno): array
    {
        $out = [];
        foreach ($maes as $paiId => $mae) {
            $origem = is_array($externasAluno[(int) $paiId] ?? null) ? $externasAluno[(int) $paiId] : [];
            if ($origem === [] || !is_array($mae) || empty($mae['partes'])) {
                continue;
            }
            ksort($origem);
            $out[(int) $paiId] = [
                'nome' => (string) ($mae['nome'] ?? 'Componente'),
                'modo' => (string) ($mae['modo'] ?? 'media') === 'soma' ? 'soma' : 'media',
                'partes' => array_values(array_map('intval', (array) $mae['partes'])),
                'origem' => array_map('floatval', $origem),
            ];
        }

        return $out;
    }

    /**
     * Aviso da linha do aluno com nota de origem na matéria-mãe: diz a fórmula da linha de
     * grupo que combina as partes (decisão 9) e pede conferência quando ela é soma.
     *
     * @param array{nome:string,modo:string} $mae
     */
    public static function avisoDaMae(array $mae): string
    {
        $base = $mae['nome'] . ': nota da escola de origem na matéria-mãe; nos períodos lançados aqui, a matéria-mãe ';
        if (($mae['modo'] ?? 'media') === 'soma') {
            return $base . 'é a SOMA das partes, pela linha de grupo do boletim. Confira se essa é a fórmula da escola antes de homologar.';
        }

        return $base . 'é a média das partes, pela linha de grupo do boletim.';
    }

    /**
     * Períodos da matéria-mãe: a nota de origem onde a escola de origem informou (decisão 8);
     * nos outros, a combinação das partes lançadas aqui, pela fórmula da linha de grupo
     * (média ou soma, decisão 9). Período sem origem e sem todas as partes fica de fora.
     *
     * @param array<int,float> $origem
     * @param list<array<int,array<string,mixed>>> $periodosPartes
     * @param array<string,mixed> $regraCalc
     * @return array<int,array{mt:float,rec:null}>
     */
    public static function periodosDaMae(array $origem, array $periodosPartes, string $modo, array $regraCalc): array
    {
        $numeros = array_keys($origem);
        foreach ($periodosPartes as $per) {
            $numeros = array_merge($numeros, array_keys($per));
        }
        $total = max((int) ($regraCalc['periodos'] ?? 0), $numeros !== [] ? max($numeros) : 0);
        $out = [];
        for ($p = 1; $p <= $total; $p++) {
            if (isset($origem[$p]) && is_numeric($origem[$p])) {
                $out[$p] = ['mt' => (float) $origem[$p], 'rec' => null];
                continue;
            }
            if ($periodosPartes === []) {
                continue;
            }
            $valores = [];
            foreach ($periodosPartes as $per) {
                $cel = $per[$p] ?? null;
                if (!is_array($cel) || !is_numeric($cel['mt'] ?? null)) {
                    $valores = null;
                    break;
                }
                $mf = CalculoResultadoService::fecharMedias($regraCalc, [$p => $cel], null)['mf'][$p] ?? null;
                $valores[] = is_numeric($mf) ? (float) $mf : (float) $cel['mt'];
            }
            if ($valores === null || $valores === []) {
                continue;
            }
            $soma = array_sum($valores);
            $out[$p] = ['mt' => $modo === 'soma' ? $soma : $soma / count($valores), 'rec' => null];
        }

        return $out;
    }

    /**
     * Linha da matéria-mãe na prévia (decisões 8 e 9): a mãe decide o componente no ano, pela
     * mesma conta das outras matérias (CalculoResultadoService). Ano sem todos os períodos da
     * mãe fica sem nota ("Não avaliado") e cai na pendência.
     *
     * @param array{nome:string,modo:string,partes:list<int>,origem:array<int,float>} $mae
     * @param list<array<int,array<string,mixed>>> $periodosPartes
     * @param array<string,mixed> $regraCalc
     * @return array<string,mixed>
     */
    public static function componenteDaMae(int $paiId, array $mae, array $periodosPartes, array $regraCalc, int $numeroPeriodo, mixed $frequencia): array
    {
        $periodos = self::periodosDaMae($mae['origem'], $periodosPartes, $mae['modo'], $regraCalc);
        $total = (int) ($regraCalc['periodos'] ?? 0);
        $fechado = ['ma' => null, 'nf' => null, 'mf' => [], 'mt' => [], 'convocado' => false, 'codigo' => 'nao_avaliado', 'rotulo' => 'Não avaliado'];
        if ($numeroPeriodo > 0) {
            if (isset($periodos[$numeroPeriodo])) {
                $fechado = NotaFinalSaida::doFechamento($regraCalc, [$numeroPeriodo => $periodos[$numeroPeriodo]], null) + $fechado;
            }
        } elseif ($periodos !== [] && ($total <= 0 || count($periodos) >= $total)) {
            $fechado = CalculoResultadoService::fecharMedias($regraCalc, $periodos, null);
        }

        return [
            'materia_id' => $paiId,
            'materia_nome' => $mae['nome'],
            'carga_horaria' => null,
            'media' => $fechado['ma'],
            'recuperacao' => null,
            'memoria' => '',
            'media_final' => $fechado['nf'],
            'faltas' => null,
            'frequencia_percentual' => null,
            'frequencia_decisao' => $frequencia,
            'situacao' => $fechado['nf'] !== null ? (string) $fechado['codigo'] : 'nao_avaliado',
            'rotulo' => $fechado['nf'] !== null ? (string) $fechado['rotulo'] : 'Não avaliado',
            'periodos' => $periodos,
            'medias_periodo' => is_array($fechado['mf'] ?? null) ? $fechado['mf'] : [],
            'mts_periodo' => is_array($fechado['mt'] ?? null) ? $fechado['mt'] : [],
            'rf_convocado' => !empty($fechado['convocado']),
            'situacao_especial' => null,
            'observacao' => null,
            'ordem' => 0,
            'materia_mae' => true,
            'origem_mae' => array_keys($mae['origem']),
        ];
    }

    /**
     * Junta às notas da turma as matérias-mãe das partes da matriz (pai_id do cadastro), com a
     * fórmula da linha de grupo do boletim, e as notas de origem dos alunos com nota numa mãe.
     *
     * @param array<string,mixed> $notas
     * @param list<int> $alunoIds
     * @return array<string,mixed>
     */
    private function incluirMateriasMae(array $notas, array $alunoIds, int $anoLetivo): array
    {
        $notas['maes'] = [];
        $notas['externas'] = [];
        if (Boletim26ColagService::ativo()) {
            return $notas;
        }
        $idsTurma = [];
        foreach ((array) ($notas['componentes'] ?? []) as $comp) {
            $mid = (int) ($comp['id'] ?? $comp['materia_id'] ?? 0);
            if ($mid > 0) {
                $idsTurma[$mid] = true;
            }
        }
        if ($idsTurma === []) {
            return $notas;
        }
        try {
            $paiPorFilho = (new \App\Dominio\Escola\Models\ComponenteCurricular())->mapaPaiPorFilho();
        } catch (\Throwable $e) {
            return $notas;
        }
        $partesPorPai = [];
        foreach ($paiPorFilho as $filho => $pai) {
            if (isset($idsTurma[(int) $filho]) && (int) $pai > 0 && !isset($idsTurma[(int) $pai])) {
                $partesPorPai[(int) $pai][] = (int) $filho;
            }
        }
        if ($partesPorPai === []) {
            return $notas;
        }
        $vida = new VidaEscolarService();
        $externas = [];
        $comMae = [];
        foreach ($alunoIds as $alunoId) {
            $alunoId = (int) $alunoId;
            if ($alunoId <= 0) {
                continue;
            }
            $ext = $vida->notasExternasPorMateria($alunoId, $anoLetivo);
            foreach (array_keys($partesPorPai) as $pai) {
                if (!empty($ext[$pai])) {
                    $externas[$alunoId] = $ext;
                    $comMae[$pai] ??= $alunoId;
                }
            }
        }
        if ($comMae === []) {
            return $notas;
        }
        $nomes = [];
        try {
            $ids = array_keys($comMae);
            $marcas = implode(',', array_fill(0, count($ids), '?'));
            foreach ($this->db->fetchAll("SELECT id, nome FROM materias WHERE id IN ($marcas)", $ids) ?: [] as $row) {
                $nomes[(int) $row['id']] = (string) $row['nome'];
            }
        } catch (\Throwable $e) {
        }
        foreach ($comMae as $pai => $alunoRef) {
            $notas['maes'][$pai] = [
                'nome' => $nomes[$pai] ?? ('Matéria #' . $pai),
                'modo' => $vida->modoDaLinhaDeGrupo($alunoRef, $anoLetivo, $partesPorPai[$pai]),
                'partes' => $partesPorPai[$pai],
            ];
        }
        $notas['externas'] = $externas;

        return $notas;
    }

    /**
     * Componentes ativos da linha da prévia sem nota no ano. Fonte única da pendência
     * "Notas incompletas" e da contagem do painel (Item 0-C, 10/12/2026).
     *
     * Fica fora: o componente dispensado; o aluno transferido; e a situação que não tem
     * cálculo (transferência, "Não compareceu", "Deixou de frequentar"), no aluno ou no componente.
     *
     * @param array<string,mixed> $linha linha de montarLinhaPreview
     * @return list<string> nomes, na ordem da linha
     */
    public static function componentesSemNota(array $linha): array
    {
        if (!empty(($linha['aluno'] ?? [])['transferido'])) {
            return [];
        }
        // Matrícula desistente/cancelada/evadida é o mesmo caso de "Deixou de frequentar".
        $situacaoAluno = strtolower(trim((string) ($linha['situacao'] ?? '')));
        if ($situacaoAluno === 'desistente' || CalculoResultadoService::situacaoSemCalculo($situacaoAluno)) {
            return [];
        }
        $faltam = [];
        foreach ((array) ($linha['componentes'] ?? []) as $comp) {
            if (!is_array($comp)) {
                continue;
            }
            $esp = $comp['situacao_especial'] ?? null;
            $esp = is_string($esp) ? $esp : null;
            if ($esp === 'dispensado' || CalculoResultadoService::situacaoSemCalculo($esp)) {
                continue;
            }
            // Parte coberta pela nota de origem da matéria-mãe (decisões 8 e 9).
            if (!empty($comp['coberta_pela_mae'])) {
                continue;
            }
            if (is_numeric($comp['media'] ?? null) || is_numeric($comp['media_final'] ?? null)) {
                continue;
            }
            $faltam[] = (string) ($comp['materia_nome'] ?? 'Componente');
        }

        return $faltam;
    }

    /**
     * Células do ano de cada aluno, pela mesma leitura do boletim (LeituraCicloAnual), com as
     * notas da escola de origem no lugar das internas dos períodos em que o aluno não estava aqui.
     * Quem chegou transferido e ainda não tem linha no boletim desta escola usa o layout do
     * componente da turma e só as notas de origem: a nota é calculada e a pendência sai.
     *
     * @param array<int, array<string, array<string,mixed>>> $porAluno
     * @param array<string, array<string,mixed>> $snapshots
     * @param list<int> $alunoIds alunos da turma
     * @param array<int, array<int, array<int, float>>> $externas aluno → matéria → período → nota
     * @return array<int, array<string, array<string,mixed>>>
     */
    public static function notasDoAnoComOrigem(array $porAluno, array $snapshots, array $alunoIds, array $externas): array
    {
        $layouts = [];
        foreach ($snapshots as $item) {
            $cel = is_array($item['cel'] ?? null) ? $item['cel'] : [];
            $alunoId = (int) ($cel['aluno_id'] ?? 0);
            $chave = (string) ($cel['chave'] ?? '');
            $materiaId = (int) ($cel['materia_id'] ?? 0);
            if ($alunoId <= 0 || $chave === '') {
                continue;
            }
            $colunas = is_array($item['colunas'] ?? null) ? $item['colunas'] : [];
            $layouts[$chave] ??= ['cel' => $cel, 'colunas' => $colunas];
            $ext = $materiaId > 0 && is_array($externas[$alunoId][$materiaId] ?? null) ? $externas[$alunoId][$materiaId] : [];
            $notasItem = is_array($item['notas'] ?? null) ? $item['notas'] : [];
            $lido = LeituraCicloAnual::resumir($notasItem, $colunas, $ext);
            if ($lido['media'] === null && isset($porAluno[$alunoId][$chave]['media']) && is_numeric($porAluno[$alunoId][$chave]['media'])) {
                continue;
            }
            $porAluno[$alunoId][$chave] = [
                'nome' => (string) ($cel['nome'] ?? 'Componente'),
                'materia_id' => $materiaId > 0 ? $materiaId : ($cel['materia_id'] ?? null),
                'media' => $lido['media'],
                'recuperacao' => $lido['recuperacao'],
                'media_antes_rec' => $lido['recuperacao'] !== null ? $lido['media'] : null,
                'memoria' => $lido['memoria'],
                'periodos' => LeituraCicloAnual::periodosParaCalculo($notasItem, $colunas, $ext),
            ];
        }

        foreach ($alunoIds as $alunoId) {
            $alunoId = (int) $alunoId;
            foreach ($layouts as $chave => $layout) {
                $atual = $porAluno[$alunoId][$chave] ?? null;
                if (is_array($atual) && (is_numeric($atual['media'] ?? null) || !empty($atual['periodos']))) {
                    continue;
                }
                $materiaId = (int) ($layout['cel']['materia_id'] ?? 0);
                $ext = $materiaId > 0 && is_array($externas[$alunoId][$materiaId] ?? null) ? $externas[$alunoId][$materiaId] : [];
                if ($ext === []) {
                    continue;
                }
                $periodos = LeituraCicloAnual::periodosParaCalculo([], $layout['colunas'], $ext);
                if ($periodos === []) {
                    continue;
                }
                $lido = LeituraCicloAnual::resumir([], $layout['colunas'], $ext);
                $porAluno[$alunoId][$chave] = [
                    'nome' => (string) ($layout['cel']['nome'] ?? 'Componente'),
                    'materia_id' => $materiaId,
                    'media' => $lido['media'],
                    'recuperacao' => null,
                    'media_antes_rec' => null,
                    'memoria' => $lido['memoria'],
                    'periodos' => $periodos,
                ];
            }
        }

        return $porAluno;
    }

    /**
     * No fechamento de um período, a média vem da coluna daquele período e da recuperação dele.
     *
     * @param array<int, array<string, array<string,mixed>>> $porAluno
     * @param array<string, array<string,mixed>> $snapshots
     * @return array<int, array<string, array<string,mixed>>>
     */
    private function aplicarPeriodoDoSnapshot(array $porAluno, array $snapshots, int $anoLetivo, int $periodoNumero, array $alunoIds = []): array
    {
        if ($snapshots === []) {
            return $porAluno;
        }
        $vida = new VidaEscolarService();
        $cache = [];
        foreach ($snapshots as $item) {
            $cel = is_array($item['cel'] ?? null) ? $item['cel'] : [];
            $alunoId = (int) ($cel['aluno_id'] ?? 0);
            $chave = (string) ($cel['chave'] ?? '');
            $materiaId = (int) ($cel['materia_id'] ?? 0);
            if ($alunoId <= 0 || $chave === '') {
                continue;
            }
            if (isset($porAluno[$alunoId][$chave]['media']) && is_numeric($porAluno[$alunoId][$chave]['media'])) {
                continue;
            }
            if (!isset($cache[$alunoId])) {
                $cache[$alunoId] = $vida->notasExternasPorMateria($alunoId, $anoLetivo);
            }
            $externas = $materiaId > 0 && isset($cache[$alunoId][$materiaId]) && is_array($cache[$alunoId][$materiaId])
                ? $cache[$alunoId][$materiaId]
                : [];
            $lido = LeituraCicloAnual::doPeriodo(
                is_array($item['notas'] ?? null) ? $item['notas'] : [],
                is_array($item['colunas'] ?? null) ? $item['colunas'] : [],
                $periodoNumero,
                $externas
            );
            if ($lido['media'] === null && $lido['recuperacao'] === null) {
                continue;
            }
            $porAluno[$alunoId][$chave] = [
                'nome' => (string) ($cel['nome'] ?? 'Componente'),
                'materia_id' => $materiaId > 0 ? $materiaId : ($cel['materia_id'] ?? null),
                'media' => $lido['media'],
                'recuperacao' => $lido['recuperacao'],
                'media_antes_rec' => $lido['recuperacao'] !== null ? $lido['media'] : null,
                'memoria' => $lido['memoria'],
            ];
        }

        // Quem chegou transferido e não tem linha no boletim: a nota de origem do período.
        $layouts = [];
        foreach ($snapshots as $item) {
            $chave = (string) ($item['cel']['chave'] ?? '');
            if ($chave !== '') {
                $layouts[$chave] ??= $item;
            }
        }
        foreach ($alunoIds as $alunoId) {
            $alunoId = (int) $alunoId;
            foreach ($layouts as $chave => $item) {
                if ($alunoId <= 0 || isset($porAluno[$alunoId][$chave]['media']) && is_numeric($porAluno[$alunoId][$chave]['media'])) {
                    continue;
                }
                $materiaId = (int) ($item['cel']['materia_id'] ?? 0);
                if ($materiaId <= 0) {
                    continue;
                }
                if (!isset($cache[$alunoId])) {
                    $cache[$alunoId] = $vida->notasExternasPorMateria($alunoId, $anoLetivo);
                }
                $ext = is_array($cache[$alunoId][$materiaId] ?? null) ? $cache[$alunoId][$materiaId] : [];
                if (!isset($ext[$periodoNumero])) {
                    continue;
                }
                $lido = LeituraCicloAnual::doPeriodo([], is_array($item['colunas'] ?? null) ? $item['colunas'] : [], $periodoNumero, $ext);
                if ($lido['media'] === null) {
                    continue;
                }
                $porAluno[$alunoId][$chave] = [
                    'nome' => (string) ($item['cel']['nome'] ?? 'Componente'),
                    'materia_id' => $materiaId,
                    'media' => $lido['media'],
                    'recuperacao' => null,
                    'media_antes_rec' => null,
                    'memoria' => $lido['memoria'],
                ];
            }
        }

        return $porAluno;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function colunasDaRegra(int $regraId): array
    {
        if ($regraId <= 0) {
            return [];
        }
        if (isset($this->colunasRegraCache[$regraId])) {
            return $this->colunasRegraCache[$regraId];
        }
        $rows = $this->db->fetchAll(
            'SELECT codigo, nome, source_type, config_json
             FROM boletim_componentes
             WHERE regra_id = :id
             ORDER BY ordem ASC, id ASC',
            ['id' => $regraId]
        ) ?: [];
        $colunas = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $cfg = json_decode((string) ($row['config_json'] ?? ''), true);
            $layout = is_array($cfg['layout'] ?? null) ? $cfg['layout'] : [];
            $colunas[] = [
                'codigo' => (string) ($row['codigo'] ?? ''),
                'nome' => (string) ($row['nome'] ?? ''),
                'source_type' => (string) ($row['source_type'] ?? ''),
                'layout_group' => (string) ($layout['group'] ?? ($cfg['layout_group'] ?? '')),
                'layout_type' => (string) ($layout['type'] ?? ($cfg['layout_type'] ?? '')),
            ];
        }
        $this->colunasRegraCache[$regraId] = $colunas;

        return $colunas;
    }

    /**
     * Ano letivo: média dos bimestres por componente; rec do último bimestre que tiver.
     *
     * @param array<string, list<array<string,mixed>>> $accAno
     * @return array<int, array<string, array<string,mixed>>>
     */
    private function agregarNotasAnuais(array $accAno, float $notaMinima): array
    {
        $porAluno = [];
        foreach ($accAno as $itens) {
            if ($itens === []) {
                continue;
            }
            usort($itens, static fn ($a, $b) => ((int) ($a['bimestre'] ?? 0)) <=> ((int) ($b['bimestre'] ?? 0)));
            $medias = [];
            $rec = null;
            foreach ($itens as $cel) {
                if (isset($cel['media']) && is_numeric($cel['media'])) {
                    $medias[] = (float) $cel['media'];
                }
                if (isset($cel['recuperacao']) && is_numeric($cel['recuperacao'])) {
                    $rec = (float) $cel['recuperacao'];
                }
            }
            $primeiro = $itens[0];
            $alunoId = (int) ($primeiro['aluno_id'] ?? 0);
            $chave = (string) ($primeiro['chave'] ?? '');
            if ($alunoId <= 0 || $chave === '') {
                continue;
            }
            $mediaAnual = $medias !== []
                ? self::abreviarMediaAnual(array_sum($medias) / count($medias))
                : null;
            $recAno = ($mediaAnual !== null && $mediaAnual < $notaMinima) ? $rec : null;
            $porAluno[$alunoId][$chave] = [
                'nome' => (string) ($primeiro['nome'] ?? 'Componente'),
                'materia_id' => $primeiro['materia_id'] ?? null,
                'media' => $mediaAnual,
                'recuperacao' => $recAno,
                'media_antes_rec' => $recAno !== null ? $mediaAnual : null,
            ];
        }
        return $porAluno;
    }

    /**
     * Colag: a coluna Média do boletim abrevia para 0 ou 5 (6,125 → 6,0, 6,625 → 6,5).
     */
    public static function abreviarMediaAnual(float $media): float
    {
        if (!Boletim26ColagService::ativo()) {
            return round($media, 2);
        }

        return self::abreviarParaMeioPonto($media);
    }

    public static function abreviarParaMeioPonto(float $media): float
    {
        return round($media * 2, 0, PHP_ROUND_HALF_UP) / 2;
    }

    /**
     * Média da coluna do boletim: média dos resultados bimestrais, abreviada para 0 ou 5.
     *
     * @param list<float|int|string|null> $notas
     */
    public static function mediaAnualDoBoletim(array $notas): ?float
    {
        $numeros = [];
        foreach ($notas as $nota) {
            if (is_numeric($nota)) {
                $numeros[] = (float) $nota;
            }
        }
        if ($numeros === []) {
            return null;
        }

        return self::abreviarParaMeioPonto(array_sum($numeros) / count($numeros));
    }

    /**
     * Quem está na ata e não tem boletim gerado entra com as mesmas matérias da turma.
     * A média do Colag preenche essas células em seguida.
     *
     * @param array<int, array<string, array<string,mixed>>> $porAluno
     * @param list<int> $alunoIds
     * @param list<array<string,mixed>> $componentes
     * @return array<int, array<string, array<string,mixed>>>
     */
    public static function incluirAlunosSemBoletimGerado(array $porAluno, array $alunoIds, array $componentes): array
    {
        $modelo = [];
        foreach ($componentes as $comp) {
            if (!is_array($comp)) {
                continue;
            }
            $nome = trim((string) ($comp['nome'] ?? ''));
            if ($nome === '') {
                continue;
            }
            $chave = mb_strtolower($nome);
            if (isset($modelo[$chave])) {
                continue;
            }
            $modelo[$chave] = [
                'nome' => $nome,
                'materia_id' => isset($comp['id']) && $comp['id'] !== null ? (int) $comp['id'] : ($comp['materia_id'] ?? null),
                'media' => null,
                'recuperacao' => null,
                'media_antes_rec' => null,
            ];
        }
        if ($modelo === []) {
            return $porAluno;
        }
        foreach ($alunoIds as $alunoId) {
            $alunoId = (int) $alunoId;
            if ($alunoId <= 0) {
                continue;
            }
            $atual = $porAluno[$alunoId] ?? null;
            if (is_array($atual) && $atual !== []) {
                continue;
            }
            $porAluno[$alunoId] = $modelo;
        }

        return $porAluno;
    }

    /**
     * Há componente sem nota numérica, ou a linha ainda não tem componentes.
     *
     * @param list<array<string,mixed>> $comps
     */
    public static function componentesTemMediaVazia(array $comps): bool
    {
        if ($comps === []) {
            return true;
        }
        foreach ($comps as $comp) {
            if (!is_array($comp)) {
                continue;
            }
            if (!is_numeric($comp['media_final'] ?? null) && !is_numeric($comp['media'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Preenche só a célula vazia. Nota já gravada no snapshot permanece.
     *
     * @param list<array<string,mixed>> $comps
     * @param array<string, float|int|string|null> $mediasPorNome
     * @param list<array<string,mixed>> $catalogo
     * @return list<array<string,mixed>>
     */
    public static function preencherMediasVazias(array $comps, array $mediasPorNome, array $catalogo = []): array
    {
        $temComp = false;
        foreach ($comps as $comp) {
            if (is_array($comp)) {
                $temComp = true;
                break;
            }
        }
        if (!$temComp && $catalogo !== []) {
            $comps = [];
            $ordem = 0;
            foreach ($catalogo as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $nome = trim((string) ($item['nome'] ?? $item['materia_nome'] ?? ''));
                if ($nome === '') {
                    continue;
                }
                $ordem++;
                $id = (int) ($item['id'] ?? $item['materia_id'] ?? 0);
                $comps[] = [
                    'materia_id' => $id > 0 ? $id : null,
                    'materia_nome' => $nome,
                    'media' => null,
                    'media_final' => null,
                    'ordem' => $ordem,
                ];
            }
        }
        foreach ($comps as $i => $comp) {
            if (!is_array($comp)) {
                continue;
            }
            if (is_numeric($comp['media_final'] ?? null) || is_numeric($comp['media'] ?? null)) {
                continue;
            }
            $nome = mb_strtolower(trim((string) ($comp['materia_nome'] ?? $comp['nome'] ?? '')));
            if ($nome === '' || !array_key_exists($nome, $mediasPorNome) || !is_numeric($mediasPorNome[$nome])) {
                continue;
            }
            $media = (float) $mediasPorNome[$nome];
            $comps[$i]['media'] = $media;
            $comps[$i]['media_final'] = $media;
        }

        return $comps;
    }

    /**
     * A coluna Média do detalhe do aluno vem do resultado Colag de cada bimestre.
     * A média gravada no boletim gerado é outra conta e não pode ir para a ata.
     *
     * @param array<int, array<string, array<string,mixed>>> $porAluno
     * @return array<int, array<string, array<string,mixed>>>
     */
    private function aplicarMediasDoBoletimColag(array $porAluno, int $turmaId, int $anoLetivo): array
    {
        if ($porAluno === [] || $turmaId <= 0) {
            return $porAluno;
        }
        $colag = new Boletim26ColagService();
        foreach ($porAluno as $alunoId => $comps) {
            if (!is_array($comps) || $comps === []) {
                continue;
            }
            $mapa = $colag->resultadosPorBimestre((int) $alunoId, $turmaId, $anoLetivo, true);
            if ($mapa === []) {
                continue;
            }
            foreach ($comps as $chave => $cel) {
                if (!is_array($cel)) {
                    continue;
                }
                $media = $this->mediaAnualColag($colag, $mapa, $cel);
                $porAluno[$alunoId][$chave]['media'] = $media;
                $porAluno[$alunoId][$chave]['recuperacao'] = null;
                $porAluno[$alunoId][$chave]['media_antes_rec'] = null;
            }
        }

        return $porAluno;
    }

    private function nomeNoBoletimColag(string $nome): string
    {
        $chave = mb_strtolower(trim($nome));
        $chave = strtr($chave, [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a',
            'é' => 'e', 'ê' => 'e', 'í' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
        ]);
        if ($chave === 'portugues' || str_contains($chave, 'lingua portuguesa')) {
            return 'Língua Portuguesa';
        }
        if (in_array($chave, ['ed. fisica', 'ed fisica', 'educacao fisica'], true)) {
            return 'Educação Física';
        }

        return $nome;
    }

    /**
     * @param array<string,mixed> $periodo
     */
    private function periodoAnual(array $periodo): bool
    {
        $tipo = (string) ($periodo['tipo'] ?? 'ano');
        $numero = (int) ($periodo['numero'] ?? 0);

        return !$this->periodoNumerado($tipo, $numero);
    }

    /**
     * Bimestre, trimestre ou semestre com número: fecha aquele período, não o ano.
     */
    private function periodoNumerado(string $tipo, int $numero): bool
    {
        if ($numero < 1) {
            return false;
        }
        $tipo = strtolower(trim($tipo));

        return match ($tipo) {
            'bimestre' => $numero <= 4,
            'trimestre' => $numero <= 3,
            'semestre' => $numero <= 2,
            default => false,
        };
    }

    /**
     * Notas do período para o Conselho e outras telas que não podem usar a média anual.
     *
     * @return array{componentes:list<array{id:?int,nome:string}>,por_aluno:array<int,array<string,array<string,mixed>>>,nota_minima:float}
     */
    public function notasPublicadasDoPeriodo(int $turmaId, int $anoLetivo, string $periodoTipo, int $periodoNumero): array
    {
        return $this->notasDoBoletim($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
    }

    /**
     * Snapshot homologado sem nota usa a mesma média do boletim Colag.
     *
     * @param array<string,mixed> $linha
     * @param array{componentes?:list<array<string,mixed>>,por_aluno?:array<int,array<string,array<string,mixed>>>} $notas
     * @return array<string,mixed>
     */
    private function completarLinhaComBoletimColag(array $linha, int $turmaId, int $anoLetivo, array $notas): array
    {
        if (!Boletim26ColagService::ativo() || $turmaId <= 0) {
            return $linha;
        }
        $alunoId = (int) ($linha['aluno']['id'] ?? 0);
        if ($alunoId <= 0) {
            return $linha;
        }
        $comps = is_array($linha['componentes'] ?? null) ? $linha['componentes'] : [];
        if (!self::componentesTemMediaVazia($comps)) {
            return $linha;
        }
        $medias = $this->mediasColagJaCalculadas($notas, $alunoId);
        if ($medias === [] && $comps !== []) {
            $medias = $this->mediasColagCalculadas($alunoId, $turmaId, $anoLetivo, $comps);
        }
        if ($medias === []) {
            return $linha;
        }
        $catalogo = is_array($notas['componentes'] ?? null) ? $notas['componentes'] : [];
        $linha['componentes'] = self::preencherMediasVazias($comps, $medias, $catalogo);

        return $linha;
    }

    /**
     * @param array{por_aluno?:array<int,array<string,array<string,mixed>>>} $notas
     * @return array<string, float>
     */
    private function mediasColagJaCalculadas(array $notas, int $alunoId): array
    {
        $porAluno = is_array($notas['por_aluno'][$alunoId] ?? null) ? $notas['por_aluno'][$alunoId] : [];
        $medias = [];
        foreach ($porAluno as $cel) {
            if (!is_array($cel) || !is_numeric($cel['media'] ?? null)) {
                continue;
            }
            $nome = mb_strtolower(trim((string) ($cel['nome'] ?? '')));
            if ($nome !== '') {
                $medias[$nome] = (float) $cel['media'];
            }
        }

        return $medias;
    }

    /**
     * @param list<array<string,mixed>> $comps
     * @return array<string, float>
     */
    private function mediasColagCalculadas(int $alunoId, int $turmaId, int $anoLetivo, array $comps): array
    {
        try {
            $colag = new Boletim26ColagService();
            $mapa = $colag->resultadosPorBimestre($alunoId, $turmaId, $anoLetivo, true);
        } catch (\Throwable $e) {
            error_log('ResultadoHomologacaoService::mediasColagCalculadas: ' . $e->getMessage());

            return [];
        }
        if (!$this->mapaColagTemResultado($mapa)) {
            return [];
        }
        $medias = [];
        foreach ($comps as $comp) {
            if (!is_array($comp)) {
                continue;
            }
            if (is_numeric($comp['media_final'] ?? null) || is_numeric($comp['media'] ?? null)) {
                continue;
            }
            $media = $this->mediaAnualColag($colag, $mapa, $comp);
            if ($media === null) {
                continue;
            }
            $nome = mb_strtolower(trim((string) ($comp['materia_nome'] ?? $comp['nome'] ?? '')));
            if ($nome !== '') {
                $medias[$nome] = $media;
            }
        }

        return $medias;
    }

    /**
     * @param array<int, array<string, float>> $mapa
     */
    private function mapaColagTemResultado(array $mapa): bool
    {
        foreach ($mapa as $porChave) {
            if (is_array($porChave) && $porChave !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<int, array<string, float>> $mapa
     * @param array<string,mixed> $cel
     */
    private function notaDoBimestreColag(Boletim26ColagService $colag, array $mapa, array $cel, int $bimestre): ?float
    {
        $mid = (int) ($cel['materia_id'] ?? 0);
        $nome = (string) ($cel['nome'] ?? $cel['materia_nome'] ?? '');
        $nomeColag = $this->nomeNoBoletimColag($nome);
        $nota = $colag->buscarResultado($mapa, $bimestre, 0, $nomeColag);
        if ($nota === null && $nomeColag !== $nome) {
            $nota = $colag->buscarResultado($mapa, $bimestre, 0, $nome);
        }
        if ($nota === null && $mid > 0) {
            $nota = $colag->buscarResultado($mapa, $bimestre, $mid, '');
        }

        return $nota;
    }

    /**
     * @param array<int, array<string, float>> $mapa
     * @param array<string,mixed> $cel
     */
    private function mediaAnualColag(Boletim26ColagService $colag, array $mapa, array $cel): ?float
    {
        $notas = [];
        for ($bimestre = 1; $bimestre <= 4; $bimestre++) {
            $nota = $this->notaDoBimestreColag($colag, $mapa, $cel, $bimestre);
            if ($nota !== null) {
                $notas[] = $nota;
            }
        }

        return self::mediaAnualDoBoletim($notas);
    }

    /**
     * @return array{media:?float,recuperacao:?float,media_antes_rec:?float}
     */
    private function extrairCamposNotaJson(string $notasJson): array
    {
        $out = ['media' => null, 'recuperacao' => null, 'media_antes_rec' => null];
        $decoded = json_decode($notasJson, true);
        if (!is_array($decoded)) {
            return $out;
        }
        foreach (['media_final', 'resultado', 'media_bim', 'media'] as $codigo) {
            if (isset($decoded[$codigo]) && is_numeric($decoded[$codigo])) {
                $out['media'] = (float) $decoded[$codigo];
                break;
            }
        }
        foreach ($decoded as $codigo => $val) {
            if (!is_numeric($val)) {
                continue;
            }
            $c = strtolower((string) $codigo);
            if ($out['recuperacao'] === null
                && ($c === 'rec' || $c === 'rec_final' || str_contains($c, 'recup'))) {
                $out['recuperacao'] = (float) $val;
            }
            if ($out['media_antes_rec'] === null
                && ($c === 'media_antes_rec' || $c === 'media_bim' || str_contains($c, 'media_bim'))) {
                $out['media_antes_rec'] = (float) $val;
            }
        }
        return $out;
    }

    /**
     * @return array<int,array{percentual:?float,faltas:int,total_aulas:int}>
     */
    private function frequenciasPorAluno(int $turmaId, string $inicio, string $fim): array
    {
        $lista = $this->frequencia->alunosPercentual($turmaId, $inicio, $fim);
        $out = [];
        foreach ($lista as $item) {
            $out[(int) $item['aluno_id']] = [
                'percentual' => $item['percentual'],
                'faltas' => (int) ($item['faltas'] ?? 0),
                'total_aulas' => (int) ($item['total_aulas'] ?? 0),
                // Item 6: de onde veio o número (diário, lançamento do período ou os dois).
                'origem' => (string) ($item['origem'] ?? 'diario'),
                // Item 7 (decisão 15): quem chegou sem dado da origem tem a frequência só daqui.
                'apurada_a_partir' => $item['apurada_a_partir'] ?? null,
            ];
        }
        return $out;
    }

    /**
     * @return array{sessao:?array,sessao_finalizada:bool,por_aluno:array<int,string>}
     */
    private function conselhoDaTurma(int $turmaId, int $anoLetivo, string $periodoTipo, int $periodoNumero): array
    {
        $vazio = ['sessao' => null, 'sessao_finalizada' => false, 'por_aluno' => []];
        if (!$this->model->tabelaExiste('conselho_sessoes') || !$this->model->tabelaExiste('conselho_deliberacoes')) {
            return $vazio;
        }
        // Item 2: cada fechamento lê só o conselho do próprio período. O do ano é o período 0
        // (ConselhoService::PERIODO_ANO); o conselho de um período não decide o ano.
        $numero = $periodoTipo === 'ano' || $periodoNumero <= 0 ? 0 : $periodoNumero;
        // Decisão 19: o conselho de período é registro pedagógico e não muda nem o fechamento do
        // período. As decisões antigas ficam gravadas, sem efeito. O Colag fica como estava.
        if ($numero > 0 && !Boletim26ColagService::ativo()) {
            return $vazio;
        }
        $sessao = $this->db->fetch(
            'SELECT * FROM conselho_sessoes
             WHERE turma_id = :turma AND ano_letivo = :ano AND bimestre = :bim
             ORDER BY id DESC LIMIT 1',
            ['turma' => $turmaId, 'ano' => $anoLetivo, 'bim' => $numero]
        );
        if (!$sessao) {
            return $vazio;
        }
        $temMarca = (bool) $this->db->fetch("SHOW COLUMNS FROM conselho_deliberacoes LIKE 'contraria_lei'");
        $rows = $this->db->fetchAll(
            "SELECT d.aluno_id, d.resultado_decisao, " . ($temMarca ? 'd.contraria_lei' : '0 AS contraria_lei') . "
             FROM conselho_deliberacoes d
             INNER JOIN (
                SELECT aluno_id, MAX(id) AS max_id
                FROM conselho_deliberacoes
                WHERE sessao_id = :sid AND materia_id IS NULL
                GROUP BY aluno_id
             ) x ON x.max_id = d.id",
            ['sid' => (int) $sessao['id']]
        ) ?: [];
        $porAluno = [];
        $contraria = [];
        foreach ($rows as $row) {
            $porAluno[(int) $row['aluno_id']] = (string) $row['resultado_decisao'];
            if (!empty($row['contraria_lei'])) {
                $contraria[(int) $row['aluno_id']] = true;
            }
        }
        return [
            'sessao' => $sessao,
            'sessao_finalizada' => (string) ($sessao['status'] ?? '') === 'finalizado',
            'por_aluno' => $porAluno,
            'contraria_lei' => $contraria,
        ];
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private function indexarPorAluno(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['aluno_id']] = $row;
        }
        return $out;
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @return array<int,list<array<string,mixed>>>
     */
    private function indexarEspeciais(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['aluno_id']][] = $row;
        }
        return $out;
    }

    /**
     * @param list<array<string,mixed>> $especiais
     */
    private function especialGeral(array $especiais): ?string
    {
        foreach ($especiais as $e) {
            if (($e['materia_id'] ?? null) === null || (int) $e['materia_id'] === 0) {
                return (string) $e['tipo'];
            }
        }
        return null;
    }

    /**
     * @param list<array<string,mixed>> $especiais
     * @return array<int,string>
     */
    private function especialPorMateria(array $especiais): array
    {
        $out = [];
        foreach ($especiais as $e) {
            $mid = (int) ($e['materia_id'] ?? 0);
            if ($mid > 0) {
                $out[$mid] = (string) $e['tipo'];
            }
        }
        return $out;
    }

    private function cargaHoraria(int $materiaId): ?int
    {
        if ($materiaId <= 0) {
            return null;
        }
        if (array_key_exists($materiaId, $this->cargaHorariaCache)) {
            return $this->cargaHorariaCache[$materiaId];
        }
        if (!$this->model->tabelaExiste('plano_curso')) {
            return $this->cargaHorariaCache[$materiaId] = null;
        }
        try {
            $row = $this->db->fetch(
                'SELECT carga_horaria_prevista FROM plano_curso WHERE materia_id = :id LIMIT 1',
                ['id' => $materiaId]
            );
            $valor = isset($row['carga_horaria_prevista']) && is_numeric($row['carga_horaria_prevista'])
                ? (int) $row['carga_horaria_prevista']
                : null;
            return $this->cargaHorariaCache[$materiaId] = $valor;
        } catch (\Throwable $e) {
            return $this->cargaHorariaCache[$materiaId] = null;
        }
    }
}

if (!class_exists('ResultadoHomologacaoService', false) && class_exists(__NAMESPACE__ . '\\ResultadoHomologacaoService', false)) {
    class_alias(__NAMESPACE__ . '\\ResultadoHomologacaoService', 'ResultadoHomologacaoService');
}
