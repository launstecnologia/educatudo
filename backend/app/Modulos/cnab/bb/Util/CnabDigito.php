<?php

namespace App\Modulos\Cnab\Bb\Util;

final class CnabDigito
{
    public static function modulo10(string $numero): int
    {
        $soma = 0;
        $peso = 2;
        for ($i = strlen($numero) - 1; $i >= 0; $i--) {
            $prod = ((int) $numero[$i]) * $peso;
            if ($prod > 9) {
                $prod = (int) floor($prod / 10) + ($prod % 10);
            }
            $soma += $prod;
            $peso = $peso === 2 ? 1 : 2;
        }
        $resto = $soma % 10;
        return $resto === 0 ? 0 : 10 - $resto;
    }

    /** DV geral do código de barras (módulo 11, base 2..9). Exceções oficiais: resto 0/1/10 → 1. */
    public static function modulo11CodigoBarras(string $numero): int
    {
        $soma = 0;
        $peso = 2;
        for ($i = strlen($numero) - 1; $i >= 0; $i--) {
            $soma += ((int) $numero[$i]) * $peso;
            $peso = $peso === 9 ? 2 : $peso + 1;
        }
        $resto = $soma % 11;
        $dv = 11 - $resto;
        if ($dv === 0 || $dv === 10 || $dv === 11) {
            return 1;
        }
        return $dv;
    }

    /**
     * DV do Nosso Número / agência / beneficiário (Anexo XI — Doc5175).
     * Pesos 9→2 da direita; DV = resto; resto 10 → "X"; resto 0 → 0.
     *
     * @return int|string 0–9 ou 'X'
     */
    public static function modulo11Bb(string $numero): int|string
    {
        $soma = 0;
        $peso = 9;
        for ($i = strlen($numero) - 1; $i >= 0; $i--) {
            $soma += ((int) $numero[$i]) * $peso;
            $peso = $peso === 2 ? 9 : $peso - 1;
        }
        $resto = $soma % 11;
        if ($resto === 10) {
            return 'X';
        }
        return $resto;
    }
    /** CPF com dígitos verificadores corretos (rejeita sequências repetidas como 111.111.111-11). */
    public static function cpfValido(string $cpf): bool
    {
        $c = preg_replace('/\D+/', '', $cpf) ?? '';
        if (strlen($c) !== 11 || preg_match('/^(\d)\1{10}$/', $c)) {
            return false;
        }
        for ($t = 9; $t < 11; $t++) {
            $soma = 0;
            for ($i = 0; $i < $t; $i++) {
                $soma += ((int) $c[$i]) * (($t + 1) - $i);
            }
            if (((10 * $soma) % 11) % 10 !== (int) $c[$t]) {
                return false;
            }
        }
        return true;
    }

    /** CNPJ com dígitos verificadores corretos (rejeita sequências repetidas). */
    public static function cnpjValido(string $cnpj): bool
    {
        $c = preg_replace('/\D+/', '', $cnpj) ?? '';
        if (strlen($c) !== 14 || preg_match('/^(\d)\1{13}$/', $c)) {
            return false;
        }
        foreach ([12, 13] as $t) {
            $soma = 0;
            $peso = $t - 7;
            for ($i = 0; $i < $t; $i++) {
                $soma += ((int) $c[$i]) * $peso;
                $peso = $peso === 2 ? 9 : $peso - 1;
            }
            $dv = $soma % 11 < 2 ? 0 : 11 - ($soma % 11);
            if ($dv !== (int) $c[$t]) {
                return false;
            }
        }
        return true;
    }

    /** CPF (11 dígitos) ou CNPJ (14 dígitos) válido. */
    public static function documentoValido(string $documento): bool
    {
        $d = preg_replace('/\D+/', '', $documento) ?? '';
        return strlen($d) === 11 ? self::cpfValido($d) : (strlen($d) === 14 && self::cnpjValido($d));
    }
}
