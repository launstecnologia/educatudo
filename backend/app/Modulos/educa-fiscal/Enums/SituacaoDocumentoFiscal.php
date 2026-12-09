<?php

namespace App\Modulos\EducaFiscal\Enums;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

enum SituacaoDocumentoFiscal: string
{
    case Rascunho = 'rascunho';
    case Validado = 'validado';
    case NaFila = 'na_fila';
    case Transmitindo = 'transmitindo';
    case Processando = 'processando';
    case Desconhecido = 'desconhecido';
    case Autorizado = 'autorizado';
    case Rejeitado = 'rejeitado';
    case CancelamentoPendente = 'cancelamento_pendente';
    case Cancelado = 'cancelado';

    public static function deTexto(string $valor): self
    {
        $situacao = self::tryFrom($valor);
        if ($situacao === null) {
            throw new FiscalException('situacao_invalida', 'Situação fiscal desconhecida.');
        }
        return $situacao;
    }
}
