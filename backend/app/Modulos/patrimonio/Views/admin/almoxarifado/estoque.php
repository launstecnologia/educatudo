<?php
require_once __DIR__ . '/_funcoes.php';

$filtros = $filtros ?? [];
$posicao = $posicao ?? [];
$almox_subtitulo = 'Saldo de cada item por depósito, com a próxima validade.';
$almox_acoes = almox_btn('Exportar CSV', ['variant' => 'complementar', 'icon' => 'fa-solid fa-file-csv', 'href' => almox_url('/exportar/estoque', $filtros)]);
if (!empty($pode_alterar)) {
    $almox_acoes .= almox_btn('Contagem / ajuste', ['variant' => 'complementar', 'icon' => 'fa-solid fa-clipboard-check',
        'attrs' => almox_abrir('movimentoForm', almox_url('/movimentacoes'), 'Ajuste de inventário', ['tipo' => 'ajuste'])]);
    $almox_acoes .= almox_btn('Entrada', ['icon' => 'fa-solid fa-plus',
        'attrs' => almox_abrir('movimentoForm', almox_url('/movimentacoes'), 'Registrar entrada', ['tipo' => 'entrada'])]);
}
require __DIR__ . '/_topo.php';

almox_filtros_abre();
almox_filtro_input('Buscar', 'q', (string) ($filtros['q'] ?? ''), ['placeholder' => 'Descrição ou código', 'class' => 'w-full sm:w-72']);
$opDep = ['' => 'Todos'];
foreach ($depositos ?? [] as $w) {
    $opDep[(string) $w['id']] = $w['nome'] . (!empty($unidade_varias) ? ' — ' . almox_unidade($w['unidade_id'] ?? null) : '');
}
almox_filtro_input('Depósito', 'deposito_id', (string) ($filtros['deposito_id'] ?: ''), ['opcoes' => $opDep]);
almox_filtro_input('Categoria', 'categoria_id', (string) ($filtros['categoria_id'] ?: ''), ['opcoes' => almox_opcoes($categorias ?? [], 'nome', 'Todas')]);
almox_filtros_fecha(almox_url('/estoque'));

$totalValor = array_sum(array_map(static fn ($p) => (float) $p['valor'], $posicao));
$hoje = date('Y-m-d');
$em30 = date('Y-m-d', strtotime('+30 days'));

ob_start();
foreach ($posicao as $p):
    $limite = max((float) $p['estoque_minimo'], (float) $p['ponto_reposicao']);
    $base = ['item_id' => $p['item_id'], 'warehouse_id' => $p['deposito_id']];
    $menu = '';
    if (!empty($pode_alterar)) {
        $menu .= almox_item_menu('Saída', 'fa-solid fa-arrow-up', ['attrs' => almox_abrir('movimentoForm', almox_url('/movimentacoes'), 'Saída — ' . $p['descricao'], $base + ['tipo' => 'saida'])]);
        $menu .= almox_item_menu('Transferir', 'fa-solid fa-right-left', ['attrs' => almox_abrir('movimentoForm', almox_url('/movimentacoes'), 'Transferir — ' . $p['descricao'], $base + ['tipo' => 'transferencia'])]);
        $menu .= almox_item_menu('Ajustar saldo', 'fa-solid fa-clipboard-check', ['attrs' => almox_abrir('movimentoForm', almox_url('/movimentacoes'), 'Ajuste — ' . $p['descricao'], $base + ['tipo' => 'ajuste', 'quantidade' => almox_num($p['quantidade'])])]);
        $menu .= '<div class="border-t border-gray-100 my-1"></div>';
        $menu .= almox_item_menu('Baixa por perda/vencimento', 'fa-solid fa-trash-can', ['perigo' => true, 'attrs' => almox_abrir('movimentoForm', almox_url('/movimentacoes'), 'Baixa — ' . $p['descricao'], $base + ['tipo' => 'baixa'])]);
    }
    $menu .= almox_item_menu('Histórico', 'fa-solid fa-clock-rotate-left', ['href' => almox_url('/movimentacoes', ['item_id' => (int) $p['item_id'], 'deposito_id' => (int) $p['deposito_id']])]);
    $validade = (string) ($p['proxima_validade'] ?? '');
    ?>
    <tr class="hover:bg-gray-50">
        <td class="px-6 py-4">
            <div class="text-sm font-medium text-gray-900"><?= almox_h($p['descricao']) ?></div>
            <div class="text-xs text-gray-500"><?= almox_h($p['codigo']) ?><?= $p['categoria_nome'] ? ' · ' . almox_h($p['categoria_nome']) : '' ?></div>
        </td>
        <td class="px-6 py-4 text-sm text-gray-700">
            <?= almox_h($p['deposito_nome']) ?>
            <?php if (!empty($unidade_varias)): ?><div class="text-xs text-gray-500"><?= almox_h(almox_unidade($p['unidade_id'])) ?></div><?php endif; ?>
        </td>
        <td class="px-6 py-4 text-right whitespace-nowrap">
            <span class="text-sm font-semibold <?= $limite > 0 && (float) $p['quantidade'] <= $limite ? 'text-red-700' : 'text-gray-900' ?>"><?= almox_qtd($p['quantidade']) ?></span>
            <span class="text-xs text-gray-500"><?= almox_h($p['unidade_medida']) ?></span>
            <?php if ((int) $p['lotes'] > 1): ?><div class="text-xs text-gray-500"><?= (int) $p['lotes'] ?> lotes</div><?php endif; ?>
        </td>
        <td class="px-6 py-4 text-right text-sm text-gray-700 whitespace-nowrap"><?= almox_moeda($p['valor']) ?></td>
        <td class="px-6 py-4 whitespace-nowrap">
            <?php if ($validade === ''): ?>
                <span class="text-sm text-gray-400">—</span>
            <?php elseif ($validade < $hoje): ?>
                <?= almox_badge('erro', 'Vencido ' . almox_data($validade)) ?>
            <?php elseif ($validade <= $em30): ?>
                <?= almox_badge('pendente', almox_data($validade)) ?>
            <?php else: ?>
                <span class="text-sm text-gray-700"><?= almox_data($validade) ?></span>
            <?php endif; ?>
        </td>
        <td class="px-6 py-4 text-right"><?= almox_acoes('pos-' . (int) $p['item_id'] . '-' . (int) $p['deposito_id'], $menu) ?></td>
    </tr>
<?php endforeach;
$corpo = (string) ob_get_clean();
almox_tabela(
    ['Item', 'Depósito', almox_th_direita('Saldo'), almox_th_direita('Valor'), 'Próx. validade', almox_th_direita('Ações')],
    $corpo !== '' ? $corpo : almox_vazio(6, 'Nenhum saldo em estoque para esses filtros.', 'fa-solid fa-cubes')
);
?>
<?php if ($posicao): ?>
    <p class="mt-3 text-sm text-gray-600 text-right"><?= count($posicao) ?> posição(ões) · valor total <strong class="text-gray-900"><?= almox_moeda($totalValor) ?></strong></p>
<?php endif; ?>
<?php
if (!empty($pode_alterar)) {
    require __DIR__ . '/_form_movimento.php';
}
require __DIR__ . '/_js.php';
