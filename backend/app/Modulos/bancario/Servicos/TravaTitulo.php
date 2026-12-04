<?php

namespace App\Modulos\Bancario\Servicos;

/**
 * Uma origem só pode ter um título ativo por ambiente, em qualquer integração.
 * Status terminais liberam a trava. Desconhecido permanece travado.
 */
final class TravaTitulo
{
    public const ATIVOS = [
        'pendente',
        'processando',
        'emitido',
        'vencido',
        'parcialmente_pago',
        'pago',
        'liquidado',
        'cancelamento_solicitado',
        'desconhecido',
    ];

    public static function calcular(string $origemTipo, int $origemId, string $ambiente, string $status): ?string
    {
        if (!in_array($status, self::ATIVOS, true)) {
            return null;
        }
        return $origemTipo . '|' . $origemId . '|' . $ambiente;
    }
}
