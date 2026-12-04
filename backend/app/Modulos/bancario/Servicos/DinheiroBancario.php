<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\Exceptions\BancarioException;

/**
 * Valores monetários em string com duas casas. Não aceita float.
 */
final class DinheiroBancario
{
    public static function normalizar(string $valor): string
    {
        $valor = trim($valor);
        if (!preg_match('/^\d{1,13}\.\d{2}$/', $valor)) {
            throw new BancarioException('valor_invalido', 'Valor monetário deve ser DECIMAL com duas casas.');
        }
        return $valor;
    }

    public static function centavos(string $valor): int
    {
        $normal = self::normalizar($valor);
        return (int) str_replace('.', '', $normal);
    }

    public static function iguais(string $a, string $b): bool
    {
        return self::centavos($a) === self::centavos($b);
    }
}
