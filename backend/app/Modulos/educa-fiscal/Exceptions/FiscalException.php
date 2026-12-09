<?php

namespace App\Modulos\EducaFiscal\Exceptions;

class FiscalException extends \RuntimeException
{
    public function __construct(
        public readonly string $codigo,
        string $mensagem
    ) {
        parent::__construct($mensagem);
    }
}
