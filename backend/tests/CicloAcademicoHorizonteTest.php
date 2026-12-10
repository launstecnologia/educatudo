<?php

use App\Modulos\Fechamento\Services\LeituraCicloAnual;
use App\Modulos\Fechamento\Services\ResultadoAcademicoService;
use PHPUnit\Framework\TestCase;

final class CicloAcademicoHorizonteTest extends TestCase
{
    public function testTransferenciaAssimetrica(): void
    {
        $resultado = LeituraCicloAnual::resumir([
            'b3_pm' => 8, 'b4_pm' => 8, 'media_3' => 8, 'media_7' => 8, 'media_4' => 8, 'media_8' => 8,
        ], $this->colunasAnuais(), [1 => 4, 2 => 6, 3 => 2]);
        self::assertEquals(6.5, $resultado['media']);
    }

    public function testAtaPreservaReprovacaoHomologada(): void
    {
        self::markTestSkipped('Ata fora do projeto (modelo do Colag).');
        $ata = new \App\Modulos\ModelosDocumentos\Services\AtaCompletaTurmaService();
        $metodo = new ReflectionMethod($ata, 'textoDaDisciplina');
        $linha = ['regra' => ['media_minima' => 6], 'componentes' => [['materia_id' => 9, 'media_final' => 4]]];
        self::assertSame('', $metodo->invoke($ata, $linha, ['chave' => 'id:9'], false));
        $linha['status'] = 'homologado';
        self::assertSame('4,0', $metodo->invoke($ata, $linha, ['chave' => 'id:9'], false));
    }

    public function testCienciasNaBaseDoHistorico(): void
    {
        $html = \App\Modulos\VidaEscolar\Services\GradeHistoricoOficial::html(['itens' => [[
            'ano_letivo' => '2026', 'serie_ano' => '6º Ano', 'componente' => 'Ciências', 'resultado_valor' => '8.0',
        ]]], '');
        self::assertStringContainsString('Ciências', $html);
        self::assertStringNotContainsString('Biologia', $html);
        self::assertMatchesRegularExpression('~>Ciências</td>.*?8,0~s', $html);
    }

    public function testSeteNoveOitoOitoDaMediaOito(): void
    {
        $lido = LeituraCicloAnual::resumir(
            [
                'b3_pm' => 8, 'b3_pb' => 8, 'b3_tr' => 8,
                'b4_pm' => 8, 'b4_pb' => 8, 'b4_tr' => 8,
                'media_3' => 8, 'media_7' => 8, 'media_4' => 8, 'media_8' => 8,
                'media_9' => 4,
            ],
            $this->colunasAnuais(),
            [1 => 7.0, 2 => 9.0]
        );

        $this->assertEqualsWithDelta(8.0, (float) $lido['media'], 0.001);
        $this->assertNull($lido['recuperacao']);
        $this->assertStringContainsString('externa', $lido['memoria']);
    }

    public function testZeroExplicitoNaoViraAusencia(): void
    {
        $lido = LeituraCicloAnual::resumir(
            [
                'b1_pm' => 0, 'b1_pb' => 0, 'b1_tr' => 0,
                'media_bim' => 0, 'media_5' => 0,
                'b2_pm' => 8, 'media_final' => 8, 'media_6' => 8,
            ],
            $this->colunasAnuais(),
            [1 => 7.0]
        );

        $this->assertEqualsWithDelta(4.0, (float) $lido['media'], 0.001);
    }

    public function testAusenciaTotalNaoViraZeroNaFormula(): void
    {
        $r = $this->formula('(b1_pm * 3 + b1_pb * 5 + b1_tr * 2) / 10', []);

        $this->assertFalse($r['ok']);
        $this->assertTrue($r['pendente'] ?? false);
    }

    public function testRecuperacaoAusenteMantemAMedia(): void
    {
        $r = $this->formula('max(media_bim, min(rec1, 6))', ['media_bim' => 7]);

        $this->assertTrue($r['ok']);
        $this->assertEqualsWithDelta(7.0, (float) $r['valor'], 0.001);
    }

    public function testLimitesDaMediaMinima(): void
    {
        $regra = [
            'media_minima' => 6,
            'recuperacao_tipo' => 'nenhuma',
            'usar_frequencia' => 0,
        ];
        $svc = (new ReflectionClass(ResultadoAcademicoService::class))->newInstanceWithoutConstructor();
        $casos = [
            [5.99, 'reprovado_rendimento'],
            [6.0, 'aprovado'],
            [6.01, 'aprovado'],
        ];
        foreach ($casos as [$nota, $situacao]) {
            $avaliado = $svc->avaliar([
                'media' => $nota,
                'tem_nota' => true,
                'frequencia_percentual' => null,
            ], $regra);
            $this->assertSame($situacao, $avaliado['situacao'], (string) $nota);
        }
    }

