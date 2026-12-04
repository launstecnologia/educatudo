<?php

namespace App\Modulos\Bancario\Contracts;

use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\ResultadoProvedor;

interface ProvedorDevolucaoInterface
{
    public function solicitarDevolucao(ContextoIntegracao $contexto, string $chaveIdempotencia, string $valor): ResultadoProvedor;
}
