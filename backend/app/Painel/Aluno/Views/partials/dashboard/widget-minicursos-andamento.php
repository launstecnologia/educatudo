<?php
require __DIR__ . '/_helpers.php';
$minicursos = is_array($minicursos_andamento ?? null) ? $minicursos_andamento : [];
if ($dashPreview && empty($minicursos)) {
    $minicursos = [
        ['titulo' => 'Informática básica', 'progresso' => 40],
        ['titulo' => 'Leitura e escrita', 'progresso' => 15],
    ];
}
if (empty($minicursos)) {
    return;
}
?>
<div class="bg-white rounded-2xl shadow-md overflow-hidden<?= $dashPreview ? ' pointer-events-none' : '' ?>">
    <div class="p-5 sm:p-6 border-b border-gray-100 flex items-center justify-between gap-3">
        <div>
            <h2 class="text-lg sm:text-xl font-semibold text-gray-900">MiniCursos em andamento</h2>
            <p class="text-xs sm:text-sm text-gray-500">Continue de onde parou.</p>
        </div>
        <?php if (!$dashPreview): ?>
        <a href="<?= URL ?>/minicursos" class="text-sm font-medium hover:underline" style="color: <?= htmlspecialchars($dashPrimaryHex) ?>">Ver todos</a>
        <?php endif; ?>
    </div>
    <div class="p-5 sm:p-6 space-y-3">
        <?php foreach ($minicursos as $curso): ?>
            <?php
            $titulo = (string) ($curso['titulo'] ?? 'MiniCurso');
            $progresso = min(100, max(0, (float) ($curso['progresso'] ?? 0)));
            $url = (string) ($curso['url'] ?? '/minicursos');
            ?>
            <div class="border border-gray-100 rounded-xl p-4 bg-gray-50/80">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-medium text-gray-900 truncate"><?= htmlspecialchars($titulo) ?></p>
                        <p class="text-xs text-gray-500 mt-1"><?= (int) round($progresso) ?>% concluído</p>
                    </div>
                    <?php if (!$dashPreview): ?>
                    <a href="<?= htmlspecialchars(URL . $url) ?>" class="text-xs font-semibold shrink-0" style="color: <?= htmlspecialchars($dashPrimaryHex) ?>">Continuar →</a>
                    <?php else: ?>
                    <span class="text-xs font-semibold shrink-0" style="color: <?= htmlspecialchars($dashPrimaryHex) ?>">Continuar →</span>
                    <?php endif; ?>
                </div>
                <div class="mt-3 w-full bg-gray-200 rounded-full h-1.5 overflow-hidden">
                    <div class="h-full rounded-full" style="width: <?= $progresso ?>%; background-color: <?= htmlspecialchars($dashPrimaryHex) ?>"></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
