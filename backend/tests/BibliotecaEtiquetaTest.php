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

    /**
     * Mede as caixas que o Dompdf calcula: tudo da frente cabe na etiqueta, a frente começa
     * na dobra da lombada e título/autor/cabeçalho ficam em uma linha (com e sem logo).
     */
    public function testLayoutCabeDentroDaEtiquetaComESemLogo(): void
    {
        $logo = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
        foreach ([[30.0, $logo, 1], [24.0, '', 0]] as [$lombada, $marca, $mostrarLogo]) {
            $modelo = BibliotecaEtiquetaFolha::cc182();
            $config = [
                'mostrar_nome_escola' => 1, 'mostrar_nome_biblioteca' => 1, 'mostrar_logo' => $mostrarLogo,
                'mostrar_faixa_cor' => 1, 'imprimir_nome_cor' => 0, 'largura_lombada_mm' => $lombada,
                'nome_escola' => 'COLÉGIO SANTA MARIA', 'nome_biblioteca' => 'Biblioteca Machado de Assis',
            ];
            $item = BibliotecaEtiquetaFolha::conteudo([
                'titulo' => 'A pequena sereia e o reino das ilusões', 'autor_entrada' => "O'Neill, Louise",
                'cdd' => '028.5', 'cutter' => 'O58p', 'ano_publicacao' => '2019', 'numero_exemplar' => 1,
                'tombo' => '19522', 'codigo_barras' => '19522', 'classificacao_cor_hex' => '#E53935',
            ], $config);
            $pdf = new \Dompdf\Dompdf((new \Dompdf\Options())->set('defaultFont', 'DejaVu Sans'));
            $pdf->loadHtml(BibliotecaEtiquetaPdf::html($modelo, [[1]], [1 => $item], $config, $marca, false), 'UTF-8');
            $pt = 72 / 25.4;
            $pdf->setPaper([0, 0, (float) $modelo['papel_largura_mm'] * $pt, (float) $modelo['papel_altura_mm'] * $pt]);
            $caixas = [];
            $pdf->setCallbacks([['event' => 'end_frame', 'f' => function ($frame) use (&$caixas): void {
                $node = $frame->get_node();
                $classe = $node instanceof \DOMElement ? $node->getAttribute('class') : '';
                if ($classe !== '' && !isset($caixas[$classe])) {
                    $caixas[$classe] = $frame->get_border_box();
                }
            }]]);
            $pdf->render();
            $et = $caixas['et'];
            $esperadas = ['cabeca', 'titulo', 'autor', 'barras', 'tombo'];
            if ($marca !== '') {
                $esperadas[] = 'logo';
            }
            foreach ($esperadas as $classe) {
                $this->assertArrayHasKey($classe, $caixas, $classe);
                $c = $caixas[$classe];
                $this->assertGreaterThanOrEqual($et['x'] + $lombada * $pt - 0.5, $c['x'], "$classe começa antes da dobra (lombada $lombada mm)");
                $this->assertLessThanOrEqual($et['x'] + $et['w'] + 0.5, $c['x'] + $c['w'], "$classe passa da direita");
                $this->assertGreaterThanOrEqual($et['y'] - 0.5, $c['y'], "$classe passa do topo");
                $this->assertLessThanOrEqual($et['y'] + $et['h'] + 0.5, $c['y'] + $c['h'], "$classe passa de baixo");
            }
            // Altura de linha do CSS (mm): duas linhas passariam de 1,5 vez esse valor.
            foreach (['cabeca' => 3.2, 'titulo' => 4.0, 'autor' => 3.8] as $classe => $linha) {
                $this->assertLessThan($linha * 1.5 * $pt, $caixas[$classe]['h'], "$classe quebrou em mais de uma linha");
            }
            $this->assertGreaterThanOrEqual($et['x'] + $lombada * $pt, $caixas['frente']['x'], 'A frente começa depois da dobra.');
            $this->assertLessThanOrEqual($et['x'] + ($lombada + 3) * $pt, $caixas['frente']['x'], 'A frente começa logo depois da dobra.');
            if ($marca !== '') {
                $this->assertLessThanOrEqual($caixas['logo']['x'], $caixas['barras']['x'] + $caixas['barras']['w'], 'Código de barras invade o logo.');
            }
        }
    }

    public function testTextoLongoCortaComReticenciasPelaLargura(): void
    {
        $curto = 'A pequena sereia e o reino das ilusões';
        $this->assertSame($curto, BibliotecaEtiquetaPdf::caber($curto, 69.1, 8.3, true));
        $longo = 'Matemática: contexto e aplicações — volume único para o ensino médio';
        $cortado = BibliotecaEtiquetaPdf::caber($longo, 69.1, 8.3, true);
        $this->assertStringEndsWith('…', $cortado);
        $this->assertStringStartsWith('Matemática: contexto e aplicações', $cortado);
        $this->assertLessThan(mb_strlen($longo), mb_strlen($cortado));
        // Fonte normal cabe mais letras que negrito na mesma largura.
        $this->assertGreaterThan(mb_strlen($cortado), mb_strlen(BibliotecaEtiquetaPdf::caber($longo, 69.1, 8.3, false)));
        $this->assertSame('', BibliotecaEtiquetaPdf::caber($longo, 0, 8.3, true));
    }
}
