<?php
$perfil = $preview_perfil ?? ['chave' => 'aluno', 'label' => 'Aluno', 'descricao' => ''];
$chave = (string) ($perfil['chave'] ?? 'aluno');
$base = rtrim((string) (defined('URL') ? URL : ''), '/');
$voltarUrl = $base . '/admin/educashop';
$perfis = [
    'aluno' => ['label' => 'Aluno', 'icone' => 'fa-user-graduate'],
    'professor' => ['label' => 'Professor', 'icone' => 'fa-chalkboard-user'],
    'pais' => ['label' => 'Pais', 'icone' => 'fa-people-roof'],
];
?>
<?php include __DIR__ . '/_nav.php'; ?>

<div class="mb-5 rounded-2xl border border-indigo-200 bg-indigo-50 px-4 py-3 sm:px-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <p class="text-sm font-semibold text-indigo-900">
                Pré-visualização — visão de <?= htmlspecialchars((string) ($perfil['label'] ?? 'Aluno')) ?>
            </p>
            <p class="text-xs text-indigo-700 mt-0.5">
                <?= htmlspecialchars((string) ($perfil['descricao'] ?? '')) ?>
                Compra e carrinho ficam desabilitados neste modo.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <?php foreach ($perfis as $pChave => $pMeta): ?>
            <a href="<?= htmlspecialchars($base . '/admin/educashop/vitrine?perfil=' . urlencode($pChave)) ?>"
               class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-semibold transition-colors <?= $chave === $pChave ? 'bg-indigo-600 text-white' : 'bg-white text-indigo-700 border border-indigo-200 hover:bg-indigo-100' ?>">
                <i class="fa-solid <?= htmlspecialchars($pMeta['icone']) ?>" aria-hidden="true"></i>
                <?= htmlspecialchars($pMeta['label']) ?>
            </a>
            <?php endforeach; ?>
            <a href="<?= htmlspecialchars($voltarUrl) ?>" class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-semibold bg-white text-gray-700 border border-gray-200 hover:bg-gray-50">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                Voltar
            </a>
        </div>
    </div>
</div>

<div class="rounded-2xl border border-gray-200 bg-slate-50 p-4 sm:p-6 shadow-inner">
    <?php if (!empty($preview_produto)): ?>
        <?php
        $produto = $preview_produto;
        $preview_somente_leitura = true;
        $preview_perfil_chave = $chave;
        include dirname(__DIR__, 2) . '/aluno/educashop/produto.php';
        ?>
    <?php else: ?>
        <?php
        $preview_somente_leitura = true;
        $preview_perfil_chave = $chave;
        include dirname(__DIR__, 2) . '/aluno/educashop/vitrine.php';
        ?>
    <?php endif; ?>
</div>
