<?php

namespace App\Modulos\Bancario\DTO;

final class ResultadoProvedor
{
    public function __construct(
        public readonly bool $ok,
        public readonly ?string $tipoErro = null,
        public readonly bool $registrado = false,
        public readonly ?string $idExterno = null,
        public readonly ?string $nossoNumero = null,
        public readonly ?string $linhaDigitavel = null,
        public readonly ?string $codigoBarras = null,
        public readonly ?string $pixCopiaCola = null,
        public readonly ?int $retryAfter = null,
        public readonly ?string $statusProvedor = null
    ) {
    }
}
