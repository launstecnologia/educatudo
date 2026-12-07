<?php

require_once dirname(__DIR__) . '/app/Modulos/biblioteca/Services/BibliotecaClassificacaoLista.php';

use App\Modulos\Biblioteca\Services\BibliotecaClassificacaoLista;
use PHPUnit\Framework\TestCase;

class BibliotecaClassificacaoListaTest extends TestCase
{
    public function testTresFormatosDoSantaMaria(): void
    {
        $machado = BibliotecaClassificacaoLista::interpretar("869.93 ; Romance/Conto/Crônica ; rosa\n", 'cdd_cor');
        $this->assertSame([], $machado['erros']);
        $this->assertSame('869.93', $machado['itens'][0]['codigo']);
        $this->assertSame('Romance/Conto/Crônica', $machado['itens'][0]['descricao']);
        $this->assertSame('rosa', $machado['itens'][0]['cor_nome']);
        $this->assertSame('#E85A9B', $machado['itens'][0]['cor_hex']);

        $clarice = BibliotecaClassificacaoLista::interpretar("Literatura infantil ; Azul escuro\n; Poesia ; rosa", 'cor');
        $this->assertSame([], $clarice['erros']);
        $this->assertNull($clarice['itens'][0]['codigo']);
        $this->assertSame('Literatura infantil', $clarice['itens'][0]['descricao']);
        $this->assertSame('#1E3A8A', $clarice['itens'][0]['cor_hex']);
        $this->assertNull($clarice['itens'][1]['codigo']);
        $this->assertSame('Poesia', $clarice['itens'][1]['descricao']);

        $ariano = BibliotecaClassificacaoLista::interpretar('910 ; Geografia', 'cdd');
        $this->assertSame([], $ariano['erros']);
        $this->assertSame('910', $ariano['itens'][0]['codigo']);
        $this->assertNull($ariano['itens'][0]['cor_hex']);
        $this->assertSame('910 · Geografia', BibliotecaClassificacaoLista::rotulo($ariano['itens'][0]));
    }

    public function testCodigoLivreEHexInformado(): void
    {
        $lido = BibliotecaClassificacaoLista::interpretar('JUV 1 ; Infantojuvenil ; #00aa00', 'cdd_cor');
        $this->assertSame([], $lido['erros']);
        $this->assertSame('JUV 1', $lido['itens'][0]['codigo']);
        $this->assertNull($lido['itens'][0]['cor_nome']);
        $this->assertSame('#00AA00', $lido['itens'][0]['cor_hex']);
    }

    public function testLinhaInvalidaNaoEntraNaLista(): void
    {
        $lido = BibliotecaClassificacaoLista::interpretar("869.93 ; Romance ; rosa\nso um campo", 'cdd');
        $this->assertCount(1, $lido['itens']);
        $this->assertCount(1, $lido['erros']);
        $this->assertStringContainsString('Linha 2', $lido['erros'][0]);
    }

    public function testEsquemaCorIgnoraCodigo(): void
    {
        $montado = BibliotecaClassificacaoLista::montar('cor', '028.5', 'Literatura infantil', 'Azul escuro', '');
        $this->assertTrue($montado['ok']);
        $this->assertNull($montado['item']['codigo']);
    }

    public function testInativaSomeDoCadastroMasPermaneceNaObraQueJaUsa(): void
    {
        $inativa = ['id' => 7, 'ativo' => 0];
        $this->assertFalse(BibliotecaClassificacaoLista::visivelNoCadastro($inativa, null));
        $this->assertFalse(BibliotecaClassificacaoLista::visivelNoCadastro($inativa, 8));
        $this->assertTrue(BibliotecaClassificacaoLista::visivelNoCadastro($inativa, 7));
        $this->assertTrue(BibliotecaClassificacaoLista::visivelNoCadastro(['id' => 7, 'ativo' => 1], null));
    }
}
