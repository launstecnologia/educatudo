<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * Separa o total cobrado, o valor da nota e a base. Não calcula imposto.
 */
final class ValorFinanceiroFiscal
{
    /**
     * @param array<string,mixed> $regra
     * @param array<string,mixed> $parcela
     * @return array{competencia:string,total:string,valor_fiscal:string,base_tributavel:string,data_emissao:string}
     */
    public static function compor(array $regra, array $parcela, \DateTimeImmutable $agora): array
    {
        self::elegivel($regra, $parcela, $agora);
        $nominal = self::dinheiro($parcela['valor_nominal'] ?? null, 'valor_nominal');
        $desconto = self::dinheiro($parcela['valor_desconto'] ?? null, 'valor_desconto');
        $cobrado = self::dinheiro($parcela['valor_cobrado'] ?? null, 'valor_cobrado');
        $juros = self::dinheiro($parcela['juros_aplicado'] ?? '0.00', 'juros_aplicado');
        $multa = self::dinheiro($parcela['multa_aplicada'] ?? '0.00', 'multa_aplicada');
        $fiscal = $nominal;
        if ($regra['descontos']['incondicional'] === 'abate_servico') {
            $fiscal = DinheiroFiscal::subtrair($fiscal, $desconto);
        }
        $fiscal = self::condicional($regra, $parcela, $fiscal);
        if ($regra['descontos']['juros'] === 'soma_servico') {
            $fiscal = DinheiroFiscal::somar($fiscal, $juros);
        }
        if ($regra['descontos']['multa'] === 'soma_servico') {
            $fiscal = DinheiroFiscal::somar($fiscal, $multa);
        }
        if ($regra['gatilho'] === 'pagamento' && $regra['parcial'] === 'emite_pago' && self::parcial($parcela, $cobrado)) {
            $fiscal = self::dinheiro($parcela['valor_pago'] ?? null, 'valor_pago');
        }
        if (str_starts_with($fiscal, '-')) {
            throw new FiscalException('valor_fiscal_invalido', 'O valor fiscal ficou negativo.');
        }
        if ($fiscal === '0.00' && $regra['bolsa_integral'] === 'nao_emite') {
            throw new FiscalException('bolsa_integral', 'A regra não emite nota quando o valor fiscal é zero.');
        }
        $competencia = self::competencia($regra, $parcela);
        return [
            'competencia' => $competencia,
            'total' => $cobrado,
            'valor_fiscal' => $fiscal,
            'base_tributavel' => $fiscal,
            'data_emissao' => self::dataEmissao($regra, $parcela, $agora),
        ];
    }

    /** @param array<string,mixed> $regra @param array<string,mixed> $parcela */
    private static function elegivel(array $regra, array $parcela, \DateTimeImmutable $agora): void
    {
        $status = (string) ($parcela['status'] ?? '');
        if (in_array($status, ['cancelado', 'renegociado'], true)) {
            throw new FiscalException('cobranca_encerrada', 'Parcela cancelada ou renegociada não gera nota.');
        }
        if (!in_array((string) ($parcela['categoria'] ?? ''), $regra['categorias'], true)) {
            throw new FiscalException('categoria_fora', 'A categoria desta parcela não está na regra.');
        }
        if ($regra['gatilho'] === 'competencia' && $status === 'vencido' && $regra['inadimplencia'] === 'nao_emite') {
            throw new FiscalException('inadimplente', 'A regra não emite nota de parcela vencida.');
        }
        if ($regra['gatilho'] === 'pagamento') {
            if ($status !== 'pago') {
                throw new FiscalException('pagamento_ausente', 'Esta regra só emite depois do pagamento.');
            }
            self::data($parcela['data_pagamento'] ?? null, 'data_pagamento');
            if ($regra['parcial'] === 'nao_emite' && self::parcial($parcela, self::dinheiro($parcela['valor_cobrado'] ?? null, 'valor_cobrado'))) {
                throw new FiscalException('pagamento_parcial', 'A regra não emite nota de pagamento parcial.');
            }
        }
        if ($regra['gatilho'] === 'data_programada') {
            $programada = self::data($parcela['data_programada'] ?? null, 'data_programada');
            if ($programada > $agora->format('Y-m-d')) {
                throw new FiscalException('aguardando_data', 'A data programada desta parcela ainda não chegou.');
            }
        }
        if ($regra['gatilho'] === 'manual' && ($parcela['confirmacao_manual'] ?? false) !== true) {
            throw new FiscalException('confirmacao_ausente', 'A emissão manual precisa de confirmação desta parcela.');
        }
    }

