<?php

namespace App\Modulos\Bancario\Contracts;

use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\PedidoEmissao;
use App\Modulos\Bancario\DTO\ResultadoProvedor;

/**
 * BolePix é um único título com código de barras e Pix devolvidos pelo banco.
 */
interface ProvedorBolePixInterface
{
    public function registrarBolePix(ContextoIntegracao $contexto, PedidoEmissao $pedido, string $chaveIdempotencia): ResultadoProvedor;
}
