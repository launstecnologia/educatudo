<?php

namespace App\Modulos\Bancario\DTO;

/**
 * Snapshot já decidido pelo chamador. Este DTO não calcula pontualidade nem encargos.
 */
final class PedidoEmissao
{
    public function __construct(
        public readonly string $origemTipo,
        public readonly int $origemId,
        public readonly int $versao,
        public readonly string $metodo,
        public readonly string $valorOriginal,
        public readonly string $valorDesconto,
        public readonly string $valorMulta,
        public readonly string $valorJuros,
        public readonly string $dataVencimento,
        public readonly string $finalidade,
        public readonly string $modalidade,
        public readonly ?string $categoria = null,
        public readonly ?int $unidadeId = null,
        public readonly ?string $cenario = null,
        public readonly string $dataReferencia = '2026-12-04'
    ) {
    }
}
