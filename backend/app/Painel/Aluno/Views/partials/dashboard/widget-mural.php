<?php
require __DIR__ . '/_helpers.php';
$muralNaoLidos = $mural_recados_nao_lidos_count ?? null;
?>
<a href="<?= htmlspecialchars($dashHref('/mural-recados')) ?>" class="group bg-white rounded-xl sm:rounded-2xl shadow-md hover:shadow-lg transition-shadow p-4 sm:p-6 border-l-4 border-amber-500 overflow-hidden flex flex-col<?= $dashPreview ? ' pointer-events-none' : '' ?>">
    <div class="flex flex-row items-start justify-between gap-2 flex-shrink-0">
        <div class="min-w-0">
            <p class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wide leading-tight">Mural de recados</p>
            <p class="text-xl sm:text-3xl font-bold text-gray-900 mt-0.5 sm:mt-1<?= $dashCountClass ?>" id="<?= $dashPreview ? '' : 'dash-card-mural' ?>"><?= htmlspecialchars($dashFmtContagem($muralNaoLidos)) ?></p>
        </div>
        <div class="w-9 h-9 sm:w-12 sm:h-12 bg-amber-100 rounded-lg sm:rounded-xl flex items-center justify-center flex-shrink-0">
            <svg class="w-4 h-4 sm:w-6 sm:h-6 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h6m-8 8h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
        </div>
    </div>
    <p class="mt-3 text-xs text-gray-500">Recados que você ainda não leu</p>
    <span class="mt-2 text-xs font-medium text-amber-600 group-hover:text-amber-700 transition-colors self-end">Abrir mural &rarr;</span>
</a>
