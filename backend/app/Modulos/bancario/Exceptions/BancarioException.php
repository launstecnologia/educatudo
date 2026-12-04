<?php

namespace App\Modulos\Bancario\Exceptions;

class BancarioException extends \RuntimeException
{
    public function __construct(
        public readonly string $codigo,
        string $mensagem
    ) {
        parent::__construct($mensagem);
    }
}
