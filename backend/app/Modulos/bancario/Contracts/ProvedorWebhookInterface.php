<?php

namespace App\Modulos\Bancario\Contracts;

use App\Modulos\Bancario\DTO\EventoNormalizado;

interface ProvedorWebhookInterface
{
    public function validarWebhook(array $cabecalhos, string $corpo): bool;

    /** @return list<EventoNormalizado> */
    public function interpretarWebhook(string $corpo): array;
}
