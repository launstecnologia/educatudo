<?php
/**
 * Card-atalho genérico. Usa $widget_chave ou $atalho_meta.
 */
require __DIR__ . '/_helpers.php';

use App\Dominio\Escola\Services\MontagemDashboardService;

$meta = is_array($atalho_meta ?? null) ? $atalho_meta : null;
if ($meta === null) {
    $chaveAtalho = (string) ($widget_chave ?? '');
    $meta = MontagemDashboardService::metaAtalhoAluno($chaveAtalho);
}
if (!is_array($meta) || $meta === []) {
    return;
}

$titulo = (string) ($meta['titulo'] ?? 'Atalho');
$texto = (string) ($meta['texto'] ?? '');
$cta = (string) ($meta['cta'] ?? 'Abrir →');
$href = (string) ($meta['href'] ?? '#');
$borda = (string) ($meta['borda'] ?? 'border-slate-400');
$bgIcone = (string) ($meta['bg_icone'] ?? 'bg-slate-100');
$corIcone = (string) ($meta['cor_icone'] ?? 'text-slate-600');
$corCta = (string) ($meta['cor_cta'] ?? 'text-slate-600');
$icone = (string) ($meta['icone'] ?? 'fa-solid fa-link');
$contagem = $meta['contagem'] ?? null;
?>
<a href="<?= htmlspecialchars($dashHref($href === '#' ? '/' : $href)) ?>"
   class="group bg-white rounded-xl sm:rounded-2xl shadow-md hover:shadow-lg transition-shadow p-4 sm:p-6 border-l-4 <?= htmlspecialchars($borda) ?> overflow-hidden flex flex-col<?= $dashPreview ? ' pointer-events-none' : '' ?>">
    <div class="flex flex-row items-start justify-between gap-2 flex-shrink-0">
        <div class="min-w-0">
            <p class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wide leading-tight"><?= htmlspecialchars($titulo) ?></p>
            <?php if ($contagem !== null): ?>
            <p class="text-xl sm:text-3xl font-bold text-gray-900 mt-0.5 sm:mt-1"><?= htmlspecialchars((string) $contagem) ?></p>
            <?php endif; ?>
        </div>
        <div class="w-9 h-9 sm:w-12 sm:h-12 <?= htmlspecialchars($bgIcone) ?> rounded-lg sm:rounded-xl flex items-center justify-center flex-shrink-0">
            <i class="<?= htmlspecialchars($icone) ?> <?= htmlspecialchars($corIcone) ?> text-sm sm:text-lg" aria-hidden="true"></i>
        </div>
    </div>
    <?php if ($texto !== ''): ?>
    <p class="mt-3 text-xs text-gray-500"><?= htmlspecialchars($texto) ?></p>
    <?php endif; ?>
    <span class="mt-auto pt-2 text-xs font-medium <?= htmlspecialchars($corCta) ?> group-hover:opacity-80 transition-colors self-end"><?= htmlspecialchars($cta) ?></span>
</a>
