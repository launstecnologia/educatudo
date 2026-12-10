<?php

namespace Tests;

use App\Modulos\Fechamento\Services\CalculoResultadoService;
use App\Modulos\Fechamento\Services\ResultadoHomologacaoService;
use PHPUnit\Framework\TestCase;

/**
 * Item 0-C (tela da 145, 10/12/2026): a regra cadastrada guarda o tipo do período
 * ("trimestre"), não a quantidade. Sem a quantidade, o cálculo supunha 4 períodos e a
 * matéria-mãe com as 3 notas trimestrais da origem ficava "Não avaliado".
 */
class PeriodosDaRegraTest extends TestCase
{
    /** @return iterable<string,array{0:string,1:int}> */
    public static function tipos(): iterable
    {
        yield 'trimestre' => ['trimestre', 3];
        yield 'bimestre' => ['bimestre', 4];
        yield 'semestre' => ['semestre', 2];
    }

    /** @dataProvider tipos */
    public function testQuantidadeDePeriodosVemDoTipoDaRegra(string $tipo, int $esperado): void
    {
        $regra = CalculoResultadoService::regraDoCadastro(['media_minima' => 6, 'periodo_tipo' => $tipo]);
        self::assertSame($esperado, $regra['periodos']);
    }

    public function testQuantidadeGravadaContinuaValendo(): void
    {
        $regra = CalculoResultadoService::regraDoCadastro(['media_minima' => 6, 'periodo_tipo' => 'bimestre', 'periodos' => 3]);
        self::assertSame(3, $regra['periodos']);
    }

    /** (a) 6781 na 145: LP 7,0 nos três trimestres da origem → 7,0 Aprovado (oráculo mae-6781-2019). */
    public function testMaeTrimestralComOrigemCompletaFechaOAno(): void
    {
        $regra = CalculoResultadoService::regraDoCadastro(['media_minima' => 6, 'periodo_tipo' => 'trimestre', 'decimal_places' => 1, 'round_mode' => 'none']);
        $mae = ['nome' => 'Língua Portuguesa', 'modo' => 'media', 'partes' => [21, 22, 23], 'origem' => [1 => 7.0, 2 => 7.0, 3 => 7.0]];
        $linha = ResultadoHomologacaoService::componenteDaMae(20, $mae, [[], [], []], $regra, 0, null);
        self::assertEqualsWithDelta(7.0, $linha['media_final'], 0.001);
        self::assertSame('aprovado', $linha['situacao']);
    }

    /** (b) Bimestral (Escola Modelo é trimestral; aqui, 4 bimestres): só 3 bimestres → o ano não fecha. */
    public function testMaeBimestralComTresBimestresNaoFecha(): void
    {
        $regra = CalculoResultadoService::regraDoCadastro(['media_minima' => 6, 'periodo_tipo' => 'bimestre']);
        $mae = ['nome' => 'Língua Portuguesa', 'modo' => 'media', 'partes' => [21], 'origem' => [1 => 7.0, 2 => 7.0, 3 => 7.0]];
        $linha = ResultadoHomologacaoService::componenteDaMae(20, $mae, [[]], $regra, 0, null);
        self::assertNull($linha['media_final']);
        self::assertSame('nao_avaliado', $linha['situacao']);
    }
}
