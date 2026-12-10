<?php
require_once __DIR__ . '/_funcoes.php';

$filtros = $filtros ?? [];
$token = (string) ($csrf_token ?? '');
$almox_subtitulo = 'Pedidos de material dos setores, turmas e professores.';
$almox_acoes = '';
if (!empty($pode_cadastrar)) {
    $almox_acoes .= almox_btn('Nova requisição', ['icon' => 'fa-solid fa-plus',
        'attrs' => almox_abrir('requisicaoForm', almox_url('/requisicoes/salvar'), 'Nova requisição', ['solicitante_nome' => $solicitante_padrao ?? ''])]);
}
require __DIR__ . '/_topo.php';

$abasStatus = ['abertas' => 'Abertas', 'pendente' => 'Pendentes', 'aprovada' => 'Aprovadas', 'atendida' => 'Atendidas', 'rejeitada' => 'Rejeitadas', 'cancelada' => 'Canceladas', 'todas' => 'Todas'];
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div class="flex flex-wrap gap-1" role="tablist" aria-label="Status">
        <?php foreach ($abasStatus as $chave => $rotulo):
            $ativo = ($filtros['status'] ?? 'abertas') === $chave; ?>
            <a href="<?= almox_h(almox_url('/requisicoes', ['status' => $chave, 'q' => $filtros['q'] ?? ''])) ?>"
               class="px-3 py-1.5 rounded-lg text-sm font-medium <?= $ativo ? 'bg-gray-900 text-white' : 'bg-white border border-gray-300 text-gray-700 hover:bg-gray-50' ?>"
               <?= $ativo ? 'aria-current="page"' : '' ?>><?= almox_h($rotulo) ?></a>
        <?php endforeach; ?>
    </div>
    <form method="get" class="flex gap-2">
        <input type="hidden" name="status" value="<?= almox_h($filtros['status'] ?? 'abertas') ?>">
        <input type="search" name="q" value="<?= almox_h($filtros['q'] ?? '') ?>" placeholder="Item, solicitante ou setor" class="w-64 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
        <?= almox_btn('Buscar', ['variant' => 'complementar', 'type' => 'submit', 'icon' => 'fa-solid fa-magnifying-glass']) ?>
    </form>
</div>

<?php
ob_start();
foreach ($requisicoes ?? [] as $r):
    $aberta = in_array($r['status'], ['pendente', 'aprovada'], true);
    $semSaldo = $aberta && (float) $r['saldo_deposito'] + 0.0005 < (float) $r['quantidade'];
    $menu = '';
    if (!empty($pode_alterar) && $aberta) {
        $menu .= almox_item_menu('Atender e baixar estoque', 'fa-solid fa-dolly', [
            'post' => almox_url('/requisicoes/' . (int) $r['id'] . '/atender'), 'token' => $token,
            'confirmar' => 'Atender a requisição e baixar ' . almox_qtd($r['quantidade']) . ' ' . $r['unidade_medida'] . ' de "' . $r['item_descricao'] . '"?',
        ]);
        if ($r['status'] === 'pendente') {
            $menu .= almox_item_menu('Aprovar', 'fa-solid fa-check', ['post' => almox_url('/requisicoes/' . (int) $r['id'] . '/aprovar'), 'token' => $token]);
            $menu .= almox_item_menu('Rejeitar', 'fa-solid fa-xmark', ['perigo' => true, 'post' => almox_url('/requisicoes/' . (int) $r['id'] . '/rejeitar'), 'token' => $token,
                'confirmar' => 'Rejeitar esta requisição?']);
        }
        $menu .= '<div class="border-t border-gray-100 my-1"></div>';
        $menu .= almox_item_menu('Cancelar', 'fa-solid fa-ban', ['perigo' => true, 'post' => almox_url('/requisicoes/' . (int) $r['id'] . '/cancelar'), 'token' => $token,
            'confirmar' => 'Cancelar esta requisição?']);
    }
    ?>
    <tr class="hover:bg-gray-50 align-top">
        <td class="px-6 py-4 text-sm text-gray-500 whitespace-nowrap">#<?= (int) $r['id'] ?><div class="text-xs"><?= almox_data($r['created_at']) ?></div></td>
        <td class="px-6 py-4">
            <div class="text-sm font-medium text-gray-900"><?= almox_h($r['item_descricao']) ?></div>
            <div class="text-xs text-gray-500"><?= almox_h($r['deposito_nome']) ?><?= !empty($unidade_varias) ? ' · ' . almox_h(almox_unidade($r['unidade_id'])) : '' ?></div>
        </td>
        <td class="px-6 py-4 text-sm text-gray-700">
            <?= almox_h($r['solicitante_nome']) ?>
            <div class="text-xs text-gray-500"><?= almox_h(implode(' · ', array_filter([$r['setor'] ?? '', $r['turma_nome'] ?? '']))) ?></div>
            <div class="text-xs text-gray-400 italic"><?= almox_h($r['justificativa']) ?></div>
        </td>
        <td class="px-6 py-4 text-right whitespace-nowrap">
            <span class="text-sm font-semibold text-gray-900"><?= almox_qtd($r['quantidade']) ?></span>
            <span class="text-xs text-gray-500"><?= almox_h($r['unidade_medida']) ?></span>
            <?php if ($semSaldo): ?><div class="text-xs text-red-600">saldo: <?= almox_qtd($r['saldo_deposito']) ?></div><?php endif; ?>
        </td>
        <td class="px-6 py-4 whitespace-nowrap">
            <?= almox_badge_requisicao($r['status']) ?>
            <?php if (!empty($r['observacoes'])): ?><div class="text-xs text-gray-500 mt-1"><?= almox_h($r['observacoes']) ?></div><?php endif; ?>
            <?php if ($r['status'] === 'atendida'): ?><div class="text-xs text-gray-500 mt-1"><?= almox_data($r['atendido_em']) ?></div><?php endif; ?>
        </td>
        <td class="px-6 py-4 text-right"><?= almox_acoes('req-' . (int) $r['id'], $menu) ?></td>
    </tr>
