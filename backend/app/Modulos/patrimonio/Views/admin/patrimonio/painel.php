<?php
require_once __DIR__ . '/_funcoes.php';

$ind = $indicadores ?? [];
$patri_subtitulo = 'Bens permanentes da escola: onde estão, com quem e quanto valem.';
$patri_acoes = almox_btn('Novo inventário', ['variant' => 'complementar', 'icon' => 'fa-solid fa-clipboard-check', 'href' => patri_url('/inventario')]);
if (!empty($pode_cadastrar)) {
    $patri_acoes .= almox_btn('Novo bem', ['icon' => 'fa-solid fa-plus', 'href' => patri_url('/bens', ['novo' => 1])]);
}
require __DIR__ . '/_topo.php';
?>

<?php if ((int) ($ind['sem_unidade'] ?? 0) > 0): ?>
    <div class="mb-6 p-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-900 text-sm flex flex-wrap items-center justify-between gap-3">
        <span><i class="fa-solid fa-triangle-exclamation mr-2"></i><?= (int) $ind['sem_unidade'] ?> bem(ns) ainda sem unidade. Defina a unidade dos ambientes e transfira os bens para eles.</span>
        <?= almox_btn('Ver ambientes', ['variant' => 'complementar', 'href' => patri_url('/ambientes')]) ?>
    </div>
<?php endif; ?>

<?php if ((int) ($ind['bens'] ?? 0) === 0): ?>
    <div class="mb-6 p-5 rounded-xl bg-blue-50 border border-blue-200 text-blue-900 text-sm">
        <p class="font-semibold mb-1"><i class="fa-solid fa-circle-info mr-2"></i>Comece pelos ambientes.</p>
        <p class="mb-3">Cadastre as salas, laboratórios e setores da escola. Depois cadastre os bens em cada ambiente e imprima as etiquetas com QR.</p>
        <div class="flex gap-2 flex-wrap">
            <?= almox_btn('Cadastrar ambientes', ['href' => patri_url('/ambientes'), 'icon' => 'fa-solid fa-door-open']) ?>
            <?= almox_btn('Cadastrar bens', ['variant' => 'complementar', 'href' => patri_url('/bens'), 'icon' => 'fa-solid fa-chair']) ?>
        </div>
    </div>
<?php endif; ?>

<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
    <?= almox_kpi('Bens ativos', (string) ($ind['bens'] ?? 0), 'fa-solid fa-chair', 'blue', patri_url('/bens')) ?>
    <?= almox_kpi('Valor de aquisição', almox_moeda($ind['valor_aquisicao'] ?? 0), 'fa-solid fa-sack-dollar', 'green', patri_url('/bens')) ?>
    <?= almox_kpi('Valor contábil', almox_moeda($ind['valor_contabil'] ?? 0), 'fa-solid fa-chart-line', 'slate', patri_url('/bens')) ?>
    <?= almox_kpi('Não localizados', (string) ($ind['nao_localizados'] ?? 0), 'fa-solid fa-magnifying-glass', (int) ($ind['nao_localizados'] ?? 0) > 0 ? 'red' : 'slate', patri_url('/bens', ['status' => 'nao_localizado'])) ?>
</div>
<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
    <?= almox_kpi('Em manutenção', (string) ($ind['manutencao'] ?? 0), 'fa-solid fa-screwdriver-wrench', (int) ($ind['manutencao'] ?? 0) > 0 ? 'amber' : 'slate', patri_url('/bens', ['status' => 'manutencao'])) ?>
    <?= almox_kpi('Emprestados', (string) ($ind['emprestados'] ?? 0), 'fa-solid fa-hand-holding', 'slate', patri_url('/bens', ['status' => 'emprestado'])) ?>
    <?= almox_kpi('Sem ambiente', (string) ($ind['sem_ambiente'] ?? 0), 'fa-solid fa-door-closed', (int) ($ind['sem_ambiente'] ?? 0) > 0 ? 'amber' : 'slate', patri_url('/bens', ['location_id' => -1])) ?>
    <?= almox_kpi('Garantia vence em 60 dias', (string) ($ind['garantia_vencendo'] ?? 0), 'fa-solid fa-shield-halved', (int) ($ind['garantia_vencendo'] ?? 0) > 0 ? 'amber' : 'slate') ?>
</div>

