<?php

namespace App\Modulos\Biblioteca\Services;

class BibliotecaCutter
{
    /** @var list<string> */
    private const ARTIGOS = ['o', 'a', 'os', 'as', 'um', 'uma', 'uns', 'umas', 'the', 'an', 'el', 'la', 'los', 'las'];

    /**
     * @param array<string, string> $tabela prefixo normalizado => número
     */
    public static function calcular(string $autorEntrada, string $titulo, array $tabela): ?string
    {
        $base = trim(explode(',', $autorEntrada, 2)[0]);
        if ($base === '') {
            $base = $titulo;
        }
        $chave = self::normalizar($base);
        if ($chave === '' || $tabela === []) {
            return null;
        }
        $escolhido = null;
        foreach ($tabela as $prefixo => $numero) {
            $prefixo = self::normalizar((string) $prefixo);
            $numero = trim((string) $numero);
            if ($prefixo === '' || $numero === '' || $prefixo[0] !== $chave[0] || $prefixo > $chave) {
                continue;
            }
            if ($escolhido === null || $prefixo > $escolhido[0]) {
                $escolhido = [$prefixo, $numero];
            }
        }
        if ($escolhido === null) {
            return null;
        }
        $digitos = ltrim($escolhido[1], '0');
        if ($digitos === '') {
            $digitos = '0';
        }

        return strtoupper($chave[0]) . $digitos . self::letraTitulo($titulo);
    }

    public static function normalizar(string $texto): string
    {
        $texto = str_replace(["'", '’', '`', '´'], '', mb_strtolower($texto));
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto);
        $ascii = $ascii !== false && $ascii !== '' ? $ascii : $texto;

        return (string) preg_replace('/[^a-z]/', '', $ascii);
    }

    public static function letraTitulo(string $titulo): string
    {
        foreach (preg_split('/\s+/u', trim($titulo)) ?: [] as $palavra) {
            $limpa = self::normalizar((string) $palavra);
            if ($limpa === '' || in_array($limpa, self::ARTIGOS, true)) {
                continue;
            }

            return $limpa[0];
        }

        return '';
    }
}
