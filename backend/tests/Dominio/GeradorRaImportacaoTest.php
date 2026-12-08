<?php

use App\Dominio\Escola\Services\GeradorRaImportacao;
use PHPUnit\Framework\TestCase;

/**
 * ITEM 2 — RA automático na importação (formato IMP{YY}{NNN}).
 */
final class GeradorRaImportacaoTest extends TestCase
{
    /** @param list<string> $ras */
    private function proximo(int $anoLetivo, array $ras): string
    {
        $seq = GeradorRaImportacao::proximoSequencialAPartirDeRas($ras, $anoLetivo);
        return GeradorRaImportacao::formatarRa($anoLetivo, $seq);
    }

    public function testProximoRaIgnoraFormatoInvalidoEUsaMaxLimpo(): void
    {
        $ras = ['IMP19002', 'IMP19021', 'IMP190021'];
        $this->assertSame('IMP19022', $this->proximo(2019, $ras));
    }

    public function testDuasGeracoesSeguidasIncrementamSequencial(): void
    {
        $ras = ['IMP19002', 'IMP19021', 'IMP190021'];
        $primeiro = $this->proximo(2019, $ras);
        $this->assertSame('IMP19022', $primeiro);

        $ras[] = $primeiro;
        $segundo = $this->proximo(2019, $ras);
        $this->assertSame('IMP19023', $segundo);
    }

    public function testListaVaziaComecaEm001(): void
    {
        $this->assertSame('IMP26001', $this->proximo(2026, []));
    }

    public function testAnoDiferenteNaoMisturaSequenciais(): void
    {
        $this->assertSame('IMP20001', $this->proximo(2020, ['IMP19099']));
    }
}