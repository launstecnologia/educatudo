<?php
/** Paginação padrão (admin/exams/index.php). Variáveis: $pagination, $em_rota */
$pag = $pagination ?? [];
$total = (int) ($pag['total'] ?? 0);
$perPage = (int) ($pag['per_page'] ?? 10);
$page = (int) ($pag['page'] ?? 1);
$totalPages = (int) ($pag['total_pages'] ?? 1);
$queryParams = array_merge($_GET ?? [], []);
unset($queryParams['page'], $queryParams['url']);
$baseQuery = empty($queryParams) ? '' : ('?' . http_build_query($queryParams));
$sep = $baseQuery === '' ? '?' : '&';
$rota = URL . (string) ($em_rota ?? '');
?>
<?php if ($total > 0): ?>
<div class="px-6 py-4 border-t border-gray-200 flex flex-wrap items-center justify-between gap-2">
    <p class="text-sm text-gray-600">
        Exibindo <?= min(($page - 1) * $perPage + 1, $total) ?>–<?= min($page * $perPage, $total) ?> de <?= $total ?> registro(s)
    </p>
    <?php if ($totalPages > 1): ?>
    <div class="flex items-center gap-1">
        <?php if ($page > 1): ?>
            <a href="<?= educamail_e($rota . $baseQuery . $sep) ?>page=<?= $page - 1 ?>" class="px-3 py-1.5 text-sm font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">Anterior</a>
        <?php endif; ?>
        <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
            <a href="<?= educamail_e($rota . $baseQuery . $sep) ?>page=<?= $i ?>" class="px-3 py-1.5 text-sm font-medium rounded-lg <?= $i === $page ? 'bg-primary text-white' : 'text-gray-700 bg-gray-100 hover:bg-gray-200' ?>"><?= $i ?></a>
        <?php endfor; ?>
        <?php if ($page < $totalPages): ?>
            <a href="<?= educamail_e($rota . $baseQuery . $sep) ?>page=<?= $page + 1 ?>" class="px-3 py-1.5 text-sm font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">Próxima</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>
