<?php
require __DIR__ . '/_helpers.php';
$aulas_online = is_array($aulas_online ?? null) ? $aulas_online : [];
if ($dashPreview && empty($aulas_online)) {
    $aulas_online = [[
        'id' => 0,
        'titulo' => 'Aula ao vivo (exemplo)',
        'plataforma' => 'Zoom',
        'inicio_em' => date('Y-m-d H:i:s', time() - 300),
        'fim_em' => date('Y-m-d H:i:s', time() + 3600),
    ]];
}
if (empty($aulas_online)) {
    return;
}
?>
<div class="bg-white rounded-2xl shadow-md overflow-hidden">
    <div class="p-5 sm:p-6 border-b border-gray-100 flex items-center justify-between">
        <div class="flex items-center gap-2">
            <span class="text-xl sm:text-2xl" aria-hidden="true">🎥</span>
            <div>
                <h2 class="text-lg sm:text-xl font-semibold text-gray-900">Aulas online</h2>
                <p class="text-xs sm:text-sm text-gray-500">Aulas ao vivo agora ou agendadas para você.</p>
            </div>
        </div>
        <?php if (!$dashPreview): ?>
        <a href="<?= URL ?>/aluno/aulas-online" class="text-sm font-medium text-rose-600 hover:underline">Ver todas</a>
        <?php endif; ?>
    </div>
    <div class="p-5 sm:p-6 space-y-3">
        <?php foreach ($aulas_online as $aula): ?>
            <?php
                $inicioTs = !empty($aula['inicio_em']) ? strtotime((string) $aula['inicio_em']) : false;
                $fimTs = !empty($aula['fim_em']) ? strtotime((string) $aula['fim_em']) : false;
                $nowTs = time();
                $iniciou = $inicioTs !== false && $nowTs >= $inicioTs;
                $encerrou = $fimTs !== false && $nowTs > $fimTs;
                $aoVivo = $iniciou && !$encerrou;
            ?>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border rounded-xl p-4 <?= $aoVivo ? 'bg-rose-50 border-rose-200' : 'bg-gray-50 border-gray-100' ?>">
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <?php if ($aoVivo): ?>
                            <span class="inline-flex items-center gap-1 text-xs font-semibold text-rose-700 bg-rose-100 px-2 py-0.5 rounded-full">
                                <span class="w-2 h-2 bg-rose-600 rounded-full animate-pulse"></span> Ao vivo
                            </span>
                        <?php else: ?>
                            <span class="text-xs font-semibold text-blue-700 bg-blue-100 px-2 py-0.5 rounded-full">Agendada</span>
                        <?php endif; ?>
                        <?php if (!empty($aula['plataforma'])): ?>
                            <span class="text-xs text-gray-500"><?= htmlspecialchars((string) $aula['plataforma']) ?></span>
                        <?php endif; ?>
                    </div>
                    <p class="font-medium text-gray-900 truncate mt-1"><?= htmlspecialchars((string) ($aula['titulo'] ?? 'Aula online')) ?></p>
                    <?php if ($inicioTs !== false): ?>
                        <p class="text-xs text-gray-500"><?= $aoVivo ? 'Começou' : 'Início' ?>: <?= date('d/m/Y H:i', $inicioTs) ?></p>
                    <?php endif; ?>
                </div>
                <?php if (!$dashPreview): ?>
                <a href="<?= URL ?>/aluno/aulas-online/<?= (int) ($aula['id'] ?? 0) ?>"
                   class="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg text-sm font-medium text-white shadow-sm shrink-0 <?= $aoVivo ? 'bg-rose-600 hover:bg-rose-700' : 'bg-gray-700 hover:bg-gray-800' ?>">
                    <?= $aoVivo ? 'Entrar agora' : 'Ver aula' ?>
                </a>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
