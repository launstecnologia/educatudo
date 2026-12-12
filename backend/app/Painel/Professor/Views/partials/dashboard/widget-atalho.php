<?php
/**
 * Card-atalho genérico do professor. Usa $widget_chave ou $atalho_meta.
 */
require __DIR__ . '/_helpers.php';

use App\Dominio\Escola\Services\MontagemDashboardService;

$meta = is_array($atalho_meta ?? null) ? $atalho_meta : null;
if ($meta === null) {
    $chaveAtalho = (string) ($widget_chave ?? '');
    $meta = MontagemDashboardService::metaAtalhoProfessor($chaveAtalho);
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
<a href="<?= htmlspecialchars($dashHref($href === '#' ? '/professor/dashboard' : $href)) ?>"
   class="group bg-white rounded-xl shadow-md hover:shadow-lg transition-shadow p-4 sm:p-5 border-l-4 <?= htmlspecialchars($borda) ?> overflow-hidden flex flex-col h-full<?= $dashPreview ? ' pointer-events-none' : '' ?>">
    <div class="flex flex-row items-start justify-between gap-2 flex-shrink-0">
        <div class="min-w-0">
            <p class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wide leading-tight"><?= htmlspecialchars($titulo) ?></p>
            <?php if ($contagem !== null): ?>
            <p class="text-xl sm:text-2xl font-bold text-gray-900 mt-0.5"><?= htmlspecialchars((string) $contagem) ?></p>
            <?php endif; ?>
        </div>
        <div class="w-9 h-9 sm:w-11 sm:h-11 <?= htmlspecialchars($bgIcone) ?> rounded-lg flex items-center justify-center flex-shrink-0">
            <i class="<?= htmlspecialchars($icone) ?> <?= htmlspecialchars($corIcone) ?> text-sm sm:text-base" aria-hidden="true"></i>
        </div>
    </div>
    <?php if ($texto !== ''): ?>
    <p class="mt-2 text-xs text-gray-500"><?= htmlspecialchars($texto) ?></p>
    <?php endif; ?>
    <span class="mt-auto pt-2 text-xs font-medium <?= htmlspecialchars($corCta) ?> group-hover:opacity-80 transition-colors self-end"><?= htmlspecialchars($cta) ?></span>
</a>
