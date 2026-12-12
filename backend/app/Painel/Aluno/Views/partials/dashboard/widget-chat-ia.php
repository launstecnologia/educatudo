<?php
require __DIR__ . '/_helpers.php';
$statsLocal = is_array($stats ?? null) ? $stats : ['total_interacoes_chat' => 0];
$limites = is_array($limites_diarios ?? null) ? $limites_diarios : [];
$chat_usado = $limites['chat']['usado'] ?? 0;
$chat_limite = $limites['chat']['limite'] ?? 10;
$chat_percentual = min(($chat_usado / max($chat_limite, 1)) * 100, 100);
$iaNome = \App\Core\LayoutHelper::getIaName();
?>
<div class="bg-white rounded-xl sm:rounded-2xl shadow-md hover:shadow-lg transition-shadow p-4 sm:p-6 border-l-4 border-purple-500 overflow-hidden flex flex-col h-full">
    <div class="flex flex-row items-start justify-between gap-2 flex-shrink-0">
        <div class="min-w-0">
            <p class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wide leading-tight break-words">Chat (<?= htmlspecialchars($iaNome) ?>)</p>
            <p class="text-xl sm:text-3xl font-bold text-gray-900 mt-0.5 sm:mt-1"><?= (int) ($statsLocal['total_interacoes_chat'] ?? 0) ?></p>
        </div>
        <div class="w-9 h-9 sm:w-12 sm:h-12 bg-purple-100 rounded-lg sm:rounded-xl flex items-center justify-center flex-shrink-0">
            <svg class="w-4 h-4 sm:w-6 sm:h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path></svg>
        </div>
    </div>
    <div class="mt-auto pt-3 sm:pt-4 w-full flex-shrink-0">
        <div class="flex justify-between text-xs mb-1">
            <span class="text-gray-500">Hoje</span>
            <span class="font-semibold <?= $chat_usado >= $chat_limite ? 'text-red-600' : 'text-gray-600' ?>"><?= (int) $chat_usado ?>/<?= (int) $chat_limite ?></span>
        </div>
        <div class="w-full bg-gray-100 rounded-full h-1.5 sm:h-2 overflow-hidden">
            <div class="bg-purple-500 h-full rounded-full transition-all duration-500" style="width: <?= $chat_percentual ?>%"></div>
        </div>
    </div>
</div>
