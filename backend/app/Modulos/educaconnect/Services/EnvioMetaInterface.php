<?php

namespace App\Modulos\EducaConnect\Services;

interface EnvioMetaInterface
{
    public function enviarTexto(string $numero, string $token, string $destino, string $texto, string $referencia): array;
}
