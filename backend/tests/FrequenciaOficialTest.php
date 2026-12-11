<?php

namespace Tests;

use App\Core\Database;
use App\Modulos\Diario\Models\ClassDiary;
use App\Modulos\Fechamento\Services\CalculoResultadoService;
use App\Modulos\Fechamento\Services\ResultadoHomologacaoService;
use App\Modulos\ModelosDocumentos\Services\DocumentoOficialService;
use App\Modulos\Presenca\Services\FaltasLancadasFonte;
use App\Modulos\Presenca\Services\FrequenciaOficialService;
use App\Modulos\Presenca\Services\FrequencyService;
use PHPUnit\Framework\TestCase;

/**
 * Item 6 (D7): faltas lançadas por evento chegam à frequência. Se a turma tem lançamento
 * consolidado do período para o componente, ele vale; senão, o diário. Uma conta só, lida
 * pelo fechamento, conselho e ficha.
 */
class FrequenciaOficialTest extends TestCase
{
    private const MAT = 10;
    private const HIS = 11;
    private const T1 = ['inicio' => '2019-02-04', 'fim' => '2019-05-10'];
    private const T2 = ['inicio' => '2019-05-13', 'fim' => '2019-08-30'];
    private const T3 = ['inicio' => '2019-09-02', 'fim' => '2019-12-13'];
    private const ANO = ['inicio' => '2019-02-04', 'fim' => '2019-12-13'];

    /**
     * @param list<array<string,mixed>> $periodos
     * @param array<string,array<int,array<int,array{aulas:int,faltas:int}>>> $diario "inicio|fim" → contagem
     */
    private function servico(array $periodos, array $diario = []): FrequenciaOficialService
    {
        $fonte = new class ($periodos) extends FaltasLancadasFonte {
            /** @param list<array<string,mixed>> $p */
            public function __construct(private array $p)
            {
                parent::__construct();
            }

            public function periodos(int $turmaId, string $inicio, string $fim): array
            {
                return array_values(array_filter($this->p, static fn ($x) => $x['inicio'] >= $inicio && $x['fim'] <= $fim));
            }
        };

        $db = $this->createMock(Database::class);

        return new class ($db, $fonte, $diario) extends FrequenciaOficialService {
            /** @param array<string,array<int,array<int,array{aulas:int,faltas:int}>>> $d */
            public function __construct(Database $db, FaltasLancadasFonte $f, private array $d)
            {
                parent::__construct($db, $f);
            }

            protected function contagemDoDiario(int $turmaId, string $inicio, string $fim): array
            {
                return $this->d[$inicio . '|' . $fim] ?? [];
            }

            protected function nomesDoDiario(int $turmaId, string $inicio, string $fim): array
            {
                return [];
            }
        };
    }

    /** @param array<int,array<int,float>> $faltas */
    private function periodo(array $t, int $n, array $faltas, array $aulas, array $alunos): array
    {
        return $t + ['periodo' => $n, 'evento_id' => 60 + $n, 'materias' => array_keys($aulas), 'faltas' => $faltas, 'aulas' => $aulas, 'alunos' => $alunos];
    }

    /** (a) O caso do relatório: 2019 com faltas só por evento (eventos 62/63/64), sem chamada. */
    public function testFaltasSoPorEventoChegamAFrequencia(): void
    {
        $alunos = [1 => 'Ana', 2 => 'Bruno'];
        $svc = $this->servico([
            $this->periodo(self::T1, 1, [1 => [self::MAT => 10.0]], [self::MAT => 40], $alunos),
            $this->periodo(self::T2, 2, [1 => [self::MAT => 12.0]], [self::MAT => 40], $alunos),
            $this->periodo(self::T3, 3, [1 => [self::MAT => 8.0]], [self::MAT => 40], $alunos),
        ]);
        $porAluno = array_column($svc->alunosPercentual(145, self::ANO['inicio'], self::ANO['fim']), null, 'aluno_id');

        self::assertSame(120, $porAluno[1]['total_aulas']);
        self::assertSame(30, $porAluno[1]['faltas']);
        self::assertSame(75.0, $porAluno[1]['percentual']);
        self::assertSame('lancamento', $porAluno[1]['origem']);
        // Sem linha no lançamento: 0 falta, mesmas aulas (decisão aprovada no plano).
        self::assertSame(100.0, $porAluno[2]['percentual']);
        self::assertSame(120, $porAluno[2]['total_aulas']);
        self::assertSame(['aulas' => 40, 'faltas' => 12.0, 'origem' => 'lancamento'], $svc->contagemPorAlunoEComponente(145, self::T2['inicio'], self::T2['fim'])[1][self::MAT]);
    }

