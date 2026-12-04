<?php

namespace App\Modulos\Bancario\Contracts;

interface ContadorTaxaWebhook
{
    public function permitir(int $integracaoId): bool;
}
