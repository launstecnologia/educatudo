<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$page_header_title = 'Devoluções';
$page_header_subtitle = 'A devolução encerra o empréstimo e, se houver fila, separa o exemplar para o próximo leitor.';
$page_header_icon = 'fa-solid fa-rotate-left';
include __DIR__ . '/_cabecalho.php';
?>
<form method="get" class="bg-white rounded-xl shadow-sm p-4 mb-4 flex gap-3">
    <input data-leitura name="codigo" value="<?= biblioteca_h($codigo ?? '') ?>" placeholder="Tombo ou código de barras" autofocus class="flex-1 px-4 py-2 border border-gray-300 rounded-lg">
    <button class="btn-primary-custom rounded-lg px-4" type="submit">Buscar</button>
</form>
<?php if (($codigo ?? '') !== '' && empty($emprestimo)): ?>
    <p class="text-sm text-gray-500">Nenhum empréstimo ativo para este código.</p>
<?php elseif (!empty($emprestimo)): ?>
<form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/devolucoes/salvar') ?>" class="bg-white rounded-xl shadow-lg p-6 w-full space-y-4">
    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
    <input type="hidden" name="emprestimo_id" value="<?= (int) $emprestimo['id'] ?>">
    <p class="text-lg font-semibold"><?= biblioteca_h($emprestimo['titulo']) ?></p>
    <p class="text-sm text-gray-600">Tombo <?= biblioteca_h($emprestimo['tombo']) ?> · previsto <?= biblioteca_data($emprestimo['previsto_para']) ?>
        <?= biblioteca_badge('ativo', (string) $hoje, (string) $emprestimo['previsto_para']) ?></p>
    <div>
        <label class="block text-sm font-medium mb-1">Condição na devolução</label>
        <select name="condicao" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
            <option value="bom">Bom</option>
            <option value="regular">Regular</option>
            <option value="danificado">Danificado</option>
            <option value="perdido">Perdido</option>
        </select>
    </div>
    <textarea name="observacao" rows="2" placeholder="Observação" class="w-full px-4 py-2 border border-gray-300 rounded-lg"></textarea>
    <button class="btn-primary-custom px-5 py-2 rounded-lg" type="submit">Confirmar devolução</button>
</form>
<?php endif; ?>
<?php $modoCaptura = 'devolucao'; require __DIR__ . '/_conexao.php'; ?>
