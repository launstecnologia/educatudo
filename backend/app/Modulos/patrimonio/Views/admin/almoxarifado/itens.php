<?php
require_once __DIR__ . '/_funcoes.php';

$filtros = $filtros ?? [];
$token = (string) ($csrf_token ?? '');
$opCategorias = ['' => 'Sem categoria'];
foreach ($categorias ?? [] as $c) {
    if ((int) $c['ativo'] === 1) {
        $opCategorias[(string) $c['id']] = $c['nome'];
    }
}

$almox_subtitulo = 'Catálogo de materiais de consumo. O saldo mostrado é da unidade marcada no topo.';
$almox_acoes = almox_btn('Exportar CSV', ['variant' => 'complementar', 'icon' => 'fa-solid fa-file-csv',
    'href' => almox_url('/exportar/itens', $filtros)]);
if (!empty($pode_cadastrar)) {
    $almox_acoes .= almox_btn('Novo item', ['icon' => 'fa-solid fa-plus',
        'attrs' => almox_abrir('itemForm', almox_url('/itens/salvar'), 'Novo item', ['unidade_medida' => 'un'])]);
}
require __DIR__ . '/_topo.php';

almox_filtros_abre();
almox_filtro_input('Buscar', 'q', (string) ($filtros['q'] ?? ''), ['placeholder' => 'Descrição ou código', 'class' => 'w-full sm:w-72']);
$opFiltroCat = ['' => 'Todas'];
foreach ($categorias ?? [] as $c) {
    $opFiltroCat[(string) $c['id']] = $c['nome'] . ((int) $c['ativo'] === 1 ? '' : ' (inativa)');
}
almox_filtro_input('Categoria', 'categoria_id', (string) ($filtros['categoria_id'] ?: ''), ['opcoes' => $opFiltroCat]);
almox_filtro_input('Situação', 'situacao', (string) ($filtros['situacao'] ?? ''), ['opcoes' => [
    '' => 'Ativos', 'abaixo_minimo' => 'Abaixo do mínimo', 'inativos' => 'Inativos', 'todos' => 'Todos',
]]);
almox_filtros_fecha(almox_url('/itens'));

ob_start();
foreach ($itens ?? [] as $i):
    $limite = max((float) $i['estoque_minimo'], (float) $i['ponto_reposicao']);
    $baixo = (int) $i['ativo'] === 1 && $limite > 0 && (float) $i['estoque_atual'] <= $limite;
    $registro = [
        'codigo' => $i['codigo'], 'descricao' => $i['descricao'], 'unidade_medida' => $i['unidade_medida'],
        'categoria_id' => $i['categoria_id'], 'estoque_minimo' => almox_num($i['estoque_minimo']),
        'ponto_reposicao' => almox_num($i['ponto_reposicao']), 'estoque_maximo' => $i['estoque_maximo'] !== null ? almox_num($i['estoque_maximo']) : '',
    ];
    $menu = '';
    if (!empty($pode_alterar)) {
        $menu .= almox_item_menu('Editar', 'fa-solid fa-pen', ['attrs' => almox_abrir('itemForm', almox_url('/itens/' . (int) $i['id'] . '/atualizar'), 'Editar item', $registro)]);
        if ((int) $i['ativo'] === 1) {
            $menu .= almox_item_menu('Registrar entrada', 'fa-solid fa-arrow-down', ['attrs' => almox_abrir('movimentoForm', almox_url('/movimentacoes'), 'Entrada — ' . $i['descricao'], ['tipo' => 'entrada', 'item_id' => $i['id']])]);
            $menu .= almox_item_menu('Registrar saída', 'fa-solid fa-arrow-up', ['attrs' => almox_abrir('movimentoForm', almox_url('/movimentacoes'), 'Saída — ' . $i['descricao'], ['tipo' => 'saida', 'item_id' => $i['id']])]);
        }
        $menu .= almox_item_menu('Histórico', 'fa-solid fa-clock-rotate-left', ['href' => almox_url('/movimentacoes', ['item_id' => (int) $i['id']])]);
        $menu .= '<div class="border-t border-gray-100 my-1"></div>';
        $menu .= almox_item_menu((int) $i['ativo'] === 1 ? 'Inativar' : 'Reativar', (int) $i['ativo'] === 1 ? 'fa-solid fa-ban' : 'fa-solid fa-rotate-left', [
            'post' => almox_url('/itens/' . (int) $i['id'] . '/situacao'), 'token' => $token, 'perigo' => (int) $i['ativo'] === 1,
            'confirmar' => (int) $i['ativo'] === 1 ? 'Inativar este item? Ele some das listas de entrada e requisição, mas o histórico fica.' : '',
        ]);
    }
    ?>
    <tr class="hover:bg-gray-50 <?= (int) $i['ativo'] === 1 ? '' : 'opacity-60' ?>">
        <td class="px-6 py-4">
            <div class="text-sm font-medium text-gray-900"><?= almox_h($i['descricao']) ?></div>
            <div class="text-xs text-gray-500"><?= almox_h($i['codigo']) ?></div>
        </td>
        <td class="px-6 py-4 text-sm text-gray-700"><?= almox_h($i['categoria_nome'] ?? '—') ?></td>
        <td class="px-6 py-4 text-right whitespace-nowrap">
            <span class="text-sm font-semibold <?= $baixo ? 'text-red-700' : 'text-gray-900' ?>"><?= almox_qtd($i['estoque_atual']) ?></span>
            <span class="text-xs text-gray-500"><?= almox_h($i['unidade_medida']) ?></span>
            <?php if ($baixo): ?><div class="text-xs text-red-600">repor (mín. <?= almox_qtd($limite) ?>)</div><?php endif; ?>
        </td>
        <td class="px-6 py-4 text-right text-sm text-gray-700 whitespace-nowrap"><?= almox_moeda($i['custo_medio']) ?></td>
        <td class="px-6 py-4 whitespace-nowrap"><?= almox_badge((int) $i['ativo'] === 1 ? 'ativo' : 'inativo', (int) $i['ativo'] === 1 ? 'Ativo' : 'Inativo') ?></td>
        <td class="px-6 py-4 text-right"><?= almox_acoes('item-' . (int) $i['id'], $menu) ?></td>
    </tr>