<?php endforeach;
$corpo = (string) ob_get_clean();
almox_tabela(
    ['Nº', 'Item', 'Solicitante', almox_th_direita('Qtd.'), 'Status', almox_th_direita('Ações')],
    $corpo !== '' ? $corpo : almox_vazio(6, 'Nenhuma requisição encontrada.', 'fa-solid fa-clipboard-list')
);
almox_paginas($paginacao ?? [], $filtros);

if (!empty($pode_cadastrar)) {
    $rotuloDeposito = static fn (array $w): string => $w['nome'] . (!empty($unidade_varias) ? ' — ' . almox_unidade($w['unidade_id'] ?? null) : '');
    $opItens = almox_opcoes($itens_ativos ?? [], 'descricao', 'Selecione o item…', static fn ($i) => $i['codigo'] . ' — ' . $i['descricao'] . ' (' . $i['unidade_medida'] . ')');
    $opDep = almox_opcoes($depositos_ativos ?? [], 'nome', 'Selecione o depósito…', $rotuloDeposito);
    $opTurmas = almox_opcoes($turmas ?? [], 'nome', 'Nenhuma');
    almox_drawer('requisicao', 'Nova requisição', almox_url('/requisicoes/salvar'), $token, function () use ($opItens, $opDep, $opTurmas) {
        almox_campo('Item', 'item_id', ['tipo' => 'select', 'obrigatorio' => true, 'id' => 'req_item', 'span' => 'full', 'opcoes' => $opItens]);
        almox_campo('Depósito', 'warehouse_id', ['tipo' => 'select', 'obrigatorio' => true, 'id' => 'req_dep', 'opcoes' => $opDep]);
        almox_campo('Quantidade', 'quantidade', ['tipo' => 'number', 'obrigatorio' => true, 'id' => 'req_qtd', 'attrs' => 'step="0.001" min="0.001"']);
        almox_campo('Solicitante', 'solicitante_nome', ['obrigatorio' => true, 'id' => 'req_solic']);
        almox_campo('Setor / projeto', 'setor', ['id' => 'req_setor']);
        almox_campo('Turma', 'turma_id', ['tipo' => 'select', 'id' => 'req_turma', 'span' => 'full', 'opcoes' => $opTurmas]);
        almox_campo('Justificativa', 'justificativa', ['tipo' => 'textarea', 'obrigatorio' => true, 'id' => 'req_just', 'span' => 'full', 'rows' => 3]);
    }, ['submit' => 'Criar requisição']);
}
require __DIR__ . '/_js.php';
