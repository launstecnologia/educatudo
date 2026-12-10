<?php
require_once __DIR__ . '/_funcoes.php';

use App\Modulos\Patrimonio\Models\PatrimonioModel;

$filtros = $filtros ?? [];
$token = (string) ($csrf_token ?? '');
$varias = !empty($unidade_varias);
$filtrosLink = array_filter($filtros, static fn ($v) => $v !== '' && $v !== 0);

$patri_subtitulo = 'Bens da unidade marcada no topo. Use os filtros para gerar termo e etiquetas de um ambiente ou responsável.';
$patri_acoes = almox_btn('Exportar CSV', ['variant' => 'complementar', 'icon' => 'fa-solid fa-file-csv', 'href' => patri_url('/exportar/bens', $filtrosLink)])
    . almox_btn('Etiquetas QR', ['variant' => 'complementar', 'icon' => 'fa-solid fa-qrcode', 'href' => patri_url('/etiquetas', $filtrosLink), 'attrs' => 'target="_blank"'])
    . almox_btn('Termo', ['variant' => 'complementar', 'icon' => 'fa-solid fa-file-signature', 'attrs' => 'data-almox-abrir="termoForm"']);
if (!empty($pode_cadastrar)) {
    $patri_acoes .= almox_btn('Novo bem', ['icon' => 'fa-solid fa-plus', 'id' => 'btnNovoBem',
        'attrs' => almox_abrir('bemForm', patri_url('/bens/salvar'), 'Novo bem', ['modo' => 'novo', 'vida_util_meses' => 60, 'origem' => 'proprio',
            'location_id' => !empty($filtros['location_id']) && (int) $filtros['location_id'] > 0 ? (int) $filtros['location_id'] : ''])]);
}
require __DIR__ . '/_topo.php';

almox_filtros_abre();
almox_filtro_input('Buscar', 'q', (string) ($filtros['q'] ?? ''), ['placeholder' => 'Nº, descrição, série, marca, NF', 'class' => 'w-full sm:w-64']);
$opAmb = ['' => 'Todos', '-1' => 'Sem ambiente'];
foreach ($ambientes ?? [] as $a) {
    $opAmb[(string) $a['id']] = $a['nome'] . (!empty($a['bloco']) ? ' · ' . $a['bloco'] : '');
}
almox_filtro_input('Ambiente', 'location_id', (string) ($filtros['location_id'] ?: ''), ['opcoes' => $opAmb]);
$opCat = ['' => 'Todas'];
foreach ($categorias ?? [] as $c) {
    $opCat[(string) $c['id']] = $c['nome'];
}
almox_filtro_input('Categoria', 'categoria_id', (string) ($filtros['categoria_id'] ?: ''), ['opcoes' => $opCat]);
$opResp = ['' => 'Todos'];
foreach ($responsaveis ?? [] as $r) {
    $opResp[$r] = $r;
}
almox_filtro_input('Responsável', 'responsavel', (string) ($filtros['responsavel'] ?? ''), ['opcoes' => $opResp]);
almox_filtro_input('Situação', 'status', (string) ($filtros['status'] ?? ''), ['opcoes' => ['' => 'Todos menos baixados'] + PatrimonioModel::STATUS_BEM + ['todos' => 'Todos']]);
almox_filtros_fecha(patri_url('/bens'));

