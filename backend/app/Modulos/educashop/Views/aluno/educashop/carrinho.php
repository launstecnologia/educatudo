<?php
$montagem = $montagem ?? ['itens' => [], 'total_centavos' => 0];
$itens = $montagem['itens'] ?? [];
$config = $config ?? [];
?>
<div class="w-full space-y-6">
    <div class="flex justify-between items-center">
        <h1 class="text-2xl font-bold text-gray-900">Carrinho</h1>
        <a href="<?= URL ?>/educashop" class="text-sm text-gray-600 hover:text-gray-900">Continuar comprando</a>
    </div>

    <?php if (empty($itens)): ?>
    <div class="bg-white rounded-xl border border-gray-200 p-10 text-center text-gray-500">
        Seu carrinho está vazio.
        <div class="mt-4"><a href="<?= URL ?>/educashop" class="text-accent font-semibold hover:underline">Ir à loja</a></div>
    </div>
    <?php else: ?>
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="text-left px-4 py-3">Produto</th>
                    <th class="text-left px-4 py-3">Preço</th>
                    <th class="text-left px-4 py-3">Qtd</th>
                    <th class="text-left px-4 py-3">Total</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($itens as $item): ?>
                <tr class="border-t <?= !empty($item['indisponivel']) ? 'bg-red-50' : '' ?>">
                    <td class="px-4 py-3 font-medium"><?= htmlspecialchars((string) $item['nome']) ?>
                        <?php if (!empty($item['indisponivel'])): ?><span class="text-xs text-red-600 block">Indisponível</span><?php endif; ?>
                    </td>
                    <td class="px-4 py-3"><?= htmlspecialchars((string) $item['preco_display']) ?></td>
                    <td class="px-4 py-3">
                        <form method="POST" action="<?= URL ?>/educashop/carrinho/atualizar" class="flex items-center gap-2">
                            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
                            <input type="hidden" name="produto_id" value="<?= (int) $item['produto_id'] ?>">
                            <input type="number" name="quantidade" min="0" value="<?= (int) $item['quantidade'] ?>" class="w-20 px-2 py-1 border rounded-lg">
                            <button class="text-xs text-accent">OK</button>
                        </form>
                    </td>
                    <td class="px-4 py-3"><?= htmlspecialchars((string) $item['total_display']) ?></td>
                    <td class="px-4 py-3 text-right">
                        <form method="POST" action="<?= URL ?>/educashop/carrinho/remover">
                            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
                            <input type="hidden" name="produto_id" value="<?= (int) $item['produto_id'] ?>">
                            <button class="text-xs text-red-600 hover:underline">Remover</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <div class="px-4 py-4 border-t flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <p class="text-lg font-bold">Total: R$ <?= number_format(((int) $montagem['total_centavos']) / 100, 2, ',', '.') ?></p>
            <form method="POST" action="<?= URL ?>/educashop/checkout" class="flex flex-col sm:flex-row gap-3 sm:items-end">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
                <div>
                    <label class="block text-xs text-gray-500 mb-1">Observações</label>
                    <input name="observacoes" class="px-3 py-2 border rounded-lg w-full sm:w-64" placeholder="Opcional">
                </div>
                <button type="submit" class="px-5 py-2.5 rounded-lg bg-primary text-white font-semibold" <?= empty($config['ativa']) ? 'disabled' : '' ?>>
                    Finalizar pedido
                </button>
            </form>
        </div>
    </div>
    <?php endif; ?>
</div>
