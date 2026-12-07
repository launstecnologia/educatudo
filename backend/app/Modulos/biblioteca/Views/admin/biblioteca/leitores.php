<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$page_header_title = 'Leitores';
$page_header_subtitle = 'O vínculo usa o cadastro de aluno, professor ou usuário. A turma exibida é a atual.';
$page_header_icon = 'fa-solid fa-users';
include __DIR__ . '/_cabecalho.php';
$pessoas = $pessoas ?? [];
?>
<form method="get" class="bg-white rounded-xl shadow-sm p-4 mb-4 grid grid-cols-1 md:grid-cols-3 gap-3">
    <input name="pessoa" value="<?= biblioteca_h($_GET['pessoa'] ?? '') ?>" placeholder="Buscar aluno, professor ou usuário" class="md:col-span-2 w-full px-4 py-2 border border-gray-300 rounded-lg">
    <button class="btn-primary-custom rounded-lg" type="submit">Buscar cadastro</button>
</form>
<?php if ($pessoas !== []): ?>
<div class="bg-white rounded-xl shadow-lg mb-6 overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500"><tr><th class="px-4 py-3">Nome</th><th class="px-4 py-3">Tipo</th><th class="px-4 py-3">Identificador</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($pessoas as $pessoa): ?>
            <tr class="border-t border-gray-100">
                <td class="px-4 py-3"><?= biblioteca_h($pessoa['nome']) ?><div class="text-xs text-gray-500"><?= biblioteca_h(trim(($pessoa['serie'] ?? '') . ' ' . ($pessoa['turma_nome'] ?? ''))) ?></div></td>
                <td class="px-4 py-3"><?= biblioteca_h(\App\Modulos\Biblioteca\Services\BibliotecaRegras::rotulo((string) $pessoa['tipo_referencia'])) ?></td>
                <td class="px-4 py-3"><?= biblioteca_h($pessoa['identificador']) ?></td>
                <td class="px-4 py-3">
                    <form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/leitores/salvar') ?>">
                        <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
                        <input type="hidden" name="tipo_referencia" value="<?= biblioteca_h($pessoa['tipo_referencia']) ?>">
                        <input type="hidden" name="referencia_id" value="<?= (int) $pessoa['id'] ?>">
                        <button class="text-accent text-sm" type="submit">Vincular</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<form method="get" class="mb-4 flex gap-3">
    <input name="q" value="<?= biblioteca_h($filtros['q'] ?? '') ?>" placeholder="Nome ou matrícula" class="flex-1 px-4 py-2 border border-gray-300 rounded-lg">
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="com_pendencia" value="1" <?= !empty($filtros['com_pendencia']) ? 'checked' : '' ?>> Com pendência</label>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="bloqueados" value="1" <?= !empty($filtros['bloqueados']) ? 'checked' : '' ?>> Bloqueados</label>
    <button class="px-4 border rounded-lg" type="submit">Filtrar</button>
</form>
<div class="bg-white rounded-xl shadow-lg overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500"><tr><th class="px-4 py-3">Nome</th><th class="px-4 py-3">Tipo</th><th class="px-4 py-3">Turma / série</th><th class="px-4 py-3">Situação</th></tr></thead>
        <tbody>
        <?php if (empty($leitores)): ?>
            <tr><td colspan="4" class="px-4 py-8 text-center text-gray-500">Nenhum leitor vinculado.</td></tr>
        <?php else: foreach ($leitores as $leitor): ?>
            <tr class="border-t border-gray-100">
                <td class="px-4 py-3"><a class="text-accent" href="<?= biblioteca_h($base . '/admin/biblioteca/leitores/' . (int) $leitor['id']) ?>"><?= biblioteca_h($leitor['nome']) ?></a><div class="text-xs text-gray-400">#<?= (int) $leitor['id'] ?></div></td>
                <td class="px-4 py-3"><?= biblioteca_h(\App\Modulos\Biblioteca\Services\BibliotecaRegras::rotulo((string) $leitor['tipo_referencia'])) ?></td>
                <td class="px-4 py-3"><?= biblioteca_h(trim((string) (($leitor['serie'] ?? '') . ' ' . ($leitor['turma_nome'] ?? '') . ' ' . ($leitor['ano_letivo'] ?? '')))) ?></td>
                <td class="px-4 py-3"><?= (int) $leitor['ativo'] === 1 ? 'Ativo' : 'Inativo' ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>
<?php biblioteca_paginas($pagination, array_filter(['q' => $filtros['q'] ?? '', 'com_pendencia' => !empty($filtros['com_pendencia']) ? 1 : ''])); ?>
