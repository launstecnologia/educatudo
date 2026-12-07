<?php

require_once dirname(__DIR__) . '/app/Modulos/biblioteca/Services/BibliotecaSegmento.php';

use App\Modulos\Biblioteca\Services\BibliotecaSegmento;
use PHPUnit\Framework\TestCase;

class BibliotecaSegmentoTest extends TestCase
{
    public function testTerceiroAnoDoFundamentalI(): void
    {
        $this->assertSame('fund1', BibliotecaSegmento::deTipo('Fundamental I', '3º Ano'));
        $this->assertSame('fund2', BibliotecaSegmento::deTipo('Fundamental II', '8º Ano'));
        $this->assertSame('medio', BibliotecaSegmento::deTipo('Ensino Médio', '3º Ano'));
        $this->assertSame('infantil', BibliotecaSegmento::deTipo('Educação Infantil', 'Jardim'));
    }

    public function testFundamentalIiNaoCaiNoFundamentalI(): void
    {
        $this->assertSame('fund2', BibliotecaSegmento::deTipo('fundamental_ii', '6º Ano'));
        $this->assertSame('fund1', BibliotecaSegmento::deTipo('fundamental_i', '3º Ano'));
    }

    public function testSerieQuandoOTipoNaoSeparaOFundamental(): void
    {
        $this->assertSame('fund1', BibliotecaSegmento::deTipo('Fundamental', '3º ano'));
        $this->assertSame('fund2', BibliotecaSegmento::deTipo('', '8º ano'));
    }

    public function testBibliotecaAtendeOSegmentoDaTurma(): void
    {
        $this->assertTrue(BibliotecaSegmento::atende(['infantil', 'fund1'], 'fund1'));
        $this->assertFalse(BibliotecaSegmento::atende(['infantil', 'fund1'], 'fund2'));
        $this->assertTrue(BibliotecaSegmento::atende(['infantil', 'fund1', 'fund2', 'medio'], 'medio'));
        $this->assertTrue(BibliotecaSegmento::atende(['fund2', 'medio'], null));
    }
}
