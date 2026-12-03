<?php
$pedidos = $pedidos ?? [];
require __DIR__ . '/_nav.php';
require __DIR__ . '/_pedido_badges.php';
?>
<div class="w-full space-y-6">
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm overflow-hidden">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="text-left px-4 py-3">Número</th>
                    <th class="text-left px-4 py-3">Aluno</th>
                    <th class="text-left px-4 py-3">Total</th>
                    <th class="text-left px-4 py-3">Financeiro</th>
                    <th class="text-left px-4 py-3">Atendimento</th>
                    <th class="text-left px-4 py-3">Criado</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pedidos)): ?>
                <tr><td colspan="7" class="px-4 py-8 text-center text-gray-500">Nenhum pedido.</td></tr>
                <?php endif; ?>
                <?php foreach ($pedidos as $p): ?>
                <?php $fin = (string) ($p['status_financeiro'] ?? ''); ?>
                <tr class="border-t">
                    <td class="px-4 py-3 font-medium"><?= htmlspecialchars((string) $p['numero']) ?></td>
                    <td class="px-4 py-3">#<?= (int) $p['comprador_id'] ?></td>
                    <td class="px-4 py-3">R$ <?= number_format(((int) $p['total_centavos']) / 100, 2, ',', '.') ?></td>
                    <td class="px-4 py-3"><?= educashopBadgePedido($fin, 'financeiro') ?></td>
                    <td class="px-4 py-3"><?= educashopBadgePedido((string) ($p['status_atendimento'] ?? ''), 'atendimento') ?></td>
                    <td class="px-4 py-3"><?= htmlspecialchars((string) ($p['created_at'] ?? '')) ?></td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">
                        <?php if ($fin === 'pendente'): ?>
                        <a href="<?= URL ?>/admin/educashop/pedidos/<?= (int) $p['id'] ?>#baixa" class="inline-flex items-center rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100 mr-2">Baixar</a>
                        <?php endif; ?>
                        <a href="<?= URL ?>/admin/educashop/pedidos/<?= (int) $p['id'] ?>" class="btn-primary-custom inline-flex items-center rounded-lg px-3 py-1.5 text-xs font-semibold">Abrir</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
