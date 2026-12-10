<?php
require_once __DIR__ . '/_funcoes.php';

use App\Modulos\Patrimonio\Models\PatrimonioModel;

$filtros = $filtros ?? [];
$token = (string) ($csrf_token ?? '');
$varias = !empty($unidade_varias);
$patri_subtitulo = 'Salas, laboratórios e setores onde os bens ficam. Cada ambiente pertence a uma unidade.';
$patri_acoes = '';
if (!empty($pode_cadastrar)) {
    $patri_acoes .= almox_btn('Novo ambiente', ['icon' => 'fa-solid fa-plus',
        'attrs' => almox_abrir('ambienteForm', patri_url('/ambientes/salvar'), 'Novo ambiente', ['tipo' => 'sala'])]);
}
require __DIR__ . '/_topo.php';

almox_filtros_abre();
almox_filtro_input('Buscar', 'q', (string) ($filtros['q'] ?? ''), ['placeholder' => 'Nome, código, bloco ou responsável', 'class' => 'w-full sm:w-72']);
almox_filtro_input('Situação', 'status', (string) ($filtros['status'] ?? ''), ['opcoes' => ['' => 'Todos', 'ativos' => 'Ativos', 'inativos' => 'Inativos']]);
almox_filtros_fecha(patri_url('/ambientes'));

ob_start();
foreach ($ambientes ?? [] as $a):
    $ativo = (int) $a['ativo'] === 1;
    $menu = almox_item_menu('Ver bens', 'fa-solid fa-chair', ['href' => patri_url('/bens', ['location_id' => (int) $a['id']])]);
    $menu .= almox_item_menu('Etiquetas QR', 'fa-solid fa-qrcode', ['href' => patri_url('/etiquetas', ['location_id' => (int) $a['id']]), 'attrs' => 'target="_blank"']);
    if (!empty($pode_alterar)) {
        $menu .= almox_item_menu('Editar', 'fa-solid fa-pen', ['attrs' => almox_abrir('ambienteForm', patri_url('/ambientes/' . (int) $a['id'] . '/atualizar'), 'Editar ambiente', [
            'codigo' => $a['codigo'], 'nome' => $a['nome'], 'tipo' => $a['tipo'], 'unidade_id' => $a['unidade_id'],
            'bloco' => $a['bloco'], 'andar' => $a['andar'], 'responsavel_nome' => $a['responsavel_nome'],
        ])]);
        $menu .= '<div class="border-t border-gray-100 my-1"></div>';
        $menu .= almox_item_menu($ativo ? 'Inativar' : 'Reativar', $ativo ? 'fa-solid fa-ban' : 'fa-solid fa-rotate-left', [
            'post' => patri_url('/ambientes/' . (int) $a['id'] . '/situacao'), 'token' => $token, 'perigo' => $ativo,
            'confirmar' => $ativo ? 'Inativar este ambiente?' : '',
        ]);
    }
    ?>
    <tr class="hover:bg-gray-50 <?= $ativo ? '' : 'opacity-60' ?>">
        <td class="px-6 py-4">
            <div class="text-sm font-medium text-gray-900"><?= almox_h($a['nome']) ?></div>
            <div class="text-xs text-gray-500"><?= almox_h(implode(' · ', array_filter([$a['codigo'] ?? '', PatrimonioModel::TIPOS_AMBIENTE[$a['tipo']] ?? $a['tipo'], $a['bloco'] ?? '', $a['andar'] ?? '']))) ?></div>
        </td>
        <?php if ($varias): ?>
        <td class="px-6 py-4 text-sm"><?= empty($a['unidade_id']) ? almox_badge('pendente', 'Sem unidade') : '<span class="text-gray-700">' . almox_h(almox_unidade($a['unidade_id'])) . '</span>' ?></td>
        <?php endif; ?>
        <td class="px-6 py-4 text-sm text-gray-700"><?= almox_h($a['responsavel_nome'] ?: '—') ?></td>
        <td class="px-6 py-4 text-right text-sm text-gray-700"><?= (int) $a['total_bens'] ?></td>
        <td class="px-6 py-4 text-right text-sm text-gray-700 whitespace-nowrap"><?= almox_moeda($a['valor_bens']) ?></td>
        <td class="px-6 py-4 whitespace-nowrap"><?= almox_badge($ativo ? 'ativo' : 'inativo', $ativo ? 'Ativo' : 'Inativo') ?></td>
        <td class="px-6 py-4 text-right"><?= almox_acoes('amb-' . (int) $a['id'], $menu) ?></td>
    </tr>
<?php endforeach;
$corpo = (string) ob_get_clean();
$colunas = ['Ambiente'];
if ($varias) {
    $colunas[] = 'Unidade';
}
array_push($colunas, 'Responsável', almox_th_direita('Bens'), almox_th_direita('Valor'), 'Situação', almox_th_direita('Ações'));
almox_tabela($colunas, $corpo !== '' ? $corpo : almox_vazio(count($colunas), 'Nenhum ambiente cadastrado.', 'fa-solid fa-door-open'));

if (!empty($pode_cadastrar) || !empty($pode_alterar)) {
    $opUnidades = ['' => 'Selecione a unidade…'];
    foreach ($unidade_opcoes ?? [] as $u) {
        $opUnidades[(string) $u['id']] = $u['nome'];
    }
    almox_drawer('ambiente', 'Novo ambiente', patri_url('/ambientes/salvar'), $token, function () use ($opUnidades, $varias) {
        almox_campo('Nome', 'nome', ['obrigatorio' => true, 'id' => 'amb_nome', 'span' => 'full', 'placeholder' => 'Ex.: Sala 12, Laboratório de Informática']);
        almox_campo('Tipo', 'tipo', ['tipo' => 'select', 'id' => 'amb_tipo', 'opcoes' => PatrimonioModel::TIPOS_AMBIENTE]);
        almox_campo('Código', 'codigo', ['id' => 'amb_codigo', 'placeholder' => 'Opcional, ex.: S12']);
        if ($varias) {
            almox_campo('Unidade escolar', 'unidade_id', ['tipo' => 'select', 'obrigatorio' => true, 'id' => 'amb_unidade', 'span' => 'full', 'opcoes' => $opUnidades,
                'ajuda' => 'Para trocar a unidade, o ambiente precisa estar sem bens.']);
        }
        almox_campo('Bloco / prédio', 'bloco', ['id' => 'amb_bloco']);
        almox_campo('Andar', 'andar', ['id' => 'amb_andar']);
        almox_campo('Responsável', 'responsavel_nome', ['id' => 'amb_resp', 'span' => 'full']);
    });
}
require dirname(__DIR__) . '/almoxarifado/_js.php';
