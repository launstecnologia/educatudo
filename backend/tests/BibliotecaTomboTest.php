<?php

require_once dirname(__DIR__) . '/app/Modulos/biblioteca/Services/BibliotecaTombo.php';

use App\Modulos\Biblioteca\Services\BibliotecaTombo;
use PHPUnit\Framework\TestCase;

class BibliotecaTomboTest extends TestCase
{
    public function testTresExemplaresSeguidos(): void
    {
        $ocupados = [];
        $cursor = 19522;
        $numero = BibliotecaTombo::proximoNumero(0);
        $tombos = [];
        $numeros = [];
        for ($i = 0; $i < 3; $i++) {
            $reserva = BibliotecaTombo::reservar('', '', null, $cursor, static fn (string $tombo): bool => isset($ocupados[$tombo]));
            $this->assertTrue($reserva['ok']);
            $ocupados[$reserva['tombo']] = true;
            $cursor = $reserva['proximo'];
            $tombos[] = $reserva['tombo'];
            $numeros[] = $numero;
            $numero = BibliotecaTombo::proximoNumero($numero);
        }

        $this->assertSame(['19522', '19523', '19524'], $tombos);
        $this->assertSame([1, 2, 3], $numeros);
        $this->assertSame(19525, $cursor);
    }

    public function testTomboSugeridoOcupadoAvancaSemRepetir(): void
    {
        $ocupados = ['19522' => true];
        $primeiro = BibliotecaTombo::reservar('19522', '19522', null, 19522, static fn (string $tombo): bool => isset($ocupados[$tombo]));
        $this->assertTrue($primeiro['ok']);
        $this->assertSame('19523', $primeiro['tombo']);
        $this->assertSame(19524, $primeiro['proximo']);

        $manual = BibliotecaTombo::reservar('19522', '19523', null, 19523, static fn (string $tombo): bool => isset($ocupados[$tombo]));
        $this->assertFalse($manual['ok']);
    }

    public function testPrefixoENumeroNaoReaproveitaBaixa(): void
    {
        $this->assertSame('MA-12', BibliotecaTombo::montar('ma-', 12));
        $this->assertSame(12, BibliotecaTombo::numeroDe('MA-12', 'MA-'));
        $this->assertNull(BibliotecaTombo::numeroDe('OUTRO', 'MA-'));
        $this->assertSame(26, BibliotecaTombo::avancar(20, 25));
        $this->assertSame(20, BibliotecaTombo::avancar(20, 10));
        $this->assertSame(4, BibliotecaTombo::proximoNumero(3));
    }
}
