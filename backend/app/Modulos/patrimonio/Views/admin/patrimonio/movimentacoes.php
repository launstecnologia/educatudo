<?php
require_once __DIR__ . '/_funcoes.php';

use App\Modulos\Patrimonio\Models\PatrimonioModel;

$filtros = $filtros ?? [];
$varias = !empty($unidade_varias);
$filtrosLink = array_filter($filtros, static fn ($v) => $v !== '' && $v !== 0);
$patri_subtitulo = 'Histórico de transferências, empréstimos, manutenções e baixas. Para movimentar, use Ações na lista de bens.';
$patri_acoes = almox_btn('Exportar CSV', ['variant' => 'complementar', 'icon' => 'fa-solid fa-file-csv', 'href' => patri_url('/exportar/movimentacoes', $filtrosLink)]);
if (!empty($pode_alterar)) {
    $patri_acoes .= almox_btn('Movimentar um bem', ['icon' => 'fa-solid fa-right-left', 'href' => patri_url('/bens')]);
}
require __DIR__ . '/_topo.php';

almox_filtros_abre();
if (!empty($filtros['asset_id'])) {
    echo '<input type="hidden" name="asset_id" value="' . (int) $filtros['asset_id'] . '">';
}
almox_filtro_input('Buscar', 'q', (string) ($filtros['q'] ?? ''), ['placeholder' => 'Nº, bem, responsável, documento', 'class' => 'w-full sm:w-60']);
almox_filtro_input('Tipo', 'tipo', (string) ($filtros['tipo'] ?? ''), ['opcoes' => ['' => 'Todos'] + PatrimonioModel::TIPOS_MOVIMENTO]);
$opAmb = ['' => 'Todos'];
foreach ($ambientes ?? [] as $a) {
    $opAmb[(string) $a['id']] = $a['nome'];
}
almox_filtro_input('Ambiente', 'location_id', (string) ($filtros['location_id'] ?: ''), ['opcoes' => $opAmb]);
almox_filtro_input('De', 'de', (string) ($filtros['de'] ?? ''), ['tipo' => 'date']);
almox_filtro_input('Até', 'ate', (string) ($filtros['ate'] ?? ''), ['tipo' => 'date']);
almox_filtros_fecha(patri_url('/movimentacoes'));

ob_start();
foreach ($movimentos ?? [] as $mv):
    $de = (string) ($mv['origem_nome'] ?? '');
    $para = (string) ($mv['destino_nome'] ?? '');
    $trocaUnidade = $varias && !empty($mv['unidade_destino_id']) && (int) $mv['unidade_origem_id'] !== (int) $mv['unidade_destino_id'];
    ?>
    <tr class="hover:bg-gray-50 align-top">
        <td class="px-6 py-4 text-sm text-gray-700 whitespace-nowrap"><?= almox_data($mv['created_at'], true) ?></td>
        <td class="px-6 py-4 whitespace-nowrap"><?= patri_badge_movimento($mv['tipo']) ?></td>
        <td class="px-6 py-4">
            <a href="<?= almox_h(patri_url('/bens/' . (int) $mv['asset_id'])) ?>" class="text-sm font-medium text-gray-900 hover:underline"><?= almox_h($mv['descricao']) ?></a>
            <div class="text-xs text-gray-500 font-mono"><?= almox_h($mv['numero_patrimonio']) ?></div>
        </td>
        <td class="px-6 py-4 text-sm text-gray-700">
            <?= almox_h($de !== '' ? $de : '—') ?><?= $para !== '' && $para !== $de ? ' → ' . almox_h($para) : '' ?>
            <?php if ($trocaUnidade): ?>
                <div class="text-xs text-blue-700"><i class="fa-solid fa-school text-[10px]"></i> <?= almox_h(almox_unidade($mv['unidade_origem_id'])) ?> → <?= almox_h(almox_unidade($mv['unidade_destino_id'])) ?></div>
            <?php endif; ?>
            <?php if (!empty($mv['responsavel_destino']) && $mv['responsavel_destino'] !== $mv['responsavel_origem']): ?>
                <div class="text-xs text-gray-500"><?= almox_h($mv['responsavel_origem'] ?: '—') ?> → <?= almox_h($mv['responsavel_destino']) ?></div>
            <?php endif; ?>
        </td>
        <td class="px-6 py-4 text-sm text-gray-600"><?= almox_h($mv['motivo']) ?><?= !empty($mv['documento']) ? '<div class="text-xs text-gray-500">Doc. ' . almox_h($mv['documento']) . '</div>' : '' ?></td>
        <td class="px-6 py-4 text-sm text-gray-600"><?= almox_h($mv['usuario_nome'] ?? '—') ?></td>
    </tr>
<?php endforeach;
$corpo = (string) ob_get_clean();
almox_tabela(['Data', 'Tipo', 'Bem', 'De → para', 'Motivo', 'Por'], $corpo !== '' ? $corpo : almox_vazio(6, 'Nenhuma movimentação encontrada.', 'fa-solid fa-right-left'));
almox_paginas($paginacao ?? [], $filtrosLink);
require dirname(__DIR__) . '/almoxarifado/_js.php';
