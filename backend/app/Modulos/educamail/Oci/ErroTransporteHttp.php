<?php

namespace App\Modulos\EducaMail\Oci;

use RuntimeException;

/** Falha sem resposta HTTP. $corpoEnviado indica se o pedido pode ter chegado ao servidor. */
final class ErroTransporteHttp extends RuntimeException
{
    public function __construct(string $mensagem, public readonly bool $corpoEnviado)
    {
        parent::__construct($mensagem);
    }
}
