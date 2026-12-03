<?php

namespace App\Modulos\EducaShop\Models;

use App\Core\Database;

class EducaShopPedidoModel
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function findById(int $id): ?array
    {
        $row = $this->db->fetch('SELECT * FROM educashop_pedidos WHERE id = :id', ['id' => $id]);
        return $row ?: null;
    }

    public function findByIdForComprador(int $id, string $tipo, int $compradorId): ?array
    {
        $row = $this->db->fetch(
            'SELECT * FROM educashop_pedidos
             WHERE id = :id AND comprador_tipo = :tipo AND comprador_id = :cid',
            ['id' => $id, 'tipo' => $tipo, 'cid' => $compradorId]
        );
        return $row ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function listarAdmin(int $limit = 100): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM educashop_pedidos ORDER BY id DESC LIMIT ' . max(1, min(500, $limit))
        );
    }

    /**
     * @return array{
     *   recebido_centavos:int,
     *   pendente_centavos:int,
     *   cancelado_centavos:int,
     *   qtd_pago:int,
     *   qtd_pendente:int,
     *   qtd_cancelado:int,
     *   qtd_total:int,
     *   por_forma:list<array{billing_type:string,total_centavos:int,qtd:int}>
     * }
     */
    public function resumoFinanceiro(): array
    {
        $linhas = $this->db->fetchAll(
            "SELECT status_financeiro,
                    COUNT(*) AS qtd,
                    COALESCE(SUM(total_centavos), 0) AS total_centavos
             FROM educashop_pedidos
             GROUP BY status_financeiro"
        );
        $resumo = [
            'recebido_centavos' => 0,
            'pendente_centavos' => 0,
            'cancelado_centavos' => 0,
            'qtd_pago' => 0,
            'qtd_pendente' => 0,
            'qtd_cancelado' => 0,
            'qtd_total' => 0,
            'por_forma' => [],
        ];
        foreach ($linhas as $linha) {
            $status = (string) ($linha['status_financeiro'] ?? '');
            $qtd = (int) ($linha['qtd'] ?? 0);
            $total = (int) ($linha['total_centavos'] ?? 0);
            $resumo['qtd_total'] += $qtd;
            if ($status === 'pago') {
                $resumo['recebido_centavos'] = $total;
                $resumo['qtd_pago'] = $qtd;
            } elseif ($status === 'pendente' || $status === 'vencido') {
                $resumo['pendente_centavos'] += $total;
                $resumo['qtd_pendente'] += $qtd;
            } elseif ($status === 'cancelado') {
                $resumo['cancelado_centavos'] = $total;
                $resumo['qtd_cancelado'] = $qtd;
            }
        }

        try {
            $resumo['por_forma'] = $this->db->fetchAll(
                "SELECT COALESCE(NULLIF(TRIM(billing_type), ''), 'OUTRO') AS billing_type,
                        COUNT(*) AS qtd,
                        COALESCE(SUM(total_centavos), 0) AS total_centavos
                 FROM educashop_pedidos
                 WHERE status_financeiro = 'pago'
                 GROUP BY COALESCE(NULLIF(TRIM(billing_type), ''), 'OUTRO')
                 ORDER BY total_centavos DESC"
            );
        } catch (\Throwable $e) {
            $resumo['por_forma'] = [];
        }

        return $resumo;
    }

    /** @return list<array<string,mixed>> */
    public function listarDoComprador(string $tipo, int $compradorId, int $limit = 50): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM educashop_pedidos
             WHERE comprador_tipo = :tipo AND comprador_id = :cid
             ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)),
            ['tipo' => $tipo, 'cid' => $compradorId]
        );
    }

    public function criar(array $dados): int
    {
        return (int) $this->db->insert(
            'INSERT INTO educashop_pedidos
                (numero, comprador_tipo, comprador_id, status_comercial, status_financeiro, status_atendimento,
                 subtotal_centavos, total_centavos, finance_charge_id, reserva_expira_em, observacoes)
             VALUES
                (:numero, :comprador_tipo, :comprador_id, :status_comercial, :status_financeiro, :status_atendimento,
                 :subtotal_centavos, :total_centavos, :finance_charge_id, :reserva_expira_em, :observacoes)',
            $dados
        );
    }

    public function adicionarItem(array $dados): int
    {
        return (int) $this->db->insert(
            'INSERT INTO educashop_pedido_itens
                (pedido_id, produto_id, nome_snapshot, sku_snapshot, tipo_snapshot, quantidade, preco_unitario_centavos, total_centavos)
             VALUES
                (:pedido_id, :produto_id, :nome_snapshot, :sku_snapshot, :tipo_snapshot, :quantidade, :preco_unitario_centavos, :total_centavos)',
            $dados
        );
    }

    /** @return list<array<string,mixed>> */
    public function listarItens(int $pedidoId): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM educashop_pedido_itens WHERE pedido_id = :id ORDER BY id ASC',
            ['id' => $pedidoId]
        );
    }

    public function atualizar(int $id, array $campos): void
    {
        if ($campos === []) {
            return;
        }
        $sets = [];
        $params = ['id' => $id];
        foreach ($campos as $col => $val) {
            $sets[] = "`{$col}` = :{$col}";
            $params[$col] = $val;
        }
        $sets[] = 'updated_at = NOW()';
        $this->db->query('UPDATE educashop_pedidos SET ' . implode(', ', $sets) . ' WHERE id = :id', $params);
    }

    public function criarPagamento(array $dados): int
    {
        return (int) $this->db->insert(
            'INSERT INTO educashop_pagamentos
                (pedido_id, billing_type, valor_centavos, status, asaas_payment_id, pix_payload, pix_qrcode)
             VALUES
                (:pedido_id, :billing_type, :valor_centavos, :status, :asaas_payment_id, :pix_payload, :pix_qrcode)',
            $dados
        );
    }

    public function findPagamentoPendente(int $pedidoId): ?array
    {
        $row = $this->db->fetch(
            "SELECT * FROM educashop_pagamentos WHERE pedido_id = :id AND status = 'pending' ORDER BY id DESC LIMIT 1",
            ['id' => $pedidoId]
        );
        return $row ?: null;
    }

    public function atualizarPagamento(int $id, array $campos): void
    {
        if ($campos === []) {
            return;
        }
        $sets = [];
        $params = ['id' => $id];
        foreach ($campos as $col => $val) {
            $sets[] = "`{$col}` = :{$col}";
            $params[$col] = $val;
        }
        $sets[] = 'updated_at = NOW()';
        $this->db->query('UPDATE educashop_pagamentos SET ' . implode(', ', $sets) . ' WHERE id = :id', $params);
    }
}