<?php endforeach;
$corpo = (string) ob_get_clean();
almox_tabela(
    ['Item', 'Categoria', almox_th_direita('Saldo'), almox_th_direita('Custo médio'), 'Situação', almox_th_direita('Ações')],
    $corpo !== '' ? $corpo : almox_vazio(6, 'Nenhum item encontrado.', 'fa-solid fa-tags')
);
almox_paginas($paginacao ?? [], $filtros);

if (!empty($pode_cadastrar) || !empty($pode_alterar)) {
    almox_drawer('item', 'Novo item', almox_url('/itens/salvar'), $token, function () use ($opCategorias) {
        almox_campo('Código interno', 'codigo', ['obrigatorio' => true, 'id' => 'item_codigo', 'placeholder' => 'Ex.: LIM-001']);
        almox_campo('Unidade de medida', 'unidade_medida', ['obrigatorio' => true, 'id' => 'item_un', 'placeholder' => 'un, cx, kg, L, pct…']);
        almox_campo('Descrição', 'descricao', ['obrigatorio' => true, 'id' => 'item_desc', 'span' => 'full']);
        almox_campo('Categoria', 'categoria_id', ['tipo' => 'select', 'id' => 'item_cat', 'span' => 'full', 'opcoes' => $opCategorias]);
        almox_campo('Estoque mínimo', 'estoque_minimo', ['tipo' => 'number', 'id' => 'item_min', 'attrs' => 'step="0.001" min="0"']);
        almox_campo('Ponto de reposição', 'ponto_reposicao', ['tipo' => 'number', 'id' => 'item_rep', 'attrs' => 'step="0.001" min="0"',
            'ajuda' => 'Abaixo disso o item aparece em "Repor estoque".']);
        almox_campo('Estoque máximo', 'estoque_maximo', ['tipo' => 'number', 'id' => 'item_max', 'attrs' => 'step="0.001" min="0"']);
        echo '<p class="md:col-span-2 text-xs text-gray-500">O custo médio é calculado sozinho a partir das entradas.</p>';
    });
}
if (!empty($pode_alterar)) {
    require __DIR__ . '/_form_movimento.php';
}
require __DIR__ . '/_js.php';
