<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\Contracts\LiquidacaoFinanceiraInterface;
use App\Modulos\Bancario\DTO\ResultadoOperacao;
use App\Modulos\Bancario\Enums\AmbienteBancario;

/**
 * Decide a baixa no financeiro existente. Nesta fase não grava parcela, cobrança, pedido, estoque ou ledger.
 * Sandbox e homologação nunca quitam recebível real.
 */
final class BaixaRecebivelService
{
    public function __construct(private readonly LiquidacaoFinanceiraInterface $liquidacao)
    {
    }

    public function avaliar(AmbienteBancario $ambiente, string $valorTitulo, string $valorPago, bool $jaPago): ResultadoOperacao
    {
        if (!$ambiente->quitaRecebivelReal()) {
            return new ResultadoOperacao('bloqueado', null, null, false, false, 'ambiente_nao_quita');
        }
        if (!DinheiroBancario::iguais($valorTitulo, $valorPago)) {
            return new ResultadoOperacao('divergencia', null, null, false, false, 'valor');
        }
        if ($jaPago) {
            return new ResultadoOperacao('duplicado', null, null, false, false, 'pagamento_duplicado');
        }
        // A porta existe para a fase de conciliação. Esta fase não chama quitar().
        if (!$this->liquidacao instanceof LiquidacaoFinanceiraInterface) {
            return new ResultadoOperacao('nao_aplicada', null, null, false, false, 'fase_02');
        }
        return new ResultadoOperacao('nao_aplicada', null, null, false, false, 'fase_02');
    }
}
