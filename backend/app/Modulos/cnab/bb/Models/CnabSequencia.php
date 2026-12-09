<?php

namespace App\Modulos\Cnab\Bb\Models;

use App\Core\Database;

/**
 * Sequências atômicas de remessa e Nosso Número por carteira.
 */
class CnabSequencia
{
    /** @var Database */
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function garantir(int $carteiraId): void
    {
        $this->db->query(
            'INSERT IGNORE INTO cnab_sequencias (carteira_id, proxima_remessa, proximo_nosso_numero)
             VALUES (:carteira_id, 1, 1)',
            ['carteira_id' => $carteiraId]
        );
    }

    public function buscar(int $carteiraId): ?array
    {
        $row = $this->db->fetch(
            'SELECT * FROM cnab_sequencias WHERE carteira_id = :carteira_id LIMIT 1',
            ['carteira_id' => $carteiraId]
        );
        return $row ?: null;
    }

    public function definirIniciais(int $carteiraId, int $proximaRemessa, int $proximoNossoNumero): void
    {
        $this->garantir($carteiraId);
        // Só avança: voltar a sequência repetiria nosso número já registrado no BB (ou no sistema antigo).
        $this->db->query(
            'UPDATE cnab_sequencias
             SET proxima_remessa = GREATEST(proxima_remessa, :proxima_remessa),
                 proximo_nosso_numero = GREATEST(proximo_nosso_numero, :proximo_nosso_numero)
             WHERE carteira_id = :carteira_id',
            [
                'carteira_id' => $carteiraId,
                'proxima_remessa' => max(1, $proximaRemessa),
                'proximo_nosso_numero' => max(1, $proximoNossoNumero),
            ]
        );
    }

    public function reservarRemessa(int $carteiraId): int
    {
        $this->garantir($carteiraId);
        $this->db->beginTransaction();
        try {
            $row = $this->db->fetch(
                'SELECT proxima_remessa FROM cnab_sequencias WHERE carteira_id = :id FOR UPDATE',
                ['id' => $carteiraId]
            );
            $seq = (int) ($row['proxima_remessa'] ?? 1);
            $this->db->query(
                'UPDATE cnab_sequencias SET proxima_remessa = :n WHERE carteira_id = :id',
                ['n' => $seq + 1, 'id' => $carteiraId]
            );
            $this->db->commit();
            return $seq;
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function reservarNossoNumero(int $carteiraId): int
    {
        $this->garantir($carteiraId);
        $this->db->beginTransaction();
        try {
            $row = $this->db->fetch(
                'SELECT proximo_nosso_numero FROM cnab_sequencias WHERE carteira_id = :id FOR UPDATE',
                ['id' => $carteiraId]
            );
            $nn = (int) ($row['proximo_nosso_numero'] ?? 1);
            $this->db->query(
                'UPDATE cnab_sequencias SET proximo_nosso_numero = :n WHERE carteira_id = :id',
                ['n' => $nn + 1, 'id' => $carteiraId]
            );
            $this->db->commit();
            return $nn;
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }
}
