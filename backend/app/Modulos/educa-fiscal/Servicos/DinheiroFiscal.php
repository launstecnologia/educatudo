<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * Valores fiscais em centavos inteiros, gravados com duas casas. Sem float.
 */
final class DinheiroFiscal
{
    public static function normalizar(string $valor): string
    {
        $valor = trim($valor);
        if (!preg_match('/^-?\d+\.\d{2}$/', $valor)) {
            throw new FiscalException('dinheiro_invalido', 'Valor fiscal precisa ter duas casas decimais.');
        }
        $negativo = str_starts_with($valor, '-');
        $absoluto = ltrim($valor, '-');
        [$inteiro, $fracao] = explode('.', $absoluto, 2);
        $centavos = ((int) $inteiro * 100) + (int) $fracao;
        $texto = intdiv($centavos, 100) . '.' . str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
        return $negativo ? '-' . $texto : $texto;
    }

    public static function somar(string $a, string $b): string
    {
        return self::deCentavos(self::centavos($a) + self::centavos($b));
    }

    public static function subtrair(string $a, string $b): string
    {
        return self::deCentavos(self::centavos($a) - self::centavos($b));
    }

    public static function menor(string $a, string $b): bool
    {
        return self::centavos($a) < self::centavos($b);
    }

    public static function emCentavos(string $valor): int
    {
        return self::centavos($valor);
    }

    public static function dosCentavos(int $centavos): string
    {
        return self::deCentavos($centavos);
    }

    private static function deCentavos(int $centavos): string
    {
        $negativo = $centavos < 0;
        $centavos = abs($centavos);
        $texto = intdiv($centavos, 100) . '.' . str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
        return $negativo ? '-' . $texto : $texto;
    }

    private static function centavos(string $valor): int
    {
        $normal = self::normalizar($valor);
        $negativo = str_starts_with($normal, '-');
        [$inteiro, $fracao] = explode('.', ltrim($normal, '-'), 2);
        $centavos = ((int) $inteiro * 100) + (int) $fracao;
        return $negativo ? -$centavos : $centavos;
    }
}
