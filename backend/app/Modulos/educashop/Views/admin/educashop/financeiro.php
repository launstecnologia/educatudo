<?php
$resumo = $resumo_financeiro ?? [];
$pedidos = $pedidos ?? [];
$porForma = $resumo['por_forma'] ?? [];
$rotulosForma = [
    'PIX' => 'PIX',
    'DINHEIRO' => 'Dinheiro',
    'CARTAO_MAQUININHA' => 'Cartão na maquininha',
    'OUTRO' => 'Outro',
];
require __DIR__ . '/_nav.php';
require __DIR__ . '/_pedido_badges.php';
?>
<div class="w-full space-y-6">
    <?php require __DIR__ . '/_financeiro_cards.php'; ?>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="rounded-xl border border-gray-200 bg-white shadow-sm overflow-hidden">
            <div class="border-b border-gray-200 bg-gray-50 px-5 py-4">
                <p class="text-sm font-semibold text-gray-900">Recebido por forma</p>
                <p class="text-sm text-gray-500 mt-0.5">Somente pedidos já pagos.</p>
            </div>
            <div class="p-5">
                <?php if ($porForma === []): ?>
                <p class="text-sm text-gray-500">Nenhum pagamento confirmado ainda.</p>
                <?php else: ?>
                <ul class="space-y-3">
                    <?php foreach ($porForma as $linha): ?>
                    <?php
                    $chave = strtoupper((string) ($linha['billing_type'] ?? 'OUTRO'));
                    $rotulo = $rotulosForma[$chave] ?? $chave;
                    $total = (int) ($linha['total_centavos'] ?? 0);
                    $qtd = (int) ($linha['qtd'] ?? 0);
                    ?>
                    <li class="flex items-center justify-between gap-3 rounded-lg border border-gray-100 px-4 py-3">
                        <div>
                            <p class="text-sm font-semibold text-gray-900"><?= htmlspecialchars($rotulo) ?></p>
                            <p class="text-xs text-gray-500"><?= $qtd ?> pedido(s)</p>
                        </div>
                        <p class="text-sm font-bold text-gray-900">R$ <?= number_format($total / 100, 2, ',', '.') ?></p>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white shadow-sm overflow-hidden">
            <div class="border-b border-gray-200 bg-gray-50 px-5 py-4">
                <p class="text-sm font-semibold text-gray-900">Pendências</p>
                <p class="text-sm text-gray-500 mt-0.5">Pedidos aguardando baixa ou PIX.</p>
            </div>
            <div class="p-5">
                <?php
                $pendentes = array_values(array_filter($pedidos, static fn ($p) => ($p['status_financeiro'] ?? '') === 'pendente'));
                $pendentes = array_slice($pendentes, 0, 8);
                ?>
                <?php if ($pendentes === []): ?>
                <p class="text-sm text-gray-500">Nada pendente no momento.</p>
                <?php else: ?>
                <ul class="space-y-3">
                    <?php foreach ($pendentes as $p): ?>
                    <li class="flex items-center justify-between gap-3 rounded-lg border border-amber-100 bg-amber-50/40 px-4 py-3">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-gray-900 truncate"><?= htmlspecialchars((string) $p['numero']) ?></p>
                            <p class="text-xs text-gray-500">R$ <?= number_format(((int) $p['total_centavos']) / 100, 2, ',', '.') ?></p>
                        </div>
                        <a href="<?= URL ?>/admin/educashop/pedidos/<?= (int) $p['id'] ?>#baixa" class="btn-primary-custom inline-flex items-center rounded-lg px-3 py-1.5 text-xs font-semibold">Baixar</a>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
