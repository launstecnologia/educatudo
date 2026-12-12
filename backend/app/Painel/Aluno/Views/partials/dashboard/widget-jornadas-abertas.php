<?php
require __DIR__ . '/_helpers.php';
$jornadasAbertas = $jornadas_abertas_count ?? null;
?>
<a href="<?= htmlspecialchars($dashHref('/jornadas?status=em_andamento')) ?>" class="group bg-white rounded-xl sm:rounded-2xl shadow-md hover:shadow-lg transition-shadow p-4 sm:p-6 border-l-4 border-cyan-500 overflow-hidden flex flex-col<?= $dashPreview ? ' pointer-events-none' : '' ?>">
    <div class="flex flex-row items-start justify-between gap-2 flex-shrink-0">
        <div class="min-w-0">
            <p class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wide leading-tight">Jornadas em aberto</p>
            <p class="text-xl sm:text-3xl font-bold text-gray-900 mt-0.5 sm:mt-1<?= $dashCountClass ?>" id="<?= $dashPreview ? '' : 'dash-card-jornadas' ?>"><?= htmlspecialchars($dashFmtContagem($jornadasAbertas)) ?></p>
        </div>
        <div class="w-9 h-9 sm:w-12 sm:h-12 bg-cyan-100 rounded-lg sm:rounded-xl flex items-center justify-center flex-shrink-0">
            <svg class="w-4 h-4 sm:w-6 sm:h-6 text-cyan-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path></svg>
        </div>
    </div>
    <p class="mt-3 text-xs text-gray-500">Jornadas abertas para realizar agora</p>
    <span class="mt-2 text-xs font-medium text-cyan-600 group-hover:text-cyan-700 transition-colors self-end">Abrir jornadas &rarr;</span>
</a>
