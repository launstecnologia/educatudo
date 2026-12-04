<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$page_header_title = (string) ($obra['titulo'] ?? 'Obra');
$page_header_subtitle = trim((string) ($obra['autores'] ?? ''));
$page_header_icon = 'fa-solid fa-book-open';
$page_header_actions = '<a href="' . biblioteca_h($base . '/admin/biblioteca/acervo/' . (int) $obra['id'] . '/editar') . '" class="px-4 py-2 rounded-lg border text-sm">Editar</a>';
include __DIR__ . '/_cabecalho.php';
?>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-6">
    <div class="bg-white rounded-xl shadow-lg p-5 lg:col-span-2 text-sm text-gray-700 space-y-2">
        <?= biblioteca_miniatura($obra) ?>
        <h2 class="font-semibold"><?= biblioteca_h($obra['titulo']) ?></h2>
        <p><span class="text-gray-500">ISBN:</span> <?= biblioteca_h($obra['isbn'] ?: '—') ?></p>
        <p><span class="text-gray-500">Editora:</span> <?= biblioteca_h($obra['editora_nome'] ?: '—') ?> · <?= biblioteca_h($obra['edicao'] ?: 'sem edição') ?> · <?= biblioteca_h($obra['ano_publicacao'] ?: '—') ?></p>
        <p><span class="text-gray-500">Categoria:</span> <?= biblioteca_h($obra['categoria_nome'] ?: '—') ?></p>
        <?php if (!empty($obra['descricao'])): ?><p class="pt-2"><?= nl2br(biblioteca_h($obra['descricao'])) ?></p><?php endif; ?>
    </div>
    <div class="bg-white rounded-xl shadow-lg p-5">
        <?php if ((int) ($obra['ativo'] ?? 0) === 1): ?>
        <form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/acervo/' . (int) $obra['id'] . '/desativar') ?>">
            <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
            <button class="w-full border border-red-200 text-red-700 rounded-lg px-4 py-2 text-sm" type="submit">Desativar obra</button>
        </form>
        <?php else: ?>
            <p class="text-sm text-gray-500">Obra desativada.</p>
        <?php endif; ?>
        <a class="mt-3 block text-center text-sm text-accent" href="<?= biblioteca_h($base . '/admin/biblioteca/exemplares/novo?obra_id=' . (int) $obra['id']) ?>">Novo exemplar</a>
    </div>
</div>
<div class="bg-white rounded-xl shadow-lg overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500"><tr><th class="px-4 py-3">Tombo</th><th class="px-4 py-3">Local</th><th class="px-4 py-3">Condição</th><th class="px-4 py-3">Situação</th></tr></thead>
        <tbody>
        <?php if (empty($obra['exemplares'])): ?>
            <tr><td colspan="4" class="px-4 py-8 text-center text-gray-500">Nenhum exemplar.</td></tr>
        <?php else: foreach ($obra['exemplares'] as $exemplar): ?>
            <tr class="border-t border-gray-100">
                <td class="px-4 py-3"><a class="text-accent" href="<?= biblioteca_h($base . '/admin/biblioteca/exemplares/' . (int) $exemplar['id'] . '/editar') ?>"><?= biblioteca_h($exemplar['tombo']) ?></a></td>
                <td class="px-4 py-3"><?= biblioteca_h($exemplar['localizacao']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_h(\App\Modulos\Biblioteca\Services\BibliotecaRegras::rotulo((string) $exemplar['condicao'])) ?></td>
                <td class="px-4 py-3"><?= biblioteca_badge((string) $exemplar['status']) ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>
