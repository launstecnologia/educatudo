<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\DTO\SinalBaixa;
use App\Modulos\Bancario\Exceptions\BancarioException;

/**
 * Lê só os campos descritos em WebhookBaixaBoleto. O guia operacional de mTLS não está no repositório.
 */
final class InterpretadorWebhookBaixa
{
    /** @var list<int> */
    private const ESTADOS = [1, 2, 10];

    public function ler(string $corpo): SinalBaixa
    {
        if (trim($corpo) === '') {
            throw new BancarioException('evento_invalido', 'Corpo do webhook vazio.');
        }
        $json = json_decode($corpo, true);
        if (!is_array($json) || array_is_list($json)) {
            throw new BancarioException('evento_invalido', 'O webhook de baixa precisa ser um objeto JSON.');
        }
        $nosso = null;
        if (array_key_exists('id', $json)) {
            $id = $json['id'];
            if (!is_string($id) || !preg_match('/^\d{20}$/', $id)) {
                throw new BancarioException('evento_invalido', 'O id do webhook precisa ter 20 dígitos.');
            }
            $nosso = $id;
        }
        $estado = LeitorDecimalJson::inteiro($corpo, 'codigoEstadoBaixaOperacional');
        if ($estado !== null && !in_array($estado, self::ESTADOS, true)) {
            throw new BancarioException('evento_invalido', 'codigoEstadoBaixaOperacional fora do enum do contrato.');
        }
        $valor = LeitorDecimalJson::decimal($corpo, 'valorPagoSacado');
        $operacao = LeitorDecimalJson::inteiro($corpo, 'numeroOperacao');
        $bruta = is_string($json['dataLiquidacao'] ?? null) ? $json['dataLiquidacao'] : '';
        $data = $this->data($json['dataLiquidacao'] ?? null);
        $operacaoTexto = $operacao === null ? '' : (string) $operacao;
        $material = ($nosso ?? '') . '|' . ($estado === null ? '' : (string) $estado) . '|' . $bruta . '|' . $operacaoTexto . '|' . ($valor ?? '');
        $chave = $nosso === null || $estado === null
            ? 'incompleto|' . hash('sha256', $corpo)
            : $material;
        return new SinalBaixa(
            $chave,
            hash('sha256', $corpo),
            $nosso,
            $estado,
            $valor,
            $data,
            $operacao === null ? null : (string) $operacao
        );
    }

    private function data(mixed $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if (!is_string($valor)) {
            throw new BancarioException('evento_invalido', 'dataLiquidacao fora do formato do contrato.');
        }
        $data = \DateTimeImmutable::createFromFormat('!d/m/Y H:i:s', $valor);
        if ($data === false || $data->format('d/m/Y H:i:s') !== $valor) {
            throw new BancarioException('evento_invalido', 'dataLiquidacao fora do formato do contrato.');
        }
        return $data->format('Y-m-d');
    }
}
