<?php

namespace App\Modulos\Cnab\Bb\Util;

/**
 * Logo Banco do Brasil para o PDF do boleto (PNG data-URI compatível com Dompdf).
 */
final class CnabLogoBb
{
    private static ?string $cache = null;

    public static function pngDataUri(int $tamanho = 96): string
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        if (!function_exists('imagecreatetruecolor')) {
            return self::svgFallback();
        }

        $img = imagecreatetruecolor($tamanho, $tamanho);
        imagesavealpha($img, true);
        $transp = imagecolorallocatealpha($img, 0, 0, 0, 127);
        imagefill($img, 0, 0, $transp);

        $amarelo = imagecolorallocate($img, 255, 239, 58);
        $azul = imagecolorallocate($img, 0, 51, 160);
        $raio = (int) max(4, $tamanho * 0.18);
        self::retanguloArredondado($img, 0, 0, $tamanho - 1, $tamanho - 1, $raio, $amarelo);

        $fonte = dirname(__DIR__, 5) . '/vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf';
        if (!is_file($fonte)) {
            $fonte = dirname(__DIR__, 4) . '/vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf';
        }

        if (is_file($fonte) && function_exists('imagettftext')) {
            $texto = 'BB';
            $tamFonte = (int) ($tamanho * 0.42);
            $box = imagettfbbox($tamFonte, 0, $fonte, $texto);
            $tw = abs(($box[2] ?? 0) - ($box[0] ?? 0));
            $th = abs(($box[7] ?? 0) - ($box[1] ?? 0));
            $x = (int) (($tamanho - $tw) / 2) - (int) ($box[0] ?? 0);
            $y = (int) (($tamanho + $th) / 2);
            imagettftext($img, $tamFonte, 0, $x, $y, $azul, $fonte, $texto);
        } else {
            imagestring($img, 5, (int) ($tamanho * 0.28), (int) ($tamanho * 0.38), 'BB', $azul);
        }

        ob_start();
        imagepng($img);
        $png = ob_get_clean() ?: '';
        unset($img);

        self::$cache = 'data:image/png;base64,' . base64_encode($png);
        return self::$cache;
    }

    /** @param \GdImage|resource $img */
    private static function retanguloArredondado($img, int $x1, int $y1, int $x2, int $y2, int $r, int $cor): void
    {
        imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $cor);
        imagefilledrectangle($img, $x1, $y1 + $r, $x2, $y2 - $r, $cor);
        imagefilledellipse($img, $x1 + $r, $y1 + $r, $r * 2, $r * 2, $cor);
        imagefilledellipse($img, $x2 - $r, $y1 + $r, $r * 2, $r * 2, $cor);
        imagefilledellipse($img, $x1 + $r, $y2 - $r, $r * 2, $r * 2, $cor);
        imagefilledellipse($img, $x2 - $r, $y2 - $r, $r * 2, $r * 2, $cor);
    }

    private static function svgFallback(): string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32">'
            . '<rect width="32" height="32" rx="6" fill="#FFEF3A"/>'
            . '<text x="16" y="22" text-anchor="middle" font-family="DejaVu Sans,sans-serif" font-size="14" font-weight="800" fill="#0033A0">BB</text>'
            . '</svg>';
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}
