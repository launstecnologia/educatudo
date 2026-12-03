<?php
$config = $config ?? [];
$produtos = $produtos ?? [];
$pedidos = $pedidos ?? [];
$lojaAtiva = !empty($config['ativa']);
$totalProdutos = count($produtos);
$ativos = 0;
foreach ($produtos as $p) {
    if (($p['status'] ?? '') === 'ativo') {
        $ativos++;
    }
}
require __DIR__ . '/_nav.php';
require __DIR__ . '/_pedido_badges.php';
$resumo_financeiro = $resumo_financeiro ?? [];
?>
<div class="w-full space-y-6">
    <?php require __DIR__ . '/_financeiro_cards.php'; ?>

    <div class="flex justify-end">
        <a href="<?= URL ?>/admin/educashop/financeiro" class="text-sm font-medium text-accent hover:underline">Ver dash financeiro completo →</a>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <div class="rounded-2xl border <?= $lojaAtiva ? 'border-emerald-200 bg-emerald-50' : 'border-amber-200 bg-amber-50' ?> p-5 shadow-sm">
            <div class="flex items-start justify-between gap-3">
                <p class="text-sm font-semibold <?= $lojaAtiva ? 'text-emerald-900' : 'text-amber-900' ?>">Status da loja</p>
                <span class="flex h-10 w-10 items-center justify-center rounded-xl <?= $lojaAtiva ? 'bg-emerald-600' : 'bg-amber-500' ?> text-white shadow-sm">
                    <i class="fa-solid fa-store" aria-hidden="true"></i>
                </span>
            </div>
            <p class="mt-3 text-3xl font-bold <?= $lojaAtiva ? 'text-emerald-950' : 'text-amber-950' ?>"><?= $lojaAtiva ? 'Ativa' : 'Inativa' ?></p>
            <a href="<?= URL ?>/admin/educashop/config" class="mt-2 inline-flex text-sm font-medium text-accent hover:underline">Configurar loja</a>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex items-start justify-between gap-3">
                <p class="text-sm font-semibold text-slate-800">Produtos</p>
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-slate-700 text-white shadow-sm">
                    <i class="fa-solid fa-box" aria-hidden="true"></i>
                </span>
            </div>
            <p class="mt-3 text-3xl font-bold text-slate-900"><?= $totalProdutos ?></p>
            <p class="mt-1 text-sm text-slate-600"><?= $ativos ?> ativo(s) na vitrine</p>
            <a href="<?= URL ?>/admin/educashop/produtos?novo=1" class="mt-2 inline-flex text-sm font-medium text-accent hover:underline">Cadastrar produto</a>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex items-start justify-between gap-3">
                <p class="text-sm font-semibold text-slate-800">Pedidos recentes</p>
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary text-white shadow-sm">
                    <i class="fa-solid fa-receipt" aria-hidden="true"></i>
                </span>
            </div>
            <p class="mt-3 text-3xl font-bold text-slate-900"><?= count($pedidos) ?></p>
            <a href="<?= URL ?>/admin/educashop/pedidos" class="mt-2 inline-flex text-sm font-medium text-accent hover:underline">Ver todos</a>
        </div>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div>
                <p class="text-sm font-semibold text-gray-900">Últimos pedidos</p>
                <p class="text-sm text-gray-500 mt-0.5">Acompanhe vendas e status financeiro.</p>
            </div>
            <a href="<?= URL ?>/admin/educashop/pedidos" class="text-sm font-medium text-accent hover:underline">Abrir pedidos</a>
        </div>
        <div class="p-5">
            <?php if (empty($pedidos)): ?>
            <div class="rounded-lg border border-dashed border-gray-200 bg-gray-50 px-4 py-10 text-center">
                <i class="fa-solid fa-cart-shopping text-2xl text-gray-300 mb-2" aria-hidden="true"></i>
                <p class="text-sm text-gray-500">Nenhum pedido ainda.</p>
                <p class="text-xs text-gray-400 mt-1">Quando a loja vender, os pedidos aparecem aqui.</p>
            </div>
            <?php else: ?>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-500 border-b">
                            <th class="py-2 pr-4 font-medium">Número</th>
                            <th class="py-2 pr-4 font-medium">Total</th>
                            <th class="py-2 pr-4 font-medium">Financeiro</th>
                            <th class="py-2 pr-4 font-medium">Atendimento</th>
                            <th class="py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pedidos as $p): ?>
                        <?php $fin = (string) ($p['status_financeiro'] ?? ''); ?>
                        <tr class="border-b border-gray-100">
                            <td class="py-2.5 pr-4 font-medium text-gray-900"><?= htmlspecialchars((string) $p['numero']) ?></td>
                            <td class="py-2.5 pr-4">R$ <?= number_format(((int) $p['total_centavos']) / 100, 2, ',', '.') ?></td>
                            <td class="py-2.5 pr-4"><?= educashopBadgePedido($fin, 'financeiro') ?></td>
                            <td class="py-2.5 pr-4"><?= educashopBadgePedido((string) ($p['status_atendimento'] ?? ''), 'atendimento') ?></td>
                            <td class="py-2.5 text-right whitespace-nowrap">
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
            <?php endif; ?>
        </div>
    </div>
</div>
