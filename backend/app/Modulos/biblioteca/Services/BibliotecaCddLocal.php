<?php

namespace App\Modulos\Biblioteca\Services;

class BibliotecaCddLocal
{
    /**
     * @param list<array<string, mixed>> $itens
     */
    public static function sugerirId(string $cdd, array $itens): ?int
    {
        $cdd = self::limpar($cdd);
        if ($cdd === '' || self::valor($cdd) === null) {
            return null;
        }
        $porFaixa = self::porFaixa($cdd, $itens);
        if ($porFaixa !== null) {
            return $porFaixa;
        }
        $porPrefixo = self::porPrefixo($cdd, $itens);
        if ($porPrefixo !== null) {
            return $porPrefixo;
        }

        return self::porDezena($cdd, $itens);
    }

    /**
     * @param list<array<string, mixed>> $itens
     */
    private static function porFaixa(string $cdd, array $itens): ?int
    {
        $valor = self::valor($cdd);
        foreach ($itens as $item) {
            if ((int) ($item['ativo'] ?? 1) !== 1) {
                continue;
            }
            $faixas = $item['faixas_cdd'] ?? null;
            if (is_string($faixas)) {
                $faixas = json_decode($faixas, true);
            }
            if (!is_array($faixas)) {
                continue;
            }
            foreach ($faixas as $faixa) {
                if (!is_array($faixa) || count($faixa) < 2) {
                    continue;
                }
                $inicio = self::valor(self::limpar((string) $faixa[0]));
                $fim = self::valor(self::limpar((string) $faixa[1]));
                if ($inicio === null || $fim === null || $valor === null) {
                    continue;
                }
                if ($valor >= $inicio && $valor <= $fim) {
                    return (int) $item['id'];
                }
            }
        }

        return null;
    }

    /**
     * @param list<array<string, mixed>> $itens
     */
    private static function porPrefixo(string $cdd, array $itens): ?int
    {
        $melhorId = null;
        $melhor = '';
        foreach ($itens as $item) {
            if ((int) ($item['ativo'] ?? 1) !== 1) {
                continue;
            }
            $codigo = self::limpar((string) ($item['codigo'] ?? ''));
            if ($codigo === '' || self::valor($codigo) === null) {
                continue;
            }
            if (str_starts_with($cdd, $codigo) && strlen($codigo) > strlen($melhor)) {
                $melhor = $codigo;
                $melhorId = (int) $item['id'];
            }
        }

        return $melhorId;
    }

    /**
     * @param list<array<string, mixed>> $itens
     */
    private static function porDezena(string $cdd, array $itens): ?int
    {
        $inteiro = (int) floor((float) self::valor($cdd));
        $alvos = [(string) ((int) (floor($inteiro / 10) * 10))];
        $centena = (string) ((int) (floor($inteiro / 100) * 100));
        if (!in_array($centena, $alvos, true)) {
            $alvos[] = $centena;
        }
        foreach ($alvos as $alvo) {
            if ($alvo === '0') {
                continue;
            }
            foreach ($itens as $item) {
                if ((int) ($item['ativo'] ?? 1) !== 1) {
                    continue;
                }
                if (self::limpar((string) ($item['codigo'] ?? '')) === $alvo) {
                    return (int) $item['id'];
                }
            }
        }

        return null;
    }

    public static function limpar(string $codigo): string
    {
        $codigo = trim($codigo);
        $codigo = (string) preg_replace('/^cdd\s*/i', '', $codigo);

        return trim($codigo);
    }

    private static function valor(string $codigo): ?float
    {
        if (!preg_match('/^\d+(\.\d+)?$/', $codigo)) {
            return null;
        }

        return (float) $codigo;
    }
}
