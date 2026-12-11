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
        public readonly ?string $tipoErro = null,
        /** Data do pagamento (Y-m-d), quando o banco informa. */
        public readonly ?string $dataPagamento = null,
        /** O que o banco gravou no registro: valor_original, data_vencimento (Y-m-d), valor_desconto, valor_multa, valor_juros. */
        public readonly array $registrado = []
    ) {
    }
}
