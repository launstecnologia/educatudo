<?php

namespace App\Modulos\EducaMail\Oci;

interface ClienteHttp
{
    /**
     * @param array<string,string> $headers
     * @throws ErroTransporteHttp quando não há resposta HTTP (conexão, timeout)
     */
    public function enviar(string $metodo, string $url, array $headers, string $corpo, int $timeout): RespostaHttp;
}
