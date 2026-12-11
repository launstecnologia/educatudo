<?php

namespace App\Modulos\Presenca\Services;

use App\Core\Database;

/**
 * Frequência oficial do aluno (Item 6, decisão D7): uma conta só, lida pelo fechamento,
 * conselho, ficha, histórico e portal.
 *
 * Regra, por turma, componente e período:
 * - se a turma tem lançamento consolidado do período para o componente (Eventos de Faltas),
 *   ele vale para todos os alunos da turma: quem não tem linha no lançamento tem 0 falta, e as
 *   aulas são as previstas pela grade no calendário do período;
 * - senão, vale a chamada do Diário de Classe (aulas finalizadas). A Presença (catraca,
 *   reconhecimento facial) entra pelo diário.
 *
 * As saídas têm o mesmo formato das do FrequencyService, com a origem de cada número.
 */
class FrequenciaOficialService extends FrequencyService
{
    public const ORIGEM_DIARIO = 'diario';
    public const ORIGEM_LANCAMENTO = 'lancamento';

    private FaltasLancadasFonte $lancadas;
    private ?FrequenciaDeOrigem $origemDeFora;
    /** @var array<string,array<int,string>> intervalo → aluno → "apurada a partir de" */
    private array $apuradaAPartir = [];
    /** @var array<string,array<int,array<int,array{aulas:int|float,faltas:int|float,origem:string}>>> */
    private array $cache = [];
    /** @var array<int,string> */
    private array $nomes = [];

    public function __construct(?Database $db = null, ?FaltasLancadasFonte $lancadas = null, ?FrequenciaDeOrigem $origem = null)
    {
        parent::__construct($db);
        $this->lancadas = $lancadas ?? new FaltasLancadasFonte($db);
        $this->origemDeFora = $origem ?? new FrequenciaDeOrigem($db);
    }

    /** Item 7: frequência de quem chegou (escola de origem, decisões 11 e 15). */
    protected function origemDeFora(): ?FrequenciaDeOrigem
    {
        return $this->origemDeFora;
    }

