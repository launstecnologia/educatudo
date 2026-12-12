<?php

namespace Tests;

use App\Modulos\EventosAvaliativos\Models\BoletimLayout;
use PHPUnit\Framework\TestCase;

/**
 * Item 2, volta 5, decisão 30 (item 3): sai a configuração "Status do período no boletim". O padrão
 * de 2027 (decisão 26) passa a ser o próprio boletim pronto: sem a peça "Situação" nos períodos e com
 * a situação final no Resultado. Boletins de 2026 e anteriores não mudam. O ano de virada é o da
 * chave boletim_status_periodo_sem_desde (migração de 2026_12_17: 2027), nunca um ano no código.
 *
 * Cenário (a): trimestral com recuperação no período, 2026 × 2027.
 * Cenário (b): bimestral sem recuperação, e escola sem o padrão Educa (fica como era).
 */
class BoletimProntoSemStatusTest extends TestCase
{
    private const TRI = [1 => '1º Trimestre', 2 => '2º Trimestre', 3 => '3º Trimestre'];
    private const BIM = [1 => '1º Bimestre', 2 => '2º Bimestre', 3 => '3º Bimestre', 4 => '4º Bimestre'];
    private const REC = ['no_periodo' => true, 'final' => true, 'pares' => []];

    /** @return list<string> */
    private static function codigos(array $linhas): array
    {
        $out = [];
        foreach ($linhas as $l) {
            foreach ($l['colunas'] as $c) {
                $out[] = $c;
            }
        }
        return $out;
    }

    public function testDoisMilEVinteESeteNasceSemSituacaoNosPeriodos(): void
    {
        $situacao = BoletimLayout::situacaoNosPeriodosDoPadrao(2027, '2027', true);
        self::assertFalse($situacao);
        $codigos = self::codigos(BoletimLayout::linhasDoPadrao(self::TRI, self::REC, $situacao));
        self::assertSame(['1_media', '1_faltas', '1_rec', '2_media', '2_faltas', '2_rec', '3_media', '3_faltas', '3_rec', 'final_media', 'final_rec', 'final_situacao'], $codigos);
    }

    public function testDoisMilEVinteESeisFicaComoEra(): void
    {
        $situacao = BoletimLayout::situacaoNosPeriodosDoPadrao(2026, '2027', true);
        self::assertTrue($situacao);
        self::assertContains('3_situacao', self::codigos(BoletimLayout::linhasDoPadrao(self::TRI, self::REC, $situacao)));
    }

    public function testBimestralSemRecuperacaoEEscolaSemPadrao(): void
    {
        $semRec = ['no_periodo' => false, 'final' => false, 'pares' => []];
        self::assertSame(['1_media', '1_faltas', '2_media', '2_faltas', '3_media', '3_faltas', '4_media', '4_faltas', 'final_media', 'final_situacao'],
            self::codigos(BoletimLayout::linhasDoPadrao(self::BIM, $semRec, BoletimLayout::situacaoNosPeriodosDoPadrao(2030, '2027', true))));
        self::assertTrue(BoletimLayout::situacaoNosPeriodosDoPadrao(2030, '2027', false), 'escola sem o padrão Educa: como era');
        self::assertTrue(BoletimLayout::situacaoNosPeriodosDoPadrao(2030, '', true), 'sem a chave da virada: como era');
    }

    /** A configuração separada saiu: não há mais serviço nem campo de "status do período". */
    public function testConfiguracaoSeparadaSaiu(): void
    {
        self::assertFalse(class_exists('App\\Modulos\\Boletins\\Services\\StatusPeriodoBoletim'));
        $raiz = dirname(__DIR__) . '/app/Modulos/';
        self::assertStringNotContainsString('status_periodo_boletim', (string) file_get_contents($raiz . 'boletins/Views/admin/boletim/index.php'));
        self::assertStringNotContainsString('status_periodo_boletim', (string) file_get_contents($raiz . 'boletins/Controllers/BoletimConfigController.php'));
    }
}
