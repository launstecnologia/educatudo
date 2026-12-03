<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$page_header_title = 'Inventário';
$page_header_subtitle = 'Conferência do acervo por período e responsável.';
$page_header_icon = 'fa-solid fa-clipboard-check';
include __DIR__ . '/_cabecalho.php';
?>
<?php if (empty($aberto)): ?>
<form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/inventario/salvar') ?>" class="bg-white rounded-xl shadow-lg p-6 mb-6">
    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
    <label class="block text-sm font-medium mb-1">Observação da conferência</label>
    <input name="observacao" class="w-full px-4 py-2 border border-gray-300 rounded-lg mb-3" placeholder="Opcional">
    <button class="btn-primary-custom px-4 py-2 rounded-lg" type="submit">Iniciar inventário</button>
</form>
<?php else: ?>
    <a class="inline-block mb-6 btn-primary-custom px-4 py-2 rounded-lg text-sm" href="<?= biblioteca_h($base . '/admin/biblioteca/inventario/' . (int) $aberto['id']) ?>">Continuar inventário aberto</a>
<?php endif; ?>
<div class="bg-white rounded-xl shadow-lg overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500"><tr><th class="px-4 py-3">Início</th><th class="px-4 py-3">Fim</th><th class="px-4 py-3">Situação</th><th class="px-4 py-3">Nota</th></tr></thead>
        <tbody>
        <?php if (empty($sessoes)): ?>
            <tr><td colspan="4" class="px-4 py-8 text-center text-gray-500">Nenhuma conferência.</td></tr>
        <?php else: foreach ($sessoes as $sessao): ?>
            <tr class="border-t border-gray-100">
                <td class="px-4 py-3"><a class="text-primary" href="<?= biblioteca_h($base . '/admin/biblioteca/inventario/' . (int) $sessao['id']) ?>"><?= biblioteca_data($sessao['iniciado_em']) ?></a></td>
                <td class="px-4 py-3"><?= biblioteca_data($sessao['finalizado_em']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_h(\App\Modulos\Biblioteca\Services\BibliotecaRegras::rotulo((string) $sessao['status'])) ?></td>
                <td class="px-4 py-3"><?= biblioteca_h($sessao['observacao']) ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>
