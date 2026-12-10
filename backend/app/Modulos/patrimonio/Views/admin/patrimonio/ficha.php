<?php
require_once __DIR__ . '/_funcoes.php';

use App\Modulos\Patrimonio\Models\PatrimonioModel;

$b = $bem ?? [];
$dep = $depreciacao ?? [];
$varias = !empty($unidade_varias);
$id = (int) ($b['id'] ?? 0);

$patri_subtitulo = 'Nº ' . ($b['numero_patrimonio'] ?? '') . ' · ' . (PatrimonioModel::STATUS_BEM[$b['status'] ?? ''] ?? '');
$patri_titulo = (string) ($b['descricao'] ?? 'Bem');
$patri_trilha_extra = [['rotulo' => (string) ($b['numero_patrimonio'] ?? '')]];
$patri_acoes = almox_btn('Etiqueta', ['variant' => 'complementar', 'icon' => 'fa-solid fa-qrcode', 'href' => patri_url('/etiquetas', ['id' => $id]), 'attrs' => 'target="_blank"'])
    . almox_btn('Termo', ['variant' => 'complementar', 'icon' => 'fa-solid fa-file-signature', 'attrs' => 'data-almox-abrir="termoForm"']);
$menu = '';
if (!empty($pode_alterar)) {
    if (($b['status'] ?? '') !== 'baixado') {
        $menu .= almox_item_menu('Editar dados', 'fa-solid fa-pen', ['attrs' => almox_abrir('bemForm', patri_url('/bens/' . $id . '/atualizar'), 'Editar bem', [
            'modo' => 'editar', 'numero_patrimonio' => $b['numero_patrimonio'], 'descricao' => $b['descricao'], 'categoria_id' => $b['categoria_id'],
            'marca' => $b['marca'], 'modelo' => $b['modelo'], 'numero_serie' => $b['numero_serie'], 'origem' => $b['origem'],
            'data_aquisicao' => $b['data_aquisicao'], 'valor_aquisicao' => $b['valor_aquisicao'], 'nota_fiscal' => $b['nota_fiscal'],
            'fornecedor_id' => $b['fornecedor_id'], 'vida_util_meses' => $b['vida_util_meses'], 'garantia_ate' => $b['garantia_ate'],
            'observacoes' => $b['observacoes'], 'unidade_id' => $b['unidade_id'],
        ])]);
    }
    $menu .= patri_menu_movimentos($b);
}
if ($menu !== '') {
    $patri_acoes .= almox_acoes('ficha-' . $id, $menu);
}
require __DIR__ . '/_topo.php';

$linha = static function (string $rotulo, string $valor): void {
    echo '<div class="py-2 grid grid-cols-5 gap-3 text-sm"><dt class="col-span-2 text-gray-500">' . almox_h($rotulo) . '</dt><dd class="col-span-3 text-gray-900 break-words">' . ($valor !== '' ? almox_h($valor) : '—') . '</dd></div>';
};
$garantiaVencida = !empty($b['garantia_ate']) && $b['garantia_ate'] < date('Y-m-d');
?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-6">
    <section class="xl:col-span-2 bg-white rounded-xl shadow-sm border border-gray-200 p-6">
        <h3 class="text-base font-semibold text-gray-900 mb-2">Identificação</h3>
        <dl class="divide-y divide-gray-100">
            <?php
            $linha('Nº de patrimônio', (string) $b['numero_patrimonio']);
            $linha('Categoria', (string) ($b['categoria_nome'] ?? ''));
            $linha('Marca / modelo', trim(($b['marca'] ?? '') . ' ' . ($b['modelo'] ?? '')));
            $linha('Nº de série', (string) ($b['numero_serie'] ?? ''));
            $linha('Origem', PatrimonioModel::ORIGENS[$b['origem']] ?? (string) $b['origem']);
            if ($varias) {
                $linha('Unidade', almox_unidade($b['unidade_id']));
            }
            $linha('Ambiente', patri_local($b) . (!empty($b['ambiente_andar']) ? ' · ' . $b['ambiente_andar'] : ''));
            $linha('Responsável', (string) ($b['responsavel_nome'] ?? ''));
            $linha('Observações', (string) ($b['observacoes'] ?? ''));
            ?>
        </dl>
    </section>

    <section class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 flex flex-col items-center text-center">
        <div class="mb-3"><?= patri_badge_status((string) $b['status']) ?></div>
        <?php if (!empty($qr)): ?>
            <img src="<?= almox_h($qr) ?>" alt="QR do bem <?= almox_h($b['numero_patrimonio']) ?>" width="168" height="168" class="mb-2">
        <?php endif; ?>
        <p class="font-mono text-lg font-semibold text-gray-900"><?= almox_h($b['numero_patrimonio']) ?></p>
        <p class="text-xs text-gray-500 mt-1">Leia o QR com o celular para abrir esta ficha ou conferir o bem no inventário.</p>
    </section>