    /** @param array<string,mixed> $regra @param array<string,mixed> $parcela */
    private static function condicional(array $regra, array $parcela, string $fiscal): string
    {
        $modo = $regra['descontos']['condicional'];
        if ($modo === 'nunca') {
            return $fiscal;
        }
        if (!array_key_exists('valor_condicional', $parcela)) {
            throw new FiscalException('desconto_ausente', 'A regra pede o desconto condicional desta parcela.');
        }
        $condicional = self::dinheiro($parcela['valor_condicional'], 'valor_condicional');
        if ($modo === 'sempre' || ($modo === 'so_se_cumprido' && ($parcela['condicional_cumprido'] ?? null) === true)) {
            return DinheiroFiscal::subtrair($fiscal, $condicional);
        }
        if ($modo === 'so_se_cumprido' && ($parcela['condicional_cumprido'] ?? null) !== false) {
            throw new FiscalException('desconto_ausente', 'A regra precisa saber se o desconto condicional foi cumprido.');
        }
        return $fiscal;
    }

    /** @param array<string,mixed> $parcela */
    private static function parcial(array $parcela, string $cobrado): bool
    {
        if (!array_key_exists('valor_pago', $parcela) || $parcela['valor_pago'] === null) {
            return false;
        }
        return DinheiroFiscal::menor(self::dinheiro($parcela['valor_pago'], 'valor_pago'), $cobrado);
    }

    /** @param array<string,mixed> $regra @param array<string,mixed> $parcela */
    private static function competencia(array $regra, array $parcela): string
    {
        $data = $regra['competencia'] === 'pagamento'
            ? self::data($parcela['data_pagamento'] ?? null, 'data_pagamento')
            : self::data($parcela['data_vencimento'] ?? null, 'data_vencimento');
        return substr($data, 0, 7);
    }

    /** @param array<string,mixed> $regra @param array<string,mixed> $parcela */
    private static function dataEmissao(array $regra, array $parcela, \DateTimeImmutable $agora): string
    {
        $origem = $regra['data_emissao'];
        if ($origem === 'agora') {
            return self::relogioNoFuso($agora, $regra['fuso']);
        }
        $campo = $origem === 'pagamento' ? 'data_pagamento' : 'data_vencimento';
        return self::data($parcela[$campo] ?? null, $campo) . 'T00:00:00' . $regra['fuso'];
    }

    private static function relogioNoFuso(\DateTimeImmutable $agora, string $fuso): string
    {
        $sinal = $fuso[0] === '-' ? -1 : 1;
        [$hora, $minuto] = explode(':', substr($fuso, 1), 2);
        $deslocamento = $sinal * (((int) $hora * 3600) + ((int) $minuto * 60));
        $local = $agora->setTimezone(new \DateTimeZone('UTC'))->modify(($deslocamento >= 0 ? '+' : '') . $deslocamento . ' seconds');
        return $local->format('Y-m-d\TH:i:s') . $fuso;
    }

    private static function data(mixed $valor, string $campo): string
    {
        if (!is_string($valor) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            throw new FiscalException('data_invalida', 'A data ' . $campo . ' usa o formato AAAA-MM-DD.');
        }
        return $valor;
    }

    private static function dinheiro(mixed $valor, string $campo): string
    {
        if (!is_string($valor)) {
            throw new FiscalException('campo_invalido', $campo . ' precisa ser texto com duas casas.');
        }
        $normal = DinheiroFiscal::normalizar($valor);
        if (str_starts_with($normal, '-')) {
            throw new FiscalException('valor_negativo', $campo . ' não pode ser negativo.');
        }
        return $normal;
    }
}
