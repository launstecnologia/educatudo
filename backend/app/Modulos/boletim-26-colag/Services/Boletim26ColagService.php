<?php

namespace App\Modulos\Boletim26Colag\Services;

require_once __DIR__ . '/../Models/Boletim26ColagHomologacao.php';
require_once __DIR__ . '/../Models/Boletim26ColagSituacao.php';

use App\Core\Database;
use App\Core\PeriodoLetivo;
use App\Helpers\AlunoLancamentoNotaHelper;
use App\Dominio\Escola\Models\ComponenteCurricular;
use App\Dominio\Pessoas\Services\AlunoTurmaResolver;
use App\Modulos\Boletim26Colag\Models\Boletim26ColagHomologacao;
use App\Modulos\Boletim26Colag\Models\Boletim26ColagLeitura;
use App\Modulos\Boletim26Colag\Models\Boletim26ColagSituacao;
use App\Modulos\Boletins\Models\JourneyBoletimLancamento;
use App\Modulos\GruposRegrasNotas\Services\GrupoRegrasNotasService;
use App\Modulos\Presenca\Services\FrequencyService;
use App\Modulos\Provas\Models\ExamBlock;
use App\Modulos\VidaEscolar\Models\SchoolAbsence;

/**
 * Demonstrativo fixo do Colag. A conta já vem pronta: a escola não monta fórmula.
 * 1ª e 2ª série: Bloco A nas semanas ímpares e Bloco B nas pares.
 * 3ª série: uma lista, sem semana, e o ENAC só substitui o resultado quando fica maior.
 */
class Boletim26ColagService
{
    private Boletim26ColagLeitura $leitura;

    /** @var array<int, list<array<string,mixed>>> */
    private array $linhasSerieCache = [];

    /** @var array<int, array<int, string>> */
    private array $materiasItinerarioCache = [];

    /** @var array<string, array{alunos:array<int,true>,materias:array<int,array<int,true>>}|null> */
    private array $convocacaoItinerarioCache = [];

    /** @var list<array<string,mixed>>|null */
    private ?array $listaEventosFaltas = null;

    /** @var array<int, array<string, array{faltas:float,observacao:string}>> */
    private array $mapaLancamentosFaltas = [];

    /** @var array<string, array<int, array<string, float>>> */
    private array $cacheResultadoOficial = [];

    /** @var array<string, array<string, float>> */
    private array $cacheRecFinalOficial = [];

    /** @var array<string, float> */
    private array $recFinalDaUltimaLeitura = [];

    /**
     * Faltas do itinerário da última leitura de resultadosPorBimestre.
     * Chave igual à das notas: bimestre → id:N / nome:chave → falta ou null.
     *
     * @var array<string, array<int, array<string, int|null>>>
     */
    private array $cacheFaltasItinerario = [];

    /** @var array<int, array<string, int|null>> */
    private array $faltasItinerarioDaUltimaLeitura = [];

    /** @var array<int, list<array{materia_id:int,componente:string,periodo:int,nota:?float,faltas:?int,ano:int}>> */
    private array $cacheChegadaMeioAno = [];

    /** Datetime Y-m-d H:i:s: conclusões de jornada depois disso não entram na nota. */
    private ?string $jornadaAte = null;

    /**
     * Corte padrão do consolidado admin (26/11/2026 08:00, Brasília).
     * Sem filtro explícito, o painel usa este horário para não subir nota pós-corte.
     */
    private const JORNADA_ATE_PADRAO_ADMIN = '2026-11-26 08:00:00';

    /**
     * +1 no Resultado final do 4º bimestre (teto 10).
     * Vale no admin, no portal do aluno e no dos pais — mesma nota do Boletim Colag.
     */
    private bool $bonusAdminQuartoBimestre = false;

    public function __construct()
    {
        $this->leitura = new Boletim26ColagLeitura();
    }

    public function portalDoAluno(array $aluno, string $perfil, int $ano): ?array
    {
        // Mesma regra do painel Colag: +1 no 4º e corte de jornada padrão.
        $this->bonusAdminQuartoBimestre = true;
        $this->aplicarCorteJornadaAdminSeAtivo();
        $turma = $this->turmaPorId($this->turmasMedio(), (int) ($aluno['turma_id'] ?? 0));
        if ($turma === null) {
            return null;
        }
        $opcoes = $ano === (int) date('Y') ? ($this->leitura->publicacaoPortal($ano)[$perfil] ?? []) : [];
        $boletimCompleto = in_array('boletim', $opcoes, true);
        $boletimAte3 = in_array('boletim_3', $opcoes, true);
        $boletim = $boletimCompleto || $boletimAte3;
        // Só mascara o 4º quando a opção parcial está ligada e o consolidado completo não.
        $boletimAteBimestre = ($boletimAte3 && !$boletimCompleto) ? 3 : null;
        $notas = [];
        $demonstrativos = [];
        foreach ([1, 2, 3, 4] as $bimestre) {
            $publicado = in_array((string) $bimestre, $opcoes, true);
            $noBoletim = $boletim && ($boletimAteBimestre === null || $bimestre <= $boletimAteBimestre);
            if ($publicado || $noBoletim) {
                $demonstrativos[] = $this->ehItinerario($turma)
                    ? $this->montarBimestreItinerario($turma, (int) $aluno['id'], $bimestre, $ano)
                    : $this->montarBimestre($turma, (int) $aluno['id'], $bimestre, $ano);
            }
            if ($publicado) {
                $notas[] = $bimestre;
            }
        }

        $interrompidosPortal = $this->bimestresInterrompidosPorSaida([(int) ($aluno['id'] ?? 0)], $ano);
        $idPortal = (int) ($aluno['id'] ?? 0);
        if ($idPortal > 0 && isset($interrompidosPortal[$idPortal])) {
            $aluno['bimestres_interrompidos'] = $interrompidosPortal[$idPortal];
        }

        return [
            'ano' => $ano,
            'notas' => $notas,
            'boletim' => $boletim,
            'boletim_ate_bimestre' => $boletimAteBimestre,
            'relatorio' => [
                'aluno' => $aluno,
                'turma' => $turma,
                'itinerario' => $this->ehItinerario($turma),
                'demonstrativos' => $demonstrativos,
            ],
        ];
    }

    public static function ativo(): bool
    {
        if (!defined('TENANT_SLUG')) {
            return false;
        }

        return strtolower(trim((string) TENANT_SLUG)) === 'colag';
    }

    /**
     * Na ata do consolidado final, 6,5 aparece como 7,0. O boletim permanece 6,5.
     */
    public static function notaExibidaNaAta(float $nota): float
    {
        if (abs($nota - 6.5) < 0.001) {
            return 7.0;
        }

        return $nota;
    }

    /**
     * @return array<string,mixed>
     */
    public function montarPainel(int $turmaId, int $alunoId, int $ano, int $serieFiltro = 0, int $bimestreFiltro = 0, ?float $notaMinima = null, bool $abrir = false, string $notaCampo = 'resultado', bool $montarRelatorios = true, array $bimestresLista = [], ?string $jornadaAte = null, bool $somenteComObs = false): array
    {
        $ano = ($ano >= 2000 && $ano <= 2100) ? $ano : (int) date('Y');
        $this->bonusAdminQuartoBimestre = true;
        $this->jornadaAte = $this->resolverJornadaAteAdmin($jornadaAte);
        $serieFiltro = in_array($serieFiltro, [1, 2, 3], true) ? $serieFiltro : 0;
        $bimestreFiltro = ($bimestreFiltro >= 1 && $bimestreFiltro <= 4) ? $bimestreFiltro : 0;
        $listaBimestres = [];
        foreach ($bimestresLista as $numeroBimestre) {
            $numeroBimestre = (int) $numeroBimestre;
            if ($numeroBimestre >= 1 && $numeroBimestre <= 4) {
                $listaBimestres[$numeroBimestre] = $numeroBimestre;
            }
        }
        ksort($listaBimestres);
        $listaBimestres = array_values($listaBimestres);
        $turmas = $this->turmasMedio();
        $turmasSerie = $serieFiltro > 0
            ? array_values(array_filter(
                $turmas,
                static fn (array $item): bool => (int) ($item['ano_serie'] ?? 0) === $serieFiltro
            ))
            : $turmas;
        $turma = null;
        foreach ($turmasSerie as $item) {
            if ((int) $item['id'] === $turmaId) {
                $turma = $item;
                break;
            }
        }
        if ($turma === null) {
            $turmaId = 0;
        }
        $itinerario = $turma !== null && $this->ehItinerario($turma);
        if ($itinerario) {
            $somenteComObs = false;
        }
        $turmasOficiais = array_values(array_filter(
            $turmasSerie,
            fn (array $item): bool => !$this->ehItinerario($item)
        ));
        $alunos = $this->alunosDoEscopo($turma !== null ? [$turma] : ($serieFiltro > 0 ? $turmasOficiais : []));
        $mapaObs = [];
        if ($somenteComObs) {
            $mapaObs = $this->mapaObservacoesDosAlunos(array_map(
                static fn (array $item): int => (int) ($item['id'] ?? 0),
                $alunos
            ));
            $alunos = array_values(array_filter(
                $alunos,
                static fn (array $item): bool => isset($mapaObs[(int) ($item['id'] ?? 0)])
            ));
        }
        $aluno = null;
        foreach ($alunos as $item) {
            if ((int) $item['id'] === $alunoId) {
                $aluno = $item;
                break;
            }
        }
        if ($somenteComObs && $alunoId > 0 && $aluno === null) {
            $alunos = [];
        }
        if ($itinerario && $turma !== null) {
            $convocacao = $this->convocacaoDoItinerario((int) $turma['id'], $ano);
            if ($convocacao !== null) {
                $alunos = array_values(array_filter(
                    $alunos,
                    static fn (array $item): bool => isset($convocacao['alunos'][(int) ($item['id'] ?? 0)])
                ));
                if ($aluno !== null && !isset($convocacao['alunos'][(int) ($aluno['id'] ?? 0)])) {
                    $aluno = null;
                }
            }
        }
        $notaCampo = $this->campoNotaMinima($notaCampo);
        $bimestres = $listaBimestres !== [] ? $listaBimestres : ($bimestreFiltro > 0 ? [$bimestreFiltro] : [1, 2, 3, 4]);
        $bimestreFiltro = count($bimestres) === 1 ? $bimestres[0] : 0;
        if ($itinerario) {
            $bimestres = [1, 2, 3, 4];
            $bimestreFiltro = 0;
        }
        $relatorios = [];
        $carregarFundo = $abrir && !$montarRelatorios && ($turma !== null || $serieFiltro > 0);
        $pessoasDoPainel = $aluno !== null ? [$aluno] : $alunos;
        $idsDoPainel = [];
        foreach ($pessoasDoPainel as $pessoaPainel) {
            $idPainel = (int) ($pessoaPainel['id'] ?? 0);
            if ($idPainel > 0) {
                $idsDoPainel[$idPainel] = $idPainel;
            }
        }
        $bimestresInterrompidosPorAluno = $this->bimestresInterrompidosPorSaida($idsDoPainel, $ano);
        if ($abrir && $montarRelatorios && ($turma !== null || $serieFiltro > 0)) {
            foreach ($pessoasDoPainel as $pessoa) {
                $turmaPessoa = $turma ?? $this->turmaPorId($turmasSerie, (int) ($pessoa['turma_id'] ?? 0));
                if ($turmaPessoa === null) {
                    continue;
                }
                $interrompidos = $bimestresInterrompidosPorAluno[(int) ($pessoa['id'] ?? 0)] ?? [];
                if ($interrompidos !== []) {
                    $pessoa['bimestres_interrompidos'] = $interrompidos;
                }
                $demonstrativos = [];
                $daPessoaItinerario = $this->ehItinerario($turmaPessoa);
                foreach ($bimestres as $bimestre) {
                    $demonstrativos[] = $daPessoaItinerario
                        ? $this->montarBimestreItinerario($turmaPessoa, (int) $pessoa['id'], $bimestre, $ano)
                        : $this->montarBimestre($turmaPessoa, (int) $pessoa['id'], $bimestre, $ano);
                }
                $relatorios[] = [
                    'aluno' => $pessoa,
                    'turma' => $turmaPessoa,
                    'itinerario' => $daPessoaItinerario,
                    'demonstrativos' => $demonstrativos,
                ];
            }
        } elseif ($turma === null && $serieFiltro === 0) {
            $relatorios[] = [
                'aluno' => null,
                'turma' => null,
                'demonstrativos' => $this->montarModelo(),
            ];
        }
        if ($abrir && $notaMinima !== null) {
            $relatorios = $this->filtrarRelatoriosAbaixo($relatorios, $notaMinima, $notaCampo);
        }
        if ($somenteComObs && $relatorios !== []) {
            $relatorios = array_values(array_filter(
                $relatorios,
                static fn (array $relatorio): bool => isset($mapaObs[(int) ($relatorio['aluno']['id'] ?? 0)])
            ));
        }
        $filtroHomologacao = [
            'ano' => $ano,
            'serie' => $serieFiltro,
            'turma_id' => $turmaId,
            'aluno_id' => $aluno !== null ? (int) $aluno['id'] : 0,
            'bimestre' => $bimestreFiltro,
            'nota_campo' => $notaCampo,
            'nota_minima' => $notaMinima,
        ];

        return [
            'ano' => $ano,
            'serie' => $serieFiltro,
            'bimestre' => $bimestreFiltro,
            'bimestres' => $bimestres,
            'nota_minima' => $notaMinima,
            'nota_campo' => $notaCampo,
            'jornada_ate' => $this->jornadaAte,
            'somente_com_obs' => $somenteComObs,
            'abrir' => $abrir,
            'turma_id' => $turmaId,
            'itinerario' => $itinerario,
            'aluno_id' => $aluno !== null ? (int) $aluno['id'] : 0,
            'turmas' => $turmasSerie,
            'alunos' => $alunos,
            'relatorios' => $relatorios,
            'carregar_fundo' => $carregarFundo,
            'homologacao' => $carregarFundo
                ? ['estado' => 'carregando', 'em' => '', 'usuario' => '']
                : ($abrir ? $this->situacaoHomologacao($filtroHomologacao, $relatorios) : ['estado' => 'fechado']),
            'linhas_planilha' => ($abrir && $montarRelatorios) ? $this->linhasDaPlanilha($relatorios) : [],
        ];
    }

    /**
     * Boletins das turmas de itinerário da mesma série das turmas oficiais.
     *
     * @param list<int> $turmaIds
     * @return list<array<string,mixed>>
     */
    public function relatoriosItinerario(array $turmaIds, int $ano): array
    {
        $pedidas = [];
        foreach ($turmaIds as $turmaId) {
            $turmaId = (int) $turmaId;
            if ($turmaId > 0) {
                $pedidas[$turmaId] = true;
            }
        }
        if ($pedidas === []) {
            return [];
        }
        $ano = ($ano >= 2000 && $ano <= 2100) ? $ano : (int) date('Y');
        $series = [];
        $turmas = $this->turmasMedio();
        foreach ($turmas as $turma) {
            $id = (int) ($turma['id'] ?? 0);
            if ($id <= 0 || !isset($pedidas[$id]) || $this->ehItinerario($turma)) {
                continue;
            }
            $serie = (int) ($turma['ano_serie'] ?? 0);
            if ($serie > 0) {
                $series[$serie] = true;
            }
        }
        if ($series === []) {
            return [];
        }
        $relatorios = [];
        foreach ($turmas as $turma) {
            $id = (int) ($turma['id'] ?? 0);
            if ($id <= 0 || isset($pedidas[$id]) || !$this->ehItinerario($turma)) {
                continue;
            }
            if (!isset($series[(int) ($turma['ano_serie'] ?? 0)])) {
                continue;
            }
            $painel = $this->montarPainel($id, 0, $ano, 0, 0, null, true, 'resultado', true, [1, 2, 3, 4], null, false);
            foreach (is_array($painel['relatorios'] ?? null) ? $painel['relatorios'] : [] as $relatorio) {
                if (is_array($relatorio)) {
                    $relatorios[] = $relatorio;
                }
            }
        }

        return $relatorios;
    }

    /**
     * Ata do itinerário da turma: a turma extra usa o próprio boletim;
     * a turma regular reúne os itinerários dos alunos dela, na mesma série.
     *
     * Uma ata por itinerário (Estudos Científicos e Humanidades não se misturam).
     *
     * @return list<array<string,mixed>>
     */
    public function contextosAtaItinerario(int $turmaId, int $ano): array
    {
        if (!self::ativo()) {
            throw new \RuntimeException('Ata do itinerário disponível apenas no Colag.');
        }
        $ano = ($ano >= 2000 && $ano <= 2100) ? $ano : (int) date('Y');
        $turma = null;
        foreach ($this->turmasMedio() as $item) {
            if ((int) ($item['id'] ?? 0) === $turmaId) {
                $turma = $item;
                break;
            }
        }
        if ($turma === null) {
            throw new \RuntimeException('Turma não encontrada no ensino médio.');
        }
        if ($this->ehItinerario($turma)) {
            $painel = $this->montarPainel($turmaId, 0, $ano, 0, 0, null, true, 'resultado', true, [1, 2, 3, 4], null, false);
            $relatorios = is_array($painel['relatorios'] ?? null) ? $painel['relatorios'] : [];
        } else {
            $ids = [];
            foreach ($this->alunosDaTurma($turmaId) as $aluno) {
                $id = (int) ($aluno['id'] ?? 0);
                if ($id > 0) {
                    $ids[$id] = true;
                }
            }
            $relatorios = [];
            foreach ($this->relatoriosItinerario([$turmaId], $ano) as $relatorio) {
                $alunoId = (int) ($relatorio['aluno']['id'] ?? 0);
                if ($alunoId > 0 && isset($ids[$alunoId])) {
                    $relatorios[] = $relatorio;
                }
            }
        }
        $grupos = [];
        foreach ($relatorios as $relatorio) {
            if (!is_array($relatorio)) {
                continue;
            }
            $extra = is_array($relatorio['turma'] ?? null) ? $relatorio['turma'] : [];
            $extraId = (int) ($extra['id'] ?? 0);
            if ($extraId <= 0) {
                continue;
            }
            if (!isset($grupos[$extraId])) {
                $grupos[$extraId] = ['turma' => $extra, 'relatorios' => []];
            }
            $grupos[$extraId]['relatorios'][] = $relatorio;
        }
        $serie = (int) ($turma['ano_serie'] ?? 0);
        $etapa = match ($serie) {
            1 => '1ª Série EM',
            2 => '2ª Série EM',
            3 => '3ª Série EM',
            default => 'Ensino Médio',
        };
        $nomeBase = trim((string) ($turma['nome'] ?? ''));
        $contextos = [];
        foreach ($grupos as $grupo) {
            $linhas = $this->linhasAtaItinerario($grupo['relatorios']);
            if ($linhas === []) {
                continue;
            }
            $nomeExtra = trim((string) ($grupo['turma']['nome'] ?? ''));
            $rotulo = $nomeExtra !== '' && strcasecmp($nomeExtra, $nomeBase) !== 0
                ? trim($nomeBase . ' — ' . $nomeExtra)
                : ($nomeExtra !== '' ? $nomeExtra : $nomeBase);
            $contextos[] = [
                'linhas' => $linhas,
                'ano_letivo' => (string) $ano,
                'etapa' => $etapa,
                'turma_nome' => $rotulo,
                'turno' => trim((string) ($turma['turno'] ?? '')),
                'titulo_ata' => 'ATA CONSELHO FINAL - ITINERÁRIO',
                'embutido' => false,
                'siglas_cadastro' => [],
                'glossario' => [],
            ];
        }
        if ($contextos === []) {
            throw new \RuntimeException('Não há notas de itinerário para esta turma.');
        }

        return $contextos;
    }

    /**
     * Uma linha por aluno, com a média arredondada de cada componente do itinerário.
     * Sem média mínima: a nota baixa continua visível na ata.
     *
     * @param list<array<string,mixed>> $relatorios
     * @return list<array<string,mixed>>
     */
    private function linhasAtaItinerario(array $relatorios): array
    {
        $limiar = 6.5;
        $porAluno = [];
        foreach ($relatorios as $relatorio) {
            if (!is_array($relatorio)) {
                continue;
            }
            $aluno = is_array($relatorio['aluno'] ?? null) ? $relatorio['aluno'] : [];
            $id = (int) ($aluno['id'] ?? 0);
            $nome = trim((string) ($aluno['nome'] ?? ''));
            if ($id <= 0 || $nome === '') {
                continue;
            }
            $status = strtoupper((string) ($aluno['status'] ?? ''));
            if (!isset($porAluno[$id])) {
                $porAluno[$id] = [
                    'id' => $id,
                    'nome' => $nome,
                    'numero_chamada' => (int) ($aluno['numero_chamada'] ?? 0),
                    'transferido' => str_contains($status, 'TRANSFER'),
                    'materias' => [],
                ];
            } elseif ((int) ($porAluno[$id]['numero_chamada'] ?? 0) <= 0) {
                $porAluno[$id]['numero_chamada'] = (int) ($aluno['numero_chamada'] ?? 0);
            }
            foreach ($this->resultadosBimestraisDoRelatorio($relatorio) as $materia => $info) {
                $bims = is_array($info['bimestres'] ?? null) ? $info['bimestres'] : [];
                if ($bims === []) {
                    continue;
                }
                $materiaId = (int) ($info['materia_id'] ?? 0);
                if (!isset($porAluno[$id]['materias'][$materia])) {
                    $porAluno[$id]['materias'][$materia] = [
                        'materia_id' => $materiaId,
                        'bimestres' => [],
                    ];
                } elseif ((int) $porAluno[$id]['materias'][$materia]['materia_id'] <= 0 && $materiaId > 0) {
                    $porAluno[$id]['materias'][$materia]['materia_id'] = $materiaId;
                }
                foreach ($bims as $bimestre => $nota) {
                    if (is_numeric($nota)) {
                        $porAluno[$id]['materias'][$materia]['bimestres'][(int) $bimestre] = (float) $nota;
                    }
                }
            }
        }

        $linhas = [];
        foreach ($porAluno as $aluno) {
            $componentes = [];
            $reprovado = false;
            foreach ($aluno['materias'] as $nome => $materia) {
                $valores = [];
                foreach ($materia['bimestres'] as $nota) {
                    if (is_numeric($nota)) {
                        $valores[] = (float) $nota;
                    }
                }
                if ($valores === []) {
                    continue;
                }
                $arred = $this->meio(array_sum($valores) / count($valores));
                $aprovado = $arred >= $limiar;
                if (!$aprovado) {
                    $reprovado = true;
                }
                $componentes[] = [
                    'materia_id' => (int) $materia['materia_id'],
                    'materia_nome' => (string) $nome,
                    'media_final' => $arred,
                    'situacao' => $aprovado ? 'aprovado' : 'reprovado_rendimento',
                ];
            }
            if ($componentes === []) {
                continue;
            }
            $linhas[] = [
                'aluno' => [
                    'id' => (int) ($aluno['id'] ?? 0),
                    'nome' => $aluno['nome'],
                    'numero_chamada' => (int) ($aluno['numero_chamada'] ?? 0),
                    'transferido' => $aluno['transferido'],
                ],
                'situacao' => $aluno['transferido']
                    ? 'transferido'
                    : ($reprovado ? 'reprovado_rendimento' : 'aprovado'),
                'componentes' => $componentes,
            ];
        }
        usort($linhas, static function (array $a, array $b): int {
            $na = (int) ($a['aluno']['numero_chamada'] ?? 0);
            $nb = (int) ($b['aluno']['numero_chamada'] ?? 0);
            if ($na > 0 && $nb > 0 && $na !== $nb) {
                return $na <=> $nb;
            }
            if ($na > 0 && $nb <= 0) {
                return -1;
            }
            if ($nb > 0 && $na <= 0) {
                return 1;
            }

            return strcasecmp(
                (string) ($a['aluno']['nome'] ?? ''),
                (string) ($b['aluno']['nome'] ?? '')
            );
        });

        return $linhas;
    }