    /** (b) Só o diário: nada muda. */
    public function testSoDiarioContinuaComoEra(): void
    {
        $diario = [self::ANO['inicio'] . '|' . self::ANO['fim'] => [1 => [self::MAT => ['aulas' => 30, 'faltas' => 3]]]];
        $svc = $this->servico([], $diario);
        $a = $svc->alunosPercentual(145, self::ANO['inicio'], self::ANO['fim'])[0];
        self::assertSame(90.0, $a['percentual']);
        self::assertSame('diario', $a['origem']);
    }

    /** (c) Os dois: no período lançado vale o lançamento; nos outros períodos e componentes, o diário. */
    public function testLancamentoValeNoPeriodoEDiarioNoResto(): void
    {
        $diario = [
            self::ANO['inicio'] . '|' . self::ANO['fim'] => [1 => [
                self::MAT => ['aulas' => 30, 'faltas' => 3],
                self::HIS => ['aulas' => 20, 'faltas' => 0],
            ]],
            self::T1['inicio'] . '|' . self::T1['fim'] => [1 => [
                self::MAT => ['aulas' => 10, 'faltas' => 2],
                self::HIS => ['aulas' => 7, 'faltas' => 0],
            ]],
        ];
        $svc = $this->servico([$this->periodo(self::T1, 1, [1 => [self::MAT => 5.0]], [self::MAT => 40], [1 => 'Ana'])], $diario);
        $c = $svc->contagemPorAlunoEComponente(145, self::ANO['inicio'], self::ANO['fim'])[1];

        self::assertSame(['aulas' => 60, 'faltas' => 6.0, 'origem' => 'diario+lancamento'], $c[self::MAT]);
        self::assertSame(['aulas' => 20, 'faltas' => 0, 'origem' => 'diario'], $c[self::HIS]);

        // Sem aula prevista no período (turma sem grade): o diário fica.
        $sem = $this->servico([$this->periodo(self::T1, 1, [1 => [self::MAT => 5.0]], [self::MAT => 0], [1 => 'Ana'])], $diario);
        self::assertSame(['aulas' => 30, 'faltas' => 3, 'origem' => 'diario'], $sem->contagemPorAlunoEComponente(145, self::ANO['inicio'], self::ANO['fim'])[1][self::MAT]);
    }

    /**
     * (d) Escola Modelo (oráculo): Bernardo falta a toda Matemática e a 2 de História →
     * 14 faltas em 48 (70,8%) → Retido por frequência. Otávio (87,5%) → Aprovado. Aqui as
     * faltas chegam por lançamento do trimestre, não pelo diário.
     */
    public function testEscolaModeloAbaixoDe75PorLancamentoRetemPorFrequencia(): void
    {
        $base = Oraculo::dir() ?? dirname(__DIR__, 2) . '/especificacoes/oraculo';
        $csv = $base . '/escola-modelo/notas-alunos.csv';
        $regra = json_decode((string) file_get_contents($base . '/escola-modelo/regra-escola-modelo.json'), true);
        self::assertIsArray($regra);
        $md = $this->rodarOraculo($base, $base . '/escola-modelo/regra-escola-modelo.json', $csv);

        foreach (['02 Bernardo' => 70.8, '14 Otávio' => 87.5] as $aluno => $freqOraculo) {
            [$componentes, $periodos, $ids] = $this->alunoDoCsv($csv, $aluno);
            $svc = $this->servico($periodos);
            $porAluno = $svc->alunosPercentual(1, '2026-01-01', '2026-12-31')[0];
            self::assertSame($freqOraculo, $porAluno['percentual'], $aluno);
            self::assertStringContainsString('Frequência total no ano: **' . str_replace('.', ',', sprintf('%.1f', $freqOraculo)) . '%**', $md);

            $porComp = $svc->alunoPorComponente(1, 1, '2026-01-01', '2026-12-31');
            foreach ($componentes as $nome => $comp) {
                $componentes[$nome]['aulas'] = $porComp[$ids[$nome]]['total_aulas'];
                $componentes[$nome]['faltas'] = $porComp[$ids[$nome]]['faltas'];
            }
            $calc = CalculoResultadoService::calcular($regra, $componentes, []);
            preg_match('/## ' . preg_quote($aluno, '/') . '.*?Preliminar do ano: ([^*]+)\*\*/s', $md, $m);
            self::assertSame(trim($m[1]), $calc['preliminar'], $aluno);
        }
    }

