<?php

namespace App\Modulos\Bancario\Contracts;

use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\ResultadoProvedor;

interface ProvedorConciliacaoInterface
{
    public function consultarPorIdempotencia(ContextoIntegracao $contexto, string $chaveIdempotencia): ResultadoProvedor;
}