    /**
     * @param list<int> $alunoIds
     * @return array<int, true>
     */
    private function mapaObservacoesDosAlunos(array $alunoIds): array
    {
        try {
            return (new \App\Modulos\Boletins\Models\BoletimConfig())->mapaAlunosComObservacao($alunoIds);
        } catch (\Throwable $e) {
            error_log('boletim-26-colag obs filtro: ' . $e->getMessage());

            return [];
        }
    }

    private function campoNotaMinima(string $campo): string
    {
        if ($campo === 'media_bim' || $campo === 'media_anual') {
            return $campo;
        }

        return 'resultado';
    }

    /**
     * @param list<array<string,mixed>> $relatorios
     * @return list<array<string,mixed>>
     */
    private function filtrarRelatoriosAbaixo(array $relatorios, float $notaMinima, string $notaCampo): array
    {
        if ($notaCampo === 'media_anual') {
            return $this->filtrarPelaMediaAnual($relatorios, $notaMinima);
        }
        $saida = [];
        foreach ($relatorios as $relatorio) {
            $demonstrativos = [];
            foreach (is_array($relatorio['demonstrativos'] ?? null) ? $relatorio['demonstrativos'] : [] as $demo) {
                $blocos = [];
                foreach (is_array($demo['blocos'] ?? null) ? $demo['blocos'] : [] as $bloco) {
                    $linhas = is_array($bloco['linhas'] ?? null) ? $bloco['linhas'] : [];
                    $pais = [];
                    foreach ($linhas as $linha) {
                        if ($this->frentePortuguesOculta($linha)) {
                            continue;
                        }
                        if (!empty($linha['filha']) && $this->notaAbaixo($linha, $notaMinima, $notaCampo)) {
                            $pais[(string) ($linha['pai_nome'] ?? '')] = true;
                        }
                    }
                    $linhas = array_values(array_filter(
                        $linhas,
                        function (array $linha) use ($notaMinima, $notaCampo, $pais): bool {
                            if ($this->frentePortuguesOculta($linha)) {
                                return false;
                            }
                            if ($this->notaAbaixo($linha, $notaMinima, $notaCampo)) {
                                return true;
                            }

                            return empty($linha['filha']) && isset($pais[(string) ($linha['nome'] ?? '')]);
                        }
                    ));
                    if ($linhas === []) {
                        continue;
                    }
                    $bloco['linhas'] = $linhas;
                    $blocos[] = $bloco;
                }
                if ($blocos === []) {
                    continue;
                }
                $demo['blocos'] = $blocos;
                $demonstrativos[] = $demo;
            }
            if ($demonstrativos === []) {
                continue;
            }
            $relatorio['demonstrativos'] = $demonstrativos;
            $saida[] = $relatorio;
        }

        return $saida;
    }

    /**
     * Mantém a matéria cuja média dos bimestres fica abaixo do mínimo.
     *
     * @param list<array<string,mixed>> $relatorios
     * @return list<array<string,mixed>>
     */
    private function filtrarPelaMediaAnual(array $relatorios, float $notaMinima): array
    {
        $saida = [];
        foreach ($relatorios as $relatorio) {
            $somas = [];
            $quantidades = [];
            $recuperacoes = $this->recuperacoesFinaisDoRelatorio($relatorio);
            foreach (is_array($relatorio['demonstrativos'] ?? null) ? $relatorio['demonstrativos'] : [] as $demo) {
                foreach (is_array($demo['blocos'] ?? null) ? $demo['blocos'] : [] as $bloco) {
                    foreach (is_array($bloco['linhas'] ?? null) ? $bloco['linhas'] : [] as $linha) {
                        if ($this->frentePortuguesOculta($linha) || !empty($linha['filha'])) {
                            continue;
                        }
                        $nome = (string) ($linha['nome'] ?? '');
                        if ($nome === '' || !is_numeric($linha['resultado'] ?? null)) {
                            continue;
                        }
                        $somas[$nome] = ($somas[$nome] ?? 0.0) + (float) $linha['resultado'];
                        $quantidades[$nome] = ($quantidades[$nome] ?? 0) + 1;
                    }
                }
            }
            $abaixo = [];
            foreach ($somas as $nome => $soma) {
                $quantidade = (int) ($quantidades[$nome] ?? 0);
                if ($quantidade < 1) {
                    continue;
                }
                $media = round(($soma / $quantidade) * 2, 0, PHP_ROUND_HALF_UP) / 2;
                $media = self::mediaComRecuperacaoFinal($media, $recuperacoes[$nome] ?? null);
                if ($media !== null && $media < $notaMinima) {
                    $abaixo[$nome] = $media;
                }
            }
            if ($abaixo === []) {
                continue;
            }
            $demonstrativos = [];
            foreach (is_array($relatorio['demonstrativos'] ?? null) ? $relatorio['demonstrativos'] : [] as $demo) {
                $blocos = [];
                foreach (is_array($demo['blocos'] ?? null) ? $demo['blocos'] : [] as $bloco) {
                    $linhas = [];
                    foreach (is_array($bloco['linhas'] ?? null) ? $bloco['linhas'] : [] as $linha) {
                        if ($this->frentePortuguesOculta($linha)) {
                            continue;
                        }
                        $nome = (string) ($linha['nome'] ?? '');
                        if ($nome === '' || !isset($abaixo[$nome])) {
                            continue;
                        }
                        $linha['media_anual'] = $abaixo[$nome];
                        $linhas[] = $linha;
                    }
                    if ($linhas === []) {
                        continue;
                    }
                    $bloco['linhas'] = $linhas;
                    $blocos[] = $bloco;
                }
                if ($blocos === []) {
                    continue;
                }
                $demo['blocos'] = $blocos;
                $demonstrativos[] = $demo;
            }
            if ($demonstrativos === []) {
                continue;
            }
            $relatorio['demonstrativos'] = $demonstrativos;
            $saida[] = $relatorio;
        }

        return $saida;
    }

    /**
     * @param array<string,mixed> $linha
     */
    private function notaAbaixo(array $linha, float $notaMinima, string $notaCampo): bool
    {
        return is_numeric($linha[$notaCampo] ?? null) && (float) $linha[$notaCampo] < $notaMinima;
    }

    /**
     * Gramática, Literatura e Leitura não aparecem. A nota delas não puxa a Língua Portuguesa.
     *
     * @param array<string,mixed> $linha
     */
    private function frentePortuguesOculta(array $linha): bool
    {
        if (empty($linha['filha'])) {
            return false;
        }
        $texto = $this->chave((string) ($linha['nome'] ?? '') . ' ' . (string) ($linha['pai_nome'] ?? ''));

        return str_contains($texto, 'gramatica')
            || str_contains($texto, 'literatura')
            || str_contains($texto, 'leitura')
            || str_contains($texto, 'lingua portuguesa')
            || str_contains($texto, 'portugues');
    }

    /**
     * @param list<array<string,mixed>> $relatorios
     * @return list<array<string,mixed>>
     */
    public function linhasDaPlanilha(array $relatorios): array
    {
        $linhas = [];
        foreach ($relatorios as $relatorio) {
            $aluno = is_array($relatorio['aluno'] ?? null) ? $relatorio['aluno'] : [];
            $turma = is_array($relatorio['turma'] ?? null) ? $relatorio['turma'] : [];
            foreach (is_array($relatorio['demonstrativos'] ?? null) ? $relatorio['demonstrativos'] : [] as $demo) {
                if (!is_array($aluno) || $aluno === [] || !empty($demo['titulo'])) {
                    continue;
                }
                foreach (is_array($demo['blocos'] ?? null) ? $demo['blocos'] : [] as $bloco) {
                    foreach (is_array($bloco['linhas'] ?? null) ? $bloco['linhas'] : [] as $linha) {
                        $linhas[] = [
                            'aluno_id' => (int) ($aluno['id'] ?? 0),
                            'aluno' => (string) ($aluno['nome'] ?? ''),
                            'turma' => (string) ($turma['nome'] ?? ''),
                            'bimestre' => (int) ($demo['bimestre'] ?? 0),
                            'bloco' => (string) ($bloco['titulo'] ?? ''),
                            'materia_id' => (int) ($linha['materia_id'] ?? 0),
                            'materia' => (string) ($linha['nome'] ?? ''),
                            'filha' => !empty($linha['filha']) ? 1 : 0,
                            'media_sem' => $this->notaTexto($linha['media_sem'] ?? null),
                            'prova_bim' => $this->notaTexto($linha['prova_bim'] ?? null),
                            'jornada' => $this->notaTexto($linha['jornada'] ?? null),
                            'media' => $this->notaTexto($linha['media'] ?? null),
                            'enac' => $this->notaTexto($linha['enac'] ?? null),
                            'media_bim' => $this->notaTexto($linha['media_bim'] ?? null),
                            'rec' => $this->notaTexto($linha['rec'] ?? null),
                            'rec_final' => $this->notaTexto($linha['rec_final'] ?? null),
                            'resultado' => $this->notaTexto($linha['resultado'] ?? null),
                            'faltas' => is_numeric($linha['faltas'] ?? null) ? (int) $linha['faltas'] : null,
                        ];
                    }
                }
            }
        }

        return $linhas;
    }

    /**
     * @param array{ano:int,serie:int,turma_id:int,aluno_id:int,bimestre:int,nota_campo:string,nota_minima:?float} $filtro
     * @param list<array<string,mixed>> $relatorios
     * @return array{estado:string,em:string,usuario:string}
     */
    private function situacaoHomologacao(array $filtro, array $relatorios): array
    {
        $vazio = ['estado' => 'nenhuma', 'em' => '', 'usuario' => ''];
        try {
            $repo = new Boletim26ColagHomologacao();
            if (!$repo->tabelaPronta()) {
                return ['estado' => 'sem_tabela', 'em' => '', 'usuario' => ''];
            }
            $ultima = $repo->ultima($filtro);
        } catch (\Throwable $e) {
            return $vazio;
        }
        if ($ultima === null) {
            return $vazio;
        }
        return $this->compararComUltima($ultima, $this->linhasDaPlanilha($relatorios));
    }

    /**
     * @param array{ano:int,serie:int,turma_id:int,aluno_id:int,bimestre:int,nota_campo:string,nota_minima:?float} $filtro
     * @param list<array<string,mixed>> $linhas
     * @return array{estado:string,em:string,usuario:string}
     */
    public function situacaoDasLinhas(array $filtro, array $linhas): array
    {
        $vazio = ['estado' => 'nenhuma', 'em' => '', 'usuario' => ''];
        try {
            $repo = new Boletim26ColagHomologacao();
            if (!$repo->tabelaPronta()) {
                return ['estado' => 'sem_tabela', 'em' => '', 'usuario' => ''];
            }
            $ultima = $repo->ultima($filtro);
        } catch (\Throwable $e) {
            return $vazio;
        }
        if ($ultima === null) {
            return $vazio;
        }

        return $this->compararComUltima($ultima, $linhas);
    }

    /**
     * @param array<string,mixed> $ultima
     * @param list<array<string,mixed>> $linhas
     * @return array{estado:string,em:string,usuario:string}
     */
    private function compararComUltima(array $ultima, array $linhas): array
    {
        $salvo = json_decode((string) ($ultima['resumo_json'] ?? ''), true);
        $igual = is_array($salvo) && $this->resumoCanonico($salvo) === $this->resumoCanonico($linhas);

        return [
            'estado' => $igual ? 'igual' : 'alterada',
            'em' => (string) ($ultima['criado_em'] ?? ''),
            'usuario' => (string) ($ultima['usuario_nome'] ?? ''),
        ];
    }

    /**
     * @param list<array<string,mixed>> $linhas
     */
    private function resumoCanonico(array $linhas): string
    {
        $limpo = [];
        foreach ($linhas as $linha) {
            if (!is_array($linha)) {
                continue;
            }
            $limpo[] = [
                'aluno_id' => (int) ($linha['aluno_id'] ?? 0),
                'bimestre' => (int) ($linha['bimestre'] ?? 0),
                'materia_id' => (int) ($linha['materia_id'] ?? 0),
                'filha' => (int) ($linha['filha'] ?? 0),
                'media_sem' => $linha['media_sem'] ?? null,
                'prova_bim' => $linha['prova_bim'] ?? null,
                'jornada' => $linha['jornada'] ?? null,
                'media' => $linha['media'] ?? null,
                'enac' => $linha['enac'] ?? null,
                'media_bim' => $linha['media_bim'] ?? null,
                'rec' => $linha['rec'] ?? null,
                'rec_final' => $linha['rec_final'] ?? null,
                'resultado' => $linha['resultado'] ?? null,
                'faltas' => $linha['faltas'] ?? null,
            ];
        }

        return json_encode($limpo, JSON_UNESCAPED_UNICODE) ?: '';
    }

    private function notaTexto(mixed $valor): ?string
    {
        if (!is_numeric($valor)) {
            return null;
        }

        return number_format((float) $valor, 1, '.', '');
    }

    /**
     * @param array{ano:int,serie:int,turma_id:int,aluno_id:int,bimestre:int,nota_campo:string,nota_minima:?float} $filtro
     * @param list<array<string,mixed>> $relatorios
     */
    public function homologar(array $filtro, array $relatorios, int $usuarioId, string $usuarioNome): bool
    {
        $repo = new Boletim26ColagHomologacao();
        if (!$repo->tabelaPronta()) {
            return false;
        }
        $repo->registrar($filtro, $this->linhasDaPlanilha($relatorios), $usuarioId, $usuarioNome);

        return true;
    }

    /**
     * Resultado final do Colag por bimestre (inclui +1 no 4º quando $comBonusAdmin).
     *
     * @param bool $comBonusAdmin +1 no Resultado final do 4º bimestre (teto 10)
     * @return array<int, array<string, float>>
     */
    public function resultadosPorBimestre(int $alunoId, int $turmaId, int $ano, bool $comBonusAdmin = false): array
    {
        if (!self::ativo() || $alunoId <= 0 || $ano < 2000) {
            $this->recFinalDaUltimaLeitura = [];
            $this->faltasItinerarioDaUltimaLeitura = [];

            return [];
        }
        $bonusAnterior = $this->bonusAdminQuartoBimestre;
        $jornadaAnterior = $this->jornadaAte;
        $this->bonusAdminQuartoBimestre = $comBonusAdmin;
        $this->aplicarCorteJornadaAdminSeAtivo();
        if ($turmaId <= 0) {
            $turmaId = (int) (new AlunoTurmaResolver())->getTurmaPrincipal($alunoId);
        }
        if ($turmaId <= 0) {
            $this->recFinalDaUltimaLeitura = [];
            $this->faltasItinerarioDaUltimaLeitura = [];
            $this->bonusAdminQuartoBimestre = $bonusAnterior;
            $this->jornadaAte = $jornadaAnterior;

            return [];
        }
        $chave = $alunoId . ':' . $turmaId . ':' . $ano
            . ':' . ($this->jornadaAte ?? '')
            . ':b' . ($comBonusAdmin ? '1' : '0');
        try {
            if (isset($this->cacheResultadoOficial[$chave])) {
                $this->recFinalDaUltimaLeitura = $this->cacheRecFinalOficial[$chave] ?? [];
                $this->faltasItinerarioDaUltimaLeitura = $this->cacheFaltasItinerario[$chave] ?? [];

                return $this->cacheResultadoOficial[$chave];
            }
            $turma = $this->turmaPorId($this->turmasMedio(), $turmaId);
            if ($turma === null) {
                $this->cacheRecFinalOficial[$chave] = [];
                $this->cacheFaltasItinerario[$chave] = [];
                $this->recFinalDaUltimaLeitura = [];
                $this->faltasItinerarioDaUltimaLeitura = [];

                return $this->cacheResultadoOficial[$chave] = [];
            }
            $itinerario = $this->ehItinerario($turma);
            $mapa = [];
            $recMap = [];
            $faltasMap = [];
            for ($bimestre = 1; $bimestre <= 4; $bimestre++) {
                // Itinerário (Estudos Científicos, Humanidades) não usa o quadro semanal da série.
                $demo = $itinerario
                    ? $this->montarBimestreItinerario($turma, $alunoId, $bimestre, $ano)
                    : $this->montarBimestre($turma, $alunoId, $bimestre, $ano);
                $porChave = [];
                foreach (is_array($demo['blocos'] ?? null) ? $demo['blocos'] : [] as $bloco) {
                    foreach (is_array($bloco['linhas'] ?? null) ? $bloco['linhas'] : [] as $linha) {
                        $mid = (int) ($linha['materia_id'] ?? 0);
                        $nome = $this->chave((string) ($linha['nome'] ?? ''));
                        if ($itinerario) {
                            $faltaValor = is_numeric($linha['faltas'] ?? null) ? (int) $linha['faltas'] : null;
                            if ($mid > 0) {
                                $faltasMap[$bimestre]['id:' . $mid] = $faltaValor;
                            }
                            if ($nome !== '') {
                                $faltasMap[$bimestre]['nome:' . $nome] = $faltaValor;
                            }
                        }
                        if (is_numeric($linha['rec_final'] ?? null)) {
                            $rec = (float) $linha['rec_final'];
                            if ($mid > 0) {
                                $recMap['id:' . $mid] = $rec;
                            }
                            if ($nome !== '') {
                                $recMap['nome:' . $nome] = $rec;
                            }
                        }
                        if (!is_numeric($linha['resultado'] ?? null)) {
                            continue;
                        }
                        $valor = (float) $linha['resultado'];
                        if ($mid > 0) {
                            $porChave['id:' . $mid] = $valor;
                        }
                        if ($nome !== '') {
                            $porChave['nome:' . $nome] = $valor;
                        }
                    }
                }
                $mapa[$bimestre] = $porChave;
            }
            $this->cacheRecFinalOficial[$chave] = $recMap;
            $this->cacheFaltasItinerario[$chave] = $faltasMap;
            $this->recFinalDaUltimaLeitura = $recMap;
            $this->faltasItinerarioDaUltimaLeitura = $faltasMap;

            return $this->cacheResultadoOficial[$chave] = $mapa;
        } finally {
            $this->bonusAdminQuartoBimestre = $bonusAnterior;
            $this->jornadaAte = $jornadaAnterior;
        }
    }

    /**
     * @param array<int, array<string, float>> $porBimestre
     */
    public function buscarResultado(array $porBimestre, int $bimestre, int $materiaId, string $nome): ?float
    {
        $mapa = $porBimestre[$bimestre] ?? [];
        if ($mapa === []) {
            return null;
        }
        if ($materiaId > 0 && isset($mapa['id:' . $materiaId])) {
            return $mapa['id:' . $materiaId];
        }
        $chave = $this->chave($nome);
        if ($chave !== '' && isset($mapa['nome:' . $chave])) {
            return $mapa['nome:' . $chave];
        }

        return null;
    }

    /**
     * Faltas do itinerário gravadas pela última resultadosPorBimestre desta instância.
     *
     * @return array<int, array<string, int|null>>
     */
    public function faltasItinerarioDaUltimaLeitura(): array
    {
        return $this->faltasItinerarioDaUltimaLeitura;
    }

    /**
     * @param array<int, array<string, int|null>> $porBimestre
     * @return array{tem: bool, faltas: ?int}
     */
    public function consultarFaltaItinerario(array $porBimestre, int $bimestre, int $materiaId, string $nome): array
    {
        $mapa = $porBimestre[$bimestre] ?? [];
        if ($mapa === []) {
            return ['tem' => false, 'faltas' => null];
        }
        if ($materiaId > 0 && array_key_exists('id:' . $materiaId, $mapa)) {
            $valor = $mapa['id:' . $materiaId];

            return ['tem' => true, 'faltas' => is_numeric($valor) ? (int) $valor : null];
        }
        $chave = $this->chave($nome);
        if ($chave !== '' && array_key_exists('nome:' . $chave, $mapa)) {
            $valor = $mapa['nome:' . $chave];

            return ['tem' => true, 'faltas' => is_numeric($valor) ? (int) $valor : null];
        }

        return ['tem' => false, 'faltas' => null];
    }

    /**
     * Componentes que o boletim do itinerário mostra para o aluno.
     * Null quando a turma não é itinerário — o detalhe não deve filtrar a ficha.
     *
     * @return array{ids: array<int, true>, nomes: array<string, true>}|null
     */
    public function indiceComponentesItinerario(int $turmaId, int $alunoId, int $ano): ?array
    {
        if (!self::ativo() || $turmaId <= 0 || $alunoId <= 0) {
            return null;
        }
        $turma = $this->turmaPorId($this->turmasMedio(), $turmaId);
        if ($turma === null || !$this->ehItinerario($turma)) {
            return null;
        }
        $ids = [];
        $nomes = [];
        foreach ($this->materiasDoItinerario($turmaId) as $materiaId => $nomeMateria) {
            $materiaId = (int) $materiaId;
            if ($materiaId <= 0 || !$this->materiaDoAlunoNoItinerario($turmaId, $alunoId, $materiaId, $ano)) {
                continue;
            }
            if ($this->ehPortugues((string) $nomeMateria) && $this->turmaHumanidades($turma)) {
                continue;
            }
            $ids[$materiaId] = true;
            $chave = $this->chave((string) $nomeMateria);
            if ($chave !== '') {
                $nomes[$chave] = true;
            }
        }

        return ['ids' => $ids, 'nomes' => $nomes];
    }

    /**
     * @param array{ids: array<int, true>, nomes: array<string, true>}|null $indice
     */
    public function componenteNoIndice(?array $indice, int $materiaId, string $nome): bool
    {
        if ($indice === null) {
            return true;
        }
        if ($materiaId > 0 && isset($indice['ids'][$materiaId])) {
            return true;
        }
        $chave = $this->chave($nome);

        return $chave !== '' && isset($indice['nomes'][$chave]);
    }

    /**
     * Recuperação final por matéria, na mesma leitura de resultadosPorBimestre.
     *
     * @return array<string, float>
     */
    public function recuperacoesFinaisDoAluno(int $alunoId, int $turmaId, int $ano, bool $comBonusAdmin = true): array
    {
        $this->resultadosPorBimestre($alunoId, $turmaId, $ano, $comBonusAdmin);

        return $this->recFinalDaUltimaLeitura;
    }

    /**
     * @param array<string, float> $recuperacoes
     */
    public function buscarRecuperacaoFinal(array $recuperacoes, int $materiaId, string $nome): ?float
    {
        if ($materiaId > 0 && isset($recuperacoes['id:' . $materiaId])) {
            return $recuperacoes['id:' . $materiaId];
        }
        $chave = $this->chave($nome);
        if ($chave !== '' && isset($recuperacoes['nome:' . $chave])) {
            return $recuperacoes['nome:' . $chave];
        }

        return null;
    }

    /**
     * 6,5 ou mais no resultado final: Aprovado. Abaixo, ou sem nota, um traço.
     */
    public static function textoAprovado(?float $resultado): string
    {
        if ($resultado === null || $resultado < 6.5) {
            return '-';
        }

        return 'Aprovado';
    }

    /**
     * Texto da situação do componente.
     * O que a escola gravou vale para qualquer ano e componente.
     * Sem texto gravado, volta o cálculo de 6,5.
     */
    public static function textoSituacao(?float $resultado, ?string $salva): string
    {
        $texto = trim((string) $salva);
        if ($texto !== '') {
            return $texto;
        }

        return self::textoAprovado($resultado);
    }

