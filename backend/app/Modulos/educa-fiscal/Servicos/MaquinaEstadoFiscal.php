<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Enums\SituacaoDocumentoFiscal;
use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * Evento atrasado não regride autorização. Cancelamento só fecha depois do retorno oficial.
 */
final class MaquinaEstadoFiscal
{
    /** @var array<string,list<string>> */
    private const TRANSICOES = [
        'rascunho' => ['validado'],
        'validado' => ['na_fila'],
        'na_fila' => ['transmitindo'],
        'transmitindo' => ['processando', 'desconhecido', 'autorizado', 'rejeitado'],
        'processando' => ['autorizado', 'rejeitado', 'desconhecido'],
        // na_fila: a Focus confirmou (404 repetido) que a referência nunca chegou; reenvia a mesma referência.
        'desconhecido' => ['processando', 'autorizado', 'rejeitado', 'na_fila'],
        'rejeitado' => ['validado'],
        'autorizado' => ['cancelamento_pendente'],
        'cancelamento_pendente' => ['cancelado', 'autorizado'],
        'cancelado' => [],
    ];

    public function transitar(string $atual, string $destino): string
    {
        SituacaoDocumentoFiscal::deTexto($atual);
        SituacaoDocumentoFiscal::deTexto($destino);
        if ($atual === $destino) {
            return $atual;
        }
        if (!in_array($destino, self::TRANSICOES[$atual], true)) {
            throw new FiscalException('transicao_invalida', 'Transição fiscal não permitida.');
        }
        return $destino;
    }

    /**
     * Status bruto do provedor. Fora de ordem não desfaz autorização nem cancelamento.
     */
    public function aplicarStatusProvedor(string $atual, string $statusProvedor): string
    {
        $statusProvedor = strtolower(trim($statusProvedor));
        $destino = match ($statusProvedor) {
            'processando_autorizacao', 'processando' => 'processando',
            'autorizado' => 'autorizado',
            'erro_autorizacao', 'rejeitado', 'negado' => 'rejeitado',
            'cancelado' => 'cancelado',
            default => throw new FiscalException('status_provedor_desconhecido', 'Status do provedor não mapeado.'),
        };
        if ($atual === 'autorizado' || $atual === 'cancelado') {
            return $atual;
        }
        if ($atual === 'cancelamento_pendente' && !in_array($destino, ['cancelado', 'autorizado'], true)) {
            return $atual;
        }
        if ($destino === 'cancelado' && $atual !== 'cancelamento_pendente') {
            return $atual;
        }
        return $this->transitar($atual, $destino);
    }
}
