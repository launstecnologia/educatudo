<?php

namespace App\Modulos\EducaFiscal\Servicos;

/**
 * Timeout depois do POST deixa o resultado desconhecido e conserva a mesma referência.
 */
final class ReconciliacaoFiscal
{
    public function __construct(private readonly MaquinaEstadoFiscal $maquina = new MaquinaEstadoFiscal())
    {
    }

    /** @param array<string,mixed> $documento @return array<string,mixed> */
    public function marcarDesconhecido(array $documento): array
    {
        $documento['situacao'] = $this->maquina->transitar((string) $documento['situacao'], 'desconhecido');
        return $documento;
    }
}