    /**
     * @param array<string, string> $mapa chaves id:N e nome:chave
     */
    public static function buscarSituacaoNoMapa(array $mapa, int $materiaId, string $nome): ?string
    {
        if ($materiaId > 0 && isset($mapa['id:' . $materiaId])) {
            $porId = trim((string) $mapa['id:' . $materiaId]);
            if ($porId !== '') {
                return $porId;
            }
        }
        $chave = self::chaveNome($nome);
        if ($chave !== '' && isset($mapa['nome:' . $chave])) {
            $porNome = trim((string) $mapa['nome:' . $chave]);
            if ($porNome !== '') {
                return $porNome;
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    public function situacoesDoAluno(int $alunoId, int $ano): array
    {
        if ($alunoId <= 0 || $ano < 2000 || $ano > 2100) {
            return [];
        }

        return $this->ajustesDoAluno($alunoId, $ano)['situacoes'];
    }

    /**
     * @return array{ok:bool,situacao:string,mensagem:string}
     */
    public function salvarSituacaoComponente(
        int $alunoId,
        int $ano,
        int $materiaId,
        string $componente,
        string $situacao,
        int $usuarioId
    ): array {
        if ($alunoId <= 0 || $ano < 2000 || $ano > 2100) {
            return ['ok' => false, 'situacao' => '', 'mensagem' => 'Aluno ou ano inválido.'];
        }
        $componente = trim($componente);
        if (mb_strlen($componente) > 160) {
            $componente = mb_substr($componente, 0, 160);
        }
        $refs = self::referenciasDaSituacao($materiaId, $componente);
        if ($refs === []) {
            return ['ok' => false, 'situacao' => '', 'mensagem' => 'Componente não identificado.'];
        }
        $model = new Boletim26ColagSituacao();
        if (!$model->tabelaPronta()) {
            return [
                'ok' => false,
                'situacao' => '',
                'mensagem' => 'A situação ainda não pode ser salva. Rode a migration do boletim Colag no Master.',
            ];
        }
        $texto = self::normalizarSituacao($situacao);
        if ($texto === '') {
            $model->apagar($alunoId, $ano, $refs);
        } else {
            $model->gravar($alunoId, $ano, $refs, $texto, $usuarioId);
        }

        return [
            'ok' => true,
            'situacao' => $texto,
            'mensagem' => $texto === '' ? 'Situação voltou ao cálculo.' : 'Situação salva.',
        ];
    }

    public static function normalizarSituacao(string $texto): string
    {
        $texto = trim(strip_tags($texto));
        $texto = preg_replace('/\s+/u', ' ', $texto) ?? $texto;
        $texto = trim($texto);
        if (mb_strlen($texto) > 80) {
            $texto = mb_substr($texto, 0, 80);
        }

        return $texto;
    }

    /**
     * @return list<string>
     */
    private static function referenciasDaSituacao(int $materiaId, string $nome): array
    {
        $refs = [];
        if ($materiaId > 0) {
            $refs[] = 'id:' . $materiaId;
        }
        $chave = self::chaveNome($nome);
        if ($chave !== '') {
            $refs[] = 'nome:' . mb_substr($chave, 0, 160);
        }

        return $refs;
    }

    /**
     * Número do resultado final.
     * O que a escola gravou vale para qualquer ano e componente.
     * Sem número gravado, volta o cálculo da média com a recuperação.
     */
    public static function resultadoExibido(?float $calculado, ?float $salvo): ?float
    {
        return $salvo !== null ? $salvo : $calculado;
    }

    /**
     * @param array<string, float|int|string> $mapa chaves id:N e nome:chave
     */
    public static function buscarResultadoNoMapa(array $mapa, int $materiaId, string $nome): ?float
    {
        if ($materiaId > 0 && array_key_exists('id:' . $materiaId, $mapa) && is_numeric($mapa['id:' . $materiaId])) {
            return (float) $mapa['id:' . $materiaId];
        }
        $chave = self::chaveNome($nome);
        if ($chave !== '' && array_key_exists('nome:' . $chave, $mapa) && is_numeric($mapa['nome:' . $chave])) {
            return (float) $mapa['nome:' . $chave];
        }

        return null;
    }

    /**
     * @return array{ok:bool,valor:?float,mensagem:string}
     */
    public static function normalizarResultado(string $texto): array
    {
        $texto = trim(str_replace(',', '.', $texto));
        if ($texto === '' || in_array($texto, ['—', '-', '–', '−'], true)) {
            return ['ok' => true, 'valor' => null, 'mensagem' => ''];
        }
        if (!is_numeric($texto)) {
            return ['ok' => false, 'valor' => null, 'mensagem' => 'Informe a nota com vírgula, de 0 a 10.'];
        }
        $valor = round((float) $texto, 1);
        if ($valor < 0 || $valor > 10) {
            return ['ok' => false, 'valor' => null, 'mensagem' => 'A nota fica entre 0 e 10.'];
        }

        return ['ok' => true, 'valor' => $valor, 'mensagem' => ''];
    }

    /**
     * @return array{situacoes:array<string,string>,resultados:array<string,float>}
     */
    public function ajustesDoAluno(int $alunoId, int $ano): array
    {
        $vazio = ['situacoes' => [], 'resultados' => []];
        if ($alunoId <= 0 || $ano < 2000 || $ano > 2100) {
            return $vazio;
        }

        return (new Boletim26ColagSituacao())->ajustes($alunoId, $ano);
    }

    /**
     * @return array{ok:bool,resultado:string,situacao_calculada:string,mensagem:string}
     */
    public function salvarResultadoComponente(
        int $alunoId,
        int $ano,
        int $materiaId,
        string $componente,
        string $resultado,
        string $calculado,
        int $usuarioId
    ): array {
        $falha = ['ok' => false, 'resultado' => '', 'situacao_calculada' => '', 'mensagem' => ''];
        if ($alunoId <= 0 || $ano < 2000 || $ano > 2100) {
            $falha['mensagem'] = 'Aluno ou ano inválido.';

            return $falha;
        }
        $componente = trim($componente);
        if (mb_strlen($componente) > 160) {
            $componente = mb_substr($componente, 0, 160);
        }
        $refs = self::referenciasDaSituacao($materiaId, $componente);
        if ($refs === []) {
            $falha['mensagem'] = 'Componente não identificado.';

            return $falha;
        }
        $nota = self::normalizarResultado($resultado);
        if (!$nota['ok']) {
            $falha['mensagem'] = $nota['mensagem'];

            return $falha;
        }
        $model = new Boletim26ColagSituacao();
        if (!$model->tabelaPronta() || !$model->colunaResultadoPronta()) {
            $falha['mensagem'] = 'O resultado final ainda não pode ser salvo. Rode a migration do boletim Colag no Master.';

            return $falha;
        }
        if ($nota['valor'] === null) {
            $model->apagarResultado($alunoId, $ano, $refs);
        } else {
            $model->gravarResultado($alunoId, $ano, $refs, $nota['valor'], $usuarioId);
        }
        $efetivo = $nota['valor'];
        if ($efetivo === null) {
            $base = self::normalizarResultado($calculado);
            $efetivo = $base['ok'] ? $base['valor'] : null;
        }

        return [
            'ok' => true,
            'resultado' => $nota['valor'] === null ? '' : number_format($nota['valor'], 1, ',', ''),
            'situacao_calculada' => self::textoAprovado($efetivo),
            'mensagem' => $nota['valor'] === null ? 'Resultado final voltou ao cálculo.' : 'Resultado final salvo.',
        ];
    }

    /**
     * Troca a coluna de resultado final da simulação oficial pelo resultado do Colag.
     *
     * @param array<string,mixed> $simulacao
     * @return array<string,mixed>
     */
    public function aplicarResultadoNaSimulacao(array $simulacao, int $alunoId, int $turmaId, int $bimestre, int $ano, bool $comBonusAdmin = false): array
    {
        if (!self::ativo() || $bimestre < 1 || $bimestre > 4) {
            return $simulacao;
        }
        $mapa = $this->resultadosPorBimestre($alunoId, $turmaId, $ano, $comBonusAdmin)[$bimestre] ?? [];
        if ($mapa === []) {
            return $simulacao;
        }
        foreach (['matriz_materias', 'matriz_materias_boletim'] as $chaveMatriz) {
            if (!is_array($simulacao[$chaveMatriz] ?? null)) {
                continue;
            }
            $simulacao[$chaveMatriz] = $this->aplicarResultadoNaMatriz($simulacao[$chaveMatriz], $mapa);
        }

        return $simulacao;
    }

    /**
     * Tabela de notas do boletim do Colag, para o demonstrativo oficial no detalhe do aluno.
     */
    public function htmlNotasDoAluno(int $alunoId, int $bimestre, int $ano, bool $comBonusAdmin = false): string
    {
        if (!self::ativo() || $alunoId <= 0 || $bimestre < 1 || $bimestre > 4) {
            return '';
        }
        $bonusAnterior = $this->bonusAdminQuartoBimestre;
        $jornadaAnterior = $this->jornadaAte;
        $this->bonusAdminQuartoBimestre = $comBonusAdmin;
        $this->aplicarCorteJornadaAdminSeAtivo();
        try {
            $ano = ($ano >= 2000 && $ano <= 2100) ? $ano : (int) date('Y');
            $turmaId = (int) (new AlunoTurmaResolver())->getTurmaPrincipal($alunoId);
            if ($turmaId <= 0) {
                return '';
            }
            $turma = $this->turmaPorId($this->turmasMedio(), $turmaId);
            if ($turma === null) {
                return '';
            }
            $nome = '';
            try {
                foreach ((new AlunoTurmaResolver())->listarAlunosPorTurma($turmaId) as $row) {
                    if ((int) ($row['id'] ?? 0) === $alunoId) {
                        $nome = trim((string) ($row['nome'] ?? ''));
                        break;
                    }
                }
            } catch (\Throwable $e) {
                $nome = '';
            }
            $relatorios = [[
                'aluno' => ['id' => $alunoId, 'nome' => $nome, 'ra' => ''],
                'turma' => $turma,
                'demonstrativos' => [$this->montarBimestre($turma, $alunoId, $bimestre, $ano)],
            ]];
            $painel = [
                'nota_minima' => null,
                'nota_campo' => 'resultado',
                'bimestre' => $bimestre,
                'bimestres' => [$bimestre],
            ];
            $exibir = 'notas';
            $somentePortal = 'notas';
            ob_start();
            include dirname(__DIR__) . '/Views/estilo_tabela.php';
            include dirname(__DIR__) . '/Views/admin/_fragmento.php';

            return (string) ob_get_clean();
        } finally {
            $this->bonusAdminQuartoBimestre = $bonusAnterior;
            $this->jornadaAte = $jornadaAnterior;
        }
    }

    /**
     * @param array<string,mixed> $matriz
     * @param array<string, float> $mapa
     * @return array<string,mixed>
     */
    private function aplicarResultadoNaMatriz(array $matriz, array $mapa): array
    {
        $codigos = [];
        foreach (is_array($matriz['colunas'] ?? null) ? $matriz['colunas'] : [] as $coluna) {
            if (!is_array($coluna)) {
                continue;
            }
            if (!\App\Helpers\BoletimQuadroLayoutHelper::colunaEhResultadoResumo($coluna)
                && !\App\Helpers\BoletimQuadroLayoutHelper::colunaEhResultadoFinalOficial($coluna)) {
                continue;
            }
            $codigo = trim((string) ($coluna['codigo'] ?? ''));
            if ($codigo !== '') {
                $codigos[$codigo] = true;
            }
        }
        if ($codigos === []) {
            return $matriz;
        }
        $linhas = [];
        foreach (is_array($matriz['linhas'] ?? null) ? $matriz['linhas'] : [] as $linha) {
            if (!is_array($linha)) {
                $linhas[] = $linha;
                continue;
            }
            $mid = (int) ($linha['materia_id'] ?? 0);
            $nome = $this->chave((string) ($linha['materia_nome'] ?? ''));
            $valor = $mid > 0 ? ($mapa['id:' . $mid] ?? null) : null;
            if ($valor === null && $nome !== '') {
                $valor = $mapa['nome:' . $nome] ?? null;
            }
            if ($valor !== null) {
                $notas = is_array($linha['notas'] ?? null) ? $linha['notas'] : [];
                foreach (array_keys($codigos) as $codigo) {
                    $notas[$codigo] = $valor;
                }
                $linha['notas'] = $notas;
            }
            $linhas[] = $linha;
        }
        $matriz['linhas'] = $linhas;

        return $matriz;
    }

    /**
     * @param list<array<string,mixed>> $turmas
     * @return list<array{id:int,nome:string,ra:string,turma_id:int,turma_nome:string}>
     */
    private function alunosDoEscopo(array $turmas): array
    {
        $alunos = [];
        $vistos = [];
        foreach ($turmas as $turma) {
            $turmaId = (int) ($turma['id'] ?? 0);
            foreach ($this->alunosDaTurma($turmaId) as $aluno) {
                $id = (int) $aluno['id'];
                if (isset($vistos[$id])) {
                    continue;
                }
                $vistos[$id] = true;
                $aluno['turma_id'] = $turmaId;
                $aluno['turma_nome'] = (string) ($turma['nome'] ?? '');
                $alunos[] = $aluno;
            }
        }
        usort($alunos, static function (array $a, array $b): int {
            $na = (int) ($a['numero_chamada'] ?? 0);
            $nb = (int) ($b['numero_chamada'] ?? 0);
            if ($na > 0 && $nb > 0 && $na !== $nb) {
                return $na <=> $nb;
            }
            if ($na > 0 && $nb <= 0) {
                return -1;
            }
            if ($nb > 0 && $na <= 0) {
                return 1;
            }

            return strcasecmp((string) $a['nome'], (string) $b['nome']);
        });

        return $alunos;
    }

    /**
     * @param list<array<string,mixed>> $turmas
     * @return array<string,mixed>|null
     */
    private function turmaPorId(array $turmas, int $turmaId): ?array
    {
        foreach ($turmas as $turma) {
            if ((int) ($turma['id'] ?? 0) === $turmaId) {
                return $turma;
            }
        }

        return null;
    }

    /**
     * @param array<string,mixed> $turma
     * @return array<string,mixed>
     */
    private function montarBimestre(array $turma, int $alunoId, int $bimestre, int $ano): array
    {
        $serie = (int) ($turma['ano_serie'] ?? 0);
        $terceira = $serie === 3;
        $linhasBase = $this->linhasDaSerie($serie);
        $blocoDaMateria = [];
        foreach ($linhasBase as $linhaBase) {
            $blocoDaMateria[(int) $linhaBase['materia_id']] = (string) ($linhaBase['bloco'] ?? 'a');
        }
        $provas = $this->juntarRecuperacaoDoSemestre(
            $this->leitura->provasDoBimestre((int) $turma['id'], $bimestre, $ano),
            (int) $turma['id'],
            $bimestre,
            $ano
        );
        $blocoIds = [];
        foreach ($provas as $prova) {
            $id = (int) ($prova['id'] ?? 0);
            if ($id > 0) {
                $blocoIds[] = $id;
            }
        }
        $materiasBloco = $this->leitura->materiasPorBloco($blocoIds);
        $rotulos = $this->rotulosQuadro($blocoIds);
        $notas = $this->indexarNotas($this->leitura->notasLancadas($alunoId, $blocoIds));
        $acertos = $this->leitura->acertosPorBloco($alunoId, $blocoIds);
        $jornada = $this->aplicarJornadaNasMaterias(
            $this->jornadaDoBimestre($alunoId, (int) $turma['id'], $bimestre, $ano),
            $linhasBase
        );
        $faltas = $this->faltasPorMateria($alunoId, (int) $turma['id'], $ano, $bimestre);

        $notasRecFinal = null;
        $celulas = [];
        foreach ($provas as $prova) {
            $blocoId = (int) ($prova['id'] ?? 0);
            $peca = $this->pecaDaProva($prova);
            if ($peca === '') {
                continue;
            }
            $semana = $this->semanaDaProva($prova, $rotulos[$blocoId] ?? []);
            $materias = $materiasBloco[$blocoId] ?? [];
            if ($peca === 'semanal' && !$terceira) {
                $this->guardarSemana($celulas, $blocoId, $semana, $materias, $notas, $acertos, $blocoDaMateria);
                continue;
            }
            if ($peca === 'semanal') {
                continue;
            }
            if ($peca === 'rec_final') {
                if ($notasRecFinal === null) {
                    $notasRecFinal = $this->notasRecuperacaoFinal($alunoId, (int) $turma['id'], $bimestre, $ano);
                }
                $this->guardarNota($celulas, $peca, $blocoId, $materias, $notasRecFinal, []);
                continue;
            }
            $this->guardarNota($celulas, $peca, $blocoId, $materias, $notas, $acertos);
        }
        $this->completarEnacDaArte($celulas, $linhasBase);

        $semanasBimestre = $terceira ? [] : $this->semanasDoBimestre($bimestre);
        $linhas = [];
        foreach ($linhasBase as $linha) {
            $linhas[] = $this->fecharLinha($linha, $celulas, $jornada, $faltas, $terceira, $semanasBimestre);
        }
        $linhas = $this->fecharGrupos($linhas, $terceira, $semanasBimestre, $bimestre);
        $linhas = array_values(array_filter(
            $linhas,
            fn (array $linha): bool => !$this->ehRedacao((string) ($linha['nome'] ?? ''))
        ));
        $linhas = $this->aplicarSomaDosProfessores($linhas, $alunoId, (int) ($turma['id'] ?? 0), $bimestre, $ano, $terceira);
        $linhas = $this->aplicarNotaChegadaMeioAno($linhas, $alunoId, $bimestre, $ano);
        $linhas = $this->aplicarBonusAdminQuartoBimestre($linhas, $bimestre);
        $blocos = $this->partirBlocos($linhas, $terceira, $bimestre);

        return [
            'bimestre' => $bimestre,
            'serie' => $serie,
            'terceira' => $terceira,
            'blocos' => $blocos,
        ];
    }

    /**
     * @param array<string,mixed> $turma
     */
    private function ehItinerario(array $turma): bool
    {
        return (string) ($turma['curso_tipo'] ?? '') === 'extra';
    }

    private function turmaHumanidades(array $turma): bool
    {
        $nome = mb_strtolower(trim((string) ($turma['nome'] ?? '')), 'UTF-8');
        $nome = strtr($nome, [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a',
            'é' => 'e', 'ê' => 'e', 'í' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
        ]);

        return str_contains($nome, 'humanidade');
    }

    /**
     * Boletim do itinerário: uma nota e a falta por componente, sem o quadro semanal.
     *
     * @param array<string,mixed> $turma
     * @return array<string,mixed>
     */
    private function montarBimestreItinerario(array $turma, int $alunoId, int $bimestre, int $ano): array
    {
        $turmaId = (int) ($turma['id'] ?? 0);
        $materias = $this->materiasDoItinerario($turmaId);
        $blocosLancamento = [];
        foreach ($this->leitura->provasDoBimestre($turmaId, $bimestre, $ano) as $prova) {
            if (strtolower(trim((string) ($prova['formato_evento'] ?? ''))) !== 'lancamento_nota') {
                continue;
            }
            $blocoId = (int) ($prova['id'] ?? 0);
            if ($blocoId > 0) {
                $blocosLancamento[$blocoId] = true;
            }
        }
        $notasPorMateria = [];
        foreach ($this->leitura->notasPorProfessorNoBimestre($alunoId, $bimestre, $ano) as $nota) {
            $materiaId = (int) ($nota['materia_id'] ?? 0);
            $notaTurma = (int) ($nota['turma_id'] ?? 0);
            $blocoId = (int) ($nota['bloco_id'] ?? 0);
            $formato = strtolower(trim((string) ($nota['formato_evento'] ?? '')));
            if ($materiaId <= 0 || $formato !== 'lancamento_nota' || !isset($blocosLancamento[$blocoId])) {
                continue;
            }
            if ($notaTurma > 0 && $notaTurma !== $turmaId) {
                continue;
            }
            if (!isset($materias[$materiaId]) || !$this->materiaDoAlunoNoItinerario($turmaId, $alunoId, $materiaId, $ano)) {
                continue;
            }
            $notasPorMateria[$materiaId][] = $nota;
        }
        $faltas = $this->faltasPorMateria($alunoId, $turmaId, $ano, $bimestre);
        $linhas = [];
        foreach ($materias as $materiaId => $nome) {
            if (!$this->materiaDoAlunoNoItinerario($turmaId, $alunoId, (int) $materiaId, $ano)) {
                continue;
            }
            if ($this->ehPortugues($nome) && $this->turmaHumanidades($turma)) {
                continue;
            }
            $nota = $this->notaDoItinerario($notasPorMateria[$materiaId] ?? []);
            $linhas[] = [
                'materia_id' => (int) $materiaId,
                'nome' => $nome,
                'bloco' => 'u',
                'filha' => false,
                'pai_nome' => '',
                'semanas' => [],
                'total_n' => null,
                'total_q' => null,
                'media_sem' => null,
                'prova_bim' => $nota,
                'jornada' => null,
                'media' => $nota,
                'enac' => null,
                'media_bim' => $nota,
                'rec' => null,
                'rec_final' => null,
                'resultado' => $nota,
                'faltas' => array_key_exists((int) $materiaId, $faltas) ? $faltas[(int) $materiaId] : null,
            ];
        }
        $linhas = $this->aplicarNotaChegadaMeioAno($linhas, $alunoId, $bimestre, $ano);

        return [
            'bimestre' => $bimestre,
            'serie' => (int) ($turma['ano_serie'] ?? 0),
            'terceira' => false,
            'itinerario' => true,
            'blocos' => [[
                'titulo' => 'Itinerário',
                'semanas' => [],
                'linhas' => $linhas,
            ]],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function materiasDoItinerario(int $turmaId): array
    {
        if ($turmaId <= 0) {
            return [];
        }
        if (isset($this->materiasItinerarioCache[$turmaId])) {
            return $this->materiasItinerarioCache[$turmaId];
        }
        $catalogo = [];
        foreach ($this->catalogoMaterias() as $materia) {
            $id = (int) ($materia['id'] ?? 0);
            if ($id > 0) {
                $catalogo[$id] = $materia;
            }
        }
        $tiposItinerario = ['itinerario_formativo', 'eletiva', 'complementar', 'extracurricular'];
        $candidatas = [];
        foreach ($this->leitura->materiasIdsDaTurma($turmaId) as $id) {
            if (isset($catalogo[$id])) {
                $candidatas[] = $catalogo[$id];
            }
        }
        $temTipo = false;
        foreach ($candidatas as $materia) {
            if (in_array((string) ($materia['tipo'] ?? ''), $tiposItinerario, true)) {
                $temTipo = true;
                break;
            }
        }
        $raizes = [];
        $todas = [];
        foreach ($candidatas as $materia) {
            if ($temTipo && !in_array((string) ($materia['tipo'] ?? ''), $tiposItinerario, true)) {
                continue;
            }
            $id = (int) ($materia['id'] ?? 0);
            $nome = trim((string) ($materia['nome'] ?? ''));
            if ($id <= 0 || $nome === '') {
                continue;
            }
            $item = ['id' => $id, 'nome' => $nome, 'pai' => (int) ($materia['pai_id'] ?? 0)];
            $todas[] = $item;
            if ($item['pai'] <= 0) {
                $raizes[] = $item;
            }
        }
        $lista = $raizes !== [] ? $raizes : $todas;
        usort($lista, static fn (array $a, array $b): int => strcasecmp((string) $a['nome'], (string) $b['nome']));
        $mapa = [];
        foreach ($lista as $item) {
            $mapa[(int) $item['id']] = (string) $item['nome'];
        }

        return $this->materiasItinerarioCache[$turmaId] = $mapa;
    }

    /**
     * Lista do evento avaliativo deste itinerário, ou null se o evento não restringe.
     *
     * @return array{alunos:array<int,true>,materias:array<int,array<int,true>>}|null
     */
    private function convocacaoDoItinerario(int $turmaId, int $ano): ?array
    {
        $chave = $turmaId . ':' . $ano;
        if (array_key_exists($chave, $this->convocacaoItinerarioCache)) {
            return $this->convocacaoItinerarioCache[$chave];
        }

        return $this->convocacaoItinerarioCache[$chave] = $this->leitura->convocacaoDoItinerario($turmaId, $ano);
    }

    private function materiaDoAlunoNoItinerario(int $turmaId, int $alunoId, int $materiaId, int $ano): bool
    {
        $convocacao = $this->convocacaoDoItinerario($turmaId, $ano);
        if ($convocacao === null) {
            return true;
        }
        $materias = $convocacao['materias'][$alunoId] ?? [];
        if ($materias === []) {
            return false;
        }
        if (isset($materias[0]) || ($materiaId > 0 && isset($materias[$materiaId]))) {
            return true;
        }
        $daTurma = $this->materiasDoItinerario($turmaId);
        foreach (array_keys($materias) as $id) {
            if (isset($daTurma[(int) $id])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Uma nota por componente. Prefere o lançamento fechado; senão a média do que houver.
     *
     * @param list<array<string,mixed>> $notas
     */
    private function notaDoItinerario(array $notas): ?float
    {
        $porFechada = [];
        $porOutra = [];
        foreach ($notas as $nota) {
            if (!is_numeric($nota['nota'] ?? null)) {
                continue;
            }
            $semana = (int) ($nota['semana'] ?? 0);
            $formato = strtolower(trim((string) ($nota['formato_evento'] ?? '')));
            $blob = $this->chave((string) ($nota['titulo'] ?? '') . ' ' . (string) ($nota['tipo_nome'] ?? ''));
            $fechada = $formato === 'lancamento_nota'
                || str_contains($blob, 'itinerar')
                || str_contains($blob, 'bimest')
                || str_contains($blob, 'prova')
                || $semana < 1;
            if ($semana >= 1 && $formato !== 'lancamento_nota' && !str_contains($blob, 'itinerar') && !str_contains($blob, 'bimest') && !str_contains($blob, 'prova')) {
                $fechada = false;
            }
            $professorId = (int) ($nota['professor_id'] ?? 0);
            $valor = (float) $nota['nota'];
            if ($fechada) {
                if (!isset($porFechada[$professorId]) || $valor > $porFechada[$professorId]) {
                    $porFechada[$professorId] = $valor;
                }
                continue;
            }
            if (!isset($porOutra[$professorId]) || $valor > $porOutra[$professorId]) {
                $porOutra[$professorId] = $valor;
            }
        }
        $escolhidas = $porFechada !== [] ? $porFechada : $porOutra;
        if ($escolhidas === []) {
            return null;
        }
        $media = $this->mediaLista(array_values($escolhidas));

        return $media === null ? null : round($media, 1);
    }

    /**
     * 4º bimestre: Resultado final +1,0 (teto 10,0) — admin, aluno e pais.
     *
     * @param list<array<string,mixed>> $linhas
     * @return list<array<string,mixed>>
     */
    private function aplicarBonusAdminQuartoBimestre(array $linhas, int $bimestre): array
    {
        if (!$this->bonusAdminQuartoBimestre || $bimestre !== 4) {
            return $linhas;
        }
        foreach ($linhas as $i => $linha) {
            if (!empty($linha['chegada_meio_ano']) || !is_numeric($linha['resultado'] ?? null)) {
                continue;
            }
            $linhas[$i]['resultado'] = $this->meio(min(10.0, (float) $linha['resultado'] + 1.0));
        }

        return $linhas;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function turmasMedio(): array
    {
        $out = [];
        foreach ($this->leitura->listarTurmas() as $turma) {
            $ano = $this->anoSerie(
                (string) ($turma['serie_nome'] ?? ''),
                trim((string) ($turma['curso_nome'] ?? '') . ' ' . (string) ($turma['tipo_ensino'] ?? '')),
                (string) ($turma['nome'] ?? '')
            );
            if ($ano < 1) {
                continue;
            }
            $turma['ano_serie'] = $ano;
            $out[] = $turma;
        }
        usort($out, static function (array $a, array $b): int {
            $cmp = ((int) $a['ano_serie']) <=> ((int) $b['ano_serie']);
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcasecmp((string) $a['nome'], (string) $b['nome']);
        });

        return $out;
    }

    /**
     * @return list<array{id:int,nome:string,ra:string,status:string,numero_chamada:int}>
     */
    private function alunosDaTurma(int $turmaId): array
    {
        try {
            $rows = (new AlunoTurmaResolver())->listarAlunosPorTurma($turmaId);
        } catch (\Throwable $e) {
            return [];
        }
        $mapaChamada = $this->mapaNumeroChamada($turmaId);
        $out = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0 || !$this->alunoAtivo($row) || AlunoLancamentoNotaHelper::ehAlunoTesteOcultar((string) ($row['nome'] ?? ''))) {
                continue;
            }
            $out[] = [
                'id' => $id,
                'nome' => trim((string) ($row['nome'] ?? '')),
                'ra' => trim((string) ($row['ra'] ?? $row['matricula'] ?? '')),
                'status' => (string) ($row['status'] ?? ''),
                'numero_chamada' => (int) ($mapaChamada[$id] ?? 0),
            ];
        }
        usort($out, static function (array $a, array $b): int {
            $na = (int) ($a['numero_chamada'] ?? 0);
            $nb = (int) ($b['numero_chamada'] ?? 0);
            if ($na > 0 && $nb > 0 && $na !== $nb) {
                return $na <=> $nb;
            }
            if ($na > 0 && $nb <= 0) {
                return -1;
            }
            if ($nb > 0 && $na <= 0) {
                return 1;
            }

            return strcasecmp((string) $a['nome'], (string) $b['nome']);
        });

        return $out;
    }

    /**
     * Numeração da lista de chamada da turma (ano da turma ou mais recente).
     *
     * @return array<int,int> aluno_id => numero_chamada
     */
    private function mapaNumeroChamada(int $turmaId): array
    {
        if ($turmaId <= 0) {
            return [];
        }
        try {
            $db = Database::getInstance();
            $anoTurma = (int) (($db->fetch(
                'SELECT ano_letivo FROM turmas WHERE id = :id LIMIT 1',
                ['id' => $turmaId]
            ) ?: [])['ano_letivo'] ?? 0);
            if ($anoTurma > 0) {
                $rows = $db->fetchAll(
                    'SELECT c.aluno_id, c.numero_chamada
                     FROM alunos_turma_chamada c
                     INNER JOIN ano_letivo al ON al.id = c.ano_letivo_id
                     WHERE c.turma_id = :turma
                       AND CAST(al.ano AS UNSIGNED) = :ano',
                    ['turma' => $turmaId, 'ano' => $anoTurma]
                ) ?: [];
            } else {
                $rows = $db->fetchAll(
                    'SELECT c.aluno_id, c.numero_chamada
                     FROM alunos_turma_chamada c
                     WHERE c.turma_id = :turma
                     ORDER BY c.ano_letivo_id DESC, c.id DESC',
                    ['turma' => $turmaId]
                ) ?: [];
            }
        } catch (\Throwable $e) {
            return [];
        }
        $mapa = [];
        foreach ($rows as $row) {
            $alunoId = (int) ($row['aluno_id'] ?? 0);
            $numero = (int) ($row['numero_chamada'] ?? 0);
            if ($alunoId <= 0 || $numero <= 0 || isset($mapa[$alunoId])) {
                continue;
            }
            $mapa[$alunoId] = $numero;
        }

        return $mapa;
    }

    /**
     * Bimestres ainda abertos na data em que a matrícula foi encerrada.
     * Quem segue com matrícula ativa no ano não entra.
     *
     * @param array<int,int> $alunoIds
     * @return array<int, list<int>>
     */
    private function bimestresInterrompidosPorSaida(array $alunoIds, int $ano): array
    {
        $alunoIds = array_values(array_unique(array_filter(
            array_map('intval', $alunoIds),
            static fn (int $id): bool => $id > 0
        )));
        if ($alunoIds === [] || $ano < 2000) {
            return [];
        }
        $params = ['ano' => $ano];
        $marcas = [];
        foreach ($alunoIds as $indice => $id) {
            $chave = 'aluno' . $indice;
            $marcas[] = ':' . $chave;
            $params[$chave] = $id;
        }
        try {
            $rows = Database::getInstance()->fetchAll(
                'SELECT m.aluno_id, m.status, m.data_saida
                   FROM matricula m
                   INNER JOIN ano_letivo al ON al.id = m.ano_letivo_id
                  WHERE al.ano = :ano
                    AND m.aluno_id IN (' . implode(', ', $marcas) . ')',
                $params
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $ativas = [];
        $saidas = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['aluno_id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $saida = substr(trim((string) ($row['data_saida'] ?? '')), 0, 10);
            if ((string) ($row['status'] ?? '') === 'ativa' && $saida === '') {
                $ativas[$id] = true;
                continue;
            }
            if ($saida !== '' && $saida > ($saidas[$id] ?? '')) {
                $saidas[$id] = $saida;
            }
        }
        $out = [];
        foreach ($saidas as $id => $saida) {
            if (!empty($ativas[$id])) {
                continue;
            }
            $numeros = [];
            foreach ([1, 2, 3, 4] as $numero) {
                $fim = substr(trim((string) (\App\Core\PeriodoLetivo::intervalo($ano, $numero)['fim'] ?? '')), 0, 10);
                if ($fim !== '' && $saida < $fim) {
                    $numeros[] = $numero;
                }
            }
            if ($numeros !== []) {
                $out[(int) $id] = $numeros;
            }
        }

        return $out;
    }

    /**
     * @param array<string,mixed> $aluno
     */
    private function alunoAtivo(array $aluno): bool
    {
        if (array_key_exists('ativo', $aluno) && $aluno['ativo'] !== null && $aluno['ativo'] !== '') {
            return (int) $aluno['ativo'] === 1;
        }
        $status = strtoupper(trim((string) ($aluno['status'] ?? '')));

        return $status !== 'INACTIVE';
    }

    /**
     * @return list<array{materia_id:int,nome:string,bloco:string,filha:bool,pai_nome:string}>
     */
    private function linhasDaSerie(int $serie): array
    {
        if (isset($this->linhasSerieCache[$serie])) {
            return $this->linhasSerieCache[$serie];
        }
        $catalogo = $this->catalogoMaterias();
        $mapas = $this->mapasQuadro();
        $ordemA = ['lingua portuguesa', 'educacao fisica', 'arte', 'ingles', 'fisica', 'biologia', 'sociologia'];
        $ordemB = ['matematica', 'historia', 'geografia', 'quimica', 'filosofia'];
        $linhas = [];
        $vistos = [];
        foreach ($catalogo as $materia) {
            $id = (int) ($materia['id'] ?? 0);
            $nome = trim((string) ($materia['nome'] ?? ''));
            $pai = (int) ($materia['pai_id'] ?? 0);
            if ($id <= 0 || $nome === '' || $pai > 0) {
                continue;
            }
            $bloco = isset($mapas['B'][$id]) && !isset($mapas['A'][$id]) ? 'b' : 'a';
            $fixa = $this->ehPortugues($nome) || $this->ehEducacaoFisica($nome) || $this->ehArte($nome);
            if ($mapas['tem'] && !isset($mapas['A'][$id]) && !isset($mapas['B'][$id]) && !$fixa) {
                continue;
            }
            if (!$mapas['tem']) {
                $chave = $this->chaveOrdem($nome);
                if (in_array($chave, $ordemB, true)) {
                    $bloco = 'b';
                } elseif (!in_array($chave, $ordemA, true) && !$this->ehPortugues($nome)) {
                    continue;
                }
            }
            $linhas[] = [
                'materia_id' => $id,
                'nome' => $nome,
                'bloco' => $serie === 3 ? 'u' : $bloco,
                'filha' => false,
                'pai_nome' => '',
            ];
            $vistos[$id] = true;
            foreach ($catalogo as $filha) {
                $fid = (int) ($filha['id'] ?? 0);
                $fpai = (int) ($filha['pai_id'] ?? 0);
                if ($fid <= 0 || $fpai !== $id || isset($vistos[$fid])) {
                    continue;
                }
                $linhas[] = [
                    'materia_id' => $fid,
                    'nome' => trim((string) ($filha['nome'] ?? '')),
                    'bloco' => $serie === 3 ? 'u' : $bloco,
                    'filha' => true,
                    'pai_nome' => $nome,
                ];
                $vistos[$fid] = true;
            }
        }
        if ($serie === 3) {
            return $this->linhasSerieCache[$serie] = $linhas;
        }
        $peso = [];
        foreach ($ordemA as $i => $nome) {
            $peso['a|' . $nome] = $i;
        }
        foreach ($ordemB as $i => $nome) {
            $peso['b|' . $nome] = $i;
        }
        usort($linhas, function (array $a, array $b) use ($peso): int {
            $ba = (string) $a['bloco'];
            $bb = (string) $b['bloco'];
            if ($ba !== $bb) {
                return $ba <=> $bb;
            }
            $pa = $peso[$ba . '|' . $this->chaveOrdem((string) ($a['filha'] ? $a['pai_nome'] : $a['nome']))] ?? 50;
            $pb = $peso[$bb . '|' . $this->chaveOrdem((string) ($b['filha'] ? $b['pai_nome'] : $b['nome']))] ?? 50;
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }
            $fa = !empty($a['filha']) ? 1 : 0;
            $fb = !empty($b['filha']) ? 1 : 0;
            if ($fa !== $fb) {
                return $fa <=> $fb;
            }

            return strcasecmp((string) $a['nome'], (string) $b['nome']);
        });

        return $this->linhasSerieCache[$serie] = $linhas;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function catalogoMaterias(): array
    {
        try {
            return (new ComponenteCurricular())->getAll(true) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @return array{tem:bool,A:array<int,true>,B:array<int,true>}
     */
    private function mapasQuadro(): array
    {
        $out = ['tem' => false, 'A' => [], 'B' => []];
        try {
            $bruto = (new GrupoRegrasNotasService())->materiasQuadroPadrao(null);
        } catch (\Throwable $e) {
            return $out;
        }
        foreach (['A', 'B'] as $letra) {
            foreach (is_array($bruto[$letra] ?? null) ? $bruto[$letra] : [] as $materia) {
                $id = (int) ($materia['id'] ?? 0);
                if ($id > 0) {
                    $out[$letra][$id] = true;
                    $out['tem'] = true;
                }
            }
        }

        return $out;
    }

    /**
     * @param list<int> $blocoIds
     * @return array<int, list<array{bloco:string,semana:string}>>
     */
    private function rotulosQuadro(array $blocoIds): array
    {
        if ($blocoIds === []) {
            return [];
        }
        try {
            $rotulos = (new ExamBlock())->rotulosQuadroPorBlocoIds($blocoIds);
        } catch (\Throwable $e) {
            return [];
        }

        return is_array($rotulos) ? $rotulos : [];
    }

    /**
     * @param list<array{bloco_id:int,materia_id:int,nota:float}> $notas
     * @return array<int, array<int, list<float>>>
     */
    private function indexarNotas(array $notas): array
    {
        $out = [];
        foreach ($notas as $nota) {
            $bid = (int) $nota['bloco_id'];
            $mid = (int) $nota['materia_id'];
            if ($bid > 0 && $mid > 0 && is_numeric($nota['nota'] ?? null)) {
                $out[$bid][$mid][] = (float) $nota['nota'];
            }
        }

        return $out;
    }

    /**
     * A recuperação semestral do 1º semestre entra no 1º e no 2º bimestre.
     * A do 2º semestre entra no 3º e no 4º.
     *
     * @param list<array<string,mixed>> $provas
     * @return list<array<string,mixed>>
     */
    private function juntarRecuperacaoDoSemestre(array $provas, int $turmaId, int $bimestre, int $ano): array
    {
        $par = [1 => 2, 2 => 1, 3 => 4, 4 => 3][$bimestre] ?? 0;
        if ($par < 1) {
            return $provas;
        }
        $vistos = [];
        foreach ($provas as $prova) {
            $vistos[(int) ($prova['id'] ?? 0)] = true;
        }
        foreach ($this->leitura->provasDoBimestre($turmaId, $par, $ano) as $prova) {
            $id = (int) ($prova['id'] ?? 0);
            if ($id <= 0 || isset($vistos[$id]) || $this->pecaDaProva($prova) !== 'rec') {
                continue;
            }
            $provas[] = $prova;
            $vistos[$id] = true;
        }

        return $provas;
    }

    /**
     * Nota da recuperação final por bloco e matéria.
     * Cada professor conta uma vez; vários professores viram média.
     * Não soma as linhas, para não dobrar a nota de quem lançou.
     *
     * @return array<int, array<int, list<float>>>
     */
    private function notasRecuperacaoFinal(int $alunoId, int $turmaId, int $bimestre, int $ano): array
    {
        $porProfessor = [];
        foreach ($this->leitura->notasPorProfessorNoBimestre($alunoId, $bimestre, $ano) as $nota) {
            if ($this->pecaDaProva($nota) !== 'rec_final' || !is_numeric($nota['nota'] ?? null)) {
                continue;
            }
            $blocoId = (int) ($nota['bloco_id'] ?? 0);
            $materiaId = (int) ($nota['materia_id'] ?? 0);
            $notaTurma = (int) ($nota['turma_id'] ?? 0);
            if ($blocoId <= 0 || $materiaId <= 0) {
                continue;
            }
            if ($turmaId > 0 && $notaTurma > 0 && $notaTurma !== $turmaId) {
                continue;
            }
            $professorId = (int) ($nota['professor_id'] ?? 0);
            $valor = (float) $nota['nota'];
            $atual = $porProfessor[$blocoId][$materiaId][$professorId] ?? null;
            if ($atual === null || $valor > $atual) {
                $porProfessor[$blocoId][$materiaId][$professorId] = $valor;
            }
        }
        $out = [];
        foreach ($porProfessor as $blocoId => $materias) {
            foreach ($materias as $materiaId => $valores) {
                if ($valores === []) {
                    continue;
                }
                $media = array_sum($valores) / count($valores);
                $out[(int) $blocoId][(int) $materiaId] = [$this->meio($media)];
            }
        }

        return $out;
    }

    /**
     * @param array<string,mixed> $prova
     */
    private function pecaDaProva(array $prova): string
    {
        $blob = $this->chave((string) ($prova['titulo'] ?? '') . ' ' . (string) ($prova['tipo_nome'] ?? ''));
        if (str_contains($blob, 'itinerar')) {
            return '';
        }
        if (str_contains($blob, 'semanal')) {
            return 'semanal';
        }
        if (str_contains($blob, 'enac')) {
            return 'enac';
        }
        if (str_contains($blob, 'recup') && str_contains($blob, 'final')) {
            return 'rec_final';
        }
        if (str_contains($blob, 'recup')) {
            return 'rec';
        }
        if (str_contains($blob, 'bimest') || str_contains($blob, 'prova bim')) {
            return 'prova_bim';
        }
        if ($this->ehLancamentoDeNota($prova) && !$this->semanaPreenchida($prova)) {
            return 'prova_bim';
        }
        if ($this->semanaPreenchida($prova)) {
            return 'semanal';
        }

        return '';
    }

    /**
     * @param array<string,mixed> $prova
     */
    private function ehLancamentoDeNota(array $prova): bool
    {
        return strtolower(trim((string) ($prova['formato_evento'] ?? ''))) === 'lancamento_nota';
    }

    /**
     * @param array<string,mixed> $prova
     */
    private function semanaPreenchida(array $prova): bool
    {
        $semana = (int) ($prova['semana'] ?? 0);

        return $semana >= 1 && $semana <= 6;
    }

    /**
     * @param list<array{bloco:string,semana:string}> $rotulos
     */
    private function semanaDaProva(array $prova, array $rotulos): int
    {
        $semana = (int) ($prova['semana'] ?? 0);
        $letra = '';
        foreach ($rotulos as $rotulo) {
            if (!is_array($rotulo)) {
                continue;
            }
            $nome = $this->chave((string) ($rotulo['bloco'] ?? ''));
            if (str_contains($nome, 'bloco b') || preg_match('/\bb\b/', $nome) === 1) {
                $letra = 'b';
            } elseif (str_contains($nome, 'bloco a') || preg_match('/\ba\b/', $nome) === 1) {
                $letra = 'a';
            }
            if (preg_match('/^s(\d+)$/', strtolower(trim((string) ($rotulo['semana'] ?? ''))), $m) === 1) {
                $semana = (int) $m[1];
            }
        }
        $impares = [1, 3, 5];
        $pares = [2, 4, 6];
        if ($letra === 'b' && in_array($semana, $impares, true)) {
            $idx = array_search($semana, $impares, true);
            return $pares[$idx] ?? 2;
        }
        if ($letra === 'a' && in_array($semana, $pares, true)) {
            $idx = array_search($semana, $pares, true);
            return $impares[$idx] ?? 1;
        }
        if ($semana >= 1 && $semana <= 6) {
            return $semana;
        }

        return 0;
    }

    /**
     * @param array<int, array<string,mixed>> $celulas
     * @param list<int> $materias
     * @param array<int, array<int, list<float>>> $notas
     * @param list<array{bloco_id:int,materia_id:int,n:int,q:int,nota:?float}> $acertos
     * @param array<int, string> $blocoDaMateria
     */
    private function guardarSemana(array &$celulas, int $blocoId, int $semana, array $materias, array $notas, array $acertos, array $blocoDaMateria): void
    {
        $porMateria = [];
        foreach ($acertos as $acerto) {
            if ((int) $acerto['bloco_id'] !== $blocoId) {
                continue;
            }
            $mid = (int) $acerto['materia_id'];
            if ($mid <= 0) {
                continue;
            }
            if (!isset($porMateria[$mid])) {
                $porMateria[$mid] = ['n' => 0, 'q' => 0, 'nota' => null];
            }
            $porMateria[$mid]['n'] += (int) $acerto['n'];
            $porMateria[$mid]['q'] += (int) $acerto['q'];
            if ($acerto['nota'] !== null) {
                $porMateria[$mid]['nota'] = (float) $acerto['nota'];
            }
        }
        $destinos = $materias !== [] ? $materias : array_keys($porMateria);
        foreach ($notas[$blocoId] ?? [] as $mid => $nota) {
            if (!in_array((int) $mid, $destinos, true)) {
                $destinos[] = (int) $mid;
            }
        }
        foreach ($destinos as $mid) {
            $mid = (int) $mid;
            if ($mid <= 0) {
                continue;
            }
            $sem = $this->semanaNoBloco($semana, (string) ($blocoDaMateria[$mid] ?? 'a'));
            $nq = $porMateria[$mid] ?? ['n' => 0, 'q' => 0, 'nota' => null];
            if (!isset($celulas[$mid]['semanas'][$sem])) {
                $celulas[$mid]['semanas'][$sem] = ['n' => 0, 'q' => 0, 'notas' => []];
            }
            $celulas[$mid]['semanas'][$sem]['n'] += (int) $nq['n'];
            $celulas[$mid]['semanas'][$sem]['q'] += (int) $nq['q'];
            $lista = $notas[$blocoId][$mid] ?? [];
            if (is_array($lista) && $lista !== []) {
                foreach ($lista as $nota) {
                    if (is_numeric($nota)) {
                        $celulas[$mid]['semanas'][$sem]['notas'][] = (float) $nota;
                    }
                }
            } elseif ($nq['nota'] !== null && (int) $nq['q'] <= 0) {
                $celulas[$mid]['semanas'][$sem]['notas'][] = (float) $nq['nota'];
            }
        }
    }

    /**
     * @param array<int, array<string,mixed>> $celulas
     * @param list<int> $materias
     * @param array<int, array<int, list<float>>> $notas
     * @param list<array{bloco_id:int,materia_id:int,n:int,q:int,nota:?float}> $acertos
     */
    private function guardarNota(array &$celulas, string $peca, int $blocoId, array $materias, array $notas, array $acertos): void
    {
        $valores = [];
        foreach ($notas[$blocoId] ?? [] as $mid => $lista) {
            foreach (is_array($lista) ? $lista : [] as $nota) {
                if (is_numeric($nota)) {
                    $valores[(int) $mid][] = (float) $nota;
                }
            }
        }
        $comLancamento = $valores;
        foreach ($acertos as $acerto) {
            if ((int) $acerto['bloco_id'] !== $blocoId || $acerto['nota'] === null) {
                continue;
            }
            $mid = (int) $acerto['materia_id'];
            if ($mid > 0 && !isset($comLancamento[$mid])) {
                $valores[$mid][] = (float) $acerto['nota'];
            }
        }
        $destinos = $materias !== [] ? $materias : array_keys($valores);
        foreach (array_keys($valores) as $midValor) {
            $midValor = (int) $midValor;
            if ($midValor > 0 && !in_array($midValor, $destinos, true)) {
                $destinos[] = $midValor;
            }
        }
        foreach ($destinos as $mid) {
            $mid = (int) $mid;
            if ($mid <= 0 || empty($valores[$mid])) {
                continue;
            }
            $total = array_sum($valores[$mid]);
            $celulas[$mid][$peca][] = $peca === 'prova_bim'
                ? $total
                : $total / count($valores[$mid]);
        }
    }

    private function normalizarJornadaAte(?string $valor): ?string
    {
        $valor = trim((string) $valor);
        if ($valor === '') {
            return null;
        }
        $valor = str_replace('T', ' ', $valor);
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $valor) === 1) {
            $valor .= ':00';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $valor) !== 1) {
            return null;
        }
        $ts = strtotime($valor);

        return $ts === false ? null : date('Y-m-d H:i:s', $ts);
    }

    /**
     * Usa o filtro se vier preenchido; senão congela em 26/11/2026 08:00.
     */
    private function resolverJornadaAteAdmin(?string $valor): string
    {
        return $this->normalizarJornadaAte($valor) ?? self::JORNADA_ATE_PADRAO_ADMIN;
    }

    /** Garante o corte padrão de jornada (admin e portal). */
    private function aplicarCorteJornadaAdminSeAtivo(): void
    {
        if (!$this->bonusAdminQuartoBimestre) {
            return;
        }
        if ($this->jornadaAte === null) {
            $this->jornadaAte = self::JORNADA_ATE_PADRAO_ADMIN;
        }
    }

    /**
     * Uma nota só, pela conclusão das jornadas do bimestre.
     * Quem concluiu alguma jornada e ficou abaixo de 10% recebe 5,5.
     * Quem não concluiu nenhuma continua em 0.
     */
    private function jornadaDoBimestre(int $alunoId, int $turmaId, int $bimestre, int $ano): ?float
    {
        try {
            $jornada = new JourneyBoletimLancamento();
            $ids = $jornada->listarIdsPorBimestre([$bimestre], $ano);
            $notas = $jornada->notasPorMateriaAluno(
                $alunoId,
                $turmaId,
                $ids,
                null,
                null,
                10.0,
                false,
                'media',
                $this->faixasJornadaColag($bimestre),
                true,
                null,
                true,
                $this->jornadaAte
            );
        } catch (\Throwable $e) {
            return null;
        }
        $percentual = $notas['percentual_conclusao_escopo'] ?? null;
        if (is_numeric($percentual) && (float) $percentual > 0 && (float) $percentual < 10) {
            return 5.5;
        }
        $nota = $notas['nota_unica_valor_padrao'] ?? null;

        return is_numeric($nota) ? (float) $nota : null;
    }

    /**
     * A mesma jornada entra na média de cada matéria. Educação Física fica de fora.
     *
     * @param list<array<string,mixed>> $linhas
     * @return array<int, float>
     */
    private function aplicarJornadaNasMaterias(?float $nota, array $linhas): array
    {
        if ($nota === null) {
            return [];
        }
        $nota = $this->meio($nota);
        $out = [];
        foreach ($linhas as $linha) {
            if ($this->ehEducacaoFisica((string) ($linha['nome'] ?? ''))) {
                continue;
            }
            $mid = (int) ($linha['materia_id'] ?? 0);
            if ($mid > 0) {
                $out[$mid] = $nota;
            }
        }

        return $out;
    }

    /**
     * A mesma tabela em todos os bimestres: 10% vale 5,5.
     *
     * @return list<array{percentual_min:int,nota:float}>
     */
    private function faixasJornadaColag(int $bimestre = 0): array
    {
        return [
            ['percentual_min' => 100, 'nota' => 10.0],
            ['percentual_min' => 90, 'nota' => 9.5],
            ['percentual_min' => 80, 'nota' => 9.0],
            ['percentual_min' => 70, 'nota' => 8.5],
            ['percentual_min' => 60, 'nota' => 8.0],
            ['percentual_min' => 50, 'nota' => 7.5],
            ['percentual_min' => 40, 'nota' => 7.0],
            ['percentual_min' => 30, 'nota' => 6.5],
            ['percentual_min' => 20, 'nota' => 6.0],
            ['percentual_min' => 10, 'nota' => 5.5],
        ];
    }

    /**
     * @return array<int, int>
     */
    private function faltasPorMateria(int $alunoId, int $turmaId, int $ano, int $bimestre): array
    {
        $evento = $this->faltasDoEvento($alunoId, $turmaId, $ano, $bimestre);
        $diario = $this->faltasDoDiario($alunoId, $turmaId, $ano, $bimestre);
        if ($evento === []) {
            return $diario;
        }
        foreach ($diario as $mid => $qtd) {
            if (!isset($evento[$mid])) {
                $evento[$mid] = $qtd;
            }
        }

        return $evento;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function listaEventosFaltas(): array
    {
        if ($this->listaEventosFaltas !== null) {
            return $this->listaEventosFaltas;
        }
        try {
            $this->listaEventosFaltas = (new SchoolAbsence())->listEventos(300);
        } catch (\Throwable $e) {
            $this->listaEventosFaltas = [];
        }

        return $this->listaEventosFaltas;
    }

    /**
     * @return array<string, array{faltas:float,observacao:string}>
     */
    private function mapaLancamentosDoEvento(int $eventoId): array
    {
        if ($eventoId <= 0) {
            return [];
        }
        if (!isset($this->mapaLancamentosFaltas[$eventoId])) {
            try {
                $this->mapaLancamentosFaltas[$eventoId] = (new SchoolAbsence())->getLancamentosMapByEvento($eventoId);
            } catch (\Throwable $e) {
                $this->mapaLancamentosFaltas[$eventoId] = [];
            }
        }

        return $this->mapaLancamentosFaltas[$eventoId];
    }

    /**
     * Lançamento de faltas do boletim, o mesmo do demonstrativo oficial.
     *
     * @return array<int, int>
     */
    private function faltasDoEvento(int $alunoId, int $turmaId, int $ano, int $bimestre): array
    {
        try {
            $daTurma = 0;
            $geral = 0;
            foreach ($this->listaEventosFaltas() as $evento) {
                if ((int) ($evento['ano_letivo'] ?? 0) !== $ano) {
                    continue;
                }
                if (!preg_match('/([1-4])/', (string) ($evento['bimestre'] ?? ''), $marca) || (int) $marca[1] !== $bimestre) {
                    continue;
                }
                $id = (int) ($evento['id'] ?? 0);
                if ($id <= 0) {
                    continue;
                }
                $turmas = array_map('intval', (array) ($evento['turmas_ids'] ?? []));
                if ($turmas === []) {
                    $geral = $geral > 0 ? $geral : $id;
                    continue;
                }
                if (in_array($turmaId, $turmas, true)) {
                    $daTurma = $id;
                    break;
                }
            }
            $eventoId = $daTurma > 0 ? $daTurma : $geral;
            if ($eventoId <= 0) {
                return [];
            }
            $out = [];
            foreach ($this->mapaLancamentosDoEvento($eventoId) as $chave => $item) {
                $partes = explode('_', (string) $chave, 2);
                if ((int) ($partes[0] ?? 0) !== $alunoId) {
                    continue;
                }
                $mid = (int) ($partes[1] ?? 0);
                if ($mid <= 0 || !is_numeric($item['faltas'] ?? null)) {
                    continue;
                }
                $out[$mid] = (int) round((float) $item['faltas']);
            }

            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @return array<int, int>
     */
    private function faltasDoDiario(int $alunoId, int $turmaId, int $ano, int $bimestre): array
    {
        try {
            $intervalo = PeriodoLetivo::intervalo($ano, $bimestre);
            $inicio = (string) ($intervalo['inicio'] ?? '');
            $fim = (string) ($intervalo['fim'] ?? '');
            if ($inicio === '' || $fim === '') {
                return [];
            }
            $mapa = (new FrequencyService())->alunoPorComponente($alunoId, $turmaId, $inicio, $fim);
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($mapa as $mid => $info) {
            $out[(int) $mid] = (int) ($info['faltas'] ?? 0);
        }

        return $out;
    }

    /**
     * @param array{materia_id:int,nome:string,bloco:string,filha:bool,pai_nome:string} $linha
     * @param array<int, array<string,mixed>> $celulas
     * @param array<int, float> $jornada
     * @param array<int, int> $faltas
     * @return array<string,mixed>
     */
    private function fecharLinha(array $linha, array $celulas, array $jornada, array $faltas, bool $terceira, array $semanasContam = [1, 2, 3, 4, 5, 6]): array
    {
        $mid = (int) $linha['materia_id'];
        $celula = $celulas[$mid] ?? [];
        $semanas = [];
        $totalN = 0;
        $totalQ = 0;
        $notasSemana = [];
        foreach ($semanasContam as $numero) {
            $semana = is_array($celula['semanas'][$numero] ?? null) ? $celula['semanas'][$numero] : null;
            $n = $semana !== null ? (int) $semana['n'] : null;
            $q = $semana !== null ? (int) $semana['q'] : null;
            if ($q !== null && $q > 0) {
                $totalN += (int) $n;
                $totalQ += $q;
            }
            foreach (is_array($semana['notas'] ?? null) ? $semana['notas'] : [] as $nota) {
                if (is_numeric($nota)) {
                    $notasSemana[] = (float) $nota;
                }
            }
            $semanas[$numero] = [
                'n' => ($q !== null && $q > 0) ? $n : null,
                'q' => ($q !== null && $q > 0) ? $q : null,
            ];
        }
        $mediaSem = null;
        if ($totalQ > 0) {
            $mediaSem = $this->meio(10 * $totalN / $totalQ);
        } elseif ($notasSemana !== []) {
            $mediaSem = $this->meio(array_sum($notasSemana) / count($notasSemana));
        }
        $prova = $this->somarLista($celula['prova_bim'] ?? []);
        $enac = $this->mediaLista($celula['enac'] ?? []);
        $rec = $this->mediaLista($celula['rec'] ?? []);
        $recFinal = $this->mediaLista($celula['rec_final'] ?? []);
        $notaJornada = isset($jornada[$mid]) ? $this->meio((float) $jornada[$mid]) : null;
        $falta = $faltas[$mid] ?? null;
        if ($this->ehEducacaoFisica((string) ($linha['nome'] ?? ''))) {
            return $this->linhaSoProvaBim($linha, $semanas, $totalN, $totalQ, $mediaSem, $prova, $rec, $recFinal, $falta, $terceira);
        }
        if ($terceira) {
            $fechamento = $this->fecharMediaTerceira($prova, $notaJornada, $enac, $rec);

            return $linha + [
                'semanas' => [],
                'total_n' => null,
                'total_q' => null,
                'media_sem' => null,
                'prova_bim' => $prova,
                'jornada' => $notaJornada,
                'media' => $fechamento['media'],
                'enac' => $enac,
                'media_bim' => $fechamento['media_bim'],
                'rec' => $rec,
                'rec_final' => $recFinal,
                'resultado' => $fechamento['resultado'],
                'faltas' => $falta,
            ];
        }
        $media = $this->mediaPresentes([$mediaSem, $prova, $notaJornada]);
        $mediaBim = $this->mediaBimComEnac($media, $enac);
        $resultado = $this->resultadoComRecuperacao($mediaBim, $rec);

        return $linha + [
            'semanas' => $semanas,
            'total_n' => $totalQ > 0 ? $totalN : null,
            'total_q' => $totalQ > 0 ? $totalQ : null,
            'media_sem' => $mediaSem,
            'prova_bim' => $prova,
            'jornada' => $notaJornada,
            'media' => $media,
            'enac' => $enac,
            'media_bim' => $mediaBim,
            'rec' => $rec,
            'rec_final' => $recFinal,
            'resultado' => $resultado,
            'faltas' => $falta,
        ];
    }

    /**
     * A mãe soma a prova bimestral e a recuperação das frentes. N, Q e faltas também somam.
     * Jornada e ENAC continuam na média das frentes.
     *
     * @param list<array<string,mixed>> $linhas
     * @return list<array<string,mixed>>
     */
    private function fecharGrupos(array $linhas, bool $terceira, array $semanasContam, int $bimestre): array
    {
        $grupos = [];
        foreach ($linhas as $i => $linha) {
            if (empty($linha['filha'])) {
                continue;
            }
            $pai = (string) ($linha['pai_nome'] ?? '');
            if ($pai === '') {
                continue;
            }
            $grupos[$pai][] = $i;
        }
        foreach ($linhas as $i => $linha) {
            if (!empty($linha['filha'])) {
                continue;
            }
            $idxs = $grupos[(string) $linha['nome']] ?? [];
            if ($idxs === []) {
                continue;
            }
            $filhas = [];
            foreach ($idxs as $idx) {
                $filhas[] = $linhas[$idx];
            }
            $linhas[$i] = $this->juntarFilhas($linha, $filhas, $terceira, $semanasContam, $bimestre);
        }

        return $linhas;
    }

    /**
     * @param array<string,mixed> $pai
     * @param list<array<string,mixed>> $filhas
     * @return array<string,mixed>
     */
    private function juntarFilhas(array $pai, array $filhas, bool $terceira, array $semanasContam, int $bimestre): array
    {
        $provaFilhas = [];
        foreach ($filhas as $filha) {
            if (is_numeric($filha['prova_bim'] ?? null)) {
                $provaFilhas[] = (float) $filha['prova_bim'];
            }
        }
        if ($provaFilhas !== []) {
            $pai['prova_bim'] = $this->meio(array_sum($provaFilhas));
        }
        foreach (['jornada', 'enac'] as $campo) {
            $vals = [];
            foreach ($filhas as $filha) {
                if (is_numeric($filha[$campo] ?? null)) {
                    $vals[] = (float) $filha[$campo];
                }
            }
            if ($vals !== []) {
                $pai[$campo] = $this->meio(array_sum($vals) / count($vals));
            }
        }
        foreach (['rec', 'rec_final'] as $campo) {
            $vals = [];
            foreach ($filhas as $filha) {
                if (is_numeric($filha[$campo] ?? null)) {
                    $vals[] = (float) $filha[$campo];
                }
            }
            if ($vals !== []) {
                $pai[$campo] = $this->meio(array_sum($vals));
            }
        }
        $faltas = 0;
        $temFalta = false;
        foreach ($filhas as $filha) {
            if ($filha['faltas'] !== null) {
                $faltas += (int) $filha['faltas'];
                $temFalta = true;
            }
        }
        if ($temFalta) {
            $pai['faltas'] = $faltas;
        }
        if ($terceira) {
            $fechamento = $this->fecharMediaTerceira(
                is_numeric($pai['prova_bim'] ?? null) ? (float) $pai['prova_bim'] : null,
                is_numeric($pai['jornada'] ?? null) ? (float) $pai['jornada'] : null,
                is_numeric($pai['enac'] ?? null) ? (float) $pai['enac'] : null,
                is_numeric($pai['rec'] ?? null) ? (float) $pai['rec'] : null
            );
            $pai['media'] = $fechamento['media'];
            $pai['media_bim'] = $fechamento['media_bim'];
            $pai['resultado'] = $fechamento['resultado'];

            return $this->aplicarSoProvaSeEducacaoFisica($pai, true);
        }
        if ($bimestre === 3 && $this->ehPortugues((string) $pai['nome'])) {
            // Literatura participa das demais avaliações, mas não das semanais deste bimestre.
            $filhas = array_filter($filhas, fn (array $filha): bool => $this->chave($filha['nome']) !== 'literatura');
        }
        $totalN = 0;
        $totalQ = 0;
        $semanas = [];
        foreach ($semanasContam as $numero) {
            $n = 0;
            $q = 0;
            foreach ($filhas as $filha) {
                $cel = $filha['semanas'][$numero] ?? null;
                if (!is_array($cel) || !is_numeric($cel['q'] ?? null) || (int) $cel['q'] <= 0) {
                    continue;
                }
                $n += (int) ($cel['n'] ?? 0);
                $q += (int) $cel['q'];
            }
            $semanas[$numero] = ['n' => $q > 0 ? $n : null, 'q' => $q > 0 ? $q : null];
            $totalN += $n;
            $totalQ += $q;
        }
        if ($totalQ > 0) {
            $pai['semanas'] = $semanas;
            $pai['total_n'] = $totalN;
            $pai['total_q'] = $totalQ;
            $pai['media_sem'] = $this->meio(10 * $totalN / $totalQ);
        } else {
            $mediaFilhas = $this->mediaCampo($filhas, 'media_sem');
            if ($mediaFilhas !== null) {
                $pai['media_sem'] = $mediaFilhas;
            }
        }
        $pai['media'] = $this->mediaPresentes([$pai['media_sem'], $pai['prova_bim'], $pai['jornada']]);
        $pai['media_bim'] = $this->mediaBimComEnac(
            is_numeric($pai['media'] ?? null) ? (float) $pai['media'] : null,
            is_numeric($pai['enac'] ?? null) ? (float) $pai['enac'] : null
        );
        $pai['resultado'] = $this->resultadoComRecuperacao(
            is_numeric($pai['media_bim'] ?? null) ? (float) $pai['media_bim'] : null,
            is_numeric($pai['rec'] ?? null) ? (float) $pai['rec'] : null
        );

        return $this->aplicarSoProvaSeEducacaoFisica($pai, false);
    }

    /**
     * Soma a nota gravada de cada professor da matéria na turma do aluno.
     * Professor sem nota, de outra turma ou de itinerário não entra.
     *
     * @param list<array<string,mixed>> $linhas
     * @return list<array<string,mixed>>
     */
    private function aplicarSomaDosProfessores(array $linhas, int $alunoId, int $turmaId, int $bimestre, int $ano, bool $terceira): array
    {
        $notas = $this->leitura->notasPorProfessorNoBimestre($alunoId, $bimestre, $ano);
        if ($notas === []) {
            return $linhas;
        }
        $porBloco = [];
        $blocos = [];
        foreach ($notas as $nota) {
            if ($this->pecaDaProva($nota) !== 'prova_bim') {
                continue;
            }
            $bid = (int) $nota['bloco_id'];
            $mid = (int) $nota['materia_id'];
            $pid = (int) $nota['professor_id'];
            $tid = (int) ($nota['turma_id'] ?? 0);
            if ($bid <= 0 || $mid <= 0 || $pid <= 0 || !is_numeric($nota['nota'] ?? null)) {
                continue;
            }
            if ($turmaId > 0 && $tid > 0 && $tid !== $turmaId) {
                continue;
            }
            $blocos[$bid] = $bid;
            $valor = (float) $nota['nota'];
            $atual = $porBloco[$bid][$mid][$pid] ?? null;
            if ($atual === null || $valor > $atual) {
                $porBloco[$bid][$mid][$pid] = $valor;
            }
        }
        if ($porBloco === []) {
            return $linhas;
        }
        $ligados = [];
        foreach ($this->leitura->professoresDaMateriaNaTurma(array_values($blocos), $turmaId) as $prof) {
            $ligados[$prof['bloco_id']][$prof['materia_id']][$prof['professor_id']] = (int) $prof['professor_id'];
        }
        $notaPorProfessor = [];
        foreach ($porBloco as $bid => $materias) {
            foreach ($materias as $mid => $porProfessor) {
                $vinculo = $ligados[$bid][$mid] ?? [];
                foreach ($porProfessor as $pid => $valor) {
                    $pid = (int) $pid;
                    if ($pid <= 0 || ($vinculo !== [] && !isset($vinculo[$pid]))) {
                        continue;
                    }
                    $anterior = $notaPorProfessor[$mid][$pid] ?? null;
                    if ($anterior === null || (float) $valor > $anterior) {
                        $notaPorProfessor[$mid][$pid] = (float) $valor;
                    }
                }
            }
        }
        foreach ($linhas as $i => $linha) {
            if (!empty($linha['filha'])) {
                continue;
            }
            $id = (int) ($linha['materia_id'] ?? 0);
            $notasMateria = $notaPorProfessor[$id] ?? [];
            if ($notasMateria === []) {
                continue;
            }
            $linhas[$i] = $this->trocarProvaBim($linha, $this->meio(array_sum($notasMateria)), $terceira);
        }

        return $linhas;
    }

    /**
     * @param array<string,mixed> $linha
     * @return array<string,mixed>
     */
    private function trocarProvaBim(array $linha, float $prova, bool $terceira): array
    {
        $linha['prova_bim'] = $prova;
        if ($this->ehEducacaoFisica((string) ($linha['nome'] ?? ''))) {
            $rec = is_numeric($linha['rec'] ?? null) ? (float) $linha['rec'] : null;
            $linha['jornada'] = null;
            $linha['enac'] = null;
            $linha['media'] = $prova;
            $linha['media_bim'] = $prova;
            $linha['resultado'] = $this->resultadoComRecuperacao($prova, $rec);

            return $linha;
        }
        $jornada = is_numeric($linha['jornada'] ?? null) ? (float) $linha['jornada'] : null;
        $enac = is_numeric($linha['enac'] ?? null) ? (float) $linha['enac'] : null;
        $rec = is_numeric($linha['rec'] ?? null) ? (float) $linha['rec'] : null;
        if ($terceira) {
            $fechamento = $this->fecharMediaTerceira($prova, $jornada, $enac, $rec);
            $linha['media'] = $fechamento['media'];
            $linha['media_bim'] = $fechamento['media_bim'];
            $linha['resultado'] = $fechamento['resultado'];

            return $linha;
        }
        $mediaSem = is_numeric($linha['media_sem'] ?? null) ? (float) $linha['media_sem'] : null;
        $media = $this->mediaPresentes([$mediaSem, $prova, $jornada]);
        $mediaBim = $this->mediaBimComEnac($media, $enac);
        $linha['media'] = $media;
        $linha['media_bim'] = $mediaBim;
        $linha['resultado'] = $this->resultadoComRecuperacao($mediaBim, $rec);

        return $linha;
    }

    /**
     * Educação Física não entra jornada nem ENAC. O resultado é a prova bimestral.
     *
     * @param array<string,mixed> $pai
     * @return array<string,mixed>
     */
    private function aplicarSoProvaSeEducacaoFisica(array $pai, bool $terceira): array
    {
        if (!$this->ehEducacaoFisica((string) ($pai['nome'] ?? ''))) {
            return $pai;
        }
        $prova = is_numeric($pai['prova_bim'] ?? null) ? (float) $pai['prova_bim'] : null;
        $rec = is_numeric($pai['rec'] ?? null) ? (float) $pai['rec'] : null;
        $pai['jornada'] = null;
        $pai['enac'] = null;
        $pai['media'] = $prova;
        $pai['media_bim'] = $prova;
        $pai['resultado'] = $this->resultadoComRecuperacao($prova, $rec);

        return $pai;
    }

    /**
     * @param array<string,mixed> $linha
     * @param array<int, array{n:?int,q:?int}> $semanas
     * @return array<string,mixed>
     */
    private function linhaSoProvaBim(array $linha, array $semanas, int $totalN, int $totalQ, ?float $mediaSem, ?float $prova, ?float $rec, ?float $recFinal, ?int $falta, bool $terceira): array
    {
        return $linha + [
            'semanas' => $terceira ? [] : $semanas,
            'total_n' => (!$terceira && $totalQ > 0) ? $totalN : null,
            'total_q' => (!$terceira && $totalQ > 0) ? $totalQ : null,
            'media_sem' => $terceira ? null : $mediaSem,
            'prova_bim' => $prova,
            'jornada' => null,
            'media' => $prova,
            'enac' => null,
            'media_bim' => $prova,
            'rec' => $rec,
            'rec_final' => $recFinal,
            'resultado' => $this->resultadoComRecuperacao($prova, $rec),
            'faltas' => $falta,
        ];
    }

    /**
     * @param list<array<string,mixed>> $linhas
     * @return list<array{titulo:string,semanas:list<int>,linhas:list<array<string,mixed>>}>
     */
    private function partirBlocos(array $linhas, bool $terceira, ?int $bimestre = null): array
    {
        if ($terceira) {
            return [[
                'titulo' => 'Matérias',
                'semanas' => [],
                'linhas' => $linhas,
            ]];
        }
        $a = [];
        $b = [];
        foreach ($linhas as $linha) {
            if (($linha['bloco'] ?? '') === 'b') {
                $b[] = $linha;
            } else {
                $a[] = $linha;
            }
        }
        $semanas = $this->semanasDoBimestre($bimestre ?? 1);

        return [
            ['titulo' => 'Matérias Bloco A', 'semanas' => $this->semanasDoBloco($semanas, 'a'), 'linhas' => $a],
            ['titulo' => 'Matérias Bloco B', 'semanas' => $this->semanasDoBloco($semanas, 'b'), 'linhas' => $b],
        ];
    }

    /**
     * 1ª e 2ª série: o 1º bimestre tem as seis semanas. Os outros param no S4.
     *
     * @return list<int>
     */
    private function semanasDoBimestre(?int $bimestre): array
    {
        if ($bimestre === 1 || $bimestre === null) {
            return [1, 2, 3, 4, 5, 6];
        }

        return [1, 2, 3, 4];
    }

    /**
     * @param list<int> $semanas
     * @return list<int>
     */
    private function semanasDoBloco(array $semanas, string $bloco): array
    {
        $out = [];
        foreach ($semanas as $semana) {
            $par = $semana % 2 === 0;
            if (($bloco === 'b' && $par) || ($bloco !== 'b' && !$par)) {
                $out[] = $semana;
            }
        }

        return $out;
    }

    /**
     * @param list<float> $valores
     */
    private function mediaLista(array $valores): ?float
    {
        $nums = [];
        foreach ($valores as $valor) {
            if (is_numeric($valor)) {
                $nums[] = (float) $valor;
            }
        }
        if ($nums === []) {
            return null;
        }

        return $this->meio(array_sum($nums) / count($nums));
    }

    /**
     * @param list<float|null> $valores
     */
    private function mediaPresentes(array $valores): ?float
    {
        return $this->mediaLista($valores);
    }

    /**
     * @param list<array<string,mixed>> $linhas
     */
    private function mediaCampo(array $linhas, string $campo): ?float
    {
        $vals = [];
        foreach ($linhas as $linha) {
            if (is_numeric($linha[$campo] ?? null)) {
                $vals[] = (float) $linha[$campo];
            }
        }

        return $this->mediaLista($vals);
    }

    private function semanaNoBloco(int $semana, string $bloco): int
    {
        $impares = [1 => 2, 3 => 4, 5 => 6];
        $pares = [2 => 1, 4 => 3, 6 => 5];
        if ($semana < 1 || $semana > 6) {
            return $bloco === 'b' ? 2 : 1;
        }
        if ($bloco === 'b' && isset($impares[$semana])) {
            return $impares[$semana];
        }
        if ($bloco === 'a' && isset($pares[$semana])) {
            return $pares[$semana];
        }

        return $semana;
    }

    /**
     * 3ª série: média da avaliação bimestral com a jornada.
     * A média final recebe o ENAC só quando supera essa média.
     * A recuperação entra como max(média, min(7, rec)).
     *
     * @return array{media:?float,media_bim:?float,resultado:?float}
     */
    private function fecharMediaTerceira(?float $prova, ?float $jornada, ?float $enac, ?float $rec): array
    {
        $media = $this->mediaPresentes([$prova, $jornada]);
        $mediaFinal = $this->mediaBimComEnac($media, $enac);

        return [
            'media' => $media,
            'media_bim' => $mediaFinal,
            'resultado' => $this->resultadoComRecuperacao($mediaFinal, $rec),
        ];
    }

    /**
     * Média bimestral fica com (MÉDIA + ENAC) / 2 só quando isso supera a MÉDIA.
     */
    private function mediaBimComEnac(?float $media, ?float $enac): ?float
    {
        if ($media === null) {
            return null;
        }
        if ($enac === null) {
            return $media;
        }
        $comEnac = $this->meio(($media + $enac) / 2);

        return $comEnac > $media ? $comEnac : $media;
    }

    /**
     * Resultado final = max(média bim, min(7, rec)), como na regra antiga do EM.
     * A recuperação sobe a nota, mas não passa de 7,0; se a média bim já for maior, mantém.
     * Ex.: Física média bim 6,5 + rec 8,0 → max(6,5, 7) = 7,0 (não 7,5 nem 8,0).
     */
    private function resultadoComRecuperacao(?float $mediaBim, ?float $rec): ?float
    {
        if ($rec === null) {
            return $mediaBim;
        }
        $recLimitada = min(7.0, $rec);
        if ($mediaBim === null) {
            return $this->meio($recLimitada);
        }

        return $this->meio(max($mediaBim, $recLimitada));
    }

    /**
     * Média anual com recuperação final.
     * O +1 do 4º bimestre já está na média. A rec só entra se foi lançada.
     * Soma média + rec. Quando a soma chega em 10, (média + rec) / 2 dá 5
     * e o resultado vira 7. Não passa de 7 por causa da rec e não abaixa
     * uma média que já é maior. Ex.: média 5,5 + rec 4,5 = 10 → 7.
     */
    public static function mediaComRecuperacaoFinal(?float $media, ?float $recFinal): ?float
    {
        if ($media === null || $recFinal === null) {
            return $media;
        }
        $soma = round($media + $recFinal, 2);
        if ($soma < 10.0) {
            return $media;
        }

        return max($media, 7.0);
    }

    private function meio(float $valor): float
    {
        return round($valor * 2, 0, PHP_ROUND_HALF_UP) / 2;
    }

    /**
     * Quadro vazio, no formato oficial, para a escola ver o modelo antes de escolher o aluno.
     *
     * @return list<array<string,mixed>>
     */
    private function montarModelo(): array
    {
        return [
            $this->modeloDaSerie(1, 'Modelo — 1ª e 2ª série — Bloco A e Bloco B'),
            $this->modeloDaSerie(3, 'Modelo — 3ª série — uma lista, sem prova semanal'),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function modeloDaSerie(int $serie, string $titulo): array
    {
        $terceira = $serie === 3;
        $linhas = [];
        foreach ($this->linhasDoModelo($serie) as $linha) {
            $linhas[] = $linha + [
                'semanas' => [],
                'total_n' => null,
                'total_q' => null,
                'media_sem' => null,
                'prova_bim' => null,
                'jornada' => null,
                'media' => null,
                'enac' => null,
                'media_bim' => null,
                'rec' => null,
                'rec_final' => null,
                'resultado' => null,
                'faltas' => null,
            ];
        }

        return [
            'bimestre' => 0,
            'serie' => $serie,
            'terceira' => $terceira,
            'titulo' => $titulo,
            'blocos' => $this->partirBlocos($linhas, $terceira),
        ];
    }

    /**
     * @return list<array{materia_id:int,nome:string,bloco:string,filha:bool,pai_nome:string}>
     */
    private function linhasDoModelo(int $serie): array
    {
        $linhas = $this->linhasDaSerie($serie);
        if ($linhas !== []) {
            return $linhas;
        }
        $filhas = ['Gramática', 'Literatura', 'Leitura e Interpretação'];
        $blocoA = ['Língua Portuguesa', 'Gramática', 'Literatura', 'Leitura e Interpretação', 'Educação Física', 'Arte', 'Inglês', 'Física', 'Biologia', 'Sociologia'];
        $blocoB = ['Matemática', 'História', 'Geografia', 'Química', 'Filosofia'];
        $out = [];
        $id = 1;
        $nomes = $serie === 3 ? array_merge($blocoA, $blocoB) : $blocoA;
        foreach ($nomes as $nome) {
            $out[] = [
                'materia_id' => $id++,
                'nome' => $nome,
                'bloco' => $serie === 3 ? 'u' : 'a',
                'filha' => in_array($nome, $filhas, true),
                'pai_nome' => '',
            ];
        }
        if ($serie !== 3) {
            foreach ($blocoB as $nome) {
                $out[] = [
                    'materia_id' => $id++,
                    'nome' => $nome,
                    'bloco' => 'b',
                    'filha' => false,
                    'pai_nome' => '',
                ];
            }
        }

        return $out;
    }

    private function anoSerie(string $serie, string $curso, string $turma): int
    {
        $junto = $this->chave($curso . ' ' . $serie . ' ' . $turma);
        $fundamental = str_contains($junto, 'fundamental') || str_contains($junto, 'infantil');
        $medio = str_contains($junto, 'medio') || preg_match('/\bem\b/', $junto) === 1;
        if ($fundamental && !$medio) {
            return 0;
        }
        $numero = $this->numeroSerie($this->chave($serie . ' ' . $turma));

        return $numero;
    }

    private function numeroSerie(string $texto): int
    {
        if (preg_match('/\bterceir[ao]\b|(?:^|\s)3(?:\s|[ao]|$)/', $texto) === 1) {
            return 3;
        }
        if (preg_match('/\bsegund[ao]\b|(?:^|\s)2(?:\s|[ao]|$)/', $texto) === 1) {
            return 2;
        }
        if (preg_match('/\bprimeir[ao]\b|(?:^|\s)1(?:\s|[ao]|$)/', $texto) === 1) {
            return 1;
        }

        return 0;
    }

    /**
     * Dois professores da mesma matéria lançam em cadastros diferentes.
     * A prova bimestral da linha visível passa a ser a soma desses cadastros.
     *
     * @param array<int, array<string,mixed>> $celulas
     * @param list<array<string,mixed>> $linhasBase
     */
    private function somarProvaDeProfessoresDaMesmaMateria(array &$celulas, array &$linhasBase): void
    {
        $oficial = [];
        $filha = [];
        foreach ($linhasBase as $linha) {
            $id = (int) ($linha['materia_id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            if (!empty($linha['filha'])) {
                $filha[$id] = true;
                continue;
            }
            $nome = trim((string) ($linha['nome'] ?? ''));
            if ($nome !== '') {
                $oficial[$id] = $nome;
            }
        }
        $nomePorId = $oficial;
        foreach ($this->catalogoMaterias() as $materia) {
            $id = (int) ($materia['id'] ?? 0);
            $nome = trim((string) ($materia['nome'] ?? ''));
            if ($id > 0 && $nome !== '' && !isset($nomePorId[$id])) {
                $nomePorId[$id] = $nome;
            }
        }
        $remover = [];
        $jaUsado = [];
        foreach ($oficial as $id => $nome) {
            $chave = $this->chaveOrdem($nome);
            if ($chave === '' || isset($jaUsado[$chave])) {
                if ($chave !== '' && isset($jaUsado[$chave])) {
                    $this->anexarProva($celulas, (int) $jaUsado[$chave], $celulas[$id]['prova_bim'] ?? []);
                    $remover[$id] = true;
                }
                continue;
            }
            $jaUsado[$chave] = $id;
        }
        foreach ($nomePorId as $id => $nome) {
            $id = (int) $id;
            if ($id <= 0 || isset($oficial[$id]) || !empty($filha[$id])) {
                continue;
            }
            $destino = 0;
            foreach ($oficial as $oficialId => $oficialNome) {
                if (isset($remover[$oficialId])) {
                    continue;
                }
                if ($this->mesmoNomeDeMateria($oficialNome, $nome)) {
                    $destino = (int) $oficialId;
                    break;
                }
            }
            if ($destino <= 0) {
                continue;
            }
            $this->anexarProva($celulas, $destino, $celulas[$id]['prova_bim'] ?? []);
        }
        if ($remover === []) {
            return;
        }
        $linhasBase = array_values(array_filter(
            $linhasBase,
            static fn (array $linha): bool => !isset($remover[(int) ($linha['materia_id'] ?? 0)])
        ));
    }

    /**
     * @param array<int, array<string,mixed>> $celulas
     * @param list<float|int|string|null> $notas
     */
    private function anexarProva(array &$celulas, int $destino, array $notas): void
    {
        foreach ($notas as $nota) {
            if (is_numeric($nota)) {
                $celulas[$destino]['prova_bim'][] = (float) $nota;
            }
        }
    }

    private function mesmoNomeDeMateria(string $oficial, string $outra): bool
    {
        $a = $this->chaveOrdem($oficial);
        $b = $this->chaveOrdem($outra);
        if ($a === '' || $b === '') {
            return false;
        }

        return $a === $b || str_starts_with($b, $a . ' ');
    }

    /**
     * @param list<float|int|string|null> $valores
     */
    private function somarLista(array $valores): ?float
    {
        $nums = [];
        foreach ($valores as $valor) {
            if (is_numeric($valor)) {
                $nums[] = (float) $valor;
            }
        }
        if ($nums === []) {
            return null;
        }

        return $this->meio(array_sum($nums));
    }

    private function ehPortugues(string $nome): bool
    {
        $chave = $this->chave($nome);

        return str_contains($chave, 'lingua portuguesa') || $chave === 'portugues';
    }

    private function ehRedacao(string $nome): bool
    {
        return str_contains($this->chave($nome), 'redacao');
    }

    private function ehEducacaoFisica(string $nome): bool
    {
        $chave = $this->chave($nome);

        return str_contains($chave, 'educacao fisica') || preg_match('/\bed fisica\b/', $chave) === 1;
    }

    private function ehArte(string $nome): bool
    {
        $chave = $this->chave($nome);

        return $chave === 'arte' || $chave === 'artes' || str_starts_with($chave, 'artes ');
    }

    /**
     * O formulário da outra escola pediu traço neste componente e período.
     */
    public function tracoChegada(int $alunoId, int $ano, int $bimestre, int $materiaId, string $nome): bool
    {
        if ($alunoId <= 0 || $bimestre < 1) {
            return false;
        }
        $achada = $this->buscarNotaChegada($this->notasChegadaDoAluno($alunoId), [
            'materia_id' => $materiaId,
            'nome' => $nome,
        ], $bimestre, $ano);

        return $achada !== null && !empty($achada['traco']);
    }

    /**
     * O formulário da outra escola pediu traço nas faltas deste componente e período.
     */
    public function tracoFaltasChegada(int $alunoId, int $ano, int $bimestre, int $materiaId, string $nome): bool
    {
        if ($alunoId <= 0 || $bimestre < 1) {
            return false;
        }
        $achada = $this->buscarNotaChegada($this->notasChegadaDoAluno($alunoId), [
            'materia_id' => $materiaId,
            'nome' => $nome,
        ], $bimestre, $ano);

        return $achada !== null && !empty($achada['traco_faltas']);
    }

    /**
     * Quem chegou no meio do ano tem a nota da outra escola no lugar do cálculo.
     *
     * @param list<array<string,mixed>> $linhas
     * @return list<array<string,mixed>>
     */
    private function aplicarNotaChegadaMeioAno(array $linhas, int $alunoId, int $bimestre, int $ano): array
    {
        $notas = $this->notasChegadaDoAluno($alunoId);
        if ($notas === []) {
            return $linhas;
        }
        foreach ($linhas as $i => $linha) {
            $achada = $this->buscarNotaChegada($notas, $linha, $bimestre, $ano);
            if ($achada === null) {
                continue;
            }
            if (!empty($achada['traco'])) {
                $linhas[$i]['resultado'] = null;
                $linhas[$i]['media_bim'] = null;
                $linhas[$i]['chegada_meio_ano'] = true;
            } elseif ($achada['nota'] !== null) {
                $valor = round((float) $achada['nota'], 2);
                $linhas[$i]['resultado'] = $valor;
                $linhas[$i]['media_bim'] = $valor;
                $linhas[$i]['chegada_meio_ano'] = true;
            }
            if (!empty($achada['traco_faltas'])) {
                $linhas[$i]['faltas'] = null;
            } elseif ($achada['faltas'] !== null) {
                $linhas[$i]['faltas'] = $achada['faltas'];
            }
        }

        return $linhas;
    }

    /**
     * @return list<array{materia_id:int,componente:string,periodo:int,nota:?float,faltas:?int,ano:int,traco:bool}>
     */
    private function notasChegadaDoAluno(int $alunoId): array
    {
        if ($alunoId <= 0) {
            return [];
        }
        if (!isset($this->cacheChegadaMeioAno[$alunoId])) {
            try {
                $this->cacheChegadaMeioAno[$alunoId] = $this->leitura->notasChegadaMeioAno($alunoId);
            } catch (\Throwable $e) {
                $this->cacheChegadaMeioAno[$alunoId] = [];
            }
        }

        return $this->cacheChegadaMeioAno[$alunoId];
    }

    /**
     * @param list<array{materia_id:int,componente:string,periodo:int,nota:?float,faltas:?int,ano:int,traco:bool}> $notas
     * @param array<string,mixed> $linha
     * @return array{materia_id:int,componente:string,periodo:int,nota:?float,faltas:?int,ano:int,traco:bool}|null
     */
    private function buscarNotaChegada(array $notas, array $linha, int $bimestre, int $ano): ?array
    {
        $mid = (int) ($linha['materia_id'] ?? 0);
        $nome = $this->chaveOrdem((string) ($linha['nome'] ?? ''));
        $porId = null;
        $porNome = null;
        foreach ($notas as $nota) {
            if ((int) $nota['periodo'] !== $bimestre) {
                continue;
            }
            $anoNota = (int) $nota['ano'];
            if ($anoNota >= 2000 && $ano >= 2000 && $anoNota !== $ano) {
                continue;
            }
            $bateId = $mid > 0 && (int) $nota['materia_id'] === $mid;
            $bateNome = $nome !== '' && $this->mesmaDisciplina($nome, $this->chaveOrdem((string) $nota['componente']));
            if (!$bateId && !$bateNome) {
                continue;
            }
            $definida = !empty($nota['traco']) || $nota['nota'] !== null;
            if ($bateId && $definida) {
                return $nota;
            }
            if ($bateId && $porId === null) {
                $porId = $nota;
            }
            if ($bateNome && $definida && $porNome === null) {
                $porNome = $nota;
            }
        }

        return $porNome ?? $porId;
    }

    /**
     * A nota do ENAC pode estar em outro cadastro de Arte/Artes.
     * A linha do boletim usa um id só; copia a nota lançada para essa linha.
     *
     * @param array<int, array<string,mixed>> $celulas
     * @param list<array<string,mixed>> $linhasBase
     */
    private function completarEnacDaArte(array &$celulas, array $linhasBase): void
    {
        $idsLinha = [];
        foreach ($linhasBase as $linha) {
            if ($this->ehArte((string) ($linha['nome'] ?? ''))) {
                $id = (int) ($linha['materia_id'] ?? 0);
                if ($id > 0) {
                    $idsLinha[$id] = true;
                }
            }
        }
        if ($idsLinha === []) {
            return;
        }
        $notas = [];
        foreach ($this->catalogoMaterias() as $materia) {
            $id = (int) ($materia['id'] ?? 0);
            if ($id <= 0 || !$this->ehArte((string) ($materia['nome'] ?? ''))) {
                continue;
            }
            foreach (is_array($celulas[$id]['enac'] ?? null) ? $celulas[$id]['enac'] : [] as $nota) {
                if (is_numeric($nota)) {
                    $notas[] = (float) $nota;
                }
            }
        }
        if ($notas === []) {
            $unico = $this->enacUnicoDasOutrasMaterias($celulas, $linhasBase);
            if ($unico === null) {
                return;
            }
            $notas = [$unico];
        }
        foreach (array_keys($idsLinha) as $id) {
            foreach (is_array($celulas[$id]['enac'] ?? null) ? $celulas[$id]['enac'] : [] as $nota) {
                if (is_numeric($nota)) {
                    continue 2;
                }
            }
            $celulas[$id]['enac'] = $notas;
        }
    }

    /**
     * Na 2ª e na 3ª série o ENAC da Arte não veio no cadastro da matéria,
     * mas as outras disciplinas do bimestre receberam a mesma nota.
     *
     * @param array<int, array<string,mixed>> $celulas
     * @param list<array<string,mixed>> $linhasBase
     */
    private function enacUnicoDasOutrasMaterias(array $celulas, array $linhasBase): ?float
    {
        $vistos = [];
        foreach ($linhasBase as $linha) {
            $nome = (string) ($linha['nome'] ?? '');
            if ($this->ehArte($nome) || $this->ehEducacaoFisica($nome) || !empty($linha['filha'])) {
                continue;
            }
            $id = (int) ($linha['materia_id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            foreach (is_array($celulas[$id]['enac'] ?? null) ? $celulas[$id]['enac'] : [] as $nota) {
                if (!is_numeric($nota)) {
                    continue;
                }
                $vistos[number_format($this->meio((float) $nota), 1, '.', '')] = $this->meio((float) $nota);
            }
        }
        if (count($vistos) !== 1) {
            return null;
        }

        return (float) reset($vistos);
    }

    /**
     * Excel SpreadsheetML da Prova Final (cabeçalho, bordas, APRO verde, nota baixa amarela).
     *
     * @param list<array<string,mixed>> $relatorios
     */
    public function excelProvaFinal(array $relatorios, float $limiar = 6.5): string
    {
        $blocos = $this->planilhaProvaFinal($relatorios, $limiar);
        $limiarTexto = number_format($limiar, 1, ',', '');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<?mso-application progid="Excel.Sheet"?>' . "\n";
        $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';
        $borda = '<Borders>'
            . '<Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#9CA3AF"/>'
            . '<Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#9CA3AF"/>'
            . '<Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#9CA3AF"/>'
            . '<Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#9CA3AF"/>'
            . '</Borders>';
        $xml .= '<Styles>';
        $xml .= '<Style ss:ID="Default"><Alignment ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="11"/></Style>';
        $xml .= '<Style ss:ID="Titulo"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="14" ss:Bold="1" ss:Color="#111827"/><Interior ss:Color="#D1D5DB" ss:Pattern="Solid"/>' . $borda . '</Style>';
        $xml .= '<Style ss:ID="Subtitulo"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#374151"/><Interior ss:Color="#E5E7EB" ss:Pattern="Solid"/>' . $borda . '</Style>';
        $xml .= '<Style ss:ID="CabecaNome"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#111827"/><Interior ss:Color="#9CA3AF" ss:Pattern="Solid"/>' . $borda . '</Style>';
        $xml .= '<Style ss:ID="Cabeca"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#111827"/><Interior ss:Color="#9CA3AF" ss:Pattern="Solid"/>' . $borda . '</Style>';
        // Linha clara
        $xml .= '<Style ss:ID="NomeClaro"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#111827"/><Interior ss:Color="#F3F4F6" ss:Pattern="Solid"/>' . $borda . '</Style>';
        $xml .= '<Style ss:ID="AproClaro"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#111827"/><Interior ss:Color="#F3F4F6" ss:Pattern="Solid"/>' . $borda . '</Style>';
        $xml .= '<Style ss:ID="NotaClaro"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#DC2626"/><Interior ss:Color="#F3F4F6" ss:Pattern="Solid"/>' . $borda . '</Style>';
        // Linha cinza mais escura
        $xml .= '<Style ss:ID="NomeEscuro"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#111827"/><Interior ss:Color="#D1D5DB" ss:Pattern="Solid"/>' . $borda . '</Style>';
        $xml .= '<Style ss:ID="AproEscuro"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#111827"/><Interior ss:Color="#D1D5DB" ss:Pattern="Solid"/>' . $borda . '</Style>';
        $xml .= '<Style ss:ID="NotaEscuro"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#DC2626"/><Interior ss:Color="#D1D5DB" ss:Pattern="Solid"/>' . $borda . '</Style>';
        $xml .= '</Styles>';

        if ($blocos === []) {
            $xml .= '<Worksheet ss:Name="Prova Final"><Table>';
            $xml .= '<Row><Cell ss:StyleID="Subtitulo"><Data ss:Type="String">Sem dados para exportar com o filtro atual.</Data></Cell></Row>';
            $xml .= '</Table></Worksheet></Workbook>';

            return $xml;
        }

        $abasUsadas = [];
        foreach ($blocos as $bloco) {
            $turma = (string) ($bloco['turma'] ?? 'Turma');
            $materias = is_array($bloco['materias'] ?? null) ? $bloco['materias'] : [];
            $alunos = is_array($bloco['alunos'] ?? null) ? $bloco['alunos'] : [];
            $qtd = count($materias);
            $merge = max(0, $qtd);
            $aba = $this->nomeAbaExcel($turma, $abasUsadas);
            $xml .= '<Worksheet ss:Name="' . $this->xmlAttr($aba) . '"><Table>';
            $xml .= '<Column ss:Width="260"/>';
            if ($qtd > 0) {
                $xml .= '<Column ss:Width="52" ss:Span="' . max(0, $qtd - 1) . '"/>';
            }
            $xml .= '<Row ss:Height="26"><Cell ss:StyleID="Titulo"' . ($merge > 0 ? ' ss:MergeAcross="' . $merge . '"' : '') . '><Data ss:Type="String">'
                . $this->xmlTexto($turma . ' — PROVA FINAL') . '</Data></Cell></Row>';
            $xml .= '<Row ss:Height="18"><Cell ss:StyleID="Subtitulo"' . ($merge > 0 ? ' ss:MergeAcross="' . $merge . '"' : '') . '><Data ss:Type="String">'
                . $this->xmlTexto('APRO se ≥ ' . $limiarTexto . '; senão resultado final') . '</Data></Cell></Row>';
            $xml .= '<Row ss:Height="22"><Cell ss:StyleID="CabecaNome"><Data ss:Type="String">NOME DO ALUNO</Data></Cell>';
            foreach ($materias as $materia) {
                $xml .= '<Cell ss:StyleID="Cabeca"><Data ss:Type="String">' . $this->xmlTexto((string) ($materia['sigla'] ?? '')) . '</Data></Cell>';
            }
            $xml .= '</Row>';
            foreach ($alunos as $indice => $aluno) {
                $escuro = ($indice % 2) === 1;
                $sufixo = $escuro ? 'Escuro' : 'Claro';
                $xml .= '<Row ss:Height="18"><Cell ss:StyleID="Nome' . $sufixo . '"><Data ss:Type="String">'
                    . $this->xmlTexto((string) ($aluno['nome'] ?? '')) . '</Data></Cell>';
                $celulas = array_pad(
                    array_slice(is_array($aluno['prova_final'] ?? null) ? $aluno['prova_final'] : [], 0, $qtd),
                    $qtd,
                    ''
                );
                foreach ($celulas as $celula) {
                    $texto = (string) $celula;
                    if ($texto === 'APRO' || $texto === '') {
                        $estilo = 'Apro' . $sufixo;
                    } else {
                        $estilo = 'Nota' . $sufixo;
                    }
                    $xml .= '<Cell ss:StyleID="' . $estilo . '"><Data ss:Type="String">' . $this->xmlTexto($texto) . '</Data></Cell>';
                }
                $xml .= '</Row>';
            }
            $xml .= '</Table></Worksheet>';
        }
        $xml .= '</Workbook>';

        return $xml;
    }

    /**
     * Excel SpreadsheetML: uma aba por matéria (bateria), no estilo do relatório geral de médias.
     *
     * @param list<array<string,mixed>> $relatorios
     */
    public function excelMediasBimestrais(array $relatorios, float $limiar = 6.5): string
    {
        $blocos = $this->planilhaMediasBimestrais($relatorios, $limiar);
        $limiarTexto = number_format($limiar, 1, ',', '');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<?mso-application progid="Excel.Sheet"?>' . "\n";
        $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';
        $borda = '<Borders>'
            . '<Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#6B7280"/>'
            . '<Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#6B7280"/>'
            . '<Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#6B7280"/>'
            . '<Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#6B7280"/>'
            . '</Borders>';
        $xml .= '<Styles>';
        $xml .= '<Style ss:ID="Default"><Alignment ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="11"/></Style>';
        $xml .= '<Style ss:ID="TituloPagina"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="13" ss:Bold="1" ss:Color="#111827"/>' . $borda . '</Style>';
        $xml .= '<Style ss:ID="TituloMateria"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="12" ss:Bold="1" ss:Color="#0F172A"/><Interior ss:Color="#93C5FD" ss:Pattern="Solid"/>' . $borda . '</Style>';
        $xml .= '<Style ss:ID="Subtitulo"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="9" ss:Color="#4B5563"/>' . $borda . '</Style>';
        $xml .= '<Style ss:ID="CabecaNum"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1"/><Interior ss:Color="#FDBA74" ss:Pattern="Solid"/>' . $borda . '</Style>';
        $xml .= '<Style ss:ID="Cabeca"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1"/><Interior ss:Color="#E5E7EB" ss:Pattern="Solid"/>' . $borda . '</Style>';
        $xml .= '<Style ss:ID="CabecaBege"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1"/><Interior ss:Color="#E7D3A5" ss:Pattern="Solid"/>' . $borda . '</Style>';
        $xml .= '<Style ss:ID="Num"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="10"/><Interior ss:Color="#FED7AA" ss:Pattern="Solid"/>' . $borda . '</Style>';
        $xml .= '<Style ss:ID="Nome"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="10"/>' . $borda . '</Style>';
        $xml .= '<Style ss:ID="Nota"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="10"/>' . $borda . '</Style>';
        $xml .= '<Style ss:ID="Bege"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="10"/><Interior ss:Color="#F5E6C8" ss:Pattern="Solid"/>' . $borda . '</Style>';
        $xml .= '<Style ss:ID="BegeBold"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1"/><Interior ss:Color="#F5E6C8" ss:Pattern="Solid"/>' . $borda . '</Style>';
        $xml .= '<Style ss:ID="BegeNota"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#DC2626"/><Interior ss:Color="#F5E6C8" ss:Pattern="Solid"/>' . $borda . '</Style>';
        $xml .= '</Styles>';

        if ($blocos === []) {
            $xml .= '<Worksheet ss:Name="Medias"><Table>';
            $xml .= '<Row><Cell ss:StyleID="Subtitulo"><Data ss:Type="String">Sem dados para exportar com o filtro atual.</Data></Cell></Row>';
            $xml .= '</Table></Worksheet></Workbook>';

            return $xml;
        }

        $abasUsadas = [];
        $cabecalhos = ['#', 'NOME DO ALUNO', '1º BIM', '2º BIM', '3º BIM', '4º BIM', 'MÉDIA', 'MÉDIA ARRED', 'SITUAÇÃO', 'NOTA RECUP', 'MÉDIA FINAL', ''];
        foreach ($blocos as $bloco) {
            $turma = (string) ($bloco['turma'] ?? '');
            $materia = (string) ($bloco['materia'] ?? 'Matéria');
            $alunos = is_array($bloco['alunos'] ?? null) ? $bloco['alunos'] : [];
            $tituloAba = $turma !== '' ? ($this->siglaDaMateria($materia) . ' ' . $turma) : $materia;
            $aba = $this->nomeAbaExcel($tituloAba, $abasUsadas);
            $xml .= '<Worksheet ss:Name="' . $this->xmlAttr($aba) . '"><Table>';
            $xml .= '<Column ss:Width="28"/><Column ss:Width="260"/>';
            $xml .= '<Column ss:Width="52" ss:Span="9"/>';
            $xml .= '<Row ss:Height="22"><Cell ss:StyleID="TituloPagina" ss:MergeAcross="11"><Data ss:Type="String">'
                . $this->xmlTexto('RELATÓRIO GERAL DAS MÉDIAS BIMESTRAIS') . '</Data></Cell></Row>';
            $xml .= '<Row ss:Height="22"><Cell ss:StyleID="TituloMateria" ss:MergeAcross="11"><Data ss:Type="String">'
                . $this->xmlTexto(mb_strtoupper($materia, 'UTF-8') . ($turma !== '' ? ' — ' . $turma : '')) . '</Data></Cell></Row>';
            $xml .= '<Row ss:Height="16"><Cell ss:StyleID="Subtitulo" ss:MergeAcross="11"><Data ss:Type="String">'
                . $this->xmlTexto('APRO se a média final ≥ ' . $limiarTexto . ' · A média já inclui +1 no 4º bimestre. Recuperação final só de quem tem nota, com teto 7.') . '</Data></Cell></Row>';
            $xml .= '<Row ss:Height="20">';
            foreach ($cabecalhos as $indiceCabeca => $rotulo) {
                $estiloCabeca = $indiceCabeca === 0 ? 'CabecaNum' : ($indiceCabeca >= 6 ? 'CabecaBege' : 'Cabeca');
                $xml .= '<Cell ss:StyleID="' . $estiloCabeca . '"><Data ss:Type="String">' . $this->xmlTexto($rotulo) . '</Data></Cell>';
            }
            $xml .= '</Row>';
            foreach ($alunos as $indice => $aluno) {
                $nChamada = (int) ($aluno['numero_chamada'] ?? 0);
                $numero = $nChamada > 0 ? $nChamada : ($indice + 1);
                $bimestres = is_array($aluno['bimestres'] ?? null) ? $aluno['bimestres'] : [];
                $mediaTexto = (string) ($aluno['media_texto'] ?? '');
                $arredTexto = (string) ($aluno['media_arred_texto'] ?? '');
                $mediaFinalNumero = is_numeric(str_replace(',', '.', (string) ($aluno['media_final_texto'] ?? '')))
                    ? (float) str_replace(',', '.', (string) $aluno['media_final_texto'])
                    : null;
                $aprovadoNoBoletim = $mediaFinalNumero !== null && $mediaFinalNumero >= $limiar;
                $situacao = $aprovadoNoBoletim ? 'APRO' : '';
                $xml .= '<Row ss:Height="18">';
                $xml .= '<Cell ss:StyleID="Num"><Data ss:Type="Number">' . $numero . '</Data></Cell>';
                $xml .= '<Cell ss:StyleID="Nome"><Data ss:Type="String">' . $this->xmlTexto((string) ($aluno['nome'] ?? '')) . '</Data></Cell>';
                for ($bimestre = 1; $bimestre <= 4; $bimestre++) {
                    $nota = $bimestres[$bimestre] ?? null;
                    $textoNota = is_numeric($nota) ? number_format((float) $nota, 1, ',', '') : '';
                    $xml .= '<Cell ss:StyleID="Nota"><Data ss:Type="String">' . $this->xmlTexto($textoNota) . '</Data></Cell>';
                }
                $xml .= '<Cell ss:StyleID="Bege"><Data ss:Type="String">' . $this->xmlTexto($mediaTexto) . '</Data></Cell>';
                $xml .= '<Cell ss:StyleID="BegeBold"><Data ss:Type="String">' . $this->xmlTexto($arredTexto) . '</Data></Cell>';
                $xml .= '<Cell ss:StyleID="BegeBold"><Data ss:Type="String">' . $this->xmlTexto($situacao) . '</Data></Cell>';
                $xml .= '<Cell ss:StyleID="Bege"><Data ss:Type="String">' . $this->xmlTexto((string) ($aluno['rec_final_texto'] ?? '')) . '</Data></Cell>';
                $xml .= '<Cell ss:StyleID="Bege"><Data ss:Type="String">' . $this->xmlTexto((string) ($aluno['media_final_texto'] ?? '')) . '</Data></Cell>';
                $estiloFinal = $aprovadoNoBoletim ? 'BegeBold' : 'BegeNota';
                $resultadoFinal = $aprovadoNoBoletim ? 'APRO' : (string) ($aluno['media_final_texto'] ?? $arredTexto);
                $xml .= '<Cell ss:StyleID="' . $estiloFinal . '"><Data ss:Type="String">' . $this->xmlTexto($resultadoFinal) . '</Data></Cell>';
                $xml .= '</Row>';
            }
            $xml .= '</Table></Worksheet>';
        }
        $xml .= '</Workbook>';

        return $xml;
    }

    /**
     * Uma planilha por matéria (e turma): notas dos 4 bimestres + médias.
     *
     * @param list<array<string,mixed>> $relatorios
     * @return list<array{turma:string,turma_id:int,materia:string,materia_id:int,alunos:list<array<string,mixed>>}>
     */
    public function planilhaMediasBimestrais(array $relatorios, float $limiar = 6.5): array
    {
        $mapaMateriaId = $this->mapaIdPorNomeMateria();
        $porTurma = [];
        $materiaIds = [];
        foreach ($relatorios as $relatorio) {
            $aluno = is_array($relatorio['aluno'] ?? null) ? $relatorio['aluno'] : [];
            $turma = is_array($relatorio['turma'] ?? null) ? $relatorio['turma'] : [];
            $nomeAluno = trim((string) ($aluno['nome'] ?? ''));
            $nomeTurma = trim((string) ($turma['nome'] ?? ''));
            $turmaId = (int) ($turma['id'] ?? 0);
            $chaveTurma = $turmaId > 0 ? ('id:' . $turmaId) : ('nome:' . $nomeTurma);
            if ($nomeAluno === '') {
                continue;
            }
            $porMateria = $this->resultadosBimestraisDoRelatorio($relatorio);
            if ($porMateria === []) {
                continue;
            }
            if (!isset($porTurma[$chaveTurma])) {
                $porTurma[$chaveTurma] = [
                    'turma' => $nomeTurma,
                    'turma_id' => $turmaId,
                    'materias' => [],
                ];
            }
            foreach ($porMateria as $materia => $info) {
                $bimestres = is_array($info['bimestres'] ?? null) ? $info['bimestres'] : [];
                $materiaId = (int) ($info['materia_id'] ?? 0);
                if ($materiaId <= 0) {
                    $chaveMateria = $this->chaveOrdem((string) $materia);
                    $materiaId = (int) ($mapaMateriaId[$chaveMateria] ?? $mapaMateriaId[(string) $materia] ?? 0);
                }
                $soma = 0.0;
                $quantidade = 0;
                $bimNormalizados = [];
                foreach ([1, 2, 3, 4] as $bimestre) {
                    $nota = $bimestres[$bimestre] ?? null;
                    if (!is_numeric($nota)) {
                        continue;
                    }
                    $valor = (float) $nota;
                    $bimNormalizados[$bimestre] = $valor;
                    $soma += $valor;
                    $quantidade++;
                }
                if ($quantidade < 1) {
                    continue;
                }
                $media = $soma / $quantidade;
                $mediaArred = $this->meio($media);
                $recFinal = is_numeric($info['rec_final'] ?? null) ? (float) $info['rec_final'] : null;
                $mediaFinal = self::mediaComRecuperacaoFinal($mediaArred, $recFinal);
                if (!isset($porTurma[$chaveTurma]['materias'][$materia])) {
                    $porTurma[$chaveTurma]['materias'][$materia] = [];
                }
                if ($materiaId > 0) {
                    $materiaIds[$materia] = $materiaId;
                }
                $porTurma[$chaveTurma]['materias'][$materia][] = [
                    'nome' => $nomeAluno,
                    'numero_chamada' => (int) ($aluno['numero_chamada'] ?? 0),
                    'bimestres' => $bimNormalizados,
                    'media_texto' => number_format(round($media, 1, PHP_ROUND_HALF_UP), 1, ',', ''),
                    'media_arred_texto' => number_format($mediaArred, 1, ',', ''),
                    'rec_final_texto' => $recFinal === null ? '' : number_format($recFinal, 1, ',', ''),
                    'media_final_texto' => $mediaFinal === null ? '' : number_format($mediaFinal, 1, ',', ''),
                    'aprovado' => $mediaArred >= $limiar,
                ];
            }
        }

        $saida = [];
        foreach ($porTurma as $grupo) {
            $nomeTurma = (string) ($grupo['turma'] ?? '');
            $turmaId = (int) ($grupo['turma_id'] ?? 0);
            $materias = is_array($grupo['materias'] ?? null) ? $grupo['materias'] : [];
            $nomesMaterias = $this->ordenarNomesMaterias(array_keys($materias));
            foreach ($nomesMaterias as $materia) {
                $alunos = is_array($materias[$materia] ?? null) ? $materias[$materia] : [];
                usort($alunos, static function (array $a, array $b): int {
                    $na = (int) ($a['numero_chamada'] ?? 0);
                    $nb = (int) ($b['numero_chamada'] ?? 0);
                    if ($na > 0 && $nb > 0 && $na !== $nb) {
                        return $na <=> $nb;
                    }
                    if ($na > 0 && $nb <= 0) {
                        return -1;
                    }
                    if ($nb > 0 && $na <= 0) {
                        return 1;
                    }

                    return strcasecmp((string) $a['nome'], (string) $b['nome']);
                });
                $chaveMateria = $this->chaveOrdem((string) $materia);
                $saida[] = [
                    'turma' => $nomeTurma,
                    'turma_id' => $turmaId,
                    'materia' => (string) $materia,
                    'materia_id' => (int) ($materiaIds[$materia] ?? $mapaMateriaId[$chaveMateria] ?? $mapaMateriaId[(string) $materia] ?? 0),
                    'alunos' => $alunos,
                ];
            }
        }

        return $saida;
    }

    /**
     * ZIP com 1 PDF por professor (matérias vinculadas na turma).
     *
     * @param list<array<string,mixed>> $relatorios
     */
    public function zipPdfsMediasPorProfessor(array $relatorios, float $limiar, int $ano): string
    {
        $pacotes = $this->pdfsMediasPorProfessor($relatorios, $limiar, $ano);
        if ($pacotes === []) {
            throw new \RuntimeException('Sem dados para gerar PDF com o filtro atual.');
        }
        $dir = sys_get_temp_dir() . '/boletim-colag-pdf-' . uniqid('', true);
        if (!@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Não foi possível criar pasta temporária para os PDFs.');
        }
        $arquivos = [];
        try {
            foreach ($pacotes as $pacote) {
                $nome = $this->nomeArquivoPdfProfessor(
                    (string) ($pacote['nome_arquivo'] ?? 'professor'),
                    (int) ($pacote['professor_id'] ?? 0)
                );
                $path = $dir . '/' . $nome;
                if (file_put_contents($path, (string) ($pacote['pdf'] ?? '')) === false) {
                    throw new \RuntimeException('Falha ao gravar PDF temporário de ' . $nome);
                }
                $arquivos[] = ['nome' => $nome, 'path' => $path];
            }
            if ($arquivos === []) {
                throw new \RuntimeException('Nenhum PDF foi gerado.');
            }
            $zipPath = $dir . '/medias-por-professor.zip';
            $this->empacotarZipSimples($zipPath, $arquivos);
            $binario = (string) file_get_contents($zipPath);
            if ($binario === '') {
                throw new \RuntimeException('O ZIP dos PDFs ficou vazio.');
            }

            return $binario;
        } finally {
            foreach (glob($dir . '/*') ?: [] as $arquivoTmp) {
                @unlink($arquivoTmp);
            }
            @rmdir($dir);
        }
    }

    /**
     * @param list<array<string,mixed>> $relatorios
     * @return list<array{professor_id:int,professor_nome:string,nome_arquivo:string,pdf:string}>
     */
    public function pdfsMediasPorProfessor(array $relatorios, float $limiar, int $ano): array
    {
        $blocos = $this->planilhaMediasBimestrais($relatorios, $limiar);
        if ($blocos === []) {
            return [];
        }
        $turmaIds = [];
        foreach ($blocos as $bloco) {
            $turmaId = (int) ($bloco['turma_id'] ?? 0);
            if ($turmaId > 0) {
                $turmaIds[$turmaId] = $turmaId;
            }
        }
        $vinculos = [];
        foreach ($turmaIds as $turmaId) {
            $vinculos[$turmaId] = $this->professoresPorMateriaNaTurma($turmaId, $ano);
        }
        $professorIds = [];
        foreach ($vinculos as $porMateria) {
            foreach ($porMateria as $ids) {
                foreach ($ids as $pid) {
                    $professorIds[(int) $pid] = (int) $pid;
                }
            }
        }
        $nomes = $this->nomesProfessores(array_values($professorIds));
        $porProfessor = [];
        $semProfessor = [];
        foreach ($blocos as $bloco) {
            $turmaId = (int) ($bloco['turma_id'] ?? 0);
            $materiaId = (int) ($bloco['materia_id'] ?? 0);
            $profs = ($turmaId > 0 && $materiaId > 0)
                ? array_values($vinculos[$turmaId][$materiaId] ?? [])
                : [];
            if ($profs === []) {
                $semProfessor[] = $bloco;
                continue;
            }
            foreach ($profs as $professorId) {
                $professorId = (int) $professorId;
                if ($professorId <= 0) {
                    continue;
                }
                if (!isset($porProfessor[$professorId])) {
                    $porProfessor[$professorId] = [];
                }
                $porProfessor[$professorId][] = $bloco;
            }
        }
        ksort($porProfessor, SORT_NUMERIC);
        $saida = [];
        foreach ($porProfessor as $professorId => $blocosProf) {
            $nome = trim((string) ($nomes[$professorId] ?? ''));
            if ($nome === '') {
                $nome = 'Professor ' . $professorId;
            }
            $saida[] = [
                'professor_id' => (int) $professorId,
                'professor_nome' => $nome,
                'nome_arquivo' => $nome,
                'pdf' => $this->pdfMediasProfessor($nome, $blocosProf, $limiar, $ano),
            ];
        }
        if ($semProfessor !== []) {
            $saida[] = [
                'professor_id' => 0,
                'professor_nome' => 'Sem professor vinculado',
                'nome_arquivo' => 'Sem professor vinculado',
                'pdf' => $this->pdfMediasProfessor('Sem professor vinculado', $semProfessor, $limiar, $ano),
            ];
        }

        return $saida;
    }

    /**
     * @return array<string, int>
     */
    private function mapaIdPorNomeMateria(): array
    {
        $mapa = [];
        foreach ($this->catalogoMaterias() as $materia) {
            $id = (int) ($materia['id'] ?? 0);
            $nome = trim((string) ($materia['nome'] ?? ''));
            if ($id <= 0 || $nome === '' || (int) ($materia['pai_id'] ?? 0) > 0) {
                continue;
            }
            $mapa[$nome] = $id;
            $mapa[$this->chaveOrdem($nome)] = $id;
        }

        return $mapa;
    }

    /**
     * Quem leva cada matéria no PDF.
     * ENAC não define o professor. Frente de português (Gramática, Literatura, Leitura)
     * sai na mãe, Língua Portuguesa. Matéria fora do cadastro do professor não entra.
     *
     * @return array<int, list<int>> materia_id => professor_ids
     */
    private function professoresPorMateriaNaTurma(int $turmaId, int $ano): array
    {
        if ($turmaId <= 0 || $ano < 2000) {
            return [];
        }
        $blocoIds = [];
        for ($bimestre = 1; $bimestre <= 4; $bimestre++) {
            foreach ($this->leitura->provasDoBimestre($turmaId, $bimestre, $ano) as $prova) {
                $peca = $this->pecaDaProva($prova);
                if (!in_array($peca, ['prova_bim', 'semanal', 'rec'], true)) {
                    continue;
                }
                $id = (int) ($prova['id'] ?? 0);
                if ($id > 0) {
                    $blocoIds[$id] = $id;
                }
            }
        }
        if ($blocoIds === []) {
            return [];
        }
        $porMateria = [];
        foreach ($this->leitura->professoresDaMateriaNaTurma(array_values($blocoIds), $turmaId) as $ligacao) {
            $materiaId = (int) ($ligacao['materia_id'] ?? 0);
            $professorId = (int) ($ligacao['professor_id'] ?? 0);
            if ($materiaId <= 0 || $professorId <= 0) {
                continue;
            }
            $porMateria[$materiaId][$professorId] = $professorId;
        }
        $frentes = $this->paisDasFrentesDePortugues();
        foreach ($frentes as $filhaId => $paiId) {
            foreach ($porMateria[$filhaId] ?? [] as $professorId) {
                $porMateria[$paiId][$professorId] = $professorId;
            }
        }
        $professorIds = [];
        foreach ($porMateria as $ids) {
            foreach ($ids as $professorId) {
                $professorIds[(int) $professorId] = (int) $professorId;
            }
        }
        $cadastro = $this->chavesMateriasDosProfessores(array_values($professorIds));
        $nomePorId = $this->nomeMateriaPorId();
        $saida = [];
        foreach ($porMateria as $materiaId => $ids) {
            $aceitos = [];
            foreach ($ids as $professorId) {
                if (!$this->professorEnsinaNoCadastro((int) $professorId, (int) $materiaId, $cadastro, $nomePorId, $frentes, $porMateria)) {
                    continue;
                }
                $aceitos[] = (int) $professorId;
            }
            if ($aceitos !== []) {
                $saida[(int) $materiaId] = $aceitos;
            }
        }

        return $saida;
    }

    /**
     * Gramática, Literatura e Leitura lançam na filha. No relatório a linha é a mãe.
     *
     * @return array<int, int> filha_id => pai_id
     */
    private function paisDasFrentesDePortugues(): array
    {
        $nomePorId = $this->nomeMateriaPorId();
        $mapa = [];
        foreach ($this->catalogoMaterias() as $materia) {
            $id = (int) ($materia['id'] ?? 0);
            $pai = (int) ($materia['pai_id'] ?? 0);
            if ($id <= 0 || $pai <= 0) {
                continue;
            }
            $paiNome = $nomePorId[$pai] ?? '';
            if ($paiNome === '' || !$this->ehPortugues($paiNome)) {
                continue;
            }
            if ($this->ehRedacao((string) ($materia['nome'] ?? ''))) {
                continue;
            }
            $mapa[$id] = $pai;
        }

        return $mapa;
    }

    /**
     * @return array<int, string>
     */
    private function nomeMateriaPorId(): array
    {
        $mapa = [];
        foreach ($this->catalogoMaterias() as $materia) {
            $id = (int) ($materia['id'] ?? 0);
            $nome = trim((string) ($materia['nome'] ?? ''));
            if ($id > 0 && $nome !== '') {
                $mapa[$id] = $nome;
            }
        }

        return $mapa;
    }

    /**
     * Cadastro do professor (não o vínculo solto de um evento).
     * Lista vazia = sem filtro, para não apagar quem ainda não tem matéria no cadastro.
     *
     * @param list<int> $ids
     * @return array<int, array<string, true>>
     */
    private function chavesMateriasDosProfessores(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        try {
            $rows = Database::getInstance()->fetchAll(
                "SELECT id, materias FROM professores WHERE id IN ($ph)",
                $ids
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $saida = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $bruto = json_decode((string) ($row['materias'] ?? ''), true);
            if (!is_array($bruto)) {
                continue;
            }
            $chaves = [];
            foreach ($bruto as $nome) {
                $chave = $this->chave((string) $nome);
                if ($chave !== '') {
                    $chaves[$chave] = true;
                }
            }
            if ($chaves !== []) {
                $saida[$id] = $chaves;
            }
        }

        return $saida;
    }

    /**
     * Arte no ENAC ou num lançamento trocado não entra se o professor não leciona essa matéria.
     * A frente (Literatura, Leitura, Gramática) vale como a mãe, Língua Portuguesa.
     *
     * @param array<int, array<string, true>> $cadastro
     * @param array<int, string> $nomePorId
     * @param array<int, int> $frentes
     * @param array<int, array<int, int>> $porMateria
     */
    private function professorEnsinaNoCadastro(int $professorId, int $materiaId, array $cadastro, array $nomePorId, array $frentes, array $porMateria): bool
    {
        $chaves = $cadastro[$professorId] ?? null;
        if ($chaves === null || $chaves === []) {
            return true;
        }
        $nome = $nomePorId[$materiaId] ?? '';
        if ($nome !== '' && $this->cadastroTemMateria($chaves, $nome)) {
            return true;
        }
        foreach ($frentes as $filhaId => $paiId) {
            if ((int) $paiId !== $materiaId) {
                continue;
            }
            if (!isset($porMateria[$filhaId][$professorId])) {
                continue;
            }
            $nomeFilha = $nomePorId[$filhaId] ?? '';
            if ($nomeFilha !== '' && $this->cadastroTemMateria($chaves, $nomeFilha)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, true> $chaves
     */
    private function cadastroTemMateria(array $chaves, string $nome): bool
    {
        $chave = $this->chave($nome);
        $ordem = $this->chaveOrdem($nome);
        if ($chave !== '' && (isset($chaves[$chave]) || isset($chaves[$ordem]))) {
            return true;
        }
        foreach (array_keys($chaves) as $cadastrada) {
            if ($this->chaveOrdem($cadastrada) === $ordem && $ordem !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    private function nomesProfessores(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        try {
            $rows = Database::getInstance()->fetchAll(
                "SELECT id, nome FROM professores WHERE id IN ($ph)",
                $ids
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $saida = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            $nome = trim((string) ($row['nome'] ?? ''));
            if ($id > 0 && $nome !== '') {
                $saida[$id] = $nome;
            }
        }

        return $saida;
    }

    /**
     * @param list<array<string,mixed>> $blocos
     */
    private function pdfMediasProfessor(string $professorNome, array $blocos, float $limiar, int $ano): string
    {
        $html = $this->htmlMediasProfessor($professorNome, $blocos, $limiar, $ano);
        $options = new \Dompdf\Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * @param list<array<string,mixed>> $blocos
     */
    private function htmlMediasProfessor(string $professorNome, array $blocos, float $limiar, int $ano): string
    {
        $limiarTexto = htmlspecialchars(number_format($limiar, 1, ',', ''), ENT_QUOTES, 'UTF-8');
        $professorEsc = htmlspecialchars($professorNome, ENT_QUOTES, 'UTF-8');
        $anoEsc = (int) $ano;
        $gerado = htmlspecialchars(date('d/m/Y H:i'), ENT_QUOTES, 'UTF-8');
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
            body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#111;margin:16px}
            h1{font-size:14px;margin:0 0 4px;text-align:center}
            h2{font-size:12px;margin:0 0 10px;text-align:center;color:#334155}
            .meta{font-size:9px;color:#64748b;text-align:center;margin-bottom:14px}
            .materia{background:#93C5FD;font-weight:bold;text-align:center;padding:6px;margin:16px 0 6px;border:1px solid #64748b}
            table{width:100%;border-collapse:collapse;margin-bottom:8px}
            th,td{border:1px solid #6B7280;padding:3px 4px;vertical-align:middle}
            th{background:#E5E7EB;font-size:9px}
            th.bege{background:#E7D3A5}
            th.num,td.num{background:#FED7AA;width:22px;text-align:center}
            td{text-align:center}
            td.nome{text-align:left;white-space:nowrap}
            td.bege{background:#F5E6C8}
            td.baixa{color:#DC2626;font-weight:bold;background:#F5E6C8}
            .page-break{page-break-after:always}
        </style></head><body>';
        $html .= '<h1>RELATÓRIO GERAL DAS MÉDIAS BIMESTRAIS</h1>';
        $html .= '<h2>Professor(a): ' . $professorEsc . ' · ' . $anoEsc . '</h2>';
        $html .= '<div class="meta">APRO se a média final ≥ ' . $limiarTexto . ' · Recuperação final com teto 7, só para quem tem nota · Gerado em ' . $gerado . '</div>';
        $total = count($blocos);
        foreach ($blocos as $indice => $bloco) {
            $materia = htmlspecialchars((string) ($bloco['materia'] ?? 'Matéria'), ENT_QUOTES, 'UTF-8');
            $turma = trim((string) ($bloco['turma'] ?? ''));
            $titulo = $materia . ($turma !== '' ? ' — ' . htmlspecialchars($turma, ENT_QUOTES, 'UTF-8') : '');
            $html .= '<div class="materia">' . $titulo . '</div>';
            $html .= '<table><thead><tr>';
            $html .= '<th class="num">#</th><th>NOME DO ALUNO</th><th>1º BIM</th><th>2º BIM</th><th>3º BIM</th><th>4º BIM</th>';
            $html .= '<th class="bege">MÉDIA</th><th class="bege">MÉDIA ARRED</th><th class="bege">SITUAÇÃO</th><th class="bege">NOTA RECUP</th><th class="bege">MÉDIA FINAL</th><th class="bege"></th>';
            $html .= '</tr></thead><tbody>';
            $alunos = is_array($bloco['alunos'] ?? null) ? $bloco['alunos'] : [];
            foreach ($alunos as $i => $aluno) {
                $bimestres = is_array($aluno['bimestres'] ?? null) ? $aluno['bimestres'] : [];
                $arred = (string) ($aluno['media_arred_texto'] ?? '');
                $mediaFinalNumero = is_numeric(str_replace(',', '.', (string) ($aluno['media_final_texto'] ?? '')))
                    ? (float) str_replace(',', '.', (string) $aluno['media_final_texto'])
                    : null;
                $aprovadoNoBoletim = $mediaFinalNumero !== null && $mediaFinalNumero >= $limiar;
                $html .= '<tr>';
                $html .= '<td class="num">' . ($i + 1) . '</td>';
                $html .= '<td class="nome">' . htmlspecialchars((string) ($aluno['nome'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                for ($b = 1; $b <= 4; $b++) {
                    $nota = $bimestres[$b] ?? null;
                    $txt = is_numeric($nota) ? number_format((float) $nota, 1, ',', '') : '';
                    $html .= '<td>' . htmlspecialchars($txt, ENT_QUOTES, 'UTF-8') . '</td>';
                }
                $html .= '<td class="bege">' . htmlspecialchars((string) ($aluno['media_texto'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                $html .= '<td class="bege">' . htmlspecialchars($arred, ENT_QUOTES, 'UTF-8') . '</td>';
                $html .= '<td class="bege">' . ($aprovadoNoBoletim ? 'APRO' : '') . '</td>';
                $recTexto = htmlspecialchars((string) ($aluno['rec_final_texto'] ?? ''), ENT_QUOTES, 'UTF-8');
                $finalTexto = htmlspecialchars((string) ($aluno['media_final_texto'] ?? $arred), ENT_QUOTES, 'UTF-8');
                $html .= '<td class="bege">' . $recTexto . '</td><td class="bege">' . $finalTexto . '</td>';
                if ($aprovadoNoBoletim) {
                    $html .= '<td class="bege">APRO</td>';
                } else {
                    $html .= '<td class="baixa">' . $finalTexto . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table>';
            if ($indice < $total - 1) {
                $html .= '<div class="page-break"></div>';
            }
        }
        $html .= '</body></html>';

        return $html;
    }

    private function nomeArquivoPdfProfessor(string $nome, int $professorId = 0): string
    {
        $slug = preg_replace('/[^A-Za-z0-9_-]+/', '-', @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nome) ?: $nome) ?: 'professor';
        $slug = trim((string) $slug, '-_');
        if ($slug === '') {
            $slug = 'professor';
        }
        if (function_exists('mb_substr')) {
            $slug = mb_substr($slug, 0, 50, 'UTF-8');
        } else {
            $slug = substr($slug, 0, 50);
        }
        $prefixo = $professorId > 0 ? ('medias-' . $professorId . '-') : 'medias-0-';

        return $prefixo . $slug . '.pdf';
    }

    /**
     * @param list<array{nome:string,path:string}> $arquivos
     */
    private function empacotarZipSimples(string $destino, array $arquivos): void
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Extensão ZipArchive indisponível no servidor.');
        }
        $zip = new \ZipArchive();
        $flags = \ZipArchive::CREATE;
        if (defined('\ZipArchive::OVERWRITE')) {
            $flags |= \ZipArchive::OVERWRITE;
        }
        if ($zip->open($destino, $flags) !== true) {
            throw new \RuntimeException('Não foi possível criar o ZIP dos PDFs.');
        }
        foreach ($arquivos as $arquivo) {
            $nome = (string) ($arquivo['nome'] ?? '');
            $path = (string) ($arquivo['path'] ?? '');
            if ($nome === '' || $path === '' || !is_file($path)) {
                continue;
            }
            $zip->addFile($path, $nome);
        }
        $zip->close();
        if (!is_file($destino) || filesize($destino) < 22) {
            throw new \RuntimeException('O ZIP dos PDFs ficou vazio.');
        }
    }

    /**
     * Resultado por bimestre de cada matéria-pai.
     *
     * @param array<string,mixed> $relatorio
     * @return array<string, array{materia_id:int,bimestres:array<int, float>,rec_final:?float}>
     */
    private function resultadosBimestraisDoRelatorio(array $relatorio): array
    {
        $porMateria = [];
        foreach (is_array($relatorio['demonstrativos'] ?? null) ? $relatorio['demonstrativos'] : [] as $demo) {
            if (!empty($demo['titulo'])) {
                continue;
            }
            $bimestre = (int) ($demo['bimestre'] ?? 0);
            if ($bimestre < 1 || $bimestre > 4) {
                continue;
            }
            foreach (is_array($demo['blocos'] ?? null) ? $demo['blocos'] : [] as $bloco) {
                foreach (is_array($bloco['linhas'] ?? null) ? $bloco['linhas'] : [] as $linha) {
                    if ($this->frentePortuguesOculta($linha) || !empty($linha['filha'])) {
                        continue;
                    }
                    $nome = trim((string) ($linha['nome'] ?? ''));
                    $temResultado = is_numeric($linha['resultado'] ?? null);
                    $temRecFinal = is_numeric($linha['rec_final'] ?? null);
                    if ($nome === '' || (!$temResultado && !$temRecFinal)) {
                        continue;
                    }
                    if (!isset($porMateria[$nome])) {
                        $porMateria[$nome] = [
                            'materia_id' => (int) ($linha['materia_id'] ?? 0),
                            'bimestres' => [],
                            'rec_final' => null,
                        ];
                    } elseif ((int) ($porMateria[$nome]['materia_id'] ?? 0) <= 0 && (int) ($linha['materia_id'] ?? 0) > 0) {
                        $porMateria[$nome]['materia_id'] = (int) $linha['materia_id'];
                    }
                    if ($temRecFinal) {
                        $porMateria[$nome]['rec_final'] = (float) $linha['rec_final'];
                    }
                    if (!$temResultado) {
                        continue;
                    }
                    $porMateria[$nome]['bimestres'][$bimestre] = (float) $linha['resultado'];
                }
            }
        }

        return $porMateria;
    }

    /**
     * @param list<string> $nomes
     * @return list<string>
     */
    private function ordenarNomesMaterias(array $nomes): array
    {
        $ordem = [
            'lingua portuguesa' => 1,
            'portugues' => 1,
            'educacao fisica' => 2,
            'arte' => 3,
            'ingles' => 4,
            'lingua inglesa' => 4,
            'fisica' => 5,
            'biologia' => 6,
            'sociologia' => 7,
            'matematica' => 8,
            'historia' => 9,
            'geografia' => 10,
            'quimica' => 11,
            'filosofia' => 12,
        ];
        usort($nomes, function (string $a, string $b) use ($ordem): int {
            $ka = $this->chaveOrdem($a);
            $kb = $this->chaveOrdem($b);
            $oa = $ordem[$ka] ?? 100;
            $ob = $ordem[$kb] ?? 100;
            if ($oa !== $ob) {
                return $oa <=> $ob;
            }

            return strcasecmp($a, $b);
        });

        return array_values($nomes);
    }

    /**
     * @param array<string, true> $usadas
     */
    private function nomeAbaExcel(string $nome, array &$usadas): string
    {
        $base = preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $nome) ?? $nome;
        $base = trim(preg_replace('/\s+/', ' ', $base) ?? $base);
        if ($base === '') {
            $base = 'Turma';
        }
        $base = function_exists('mb_substr') ? mb_substr($base, 0, 28, 'UTF-8') : substr($base, 0, 28);
        $aba = $base;
        $n = 2;
        while (isset($usadas[$aba])) {
            $sufixo = ' ' . $n;
            $limite = 31 - strlen($sufixo);
            $aba = (function_exists('mb_substr') ? mb_substr($base, 0, max(1, $limite), 'UTF-8') : substr($base, 0, max(1, $limite))) . $sufixo;
            $n++;
        }
        $usadas[$aba] = true;

        return $aba;
    }

    private function xmlTexto(string $valor): string
    {
        return htmlspecialchars($valor, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function xmlAttr(string $valor): string
    {
        return htmlspecialchars($valor, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * Planilha da turma: APRO se a média (resultado) >= limiar; senão a própria nota.
     *
     * @param list<array<string,mixed>> $relatorios
     * @return list<array{
     *   turma:string,
     *   materias:list<array{nome:string,sigla:string}>,
     *   alunos:list<array{nome:string,prova_final:list<string>}>
     * }>
     */
    public function planilhaProvaFinal(array $relatorios, float $limiar = 6.5): array
    {
        $porTurma = [];
        $ordemMaterias = [];
        foreach ($relatorios as $relatorio) {
            $aluno = is_array($relatorio['aluno'] ?? null) ? $relatorio['aluno'] : [];
            $turma = is_array($relatorio['turma'] ?? null) ? $relatorio['turma'] : [];
            $nomeAluno = trim((string) ($aluno['nome'] ?? ''));
            $nomeTurma = trim((string) ($turma['nome'] ?? ''));
            $turmaId = (int) ($turma['id'] ?? 0);
            $chaveTurma = $turmaId > 0 ? ('id:' . $turmaId) : ('nome:' . $nomeTurma);
            if ($nomeAluno === '') {
                continue;
            }
            $medias = $this->mediasAnuaisDoRelatorio($relatorio);
            if ($medias === []) {
                continue;
            }
            if (!isset($porTurma[$chaveTurma])) {
                $porTurma[$chaveTurma] = ['turma' => $nomeTurma, 'alunos' => []];
                $ordemMaterias[$chaveTurma] = [];
            }
            $linha = ['nome' => $nomeAluno, 'notas' => []];
            foreach ($medias as $materia => $nota) {
                if (!isset($ordemMaterias[$chaveTurma][$materia])) {
                    $ordemMaterias[$chaveTurma][$materia] = count($ordemMaterias[$chaveTurma]);
                }
                $linha['notas'][$materia] = $nota;
            }
            $porTurma[$chaveTurma]['alunos'][] = $linha;
        }

        $saida = [];
        foreach ($porTurma as $chaveTurma => $grupo) {
            $alunos = is_array($grupo['alunos'] ?? null) ? $grupo['alunos'] : [];
            usort($alunos, static fn (array $a, array $b): int => strcasecmp((string) $a['nome'], (string) $b['nome']));
            $nomesMaterias = array_keys($ordemMaterias[$chaveTurma] ?? []);
            $siglas = $this->siglasDasMaterias($nomesMaterias);
            $materias = [];
            foreach ($nomesMaterias as $indice => $nomeMateria) {
                $materias[] = [
                    'nome' => $nomeMateria,
                    'sigla' => $siglas[$indice] ?? $this->siglaDaMateria($nomeMateria),
                ];
            }
            $linhas = [];
            foreach ($alunos as $aluno) {
                $provaFinal = [];
                foreach ($nomesMaterias as $nomeMateria) {
                    $nota = $aluno['notas'][$nomeMateria] ?? null;
                    if (!is_numeric($nota)) {
                        $provaFinal[] = '';
                        continue;
                    }
                    $valor = (float) $nota;
                    $provaFinal[] = $valor >= $limiar ? 'APRO' : number_format($valor, 1, ',', '');
                }
                $linhas[] = [
                    'nome' => (string) $aluno['nome'],
                    'prova_final' => $provaFinal,
                ];
            }
            $saida[] = [
                'turma' => (string) ($grupo['turma'] ?? ''),
                'materias' => $materias,
                'alunos' => $linhas,
            ];
        }

        return $saida;
    }

    /**
     * Média dos resultados bimestrais por matéria-pai (sem frentes de português).
     *
     * @param array<string,mixed> $relatorio
     * @return array<string, float>
     */
    private function mediasAnuaisDoRelatorio(array $relatorio): array
    {
        $somas = [];
        $quantidades = [];
        foreach (is_array($relatorio['demonstrativos'] ?? null) ? $relatorio['demonstrativos'] : [] as $demo) {
            if (!empty($demo['titulo'])) {
                continue;
            }
            foreach (is_array($demo['blocos'] ?? null) ? $demo['blocos'] : [] as $bloco) {
                foreach (is_array($bloco['linhas'] ?? null) ? $bloco['linhas'] : [] as $linha) {
                    if ($this->frentePortuguesOculta($linha) || !empty($linha['filha'])) {
                        continue;
                    }
                    $nome = trim((string) ($linha['nome'] ?? ''));
                    if ($nome === '' || !is_numeric($linha['resultado'] ?? null)) {
                        continue;
                    }
                    $somas[$nome] = ($somas[$nome] ?? 0.0) + (float) $linha['resultado'];
                    $quantidades[$nome] = ($quantidades[$nome] ?? 0) + 1;
                }
            }
        }
        $recuperacoes = $this->recuperacoesFinaisDoRelatorio($relatorio);
        $medias = [];
        foreach ($somas as $nome => $soma) {
            $quantidade = (int) ($quantidades[$nome] ?? 0);
            if ($quantidade < 1) {
                continue;
            }
            $media = round(($soma / $quantidade) * 2, 0, PHP_ROUND_HALF_UP) / 2;
            $medias[$nome] = self::mediaComRecuperacaoFinal($media, $recuperacoes[$nome] ?? null);
        }

        return $medias;
    }

    /**
     * Nota de recuperação final lançada, por matéria-pai.
     *
     * @param array<string,mixed> $relatorio
     * @return array<string, float>
     */
    private function recuperacoesFinaisDoRelatorio(array $relatorio): array
    {
        $mapa = [];
        foreach ($this->resultadosBimestraisDoRelatorio($relatorio) as $nome => $info) {
            if (is_numeric($info['rec_final'] ?? null)) {
                $mapa[$nome] = (float) $info['rec_final'];
            }
        }

        return $mapa;
    }

    /**
     * @param list<string> $materias
     * @return list<string>
     */
    private function siglasDasMaterias(array $materias): array
    {
        $usadas = [];
        $siglas = [];
        foreach ($materias as $materia) {
            $base = $this->siglaDaMateria((string) $materia);
            $sigla = $base;
            $n = 2;
            while (isset($usadas[$sigla])) {
                $sigla = $base . $n;
                $n++;
            }
            $usadas[$sigla] = true;
            $siglas[] = $sigla;
        }

        return $siglas;
    }

    private function siglaDaMateria(string $nome): string
    {
        $mapa = [
            'arte' => 'ART',
            'artes' => 'ART',
            'biologia' => 'BIO',
            'ciencias' => 'CIE',
            'educacao fisica' => 'ED.FIS',
            'filosofia' => 'FIL',
            'fisica' => 'FIS',
            'geografia' => 'GEO',
            'historia' => 'HIS',
            'ingles' => 'ING',
            'lingua inglesa' => 'ING',
            'lingua portuguesa' => 'POR',
            'matematica' => 'MAT',
            'portugues' => 'POR',
            'quimica' => 'QUI',
            'sociologia' => 'SOC',
        ];
        $chave = $this->chaveOrdem($nome);
        if (isset($mapa[$chave])) {
            return $mapa[$chave];
        }
        $partes = preg_split('/\s+/', $chave) ?: [];
        $ignorar = ['de', 'da', 'do', 'das', 'dos', 'e', 'a', 'o'];
        $base = '';
        foreach ($partes as $parte) {
            if ($parte === '' || in_array($parte, $ignorar, true)) {
                continue;
            }
            $base .= strtoupper(substr($parte, 0, 1));
            if (strlen($base) >= 3) {
                break;
            }
        }
        if (strlen($base) < 3) {
            $limpo = preg_replace('/[^a-z]/', '', $chave) ?: '';
            $base = strtoupper(substr($limpo, 0, 3));
        }

        return $base !== '' ? $base : 'MAT';
    }

    private function mesmaDisciplina(string $a, string $b): bool
    {
        if ($a === '' || $b === '') {
            return false;
        }
        if ($a === $b) {
            return true;
        }
        $canon = static function (string $nome): string {
            if ($nome === 'portugues' || str_contains($nome, 'lingua portuguesa')) {
                return 'lingua portuguesa';
            }
            if ($nome === 'ed fisica' || $nome === 'educacao fisica' || str_contains($nome, 'educacao fisica')) {
                return 'educacao fisica';
            }

            return $nome;
        };

        return $canon($a) === $canon($b);
    }

    private function chaveOrdem(string $nome): string
    {
        $chave = $this->chave($nome);

        return $chave === 'artes' ? 'arte' : $chave;
    }

    private function chave(string $nome): string
    {
        return self::chaveNome($nome);
    }

    private static function chaveNome(string $nome): string
    {
        $nome = mb_strtolower(trim($nome));
        $nome = strtr($nome, [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a',
            'é' => 'e', 'ê' => 'e', 'í' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
            'ª' => 'a', 'º' => 'o',
        ]);
        $nome = preg_replace('/[^a-z0-9]+/', ' ', $nome) ?? $nome;

        return trim((string) $nome);
    }
}
