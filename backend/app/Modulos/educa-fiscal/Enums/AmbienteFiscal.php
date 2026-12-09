<?php

namespace App\Modulos\EducaFiscal\Enums;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

enum AmbienteFiscal: string
{
    case Homologacao = 'homologacao';
    case Producao = 'producao';

    public static function deTexto(string $valor): self
    {
        $ambiente = self::tryFrom($valor);
        if ($ambiente === null) {
            throw new FiscalException('ambiente_invalido', 'Ambiente fiscal desconhecido.');
        }
        return $ambiente;
    }
}
