<?php

require_once dirname(__DIR__) . '/app/Modulos/biblioteca/Services/BibliotecaRegras.php';

use App\Modulos\Biblioteca\Services\BibliotecaRegras;
use PHPUnit\Framework\TestCase;

class BibliotecaCirculacaoAjustesTest extends TestCase
{
    public function testMultaComCarenciaETeto(): void
    {
        $this->assertSame('1.50', BibliotecaRegras::calcularMulta(true, '0.50', 3));
        $this->assertSame('1.00', BibliotecaRegras::calcularMulta(true, '0.50', 3, 1));
        $this->assertSame('1.00', BibliotecaRegras::calcularMulta(true, '0.50', 3, 0, '1.00'));
        $this->assertSame('0.00', BibliotecaRegras::calcularMulta(true, '0.50', 2, 2));
    }

    public function testLiberacaoExpiraNoDiaSeguinte(): void
    {
        $this->assertTrue(BibliotecaRegras::liberacaoVigente('2026-12-07', '2026-12-07'));
        $this->assertFalse(BibliotecaRegras::liberacaoVigente('2026-12-07', '2026-12-08'));
        $this->assertSame('Bloqueado por atraso.', BibliotecaRegras::motivoBloqueio(true, true, false, null, '2026-12-07'));
        $this->assertNull(BibliotecaRegras::motivoBloqueio(true, true, true, null, '2026-12-07'));
        $this->assertSame('2026-12-10', BibliotecaRegras::fimSuspensao('2026-12-07', 3, 1));
        $this->assertNull(BibliotecaRegras::fimSuspensao('2026-12-07', 3, 0));
    }

    public function testBalcaoDevolveSemCliqueEEmprestaNaConfirmacao(): void
    {
        $this->assertSame('devolver', BibliotecaRegras::decidirBalcao('emprestado', 4, 9, null)['acao']);
        $this->assertSame('sair', BibliotecaRegras::decidirBalcao('disponivel', 4, null, null)['acao']);
        $this->assertSame('retirar', BibliotecaRegras::decidirBalcao('reservado', 4, null, 4)['acao']);
        $this->assertSame('Este exemplar está reservado para outro leitor.', BibliotecaRegras::decidirBalcao('reservado', 4, null, 8)['erro']);
        $this->assertSame('Leia a carteirinha antes do exemplar.', BibliotecaRegras::decidirBalcao('disponivel', null, null, null)['erro']);
    }
}
