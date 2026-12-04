<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\Contracts\ContadorTaxaWebhook;

final class ContadorTaxaPdo implements ContadorTaxaWebhook
{
    public function __construct(private readonly \PDO $pdo, private readonly int $limite = 30)
    {
    }

    public function permitir(int $integracaoId): bool
    {
        $st = $this->pdo->prepare(
            'SELECT COUNT(*) FROM bancario_webhook_eventos
             WHERE integracao_id = :id AND created_at >= (NOW() - INTERVAL 1 MINUTE)'
        );
        $st->bindValue(':id', $integracaoId, \PDO::PARAM_INT);
        $st->execute();
        return (int) $st->fetchColumn() < $this->limite;
    }
}
