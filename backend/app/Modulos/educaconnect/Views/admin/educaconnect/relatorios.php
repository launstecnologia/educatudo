<?php
$page_header_title = 'EducaConnect';
$page_header_subtitle = 'Relatórios';
$page_header_icon = 'fa-solid fa-chart-simple';
include \App\Core\ViewPaths::adminPartial('page_header_list.php');
$ec_nav = 'relatorios';
include __DIR__ . '/_nav.php';
?>
<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
    <section class="bg-white border border-gray-200 rounded-xl p-4">
        <p class="text-xs text-gray-500">SLA vencido na fila</p>
        <p class="text-2xl font-semibold text-gray-900"><?= (int) ($sla_vencido ?? 0) ?></p>
    </section>
    <section class="bg-white border border-gray-200 rounded-xl p-4 md:col-span-2">
        <h2 class="text-sm font-semibold mb-2">Por estado</h2>
        <ul class="text-sm space-y-1"><?php foreach ($por_estado ?? [] as $item): ?><li class="flex justify-between"><span><?= htmlspecialchars((string) $item['estado']) ?></span><span><?= (int) $item['total'] ?></span></li><?php endforeach; ?></ul>
    </section>
    <section class="bg-white border border-gray-200 rounded-xl p-4 md:col-span-3">
        <h2 class="text-sm font-semibold mb-2">Em atendimento por pessoa</h2>
        <ul class="text-sm space-y-1"><?php foreach ($por_atendente ?? [] as $item): ?><li class="flex justify-between"><span><?= htmlspecialchars((string) $item['nome']) ?></span><span><?= (int) $item['total'] ?></span></li><?php endforeach; ?></ul>
        <?php if (empty($por_atendente)): ?><p class="text-sm text-gray-500">Ninguém com conversa atribuída agora.</p><?php endif; ?>
    </section>
</div>
