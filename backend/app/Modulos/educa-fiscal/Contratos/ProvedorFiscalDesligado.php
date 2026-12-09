<?php

namespace App\Modulos\EducaFiscal\Contratos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * Fase 1 não transmite. Não há cliente HTTP da Focus neste módulo.
 */
final class ProvedorFiscalDesligado implements ProvedorFiscalInterface
{
    public function transmitir(string $referencia, array $snapshot): array
    {
        throw new FiscalException('emissao_desligada', 'A emissão fiscal está desligada nesta fase.');
    }

    public function consultar(string $referencia, string $tipo): array
    {
        throw new FiscalException('emissao_desligada', 'A consulta ao provedor está desligada nesta fase.');
    }

    public function cancelar(string $referencia, string $justificativa): array
    {
        throw new FiscalException('emissao_desligada', 'O cancelamento no provedor está desligado nesta fase.');
    }

    public function capacidades(): array
    {
        return [
            'nfse' => false,
            'nfsen' => false,
            'nfe' => false,
            'nfce' => false,
        ];
    }
}
