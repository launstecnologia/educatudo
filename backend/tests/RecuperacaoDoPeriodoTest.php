<?php

namespace Tests;

use App\Modulos\Fechamento\Services\RecuperacaoDoPeriodoService;
use PHPUnit\Framework\TestCase;

/**
 * Decisão 27 (Item 2, parecer da volta 2): a lista da recuperação do período vem da média do
 * período da Regra de Aprovação, antes da recuperação (abaixoDaMediaNoPeriodo).
 * Esperado: oráculo kamila-2019.csv com regra-2019.json (MT3 Leitura 5,50, Produção 4,80,
 * Biologia 5,30, Gramática 6,50; mínima 6,0; 1 casa, half_up).
 */
class RecuperacaoDoPeriodoTest extends TestCase
{
    private const CALC_2019 = ['casas' => 1, 'arredondamento' => 'half_up'];

    /** @param array<int,array<int,float>> $mts matéria => [período => MT sem arredondar] */
    private function linha(int $alunoId, array $mts, float $minima, array $calc, array $aluno = []): array
    {
        $componentes = [];
        foreach ($mts as $materiaId => $porPeriodo) {
            $componentes[] = ['materia_id' => $materiaId, 'materia_nome' => 'M' . $materiaId, 'situacao' => 'cursando', 'mts_periodo' => $porPeriodo];
        }

        return [
            'aluno' => ['id' => $alunoId, 'nome' => 'Aluno ' . $alunoId] + $aluno,
            'situacao' => 'cursando',
            'regra' => ['media_minima' => $minima, 'calculo' => $calc],
            'componentes' => $componentes,
        ];
    }

    /** (a) Kamila, 145, 3º trimestre de 2019: LTR, PTX e BIO na lista; Gramática fora. */
    public function testKamila145TerceiroTrimestre(): void
    {
        // MT3 pela composição (AP×3 + PT×5 + TA×2) ÷ 10, sem arredondar: a regra arredonda.
        $kamila = $this->linha(6770, [
            151 => [3 => (4.0 * 3 + 6.5 * 5 + 5.0 * 2) / 10],   // Leitura e Literatura 5,45 → 5,5
            152 => [3 => (3.5 * 3 + 6.0 * 5 + 3.5 * 2) / 10],   // Produção de Texto 4,75 → 4,8
            160 => [3 => (5.5 * 3 + 5.0 * 5 + 5.5 * 2) / 10],   // Biologia 5,25 → 5,3
            149 => [3 => (7.0 * 3 + 7.0 * 5 + 4.5 * 2) / 10],   // Gramática 6,5
        ], 6.0, self::CALC_2019);
        $medias = RecuperacaoDoPeriodoService::mediasPelasLinhas([$kamila], 3);
        $abaixo = array_filter($medias, static fn (array $m): bool => $m['abaixo']);
        self::assertSame(['6770|151', '6770|152', '6770|160'], array_keys($abaixo));
        self::assertSame(5.5, $medias['6770|151']['media']);
        self::assertSame(4.8, $medias['6770|152']['media']);
        self::assertSame(5.3, $medias['6770|160']['media']);
        self::assertSame(6.5, $medias['6770|149']['media']);
        self::assertFalse($medias['6770|149']['abaixo']);
    }

    /** (b) Bimestral, outra regra (mínima 7, 1 casa): o arredondamento da regra decide; quem saiu não entra. */
    public function testBimestralPeloArredondamentoDaRegra(): void
    {
        $calc = ['casas' => 1, 'arredondamento' => 'half_up'];
        $linhas = [
            $this->linha(10, [5 => [2 => 6.95]], 7.0, $calc),
            $this->linha(11, [5 => [2 => 6.94]], 7.0, $calc),
            $this->linha(12, [5 => [2 => 3.0]], 7.0, $calc, ['transferido' => 1]),
            $this->linha(13, [5 => [1 => 3.0]], 7.0, $calc),
        ];
        $medias = RecuperacaoDoPeriodoService::mediasPelasLinhas($linhas, 2);
        self::assertFalse($medias['10|5']['abaixo'], '6,95 vira 7,0');
        self::assertTrue($medias['11|5']['abaixo'], '6,94 vira 6,9');
        self::assertArrayNotHasKey('12|5', $medias, 'transferido não entra');
        self::assertArrayNotHasKey('13|5', $medias, 'sem média no 2º bimestre');
    }

    /**
     * Regra 1: quem tem nota de recuperação não sai sozinho (marca "acima da média após correção");
     * quem foi posto à mão fica; quem a coordenação tirou não volta; automático sem nota sai.
     */
    public function testNinguemSaiSozinhoDepoisDaNotaDeRecuperacao(): void
    {
        $auto = RecuperacaoDoPeriodoService::PREFIXO_AUTOMATICO . 'média do período 5,5 abaixo da mínima 6,0';
        $atuais = ['1|9' => $auto, '2|9' => $auto, '3|9' => 'Posto pela coordenação: pediu para subir a nota'];
        $abaixo = ['4|9' => ['media' => 5.0, 'minima' => 6.0, 'casas' => 1], '5|9' => ['media' => 4.0, 'minima' => 6.0, 'casas' => 1]];
        $r = RecuperacaoDoPeriodoService::sincronizar($abaixo, $atuais, ['1|9' => true], ['5|9' => true]);

        self::assertSame(RecuperacaoDoPeriodoService::MARCA_ACIMA, $r['lista']['1|9']['marca'], 'média subiu depois da nota: fica, marcado');
        self::assertArrayNotHasKey('2|9', $r['lista'], 'automático sem nota e acima da média sai');
        self::assertArrayHasKey('3|9', $r['lista'], 'posto à mão fica');
        self::assertSame('Automático: média do período 5,0 abaixo da mínima 6,0', $r['lista']['4|9']['motivo']);
        self::assertArrayNotHasKey('5|9', $r['lista'], 'tirado pela coordenação não volta');
        self::assertSame(['4|9'], $r['entraram']);
        self::assertSame(['2|9'], $r['sairam']);
    }

    /** Regra 2: pôr ou tirar à mão pede motivo. */
    public function testMudancaAMaoPedeMotivo(): void
    {
        self::assertNotNull(RecuperacaoDoPeriodoService::validarMudancaManual(['1|9'], ['1|9', '2|9'], ''));
        self::assertNotNull(RecuperacaoDoPeriodoService::validarMudancaManual(['1|9'], [], '  '));
        self::assertNull(RecuperacaoDoPeriodoService::validarMudancaManual(['1|9'], ['1|9'], ''), 'sem mudança, sem motivo');
        self::assertNull(RecuperacaoDoPeriodoService::validarMudancaManual(['1|9'], [], 'transferido de turma'));
    }
}
