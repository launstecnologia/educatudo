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

    /** (a) Caso da lista da Machado de Assis: nome e código da cor no mesmo campo. */
    public function testCorComNomeECodigoJuntos(): void
    {
        $lido = BibliotecaClassificacaoLista::interpretar("869.93 ; Romance ; Rosa #d86ecc\n330 ; Economia ; Azul-petróleo  #084F6A", 'cdd');
        $this->assertSame([], $lido['erros']);
        $this->assertSame(['Rosa', '#D86ECC'], [$lido['itens'][0]['cor_nome'], $lido['itens'][0]['cor_hex']]);
        $this->assertSame(['Azul-petróleo', '#084F6A'], [$lido['itens'][1]['cor_nome'], $lido['itens'][1]['cor_hex']]);
    }

    /** (b) Esquema somente cor, e as formas antigas continuam valendo. */
    public function testCorComNomeECodigoNoEsquemaSomenteCorEFormasAntigas(): void
    {
        $lido = BibliotecaClassificacaoLista::interpretar("Poesia ; Amarelo #F8F040\nFábulas ; #F8F800\nOutros ; Azul", 'cor');
        $this->assertSame([], $lido['erros']);
        $this->assertSame(['Amarelo', '#F8F040'], [$lido['itens'][0]['cor_nome'], $lido['itens'][0]['cor_hex']]);
        $this->assertSame([null, '#F8F800'], [$lido['itens'][1]['cor_nome'], $lido['itens'][1]['cor_hex']]);
        $this->assertSame('Azul', $lido['itens'][2]['cor_nome']);
        $erro = BibliotecaClassificacaoLista::interpretar("Poesia ; Amarelo #F8F04", 'cor');
        $this->assertNotSame([], $erro['erros']);
    }
}
