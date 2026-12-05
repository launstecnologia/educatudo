<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
include __DIR__ . '/_topo.php';
?>
<div class="w-full space-y-4">
    <form method="get" class="bg-white rounded-xl border p-4 flex gap-4 items-end">
        <div class="flex-1">
            <label class="text-sm">Carteira</label>
            <select name="carteira_id" class="w-full border rounded-lg px-3 py-2 bg-white" onchange="this.form.submit()">
                <?php foreach (($carteiras ?? []) as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= (int)$carteira_id === (int)$c['id'] ? 'selected' : '' ?>><?= $esc($c['nome']) ?> (<?= $esc($c['status']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>
    <form method="post" action="<?= URL ?>/admin/finance/cnab/remessas/gerar" class="bg-white rounded-xl border shadow-sm overflow-hidden">
        <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
        <input type="hidden" name="carteira_id" value="<?= (int)$carteira_id ?>">
        <div class="px-5 py-3 border-b bg-gray-50 text-sm font-semibold">Títulos em rascunho</div>
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50"><tr><th class="px-3 py-2"></th><th class="px-3 py-2 text-left">Nosso Nº</th><th class="px-3 py-2 text-left">Pagador</th><th class="px-3 py-2 text-right">Valor</th></tr></thead>
            <tbody class="divide-y">
            <?php if (($titulos ?? []) === []): ?><tr><td colspan="4" class="px-3 py-6 text-gray-500">Nenhum título elegível. Crie títulos antes.</td></tr><?php endif; ?>
            <?php foreach ($titulos as $t): ?>
                <tr>
                    <td class="px-3 py-2"><input type="checkbox" name="titulo_ids[]" value="<?= (int)$t['id'] ?>" checked></td>
                    <td class="px-3 py-2"><?= $esc($t['nosso_numero']) ?></td>
                    <td class="px-3 py-2"><?= $esc($t['pagador_nome']) ?></td>
                    <td class="px-3 py-2 text-right"><?= number_format((float)$t['valor_nominal'], 2, ',', '.') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <div class="p-4 border-t flex justify-end"><button class="btn-primary-custom px-4 py-2 rounded-lg text-sm">Gerar arquivo imutável</button></div>
    </form>
</div>
