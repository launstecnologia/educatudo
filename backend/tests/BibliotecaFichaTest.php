<?php

require_once dirname(__DIR__) . '/app/Modulos/biblioteca/Services/BibliotecaAutorEntrada.php';
require_once dirname(__DIR__) . '/app/Modulos/biblioteca/Services/BibliotecaCutter.php';
require_once dirname(__DIR__) . '/app/Modulos/biblioteca/Services/BibliotecaCddLocal.php';

use App\Modulos\Biblioteca\Services\BibliotecaAutorEntrada;
use App\Modulos\Biblioteca\Services\BibliotecaCddLocal;
use App\Modulos\Biblioteca\Services\BibliotecaCutter;
use PHPUnit\Framework\TestCase;

class BibliotecaFichaTest extends TestCase
{
    public function testEntradaDeAutor(): void
    {
        $this->assertSame('Assis, Joaquim Maria Machado de', BibliotecaAutorEntrada::deNome('Joaquim Maria Machado de Assis'));
        $this->assertSame('Leite Filho, José', BibliotecaAutorEntrada::deNome('José Leite Filho'));
        $this->assertSame("O'Neill, Louise", BibliotecaAutorEntrada::deNome("O'Neill, Louise"));
        $this->assertSame("O'Neill, Louise", BibliotecaAutorEntrada::deNome("Louise O'Neill"));
        $this->assertSame('King Jr., Martin Luther', BibliotecaAutorEntrada::deNome('Martin Luther King Jr.'));
    }

    public function testCutterDosExemplos(): void
    {
        $tabela = ['onei' => '58', 'assi' => '848', 's' => '700'];
        $this->assertSame('O58p', BibliotecaCutter::calcular("O'Neill, Louise", 'A pequena sereia e o reino das ilusões', $tabela));
        $this->assertSame('A848d', BibliotecaCutter::calcular('Assis, Machado de', 'Dom Casmurro', $tabela));
        $this->assertSame('S700d', BibliotecaCutter::calcular('Silva, Ana', 'Dom Casmurro', $tabela));
        $this->assertNull(BibliotecaCutter::calcular('Queirós, Eça de', 'Os Maias', $tabela));
    }

    public function testCutterIgnoraArtigoEAcento(): void
    {
        $this->assertSame('p', BibliotecaCutter::letraTitulo('A pequena sereia'));
        $this->assertSame('oneill', BibliotecaCutter::normalizar("O'Neill"));
    }

    public function testClassificacaoLocalAPartirDoCdd(): void
    {
        $itens = [
            ['id' => 1, 'codigo' => '800', 'ativo' => 1, 'faixas_cdd' => null],
            ['id' => 2, 'codigo' => '869', 'ativo' => 1, 'faixas_cdd' => null],
            ['id' => 3, 'codigo' => '028.5', 'ativo' => 1, 'faixas_cdd' => null],
            ['id' => 4, 'codigo' => '510', 'ativo' => 1, 'faixas_cdd' => null],
            ['id' => 5, 'codigo' => '500', 'ativo' => 0, 'faixas_cdd' => '[["500","599.99"]]'],
            ['id' => 6, 'codigo' => null, 'ativo' => 1, 'faixas_cdd' => '[["300","399"]]'],
        ];
        $this->assertSame(2, BibliotecaCddLocal::sugerirId('869.3', $itens));
        $this->assertSame(3, BibliotecaCddLocal::sugerirId('028.5', $itens));
        $this->assertSame(4, BibliotecaCddLocal::sugerirId('512', $itens));
        $this->assertSame(6, BibliotecaCddLocal::sugerirId('370', $itens));
        $this->assertNull(BibliotecaCddLocal::sugerirId('999', $itens));
    }
}
