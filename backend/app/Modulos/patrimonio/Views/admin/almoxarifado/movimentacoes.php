<?php
require_once __DIR__ . '/_funcoes.php';

use App\Modulos\Patrimonio\Models\AlmoxarifadoModel;

$filtros = $filtros ?? [];
$almox_subtitulo = 'Histórico de entradas, saídas, transferências, ajustes e baixas.';
$almox_acoes = almox_btn('Consumo por setor', ['variant' => 'complementar', 'icon' => 'fa-solid fa-chart-pie', 'href' => almox_url('/exportar/consumo', $filtros)])
    . almox_btn('Exportar CSV', ['variant' => 'complementar', 'icon' => 'fa-solid fa-file-csv', 'href' => almox_url('/exportar/movimentacoes', $filtros)]);
if (!empty($pode_alterar)) {
    $almox_acoes .= almox_btn('Registrar', ['icon' => 'fa-solid fa-plus',
        'attrs' => almox_abrir('movimentoForm', almox_url('/movimentacoes'), 'Registrar movimentação', ['tipo' => 'entrada'])]);
}
require __DIR__ . '/_topo.php';

almox_filtros_abre();
almox_filtro_input('Tipo', 'tipo', (string) ($filtros['tipo'] ?? ''), ['opcoes' => ['' => 'Todos'] + AlmoxarifadoModel::TIPOS_MOVIMENTO]);
almox_filtro_input('Item', 'item_id', (string) ($filtros['item_id'] ?: ''), ['class' => 'w-full sm:w-64',
    'opcoes' => almox_opcoes($itens_ativos ?? [], 'descricao', 'Todos', static fn ($i) => $i['codigo'] . ' — ' . $i['descricao'])]);
$opDep = ['' => 'Todos'];
foreach ($depositos_ativos ?? [] as $w) {
    $opDep[(string) $w['id']] = $w['nome'] . (!empty($unidade_varias) ? ' — ' . almox_unidade($w['unidade_id'] ?? null) : '');
}
almox_filtro_input('Depósito', 'deposito_id', (string) ($filtros['deposito_id'] ?: ''), ['opcoes' => $opDep]);
almox_filtro_input('De', 'de', (string) ($filtros['de'] ?? ''), ['tipo' => 'date']);
almox_filtro_input('Até', 'ate', (string) ($filtros['ate'] ?? ''), ['tipo' => 'date']);
almox_filtros_fecha(almox_url('/movimentacoes'));

ob_start();
foreach ($movimentos ?? [] as $mv):
    $qtd = (float) $mv['quantidade'];
    $sinal = in_array($mv['tipo'], ['saida', 'baixa'], true) || $qtd < 0 ? '−' : ($mv['tipo'] === 'transferencia' ? '' : '+');
    $detalhes = array_filter([
        $mv['lote_codigo'] ? 'Lote ' . $mv['lote_codigo'] : '',
        $mv['documento'] ? 'Doc. ' . $mv['documento'] : '',
        $mv['fornecedor_nome'] ?? '',
        $mv['setor'] ? 'Setor: ' . $mv['setor'] : '',
    ]);
    ?>
    <tr class="hover:bg-gray-50 align-top">
        <td class="px-6 py-4 text-sm text-gray-700 whitespace-nowrap"><?= almox_data($mv['created_at'], true) ?></td>
        <td class="px-6 py-4 whitespace-nowrap"><?= almox_badge_movimento($mv['tipo'], $qtd) ?></td>
        <td class="px-6 py-4">
            <div class="text-sm font-medium text-gray-900"><?= almox_h($mv['item_descricao']) ?></div>
            <div class="text-xs text-gray-500"><?= almox_h($mv['item_codigo']) ?></div>
        </td>
        <td class="px-6 py-4 text-sm text-gray-700">
            <?= almox_h($mv['deposito_nome']) ?><?= $mv['deposito_destino_nome'] ? ' <i class="fa-solid fa-arrow-right text-xs text-gray-400"></i> ' . almox_h($mv['deposito_destino_nome']) : '' ?>
            <?php if (!empty($unidade_varias)):
                $uo = almox_unidade($mv['deposito_unidade_id']);
                $ud = $mv['deposito_destino_nome'] ? almox_unidade($mv['destino_unidade_id']) : $uo; ?>
                <div class="text-xs <?= $uo !== $ud ? 'text-blue-700 font-medium' : 'text-gray-500' ?>"><?= almox_h($uo) ?><?= $uo !== $ud ? ' → ' . almox_h($ud) : '' ?></div>
            <?php endif; ?>
        </td>
        <td class="px-6 py-4 text-right whitespace-nowrap">
            <span class="text-sm font-semibold text-gray-900"><?= $sinal ?><?= almox_qtd(abs($qtd)) ?></span>
            <span class="text-xs text-gray-500"><?= almox_h($mv['unidade_medida']) ?></span>
            <?php if ($mv['custo_unitario'] !== null && (float) $mv['custo_unitario'] > 0): ?>
                <div class="text-xs text-gray-500"><?= almox_moeda(abs($qtd) * (float) $mv['custo_unitario']) ?></div>
            <?php endif; ?>
        </td>
        <td class="px-6 py-4 text-sm text-gray-700">
            <?= almox_h($mv['motivo']) ?>
            <?php if ($detalhes): ?><div class="text-xs text-gray-500"><?= almox_h(implode(' · ', $detalhes)) ?></div><?php endif; ?>
            <?php if (!empty($mv['usuario_nome'])): ?><div class="text-xs text-gray-400">por <?= almox_h($mv['usuario_nome']) ?></div><?php endif; ?>
        </td>
    </tr>
<?php endforeach;
$corpo = (string) ob_get_clean();
almox_tabela(
    ['Data', 'Tipo', 'Item', 'Depósito', almox_th_direita('Qtd.'), 'Motivo / detalhes'],
    $corpo !== '' ? $corpo : almox_vazio(6, 'Nenhuma movimentação encontrada.', 'fa-solid fa-right-left')
);
almox_paginas($paginacao ?? [], $filtros);

if (!empty($pode_alterar)) {
    require __DIR__ . '/_form_movimento.php';
}
require __DIR__ . '/_js.php';