    /** O padrão da escola para as aulas de antes da entrada sem dado da origem (decisão 15). */
    protected function escolaContaPresencaAntesDaEntrada(): bool
    {
        try {
            return (new \App\Dominio\Escola\Services\ConfigAcademicaEscola())->antesDaEntradaContaComoPresenca();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** "apurada a partir de dd/mm" de cada aluno no intervalo (decisão 15). @return array<int,string> */
    public function apuradaAPartir(int $turmaId, string $inicio, string $fim): array
    {
        $this->oficialPorAlunoEComponente($turmaId, $inicio, $fim);

        return $this->apuradaAPartir[$turmaId . '|' . $inicio . '|' . $fim] ?? [];
    }

    /**
     * Combina o diário com os períodos lançados (função pura, sem banco).
     *
     * @param array<int,array<int,array{aulas:int,faltas:int}>> $diario aluno → matéria, no intervalo todo
     * @param list<array{materias:list<int>,faltas:array<int,array<int,float>>,aulas:array<int,int>,alunos:array<int,string>}> $periodos
     * @param list<array<int,array<int,array{aulas:int,faltas:int}>>> $diarioDosPeriodos o diário dentro de cada período, na mesma ordem
     * @return array<int,array<int,array{aulas:int|float,faltas:int|float,origem:string}>>
     */
    public static function combinar(array $diario, array $periodos, array $diarioDosPeriodos): array
    {
        $out = [];
        foreach ($diario as $alunoId => $porMateria) {
            foreach ($porMateria as $mid => $c) {
                $out[(int) $alunoId][(int) $mid] = ['aulas' => (int) $c['aulas'], 'faltas' => (int) $c['faltas'], 'origem' => self::ORIGEM_DIARIO];
            }
        }
        foreach ($periodos as $i => $p) {
            // Sem aula prevista (turma sem grade no período), não há como contar: fica o diário.
            $cobertas = array_flip(array_values(array_filter(
                array_map('intval', $p['materias'] ?? []),
                static fn (int $m): bool => (int) ($p['aulas'][$m] ?? 0) > 0
            )));
            // Tira o diário do período nos componentes lançados: o lançamento vale no lugar dele.
            foreach ($diarioDosPeriodos[$i] ?? [] as $alunoId => $porMateria) {
                foreach ($porMateria as $mid => $c) {
                    if (!isset($cobertas[(int) $mid]) || !isset($out[(int) $alunoId][(int) $mid])) {
                        continue;
                    }
                    $out[(int) $alunoId][(int) $mid]['aulas'] -= (int) $c['aulas'];
                    $out[(int) $alunoId][(int) $mid]['faltas'] -= (int) $c['faltas'];
                }
            }
            $alunos = array_keys((array) ($p['alunos'] ?? []));
            foreach (array_keys((array) ($p['faltas'] ?? [])) as $alunoId) {
                $alunos[] = (int) $alunoId;
            }
            foreach (array_unique(array_map('intval', $alunos)) as $alunoId) {
                foreach (array_keys($cobertas) as $mid) {
                    // Item 7: quem entrou ou saiu no meio do período tem só as aulas da sua vigência.
                    $naVigencia = isset($p['aulas_por_aluno'][$alunoId]);
                    $aulas = $naVigencia
                        ? (int) ($p['aulas_por_aluno'][$alunoId][$mid] ?? 0)
                        : (int) ($p['aulas'][$mid] ?? 0);
                    $faltas = (float) ($p['faltas'][$alunoId][$mid] ?? 0);
                    if ($naVigencia) {
                        // Decisão 11: falta de antes da entrada (ou depois da saída) não conta.
                        if ($aulas <= 0) {
                            continue;
                        }
                        $faltas = min($faltas, (float) $aulas);
                    }
                    if ($aulas <= 0 && $faltas <= 0) {
                        continue;
                    }
                    $atual = $out[$alunoId][$mid] ?? ['aulas' => 0, 'faltas' => 0, 'origem' => self::ORIGEM_LANCAMENTO];
                    // Sobrou diário de outro período neste componente: a origem é mista.
                    $misto = $atual['aulas'] > 0 && $atual['origem'] !== self::ORIGEM_LANCAMENTO;
                    $atual['aulas'] += $aulas;
                    $atual['faltas'] += $faltas;
                    $atual['origem'] = $misto ? self::ORIGEM_DIARIO . '+' . self::ORIGEM_LANCAMENTO : self::ORIGEM_LANCAMENTO;
                    $out[$alunoId][$mid] = $atual;
                }
            }
        }
        foreach ($out as $alunoId => $porMateria) {
            foreach ($porMateria as $mid => $c) {
                $c['aulas'] = max(0, $c['aulas']);
                $c['faltas'] = max(0, min($c['faltas'], $c['aulas']));
                if ($c['aulas'] <= 0) {
                    unset($out[$alunoId][$mid]);
                    continue;
                }
                $out[$alunoId][$mid] = $c;
            }
        }

        return $out;
    }

    /**
     * Linhas de faltas lançadas que valem (D7), para quem lista as faltas por período (portal e
     * app dos pais): no mesmo ano, período e componente, o lançamento da escola vale no lugar da
     * cópia do diário feita pela consolidação da Presença (origem "diario"). Sem lançamento, a
     * cópia do diário fica.
     *
     * @param list<array<string,mixed>> $linhas com ano_letivo, bimestre, materia_id e origem
     * @return list<array<string,mixed>>
     */
    public static function lancamentosQueValem(array $linhas): array
    {
        $chave = static fn (array $l): string => (int) ($l['ano_letivo'] ?? 0) . '|'
            . FaltasLancadasFonte::numeroDoPeriodo((string) ($l['bimestre'] ?? '')) . '|' . (int) ($l['materia_id'] ?? 0);
        $comLancamento = [];
        foreach ($linhas as $l) {
            if ((string) ($l['origem'] ?? '') !== 'diario') {
                $comLancamento[$chave($l)] = true;
            }
        }

        return array_values(array_filter(
            $linhas,
            static fn (array $l): bool => (string) ($l['origem'] ?? '') !== 'diario' || !isset($comLancamento[$chave($l)])
        ));
    }

    /** Rótulo da origem para a tela. */
    public static function rotuloOrigem(string $origem): string
    {
        return match ($origem) {
            self::ORIGEM_LANCAMENTO => 'lançamento do período',
            self::ORIGEM_DIARIO . '+' . self::ORIGEM_LANCAMENTO => 'diário e lançamento do período',
            default => 'diário',
        };
    }

    /**
     * Percentual de presença sobre as aulas (0–100, 1 casa).
     */
    public static function percentual(float $aulas, float $faltas): ?float
    {
        return $aulas > 0 ? round((($aulas - $faltas) / $aulas) * 100, 1) : null;
    }

    /** Diário puro (o FrequencyService), separado para os testes trocarem. */
    protected function contagemDoDiario(int $turmaId, string $inicio, string $fim): array
    {
        return parent::contagemPorAlunoEComponente($turmaId, $inicio, $fim);
    }

    /** Nomes dos alunos do diário, para as listas da turma. */
    protected function nomesDoDiario(int $turmaId, string $inicio, string $fim): array
    {
        $out = [];
        foreach (parent::alunosPercentual($turmaId, $inicio, $fim) as $a) {
            $out[(int) $a['aluno_id']] = (string) $a['nome'];
        }

        return $out;
    }

    /**
     * @return array<int,array<int,array{aulas:int|float,faltas:int|float,origem:string}>>
     */
    public function oficialPorAlunoEComponente(int $turmaId, string $inicio, string $fim): array
    {
        $chave = $turmaId . '|' . $inicio . '|' . $fim;
        if (isset($this->cache[$chave])) {
            return $this->cache[$chave];
        }
        $periodos = $this->lancadas->periodos($turmaId, $inicio, $fim);
        $diarioDosPeriodos = [];
        foreach ($periodos as $p) {
            $diarioDosPeriodos[] = $this->contagemDoDiario($turmaId, $p['inicio'], $p['fim']);
            foreach ((array) ($p['alunos'] ?? []) as $id => $nome) {
                $this->nomes[(int) $id] = (string) $nome;
            }
        }

        $oficial = self::combinar(
            $this->contagemDoDiario($turmaId, $inicio, $fim),
            $periodos,
            $diarioDosPeriodos
        );
        $origem = $this->origemDeFora();
        $this->apuradaAPartir[$chave] = [];
        if ($origem !== null) {
            [$oficial, $this->apuradaAPartir[$chave]] = $origem->aplicar(
                $turmaId,
                $inicio,
                $fim,
                $oficial,
                fn (string $i, string $f): array => $this->lancadas->aulasPrevistas($turmaId, $i, $f),
                $this->escolaContaPresencaAntesDaEntrada()
            );
        }

        return $this->cache[$chave] = $oficial;
    }

    /**
     * Componentes e datas cobertos por lançamento (para as chamadas pendentes).
     *
     * @return list<array{inicio:string,fim:string,materias:list<int>}>
     */
    public function coberturas(int $turmaId, string $inicio, string $fim): array
    {
        $out = [];
        foreach ($this->lancadas->periodos($turmaId, $inicio, $fim) as $p) {
            $out[] = ['inicio' => $p['inicio'], 'fim' => $p['fim'], 'materias' => array_map('intval', $p['materias'])];
        }

        return $out;
    }

    /**
     * Horários sem chamada que não contam como pendência: o componente tem lançamento do período.
     *
     * @param list<array<string,mixed>> $slots slots de ClassDiary::slotsSemDiario
     * @param list<array{inicio:string,fim:string,materias:list<int>}> $coberturas
     * @return list<array<string,mixed>>
     */
    public static function semCobertura(array $slots, array $coberturas): array
    {
        if ($coberturas === []) {
            return $slots;
        }

        return array_values(array_filter($slots, static function (array $s) use ($coberturas): bool {
            $data = (string) ($s['data_aula'] ?? '');
            $mid = (int) ($s['materia_id'] ?? 0);
            foreach ($coberturas as $c) {
                if ($data >= $c['inicio'] && $data <= $c['fim'] && in_array($mid, $c['materias'], true)) {
                    return false;
                }
            }

            return true;
        }));
    }

    public function contagemPorAlunoEComponente(int $turmaId, string $inicio, string $fim): array
    {
        $out = [];
        foreach ($this->oficialPorAlunoEComponente($turmaId, $inicio, $fim) as $alunoId => $porMateria) {
            foreach ($porMateria as $mid => $c) {
                $out[$alunoId][$mid] = ['aulas' => (int) round($c['aulas']), 'faltas' => $c['faltas'], 'origem' => $c['origem']];
            }
        }

        return $out;
    }

    public function alunosPercentual(int $turmaId, string $inicio, string $fim, ?int $materiaId = null, ?int $professorId = null): array
    {
        if ($professorId !== null && $professorId > 0) {
            // Visão do diário de um professor: é a chamada dele, não a frequência oficial.
            return parent::alunosPercentual($turmaId, $inicio, $fim, $materiaId, $professorId);
        }
        $oficial = $this->oficialPorAlunoEComponente($turmaId, $inicio, $fim);
        $apurada = $this->apuradaAPartir[$turmaId . '|' . $inicio . '|' . $fim] ?? [];
        $nomes = $this->nomes + ($oficial !== [] ? $this->nomesDoDiario($turmaId, $inicio, $fim) : []);
        $out = [];
        foreach ($oficial as $alunoId => $porMateria) {
            $aulas = 0.0;
            $faltas = 0.0;
            $origens = [];
            $comOrigem = false;
            foreach ($porMateria as $mid => $c) {
                if ($materiaId !== null && $materiaId > 0 && (int) $mid !== $materiaId) {
                    continue;
                }
                $aulas += $c['aulas'];
                $faltas += $c['faltas'];
                $origens[$c['origem']] = true;
                $comOrigem = $comOrigem || !empty($c['escola_origem']);
            }
            if ($aulas <= 0) {
                continue;
            }
            $out[] = [
                'aluno_id' => (int) $alunoId,
                'nome' => (string) ($nomes[$alunoId] ?? ''),
                'total_aulas' => (int) round($aulas),
                'presencas' => (int) round($aulas - $faltas),
                'faltas' => $faltas == (int) $faltas ? (int) $faltas : $faltas,
                'faltas_justificadas' => 0,
                'percentual' => self::percentual($aulas, $faltas),
                'origem' => count($origens) === 1 ? (string) array_key_first($origens) : self::ORIGEM_DIARIO . '+' . self::ORIGEM_LANCAMENTO,
                'com_escola_de_origem' => $comOrigem,
                'apurada_a_partir' => $apurada[(int) $alunoId] ?? null,
            ];
        }
        usort($out, static fn ($a, $b) => strcmp($a['nome'], $b['nome']));

        return $out;
    }

    public function alunoPercentual(int $alunoId, int $turmaId, string $inicio, string $fim, ?int $materiaId = null): ?float
    {
        foreach ($this->alunosPercentual($turmaId, $inicio, $fim, $materiaId) as $a) {
            if ((int) $a['aluno_id'] === $alunoId) {
                return $a['percentual'];
            }
        }

        return null;
    }

    public function alunoPorComponente(int $alunoId, int $turmaId, string $inicio, string $fim): array
    {
        $out = [];
        foreach ($this->oficialPorAlunoEComponente($turmaId, $inicio, $fim)[$alunoId] ?? [] as $mid => $c) {
            $out[(int) $mid] = [
                'materia_id' => (int) $mid,
                'total_aulas' => (int) round($c['aulas']),
                'presencas' => (int) round($c['aulas'] - $c['faltas']),
                'faltas' => $c['faltas'] == (int) $c['faltas'] ? (int) $c['faltas'] : $c['faltas'],
                'faltas_justificadas' => 0,
                'percentual' => self::percentual((float) $c['aulas'], (float) $c['faltas']),
                'origem' => $c['origem'],
                'com_escola_de_origem' => !empty($c['escola_origem']),
                // Item 7 (correção 2): só nas matérias em que ainda falta a origem.
                'apurada_a_partir' => $c['apurada_a_partir'] ?? null,
            ];
        }

        return $out;
    }
}
