<?php

namespace App\Modulos\Bancario\Contracts;

interface TransporteHttpBancario
{
    /**
     * POST application/x-www-form-urlencoded. Não segue redirecionamento.
     *
     * @param array<string,string> $campos
     * @param array<string,string> $cabecalhos
     * @return array{status:int,corpo:string}
     */
    public function postFormulario(string $url, array $campos, array $cabecalhos): array;
}
