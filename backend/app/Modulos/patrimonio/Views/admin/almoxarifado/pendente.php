<?php
$almox_subtitulo = 'Estoque de materiais de consumo da escola.';
require __DIR__ . '/_topo.php';
$arquivo = ($esquema ?? '') === 'sem_modulo'
    ? '2026_07_02_inventory_patrimony.sql e 2026_12_09_almoxarifado_unidades.sql'
    : '2026_12_09_almoxarifado_unidades.sql';
?>
<div class="p-5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-sm">
    <p class="font-semibold mb-1"><i class="fa-solid fa-triangle-exclamation mr-2"></i>O banco desta escola ainda não foi atualizado.</p>
    <p>Rode a(s) migration(s) <code class="px-1 rounded bg-amber-100"><?= almox_h($arquivo) ?></code> pelo painel Master para liberar o Almoxarifado.</p>
</div>
