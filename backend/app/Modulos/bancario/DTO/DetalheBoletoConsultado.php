<?php

namespace App\Modulos\Bancario\DTO;

/**
 * Trecho de RespostaDetalhamentoBoleto usado para confirmar um sinal.
 */
final class DetalheBoletoConsultado
{
    public function __construct(
        public readonly bool $encontrado,
        public readonly ?string $valorPagoSacado,
        public readonly ?int $codigoEstadoTituloCobranca,
        public readonly ?string $tipoErro = null
    ) {
    }
}