    /** (e) Fechamento, conselho e ficha leem a mesma frequência oficial. */
    public function testFechamentoConselhoEFichaUsamAMesmaFrequencia(): void
    {
        $db = $this->createMock(Database::class);
        Database::setCurrentInstance($db);
        try {
            $diario = $this->createMock(ClassDiary::class);
            $fech = new ResultadoHomologacaoService(
                $this->createMock(\App\Models\Education\ResultadoAcademico::class),
                $this->createMock(\App\Modulos\Fechamento\Services\ResultadoAcademicoService::class),
                null,
                $diario
            );
            $cons = new \App\Modulos\ConselhoClasse\Services\ConselhoService(
                $this->createMock(\App\Modulos\ConselhoClasse\Models\ConselhoSessao::class),
                null,
                $diario
            );
            $ref = static fn (object $o, string $p) => (new \ReflectionProperty($o, $p))->getValue($o);
            self::assertInstanceOf(FrequenciaOficialService::class, $ref($fech, 'frequencia'));
            self::assertInstanceOf(FrequenciaOficialService::class, $ref($cons, 'frequencia'));

            $doc = (new \ReflectionClass(DocumentoOficialService::class))->newInstanceWithoutConstructor();
            $m = new \ReflectionMethod($doc, 'frequencia');
            self::assertInstanceOf(FrequenciaOficialService::class, $m->invoke($doc));
        } finally {
            Database::setCurrentInstance(null);
        }
    }

    /** Chamadas pendentes: horário de componente com lançamento do período não conta. */
    public function testHorarioCobertoPorLancamentoNaoEChamadaPendente(): void
    {
        $slots = [
            ['materia_id' => self::MAT, 'data_aula' => '2019-03-04'],
            ['materia_id' => self::HIS, 'data_aula' => '2019-03-04'],
            ['materia_id' => self::MAT, 'data_aula' => '2019-06-03'],
        ];
        $resto = FrequenciaOficialService::semCobertura($slots, [self::T1 + ['materias' => [self::MAT]]]);
        self::assertSame([$slots[1], $slots[2]], $resto);
    }

    /** Portal e app: no mesmo período e componente, o lançamento vale no lugar da cópia do diário. */
    public function testPortalNaoSomaLancamentoECopiaDoDiario(): void
    {
        $linhas = [
            ['ano_letivo' => 2019, 'bimestre' => '1º Trimestre', 'materia_id' => self::MAT, 'origem' => 'diario', 'faltas' => 2],
            ['ano_letivo' => 2019, 'bimestre' => '1', 'materia_id' => self::MAT, 'origem' => 'manual', 'faltas' => 5],
            ['ano_letivo' => 2019, 'bimestre' => '1', 'materia_id' => self::HIS, 'origem' => 'diario', 'faltas' => 1],
            ['ano_letivo' => 2019, 'bimestre' => '2', 'materia_id' => self::MAT, 'origem' => 'diario', 'faltas' => 3],
        ];
        self::assertSame([$linhas[1], $linhas[2], $linhas[3]], FrequenciaOficialService::lancamentosQueValem($linhas));
    }

