<?php
require __DIR__ . '/_helpers.php';
$statsLocal = is_array($stats ?? null) ? $stats : ['total_exercicios_realizados' => 0];
$limites = is_array($limites_diarios ?? null) ? $limites_diarios : [];
$exerc_usado = $limites['exercicios']['usado'] ?? 0;
$exerc_limite = $limites['exercicios']['limite'] ?? 10;
$exerc_percentual = min(($exerc_usado / max($exerc_limite, 1)) * 100, 100);
?>
<div class="bg-white rounded-xl sm:rounded-2xl shadow-md hover:shadow-lg transition-shadow p-4 sm:p-6 border-l-4 overflow-hidden flex flex-col h-full" style="border-left-color: <?= htmlspecialchars($dashPrimaryHex) ?>">
    <div class="flex flex-row items-start justify-between gap-2 flex-shrink-0">
        <div class="min-w-0">
            <p class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wide leading-tight">Exercícios</p>
            <p class="text-xl sm:text-3xl font-bold text-gray-900 mt-0.5 sm:mt-1"><?= (int) ($statsLocal['total_exercicios_realizados'] ?? 0) ?></p>
        </div>
        <div class="w-9 h-9 sm:w-12 sm:h-12 rounded-lg sm:rounded-xl flex items-center justify-center flex-shrink-0" style="background-color: <?= htmlspecialchars($dashPrimaryHex) ?>20">
            <svg class="w-4 h-4 sm:w-6 sm:h-6" style="color: <?= htmlspecialchars($dashPrimaryHex) ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        </div>
    </div>
    <div class="mt-auto pt-3 sm:pt-4 w-full flex-shrink-0">
        <div class="flex justify-between text-xs mb-1">
            <span class="text-gray-500">Hoje</span>
            <span class="font-semibold <?= $exerc_usado >= $exerc_limite ? 'text-red-600' : 'text-gray-600' ?>"><?= (int) $exerc_usado ?>/<?= (int) $exerc_limite ?></span>
        </div>
        <div class="w-full bg-gray-100 rounded-full h-1.5 sm:h-2 overflow-hidden">
            <div class="h-full rounded-full transition-all duration-500" style="width: <?= $exerc_percentual ?>%; background-color: <?= htmlspecialchars($dashPrimaryHex) ?>"></div>
        </div>
    </div>
</div>
