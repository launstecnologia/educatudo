<?php
require __DIR__ . '/_helpers.php';
$statsLocal = is_array($stats ?? null) ? $stats : ['total_redacoes' => 0];
$limites = is_array($limites_diarios ?? null) ? $limites_diarios : [];
$red_usado = ($limites['tema']['usado'] ?? 0) + ($limites['correcao']['usado'] ?? 0);
$red_limite = ($limites['tema']['limite'] ?? 3) + ($limites['correcao']['limite'] ?? 5);
$red_percentual = min(($red_usado / max($red_limite, 1)) * 100, 100);
?>
<div class="bg-white rounded-xl sm:rounded-2xl shadow-md hover:shadow-lg transition-shadow p-4 sm:p-6 border-l-4 border-green-500 overflow-hidden flex flex-col h-full">
    <div class="flex flex-row items-start justify-between gap-2 flex-shrink-0">
        <div class="min-w-0">
            <p class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wide leading-tight">Redações</p>
            <p class="text-xl sm:text-3xl font-bold text-gray-900 mt-0.5 sm:mt-1"><?= (int) ($statsLocal['total_redacoes'] ?? 0) ?></p>
        </div>
        <div class="w-9 h-9 sm:w-12 sm:h-12 bg-green-100 rounded-lg sm:rounded-xl flex items-center justify-center flex-shrink-0">
            <svg class="w-4 h-4 sm:w-6 sm:h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
        </div>
    </div>
    <div class="mt-auto pt-3 sm:pt-4 w-full flex-shrink-0">
        <div class="flex justify-between text-xs mb-1">
            <span class="text-gray-500">Hoje</span>
            <span class="font-semibold <?= $red_usado >= $red_limite ? 'text-red-600' : 'text-gray-600' ?>"><?= (int) $red_usado ?>/<?= (int) $red_limite ?></span>
        </div>
        <div class="w-full bg-gray-100 rounded-full h-1.5 sm:h-2 overflow-hidden">
            <div class="bg-green-500 h-full rounded-full transition-all duration-500" style="width: <?= $red_percentual ?>%"></div>
        </div>
    </div>
</div>
