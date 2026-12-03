<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$aberta = ($sessao['status'] ?? '') === 'aberta';
$page_header_title = 'Conferência';
$page_header_subtitle = 'Iniciada em ' . biblioteca_data($sessao['iniciado_em'] ?? '');
$page_header_icon = 'fa-solid fa-clipboard-check';
include __DIR__ . '/_cabecalho.php';
?>
<form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/inventario/' . (int) $sessao['id'] . '/itens') ?>" class="bg-white rounded-xl shadow-lg overflow-x-auto">
    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500">
            <tr><th class="px-4 py-3">Tombo</th><th class="px-4 py-3">Obra</th><th class="px-4 py-3">Local cadastrado</th><th class="px-4 py-3">Conferência</th><th class="px-4 py-3">Local observado</th></tr>
        </thead>
        <tbody>
        <?php foreach ($exemplares as $exemplar):
            $item = $itens[(int) $exemplar['id']] ?? null;
            $id = (int) $exemplar['id'];
        ?>
            <tr class="border-t border-gray-100">
                <td class="px-4 py-3"><?= biblioteca_h($exemplar['tombo']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_h($exemplar['obra_titulo']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_h($exemplar['localizacao']) ?> <?= biblioteca_badge((string) $exemplar['status']) ?></td>
                <td class="px-4 py-3">
                    <select name="situacao[<?= $id ?>]" class="px-2 py-1 border border-gray-300 rounded-lg bg-white" <?= $aberta ? '' : 'disabled' ?>>
                        <option value="">—</option>
                        <?php foreach (['conferido','nao_localizado','divergente'] as $situacao): ?>
                            <option value="<?= $situacao ?>" <?= ($item['situacao'] ?? '') === $situacao ? 'selected' : '' ?>><?= biblioteca_h(\App\Modulos\Biblioteca\Services\BibliotecaRegras::rotulo($situacao)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td class="px-4 py-3"><input name="localizacao_observada[<?= $id ?>]" value="<?= biblioteca_h($item['localizacao_observada'] ?? '') ?>" class="w-full px-2 py-1 border border-gray-300 rounded-lg" <?= $aberta ? '' : 'disabled' ?>></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($aberta): ?>
    <div class="p-4 flex justify-end"><button class="btn-primary-custom px-4 py-2 rounded-lg" type="submit">Gravar conferência</button></div>
    <?php endif; ?>
</form>
<?php if ($aberta): ?>
<form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/inventario/' . (int) $sessao['id'] . '/fechar') ?>" class="mt-4">
    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
    <button class="border border-gray-300 rounded-lg px-4 py-2 text-sm" type="submit">Fechar inventário</button>
</form>
<?php else: ?>
    <p class="mt-4 text-sm text-gray-500">Inventário fechado. Itens não localizados e divergentes permanecem registrados.</p>
<?php endif; ?>
