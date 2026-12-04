<?php

namespace App\Modulos\Bancario\DTO;

/**
 * Campos de WebhookBaixaBoleto usados na conciliação. Sem nome ou documento do portador.
 */
final class SinalBaixa
{
    public function __construct(
        public readonly string $chaveDedup,
        public readonly string $payloadHash,
        public readonly ?string $nossoNumero,
        public readonly ?int $codigoEstado,
        public readonly ?string $valorPago,
        public readonly ?string $dataLiquidacao,
        public readonly ?string $numeroOperacao
    ) {
    }
}
