<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$editando = !empty($exemplar['id']);
$page_header_title = $editando ? 'Exemplar ' . $exemplar['tombo'] : 'Novo exemplar';
$page_header_subtitle = ($sugestao_tombo ?? '') !== '' ? 'O tombo é único nesta biblioteca. O sugerido pode ser alterado.' : 'O tombo identifica o volume físico.';
$page_header_icon = 'fa-solid fa-barcode';
include __DIR__ . '/_cabecalho.php';
$action = $editando ? $base . '/admin/biblioteca/exemplares/' . (int) $exemplar['id'] . '/atualizar' : $base . '/admin/biblioteca/exemplares/salvar';
$statusAtual = (string) ($exemplar['status'] ?? 'disponivel');
$manual = in_array($statusAtual, ['disponivel', 'danificado', 'perdido'], true) || !$editando;
?>
<div class="mb-4"><a class="text-sm text-gray-600" href="<?= biblioteca_h($base . '/admin/biblioteca/exemplares') ?>">← Voltar</a></div>
<?php if ($editando): ?>
<div class="bg-white rounded-xl shadow-lg p-6 mb-6 print:shadow-none">
    <p class="text-xs uppercase tracking-wide text-gray-500">Tombo</p>
    <p class="text-4xl font-bold text-gray-900"><?= biblioteca_h($exemplar['tombo']) ?></p>
    <p class="text-gray-600 mt-1"><?= biblioteca_h($exemplar['obra_titulo'] ?? '') ?></p>
    <?php if (!empty($exemplar['numero_exemplar'])): ?>
        <p class="mt-2 text-sm text-gray-600">Exemplar EX:<?= (int) $exemplar['numero_exemplar'] ?></p>
    <?php endif; ?>
    <div class="mt-4 flex flex-wrap gap-2">
        <a class="btn-primary-custom px-4 py-2 rounded-lg text-sm" href="<?= biblioteca_h($base . '/admin/biblioteca/etiquetas?exemplares=' . (int) $exemplar['id']) ?>">Imprimir etiqueta</a>
        <form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/etiquetas/fila') ?>">
            <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
            <input type="hidden" name="exemplares[]" value="<?= (int) $exemplar['id'] ?>">
            <input type="hidden" name="voltar" value="<?= biblioteca_h('/admin/biblioteca/exemplares/' . (int) $exemplar['id'] . '/editar') ?>">
            <button class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm" type="submit">Adicionar à fila de impressão</button>
        </form>
    </div>
</div>
<?php endif; ?>
<form method="post" action="<?= biblioteca_h($action) ?>" class="bg-white rounded-xl shadow-lg p-6 w-full">
    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div class="md:col-span-2">
            <label class="block text-sm font-medium mb-1">Obra</label>
            <select name="obra_id" required class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                <option value="">Selecione</option>
                <?php foreach ($obras as $obra): ?>
                    <option value="<?= (int) $obra['id'] ?>" <?= (int) $obra_id === (int) $obra['id'] ? 'selected' : '' ?>><?= biblioteca_h($obra['titulo']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Tombo</label>
            <?php if (!$editando && ($sugestao_tombo ?? '') !== ''): ?>
                <input type="hidden" name="tombo_sugerido" value="<?= biblioteca_h($sugestao_tombo) ?>">
            <?php endif; ?>
            <input name="tombo" <?= $editando || ($sugestao_tombo ?? '') === '' ? 'required' : '' ?> value="<?= biblioteca_h($exemplar['tombo'] ?? ($sugestao_tombo ?? '')) ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
            <?php if (!$editando && ($sugestao_tombo ?? '') !== ''): ?>
                <p class="mt-1 text-xs text-gray-500">Sugestão da sequência desta biblioteca. O código de barras, se vazio, fica igual ao tombo.</p>
            <?php endif; ?>
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Código de barras</label>
            <input name="codigo_barras" value="<?= biblioteca_h($exemplar['codigo_barras'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
            <?php $campoCamera = 'codigo_barras'; require __DIR__ . '/_camera.php'; ?>
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Localização</label>
            <input name="localizacao" value="<?= biblioteca_h($exemplar['localizacao'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Entrada</label>
            <input type="date" name="data_entrada" value="<?= biblioteca_h($exemplar['data_entrada'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Origem</label>
            <input name="origem" value="<?= biblioteca_h($exemplar['origem'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Condição</label>
            <select name="condicao" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                <?php foreach (['novo' => 'Novo', 'bom' => 'Bom', 'regular' => 'Regular', 'danificado' => 'Danificado'] as $valor => $rotulo): ?>
                    <option value="<?= $valor ?>" <?= ($exemplar['condicao'] ?? 'bom') === $valor ? 'selected' : '' ?>><?= $rotulo ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Situação</label>
            <?php if ($manual): ?>
            <select name="status" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                <?php foreach (['disponivel' => 'Disponível', 'danificado' => 'Danificado', 'perdido' => 'Perdido'] as $valor => $rotulo): ?>
                    <option value="<?= $valor ?>" <?= $statusAtual === $valor ? 'selected' : '' ?>><?= $rotulo ?></option>
                <?php endforeach; ?>
            </select>
            <?php else: ?>
            <p class="py-2"><?= biblioteca_badge($statusAtual) ?></p>
            <input type="hidden" name="status" value="<?= biblioteca_h($statusAtual) ?>">
            <p class="text-xs text-gray-500">Emprestado ou reservado só muda na circulação.</p>
            <?php endif; ?>
        </div>
        <div class="md:col-span-2">
            <label class="block text-sm font-medium mb-1">Observações</label>
            <textarea name="observacoes" rows="2" class="w-full px-4 py-2 border border-gray-300 rounded-lg"><?= biblioteca_h($exemplar['observacoes'] ?? '') ?></textarea>
        </div>
    </div>
    <div class="flex justify-end mt-6"><button class="btn-primary-custom px-5 py-2 rounded-lg" type="submit">Salvar</button></div>
</form>
<?php if ($editando && !in_array($statusAtual, ['emprestado', 'reservado', 'baixado'], true)): ?>
<form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/exemplares/' . (int) $exemplar['id'] . '/baixa') ?>" class="bg-white rounded-xl shadow-lg p-6 w-full mt-6">
    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
    <h3 class="font-semibold mb-2">Baixa patrimonial</h3>
    <p class="text-sm text-gray-500 mb-3">Não apaga o histórico. Bloqueada se houver empréstimo ou reserva.</p>
    <input name="motivo_baixa" required minlength="5" placeholder="Motivo da baixa" class="w-full px-4 py-2 border border-gray-300 rounded-lg mb-3">
    <button class="border border-red-200 text-red-700 rounded-lg px-4 py-2 text-sm" type="submit">Baixar exemplar</button>
</form>
<?php endif; ?>
