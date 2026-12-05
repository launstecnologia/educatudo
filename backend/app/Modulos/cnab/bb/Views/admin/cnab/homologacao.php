<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
include __DIR__ . '/_topo.php';
$painel = $painel ?? ['itens' => [], 'evidencias' => [], 'pode_homologar' => false];
?>
<div class="w-full space-y-6">
    <form method="get" class="bg-white rounded-xl border p-4">
        <label class="text-sm">Carteira</label>
        <select name="carteira_id" class="border rounded-lg px-3 py-2 bg-white" onchange="this.form.submit()">
            <?php foreach (($carteiras ?? []) as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= (int)$carteira_id === (int)$c['id'] ? 'selected' : '' ?>><?= $esc($c['nome']) ?> (<?= $esc($c['status']) ?>)</option>
            <?php endforeach; ?>
        </select>
    </form>

    <?php if ($carteira_id > 0): ?>
    <div class="bg-white rounded-xl border shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b bg-gray-50 text-sm font-semibold">Checklist (validador estrutural ≠ homologação)</div>
        <ul class="divide-y">
        <?php foreach ($painel['itens'] as $item): ?>
            <li class="px-5 py-4 flex flex-wrap gap-4 justify-between items-center">
                <div>
                    <p class="text-sm font-medium"><?= $esc($item['label']) ?></p>
                    <p class="text-xs text-gray-500"><?= !empty($item['concluido']) ? 'Concluído' : 'Pendente' ?><?= !empty($item['obrigatorio']) ? ' · obrigatório' : '' ?></p>
                </div>
                <form method="post" action="<?= URL ?>/admin/finance/cnab/homologacao/item" class="flex gap-2 items-center">
                    <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
                    <input type="hidden" name="carteira_id" value="<?= (int)$carteira_id ?>">
                    <input type="hidden" name="chave" value="<?= $esc($item['chave']) ?>">
                    <label class="text-sm"><input type="checkbox" name="concluido" value="1" <?= !empty($item['concluido']) ? 'checked' : '' ?>> OK</label>
                    <button class="px-3 py-1.5 border rounded-lg text-sm">Salvar</button>
                </form>
            </li>
        <?php endforeach; ?>
        </ul>
    </div>

    <div class="bg-white rounded-xl shadow-lg p-6 space-y-4">
        <h3 class="text-sm font-semibold">Anexar evidência</h3>
        <form method="post" action="<?= URL ?>/admin/finance/cnab/homologacao/evidencia" enctype="multipart/form-data" class="flex flex-wrap gap-3 items-end">
            <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
            <input type="hidden" name="carteira_id" value="<?= (int)$carteira_id ?>">
            <select name="chave" class="border rounded-lg px-3 py-2 bg-white text-sm">
                <?php foreach ($painel['itens'] as $item): ?>
                <option value="<?= $esc($item['chave']) ?>"><?= $esc($item['chave']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="file" name="arquivo" required class="text-sm">
            <button class="btn-primary-custom px-4 py-2 rounded-lg text-sm">Enviar</button>
        </form>
        <ul class="text-sm text-gray-600 list-disc pl-5">
            <?php foreach ($painel['evidencias'] as $ev): ?>
            <li><?= $esc($ev['item_chave']) ?> · <?= $esc($ev['nome_arquivo']) ?> · <?= $esc(substr($ev['hash_sha256'],0,12)) ?>…</li>
            <?php endforeach; ?>
        </ul>
        <form method="post" action="<?= URL ?>/admin/finance/cnab/homologacao/aprovar">
            <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
            <input type="hidden" name="carteira_id" value="<?= (int)$carteira_id ?>">
            <button class="btn-primary-custom px-4 py-2 rounded-lg text-sm" <?= empty($painel['pode_homologar']) ? 'disabled' : '' ?>
                    data-csp-confirm="Homologar carteira com as evidências anexadas?">Homologar carteira</button>
        </form>
    </div>
    <?php endif; ?>
</div>
