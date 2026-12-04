<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$logs = $logs ?? [];
$ativo = 'logs';
include __DIR__ . '/_topo.php';
?>
<div class="bg-white rounded-xl shadow-sm border border-gray-200 w-full overflow-x-auto mt-6">
    <table class="min-w-full divide-y divide-gray-200">
        <thead class="bg-gray-50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Quando</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Ação</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Resultado</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Detalhe</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-200 text-sm text-gray-700">
        <?php if ($logs === []): ?>
            <tr><td colspan="4" class="px-6 py-8 text-gray-500">Nenhum evento. Segredos não são gravados nesta lista.</td></tr>
        <?php endif; ?>
        <?php foreach ($logs as $linha): ?>
            <tr class="hover:bg-gray-50">
                <td class="px-6 py-4 whitespace-nowrap"><?= $esc($linha['created_at'] ?? '') ?></td>
                <td class="px-6 py-4"><?= $esc($linha['acao']) ?></td>
                <td class="px-6 py-4"><?= $esc($linha['resultado']) ?></td>
                <td class="px-6 py-4"><?= $esc($linha['detalhe']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
