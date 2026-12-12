<?php
require __DIR__ . '/_helpers.php';
$dashboard_sliders = is_array($dashboard_sliders ?? null) ? $dashboard_sliders : [];
if ($dashPreview && empty($dashboard_sliders)) {
    ?>
    <div class="relative w-full overflow-hidden rounded-xl bg-gradient-to-r from-indigo-100 via-purple-50 to-pink-100 flex items-center justify-center" style="aspect-ratio: 21 / 9;">
        <p class="text-sm font-medium text-indigo-700">Slider (prévia)</p>
    </div>
    <?php
    return;
}
if (empty($dashboard_sliders)) {
    return;
}
$sliderModuleRoutes = [
    'educahits' => '/educa-hits',
    'redacoes' => '/redacoes',
    'exercicios' => '/exercicios',
    'jornadas' => '/jornadas',
    'simulados' => '/simulados',
    'notas' => '/notas',
    'boletim' => '/boletim',
];
$sliderModulosDescontinuados = ['chat_tudinha', 'chat_tudinha_2'];
$sliderDomId = $dashPreview ? 'dashboard-slider-preview' : 'dashboard-slider';
?>
<div id="<?= htmlspecialchars($sliderDomId) ?>" class="dashboard-slider-loading relative w-full overflow-hidden rounded-xl bg-gradient-to-r from-gray-100 via-gray-50 to-gray-100" style="aspect-ratio: 21 / 9;">
    <?php foreach ($dashboard_sliders as $idx => $slide): ?>
        <?php
        $link = trim((string) ($slide['link_url'] ?? ''));
        $actionType = trim((string) ($slide['action_type'] ?? 'external'));
        $moduleKey = trim((string) ($slide['module_key'] ?? ''));
        if ($dashPreview) {
            $link = '';
        } elseif ($actionType === 'module' && in_array($moduleKey, $sliderModulosDescontinuados, true)) {
            $link = '';
        } elseif ($actionType === 'module' && $moduleKey !== '' && isset($sliderModuleRoutes[$moduleKey])) {
            $link = URL . $sliderModuleRoutes[$moduleKey];
        }
        if ($link !== '' && (preg_match('#/chat(?:\\?|$)#', $link) || str_ends_with(rtrim(parse_url($link, PHP_URL_PATH) ?: '', '/'), '/chat'))) {
            $link = '';
        }
        $imgUrl = trim((string) ($slide['image_url'] ?? ''));
        $isFirstSlide = $idx === 0;
        $imgAttrs = 'class="dashboard-slide-img w-full h-full object-cover object-center block opacity-0 transition-opacity duration-300" alt="' . htmlspecialchars((string) ($slide['title'] ?? 'Slide')) . '" decoding="async"';
        if ($isFirstSlide) {
            $imgAttrs .= ' fetchpriority="high" src="' . htmlspecialchars($imgUrl) . '"';
        } else {
            $imgAttrs .= ' loading="lazy" data-src="' . htmlspecialchars($imgUrl) . '" src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7"';
        }
        $imgTag = '<img ' . $imgAttrs . ' onload="this.classList.add(\'opacity-100\');var s=document.getElementById(\'' . htmlspecialchars($sliderDomId) . '\');if(s){s.classList.remove(\'dashboard-slider-loading\');var k=s.querySelector(\'.dashboard-slider-skeleton\');if(k){k.style.display=\'none\';}if(this.naturalWidth&&this.naturalHeight){s.style.aspectRatio=this.naturalWidth+\' / \'+this.naturalHeight;}}">';
        ?>
        <div class="dashboard-slide transition-opacity duration-500 absolute inset-0 <?= $idx === 0 ? 'block opacity-100 z-10' : 'hidden opacity-0 z-0' ?>" data-slide-index="<?= (int) $idx ?>">
            <?php if ($link !== ''): ?>
                <a href="<?= htmlspecialchars($link) ?>" target="_blank" rel="noopener noreferrer" class="block w-full h-full">
                    <?= $imgTag ?>
                </a>
            <?php else: ?>
                <?= $imgTag ?>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    <div class="dashboard-slider-skeleton pointer-events-none absolute inset-0 flex items-center justify-center bg-gradient-to-r from-gray-100 via-gray-50 to-gray-100">
        <svg class="w-10 h-10 text-gray-300 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
        </svg>
    </div>
    <?php if (count($dashboard_sliders) > 1 && !$dashPreview): ?>
    <button type="button" id="slider-prev" class="absolute left-3 top-1/2 -translate-y-1/2 z-20 bg-black/40 text-white w-9 h-9 rounded-full hover:bg-black/55">‹</button>
    <button type="button" id="slider-next" class="absolute right-3 top-1/2 -translate-y-1/2 z-20 bg-black/40 text-white w-9 h-9 rounded-full hover:bg-black/55">›</button>
    <div class="absolute bottom-3 left-1/2 -translate-x-1/2 z-20 flex items-center gap-2">
        <?php foreach ($dashboard_sliders as $idx => $slide): ?>
        <button type="button" class="slider-dot w-2.5 h-2.5 rounded-full <?= $idx === 0 ? 'bg-white' : 'bg-white/55' ?>" data-dot="<?= (int) $idx ?>"></button>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
