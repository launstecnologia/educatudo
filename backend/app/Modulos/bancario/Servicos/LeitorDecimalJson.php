<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\Exceptions\BancarioException;

/**
 * Lê número do JSON cru. Não passa por float.
 */
final class LeitorDecimalJson
{
    public static function decimal(string $json, string $campo): ?string
    {
        $literal = self::literal($json, $campo);
        if ($literal === null) {
            return null;
        }
        if (!preg_match('/^(\d{1,13})(?:\.(\d{1,2}))?$/', $literal, $partes)) {
            throw new BancarioException('evento_invalido', 'Valor monetário fora do padrão decimal do contrato.');
        }
        return $partes[1] . '.' . str_pad($partes[2] ?? '', 2, '0');
    }

    public static function inteiro(string $json, string $campo): ?int
    {
        $literal = self::literal($json, $campo);
        if ($literal === null) {
            return null;
        }
        if (!preg_match('/^\d{1,9}$/', $literal)) {
            throw new BancarioException('evento_invalido', 'Inteiro fora do padrão do contrato.');
        }
        return (int) $literal;
    }

    private static function literal(string $json, string $campo): ?string
    {
        $nome = preg_quote($campo, '/');
        if (!preg_match('/"' . $nome . '"\s*:\s*([^,}\s]+)/', $json, $achado)) {
            return null;
        }
        return $achado[1];
    }
}