<?php if (!empty($campanhas)): ?>
    <section class="mb-6">
        <h3 class="text-lg font-semibold text-gray-900 mb-3">Inventários em andamento</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <?php foreach ($campanhas as $c): $r = $c['resumo']; ?>
                <a href="<?= almox_h(patri_url('/inventario/' . (int) $c['id'])) ?>" class="block bg-white rounded-xl shadow-sm border border-gray-200 p-5 hover:border-gray-300 hover:shadow-md transition-all">
                    <div class="flex items-center justify-between gap-3 mb-2">
                        <span class="font-semibold text-gray-900"><?= almox_h($c['nome']) ?></span>
                        <span class="text-sm text-gray-600"><?= (int) $r['percentual'] ?>%</span>
                    </div>
                    <div class="h-2 rounded-full bg-gray-100 overflow-hidden mb-2"><div class="h-2 bg-primary" style="width: <?= (int) $r['percentual'] ?>%"></div></div>
                    <p class="text-xs text-gray-500"><?= (int) $r['conferidos'] ?> conferidos · <?= (int) $r['pendentes'] ?> pendentes · <?= (int) $r['divergentes'] ?> divergência(s)</p>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-6 mb-6">
    <section>
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-lg font-semibold text-gray-900">Pedem atenção</h3>
            <?= almox_btn('Ver todos', ['variant' => 'link', 'href' => patri_url('/bens', ['status' => 'nao_localizado'])]) ?>
        </div>
        <?php
        ob_start();
        foreach (array_merge($atencao ?? [], $manutencao ?? [], $emprestados ?? []) as $b): ?>
            <tr class="hover:bg-gray-50">
                <td class="px-6 py-3"><a href="<?= almox_h(patri_url('/bens/' . (int) $b['id'])) ?>" class="text-sm font-medium text-gray-900 hover:underline"><?= almox_h($b['descricao']) ?></a>
                    <div class="text-xs text-gray-500"><?= almox_h($b['numero_patrimonio']) ?> · <?= almox_h(patri_local($b)) ?></div></td>
                <td class="px-6 py-3 text-sm text-gray-600"><?= almox_h($b['responsavel_nome'] ?: '—') ?></td>
                <td class="px-6 py-3 whitespace-nowrap"><?= patri_badge_status($b['status']) ?></td>
            </tr>
        <?php endforeach;
        $corpo = (string) ob_get_clean();
        almox_tabela(['Bem', 'Responsável', 'Situação'], $corpo !== '' ? $corpo : almox_vazio(3, 'Nenhum bem emprestado, em manutenção ou não localizado.', 'fa-solid fa-circle-check'));
        ?>
    </section>

    <section>
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-lg font-semibold text-gray-900">Últimas movimentações</h3>
            <?= almox_btn('Ver histórico', ['variant' => 'link', 'href' => patri_url('/movimentacoes')]) ?>
        </div>
        <?php
        ob_start();
        foreach ($movimentos ?? [] as $mv): ?>
            <tr class="hover:bg-gray-50">
                <td class="px-6 py-3"><a href="<?= almox_h(patri_url('/bens/' . (int) $mv['asset_id'])) ?>" class="text-sm font-medium text-gray-900 hover:underline"><?= almox_h($mv['descricao']) ?></a>
                    <div class="text-xs text-gray-500"><?= almox_data($mv['created_at'], true) ?> · <?= almox_h($mv['origem_nome'] ?? '—') ?><?= !empty($mv['destino_nome']) && $mv['destino_nome'] !== $mv['origem_nome'] ? ' → ' . almox_h($mv['destino_nome']) : '' ?></div></td>
                <td class="px-6 py-3 whitespace-nowrap"><?= patri_badge_movimento($mv['tipo']) ?></td>
            </tr>
        <?php endforeach;
        $corpo = (string) ob_get_clean();
        almox_tabela(['Bem', 'Tipo'], $corpo !== '' ? $corpo : almox_vazio(2, 'Nenhuma movimentação ainda.', 'fa-solid fa-right-left'));
        ?>
    </section>
</div>

<?php if (!empty($por_categoria)): ?>
    <section class="mb-6">
        <h3 class="text-lg font-semibold text-gray-900 mb-3">Bens por categoria</h3>
        <?php
        ob_start();
        foreach ($por_categoria as $pc): ?>
            <tr class="hover:bg-gray-50">
                <td class="px-6 py-3 text-sm text-gray-900"><?= almox_h($pc['categoria']) ?></td>
                <td class="px-6 py-3 text-right text-sm text-gray-700"><?= (int) $pc['total'] ?></td>
                <td class="px-6 py-3 text-right text-sm text-gray-700 whitespace-nowrap"><?= almox_moeda($pc['valor']) ?></td>
            </tr>
        <?php endforeach;
        almox_tabela(['Categoria', almox_th_direita('Bens'), almox_th_direita('Valor de aquisição')], (string) ob_get_clean());
        ?>
    </section>
<?php endif;
require dirname(__DIR__) . '/almoxarifado/_js.php';
