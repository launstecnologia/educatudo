<?php

namespace App\Modulos\EducaFiscal\Enums;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

enum TipoDocumentoFiscal: string
{
    case Nfse = 'nfse';
    case Nfsen = 'nfsen';
    case Nfe = 'nfe';
    case Nfce = 'nfce';

    public static function deTexto(string $valor): self
    {
        $tipo = self::tryFrom($valor);
        if ($tipo === null) {
            throw new FiscalException('tipo_invalido', 'Tipo de documento fiscal desconhecido.');
        }
        return $tipo;
    }
}
