<?php

namespace App\Modulos\Bancario\Contracts;

/**
 * Porta do financeiro existente. A Fase 02 não chama implementação que grave parcela, pedido ou ledger.
 */
interface LiquidacaoFinanceiraInterface
{
    public function quitar(string $origemTipo, int $origemId, string $valor, string $forma): void;
}
