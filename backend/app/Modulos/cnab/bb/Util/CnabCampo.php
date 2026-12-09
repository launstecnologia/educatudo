<?php

namespace App\Modulos\Cnab\Bb\Util;

final class CnabCampo
{
    /**
     * Número de inscrição (CPF/CNPJ) no CNAB: alfanumérico, alinhado à direita com zeros à esquerda
     * (manual BB, CNPJ alfanumérico).
     */
    public static function inscricao(string $documento, int $tam): string
    {
        $d = CnabDigito::normalizarDocumento($documento);
        if (strlen($d) > $tam) {
            throw new \InvalidArgumentException("Inscrição excede {$tam} posições.");
        }
        return str_pad($d, $tam, '0', STR_PAD_LEFT);
    }

    public static function num(string|int|float $valor, int $tam): string
    {
        $digits = preg_replace('/\D+/', '', (string) $valor) ?? '';
        if (strlen($digits) > $tam) {
            throw new \InvalidArgumentException("Campo numérico excede {$tam} posições.");
        }
        return str_pad($digits, $tam, '0', STR_PAD_LEFT);
    }

    public static function alpha(string $valor, int $tam): string
    {
        $limpo = self::limparAlpha($valor);
        if (strlen($limpo) > $tam) {
            throw new \InvalidArgumentException("Campo alfanumérico excede {$tam} posições (truncamento silencioso proibido).");
        }
        return str_pad($limpo, $tam, ' ', STR_PAD_RIGHT);
    }

    /** Nomes FEBRABAN (empresa/pagador/uso empresa): corta à direita de propósito. */
    public static function alphaFit(string $valor, int $tam): string
    {
        $limpo = self::limparAlpha($valor);
        if (strlen($limpo) > $tam) {
            $limpo = substr($limpo, 0, $tam);
        }
        return str_pad($limpo, $tam, ' ', STR_PAD_RIGHT);
    }

    private static function limparAlpha(string $valor): string
    {
        $limpo = self::semAcento($valor);
        $limpo = preg_replace('/[^A-Za-z0-9 \\/\\-\\.,]/', '', $limpo) ?? '';
        return strtoupper($limpo);
    }

    public static function dinheiro(string|float $valor, int $tam = 15): string
    {
        if (is_string($valor)) {
            $valor = self::decimalDeTexto($valor);
        }
        $centavos = (int) round(((float) $valor) * 100);
        if ($centavos < 0) {
            throw new \InvalidArgumentException('Valor monetário negativo.');
        }
        return self::num((string) $centavos, $tam);
    }

    /**
     * Converte texto monetário em decimal com ponto.
     * "350.00" (DECIMAL do MySQL) → 350.00; "1.234,56" (formato BR) → 1234.56; "350,00" → 350.00.
     * Com vírgula, o ponto é separador de milhar; sem vírgula, o ponto é o decimal.
     */
    public static function decimalDeTexto(string $valor): string
    {
        $v = preg_replace('/[^\d.,\-]/', '', trim($valor)) ?? '';
        if ($v === '' || $v === '-') {
            return '0';
        }
        if (str_contains($v, ',')) {
            return str_replace(['.', ','], ['', '.'], $v);
        }
        if (substr_count($v, '.') > 1) {
            throw new \InvalidArgumentException("Valor monetário ambíguo: {$valor}");
        }
        return $v;
    }

    public static function brancos(int $tam): string
    {
        return str_repeat(' ', $tam);
    }

    public static function zeros(int $tam): string
    {
        return str_repeat('0', $tam);
    }

    public static function semAcento(string $texto): string
    {
        $map = [
            'á'=>'a','à'=>'a','ã'=>'a','â'=>'a','ä'=>'a',
            'é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
            'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i',
            'ó'=>'o','ò'=>'o','õ'=>'o','ô'=>'o','ö'=>'o',
            'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u',
            'ç'=>'c','ñ'=>'n',
            'Á'=>'A','À'=>'A','Ã'=>'A','Â'=>'A','Ä'=>'A',
            'É'=>'E','È'=>'E','Ê'=>'E','Ë'=>'E',
            'Í'=>'I','Ì'=>'I','Î'=>'I','Ï'=>'I',
            'Ó'=>'O','Ò'=>'O','Õ'=>'O','Ô'=>'O','Ö'=>'O',
            'Ú'=>'U','Ù'=>'U','Û'=>'U','Ü'=>'U',
            'Ç'=>'C','Ñ'=>'N',
        ];
        return strtr($texto, $map);
    }

    public static function validarLinha(string $linha): void
    {
        $linha = rtrim($linha, "\r\n");
        if (strlen($linha) !== 240) {
            throw new \InvalidArgumentException('Registro CNAB deve ter exatamente 240 bytes.');
        }
    }
}
