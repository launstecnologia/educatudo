<?php
require_once __DIR__ . '/_funcoes.php';

use App\Modulos\Patrimonio\Models\AlmoxarifadoModel;

$filtros = $filtros ?? [];
$token = (string) ($csrf_token ?? '');
$almox_subtitulo = 'Onde o material fica guardado. Cada depósito pertence a uma unidade escolar.';
$almox_acoes = '';
if (!empty($pode_cadastrar)) {
    $almox_acoes .= almox_btn('Novo depósito', ['icon' => 'fa-solid fa-plus',
        'attrs' => almox_abrir('depositoForm', almox_url('/depositos/salvar'), 'Novo depósito', ['tipo' => 'central'])]);
}
require __DIR__ . '/_topo.php';

almox_filtros_abre();
almox_filtro_input('Buscar', 'q', (string) ($filtros['q'] ?? ''), ['placeholder' => 'Nome ou responsável', 'class' => 'w-full sm:w-72']);
almox_filtro_input('Situação', 'status', (string) ($filtros['status'] ?? ''), ['opcoes' => ['' => 'Todos', 'ativos' => 'Ativos', 'inativos' => 'Inativos']]);
almox_filtros_fecha(almox_url('/depositos'));

ob_start();
foreach ($depositos ?? [] as $w):
    $semUnidade = !empty($unidade_varias) && empty($w['unidade_id']);
    $menu = '';
    if (!empty($pode_alterar)) {
        $menu .= almox_item_menu('Editar', 'fa-solid fa-pen', ['attrs' => almox_abrir('depositoForm', almox_url('/depositos/' . (int) $w['id'] . '/atualizar'), 'Editar depósito', [
            'nome' => $w['nome'], 'tipo' => $w['tipo'], 'unidade_id' => $w['unidade_id'], 'responsavel_nome' => $w['responsavel_nome'],
        ])]);
        $menu .= almox_item_menu('Ver estoque', 'fa-solid fa-cubes', ['href' => almox_url('/estoque', ['deposito_id' => (int) $w['id']])]);
        $menu .= '<div class="border-t border-gray-100 my-1"></div>';
        $menu .= almox_item_menu((int) $w['ativo'] === 1 ? 'Inativar' : 'Reativar', (int) $w['ativo'] === 1 ? 'fa-solid fa-ban' : 'fa-solid fa-rotate-left', [
            'post' => almox_url('/depositos/' . (int) $w['id'] . '/situacao'), 'token' => $token, 'perigo' => (int) $w['ativo'] === 1,
            'confirmar' => (int) $w['ativo'] === 1 ? 'Inativar este depósito?' : '',
        ]);
    }
    ?>
    <tr class="hover:bg-gray-50 <?= (int) $w['ativo'] === 1 ? '' : 'opacity-60' ?>">
        <td class="px-6 py-4">
            <div class="text-sm font-medium text-gray-900"><?= almox_h($w['nome']) ?></div>
            <div class="text-xs text-gray-500"><?= almox_h(AlmoxarifadoModel::TIPOS_DEPOSITO[$w['tipo']] ?? $w['tipo']) ?></div>
        </td>
        <?php if (!empty($unidade_varias)): ?>
        <td class="px-6 py-4 text-sm">
            <?= $semUnidade ? almox_badge('pendente', 'Sem unidade') : '<span class="text-gray-700">' . almox_h(almox_unidade($w['unidade_id'])) . '</span>' ?>
        </td>
        <?php endif; ?>
        <td class="px-6 py-4 text-sm text-gray-700"><?= almox_h($w['responsavel_nome'] ?: '—') ?></td>
        <td class="px-6 py-4 text-right text-sm text-gray-700"><?= (int) $w['itens_com_saldo'] ?></td>
        <td class="px-6 py-4 text-right text-sm text-gray-700 whitespace-nowrap"><?= almox_moeda($w['valor_estoque']) ?></td>
        <td class="px-6 py-4 whitespace-nowrap"><?= almox_badge((int) $w['ativo'] === 1 ? 'ativo' : 'inativo', (int) $w['ativo'] === 1 ? 'Ativo' : 'Inativo') ?></td>
        <td class="px-6 py-4 text-right"><?= almox_acoes('dep-' . (int) $w['id'], $menu) ?></td>
    </tr>
<?php endforeach;
$corpo = (string) ob_get_clean();
$colunas = ['Depósito'];
if (!empty($unidade_varias)) {
    $colunas[] = 'Unidade';
}
array_push($colunas, 'Responsável', almox_th_direita('Itens'), almox_th_direita('Valor'), 'Situação', almox_th_direita('Ações'));
almox_tabela($colunas, $corpo !== '' ? $corpo : almox_vazio(count($colunas), 'Nenhum depósito cadastrado.', 'fa-solid fa-warehouse'));

if (!empty($pode_cadastrar) || !empty($pode_alterar)) {
    $opUnidades = ['' => 'Selecione a unidade…'];
    foreach ($unidade_opcoes ?? [] as $u) {
        $opUnidades[(string) $u['id']] = $u['nome'];
    }
    $varias = !empty($unidade_varias);
    almox_drawer('deposito', 'Novo depósito', almox_url('/depositos/salvar'), $token, function () use ($opUnidades, $varias) {
        almox_campo('Nome', 'nome', ['obrigatorio' => true, 'id' => 'dep_nome', 'span' => 'full', 'placeholder' => 'Ex.: Almoxarifado central']);
        almox_campo('Tipo', 'tipo', ['tipo' => 'select', 'id' => 'dep_tipo', 'opcoes' => AlmoxarifadoModel::TIPOS_DEPOSITO]);
        if ($varias) {
            almox_campo('Unidade escolar', 'unidade_id', ['tipo' => 'select', 'obrigatorio' => true, 'id' => 'dep_unidade', 'opcoes' => $opUnidades,
                'ajuda' => 'Para trocar a unidade, o depósito precisa estar sem saldo.']);
        }
        almox_campo('Responsável', 'responsavel_nome', ['id' => 'dep_resp', 'span' => 'full']);
    });
}
require __DIR__ . '/_js.php';
