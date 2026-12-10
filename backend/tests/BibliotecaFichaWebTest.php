<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Modulos\Biblioteca\Services\BibliotecaFichaWeb;
use PHPUnit\Framework\TestCase;

/** Leitura do CDD e do Cutter na ficha catalográfica publicada na internet e nas edições do Open Library. */
final class BibliotecaFichaWebTest extends TestCase
{
    public function testLeCddECutterDaFichaNosResultados(): void
    {
        $resultados = [
            ['link' => 'https://editora.exemplo/livro', 'snippet' => 'N691d Nigro, Thiago Do mil ao milhão / Thiago Nigro. - Rio de Janeiro: HarperCollins, 2018. ISBN 978-85-9508-327-1 1. Finanças pessoais. I. Título. CDD-332.024'],
            ['link' => 'https://outra.exemplo', 'snippet' => 'Resenha do livro, sem ficha.'],
        ];
        $ficha = BibliotecaFichaWeb::extrair($resultados, 'Nigro, Thiago');
        $this->assertSame(['332.024', 'N691d', 'editora.exemplo'], [$ficha['cdd'], $ficha['cutter'], $ficha['fonte']]);
    }

    public function testFormatosDeCddECutterDeOutroAutor(): void
    {
        foreach ([
            'CDD 869.93' => '869.93', 'CDD: 869.3' => '869.3', 'CDD – 981.03' => '981.03',
            'CDD 23. ed. 370.1' => '370.1', 'CDD (22.ed.) 028.5' => '028.5', 'cdd 510' => '510',
        ] as $texto => $esperado) {
            $this->assertSame($esperado, BibliotecaFichaWeb::extrair([['link' => 'x', 'snippet' => 'Ficha. ' . $texto . '.']], '')['cdd'], $texto);
        }
        // Cutter só conta perto do sobrenome do autor e com a mesma inicial (evita códigos soltos).
        $this->assertSame('A848d', BibliotecaFichaWeb::extrair([['link' => 'x', 'snippet' => 'A848d Assis, Machado de. Dom Casmurro. CDD 869.3']], 'Assis, Machado de')['cutter']);
        $this->assertSame('', BibliotecaFichaWeb::extrair([['link' => 'x', 'snippet' => 'Modelo B737d de avião. CDD 629.13']], 'Assis, Machado de')['cutter']);
        // Sem CDD na ficha, nada de fonte.
        $this->assertSame(['', '', ''], array_values(BibliotecaFichaWeb::extrair([['link' => 'x', 'snippet' => 'Livro de 2018 com 224 páginas, ISBN 978']], 'Nigro, Thiago')));
    }

    public function testCddMaisFrequenteNasEdicoesDoOpenLibrary(): void
    {
        $docs = [['ddc' => ['869.3']], ['title' => 'sem ddc'], ['ddc' => ['869.3', 'B']], ['ddc' => ['869.93/5']], ['ddc' => ['lixo']]];
        $this->assertSame('869.3', BibliotecaFichaWeb::cddDasEdicoes($docs));
        $this->assertSame('', BibliotecaFichaWeb::cddDasEdicoes([['title' => 'x']]));
    }
}
