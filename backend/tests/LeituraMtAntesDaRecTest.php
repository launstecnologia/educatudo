<?php

namespace Tests;

use App\Modulos\Fechamento\Services\CalculoResultadoService;
use App\Modulos\Fechamento\Services\LeituraCicloAnual;
use PHPUnit\Framework\TestCase;

/**
 * Parecer do Item 1, pontos 7 e 9a: no período, a média que vem depois da coluna de REC
 * é a média depois da recuperação (MF). O fechamento lia a MF como MT: aplicava a REC
 * sobre a MF (Geografia da Kamila 6,7 em vez de 6,5) e avisava "REC lançada para quem não
 * precisava" com a própria REC no lugar da MT.
 */
class LeituraMtAntesDaRecTest extends TestCase
{
    /** (a) Kamila 2019, layout trimestral AP · PT · TA · FAL · MT · REC · MF. */
    public function testKamilaGeografiaUsaAMtEArredondaAntesDeDecidirARec(): void
    {
        $colunas = $this->layoutTrimestral();
        $notas = [
            'mt1' => 5.70, 'rec1' => 7.5, 'mf1' => 7.5,
            'mt2' => 5.60, 'rec2' => 6.0, 'mf2' => 6.0,
            'mt3' => 5.95, 'rec3' => 6.5, 'mf3' => 6.5,
        ];
        $periodos = LeituraCicloAnual::periodosParaCalculo($notas, $colunas);
        $this->assertSame(['mt' => 5.95, 'rec' => 6.5], $periodos[3], 'MT do 3º trimestre, não a MF');

        $regra = $this->regra2019();
        $fechado = CalculoResultadoService::fecharMedias($regra, $periodos, null);
        $this->assertEqualsWithDelta(6.5, (float) $fechado['nf'], 0.001, 'oráculo: 6,50');
        $this->assertSame([1 => 7.5, 2 => 6.0, 3 => 6.0], $fechado['mf']);
    }

    /** (a) História da Kamila: REC2 7,5 sobre MT 5,85 não é "REC para quem não precisava". */
    public function testKamilaHistoriaSemAvisoFalso(): void
    {
        $notas = [
            'mt1' => 6.00, 'mf1' => 7.20,
            'mt2' => 5.85, 'rec2' => 7.5, 'mf2' => 7.5,
            'mt3' => 5.85, 'rec3' => 8.0, 'mf3' => 8.0,
        ];
        $fechado = CalculoResultadoService::fecharMedias(
            $this->regra2019(),
            LeituraCicloAnual::periodosParaCalculo($notas, $this->layoutTrimestral()),
            null
        );
        $this->assertEqualsWithDelta(7.2, (float) $fechado['nf'], 0.001, 'oráculo: 7,20');
        foreach ($fechado['avisos'] as $aviso) {
            $this->assertStringNotContainsString('para quem não precisava', $aviso);
        }
    }

    /** (b) Bimestral sem MF (MT · REC): continua igual; MF marcada no cadastro continua valendo. */
    public function testBimestralSemMfENaMarcaExplicita(): void
    {
        $colunas = [];
        foreach ([1, 2, 3, 4] as $n) {
            $colunas[] = ['codigo' => "m$n", 'layout_group' => "b$n", 'layout_type' => 'media'];
            $colunas[] = ['codigo' => "r$n", 'layout_group' => "b$n", 'layout_type' => 'rec'];
        }
        $periodos = LeituraCicloAnual::periodosParaCalculo(['m1' => 5.0, 'r1' => 7.0, 'm2' => 6.5, 'm3' => 4.0, 'r3' => 5.0, 'm4' => 7.0], $colunas);
        $this->assertSame([1 => ['mt' => 5.0, 'rec' => 7.0], 2 => ['mt' => 6.5, 'rec' => null], 3 => ['mt' => 4.0, 'rec' => 5.0], 4 => ['mt' => 7.0, 'rec' => null]], $periodos);

        $marcada = [
            ['codigo' => 'mf1', 'layout_group' => 'b1', 'layout_type' => 'media', 'media_pos_recuperacao' => true],
            ['codigo' => 'r1', 'layout_group' => 'b1', 'layout_type' => 'rec'],
            ['codigo' => 'm1', 'layout_group' => 'b1', 'layout_type' => 'media', 'media_pos_recuperacao' => false],
        ];
        $this->assertSame([1 => ['mt' => 5.0, 'rec' => 7.0]], LeituraCicloAnual::periodosParaCalculo(['mf1' => 7.0, 'r1' => 7.0, 'm1' => 5.0], $marcada));
    }

    /** @return list<array<string,mixed>> */
    private function layoutTrimestral(): array
    {
        $colunas = [];
        foreach ([1, 2, 3] as $n) {
            foreach (['ap', 'pt', 'ta'] as $inst) {
                $colunas[] = ['codigo' => $inst . $n, 'layout_group' => "t$n", 'layout_type' => 'nota'];
            }
            $colunas[] = ['codigo' => "fal$n", 'layout_group' => "t$n", 'layout_type' => 'faltas'];
            $colunas[] = ['codigo' => "mt$n", 'layout_group' => "t$n", 'layout_type' => 'media', 'source_type' => 'calculado'];
            $colunas[] = ['codigo' => "rec$n", 'layout_group' => "t$n", 'layout_type' => 'rec'];
            $colunas[] = ['codigo' => "mf$n", 'layout_group' => "t$n", 'layout_type' => 'media', 'source_type' => 'calculado', 'expressao' => "max(mt$n, r$n)"];
        }
        $colunas[] = ['codigo' => 'ma', 'layout_group' => 'final', 'layout_type' => 'media'];

        return $colunas;
    }

    /** @return array<string,mixed> */
    private function regra2019(): array
    {
        $dir = Oraculo::dir();
        if ($dir === null || !is_file($dir . '/regra-2019.json')) {
            $this->markTestSkipped('oráculo não encontrado');
        }

        return json_decode((string) file_get_contents($dir . '/regra-2019.json'), true);
    }
}
