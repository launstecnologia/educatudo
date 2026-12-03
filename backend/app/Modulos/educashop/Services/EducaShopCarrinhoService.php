<?php

namespace App\Modulos\EducaShop\Services;

use App\Modulos\EducaShop\Models\EducaShopCarrinhoModel;
use App\Modulos\EducaShop\Models\EducaShopProdutoModel;

class EducaShopCarrinhoService
{
    private EducaShopCarrinhoModel $carrinhoModel;
    private EducaShopProdutoModel $produtoModel;

    public function __construct(
        ?EducaShopCarrinhoModel $carrinhoModel = null,
        ?EducaShopProdutoModel $produtoModel = null
    ) {
        $this->carrinhoModel = $carrinhoModel ?? new EducaShopCarrinhoModel();
        $this->produtoModel = $produtoModel ?? new EducaShopProdutoModel();
    }

    public function obterOuCriar(string $compradorTipo, int $compradorId): array
    {
        $aberto = $this->carrinhoModel->findAberto($compradorTipo, $compradorId);
        if ($aberto) {
            return $aberto;
        }
        $id = $this->carrinhoModel->criar($compradorTipo, $compradorId);
        return $this->carrinhoModel->findById($id) ?? [
            'id' => $id,
            'comprador_tipo' => $compradorTipo,
            'comprador_id' => $compradorId,
            'status' => 'aberto',
        ];
    }

    /**
     * @return array{carrinho:array,itens:list<array>,subtotal_centavos:int,total_centavos:int,quantidade_itens:int}
     */
    public function montar(string $compradorTipo, int $compradorId): array
    {
        $carrinho = $this->obterOuCriar($compradorTipo, $compradorId);
        $itensRaw = $this->carrinhoModel->listarItens((int) $carrinho['id']);
        $itens = [];
        $subtotal = 0;
        $qtd = 0;
        foreach ($itensRaw as $item) {
            $preco = max(0, (int) ($item['preco_centavos'] ?? 0));
            $quantidade = max(1, (int) ($item['quantidade'] ?? 1));
            $linha = $preco * $quantidade;
            $disp = EducaShopEstoqueService::disponivel($item);
            $imagemRaw = trim((string) ($item['imagem_url'] ?? ''));
            $itens[] = [
                'id' => (int) $item['id'],
                'produto_id' => (int) $item['produto_id'],
                'nome' => (string) $item['nome'],
                'slug' => (string) $item['slug'],
                'tipo' => (string) ($item['tipo'] ?? 'fisico'),
                'imagem_url' => $imagemRaw !== '' ? $imagemRaw : null,
                'imagem_src' => EducaShopProdutoService::resolverImagemSrc($imagemRaw),
                'quantidade' => $quantidade,
                'preco_centavos' => $preco,
                'preco_display' => 'R$ ' . number_format($preco / 100, 2, ',', '.'),
                'total_centavos' => $linha,
                'total_display' => 'R$ ' . number_format($linha / 100, 2, ',', '.'),
                'produto_status' => (string) ($item['produto_status'] ?? ''),
                'disponivel' => $disp === PHP_INT_MAX ? null : $disp,
                'indisponivel' => ($item['produto_status'] ?? '') !== 'ativo'
                    || (!empty($item['controla_estoque']) && $disp < $quantidade),
            ];
            $subtotal += $linha;
            $qtd += $quantidade;
        }
        return [
            'carrinho' => $carrinho,
            'itens' => $itens,
            'subtotal_centavos' => $subtotal,
            'total_centavos' => $subtotal,
            'quantidade_itens' => $qtd,
        ];
    }

    /**
     * @return array{success:bool,error?:string}
     */
    public function adicionar(string $compradorTipo, int $compradorId, int $produtoId, int $quantidade): array
    {
        $quantidade = max(1, $quantidade);
        $produto = $this->produtoModel->findById($produtoId);
        if (!$produto || ($produto['status'] ?? '') !== 'ativo') {
            return ['success' => false, 'error' => 'Produto indisponível.'];
        }
        $carrinho = $this->obterOuCriar($compradorTipo, $compradorId);
        $itens = $this->carrinhoModel->listarItens((int) $carrinho['id']);
        $atual = 0;
        foreach ($itens as $i) {
            if ((int) $i['produto_id'] === $produtoId) {
                $atual = (int) $i['quantidade'];
                break;
            }
        }
        $novaQtd = $atual + $quantidade;
        $disp = EducaShopEstoqueService::disponivel($produto);
        if (!empty($produto['controla_estoque']) && $novaQtd > $disp) {
            return ['success' => false, 'error' => 'Quantidade maior que o estoque disponível (' . $disp . ').'];
        }
        $this->carrinhoModel->upsertItem((int) $carrinho['id'], $produtoId, $novaQtd);
        return ['success' => true];
    }

    /**
     * @return array{success:bool,error?:string}
     */
    public function atualizarQuantidade(string $compradorTipo, int $compradorId, int $produtoId, int $quantidade): array
    {
        $carrinho = $this->obterOuCriar($compradorTipo, $compradorId);
        if ($quantidade <= 0) {
            $this->carrinhoModel->removerItem((int) $carrinho['id'], $produtoId);
            return ['success' => true];
        }
        $produto = $this->produtoModel->findById($produtoId);
        if (!$produto || ($produto['status'] ?? '') !== 'ativo') {
            return ['success' => false, 'error' => 'Produto indisponível.'];
        }
        $disp = EducaShopEstoqueService::disponivel($produto);
        if (!empty($produto['controla_estoque']) && $quantidade > $disp) {
            return ['success' => false, 'error' => 'Estoque insuficiente.'];
        }
        $this->carrinhoModel->upsertItem((int) $carrinho['id'], $produtoId, $quantidade);
        return ['success' => true];
    }

    public function remover(string $compradorTipo, int $compradorId, int $produtoId): array
    {
        $carrinho = $this->obterOuCriar($compradorTipo, $compradorId);
        $this->carrinhoModel->removerItem((int) $carrinho['id'], $produtoId);
        return ['success' => true];
    }
}
