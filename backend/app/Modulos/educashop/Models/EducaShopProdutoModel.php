<?php

namespace App\Modulos\EducaShop\Models;

use App\Core\Database;

class EducaShopProdutoModel
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function findById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = $this->db->fetch('SELECT * FROM educashop_produtos WHERE id = :id', ['id' => $id]);
        return $row ?: null;
    }

    public function findBySlug(string $slug): ?array
    {
        $slug = trim($slug);
        if ($slug === '') {
            return null;
        }
        $row = $this->db->fetch('SELECT * FROM educashop_produtos WHERE slug = :slug', ['slug' => $slug]);
        return $row ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function listarAdmin(?string $status = null): array
    {
        if ($status !== null && $status !== '') {
            return $this->db->fetchAll(
                'SELECT * FROM educashop_produtos WHERE status = :status ORDER BY updated_at DESC, id DESC',
                ['status' => $status]
            );
        }
        return $this->db->fetchAll(
            "SELECT * FROM educashop_produtos WHERE status <> 'arquivado' ORDER BY updated_at DESC, id DESC"
        );
    }

    /** @return list<array<string,mixed>> */
    public function listarVitrine(): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM educashop_produtos
             WHERE status = 'ativo'
             ORDER BY destaque DESC, nome ASC"
        );
    }

    public function criar(array $dados): int
    {
        return (int) $this->db->insert(
            'INSERT INTO educashop_produtos
                (nome, slug, tipo, descricao_curta, descricao, sku, preco_centavos, controla_estoque,
                 estoque_fisico, estoque_reservado, estoque_minimo, status, destaque, imagem_url, entrega_tipo)
             VALUES
                (:nome, :slug, :tipo, :descricao_curta, :descricao, :sku, :preco_centavos, :controla_estoque,
                 :estoque_fisico, 0, :estoque_minimo, :status, :destaque, :imagem_url, :entrega_tipo)',
            $dados
        );
    }

    public function atualizar(int $id, array $dados): void
    {
        $dados['id'] = $id;
        $this->db->query(
            'UPDATE educashop_produtos SET
                nome = :nome,
                slug = :slug,
                tipo = :tipo,
                descricao_curta = :descricao_curta,
                descricao = :descricao,
                sku = :sku,
                preco_centavos = :preco_centavos,
                controla_estoque = :controla_estoque,
                estoque_minimo = :estoque_minimo,
                status = :status,
                destaque = :destaque,
                imagem_url = :imagem_url,
                entrega_tipo = :entrega_tipo,
                updated_at = NOW()
             WHERE id = :id',
            $dados
        );
    }

    public function atualizarEstoque(int $id, int $fisico, int $reservado): void
    {
        $this->db->query(
            'UPDATE educashop_produtos
             SET estoque_fisico = :fisico, estoque_reservado = :reservado, updated_at = NOW()
             WHERE id = :id',
            ['id' => $id, 'fisico' => $fisico, 'reservado' => $reservado]
        );
    }
}
