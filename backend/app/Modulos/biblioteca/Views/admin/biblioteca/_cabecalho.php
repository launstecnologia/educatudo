<?php
if (!isset($trilha) || !is_array($trilha) || $trilha === []) {
    $trilha = biblioteca_trilha((string) ($page_header_title ?? ''));
}
$trilhaItens = \App\Helpers\TrilhaAdmin::montar('', '', $trilha);
?>
<div class="mb-4">
    <?php include \App\Core\ViewPaths::layoutComponent('trilha.php'); ?>
</div>
<?php require __DIR__ . '/_menu.php'; ?>
<?php if (trim((string) ($page_header_actions ?? '')) !== ''): ?>
<div class="mb-4 flex justify-end"><?= $page_header_actions ?></div>
<?php endif; ?>
