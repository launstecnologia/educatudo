<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * Referência Focus: única por token, só letras e números.
 * Fonte: https://doc.focusnfe.com.br/reference/referencia.md (consulta em 04/12/2026).
 */
final class ReferenciaFiscal
{
    public static function validar(string $referencia): string
    {
        $referencia = trim($referencia);
        if ($referencia === '' || strlen($referencia) > 64 || !preg_match('/^[A-Za-z0-9]+$/', $referencia)) {
            throw new FiscalException('referencia_invalida', 'A referência fiscal aceita só letras e números, até 64 caracteres.');
        }
        return $referencia;
    }
}
