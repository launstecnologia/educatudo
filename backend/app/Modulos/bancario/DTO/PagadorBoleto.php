<?php

namespace App\Modulos\Bancario\DTO;

/**
 * Pagador mínimo exigido por RequisicaoRegistroBoletos.
 */
final class PagadorBoleto
{
    public function __construct(
        public readonly int $tipoInscricao,
        public readonly string $numeroInscricao,
        public readonly ?string $nome = null
    ) {
    }
}
