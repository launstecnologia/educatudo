<?php
$path = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
$base = rtrim((string) (defined('URL') ? URL : ''), '/');
$links = [
    ['path' => '/admin/educashop', 'exact' => true, 'label' => 'Visão geral', 'icone' => 'fa-table-cells-large'],
    ['path' => '/admin/educashop/pdv', 'exact' => false, 'label' => 'PDV', 'icone' => 'fa-cash-register'],
    ['path' => '/admin/educashop/produtos', 'exact' => false, 'label' => 'Produtos', 'icone' => 'fa-box'],
    ['path' => '/admin/educashop/pedidos', 'exact' => false, 'label' => 'Pedidos', 'icone' => 'fa-receipt'],
    ['path' => '/admin/educashop/financeiro', 'exact' => false, 'label' => 'Financeiro', 'icone' => 'fa-wallet'],
    ['path' => '/admin/educashop/config', 'exact' => false, 'label' => 'Configurações', 'icone' => 'fa-gear'],
];
$ativoCls = 'bg-primary text-white shadow-sm';
$inativoCls = 'text-gray-600 hover:bg-gray-100';
$itemCls = 'inline-flex items-center gap-2 rounded-full px-3.5 py-2 text-sm font-medium transition-colors';
?>
<div class="mb-5 flex flex-wrap items-start justify-between gap-4">
    <div class="flex items-center gap-3 min-w-0">
        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-primary text-white">
            <i class="fa-solid fa-store text-lg" aria-hidden="true"></i>
        </span>
        <div class="min-w-0">
            <h2 class="text-2xl font-bold text-gray-900">EducaShop</h2>
            <p class="text-sm text-gray-500">Loja escolar — produtos, estoque, carrinho e pedidos.</p>
        </div>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <div class="relative" data-educashop-preview-menu>
            <button type="button"
                    data-educashop-preview-toggle
                    class="inline-flex items-center rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 shadow-sm hover:bg-gray-50"
                    aria-haspopup="true"
                    aria-expanded="false">
                <i class="fa-solid fa-eye mr-2" aria-hidden="true"></i>
                Visualizar loja
                <i class="fa-solid fa-chevron-down ml-2 text-xs text-gray-400" aria-hidden="true"></i>
            </button>
            <div data-educashop-preview-dropdown
                 class="hidden absolute right-0 z-30 mt-2 w-56 rounded-xl border border-gray-200 bg-white py-1 shadow-lg"
                 role="menu">
                <a href="<?= htmlspecialchars($base . '/admin/educashop/vitrine?perfil=aluno') ?>"
                   class="flex items-center gap-2 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50" role="menuitem">
                    <i class="fa-solid fa-user-graduate w-4 text-gray-400" aria-hidden="true"></i>
                    Como aluno
                </a>
                <a href="<?= htmlspecialchars($base . '/admin/educashop/vitrine?perfil=professor') ?>"
                   class="flex items-center gap-2 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50" role="menuitem">
                    <i class="fa-solid fa-chalkboard-user w-4 text-gray-400" aria-hidden="true"></i>
                    Como professor
                </a>
                <a href="<?= htmlspecialchars($base . '/admin/educashop/vitrine?perfil=pais') ?>"
                   class="flex items-center gap-2 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50" role="menuitem">
                    <i class="fa-solid fa-people-roof w-4 text-gray-400" aria-hidden="true"></i>
                    Como pais
                </a>
            </div>
        </div>
        <?php if (str_contains($path, '/admin/educashop/produtos')): ?>
        <button type="button" data-open-produto-drawer class="btn-primary-custom inline-flex items-center rounded-xl px-4 py-2.5 text-sm font-semibold shadow-sm">
            <i class="fa-solid fa-plus mr-2" aria-hidden="true"></i> Novo produto
        </button>
        <?php else: ?>
        <a href="<?= htmlspecialchars($base . '/admin/educashop/produtos?novo=1') ?>" class="btn-primary-custom inline-flex items-center rounded-xl px-4 py-2.5 text-sm font-semibold shadow-sm">
            <i class="fa-solid fa-plus mr-2" aria-hidden="true"></i> Novo produto
        </a>
        <?php endif; ?>
    </div>
</div>
<script>
(function () {
    var root = document.querySelector('[data-educashop-preview-menu]');
    if (!root) return;
    var toggle = root.querySelector('[data-educashop-preview-toggle]');
    var dropdown = root.querySelector('[data-educashop-preview-dropdown]');
    if (!toggle || !dropdown) return;
    toggle.addEventListener('click', function (e) {
        e.stopPropagation();
        var open = dropdown.classList.toggle('hidden') === false;
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.addEventListener('click', function () {
        dropdown.classList.add('hidden');
        toggle.setAttribute('aria-expanded', 'false');
    });
})();
</script>

<div class="relative z-20 mb-6 flex flex-wrap gap-1 pb-1">
    <?php foreach ($links as $l):
        $href = $base . $l['path'];
        $ativo = !empty($l['exact'])
            ? (bool) preg_match('#/admin/educashop/?$#', $path)
            : str_contains($path, $l['path']);
    ?>
    <a href="<?= htmlspecialchars($href) ?>" class="<?= $itemCls ?> <?= $ativo ? $ativoCls : $inativoCls ?>">
        <i class="fa-solid <?= htmlspecialchars($l['icone']) ?> text-xs" aria-hidden="true"></i>
        <?= htmlspecialchars($l['label']) ?>
    </a>
    <?php endforeach; ?>
</div>
