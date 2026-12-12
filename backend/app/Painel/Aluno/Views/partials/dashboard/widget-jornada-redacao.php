<?php
require __DIR__ . '/_helpers.php';
$jornadaRedacaoPendentes = $jornada_redacao_pendentes_count ?? null;
?>
<a href="<?= htmlspecialchars($dashHref('/jornada-redacao')) ?>" class="group bg-white rounded-xl sm:rounded-2xl shadow-md hover:shadow-lg transition-shadow p-4 sm:p-6 border-l-4 border-rose-500 overflow-hidden flex flex-col<?= $dashPreview ? ' pointer-events-none' : '' ?>">
    <div class="flex flex-row items-start justify-between gap-2 flex-shrink-0">
        <div class="min-w-0">
            <p class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wide leading-tight">Jornada de redação</p>
            <p class="text-xl sm:text-3xl font-bold text-gray-900 mt-0.5 sm:mt-1<?= $dashCountClass ?>" id="<?= $dashPreview ? '' : 'dash-card-redacao' ?>"><?= htmlspecialchars($dashFmtContagem($jornadaRedacaoPendentes)) ?></p>
        </div>
        <div class="w-9 h-9 sm:w-12 sm:h-12 bg-rose-100 rounded-lg sm:rounded-xl flex items-center justify-center flex-shrink-0">
            <svg class="w-4 h-4 sm:w-6 sm:h-6 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
        </div>
    </div>
    <p class="mt-3 text-xs text-gray-500">Redações disponíveis para escrever agora</p>
    <span class="mt-2 text-xs font-medium text-rose-600 group-hover:text-rose-700 transition-colors self-end">Abrir jornada &rarr;</span>
</a>
