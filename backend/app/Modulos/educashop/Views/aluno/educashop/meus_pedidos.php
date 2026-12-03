<?php
$pedidos = $pedidos ?? [];
?>
<div class="w-full space-y-6">
    <div class="flex justify-between items-center">
        <h1 class="text-2xl font-bold text-gray-900">Meus pedidos</h1>
        <a href="<?= URL ?>/educashop" class="text-sm text-accent hover:underline">Ir à loja</a>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="text-left px-4 py-3">Número</th>
                    <th class="text-left px-4 py-3">Total</th>
                    <th class="text-left px-4 py-3">Pagamento</th>
                    <th class="text-left px-4 py-3">Entrega</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pedidos)): ?>
                <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500">Nenhum pedido ainda.</td></tr>
                <?php endif; ?>
                <?php foreach ($pedidos as $p): ?>
                <tr class="border-t">
                    <td class="px-4 py-3 font-medium"><?= htmlspecialchars((string) $p['numero']) ?></td>
                    <td class="px-4 py-3">R$ <?= number_format(((int) $p['total_centavos']) / 100, 2, ',', '.') ?></td>
                    <td class="px-4 py-3"><?= htmlspecialchars((string) $p['status_financeiro']) ?></td>
                    <td class="px-4 py-3"><?= htmlspecialchars((string) $p['status_atendimento']) ?></td>
                    <td class="px-4 py-3 text-right">
                        <?php if (($p['status_financeiro'] ?? '') === 'pendente'): ?>
                        <a href="<?= URL ?>/educashop/pedido/<?= (int) $p['id'] ?>/aguardando" class="text-accent hover:underline">Pagar</a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
