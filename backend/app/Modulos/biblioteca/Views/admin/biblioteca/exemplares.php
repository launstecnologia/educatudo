<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$page_header_title = 'Exemplares';
$page_header_subtitle = 'Tombo único na biblioteca ativa. O código de barras, se vazio, repete o tombo.';
$page_header_icon = 'fa-solid fa-barcode';
$page_header_actions = '<a href="' . biblioteca_h($base . '/admin/biblioteca/exemplares/novo') . '" class="btn-primary-custom px-4 py-2 rounded-lg text-sm">Novo exemplar</a>';
include __DIR__ . '/_cabecalho.php';
?>
<form method="get" class="bg-white rounded-xl shadow-sm p-4 mb-4 grid grid-cols-1 md:grid-cols-4 gap-3">
    <input name="q" value="<?= biblioteca_h($filtros['q'] ?? '') ?>" placeholder="Tombo, código, título ou local" class="md:col-span-2 w-full px-4 py-2 border border-gray-300 rounded-lg">
    <select name="status" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
        <option value="">Todas as situações</option>
        <?php foreach (['disponivel','emprestado','reservado','danificado','perdido'] as $status): ?>
            <option value="<?= $status ?>" <?= ($filtros['status'] ?? '') === $status ? 'selected' : '' ?>><?= biblioteca_h(\App\Modulos\Biblioteca\Services\BibliotecaRegras::rotulo($status)) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn-primary-custom rounded-lg px-4 py-2" type="submit">Filtrar</button>
</form>
<div class="bg-white rounded-xl shadow-lg overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500"><tr><th class="px-4 py-3">Tombo</th><th class="px-4 py-3">Obra</th><th class="px-4 py-3">Local</th><th class="px-4 py-3">Situação</th></tr></thead>
        <tbody>
        <?php if (empty($exemplares)): ?>
            <tr><td colspan="4" class="px-4 py-8 text-center text-gray-500">Nenhum exemplar.</td></tr>
        <?php else: foreach ($exemplares as $exemplar): ?>
            <tr class="border-t border-gray-100">
                <td class="px-4 py-3 font-medium"><a class="text-accent" href="<?= biblioteca_h($base . '/admin/biblioteca/exemplares/' . (int) $exemplar['id'] . '/editar') ?>"><?= biblioteca_h($exemplar['tombo']) ?></a></td>
                <td class="px-4 py-3"><?= biblioteca_h($exemplar['obra_titulo']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_h($exemplar['localizacao']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_badge((string) $exemplar['status']) ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>
<?php biblioteca_paginas($pagination, array_filter($filtros)); ?>
