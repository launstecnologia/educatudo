<?php
require_once dirname(__DIR__, 2) . '/compartilhado/_ui.php';
$base = defined('URL') ? URL : '';
?>
<div class="mb-5 flex flex-wrap items-start justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-primary text-white">
            <i class="fa-solid fa-book text-lg" aria-hidden="true"></i>
        </span>
        <div>
            <h2 class="text-2xl font-bold text-gray-900">Biblioteca</h2>
            <p class="text-sm text-gray-500">Gestão do acervo e circulação de livros.</p>
        </div>
    </div>
    <button type="button"
            data-csp-click="openEmprestimoDrawer"
            class="btn-primary-custom inline-flex items-center rounded-xl px-4 py-2.5 text-sm font-semibold shadow-sm">
        <i class="fa-solid fa-plus mr-2" aria-hidden="true"></i> Novo empréstimo
    </button>
</div>
<?php if (!empty($flash_message)): ?>
    <div class="mb-4 rounded-lg px-4 py-3 text-sm <?= ($flash_type ?? '') === 'success' ? 'bg-green-50 text-green-800' : 'bg-red-50 text-red-800' ?>">
        <?= biblioteca_h($flash_message) ?>
    </div>
<?php endif; ?>
<script>
if (typeof window.openEmprestimoDrawer !== 'function') {
    window.openEmprestimoDrawer = function () {
        window.location.href = <?= json_encode($base . '/admin/biblioteca/emprestimos?novo=1', JSON_UNESCAPED_SLASHES) ?>;
    };
}
if (typeof window.closeEmprestimoDrawer !== 'function') {
    window.closeEmprestimoDrawer = function () {};
}
</script>
