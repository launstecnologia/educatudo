<?php

namespace App\Modulos\EducaFiscal\Servicos;

interface LimiteWebhookFiscal
{
    public function permitir(string $chave, int $agora, int $limite = 60, int $janelaSegundos = 60): bool;
}
