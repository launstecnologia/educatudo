<?php
require_once __DIR__ . '/_funcoes.php';

$ind = $indicadores ?? [];
$almox_subtitulo = 'Estoque de materiais de consumo, requisições e movimentações.';
$almox_acoes = '';
if (!empty($pode_alterar)) {
    $almox_acoes .= almox_btn('Saída', ['variant' => 'complementar', 'icon' => 'fa-solid fa-arrow-up-from-bracket',
        'attrs' => almox_abrir('movimentoForm', almox_url('/movimentacoes'), 'Registrar saída', ['tipo' => 'saida'])]);
    $almox_acoes .= almox_btn('Entrada', ['icon' => 'fa-solid fa-plus',
        'attrs' => almox_abrir('movimentoForm', almox_url('/movimentacoes'), 'Registrar entrada', ['tipo' => 'entrada'])]);
}
require __DIR__ . '/_topo.php';
?>

<?php if ((int) ($ind['depositos_sem_unidade'] ?? 0) > 0 && !empty($unidade_varias)): ?>
    <div class="mb-6 p-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-900 text-sm flex flex-wrap items-center justify-between gap-3">
        <span><i class="fa-solid fa-triangle-exclamation mr-2"></i><?= (int) $ind['depositos_sem_unidade'] ?> depósito(s) ainda sem unidade. Eles só aparecem em "Todas as unidades".</span>
        <?= almox_btn('Definir unidade', ['variant' => 'complementar', 'href' => almox_url('/depositos')]) ?>
    </div>
<?php endif; ?>

<?php if ((int) ($ind['depositos'] ?? 0) === 0): ?>
    <div class="mb-6 p-5 rounded-xl bg-blue-50 border border-blue-200 text-blue-900 text-sm">
        <p class="font-semibold mb-1"><i class="fa-solid fa-circle-info mr-2"></i>Comece cadastrando um depósito.</p>
        <p class="mb-3">O depósito é onde o material fica guardado (almoxarifado central, cantina, laboratório…). Depois cadastre os itens e registre as entradas.</p>
        <div class="flex gap-2">
            <?= almox_btn('Cadastrar depósito', ['href' => almox_url('/depositos'), 'icon' => 'fa-solid fa-warehouse']) ?>
            <?= almox_btn('Cadastrar itens', ['variant' => 'complementar', 'href' => almox_url('/itens'), 'icon' => 'fa-solid fa-tags']) ?>
        </div>
    </div>
<?php endif; ?>

<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
    <?= almox_kpi('Valor em estoque', almox_moeda($ind['valor_estoque'] ?? 0), 'fa-solid fa-sack-dollar', 'green', almox_url('/estoque')) ?>
    <?= almox_kpi('Itens com saldo', (string) ($ind['itens_com_saldo'] ?? 0) . ' de ' . (int) ($ind['itens_ativos'] ?? 0), 'fa-solid fa-cubes', 'blue', almox_url('/estoque')) ?>
    <?= almox_kpi('Abaixo do mínimo', (string) ($ind['abaixo_minimo'] ?? 0), 'fa-solid fa-arrow-trend-down', (int) ($ind['abaixo_minimo'] ?? 0) > 0 ? 'red' : 'slate', almox_url('/itens', ['situacao' => 'abaixo_minimo'])) ?>
    <?= almox_kpi('Requisições abertas', (string) ($ind['requisicoes_abertas'] ?? 0), 'fa-solid fa-clipboard-list', (int) ($ind['requisicoes_abertas'] ?? 0) > 0 ? 'amber' : 'slate', almox_url('/requisicoes')) ?>
