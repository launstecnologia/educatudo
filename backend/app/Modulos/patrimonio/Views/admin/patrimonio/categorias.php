<?php
require_once __DIR__ . '/_funcoes.php';

$token = (string) ($csrf_token ?? '');
$patri_subtitulo = 'Categorias dos bens permanentes. Usadas nos filtros, no termo e nos relatórios.';
$patri_acoes = '';
if (!empty($pode_cadastrar)) {
    $patri_acoes .= almox_btn('Nova categoria', ['icon' => 'fa-solid fa-plus',
        'attrs' => almox_abrir('categoriaForm', patri_url('/categorias/salvar'), 'Nova categoria')]);
}
require __DIR__ . '/_topo.php';

ob_start();
foreach ($categorias ?? [] as $c):
    $menu = '';
    if (!empty($pode_alterar)) {
        $menu .= almox_item_menu('Renomear', 'fa-solid fa-pen', ['attrs' => almox_abrir('categoriaForm', patri_url('/categorias/' . (int) $c['id'] . '/atualizar'), 'Renomear categoria', ['nome' => $c['nome']])]);
        $menu .= almox_item_menu('Ver bens', 'fa-solid fa-chair', ['href' => patri_url('/bens', ['categoria_id' => (int) $c['id']])]);
        $menu .= '<div class="border-t border-gray-100 my-1"></div>';
        $menu .= almox_item_menu((int) $c['ativo'] === 1 ? 'Inativar' : 'Reativar', (int) $c['ativo'] === 1 ? 'fa-solid fa-ban' : 'fa-solid fa-rotate-left', [
            'post' => patri_url('/categorias/' . (int) $c['id'] . '/situacao'), 'token' => $token, 'perigo' => (int) $c['ativo'] === 1,
        ]);
    }
    ?>
    <tr class="hover:bg-gray-50 <?= (int) $c['ativo'] === 1 ? '' : 'opacity-60' ?>">
        <td class="px-6 py-4 text-sm font-medium text-gray-900"><?= almox_h($c['nome']) ?></td>
        <td class="px-6 py-4 text-right text-sm text-gray-700"><?= (int) $c['total_itens'] ?></td>
        <td class="px-6 py-4 whitespace-nowrap"><?= almox_badge((int) $c['ativo'] === 1 ? 'ativo' : 'inativo', (int) $c['ativo'] === 1 ? 'Ativa' : 'Inativa') ?></td>
        <td class="px-6 py-4 text-right"><?= almox_acoes('cat-' . (int) $c['id'], $menu) ?></td>
    </tr>
<?php endforeach;
$corpo = (string) ob_get_clean();
almox_tabela(
    ['Categoria', almox_th_direita('Bens'), 'Situação', almox_th_direita('Ações')],
    $corpo !== '' ? $corpo : almox_vazio(4, 'Nenhuma categoria cadastrada.', 'fa-solid fa-folder-tree')
);

if (!empty($pode_cadastrar) || !empty($pode_alterar)) {
    almox_drawer('categoria', 'Nova categoria', patri_url('/categorias/salvar'), $token, function () {
        almox_campo('Nome', 'nome', ['obrigatorio' => true, 'id' => 'cat_nome', 'span' => 'full']);
    }, ['max_w' => 'max-w-md']);
}
require dirname(__DIR__) . '/almoxarifado/_js.php';
