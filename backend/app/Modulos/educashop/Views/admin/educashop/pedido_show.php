<?php
$pedido = $pedido ?? [];
$itens = $pedido['itens'] ?? [];
require __DIR__ . '/_nav.php';
?>
<div class="w-full space-y-6">
    <div class="flex justify-between items-center">
        <div>
            <p class="text-sm font-semibold text-gray-900">Pedido <?= htmlspecialchars((string) ($pedido['numero'] ?? '')) ?></p>
            <p class="text-sm text-gray-500">Financeiro: <?= htmlspecialchars((string) ($pedido['status_financeiro'] ?? '')) ?> · Charge #<?= (int) ($pedido['finance_charge_id'] ?? 0) ?></p>
        </div>
        <a href="<?= URL ?>/admin/educashop/pedidos" class="text-sm text-gray-600 hover:text-gray-900">← Voltar</a>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6 text-sm">
            <div><span class="text-gray-500">Total</span><p class="font-semibold text-lg">R$ <?= number_format(((int) ($pedido['total_centavos'] ?? 0)) / 100, 2, ',', '.') ?></p></div>
            <div><span class="text-gray-500">Comercial</span><p class="font-medium"><?= htmlspecialchars((string) ($pedido['status_comercial'] ?? '')) ?></p></div>
            <div><span class="text-gray-500">Atendimento</span><p class="font-medium"><?= htmlspecialchars((string) ($pedido['status_atendimento'] ?? '')) ?></p></div>
        </div>

        <table class="min-w-full text-sm mb-6">
            <thead><tr class="text-left text-gray-500 border-b"><th class="py-2">Item</th><th class="py-2">Qtd</th><th class="py-2">Unit.</th><th class="py-2">Total</th></tr></thead>
            <tbody>
                <?php foreach ($itens as $i): ?>
                <tr class="border-b border-gray-100">
                    <td class="py-2"><?= htmlspecialchars((string) $i['nome_snapshot']) ?></td>
                    <td class="py-2"><?= (int) $i['quantidade'] ?></td>
                    <td class="py-2">R$ <?= number_format(((int) $i['preco_unitario_centavos']) / 100, 2, ',', '.') ?></td>
                    <td class="py-2">R$ <?= number_format(((int) $i['total_centavos']) / 100, 2, ',', '.') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <form method="POST" action="<?= URL ?>/admin/educashop/pedidos/<?= (int) $pedido['id'] ?>/atendimento" class="flex flex-wrap items-end gap-3">
            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Status de atendimento</label>
                <select name="status_atendimento" class="px-3 py-2 border border-gray-300 rounded-lg">
                    <?php foreach (['nao_iniciado','separacao','retirada','entregue','cancelado'] as $st): ?>
                    <option value="<?= $st ?>" <?= (($pedido['status_atendimento'] ?? '') === $st) ? 'selected' : '' ?>><?= $st ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-semibold">Atualizar</button>
        </form>
    </div>
</div>
