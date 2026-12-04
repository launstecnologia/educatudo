<?php

namespace App\Modulos\Bancario\DTO;

use App\Modulos\Bancario\Exceptions\BancarioException;

final class CapacidadesProvedor
{
    public function __construct(
        public readonly bool $boleto,
        public readonly bool $bolepix,
        public readonly bool $pixImediato,
        public readonly bool $pixVencimento,
        public readonly bool $webhook,
        public readonly bool $devolucao,
        public readonly bool $pixAutomatico = false
    ) {
    }

    public function exigir(string $operacao): void
    {
        $mapa = [
            'boleto' => $this->boleto,
            'bolepix' => $this->bolepix,
            'pix_imediato' => $this->pixImediato,
            'pix_vencimento' => $this->pixVencimento,
            'webhook' => $this->webhook,
            'devolucao' => $this->devolucao,
            'pix_automatico' => $this->pixAutomatico,
        ];
        if (!array_key_exists($operacao, $mapa) || $mapa[$operacao] !== true) {
            throw new BancarioException(
                'operacao_nao_suportada',
                'Operação não suportada por este adaptador, contrato ou conta: ' . $operacao
            );
        }
    }
}
