<?php

require_once dirname(__DIR__) . '/app/Modulos/biblioteca/Services/BibliotecaRegras.php';

use App\Modulos\Biblioteca\Services\BibliotecaRegras;
use PHPUnit\Framework\TestCase;

class BibliotecaRegrasTest extends TestCase
{
    public function testIsbnOpcionalEValido(): void
    {
        $vazio = BibliotecaRegras::normalizarIsbn('  ');
        $this->assertTrue($vazio['ok']);
        $this->assertSame('', $vazio['isbn']);

        $isbn13 = BibliotecaRegras::normalizarIsbn('978-0-306-40615-7');
        $this->assertTrue($isbn13['ok']);
        $this->assertSame('9780306406157', $isbn13['isbn']);

        $isbn10 = BibliotecaRegras::normalizarIsbn('0-306-40615-2');
        $this->assertTrue($isbn10['ok']);
        $this->assertSame('0306406152', $isbn10['isbn']);

        $invalido = BibliotecaRegras::normalizarIsbn('123');
        $this->assertFalse($invalido['ok']);
    }

    public function testVencimentoEmDiasCorridosEUteis(): void
    {
        $sexta = new DateTimeImmutable('2026-11-20');
        $corrido = BibliotecaRegras::calcularVencimento($sexta, 1, 'corridos', []);
        $this->assertSame('2026-11-21', $corrido->format('Y-m-d'));

        $util = BibliotecaRegras::calcularVencimento($sexta, 1, 'uteis', []);
        $this->assertSame('2026-11-23', $util->format('Y-m-d'));

        $comFeriado = BibliotecaRegras::calcularVencimento($sexta, 1, 'uteis', ['2026-11-23' => true]);
        $this->assertSame('2026-11-24', $comFeriado->format('Y-m-d'));
    }

    public function testConfiguracaoNovaNaoReescrevePrazoAntigo(): void
    {
        $this->assertSame('2026-03-01', BibliotecaRegras::manterVencimento('2026-03-01'));
    }

    public function testAtrasoEMultaDesligada(): void
    {
        $this->assertFalse(BibliotecaRegras::estaAtrasado('devolvido', '2026-01-01', '2026-02-01'));
        $this->assertTrue(BibliotecaRegras::estaAtrasado('ativo', '2026-01-01', '2026-01-04'));
        $this->assertSame(3, BibliotecaRegras::diasAtraso('2026-01-01', '2026-01-04'));
        $this->assertSame('0.00', BibliotecaRegras::calcularMulta(false, '1.50', 3));
        $this->assertSame('4.50', BibliotecaRegras::calcularMulta(true, '1.50', 3));
    }

    public function testExemplarIndisponivelEDevolucaoRepetida(): void
    {
        $this->assertNotNull(BibliotecaRegras::bloqueioExemplar('perdido', false));
        $this->assertNotNull(BibliotecaRegras::bloqueioExemplar('baixado', false));
        $this->assertNotNull(BibliotecaRegras::bloqueioExemplar('danificado', false));
        $this->assertNull(BibliotecaRegras::bloqueioExemplar('danificado', true));
        $this->assertNull(BibliotecaRegras::bloqueioExemplar('disponivel', false));
        $this->assertTrue(BibliotecaRegras::transicaoEmprestimo('ativo', 'devolvido'));
        $this->assertFalse(BibliotecaRegras::transicaoEmprestimo('devolvido', 'devolvido'));
    }

    public function testRenovacaoComReservaELimite(): void
    {
        $this->assertNotNull(BibliotecaRegras::podeRenovar(0, 2, true, false, true));
        $this->assertNotNull(BibliotecaRegras::podeRenovar(2, 2, false, false, true));
        $this->assertNull(BibliotecaRegras::podeRenovar(1, 2, false, false, true));
        $this->assertTrue(BibliotecaRegras::excedeLimite(3, 3));
        $this->assertFalse(BibliotecaRegras::excedeLimite(2, 3));
    }

    public function testReservaAtivaEOwnership(): void
    {
        $this->assertTrue(BibliotecaRegras::reservaAtiva('aguardando'));
        $this->assertTrue(BibliotecaRegras::reservaAtiva('disponibilizada'));
        $this->assertFalse(BibliotecaRegras::reservaAtiva('cancelada'));
        $this->assertTrue(BibliotecaRegras::mesmoLeitor(4, 4));
        $this->assertFalse(BibliotecaRegras::mesmoLeitor(4, 9));
        $this->assertNull(BibliotecaRegras::podeAlterarStatusManual('emprestado', 'emprestado'));
        $this->assertNotNull(BibliotecaRegras::podeAlterarStatusManual('emprestado', 'disponivel'));
    }
}
