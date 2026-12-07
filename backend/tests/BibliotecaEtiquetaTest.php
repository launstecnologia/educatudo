<?php

require_once dirname(__DIR__) . '/app/Modulos/biblioteca/Services/BibliotecaCodigo128.php';
require_once dirname(__DIR__) . '/app/Modulos/biblioteca/Services/BibliotecaEtiquetaFolha.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Modulos\Biblioteca\Services\BibliotecaCodigo128;
use App\Modulos\Biblioteca\Services\BibliotecaEtiquetaFolha;
use App\Modulos\Biblioteca\Services\BibliotecaEtiquetaPdf;
use PHPUnit\Framework\TestCase;

class BibliotecaEtiquetaTest extends TestCase
{
    public function testCodigo128ConjuntoB(): void
    {
        $this->assertSame('11010010000', BibliotecaCodigo128::padrao(104));
        $this->assertSame(13, strlen(BibliotecaCodigo128::padrao(106)));
        $this->assertSame(20, BibliotecaCodigo128::verificador('HI'));
        $this->assertStringStartsWith('11010010000', BibliotecaCodigo128::modulos('19522'));
        $this->assertStringEndsWith('1100011101011', BibliotecaCodigo128::modulos('19522'));
        $this->assertSame('', BibliotecaCodigo128::modulos('ação'));
    }

    public function testPosicao4DeixaAsTresPrimeirasEmBranco(): void
    {
        $paginas = BibliotecaEtiquetaFolha::paginas([10, 11], 4, 14);
        $this->assertNull($paginas[0][0]);
        $this->assertNull($paginas[0][1]);
        $this->assertNull($paginas[0][2]);
        $this->assertSame(10, $paginas[0][3]);
        $this->assertSame(11, $paginas[0][4]);
        $canto = BibliotecaEtiquetaFolha::canto(BibliotecaEtiquetaFolha::cc182(), 4);
        $this->assertEqualsWithDelta(3.95 + 101.6 + 4.8, $canto['x'], 0.01);
        $this->assertEqualsWithDelta(21.05 + 33.9, $canto['y'], 0.01);
    }

    public function testFrenteSemNomeNaoDeixaCabecalhoECorEntraNaLombada(): void
    {
        $item = BibliotecaEtiquetaFolha::conteudo([
            'titulo' => 'A pequena sereia e o reino das ilusões',
            'autor_entrada' => "O'Neill, Louise",
            'classificacao_codigo' => '',
            'cdd' => '028.5',
            'cutter' => 'O58p',
            'ano_publicacao' => '2019',
            'numero_exemplar' => 1,
            'classificacao_cor_nome' => 'Vermelho',
            'classificacao_cor_hex' => '#FF0000',
            'tombo' => '19522',
            'codigo_barras' => '',
        ], [
            'mostrar_nome_escola' => 0,
            'mostrar_nome_biblioteca' => 0,
            'mostrar_logo' => 0,
            'mostrar_faixa_cor' => 1,
            'imprimir_nome_cor' => 1,
            'nome_escola' => 'COLÉGIO SANTA MARIA',
            'nome_biblioteca' => 'Biblioteca Machado de Assis',
        ]);
        $this->assertSame([], $item['cabeca']);
        $this->assertSame(['028.5', 'O58p', '2019', 'EX:1', 'VERMELHO'], $item['lombada']);
        $this->assertSame('#FF0000', $item['faixa']);
        $this->assertFalse($item['logo']);
        $this->assertSame('19522', $item['barras']);
        $this->assertStringContainsString('…', BibliotecaEtiquetaFolha::cortar(str_repeat('a', 50), 10));
    }

    public function testPdfNasceComOCabecalhoDoArquivo(): void
    {
        $modelo = BibliotecaEtiquetaFolha::cc182();
        $paginas = BibliotecaEtiquetaFolha::paginas([7], 1, BibliotecaEtiquetaFolha::porFolha($modelo));
        $binario = BibliotecaEtiquetaPdf::binario($modelo, $paginas, [
            7 => BibliotecaEtiquetaFolha::conteudo([
                'titulo' => 'Dom Casmurro',
                'autor_entrada' => 'Assis, Machado de',
                'cdd' => '869.93',
                'cutter' => 'A848d',
                'ano_publicacao' => '1899',
                'numero_exemplar' => 2,
                'tombo' => '19523',
                'codigo_barras' => '19523',
                'classificacao_cor_hex' => '#D86ECC',
            ], [
                'mostrar_nome_escola' => 1,
                'mostrar_nome_biblioteca' => 1,
                'mostrar_logo' => 0,
                'mostrar_faixa_cor' => 1,
                'imprimir_nome_cor' => 0,
                'nome_escola' => 'COLÉGIO SANTA MARIA',
                'nome_biblioteca' => 'Biblioteca Machado de Assis',
                'largura_lombada_mm' => 30,
                'ajuste_x_mm' => 0,
                'ajuste_y_mm' => 0,
            ]),
        ], ['largura_lombada_mm' => 30, 'ajuste_x_mm' => 0, 'ajuste_y_mm' => 0], '', false);
        $this->assertStringStartsWith('%PDF', $binario);
    }
}
