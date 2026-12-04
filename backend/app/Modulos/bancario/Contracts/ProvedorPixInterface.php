<?php

namespace App\Modulos\Bancario\Contracts;

use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\PedidoEmissao;
use App\Modulos\Bancario\DTO\ResultadoProvedor;

interface ProvedorPixInterface
{
    public function criarPixImediato(ContextoIntegracao $contexto, PedidoEmissao $pedido, string $chaveIdempotencia): ResultadoProvedor;

    public function criarPixComVencimento(ContextoIntegracao $contexto, PedidoEmissao $pedido, string $chaveIdempotencia): ResultadoProvedor;

    public function cancelarPix(ContextoIntegracao $contexto, string $idExterno): ResultadoProvedor;
}
