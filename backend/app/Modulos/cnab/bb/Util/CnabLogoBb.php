<?php

namespace App\Modulos\Cnab\Bb\Util;

/**
 * Logo oficial do Banco do Brasil para o PDF do boleto.
 * Prefere a marca horizontal (monograma + BANCO DO BRASIL em fundo amarelo).
 */
final class CnabLogoBb
{
    private static ?string $cache = null;

    public static function pngDataUri(): string
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $arquivos = [
            'banco-do-brasil-boleto.png',
            'banco-do-brasil-horizontal.png',
            'banco-do-brasil.png',
        ];

        $bases = [];
        if (defined('BASE_PATH')) {
            $bases[] = rtrim((string) BASE_PATH, '/') . '/public/static/images';
        }
        $bases[] = dirname(__DIR__, 5) . '/public/static/images';
        $bases[] = dirname(__DIR__, 4) . '/public/static/images';

        foreach ($bases as $base) {
            foreach ($arquivos as $nome) {
                $file = $base . '/' . $nome;
                if (!is_file($file) || !is_readable($file)) {
                    continue;
                }
                $bin = file_get_contents($file);
                if ($bin === false || $bin === '') {
                    continue;
                }
                self::$cache = 'data:image/png;base64,' . base64_encode($bin);
                return self::$cache;
            }
        }

        self::$cache = '';
        return self::$cache;
    }
}
