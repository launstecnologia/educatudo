<?php
$page_header_title = 'EducaConnect';
$page_header_subtitle = 'Monitoramento de atendentes';
$page_header_icon = 'fa-solid fa-headset';
include \App\Core\ViewPaths::adminPartial('page_header_list.php');
$ec_nav = 'monitoramento';
include __DIR__ . '/_nav.php';
?>
<div class="bg-white border border-gray-200 rounded-xl overflow-hidden">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500"><tr><th class="px-4 py-2">Atendente</th><th class="px-4 py-2">Conversas abertas</th></tr></thead>
        <tbody>
        <?php foreach ($atendentes ?? [] as $item): ?>
            <tr class="border-t border-gray-100"><td class="px-4 py-2"><?= htmlspecialchars((string) $item['nome']) ?></td><td class="px-4 py-2"><?= (int) $item['abertas'] ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
