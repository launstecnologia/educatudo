<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\Exceptions\BancarioException;

/**
 * Valor devido no vencimento e em atraso, em centavos.
 * Não grava financeiro e não envia o resultado ao banco.
 */
final class RegrasCobrancaBancaria
{
    /**
     * @return array{valor_pontual:string,valor_atraso:string,dias_atraso:int}
     */
    public static function calcular(
        string $valorOriginal,
        string $descontoFixo,
        string $multaPercentual,
        string $jurosPercentualMes,
        string $vencimento,
        string $pagamento
    ): array {
        $original = DinheiroBancario::centavos($valorOriginal);
        $desconto = DinheiroBancario::centavos($descontoFixo);
        $multa = DinheiroBancario::centavos($multaPercentual);
        $juros = DinheiroBancario::centavos($jurosPercentualMes);
        if ($desconto > $original || $multa > 10000 || $juros > 10000) {
            throw new BancarioException('regra_invalida', 'Desconto, multa ou juros não cabem no valor original.');
        }
        $dias = self::dias($vencimento, $pagamento);
        if ($dias <= 0) {
            return [
                'valor_pontual' => self::deCentavos($original - $desconto),
                'valor_atraso' => self::deCentavos($original - $desconto),
                'dias_atraso' => 0,
            ];
        }
        $valorMulta = self::percentual($original, $multa);
        $valorJuros = self::jurosProRata($original, $juros, $dias);
        return [
            'valor_pontual' => self::deCentavos($original - $desconto),
            'valor_atraso' => self::deCentavos($original + $valorMulta + $valorJuros),
            'dias_atraso' => $dias,
        ];
    }

    private static function dias(string $vencimento, string $pagamento): int
    {
        $venc = \DateTimeImmutable::createFromFormat('!Y-m-d', $vencimento);
        $pag = \DateTimeImmutable::createFromFormat('!Y-m-d', $pagamento);
        if ($venc === false || $venc->format('Y-m-d') !== $vencimento || $pag === false || $pag->format('Y-m-d') !== $pagamento) {
            throw new BancarioException('data_invalida', 'Datas da regra devem estar em AAAA-MM-DD.');
        }
        return (int) $venc->diff($pag)->format('%r%a');
    }

    private static function percentual(int $base, int $percentualCentavos): int
    {
        return intdiv($base * $percentualCentavos + 5000, 10000);
    }

    private static function jurosProRata(int $base, int $percentualMesCentavos, int $dias): int
    {
        $numerador = $base * $percentualMesCentavos * $dias;
        $denominador = 30 * 10000;
        return intdiv($numerador + intdiv($denominador, 2), $denominador);
    }

    private static function deCentavos(int $centavos): string
    {
        if ($centavos < 0) {
            throw new BancarioException('regra_invalida', 'O valor devido ficou negativo.');
        }
        return sprintf('%d.%02d', intdiv($centavos, 100), $centavos % 100);
    }
}
