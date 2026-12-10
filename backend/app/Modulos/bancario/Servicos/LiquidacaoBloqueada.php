<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\Contracts\LiquidacaoFinanceiraInterface;
use App\Modulos\Bancario\Exceptions\BancarioException;

/**
 * O webhook não quita o financeiro. Se a trava da baixa for removida, a chamada para aqui.
 */
final class LiquidacaoBloqueada implements LiquidacaoFinanceiraInterface
{
    public function quitar(string $origemTipo, int $origemId, string $valor, string $forma, string $data, ?string $referencia = null): string
    {
        throw new BancarioException('ambiente_nao_quita', 'O webhook não quita parcela, pedido, estoque ou ledger.');
    }
}
