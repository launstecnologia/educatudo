<?php

namespace App\Modulos\EducaMail\Transporte;

interface TransporteEmail
{
    public function nome(): string;

    public function enviar(MensagemPronta $mensagem): ResultadoTransporte;
}
