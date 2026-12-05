<?php

namespace App\Modulos\Cnab\Bb\Util;

/**
 * Fator de vencimento FEBRABAN.
 * Reinício: 22/02/2025 = 1000 (norma vigente).
 */
final class CnabFatorVencimento
{
    private const REINICIO = '2025-02-22';
    private const FATOR_REINICIO = 1000;

    public static function de(string $dataYmd): string
    {
        $venc = new \DateTimeImmutable($dataYmd);
        $base = new \DateTimeImmutable(self::REINICIO);
        if ($venc < $base) {
            // Período anterior ao reinício: fator clássico a partir de 07/10/1997.
            $classica = new \DateTimeImmutable('1997-10-07');
            $diff = (int) $classica->diff($venc)->days;
            if ($diff < 0 || $diff > 9999) {
                throw new \InvalidArgumentException('Fator de vencimento fora do intervalo de 4 dígitos.');
            }
            return str_pad((string) $diff, 4, '0', STR_PAD_LEFT);
        }
        $diff = (int) $base->diff($venc)->days;
        $fator = self::FATOR_REINICIO + $diff;
        if ($fator > 9999) {
            throw new \InvalidArgumentException('Fator de vencimento extrapolou 4 dígitos; aguardar norma FEBRABAN.');
        }
        return str_pad((string) $fator, 4, '0', STR_PAD_LEFT);
    }
}
