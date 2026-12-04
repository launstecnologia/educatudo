<?php

namespace App\Modulos\Bancario\Contracts;

use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\PedidoEmissao;
use App\Modulos\Bancario\DTO\ResultadoProvedor;

interface ProvedorBoletoInterface
{
    public function registrarBoleto(ContextoIntegracao $contexto, PedidoEmissao $pedido, string $chaveIdempotencia): ResultadoProvedor;

    public function consultarBoleto(ContextoIntegracao $contexto, string $chaveIdempotencia): ResultadoProvedor;

    public function alterarBoleto(ContextoIntegracao $contexto, string $idExterno): ResultadoProvedor;

    public function baixarBoleto(ContextoIntegracao $contexto, string $idExterno): ResultadoProvedor;
}
