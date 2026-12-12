<?php
require __DIR__ . '/_helpers.php';
?>
<a href="<?= htmlspecialchars($dashHref('/notas-boletins#notas')) ?>" class="group bg-white rounded-xl sm:rounded-2xl shadow-md hover:shadow-lg transition-shadow p-4 sm:p-6 border-l-4 border-emerald-500 overflow-hidden flex flex-col<?= $dashPreview ? ' pointer-events-none' : '' ?>">
    <div class="flex flex-row items-start justify-between gap-2 flex-shrink-0">
        <div class="min-w-0">
            <p class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wide leading-tight">Resultados</p>
        </div>
        <div class="w-9 h-9 sm:w-12 sm:h-12 bg-emerald-100 rounded-lg sm:rounded-xl flex items-center justify-center flex-shrink-0">
            <svg class="w-4 h-4 sm:w-6 sm:h-6 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-6m3 6V7m3 10v-4m4 6H5a2 2 0 01-2-2V5a2 2 0 012-2h14a2 2 0 012 2v12a2 2 0 01-2 2z"></path></svg>
        </div>
    </div>
    <p class="mt-3 text-xs text-gray-500">Notas e boletim</p>
    <span class="mt-auto pt-2 text-xs font-medium text-emerald-600 group-hover:text-emerald-700 transition-colors self-end">Abrir resultados &rarr;</span>
</a>
