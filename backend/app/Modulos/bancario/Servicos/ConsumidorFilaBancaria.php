<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\Repositorios\FilaPdo;

/**
 * Cron: só recupera lease expirado. Não emite cobrança e não mexe no financeiro.
 */
final class ConsumidorFilaBancaria
{
    public function recuperar(\PDO $pdo, ?\DateTimeImmutable $agora = null): int
    {
        $fila = new FilaBancaria(new FilaPdo($pdo));
        return $fila->recuperarExpirados($agora ?? new \DateTimeImmutable('now'));
    }
}
