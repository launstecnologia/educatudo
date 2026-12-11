<?php

namespace Tests;

use App\Modulos\Fechamento\Services\CalculoResultadoService;
use App\Modulos\Fechamento\Services\ResultadoHomologacaoService;
use App\Modulos\Fechamento\Services\RiscoAcademicoService;
use App\Modulos\Presenca\Services\FrequenciaOficialService;
use App\Modulos\RegrasAcademicas\Models\RegraAcademica;
use App\Modulos\RegrasAcademicas\Services\RegraAcademicaService;
use PHPUnit\Framework\TestCase;

/**
 * Aviso de risco durante o ano (decisão 21 do Item 2; plano aprovado em 11/12/2026, C1 a C3).
 *
 * Os números de frequência são os da conferência na tela e do parecer:
 * - Fábio (145, 2019): 430 faltas em 1.242 aulas = 65,4% (ESTADO.md, Bloco 1);
 * - Helena (121, 2025): 65,5% = 227 faltas (resultado_academico, SELECT) em 658 aulas;
 * - Juliana (121, 2025): 94,8% (parecer), aqui 34 faltas em 654 aulas.
 * Os limites esperados são os do plano: atenção abaixo de 80%, perigo abaixo de 75% (LDB),
 * perigo a partir de 3 matérias abaixo da média parcial.
 */
class RiscoAcademicoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Escopo do Item 2: o comportamento testado aqui é o do padrão Educa.
        \App\Core\PadraoEduca::definir(true);
    }

    protected function tearDown(): void
    {
        \App\Core\PadraoEduca::definir(null);
        parent::tearDown();
    }

    private function padrao(): array
    {
        return RiscoAcademicoService::limites([]);
    }

    public function testLimitesPadrao(): void
    {
        self::assertSame(['freq_atencao' => 80.0, 'freq_perigo' => 75.0, 'materias_perigo' => 3], $this->padrao());
    }

    public function testFabioEmPerigo(): void
    {
        $r = RiscoAcademicoService::classificar(['frequencia' => ['aulas' => 1242, 'faltas' => 430, 'restantes' => 0]], $this->padrao());
        self::assertSame('perigo', $r['nivel']);
        self::assertSame('frequencia', $r['motivos'][0]['tipo']);
        self::assertStringContainsString('65,4%', $r['motivos'][0]['texto']);
        self::assertStringContainsString('75%', $r['motivos'][0]['texto']);
    }

    public function testHelenaEmPerigo(): void
    {
        $r = RiscoAcademicoService::classificar(['frequencia' => ['aulas' => 658, 'faltas' => 227, 'restantes' => 0]], $this->padrao());
        self::assertSame('perigo', $r['nivel']);
        self::assertStringContainsString('65,5%', $r['motivos'][0]['texto']);
    }

    public function testJulianaSemAvisoDeFrequencia(): void
    {
        // Parecer da volta (11/12): o "sem aviso" da Juliana é só da frequência (94,8%).
        // Com 3 matérias abaixo da média ela fica em perigo por nota, e nenhum motivo é de frequência.
        $r = RiscoAcademicoService::classificar([
            'frequencia' => ['aulas' => 654, 'faltas' => 34, 'restantes' => 0],
            'medias' => ['Física' => 4.5, 'Biologia' => 5.0, 'Química' => 5.5, 'Arte' => 7.0],
            'nota_minima' => 6.0,
        ], $this->padrao());
        self::assertSame('perigo', $r['nivel']);
        self::assertSame(['nota'], array_values(array_unique(array_column($r['motivos'], 'tipo'))));
    }

    public function test78PorCentoEmAtencaoComAsFaltasQueCabem(): void
    {
        // 100 aulas dadas, 22 faltas, 100 aulas previstas até o fim: 200 × 25% = 50 faltas cabem; faltam 28.
        $r = RiscoAcademicoService::classificar(['frequencia' => ['aulas' => 100, 'faltas' => 22, 'restantes' => 100]], $this->padrao());
        self::assertSame('atencao', $r['nivel']);
        self::assertSame('Frequência geral 78%. Pode faltar a mais 28 aulas no ano até 75%.', $r['motivos'][0]['texto']);
    }

    public function testAbaixoDe75QueAindaChegaMostraQuantasAulasFaltam(): void
    {
        // 70%: com 20 aulas seguidas de presença, 30 faltas em 120 aulas = 75%.
        $r = RiscoAcademicoService::classificar(['frequencia' => ['aulas' => 100, 'faltas' => 30, 'restantes' => 100]], $this->padrao());
        self::assertSame('perigo', $r['nivel']);
        self::assertSame('Frequência geral 70%. Faltam 20 aulas com presença para chegar a 75%.', $r['motivos'][0]['texto']);
        self::assertSame(20, RiscoAcademicoService::aulasParaChegar(100, 30, 75));
    }

    public function testQuemNaoChegaNemComPresencaTotalEstaEmPerigo(): void
    {
        // 40 faltas em 100 aulas, 50 por vir: nem com presença em todas, 40 em 150 = 73,3%.
        $r = RiscoAcademicoService::classificar(['frequencia' => ['aulas' => 100, 'faltas' => 40, 'restantes' => 50]], $this->padrao());
        self::assertSame('perigo', $r['nivel']);
        self::assertSame('Frequência geral 60%. Não chega a 75% nem com presença nas 50 aulas previstas que faltam.', $r['motivos'][0]['texto']);
    }

    public function testNotasUmaMateriaAtencaoTresPerigo(): void
    {
        $uma = RiscoAcademicoService::classificar(['medias' => ['Física' => 4.8, 'Química' => 6.5], 'nota_minima' => 6.0], $this->padrao());
        self::assertSame('atencao', $uma['nivel']);
        self::assertSame('Média parcial 4,8 em Física (mínima 6,0)', $uma['motivos'][0]['texto']);

        $duas = RiscoAcademicoService::classificar(['medias' => ['Física' => 4.8, 'Química' => 5.0], 'nota_minima' => 6.0], $this->padrao());
        self::assertSame('atencao', $duas['nivel']);

        $tres = RiscoAcademicoService::classificar(['medias' => ['Física' => 4.8, 'Química' => 5.0, 'Arte' => 5.9], 'nota_minima' => 6.0], $this->padrao());
        self::assertSame('perigo', $tres['nivel']);
        self::assertCount(3, $tres['motivos']);
    }

    public function testFrequenciaPorMateriaSoQuandoARegraReprovaPorMateria(): void
    {
        $aluno = [
            'frequencia' => ['aulas' => 500, 'faltas' => 90, 'restantes' => 0],
            'por_materia' => ['Matemática' => ['aulas' => 100, 'faltas' => 30, 'restantes' => 0]],
        ];
        // C3: regra que reprova por falta na matéria → aviso próprio da matéria.
        $comRegra = RiscoAcademicoService::classificar($aluno + ['reprova_por_materia' => true], $this->padrao());
        self::assertSame('perigo', $comRegra['nivel']);
        self::assertSame('frequencia_materia', $comRegra['motivos'][0]['tipo']);
        self::assertStringContainsString('Frequência em Matemática 70%', $comRegra['motivos'][0]['texto']);
        // Sem essa regra, só a frequência geral (82%) conta: sem aviso.
        $semRegra = RiscoAcademicoService::classificar($aluno + ['reprova_por_materia' => false], $this->padrao());
        self::assertNull($semRegra['nivel']);
    }

    public function testMediaParcialUsaSoPeriodosEncerrados(): void
    {
        $regra = CalculoResultadoService::regraDoCadastro(['media_minima' => 6, 'periodos' => 3]);
        $comps = [['materia_nome' => 'Física', 'situacao' => 'cursando', 'medias_periodo' => [1 => 4.0, 2 => 8.0, 3 => 1.0]]];
        // C2: com o 1º e o 2º encerrados, a nota do 3º (em curso) não entra.
        self::assertSame(['Física' => 6.0], RiscoAcademicoService::mediasParciais($comps, [1, 2], $regra));
        self::assertSame(['Física' => 4.0], RiscoAcademicoService::mediasParciais($comps, [1], $regra));
        self::assertSame([], RiscoAcademicoService::mediasParciais($comps, [], $regra));
        // Pesos de período da regra (cenário b: outra organização, pesos 1 e 2).
        $pesos = CalculoResultadoService::regraDoCadastro(['media_minima' => 6, 'periodos' => 2, 'pesos_periodos' => [1, 2]]);
        self::assertSame(['Física' => 6.7], RiscoAcademicoService::mediasParciais($comps, [1, 2], $pesos));
    }

    public function testLimitesDaEscolaValem(): void
    {
        $regra = ['risco_freq_atencao' => 85, 'risco_materias_perigo' => 2];
        $l = RiscoAcademicoService::limites($regra);
        $r = RiscoAcademicoService::classificar(['frequencia' => ['aulas' => 100, 'faltas' => 18, 'restantes' => 0]], $l);
        self::assertSame('atencao', $r['nivel'], '82% fica em atenção com o limite de 85% da escola');
        $n = RiscoAcademicoService::classificar(['medias' => ['Física' => 4.8, 'Química' => 5.0], 'nota_minima' => 6.0], $l);
        self::assertSame('perigo', $n['nivel']);
    }

    public function testMudarLimitesExigeMotivo(): void
    {
        self::assertNull(RegraAcademicaService::validarLimitesDeRisco([], []));
        self::assertNull(RegraAcademicaService::validarLimitesDeRisco(['risco_freq_atencao' => 80.0], []), 'o padrão escrito não é mudança');
        $erro = RegraAcademicaService::validarLimitesDeRisco(['risco_freq_atencao' => 85.0], []);
        self::assertNotNull($erro);
        self::assertStringContainsString('motivo', $erro);
        self::assertNull(RegraAcademicaService::validarLimitesDeRisco(['risco_freq_atencao' => 85.0, 'risco_motivo' => 'Ensino médio integral'], []));
        self::assertNull(RegraAcademicaService::validarLimitesDeRisco(['risco_freq_atencao' => 85.0], ['risco_freq_atencao' => 85.0]), 'sem mudança, sem motivo novo');
        self::assertNotNull(RegraAcademicaService::validarLimitesDeRisco(['risco_freq_atencao' => 70.0, 'risco_motivo' => 'x'], []), 'atenção abaixo do perigo');
    }

    public function testLimitesMudadosFicamNaVersaoDaRegra(): void
    {
        $model = $this->getMockBuilder(RegraAcademica::class)->disableOriginalConstructor()->getMock();
        $model->method('findById')->willReturn(['id' => 7, 'versao' => 3, 'codigo' => 'R7']);
        $model->method('liberacaoDoConselhoPronta')->willReturn(true);
        $model->method('limitesDeRiscoProntos')->willReturn(true);
        $historico = [];
        $model->method('gravarHistorico')->willReturnCallback(function (int $id, int $versao, array $p, ?int $u, ?string $n) use (&$historico): void {
            $historico[] = [$id, $versao, $p, $u, $n];
        });
        $model->expects(self::once())->method('update');
        $svc = (new \ReflectionClass(RegraAcademicaService::class))->newInstanceWithoutConstructor();
        $prop = new \ReflectionProperty(RegraAcademicaService::class, 'model');
        $prop->setValue($svc, $model);

        $entrada = ['nome' => 'Regra 2026', 'media_minima' => '6', 'frequencia_minima' => '75', 'risco_freq_atencao' => '85'];
        $semMotivo = $svc->atualizar(7, $entrada, 1, 'Coordenação');
        if (($semMotivo['success'] ?? true) && $historico !== []) {
            self::fail('mudou os limites sem motivo');
        }
        self::assertStringContainsString('motivo', (string) ($semMotivo['error'] ?? ''));

        $ok = $svc->atualizar(7, $entrada + ['risco_motivo' => 'Ensino médio integral'], 1, 'Coordenação');
        self::assertTrue($ok['success'], (string) ($ok['error'] ?? ''));
        self::assertCount(1, $historico);
        [$id, $versao, $params, , $quem] = $historico[0];
        self::assertSame([7, 4, 'Coordenação'], [$id, $versao, $quem]);
        self::assertSame(85.0, $params['risco_freq_atencao']);
        self::assertSame('Ensino médio integral', $params['risco_motivo']);
    }

    public function testDaTurmaPeloCaminhoDoFechamento(): void
    {
        $linha = static function (int $id, string $nome, array $comps, string $status = 'aberto'): array {
            return [
                'aluno' => ['id' => $id, 'nome' => $nome],
                'status' => $status,
                '_homologado' => $status === 'homologado',
                'situacao' => 'cursando',
                'componentes' => $comps,
                'regra' => [
                    'media_minima' => 6.0,
                    'usar_frequencia' => 1,
                    'calculo' => CalculoResultadoService::regraDoCadastro(['media_minima' => 6, 'periodos' => 3]),
                    'risco' => [],
                ],
            ];
        };
        $fis = static fn (array $mf): array => ['materia_id' => 1, 'materia_nome' => 'Física', 'situacao' => 'cursando', 'medias_periodo' => $mf];
        $hom = $this->getMockBuilder(ResultadoHomologacaoService::class)->disableOriginalConstructor()->getMock();
        $hom->method('intervaloAnual')->willReturn(['inicio' => '2019-02-01', 'fim' => '2019-12-15', 'origem' => 'ano_letivo']);
        $hom->method('previewTurma')->willReturn([
            'turma' => ['id' => 145, 'nome' => '1ª Série A'],
            'linhas' => [
                $linha(6727, 'Fábio', [$fis([1 => 7.0, 2 => 7.0, 3 => 7.0])]),
                $linha(6781, 'Aluno 94%', [$fis([1 => 8.0, 2 => 8.0, 3 => 3.0])]),
                $linha(6790, 'Homologado', [$fis([1 => 1.0])], 'homologado'),
            ],
        ]);
        $freq = $this->getMockBuilder(FrequenciaOficialService::class)->disableOriginalConstructor()->getMock();
        $freq->method('oficialPorAlunoEComponente')->willReturn([
            6727 => [1 => ['aulas' => 1242, 'faltas' => 430, 'origem' => 'diario']],
            6781 => [1 => ['aulas' => 1242, 'faltas' => 75, 'origem' => 'diario']],
            6790 => [1 => ['aulas' => 100, 'faltas' => 90, 'origem' => 'diario']],
        ]);
        // Na data do 3º trimestre em curso: só o 1º e o 2º estão encerrados (C2).
        $svc = new RiscoAcademicoService($hom, $freq, static fn (): array => [1 => 40], static fn (): array => [1, 2], 3);
        $alunos = $svc->daTurma(145, 2019, '2019-10-01');

        self::assertSame([6727], array_column($alunos, 'aluno_id'), 'o 3,0 do trimestre em curso não dispara aviso; homologado fica de fora');
        self::assertSame('perigo', $alunos[0]['nivel']);
        self::assertStringContainsString('Não chega a 75% nem com presença nas 40 aulas', $alunos[0]['motivos'][0]['texto']);
        self::assertSame(['frequencia' => 'Frequência geral'], array_intersect_key(RiscoAcademicoService::MOTIVOS, ['frequencia' => 1]));
        self::assertNull(RiscoAcademicoService::filtrarMotivo($alunos[0], 'nota'), 'filtro por motivo');
        self::assertNotNull($svc->doAluno(6727, 145, 2019, '2019-10-01'));
        self::assertNull($svc->doAluno(6781, 145, 2019, '2019-10-01'));
    }

    /**
     * Defeito 3 (parecer da volta, 11/12): num ano encerrado, a data de referência é o último dia
     * do ano, que é o fim do último período. O período conta como encerrado no próprio dia.
     */
    public function testPeriodoEncerraNoProprioDia(): void
    {
        $fins2019 = [1 => '2019-05-10', 2 => '2019-08-30', 3 => '2019-12-15'];
        self::assertSame([1, 2, 3], RiscoAcademicoService::encerradosPelasDatas($fins2019, '2019-12-15'));
        self::assertSame([1, 2], RiscoAcademicoService::encerradosPelasDatas($fins2019, '2019-12-14'));
        self::assertSame([1], RiscoAcademicoService::encerradosPelasDatas($fins2019, '2019-08-29'));
        // Cenário (b): bimestral, período sem data de fim não conta.
        $bim = [1 => '2025-04-30', 2 => '2025-07-04', 3 => '', 4 => '2025-12-12'];
        self::assertSame([1, 2, 4], RiscoAcademicoService::encerradosPelasDatas($bim, '2025-12-12'));
    }

    /** Defeito 3: num ano encerrado a média parcial é a MA do fechamento (oráculo kamila-2019.csv, regra 18). */
    public function testAnoEncerradoMediaParcialIgualAMaDoOraculo(): void
    {
        $regra = CalculoResultadoService::regraDoCadastro(['media_minima' => 6, 'periodos' => 3, 'decimal_places' => 1]);
        $comps = [
            // MF de cada trimestre, do oráculo: Química 5,7 · 5,5 · 6,0 → MA 5,7; Inglês 5,5 · 5,5 · 6,0 → MA 5,7.
            ['materia_nome' => 'Química', 'situacao' => 'cursando', 'medias_periodo' => [1 => 5.7, 2 => 5.5, 3 => 6.0]],
            ['materia_nome' => 'Língua Inglesa', 'situacao' => 'cursando', 'medias_periodo' => [1 => 5.5, 2 => 5.5, 3 => 6.0]],
        ];
        $encerrados = RiscoAcademicoService::encerradosPelasDatas([1 => '2019-05-10', 2 => '2019-08-30', 3 => '2019-12-15'], '2019-12-15');
        self::assertSame(['Química' => 5.7, 'Língua Inglesa' => 5.7], RiscoAcademicoService::mediasParciais($comps, $encerrados, $regra));
    }

    /**
     * Defeito 4: a média parcial é arredondada como a regra manda antes de comparar, e o texto
     * mostra as casas da regra. Se mostra 6,0, não está abaixo de 6,0.
     */
    public function testArredondaPelaRegraAntesDeComparar(): void
    {
        // Regra de 1 casa, half_up, arredondando só a final: a MA bruta não é arredondada no cálculo.
        $umaCasa = CalculoResultadoService::regraDoCadastro(['media_minima' => 6, 'periodos' => 2, 'decimal_places' => 1, 'escopo_arredondamento' => 'so_final']);
        $quase = [['materia_nome' => 'História', 'situacao' => 'cursando', 'medias_periodo' => [1 => 5.92, 2 => 6.0]]];
        self::assertSame(['História' => 6.0], RiscoAcademicoService::mediasParciais($quase, [1, 2], $umaCasa), '5,96 vira 6,0');
        $semAviso = RiscoAcademicoService::classificar(['medias' => RiscoAcademicoService::mediasParciais($quase, [1, 2], $umaCasa), 'nota_minima' => 6.0, 'casas' => 1], $this->padrao());
        self::assertNull($semAviso['nivel']);

        $abaixo = [['materia_nome' => 'História', 'situacao' => 'cursando', 'medias_periodo' => [1 => 5.88, 2 => 6.0]]];
        $comAviso = RiscoAcademicoService::classificar(['medias' => RiscoAcademicoService::mediasParciais($abaixo, [1, 2], $umaCasa), 'nota_minima' => 6.0, 'casas' => 1], $this->padrao());
        self::assertSame('atencao', $comAviso['nivel']);
        self::assertSame('Média parcial 5,9 em História (mínima 6,0)', $comAviso['motivos'][0]['texto'], '5,94 vira 5,9');

        // Cenário (b): regra de 2 casas (como a de 2025). 5,96 está abaixo de 6,00 e o texto mostra 5,96.
        $duasCasas = CalculoResultadoService::regraDoCadastro(['media_minima' => 6, 'periodos' => 2, 'decimal_places' => 2]);
        $r = RiscoAcademicoService::classificar(['medias' => RiscoAcademicoService::mediasParciais($quase, [1, 2], $duasCasas), 'nota_minima' => 6.0, 'casas' => 2], $this->padrao());
        self::assertSame('Média parcial 5,96 em História (mínima 6,00)', $r['motivos'][0]['texto']);
    }

    /**
     * Decisão 29: o ano encerrado não aparece no aviso. A turma sai quando o último período
     * encerra (corte, decisão 24; até lá, o fim) ou quando o ano da turma é homologado.
     * Daniel em 2019 (145) e o salto de 2025 (41 + 39) somem. Cenário (b): bimestral.
     */
    public function testAnoEncerradoSaiDoAviso(): void
    {
        $hom = $this->getMockBuilder(ResultadoHomologacaoService::class)->disableOriginalConstructor()->getMock();
        $hom->method('intervaloAnual')->willReturn(['inicio' => '2019-02-01', 'fim' => '2019-12-15', 'origem' => 'ano_letivo']);
        $hom->expects(self::never())->method('previewTurma');
        $freq = $this->getMockBuilder(FrequenciaOficialService::class)->disableOriginalConstructor()->getMock();
        $encerrado = new RiscoAcademicoService($hom, $freq, static fn (): array => [], static fn (): array => [1, 2, 3], 3);
        self::assertTrue($encerrado->anoEncerrado(145, 2019, '2026-12-11'));
        self::assertSame([], $encerrado->daTurma(145, 2019, '2026-12-11'));
        self::assertNull($encerrado->doAluno(6779, 145, 2019, '2026-12-11'));

        $bim = new RiscoAcademicoService($hom, $freq, static fn (): array => [], static fn (): array => [1, 2, 3], 4);
        self::assertFalse($bim->anoEncerrado(121, 2025, '2025-10-01'), 'bimestral com o 4º em curso continua no aviso');
    }
}