    /** Boletim (FAL) e vida escolar: o evento do período é o lançamento, não a cópia do diário. */
    public function testEventoDoPeriodoPrefereOLancamento(): void
    {
        $eventos = [
            ['id' => 90, 'ano_letivo' => 2019, 'bimestre' => '1º Trimestre', 'origem' => 'diario'],
            ['id' => 62, 'ano_letivo' => 2019, 'bimestre' => '1º Trimestre', 'origem' => 'manual'],
            ['id' => 91, 'ano_letivo' => 2019, 'bimestre' => '2º Trimestre', 'origem' => 'diario'],
        ];
        self::assertSame(62, \App\Modulos\VidaEscolar\Models\SchoolAbsence::escolherEvento($eventos, 2019, 1));
        self::assertSame(91, \App\Modulos\VidaEscolar\Models\SchoolAbsence::escolherEvento($eventos, 2019, 2));
        self::assertSame(0, \App\Modulos\VidaEscolar\Models\SchoolAbsence::escolherEvento($eventos, 2019, 3));
    }

    /**
     * Evento consolidado do diário (origem "diario") onde a escola digitou faltas: a linha com
     * autor é lançamento; a linha sem autor é a cópia do diário. Evento da escola: tudo vale.
     */
    public function testLinhaDigitadaEmEventoDoDiarioELancamento(): void
    {
        $linhas = [
            1 => [self::MAT => ['faltas' => 3.0, 'mao' => true], self::HIS => ['faltas' => 1.0, 'mao' => false]],
            2 => [self::MAT => ['faltas' => 0.0, 'mao' => false]],
        ];
        [$materias, $faltas] = FaltasLancadasFonte::lancado($linhas, true, [self::MAT, self::HIS]);
        self::assertSame([self::MAT], $materias);
        self::assertSame([1 => [self::MAT => 3.0], 2 => [self::MAT => 0.0]], $faltas);

        [$materias] = FaltasLancadasFonte::lancado($linhas, false, [self::MAT, self::HIS, 12]);
        self::assertSame([self::MAT, self::HIS, 12], $materias);
        [$materias] = FaltasLancadasFonte::lancado([1 => [self::HIS => ['faltas' => 0.0, 'mao' => false]]], true, []);
        self::assertSame([], $materias);
    }

    /**
     * @return array{0:array<string,array<string,mixed>>,1:list<array<string,mixed>>,2:array<string,int>}
     */
    private function alunoDoCsv(string $csv, string $aluno): array
    {
        $h = fopen($csv, 'rb');
        $cab = fgetcsv($h, null, ',', '"', '\\');
        $comps = [];
        $ids = [];
        $porPeriodo = [];
        $dec = static fn ($v) => trim((string) $v) === '' ? null : (float) str_replace(',', '.', (string) $v);
        while (($row = fgetcsv($h, null, ',', '"', '\\')) !== false) {
            $l = array_combine($cab, array_pad($row, count($cab), ''));
            if (trim($l['aluno']) !== $aluno || strtoupper(trim($l['periodo'])) === 'RF') {
                continue;
            }
            $nome = trim($l['componente']);
            $ids[$nome] ??= 100 + count($ids);
            $p = (int) $l['periodo'];
            $comps[$nome] ??= ['area' => trim($l['area']), 'periodos' => [], 'rf' => null];
            $comps[$nome]['periodos'][$p] = [
                'instrumentos' => ['AP' => $dec($l['AP']), 'PT' => $dec($l['PT']), 'TA' => $dec($l['TA'])],
                'rec' => $dec($l['REC']),
            ];
            $porPeriodo[$p]['aulas'][$ids[$nome]] = (int) $l['aulas'];
            $porPeriodo[$p]['faltas'][1][$ids[$nome]] = (float) $l['faltas'];
        }
        fclose($h);
        $periodos = [];
        foreach ($porPeriodo as $n => $p) {
            $t = [1 => self::T1, 2 => self::T2, 3 => self::T3][$n];
            $t = ['inicio' => '2026' . substr($t['inicio'], 4), 'fim' => '2026' . substr($t['fim'], 4)];
            $periodos[] = $this->periodo($t, $n, $p['faltas'], $p['aulas'], [1 => $aluno]);
        }

        return [$comps, $periodos, $ids];
    }

    private function rodarOraculo(string $dir, string $regra, string $notas): string
    {
        $proc = proc_open(['python3', $dir . '/oraculo.py', '--regra', $regra, '--notas', $notas], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $dir);
        self::assertIsResource($proc);
        $saida = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($proc), $saida);

        return $saida;
    }
}
