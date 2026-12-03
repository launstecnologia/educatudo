<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$page_header_title = 'Relatórios';
$page_header_subtitle = 'Somente os empréstimos desta escola. A exportação segue os filtros da tela.';
$page_header_icon = 'fa-solid fa-chart-column';
$qs = http_build_query(array_filter($filtros, static fn ($v) => $v !== '' && $v !== 0 && $v !== null));
$page_header_actions = '<a href="' . biblioteca_h($base . '/admin/biblioteca/relatorios/csv' . ($qs !== '' ? '?' . $qs : '')) . '" class="px-4 py-2 rounded-lg border text-sm">Exportar CSV</a>';
include __DIR__ . '/_cabecalho.php';
?>
<form method="get" class="bg-white rounded-xl shadow-sm p-4 mb-4 grid grid-cols-1 md:grid-cols-3 gap-3">
    <input type="date" name="data_inicio" value="<?= biblioteca_h($filtros['data_inicio'] ?? '') ?>" class="px-4 py-2 border border-gray-300 rounded-lg">
    <input type="date" name="data_fim" value="<?= biblioteca_h($filtros['data_fim'] ?? '') ?>" class="px-4 py-2 border border-gray-300 rounded-lg">
    <select name="situacao" class="px-4 py-2 border border-gray-300 rounded-lg bg-white">
        <option value="">Situação</option>
        <option value="atrasado" <?= ($filtros['situacao'] ?? '') === 'atrasado' ? 'selected' : '' ?>>Atrasados</option>
        <?php foreach (['ativo','devolvido','perdido','cancelado'] as $status): ?>
            <option value="<?= $status ?>" <?= ($filtros['status'] ?? '') === $status ? 'selected' : '' ?>><?= biblioteca_h(\App\Modulos\Biblioteca\Services\BibliotecaRegras::rotulo($status)) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="categoria_id" class="px-4 py-2 border border-gray-300 rounded-lg bg-white">
        <option value="">Categoria</option>
        <?php foreach ($categorias as $categoria): ?>
            <option value="<?= (int) $categoria['id'] ?>" <?= (int) ($filtros['categoria_id'] ?? 0) === (int) $categoria['id'] ? 'selected' : '' ?>><?= biblioteca_h($categoria['nome']) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="turma_id" class="px-4 py-2 border border-gray-300 rounded-lg bg-white">
        <option value="">Turma</option>
        <?php foreach ($turmas as $turma): ?>
            <option value="<?= (int) $turma['id'] ?>" <?= (int) ($filtros['turma_id'] ?? 0) === (int) $turma['id'] ? 'selected' : '' ?>><?= biblioteca_h($turma['nome']) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn-primary-custom rounded-lg" type="submit">Filtrar</button>
</form>
<div class="bg-white rounded-xl shadow-lg overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500"><tr><th class="px-4 py-3">Leitor</th><th class="px-4 py-3">Obra</th><th class="px-4 py-3">Tombo</th><th class="px-4 py-3">Previsto</th><th class="px-4 py-3">Situação</th></tr></thead>
        <tbody>
        <?php if (empty($linhas)): ?>
            <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500">Nenhum registro.</td></tr>
        <?php else: foreach ($linhas as $linha): ?>
            <tr class="border-t border-gray-100">
                <td class="px-4 py-3"><?= biblioteca_h($linha['nome']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_h($linha['titulo']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_h($linha['tombo']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_data($linha['previsto_para']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_badge((string) $linha['status'], (string) $hoje, (string) $linha['previsto_para']) ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>
<?php biblioteca_paginas($pagination, array_filter($filtros, static fn ($v) => $v !== '' && $v !== 0)); ?>
