<?php

namespace App\Modulos\Bancario\DTO;

final class RotaResolvida
{
    public function __construct(
        public readonly int $integracaoId,
        public readonly string $provedorCodigo,
        public readonly string $ambiente,
        public readonly int $prioridade
    ) {
    }
}
