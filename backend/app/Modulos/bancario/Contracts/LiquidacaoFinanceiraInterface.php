<?php

namespace App\Modulos\Bancario\Contracts;

/**
 * Porta do financeiro existente. Devolve a situação da baixa (baixada, ja_paga, nao_encontrada).
 * Sandbox e homologação usam LiquidacaoBloqueada e nunca quitam recebível real.
 */
interface LiquidacaoFinanceiraInterface
{
    public function quitar(string $origemTipo, int $origemId, string $valor, string $forma, string $data, ?string $referencia = null): string;
}
