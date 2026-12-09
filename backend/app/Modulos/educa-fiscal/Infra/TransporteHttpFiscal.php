<?php

namespace App\Modulos\EducaFiscal\Infra;

interface TransporteHttpFiscal
{
    /**
     * @param array{metodo:string,url:string,token:string,corpo?:array<string,mixed>} $pedido
     * @return array{status:int,bruto:string}
     */
    public function enviar(array $pedido): array;
}
