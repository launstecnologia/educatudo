<?php
require __DIR__ . '/_helpers.php';
$statsLocal = is_array($stats ?? null) ? $stats : ['media_acertos' => 0];
$media = (float) ($statsLocal['media_acertos'] ?? 0);
?>
<div class="bg-white rounded-xl sm:rounded-2xl shadow-md hover:shadow-lg transition-shadow p-4 sm:p-6 border-l-4 border-amber-500 overflow-hidden flex flex-col h-full">
    <div class="flex flex-row items-start justify-between gap-2 flex-shrink-0">
        <div class="min-w-0">
            <p class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wide leading-tight">Média de acertos</p>
            <p class="text-xl sm:text-3xl font-bold text-gray-900 mt-0.5 sm:mt-1"><?= $media ?>%</p>
        </div>
        <div class="w-9 h-9 sm:w-12 sm:h-12 bg-amber-100 rounded-lg sm:rounded-xl flex items-center justify-center flex-shrink-0">
            <svg class="w-4 h-4 sm:w-6 sm:h-6 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
        </div>
    </div>
    <div class="mt-auto pt-3 sm:pt-4 w-full flex-shrink-0">
        <div class="flex justify-between text-xs mb-1">
            <span class="text-gray-500">Geral</span>
            <span class="font-semibold text-gray-600"><?= $media ?>%</span>
        </div>
        <div class="w-full bg-gray-100 rounded-full h-1.5 sm:h-2 overflow-hidden">
            <div class="bg-amber-500 h-full rounded-full transition-all duration-500" style="width: <?= min($media, 100) ?>%"></div>
        </div>
    </div>
</div>