ob_start();
foreach ($bens ?? [] as $b):
    $registro = [
        'modo' => 'editar', 'numero_patrimonio' => $b['numero_patrimonio'], 'descricao' => $b['descricao'], 'categoria_id' => $b['categoria_id'],
        'marca' => $b['marca'], 'modelo' => $b['modelo'], 'numero_serie' => $b['numero_serie'], 'origem' => $b['origem'],
        'data_aquisicao' => $b['data_aquisicao'], 'valor_aquisicao' => $b['valor_aquisicao'], 'nota_fiscal' => $b['nota_fiscal'],
        'fornecedor_id' => $b['fornecedor_id'], 'vida_util_meses' => $b['vida_util_meses'], 'garantia_ate' => $b['garantia_ate'],
        'observacoes' => $b['observacoes'], 'unidade_id' => $b['unidade_id'],
    ];
    $menu = almox_item_menu('Abrir ficha', 'fa-solid fa-id-card', ['href' => patri_url('/bens/' . (int) $b['id'])]);
    if (!empty($pode_alterar)) {
        if ($b['status'] !== 'baixado') {
            $menu .= almox_item_menu('Editar dados', 'fa-solid fa-pen', ['attrs' => almox_abrir('bemForm', patri_url('/bens/' . (int) $b['id'] . '/atualizar'), 'Editar bem', $registro)]);
        }
        $menu .= patri_menu_movimentos($b);
    }
    ?>
    <tr class="hover:bg-gray-50 <?= $b['status'] === 'baixado' ? 'opacity-60' : '' ?>">
        <td class="px-6 py-4 whitespace-nowrap text-sm font-mono text-gray-700"><?= almox_h($b['numero_patrimonio']) ?></td>
        <td class="px-6 py-4">
            <a href="<?= almox_h(patri_url('/bens/' . (int) $b['id'])) ?>" class="text-sm font-medium text-gray-900 hover:underline"><?= almox_h($b['descricao']) ?></a>
            <div class="text-xs text-gray-500"><?= almox_h(implode(' · ', array_filter([$b['categoria_nome'] ?? '', trim(($b['marca'] ?? '') . ' ' . ($b['modelo'] ?? ''))]))) ?: '—' ?></div>
        </td>
        <td class="px-6 py-4 text-sm">
            <div class="text-gray-700"><?= almox_h(patri_local($b)) ?></div>
            <?php if ($varias): ?><div class="text-xs text-gray-500"><?= almox_h(almox_unidade($b['unidade_id'])) ?></div><?php endif; ?>
        </td>
        <td class="px-6 py-4 text-sm text-gray-700"><?= almox_h($b['responsavel_nome'] ?: '—') ?></td>
        <td class="px-6 py-4 text-right text-sm text-gray-700 whitespace-nowrap">
            <?= almox_moeda($b['valor_contabil']) ?>
            <?php if ((float) $b['valor_aquisicao'] > 0): ?><div class="text-xs text-gray-400">de <?= almox_moeda($b['valor_aquisicao']) ?></div><?php endif; ?>
        </td>
        <td class="px-6 py-4 whitespace-nowrap"><?= patri_badge_status($b['status']) ?></td>
        <td class="px-6 py-4 text-right"><?= almox_acoes('bem-' . (int) $b['id'], $menu) ?></td>
    </tr>
<?php endforeach;
$corpo = (string) ob_get_clean();
$colunas = ['Nº', 'Bem', 'Local', 'Responsável', almox_th_direita('Valor contábil'), 'Situação', almox_th_direita('Ações')];
almox_tabela($colunas, $corpo !== '' ? $corpo : almox_vazio(count($colunas), 'Nenhum bem encontrado.', 'fa-solid fa-chair'));
almox_paginas($paginacao ?? [], $filtrosLink);

if (!empty($pode_cadastrar) || !empty($pode_alterar)) {
    require __DIR__ . '/_form_bem.php';
    require __DIR__ . '/_form_movimento.php';
}
$termo_query = $filtrosLink;
$termo_responsavel = (string) ($filtros['responsavel'] ?? '');
require __DIR__ . '/_form_termo.php';
require dirname(__DIR__) . '/almoxarifado/_js.php';
if (!empty($_GET['novo']) && !empty($pode_cadastrar)): ?>
<script>document.addEventListener('DOMContentLoaded', function () { var b = document.getElementById('btnNovoBem'); if (b) { b.click(); } });</script>
<?php endif;
