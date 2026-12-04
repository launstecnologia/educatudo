<?php

namespace App\Modulos\Bancario\Contracts;

interface TransporteApiBancario
{
    /**
     * @param array<string,string> $cabecalhos
     * @return array{status:int,corpo:string,timeout:?string}
     */
    public function enviar(string $metodo, string $url, ?string $corpo, array $cabecalhos): array;
}
