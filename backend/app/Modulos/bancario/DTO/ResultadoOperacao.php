<?php

namespace App\Modulos\Bancario\DTO;

final class ResultadoOperacao
{
    public function __construct(
        public readonly string $situacao,
        public readonly ?int $tituloId,
        public readonly ?string $statusTitulo,
        public readonly bool $reutilizado,
        public readonly bool $quitouRecebivel,
        public readonly ?string $codigoErro = null,
        /** Campos que o banco devolveu e foram comparados com o título (valor, vencimento, desconto, multa, juros). */
        public readonly array $conferidos = []
    ) {
    }
}
