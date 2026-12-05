<?php

namespace App\Modulos\Cnab\Bb\Util;

/**
 * Código de barras Intercalado 2 de 5 (ITF) em SVG — padrão FEBRABAN para boletos.
 */
final class CnabCodigoBarrasItf
{
    /** @var array<string,string> */
    private const PADROES = [
        '0' => '00110',
        '1' => '10001',
        '2' => '01001',
        '3' => '11000',
        '4' => '00101',
        '5' => '10100',
        '6' => '01100',
        '7' => '00011',
        '8' => '10010',
        '9' => '01010',
    ];

    public static function svg(string $codigo, int $altura = 50, float $modulo = 1.0): string
    {
        $codigo = preg_replace('/\D+/', '', $codigo) ?? '';
        if ($codigo === '' || strlen($codigo) % 2 !== 0) {
            // ITF exige quantidade par de dígitos.
            $codigo = '0' . $codigo;
        }

        $fino = $modulo;
        $largo = $modulo * 3;
        $x = 0.0;
        $barras = [];

        // Start: nnnn (barra/espaço fino)
        foreach ([1, 0, 1, 0] as $i => $bar) {
            $w = $fino;
            if ($bar === 1) {
                $barras[] = [$x, $w];
            }
            $x += $w;
        }

        $len = strlen($codigo);
        for ($i = 0; $i < $len; $i += 2) {
            $a = self::PADROES[$codigo[$i]] ?? null;
            $b = self::PADROES[$codigo[$i + 1]] ?? null;
            if ($a === null || $b === null) {
                throw new \InvalidArgumentException('Dígito inválido no código ITF.');
            }
            for ($j = 0; $j < 5; $j++) {
                $wBar = $a[$j] === '1' ? $largo : $fino;
                $barras[] = [$x, $wBar];
                $x += $wBar;
                $wEsp = $b[$j] === '1' ? $largo : $fino;
                $x += $wEsp;
            }
        }

        // Stop: Wnn (barra larga, espaço fino, barra fina)
        $barras[] = [$x, $largo];
        $x += $largo + $fino;
        $barras[] = [$x, $fino];
        $x += $fino;

        $width = (int) ceil($x);
        $rects = '';
        foreach ($barras as [$bx, $bw]) {
            $rects .= sprintf(
                '<rect x="%.2f" y="0" width="%.2f" height="%d" fill="#000"/>',
                $bx,
                $bw,
                $altura
            );
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d">%s</svg>',
            $width,
            $altura,
            $width,
            $altura,
            $rects
        );
    }

    /** PNG base64 via GD (fallback se Dompdf preferir imagem). */
    public static function pngDataUri(string $codigo, int $altura = 50, float $modulo = 1.5): string
    {
        if (!function_exists('imagecreatetruecolor')) {
            // Sem GD: retorna SVG data-uri.
            $svg = self::svg($codigo, $altura, $modulo);
            return 'data:image/svg+xml;base64,' . base64_encode($svg);
        }

        $codigo = preg_replace('/\D+/', '', $codigo) ?? '';
        if ($codigo === '' || strlen($codigo) % 2 !== 0) {
            $codigo = '0' . $codigo;
        }

        $fino = max(1, (int) round($modulo));
        $largo = $fino * 3;
        $bits = [];

        $bits = array_merge($bits, [1, 0, 1, 0]); // start fino
        $len = strlen($codigo);
        for ($i = 0; $i < $len; $i += 2) {
            $a = self::PADROES[$codigo[$i]];
            $b = self::PADROES[$codigo[$i + 1]];
            for ($j = 0; $j < 5; $j++) {
                $bits[] = $a[$j] === '1' ? 2 : 1; // 2=largo barra
                $bits[] = $b[$j] === '1' ? -2 : -1; // negativo = espaço
            }
        }
        $bits = array_merge($bits, [2, -1, 1]); // stop

        $width = 0;
        foreach ($bits as $b) {
            $width += abs($b) === 2 ? $largo : $fino;
        }

        $img = imagecreatetruecolor($width, $altura);
        $branco = imagecolorallocate($img, 255, 255, 255);
        $preto = imagecolorallocate($img, 0, 0, 0);
        imagefilledrectangle($img, 0, 0, $width, $altura, $branco);

        $x = 0;
        foreach ($bits as $b) {
            $w = abs($b) === 2 ? $largo : $fino;
            if ($b > 0) {
                imagefilledrectangle($img, $x, 0, $x + $w - 1, $altura - 1, $preto);
            }
            $x += $w;
        }

        ob_start();
        imagepng($img);
        $png = ob_get_clean() ?: '';
        unset($img);

        return 'data:image/png;base64,' . base64_encode($png);
    }
}
