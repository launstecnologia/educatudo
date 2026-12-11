<?php

namespace Tests;

use App\Modulos\Fechamento\Services\LeituraCicloAnual;
use App\Modulos\Fechamento\Services\RecuperacaoDoPeriodoService;
use App\Modulos\Fechamento\Services\ResultadoAcademicoService;
use App\Modulos\Fechamento\Services\ResultadoHomologacaoService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Defeito 6 (parecer da volta 3 do Item 2, decisões 23 e 27): no fechamento de um período,
 * "abaixo da média no período" e a coluna "Média" usam a MT, antes da recuperação; "Final" é a MF.
 * Esperado: oráculo kamila-2019.csv + regra-2019.json, tabela da seção 2 do parecer.
 */
class MediaDoPeriodoAntesDaRecTest extends TestCase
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

    /** Regra 18 (2019) como está no cadastro. */
    private const REGRA_2019 = [
        'id' => 18, 'media_minima' => 6.0, 'decimal_places' => 1, 'round_mode' => 'places',
        'escopo_arredondamento' => 'medias', 'recuperacao_tipo' => 'periodo',
        'recuperacao_composicao' => 'maior_nota', 'usar_frequencia' => 0,
    ];

    private const NO_PERIODO = 'Atingiu a média no período';
    private const APOS_REC = 'Atingiu a média após recuperação';
    private const ABAIXO = 'Abaixo da média no período';

    private function motor(): ResultadoAcademicoService
    {
        return (new ReflectionClass(ResultadoAcademicoService::class))->newInstanceWithoutConstructor();
    }

    /** Layout do boletim: AP · PT · TA · MT · REC · MF no período (MF marcada como depois da REC). */
    private function colunas(string $g, int $n): array
    {
        return [
            ['codigo' => "ap$n", 'layout_group' => "$g$n", 'layout_type' => 'nota', 'source_type' => 'provas_sistema'],
            ['codigo' => "mt$n", 'layout_group' => "$g$n", 'layout_type' => 'media', 'source_type' => 'calculado'],
            ['codigo' => "rec$n", 'layout_group' => "$g$n", 'layout_type' => 'rec', 'source_type' => 'provas_sistema'],
            ['codigo' => "mf$n", 'layout_group' => "$g$n", 'layout_type' => 'media', 'source_type' => 'calculado', 'media_pos_recuperacao' => 1],
        ];
    }

    /** @return array{media:?float,final:?float,rec:?float,situacao:string,nome:?string} */
    private function noPeriodo(array $colunas, array $notas, int $n, string $tipo, array $regra, bool $intermediario): array
    {
        $lido = LeituraCicloAnual::doPeriodo($notas, $colunas, $n);
        $avaliado = $this->motor()->avaliar([
            'media' => $lido['media'],
            'media_antes_rec' => $lido['recuperacao'] !== null ? $lido['media'] : null,
            'recuperacao' => $lido['recuperacao'],
            'tem_nota' => $lido['media'] !== null,
            'periodo_intermediario' => $intermediario,
        ], $regra);

        return [
            'media' => $this->motor()->arredondarPelaRegra($lido['media'], $regra),
            'final' => $avaliado['media_final'],
            'rec' => $lido['recuperacao'],
            'situacao' => (string) $avaliado['situacao'],
            'nome' => ResultadoHomologacaoService::rotuloDoResultado((string) $avaliado['situacao'], (string) $avaliado['rotulo'], $tipo, $n, $regra),
        ];
    }

    /** (a) Kamila, 145, 3º trimestre de 2019: os 16 pares da tabela do parecer. */
    public function testKamila145TerceiroTrimestreOsDezesseisPares(): void
    {
        // Lançado (oráculo): AP, PT, TA, REC do 3º trimestre.
        $lancado = [
            ['História', 5.50, 6.00, 6.00, 8.00],
            ['Matemática', 5.50, 4.50, 5.00, 6.50],
            ['Gramática', 7.00, 7.00, 4.50, null],
            ['Leitura e Literatura', 4.00, 6.50, 5.00, 5.50],
            ['Produção de Texto', 3.50, 6.00, 3.50, 5.50],
            ['Biologia', 5.50, 5.00, 5.50, 5.50],
            ['Física', 7.00, 5.00, 5.00, 7.50],
            ['Geografia', 5.50, 6.00, 6.50, 6.50],
            ['Química', 5.00, 6.00, 4.50, 6.00],
            ['Filosofia', 6.50, 5.00, 6.50, 7.50],
            ['Sociologia', 6.00, 6.50, 5.50, null],
            ['Língua Inglesa', 4.00, 5.00, 5.00, 6.00],
            ['Arte', 5.00, 4.50, 4.50, 6.00],
            ['Língua Espanhola', 5.00, 5.00, 6.00, 8.00],
            ['Educação Física', 4.00, 4.50, 4.50, 6.50],
            ['Projeto de Vida', 4.50, 5.00, 6.00, 8.00],
        ];
        // Esperado (parecer, seção 2): MT3 · MF3 · na lista · nome no período.
        $esperado = [
            'História' => [5.9, 8.0, true, self::APOS_REC],
            'Matemática' => [4.9, 6.5, true, self::APOS_REC],
            'Gramática' => [6.5, 6.5, false, self::NO_PERIODO],
            'Leitura e Literatura' => [5.5, 5.5, true, self::ABAIXO],
            'Produção de Texto' => [4.8, 5.5, true, self::ABAIXO],
            'Biologia' => [5.3, 5.5, true, self::ABAIXO],
            'Física' => [5.6, 7.5, true, self::APOS_REC],
            'Geografia' => [6.0, 6.5, false, self::NO_PERIODO],
            'Química' => [5.4, 6.0, true, self::APOS_REC],
            'Filosofia' => [5.8, 7.5, true, self::APOS_REC],
            'Sociologia' => [6.2, 6.2, false, self::NO_PERIODO],
            'Língua Inglesa' => [4.7, 6.0, true, self::APOS_REC],
            'Arte' => [4.7, 6.0, true, self::APOS_REC],
            'Língua Espanhola' => [5.2, 8.0, true, self::APOS_REC],
            'Educação Física' => [4.4, 6.5, true, self::APOS_REC],
            'Projeto de Vida' => [5.1, 8.0, true, self::APOS_REC],
        ];

        $linhaLista = ['aluno' => ['id' => 6770], 'situacao' => 'cursando', 'regra' => ['media_minima' => 6.0, 'calculo' => ['casas' => 1, 'arredondamento' => 'half_up']], 'componentes' => []];
        $obtido = [];
        foreach ($lancado as $i => [$materia, $ap, $pt, $ta, $rec]) {
            // O boletim guarda a MT com 2 casas, sem arredondar, e a MF = maior(MT; REC).
            $mt = round(($ap * 3 + $pt * 5 + $ta * 2) / 10, 2);
            $notas = ['ap3' => $ap, 'mt3' => $mt, 'mf3' => $rec !== null ? max($mt, $rec) : $mt];
            if ($rec !== null) {
                $notas['rec3'] = $rec;
            }
            $r = $this->noPeriodo($this->colunas('t', 3), $notas, 3, 'trimestre', self::REGRA_2019, false);
            $obtido[$materia] = [$r['media'], $r['final'], null, $r['nome']];
            $linhaLista['componentes'][] = ['materia_id' => $i + 1, 'materia_nome' => $materia, 'situacao' => 'cursando', 'mts_periodo' => [3 => $mt]];
        }
        $lista = RecuperacaoDoPeriodoService::mediasPelasLinhas([$linhaLista], 3);
        foreach ($lancado as $i => [$materia]) {
            $obtido[$materia][2] = $lista['6770|' . ($i + 1)]['abaixo'];
        }

        self::assertEquals($esperado, $obtido);
        self::assertCount(13, array_filter($lista, static fn (array $m): bool => $m['abaixo']), '13 matérias na lista');
    }

    /** (b) Bimestral, regra de mínima 7 com REC que substitui: uma recuperada e uma que segue abaixo. */
    public function testBimestralRecuperadaEAbaixoDepoisDaRec(): void
    {
        $regra = ['id' => 2, 'media_minima' => 7.0, 'decimal_places' => 1, 'round_mode' => 'places',
            'escopo_arredondamento' => 'medias', 'recuperacao_tipo' => 'periodo',
            'recuperacao_composicao' => 'substituir', 'usar_frequencia' => 0];
        $cols = $this->colunas('b', 2);

        $recuperada = $this->noPeriodo($cols, ['mt2' => 6.44, 'rec2' => 8.0, 'mf2' => 8.0], 2, 'bimestre', $regra, true);
        self::assertSame(6.4, $recuperada['media'], 'coluna Média = MT, não a MF 8,0');
        self::assertSame(self::APOS_REC, $recuperada['nome']);

        $abaixo = $this->noPeriodo($cols, ['mt2' => 5.0, 'rec2' => 6.0, 'mf2' => 6.0], 2, 'bimestre', $regra, true);
        self::assertSame(5.0, $abaixo['media']);
        self::assertSame(self::ABAIXO, $abaixo['nome']);

        $semRec = $this->noPeriodo($cols, ['mt2' => 6.95, 'mf2' => 6.95], 2, 'bimestre', $regra, true);
        self::assertSame(self::NO_PERIODO, $semRec['nome'], '6,95 arredonda para 7,0');
    }

    /**
     * Escopo do Item 2 (Matheus, 11/12/2026): escola sem o padrão Educa fica como era. A média do
     * período é a última calculada (MF), o motor compara sem arredondar e "aprovado" mantém o nome.
     */
    public function testEscolaAntigaPeriodoComoEra(): void
    {
        \App\Core\PadraoEduca::definir(false);
        $historia = ['ap3' => 5.5, 'mt3' => 5.9, 'rec3' => 8.0, 'mf3' => 8.0];
        self::assertSame(8.0, LeituraCicloAnual::doPeriodo($historia, $this->colunas('t', 3), 3)['media'], 'sem o padrão: a MF, como antes');

        $regra = ['id' => 2, 'media_minima' => 7.0, 'decimal_places' => 1, 'round_mode' => 'places',
            'escopo_arredondamento' => 'medias', 'recuperacao_tipo' => 'periodo',
            'recuperacao_composicao' => 'substituir', 'usar_frequencia' => 0];
        $semRec = $this->noPeriodo($this->colunas('b', 2), ['mt2' => 6.95, 'mf2' => 6.95], 2, 'bimestre', $regra, true);
        self::assertNotSame(self::NO_PERIODO, $semRec['nome'], 'sem o padrão: 6,95 não arredonda antes de comparar');

        self::assertSame('Aprovado', ResultadoHomologacaoService::rotuloDoResultado('aprovado', 'Aprovado', 'trimestre', 3));
        self::assertSame('Aprovado após recuperação', ResultadoHomologacaoService::rotuloDoResultado('aprovado_recuperacao', 'Aprovado após recuperação', 'trimestre', 3));
        self::assertSame('outros', ResultadoHomologacaoService::grupoDoResumo('segue_periodo', 'trimestre', 3));
        self::assertSame('reprovados', ResultadoHomologacaoService::grupoDoResumo('reprovado_frequencia', 'trimestre', 3));
        self::assertFalse(ResultadoHomologacaoService::temCartaoDeFrequenciaNoPeriodo('trimestre', 3));
    }
}
