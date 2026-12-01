<?php
/**
 * Card do dashboard do aluno: provas online que ele pode fazer agora.
 * Espera $provas_para_fazer e, se houver, $primary_color.
 */
$provasParaFazerCard = is_array($provas_para_fazer ?? null) ? $provas_para_fazer : [];
if ($provasParaFazerCard === []) {
    return;
}
$corProvaCard = (string) ($primary_color ?? '#3b82f6');
$qtdProvasCard = count($provasParaFazerCard);
?>
<section class="bg-white rounded-2xl shadow-md border border-amber-200 overflow-hidden">
    <div class="p-4 sm:p-5 border-b border-amber-100 flex items-center justify-between gap-2">
        <div class="min-w-0">
            <h2 class="text-lg font-semibold text-gray-900">Prova online</h2>
            <p class="text-xs text-gray-500 mt-0.5">
                <?= $qtdProvasCard === 1 ? 'Você tem 1 prova para fazer agora' : 'Você tem ' . (int) $qtdProvasCard . ' provas para fazer agora' ?>
            </p>
        </div>
        <a href="<?= URL ?>/aluno/provas" class="text-sm font-semibold hover:underline whitespace-nowrap" style="color: <?= htmlspecialchars($corProvaCard) ?>">Abrir →</a>
    </div>
    <ul class="p-4 sm:p-5 space-y-3">
        <?php foreach (array_slice($provasParaFazerCard, 0, 5) as $provaCard): ?>
        <li>
            <a href="<?= URL ?>/aluno/provas" class="flex items-center justify-between gap-3 rounded-xl border border-gray-100 p-3 hover:bg-amber-50 transition-colors">
                <span class="min-w-0">
                    <span class="block text-sm font-semibold text-gray-900 truncate"><?= htmlspecialchars((string) ($provaCard['titulo'] ?? 'Prova online')) ?></span>
                    <?php if (!empty($provaCard['detalhe'])): ?>
                    <span class="block text-xs text-gray-500 mt-0.5 truncate"><?= htmlspecialchars((string) $provaCard['detalhe']) ?></span>
                    <?php endif; ?>
                </span>
                <span class="shrink-0 text-xs font-semibold" style="color: <?= htmlspecialchars($corProvaCard) ?>"><?= htmlspecialchars((string) ($provaCard['acao'] ?? 'Fazer prova')) ?> →</span>
            </a>
        </li>
        <?php endforeach; ?>
    </ul>
</section>
