<?php

namespace App\Modulos\Bancario\DTO;

use App\Modulos\Bancario\Enums\AmbienteBancario;

final class ContextoIntegracao
{
    public function __construct(
        public readonly string $tenantRef,
        public readonly int $integracaoId,
        public readonly string $uuid,
        public readonly AmbienteBancario $ambiente,
        public readonly int $versaoCredencial,
        public readonly string $provedorCodigo
    ) {
    }
}
