<?php

namespace App\Modulos\EducaFiscal\Infra;

/**
 * Transporte de teste. Não abre rede.
 */
final class TransporteFocusMemoria implements TransporteHttpFiscal
{
    /** @var list<array{metodo:string,url:string,token:string,corpo?:array<string,mixed>}> */
    public array $enviados = [];

    /** @var list<array{status:int,bruto:string}> */
    public array $respostas = [];

    public function enviar(array $pedido): array
    {
        if (!TransporteCurlFocus::urlPermitida((string) $pedido['url'], (string) ($pedido['metodo'] ?? 'GET'), !empty($pedido['cadastro_real']))) {
            throw new \App\Modulos\EducaFiscal\Exceptions\FiscalException('host_recusado', 'A URL não está na lista de hosts da Focus.');
        }
        $this->enviados[] = $pedido;
        if ($this->respostas === []) {
            return ['status' => 200, 'bruto' => '{}'];
        }
        return array_shift($this->respostas);
    }
}
