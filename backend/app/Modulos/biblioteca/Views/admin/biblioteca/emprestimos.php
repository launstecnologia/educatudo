<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$page_header_title = 'Empréstimos';
$page_header_subtitle = 'O prazo é calculado na hora e não muda se a configuração for alterada depois.';
$page_header_icon = 'fa-solid fa-arrow-right-arrow-left';
include __DIR__ . '/_cabecalho.php';
?>
<form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/emprestimos/salvar') ?>" class="bg-white rounded-xl shadow-lg p-6 mb-6 grid grid-cols-1 md:grid-cols-2 gap-4">
    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
    <div>
        <label class="block text-sm font-medium mb-1">Tombo ou código</label>
        <input name="codigo" required class="w-full px-4 py-2 border border-gray-300 rounded-lg">
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Leitor (id)</label>
        <input name="leitor_id" required type="number" min="1" class="w-full px-4 py-2 border border-gray-300 rounded-lg" placeholder="Veja em Leitores">
    </div>
    <label class="md:col-span-2 flex items-center gap-2 text-sm">
        <input type="checkbox" name="excecao" value="1"> Exceção administrativa (limite, atraso ou fila)
    </label>
    <input name="motivo_excecao" placeholder="Motivo da exceção" class="md:col-span-2 w-full px-4 py-2 border border-gray-300 rounded-lg">
    <div class="md:col-span-2 flex justify-end"><button class="btn-primary-custom px-5 py-2 rounded-lg" type="submit">Emprestar</button></div>
</form>
<form method="get" class="bg-white rounded-xl shadow-sm p-4 mb-4 grid grid-cols-1 md:grid-cols-4 gap-3">
    <input name="q" value="<?= biblioteca_h($filtros['q'] ?? '') ?>" placeholder="Leitor, título ou tombo" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
    <select name="situacao" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
        <option value="">Situação</option>
            <?php $escolha = ($filtros['situacao'] ?? '') === 'atrasado' ? 'atrasado' : ($filtros['status'] ?? ''); ?>
            <option value="atrasado" <?= $escolha === 'atrasado' ? 'selected' : '' ?>>Atrasados</option>
        <?php foreach (['ativo','devolvido','perdido','cancelado'] as $status): ?>
            <option value="<?= $status ?>" <?= $escolha === $status ? 'selected' : '' ?>><?= biblioteca_h(\App\Modulos\Biblioteca\Services\BibliotecaRegras::rotulo($status)) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="turma_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
        <option value="">Turma</option>
        <?php foreach ($turmas as $turma): ?>
            <option value="<?= (int) $turma['id'] ?>" <?= (int) ($filtros['turma_id'] ?? 0) === (int) $turma['id'] ? 'selected' : '' ?>><?= biblioteca_h($turma['nome'] . ' · ' . $turma['ano_letivo']) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn-primary-custom rounded-lg" type="submit">Filtrar</button>
</form>
<div class="bg-white rounded-xl shadow-lg overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500"><tr><th class="px-4 py-3">Leitor</th><th class="px-4 py-3">Obra</th><th class="px-4 py-3">Tombo</th><th class="px-4 py-3">Previsto</th><th class="px-4 py-3">Situação</th><th class="px-4 py-3"></th></tr></thead>
        <tbody>
        <?php if (empty($emprestimos)): ?>
            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">Nenhum empréstimo.</td></tr>
        <?php else: foreach ($emprestimos as $linha): ?>
            <tr class="border-t border-gray-100">
                <td class="px-4 py-3"><?= biblioteca_h($linha['nome']) ?><div class="text-xs text-gray-500"><?= biblioteca_h($linha['turma_nome'] ?? '') ?></div></td>
                <td class="px-4 py-3"><?= biblioteca_h($linha['titulo']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_h($linha['tombo']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_data($linha['previsto_para']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_badge((string) $linha['status'], (string) $hoje, (string) $linha['previsto_para']) ?></td>
                <td class="px-4 py-3 text-right whitespace-nowrap">
                    <?php if ($linha['status'] === 'ativo'): ?>
                    <form class="inline" method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/emprestimos/' . (int) $linha['id'] . '/renovar') ?>">
                        <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
                        <button class="text-primary text-xs" type="submit">Renovar</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>
<?php biblioteca_paginas($pagination, array_filter([
    'q' => $filtros['q'] ?? '',
    'situacao' => $escolha ?? '',
    'turma_id' => $filtros['turma_id'] ?? '',
])); ?>
