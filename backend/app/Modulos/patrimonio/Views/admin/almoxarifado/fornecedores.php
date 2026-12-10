<?php
require_once __DIR__ . '/_funcoes.php';

$filtros = $filtros ?? [];
$token = (string) ($csrf_token ?? '');
$almox_subtitulo = 'Cadastro compartilhado com o Patrimônio.';
$almox_acoes = '';
if (!empty($pode_cadastrar)) {
    $almox_acoes .= almox_btn('Novo fornecedor', ['icon' => 'fa-solid fa-plus',
        'attrs' => almox_abrir('fornecedorForm', almox_url('/fornecedores'), 'Novo fornecedor')]);
}
require __DIR__ . '/_topo.php';

almox_filtros_abre();
almox_filtro_input('Buscar', 'q', (string) ($filtros['q'] ?? ''), ['placeholder' => 'Nome, CNPJ, contato ou e-mail', 'class' => 'w-full sm:w-80']);
almox_filtro_input('Situação', 'status', (string) ($filtros['status'] ?? ''), ['opcoes' => ['' => 'Todos', 'ativos' => 'Ativos', 'inativos' => 'Inativos']]);
almox_filtros_fecha(almox_url('/fornecedores'));

ob_start();
foreach ($fornecedores ?? [] as $s):
    $menu = '';
    if (!empty($pode_alterar)) {
        $menu .= almox_item_menu('Editar', 'fa-solid fa-pen', ['attrs' => almox_abrir('fornecedorForm', almox_url('/fornecedores/' . (int) $s['id'] . '/atualizar'), 'Editar fornecedor', [
            'nome' => $s['nome'], 'cnpj' => $s['cnpj'], 'contato' => $s['contato'], 'telefone' => $s['telefone'], 'email' => $s['email'], 'observacoes' => $s['observacoes'],
        ])]);
        $menu .= '<div class="border-t border-gray-100 my-1"></div>';
        $menu .= almox_item_menu((int) $s['ativo'] === 1 ? 'Inativar' : 'Reativar', (int) $s['ativo'] === 1 ? 'fa-solid fa-ban' : 'fa-solid fa-rotate-left', [
            'post' => almox_url('/fornecedores/' . (int) $s['id'] . '/situacao'), 'token' => $token, 'perigo' => (int) $s['ativo'] === 1,
        ]);
    }
    ?>
    <tr class="hover:bg-gray-50 <?= (int) $s['ativo'] === 1 ? '' : 'opacity-60' ?>">
        <td class="px-6 py-4">
            <div class="text-sm font-medium text-gray-900"><?= almox_h($s['nome']) ?></div>
            <div class="text-xs text-gray-500"><?= almox_h($s['cnpj'] ?: 'Sem CNPJ') ?></div>
        </td>
        <td class="px-6 py-4 text-sm text-gray-700">
            <?= almox_h($s['contato'] ?: '—') ?>
            <div class="text-xs text-gray-500"><?= almox_h(implode(' · ', array_filter([$s['telefone'], $s['email']]))) ?></div>
        </td>
        <td class="px-6 py-4 text-right text-sm text-gray-700"><?= (int) $s['total_entradas'] ?></td>
        <td class="px-6 py-4 text-sm text-gray-700 whitespace-nowrap"><?= almox_data($s['ultima_entrada']) ?></td>
        <td class="px-6 py-4 whitespace-nowrap"><?= almox_badge((int) $s['ativo'] === 1 ? 'ativo' : 'inativo', (int) $s['ativo'] === 1 ? 'Ativo' : 'Inativo') ?></td>
        <td class="px-6 py-4 text-right"><?= almox_acoes('forn-' . (int) $s['id'], $menu) ?></td>
    </tr>
<?php endforeach;
$corpo = (string) ob_get_clean();
almox_tabela(
    ['Fornecedor', 'Contato', almox_th_direita('Entradas'), 'Última entrada', 'Situação', almox_th_direita('Ações')],
    $corpo !== '' ? $corpo : almox_vazio(6, 'Nenhum fornecedor encontrado.', 'fa-solid fa-truck')
);

if (!empty($pode_cadastrar) || !empty($pode_alterar)) {
    almox_drawer('fornecedor', 'Novo fornecedor', almox_url('/fornecedores/salvar'), $token, function () {
        almox_campo('Nome / razão social', 'nome', ['obrigatorio' => true, 'id' => 'forn_nome', 'span' => 'full']);
        almox_campo('CNPJ / CPF', 'cnpj', ['id' => 'forn_cnpj']);
        almox_campo('Contato', 'contato', ['id' => 'forn_contato']);
        almox_campo('Telefone', 'telefone', ['tipo' => 'tel', 'id' => 'forn_tel']);
        almox_campo('E-mail', 'email', ['tipo' => 'email', 'id' => 'forn_email']);
        almox_campo('Observações', 'observacoes', ['tipo' => 'textarea', 'id' => 'forn_obs', 'span' => 'full', 'rows' => 3]);
    });
}
require __DIR__ . '/_js.php';
