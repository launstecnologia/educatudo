<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\Exceptions\BancarioException;

/**
 * O UUID não autentica. Ele só aponta a escola no master, sem trazer segredo.
 */
final class ResolvedorMapaMaster
{
    public function __construct(private readonly \PDO $master)
    {
    }

    public function escolaIdPorUuid(string $uuid): int
    {
        $st = $this->master->prepare(
            'SELECT escola_id FROM bancario_mapa_integracoes WHERE uuid = :uuid'
        );
        $st->execute(['uuid' => $uuid]);
        $id = $st->fetchColumn();
        if ($id === false) {
            throw new BancarioException('mapa_ausente', 'Integração não mapeada no master.');
        }
        return (int) $id;
    }
}
