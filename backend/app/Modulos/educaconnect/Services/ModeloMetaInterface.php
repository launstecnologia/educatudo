<?php

namespace App\Modulos\EducaConnect\Services;

interface ModeloMetaInterface
{
    public function modelos(string $conta, string $token): array;
    public function enviarModelo(string $numero, string $token, string $destino, array $modelo, string $referencia): array;
}
