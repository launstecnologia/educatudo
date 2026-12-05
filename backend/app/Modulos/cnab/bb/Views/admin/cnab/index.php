<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$carteiras = $carteiras ?? [];
$resumo = $resumo ?? ['homologadas' => 0, 'capacidades' => []];
$ultimas_remessas = array_slice($ultimas_remessas ?? [], 0, 5);
$ultimos_retornos = array_slice($ultimos_retornos ?? [], 0, 5);
include __DIR__ . '/_topo.php';
?>
<div class="w-full space-y-6">
    <?php if ($carteiras === []): ?>
    <div class="bg-white rounded-xl shadow-lg p-6 border border-amber-100">
        <h3 class="text-lg font-semibold text-gray-900 mb-2">Configure a carteira BB</h3>
        <p class="text-sm text-gray-600 mb-4">Sem carteira não há remessa, retorno nem boleto.</p>
        <a href="<?= URL ?>/admin/finance/cnab/carteiras/nova" class="btn-primary-custom inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold">Configurar carteira</a>
    </div>
    <?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-gray-200 p-5 shadow-sm"><p class="text-sm text-gray-500">Carteiras</p><p class="text-2xl font-bold mt-1"><?= count($carteiras) ?></p></div>
        <div class="bg-white rounded-xl border border-gray-200 p-5 shadow-sm"><p class="text-sm text-gray-500">Homologadas</p><p class="text-2xl font-bold mt-1"><?= (int) ($resumo['homologadas'] ?? 0) ?></p></div>
        <div class="bg-white rounded-xl border border-gray-200 p-5 shadow-sm"><p class="text-sm text-gray-500">Inconsistências</p><p class="text-2xl font-bold mt-1"><?= (int) ($inconsistencias_abertas ?? 0) ?></p></div>
        <div class="bg-white rounded-xl border border-gray-200 p-5 shadow-sm"><p class="text-sm text-gray-500">Capacidades</p><p class="text-sm mt-2 text-gray-700">Remessa/Retorno/PDF ativos</p></div>
    </div>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b bg-gray-50 flex justify-between"><p class="text-sm font-semibold">Últimas remessas</p><a href="<?= URL ?>/admin/finance/cnab/remessas/nova" class="text-sm text-primary">Nova</a></div>
            <ul class="divide-y"><?php if ($ultimas_remessas === []): ?><li class="px-5 py-4 text-sm text-gray-500">Nenhuma</li><?php endif; ?>
            <?php foreach ($ultimas_remessas as $r): ?>
                <li class="px-5 py-3 text-sm flex justify-between"><a class="text-primary hover:underline" href="<?= URL ?>/admin/finance/cnab/remessas/<?= (int)$r['id'] ?>"><?= $esc($r['nome_arquivo']) ?></a><span><?= $esc($r['status']) ?></span></li>
            <?php endforeach; ?></ul>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b bg-gray-50 flex justify-between"><p class="text-sm font-semibold">Últimos retornos</p><a href="<?= URL ?>/admin/finance/cnab/retornos" class="text-sm text-primary">Importar</a></div>
            <ul class="divide-y"><?php if ($ultimos_retornos === []): ?><li class="px-5 py-4 text-sm text-gray-500">Nenhum</li><?php endif; ?>
            <?php foreach ($ultimos_retornos as $r): ?>
                <li class="px-5 py-3 text-sm flex justify-between"><a class="text-primary hover:underline" href="<?= URL ?>/admin/finance/cnab/retornos/<?= (int)$r['id'] ?>"><?= $esc($r['nome_arquivo']) ?></a><span><?= $esc($r['status']) ?></span></li>
            <?php endforeach; ?></ul>
        </div>
    </div>
    <?php endif; ?>
    <p class="text-xs text-gray-500">Exportar remessa ≠ transmitir ao banco. PDF do boleto só após registro confirmado no retorno.</p>
</div>