</div>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-6">
    <section class="xl:col-span-2 bg-white rounded-xl shadow-sm border border-gray-200 p-6">
        <h3 class="text-base font-semibold text-gray-900 mb-2">Aquisição e depreciação</h3>
        <dl class="divide-y divide-gray-100">
            <?php
            $linha('Data de aquisição', almox_data($b['data_aquisicao']));
            $linha('Nota fiscal', (string) ($b['nota_fiscal'] ?? ''));
            $linha('Fornecedor', (string) ($b['fornecedor_nome'] ?? ''));
            $linha('Valor de aquisição', almox_moeda($b['valor_aquisicao']));
            $linha('Vida útil', (int) $b['vida_util_meses'] . ' meses' . (!empty($dep['fim']) ? ' (até ' . almox_data($dep['fim']) . ')' : ''));
            $linha('Depreciação mensal', almox_moeda($dep['mensal'] ?? 0));
            $linha('Depreciação acumulada', almox_moeda($dep['acumulada'] ?? 0) . ' em ' . (int) ($dep['meses'] ?? 0) . ' mês(es)');
            $linha('Garantia até', almox_data($b['garantia_ate']) . ($garantiaVencida ? ' (vencida)' : ''));
            ?>
        </dl>
    </section>
    <section class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
        <h3 class="text-base font-semibold text-gray-900 mb-4">Valor contábil hoje</h3>
        <p class="text-3xl font-bold text-gray-900 mb-1"><?= almox_moeda($dep['contabil'] ?? $b['valor_aquisicao']) ?></p>
        <p class="text-sm text-gray-500 mb-4"><?= almox_h(number_format((float) ($dep['percentual'] ?? 0), 1, ',', '.')) ?>% depreciado (método linear)</p>
        <div class="h-2 rounded-full bg-gray-100 overflow-hidden"><div class="h-2 bg-amber-400" style="width: <?= min(100, (float) ($dep['percentual'] ?? 0)) ?>%"></div></div>
        <?php if ((float) $b['valor_aquisicao'] <= 0 || empty($b['data_aquisicao'])): ?>
            <p class="text-xs text-gray-500 mt-3">Informe data e valor de aquisição para calcular a depreciação.</p>
        <?php endif; ?>
    </section>
</div>

<section class="mb-6">
    <div class="flex items-center justify-between mb-3">
        <h3 class="text-lg font-semibold text-gray-900">Histórico</h3>
        <?= almox_btn('Ver em movimentações', ['variant' => 'link', 'href' => patri_url('/movimentacoes', ['asset_id' => $id])]) ?>
    </div>
    <?php
    ob_start();
    foreach ($historico ?? [] as $h):
        $conf = $h['origem'] === 'conferencia';
        $de = (string) ($h['origem_nome'] ?? '');
        $para = (string) ($h['destino_nome'] ?? '');
        if (!$conf && $varias && (int) ($h['unidade_origem_id'] ?? 0) !== (int) ($h['unidade_destino_id'] ?? 0) && !empty($h['unidade_destino_id'])) {
            $de .= ' (' . almox_unidade($h['unidade_origem_id']) . ')';
            $para .= ' (' . almox_unidade($h['unidade_destino_id']) . ')';
        }
        ?>
        <tr class="hover:bg-gray-50 align-top">
            <td class="px-6 py-3 text-sm text-gray-700 whitespace-nowrap"><?= almox_data($h['created_at'], true) ?></td>
            <td class="px-6 py-3 whitespace-nowrap"><?= $conf ? patri_badge_conferencia($h['tipo']) : patri_badge_movimento($h['tipo']) ?></td>
            <td class="px-6 py-3 text-sm text-gray-700">
                <?php if ($conf): ?>
                    Inventário<?= !empty($h['campanha_nome']) ? ' "' . almox_h($h['campanha_nome']) . '"' : '' ?><?= $para !== '' ? ' · ' . almox_h($para) : '' ?>
                <?php else: ?>
                    <?= almox_h($de !== '' ? $de : '—') ?><?= $para !== '' && $para !== $de ? ' → ' . almox_h($para) : '' ?>
                    <?php if (!empty($h['responsavel_destino']) && $h['responsavel_destino'] !== $h['responsavel_origem']): ?>
                        <div class="text-xs text-gray-500">Responsável: <?= almox_h($h['responsavel_origem'] ?: '—') ?> → <?= almox_h($h['responsavel_destino']) ?></div>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if (!empty($h['motivo'])): ?><div class="text-xs text-gray-500"><?= almox_h($h['motivo']) ?><?= !empty($h['documento']) ? ' · Doc. ' . almox_h($h['documento']) : '' ?></div><?php endif; ?>
            </td>
            <td class="px-6 py-3 text-sm text-gray-600"><?= almox_h($h['usuario_nome'] ?? '—') ?></td>
        </tr>
    <?php endforeach;
    $corpo = (string) ob_get_clean();
    almox_tabela(['Data', 'Evento', 'Detalhe', 'Por'], $corpo !== '' ? $corpo : almox_vazio(4, 'Sem movimentações nem conferências.', 'fa-solid fa-clock-rotate-left'));
    ?>
</section>

<?php
if (!empty($pode_cadastrar) || !empty($pode_alterar)) {
    require __DIR__ . '/_form_bem.php';
    require __DIR__ . '/_form_movimento.php';
}
$termo_query = ['id' => $id];
$termo_responsavel = (string) ($b['responsavel_nome'] ?? '');
require __DIR__ . '/_form_termo.php';
require dirname(__DIR__) . '/almoxarifado/_js.php';