    public function testPeriodoNaoMisturaOsOutrosTrimestres(): void
    {
        $cols = [];
        foreach ([1 => 'mt1', 2 => 'mt2', 3 => 'mt3'] as $n => $codigo) {
            $cols[] = [
                'codigo' => $codigo,
                'source_type' => 'calculado',
                'layout_group' => 't' . $n,
                'layout_type' => 'media',
            ];
        }
        $lido = LeituraCicloAnual::doPeriodo([
            'mt1' => 7.3,
            'rec1' => 8.0,
            'mt2' => 6.0,
            'mt3' => 2.7,
        ], $cols, 1);

        $this->assertEqualsWithDelta(7.3, (float) $lido['media'], 0.001);
        $this->assertEqualsWithDelta(8.0, (float) $lido['recuperacao'], 0.001);
        $this->assertStringNotContainsString('2,7', $lido['memoria']);
    }

    public function testTrimestreAbaixoDepoisDaRecuperacaoSegue(): void
    {
        $svc = (new ReflectionClass(ResultadoAcademicoService::class))->newInstanceWithoutConstructor();
        $regra = [
            'media_minima' => 6,
            'recuperacao_tipo' => 'periodo',
            'recuperacao_composicao' => 'maior_nota',
            'usar_frequencia' => 0,
        ];
        $abaixo = $svc->avaliar([
            'media' => 4.0,
            'recuperacao' => 5.0,
            'tem_nota' => true,
            'periodo_intermediario' => true,
        ], $regra);
        $this->assertSame('segue_periodo', $abaixo['situacao']);

        $passou = $svc->avaliar([
            'media' => 4.0,
            'recuperacao' => 8.0,
            'tem_nota' => true,
            'periodo_intermediario' => true,
        ], $regra);
        $this->assertSame('aprovado_recuperacao', $passou['situacao']);
    }

    public function testMediaComUmaCasaDecideComoExibe(): void
    {
        $svc = (new ReflectionClass(ResultadoAcademicoService::class))->newInstanceWithoutConstructor();
        $avaliado = $svc->avaliar([
            'media' => 5.95,
            'tem_nota' => true,
        ], [
            'media_minima' => 6,
            'recuperacao_tipo' => 'nenhuma',
            'usar_frequencia' => 0,
            'round_mode' => 'places',
            'decimal_places' => 1,
            'escopo_arredondamento' => 'medias',
        ]);

        $this->assertSame('aprovado', $avaliado['situacao']);
        $this->assertEqualsWithDelta(6.0, (float) $avaliado['media_final'], 0.001);
    }

    public function testExameFinalNaoUsaRecuperacaoBimestral(): void
    {
        $lido = LeituraCicloAnual::resumir(
            [
                'b1_pm' => 5.9, 'media_bim' => 5.9, 'media_5' => 5.9, 'rec1' => 5,
                'b2_pm' => 5.9, 'media_final' => 5.9, 'media_6' => 5.9, 'rec2' => 5,
                'b3_pm' => 5.9, 'media_3' => 5.9, 'media_7' => 5.9, 'rec3' => 5,
                'b4_pm' => 5.9, 'media_4' => 5.9, 'media_8' => 5.9, 'rec4' => 5,
                'pf' => 6,
            ],
            $this->colunasAnuais(),
            []
        );

        $this->assertEqualsWithDelta(5.9, (float) $lido['media'], 0.001);
        $this->assertEqualsWithDelta(6.0, (float) $lido['recuperacao'], 0.001);
    }

    /**
     * @param array<string, float|int> $valores
     * @return array<string, mixed>
     */
    private function formula(string $expr, array $valores): array
    {
        $svc = (new ReflectionClass(ResultadoAcademicoService::class))->newInstanceWithoutConstructor();

        return $svc->avaliarFormula($expr, $valores);
    }

    /**
     * @return list<array<string, string>>
     */
    private function colunasAnuais(): array
    {
        $cols = [];
        foreach ([1 => ['media_bim', 'media_5'], 2 => ['media_final', 'media_6'], 3 => ['media_3', 'media_7'], 4 => ['media_4', 'media_8']] as $b => $codigos) {
            foreach ($codigos as $codigo) {
                $cols[] = [
                    'codigo' => $codigo,
                    'source_type' => 'calculado',
                    'layout_group' => 'b' . $b,
                    'layout_type' => 'media',
                ];
            }
        }
        $cols[] = [
            'codigo' => 'pf',
            'source_type' => 'provas_sistema',
            'layout_group' => 'final',
            'layout_type' => 'rec',
        ];

        return $cols;
    }
}
