<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\Exceptions\BancarioException;

final class MaquinaEstadoTitulo
{
    /** @var array<string,list<string>> */
    private const PERMITIDAS = [
        'pendente' => ['processando', 'falhou', 'desconhecido', 'cancelado'],
        'processando' => ['emitido', 'falhou', 'desconhecido'],
        'emitido' => ['vencido', 'parcialmente_pago', 'pago', 'cancelamento_solicitado', 'cancelado', 'expirado', 'desconhecido'],
        'vencido' => ['parcialmente_pago', 'pago', 'cancelamento_solicitado', 'cancelado', 'expirado'],
        'parcialmente_pago' => ['pago', 'liquidado'],
        'pago' => ['liquidado'],
        'liquidado' => [],
        'cancelamento_solicitado' => ['cancelado', 'pago'],
        'desconhecido' => ['emitido', 'pago', 'cancelado', 'falhou', 'vencido'],
        'cancelado' => [],
        'expirado' => [],
        'falhou' => [],
    ];

    public function transicionar(string $atual, string $novo): string
    {
        if ($atual === $novo) {
            return $atual;
        }
        $permitidas = self::PERMITIDAS[$atual] ?? [];
        if (!in_array($novo, $permitidas, true)) {
            throw new BancarioException('regressao_estado', 'Evento fora de ordem não regride o título.');
        }
        return $novo;
    }
}
