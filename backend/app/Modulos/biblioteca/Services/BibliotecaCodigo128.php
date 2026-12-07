<?php

namespace App\Modulos\Biblioteca\Services;

/**
 * Code 128, conjunto B. Padrões da ISO/IEC 15417.
 * O símbolo de parada inclui a barra final (13 módulos).
 */
class BibliotecaCodigo128
{
    private const INICIO = 104;
    private const PADROES = '11011001100110011011001100110011010010011000100100011001000100110010011001000100110001001000110010011001001000110010001001100010010010110011100100110111001001100111010111001100100111011001001110011011001110010110010111001100100111011011100100110011101001110110111011101001100111001011001110010011011101100100111001101001110011001011011011000110110001101100011011010100011000100010110001000100011010110001000100011010001000110001011010001000110001010001100010001010110111000101100011101000110111010111011000101110001101000111011011101110110110100011101100010111011011101000110111000101101110111011101011000111010001101110001011011101101000111011000101110001101011101111010110010000101111000101010100110000101000011001001011000010010000110100001011001000010011010110010000101100001001001101000010011000010100001101001000011001011000010010110010100001111011101011000010100100011110101010011110010010111100100100111101011110010010011110100100111100101111010010011110010100111100100101101101111011011110110111101101101010111100010100011110100010111101011110100010111100010111101010001111010001010111011110101111011101110101111011110101110110100001001101001000011010011100';
    private const PARADA = '1100011101011';

    public static function modulos(string $texto): string
    {
        $texto = trim($texto);
        if ($texto === '' || preg_match('/[^\x20-\x7E]/', $texto)) {
            return '';
        }
        $valores = [self::INICIO];
        $soma = self::INICIO;
        $peso = 1;
        $bytes = strlen($texto);
        for ($i = 0; $i < $bytes; $i++) {
            $valor = ord($texto[$i]) - 32;
            $valores[] = $valor;
            $soma += $valor * $peso;
            $peso++;
        }
        $valores[] = $soma % 103;
        $saida = '';
        foreach ($valores as $valor) {
            $saida .= self::padrao($valor);
        }

        return $saida . self::PARADA;
    }

    public static function verificador(string $texto): int
    {
        $texto = trim($texto);
        $soma = self::INICIO;
        $peso = 1;
        $bytes = strlen($texto);
        for ($i = 0; $i < $bytes; $i++) {
            $soma += (ord($texto[$i]) - 32) * $peso;
            $peso++;
        }

        return $soma % 103;
    }

    public static function padrao(int $valor): string
    {
        if ($valor === 106) {
            return self::PARADA;
        }
        if ($valor < 0 || $valor > 105) {
            return '';
        }

        return substr(self::PADROES, $valor * 11, 11);
    }

    public static function pngBase64(string $texto, int $moduloPx = 2, int $alturaPx = 40): string
    {
        $modulos = self::modulos($texto);
        if ($modulos === '' || !function_exists('imagecreatetruecolor')) {
            return '';
        }
        $modulos = str_repeat('0', 10) . $modulos . str_repeat('0', 10);
        $largura = strlen($modulos) * $moduloPx;
        $imagem = imagecreatetruecolor($largura, $alturaPx);
        if ($imagem === false) {
            return '';
        }
        $branco = imagecolorallocate($imagem, 255, 255, 255);
        $preto = imagecolorallocate($imagem, 0, 0, 0);
        imagefilledrectangle($imagem, 0, 0, $largura, $alturaPx, $branco);
        $n = strlen($modulos);
        for ($i = 0; $i < $n; $i++) {
            if ($modulos[$i] !== '1') {
                continue;
            }
            imagefilledrectangle($imagem, $i * $moduloPx, 0, (($i + 1) * $moduloPx) - 1, $alturaPx - 1, $preto);
        }
        ob_start();
        imagepng($imagem);
        $bin = ob_get_clean();
        return $bin === false ? '' : base64_encode($bin);
    }
}