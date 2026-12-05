<?php

namespace App\Modulos\Cnab\Bb\Util;

/**
 * Logo oficial do Banco do Brasil (monograma) para o PDF do boleto.
 */
final class CnabLogoBb
{
    private static ?string $cache = null;

    public static function pngDataUri(): string
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $candidatos = [
            dirname(__DIR__, 5) . '/public/static/images/banco-do-brasil.png',
            dirname(__DIR__, 4) . '/public/static/images/banco-do-brasil.png',
        ];
        if (defined('BASE_PATH')) {
            array_unshift($candidatos, rtrim((string) BASE_PATH, '/') . '/public/static/images/banco-do-brasil.png');
        }

        foreach ($candidatos as $file) {
            if (is_file($file) && is_readable($file)) {
                $bin = file_get_contents($file);
                if ($bin !== false && $bin !== '') {
                    self::$cache = 'data:image/png;base64,' . base64_encode($bin);
                    return self::$cache;
                }
            }
        }

        // Fallback mínimo se o asset não existir.
        self::$cache = self::fallbackGerado();
        return self::$cache;
    }

    private static function fallbackGerado(): string
    {
        if (!function_exists('imagecreatetruecolor')) {
            return '';
        }
        $tamanho = 64;
        $img = imagecreatetruecolor($tamanho, $tamanho);
        imagesavealpha($img, true);
        $t = imagecolorallocatealpha($img, 0, 0, 0, 127);
        imagefill($img, 0, 0, $t);
        $azul = imagecolorallocate($img, 0, 90, 170);
        imagefilledellipse($img, 32, 32, 48, 48, $azul);
        ob_start();
        imagepng($img);
        $png = ob_get_clean() ?: '';
        unset($img);
        return 'data:image/png;base64,' . base64_encode($png);
    }
}
