<?php

namespace App\Modulos\Bancario\DTO;

final class EventoNormalizado
{
    public function __construct(
        public readonly string $chaveDedup,
        public readonly string $tipo,
        public readonly ?string $idExterno,
        public readonly ?string $valor,
        public readonly ?string $statusSugerido,
        public readonly ?string $idTransacaoExterna = null
    ) {
    }
}