</div>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-6 mb-6">
    <section>
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-lg font-semibold text-gray-900">Repor estoque</h3>
            <?= almox_btn('Ver todos', ['variant' => 'link', 'href' => almox_url('/itens', ['situacao' => 'abaixo_minimo'])]) ?>
        </div>
        <?php
        ob_start();
        foreach ($abaixo_minimo ?? [] as $i): ?>
            <tr class="hover:bg-gray-50">
                <td class="px-6 py-3"><div class="text-sm font-medium text-gray-900"><?= almox_h($i['descricao']) ?></div><div class="text-xs text-gray-500"><?= almox_h($i['codigo']) ?></div></td>
                <td class="px-6 py-3 text-right text-sm font-semibold text-red-700 whitespace-nowrap"><?= almox_qtd($i['estoque_atual']) ?> <?= almox_h($i['unidade_medida']) ?></td>
                <td class="px-6 py-3 text-right text-sm text-gray-600 whitespace-nowrap"><?= almox_qtd(max((float) $i['estoque_minimo'], (float) $i['ponto_reposicao'])) ?></td>
            </tr>
        <?php endforeach;
        $corpo = (string) ob_get_clean();
        almox_tabela(['Item', almox_th_direita('Saldo'), almox_th_direita('Mínimo')], $corpo !== '' ? $corpo : almox_vazio(3, 'Nenhum item abaixo do mínimo.', 'fa-solid fa-circle-check'));
        ?>
    </section>

    <section>
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-lg font-semibold text-gray-900">Vencendo em 30 dias</h3>
            <?= almox_btn('Ver estoque', ['variant' => 'link', 'href' => almox_url('/estoque')]) ?>
        </div>
        <?php
        ob_start();
        foreach ($vencendo ?? [] as $l):
            $vencido = $l['validade'] < date('Y-m-d'); ?>
            <tr class="hover:bg-gray-50">
                <td class="px-6 py-3"><div class="text-sm font-medium text-gray-900"><?= almox_h($l['item_descricao']) ?></div><div class="text-xs text-gray-500"><?= almox_h($l['deposito_nome']) ?><?= $l['lote'] ? ' · lote ' . almox_h($l['lote']) : '' ?></div></td>
                <td class="px-6 py-3 text-right text-sm whitespace-nowrap"><?= almox_qtd($l['quantidade_atual']) ?> <?= almox_h($l['unidade_medida']) ?></td>
                <td class="px-6 py-3 text-right whitespace-nowrap"><?= almox_badge($vencido ? 'erro' : 'pendente', ($vencido ? 'Venceu ' : '') . almox_data($l['validade'])) ?></td>
            </tr>
        <?php endforeach;
        $corpo = (string) ob_get_clean();
        almox_tabela(['Lote', almox_th_direita('Qtd.'), almox_th_direita('Validade')], $corpo !== '' ? $corpo : almox_vazio(3, 'Nenhum lote vencendo.', 'fa-solid fa-circle-check'));
        ?>
    </section>
</div>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
    <section>
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-lg font-semibold text-gray-900">Requisições abertas</h3>
            <?= almox_btn('Ver todas', ['variant' => 'link', 'href' => almox_url('/requisicoes')]) ?>
        </div>
        <?php
        ob_start();
        foreach ($requisicoes ?? [] as $r): ?>
            <tr class="hover:bg-gray-50">
                <td class="px-6 py-3"><div class="text-sm font-medium text-gray-900"><?= almox_h($r['item_descricao']) ?></div><div class="text-xs text-gray-500"><?= almox_h($r['solicitante_nome']) ?><?= $r['setor'] ? ' · ' . almox_h($r['setor']) : '' ?></div></td>
                <td class="px-6 py-3 text-right text-sm whitespace-nowrap"><?= almox_qtd($r['quantidade']) ?> <?= almox_h($r['unidade_medida']) ?></td>
                <td class="px-6 py-3 text-right"><?= almox_badge_requisicao($r['status']) ?></td>
            </tr>
        <?php endforeach;
        $corpo = (string) ob_get_clean();
        almox_tabela(['Pedido', almox_th_direita('Qtd.'), almox_th_direita('Status')], $corpo !== '' ? $corpo : almox_vazio(3, 'Nenhuma requisição aberta.', 'fa-solid fa-clipboard-check'));
        ?>
    </section>

    <section>
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-lg font-semibold text-gray-900">Últimas movimentações</h3>
            <?= almox_btn('Ver histórico', ['variant' => 'link', 'href' => almox_url('/movimentacoes')]) ?>
        </div>
        <?php
        ob_start();
        foreach ($movimentos ?? [] as $mv): ?>
            <tr class="hover:bg-gray-50">
                <td class="px-6 py-3"><div class="text-sm font-medium text-gray-900"><?= almox_h($mv['item_descricao']) ?></div><div class="text-xs text-gray-500"><?= almox_data($mv['created_at'], true) ?> · <?= almox_h($mv['deposito_nome']) ?><?= $mv['deposito_destino_nome'] ? ' → ' . almox_h($mv['deposito_destino_nome']) : '' ?></div></td>
                <td class="px-6 py-3"><?= almox_badge_movimento($mv['tipo'], (float) $mv['quantidade']) ?></td>
                <td class="px-6 py-3 text-right text-sm whitespace-nowrap"><?= almox_qtd(abs((float) $mv['quantidade'])) ?> <?= almox_h($mv['unidade_medida']) ?></td>
            </tr>
        <?php endforeach;
        $corpo = (string) ob_get_clean();
        almox_tabela(['Item', 'Tipo', almox_th_direita('Qtd.')], $corpo !== '' ? $corpo : almox_vazio(3, 'Nenhuma movimentação ainda.'));
        ?>
    </section>
</div>

<?php
if (!empty($pode_alterar)) {
    require __DIR__ . '/_form_movimento.php';
}
require __DIR__ . '/_js.php';
