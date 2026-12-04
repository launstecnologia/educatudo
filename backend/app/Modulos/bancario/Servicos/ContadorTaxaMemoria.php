<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\Contracts\ContadorTaxaWebhook;

final class ContadorTaxaMemoria implements ContadorTaxaWebhook
{
    /** @var array<int,int> */
    public array $contagem = [];

    public function __construct(private readonly int $limite = 30)
    {
    }

    public function permitir(int $integracaoId): bool
    {
        $this->contagem[$integracaoId] = ($this->contagem[$integracaoId] ?? 0) + 1;
        return $this->contagem[$integracaoId] <= $this->limite;
    }
}
