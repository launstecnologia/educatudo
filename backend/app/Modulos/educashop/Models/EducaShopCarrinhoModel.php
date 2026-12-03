<?php

namespace App\Modulos\EducaShop\Models;

use App\Core\Database;

class EducaShopCarrinhoModel
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function findAberto(string $compradorTipo, int $compradorId): ?array
    {
        $row = $this->db->fetch(
            "SELECT * FROM educashop_carrinhos
             WHERE comprador_tipo = :tipo AND comprador_id = :id AND status = 'aberto'
             ORDER BY id DESC LIMIT 1",
            ['tipo' => $compradorTipo, 'id' => $compradorId]
        );
        return $row ?: null;
    }

    public function criar(string $compradorTipo, int $compradorId): int
    {
        return (int) $this->db->insert(
            "INSERT INTO educashop_carrinhos (comprador_tipo, comprador_id, status) VALUES (:tipo, :id, 'aberto')",
            ['tipo' => $compradorTipo, 'id' => $compradorId]
        );
    }

    public function findById(int $id): ?array
    {
        $row = $this->db->fetch('SELECT * FROM educashop_carrinhos WHERE id = :id', ['id' => $id]);
        return $row ?: null;
    }

    public function atualizarStatus(int $id, string $status): void
    {
        $this->db->query(
            'UPDATE educashop_carrinhos SET status = :status, updated_at = NOW() WHERE id = :id',
            ['id' => $id, 'status' => $status]
        );
    }

    /** @return list<array<string,mixed>> */
    public function listarItens(int $carrinhoId): array
    {
        return $this->db->fetchAll(
            'SELECT i.*, p.nome, p.slug, p.preco_centavos, p.status AS produto_status,
                    p.controla_estoque, p.estoque_fisico, p.estoque_reservado, p.imagem_url, p.tipo
             FROM educashop_carrinho_itens i
             INNER JOIN educashop_produtos p ON p.id = i.produto_id
             WHERE i.carrinho_id = :cid
             ORDER BY i.id ASC',
            ['cid' => $carrinhoId]
        );
    }

    public function upsertItem(int $carrinhoId, int $produtoId, int $quantidade): void
    {
        $existente = $this->db->fetch(
            'SELECT id, quantidade FROM educashop_carrinho_itens WHERE carrinho_id = :cid AND produto_id = :pid',
            ['cid' => $carrinhoId, 'pid' => $produtoId]
        );
        if ($existente) {
            $this->db->query(
                'UPDATE educashop_carrinho_itens SET quantidade = :q, updated_at = NOW() WHERE id = :id',
                ['q' => $quantidade, 'id' => (int) $existente['id']]
            );
            return;
        }
        $this->db->insert(
            'INSERT INTO educashop_carrinho_itens (carrinho_id, produto_id, quantidade) VALUES (:cid, :pid, :q)',
            ['cid' => $carrinhoId, 'pid' => $produtoId, 'q' => $quantidade]
        );
    }

    public function removerItem(int $carrinhoId, int $produtoId): void
    {
        $this->db->query(
            'DELETE FROM educashop_carrinho_itens WHERE carrinho_id = :cid AND produto_id = :pid',
            ['cid' => $carrinhoId, 'pid' => $produtoId]
        );
    }

    public function limparItens(int $carrinhoId): void
    {
        $this->db->query('DELETE FROM educashop_carrinho_itens WHERE carrinho_id = :cid', ['cid' => $carrinhoId]);
    }
}
