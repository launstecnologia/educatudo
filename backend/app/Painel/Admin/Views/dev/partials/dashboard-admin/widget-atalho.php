<?php
use App\Dominio\Escola\Services\MontagemDashboardService;

$meta = is_array($atalho_meta ?? null) ? $atalho_meta : MontagemDashboardService::metaAtalhoAdmin((string) ($widget_chave ?? ''));
if (!is_array($meta) || $meta === []) {
    return;
}

$titulo = (string) ($meta['titulo'] ?? 'Atalho');
$texto = (string) ($meta['texto'] ?? '');
$cta = (string) ($meta['cta'] ?? 'Abrir →');
$borda = (string) ($meta['borda'] ?? 'border-slate-400');
$bgIcone = (string) ($meta['bg_icone'] ?? 'bg-slate-100');
$corIcone = (string) ($meta['cor_icone'] ?? 'text-slate-600');
$corCta = (string) ($meta['cor_cta'] ?? 'text-slate-600');
$icone = (string) ($meta['icone'] ?? 'fa-solid fa-link');
$preview = !empty($dashboard_preview);
$href = URL . (string) ($meta['href'] ?? '/admin/dashboard');
?>
<a href="<?= $preview ? '#' : htmlspecialchars($href) ?>"
   class="group bg-white rounded-xl shadow-md hover:shadow-lg transition-shadow p-4 border-l-4 <?= htmlspecialchars($borda) ?> overflow-hidden flex flex-col h-full<?= $preview ? ' pointer-events-none' : '' ?>">
    <div class="flex flex-row items-start justify-between gap-2 flex-shrink-0">
        <div class="min-w-0">
            <p class="text-xs font-medium text-gray-500 uppercase tracking-wide leading-tight"><?= htmlspecialchars($titulo) ?></p>
        </div>
        <div class="w-10 h-10 <?= htmlspecialchars($bgIcone) ?> rounded-lg flex items-center justify-center flex-shrink-0">
            <i class="<?= htmlspecialchars($icone) ?> <?= htmlspecialchars($corIcone) ?>" aria-hidden="true"></i>
        </div>
    </div>
    <?php if ($texto !== ''): ?>
    <p class="mt-2 text-xs text-gray-500"><?= htmlspecialchars($texto) ?></p>
    <?php endif; ?>
    <span class="mt-auto pt-2 text-xs font-medium <?= htmlspecialchars($corCta) ?> self-end"><?= htmlspecialchars($cta) ?></span>
</a>
