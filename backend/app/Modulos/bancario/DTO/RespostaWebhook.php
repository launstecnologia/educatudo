<?php

namespace App\Modulos\Bancario\DTO;

final class RespostaWebhook
{
    public function __construct(
        public readonly int $http,
        public readonly bool $aceito,
        public readonly string $situacao
    ) {
    }
}
