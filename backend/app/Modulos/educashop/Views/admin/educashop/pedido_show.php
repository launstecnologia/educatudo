<?php
$pedido = $pedido ?? [];
$itens = $pedido['itens'] ?? [];
$pendente = ($pedido['status_financeiro'] ?? '') === 'pendente';
$pago = ($pedido['status_financeiro'] ?? '') === 'pago';
$billing = strtoupper((string) ($pedido['billing_type'] ?? ''));
$rotulosRecebimento = [
    'DINHEIRO' => 'Dinheiro',
    'CARTAO_MAQUININHA' => 'Cartão na maquininha',
    'PIX' => 'PIX',
];
$formaRecebida = $rotulosRecebimento[$billing] ?? ($billing !== '' ? $billing : null);
require __DIR__ . '/_nav.php';
?>
<div class="w-full space-y-6">
    <div class="flex justify-between items-center gap-4">
        <div>
            <p class="text-sm font-semibold text-gray-900">Pedido <?= htmlspecialchars((string) ($pedido['numero'] ?? '')) ?></p>
            <p class="text-sm text-gray-500">
                Financeiro: <?= htmlspecialchars((string) ($pedido['status_financeiro'] ?? '')) ?>
                <?php if ($formaRecebida): ?>
                    · <?= htmlspecialchars($formaRecebida) ?>
                <?php endif; ?>
                <?php if (!empty($pedido['finance_charge_id'])): ?>
                    · Charge #<?= (int) $pedido['finance_charge_id'] ?>
                <?php endif; ?>
            </p>
        </div>
        <a href="<?= URL ?>/admin/educashop/pedidos" class="text-sm text-gray-600 hover:text-gray-900">← Voltar</a>
    </div>

    <?php if ($pendente): ?>
    <div id="baixa" class="bg-white rounded-xl border border-emerald-200 shadow-sm p-6 scroll-mt-24">
        <div class="flex items-start gap-3 mb-4">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                <i class="fa-solid fa-money-bill-wave" aria-hidden="true"></i>
            </span>
            <div>
                <h3 class="text-base font-semibold text-gray-900">Baixar pagamento</h3>
                <p class="text-sm text-gray-500 mt-0.5">Registre o recebimento presencial. O estoque é baixado e o pedido fica como pago.</p>
            </div>
        </div>
        <form method="POST" action="<?= URL ?>/admin/educashop/pedidos/<?= (int) $pedido['id'] ?>/baixar-pagamento" class="flex flex-col sm:flex-row sm:items-end gap-3" onsubmit="return confirm('Confirmar a baixa deste pagamento? O pedido será marcado como pago.');">
            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
            <div class="flex-1 min-w-0">
                <label class="block text-sm font-medium text-gray-700 mb-1" for="forma_recebimento">Forma de recebimento</label>
                <select id="forma_recebimento" name="forma_recebimento" required class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white">
                    <option value="">Selecione…</option>
                    <option value="dinheiro">Dinheiro</option>
                    <option value="cartao">Cartão de crédito na maquininha</option>
                </select>
            </div>
            <button type="submit" class="btn-primary-custom inline-flex items-center justify-center px-5 py-2.5 rounded-lg text-sm font-semibold">
                Confirmar baixa
            </button>
        </form>
        <?php if (!empty($pedido['asaas_payment_id']) || $billing === 'PIX'): ?>
        <p class="text-xs text-amber-700 mt-3">Há PIX associado a este pedido. A baixa presencial marca o PIX local como cancelado; se a cobrança Asaas ainda estiver aberta, cancele-a no painel do Asaas.</p>
        <?php endif; ?>
    </div>
    <?php elseif ($pago): ?>
    <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
        Pagamento confirmado<?= $formaRecebida ? ' via ' . htmlspecialchars($formaRecebida) : '' ?>
        <?php if (!empty($pedido['pago_em'])): ?>
            em <?= htmlspecialchars((string) $pedido['pago_em']) ?>
        <?php endif; ?>.
    </div>
    <?php endif; ?>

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

        <?php if (!empty($pedido['observacoes'])): ?>
        <div class="mb-6 rounded-lg bg-gray-50 border border-gray-200 px-4 py-3 text-sm text-gray-700 whitespace-pre-line"><?= htmlspecialchars((string) $pedido['observacoes']) ?></div>
        <?php endif; ?>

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
