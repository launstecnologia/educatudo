<?php
require __DIR__ . '/_helpers.php';
$naoVistos = is_array($mural_recados_nao_vistos ?? null) ? $mural_recados_nao_vistos : [];
$qtd = count($naoVistos);
if ($dashPreview && $qtd === 0) {
    $qtd = 2;
}
if ($qtd <= 0) {
    return;
}
?>
<div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-4 sm:px-6 sm:py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3<?= $dashPreview ? ' pointer-events-none' : '' ?>">
    <div class="min-w-0">
        <p class="text-sm font-semibold text-amber-900 flex items-center gap-2">
            <span aria-hidden="true">📌</span>
            Recado na tela inicial
        </p>
        <p class="text-sm text-amber-800 mt-1">
            <?php if ($qtd === 1): ?>
                Existe <strong>1 recado novo</strong> para você no mural.
            <?php else: ?>
                Existem <strong><?= (int) $qtd ?> recados novos</strong> para você no mural.
            <?php endif; ?>
        </p>
    </div>
    <?php if (!$dashPreview): ?>
    <a href="<?= URL ?>/mural-recados"
       class="inline-flex items-center justify-center px-4 py-2 rounded-lg text-sm font-semibold text-white shrink-0"
       style="background-color: <?= htmlspecialchars($dashPrimaryHex) ?>">
        Visualizar
    </a>
    <?php else: ?>
    <span class="inline-flex items-center justify-center px-4 py-2 rounded-lg text-sm font-semibold text-white shrink-0"
          style="background-color: <?= htmlspecialchars($dashPrimaryHex) ?>">Visualizar</span>
    <?php endif; ?>
</div>
