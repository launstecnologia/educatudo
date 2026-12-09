<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * Reparte frete, desconto e acréscimo em centavos. O resto fica no último item.
 */
final class RateioFiscal
{
    /**
     * @param list<array<string,mixed>> $itens
     * @return list<array<string,mixed>>
     */
    public static function distribuir(array $itens, string $frete, string $desconto, string $acrescimo): array
    {
        if ($itens === []) {
            throw new FiscalException('rateio_invalido', 'O rateio precisa de ao menos um item.');
        }
        $brutos = [];
        $total = 0;
        foreach ($itens as $indice => $item) {
            $centavos = DinheiroFiscal::emCentavos(self::texto($item['valor_bruto'] ?? null));
            if ($centavos < 0) {
                throw new FiscalException('valor_negativo', 'O valor bruto do item não pode ser negativo.');
            }
            $brutos[$indice] = $centavos;
            $total += $centavos;
        }
        if ($total <= 0) {
            throw new FiscalException('rateio_invalido', 'O rateio precisa de valor bruto positivo.');
        }
        $partes = [
            'frete' => self::naoNegativo($frete, 'frete'),
            'desconto' => self::naoNegativo($desconto, 'desconto'),
            'acrescimo' => self::naoNegativo($acrescimo, 'acrescimo'),
        ];
        $saida = $itens;
        foreach ($partes as $nome => $centavos) {
            $restante = $centavos;
            $ultimo = array_key_last($brutos);
            foreach ($brutos as $indice => $bruto) {
                $quota = $indice === $ultimo
                    ? $restante
                    : intdiv($centavos * $bruto, $total);
                $restante -= $quota;
                if ($nome === 'desconto' && $quota > $bruto) {
                    throw new FiscalException('rateio_invalido', 'O desconto rateado passou o valor do item.');
                }
                $saida[$indice][$nome] = DinheiroFiscal::dosCentavos($quota);
            }
        }
        return $saida;
    }

    private static function texto(mixed $valor): string
    {
        if (!is_string($valor)) {
            throw new FiscalException('campo_invalido', 'O valor do rateio precisa ser texto com duas casas.');
        }
        return $valor;
    }

    private static function naoNegativo(string $valor, string $campo): int
    {
        $centavos = DinheiroFiscal::emCentavos($valor);
        if ($centavos < 0) {
            throw new FiscalException('valor_negativo', 'O ' . $campo . ' não pode ser negativo.');
        }
        return $centavos;
    }
}
