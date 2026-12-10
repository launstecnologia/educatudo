<?php
require_once __DIR__ . '/_funcoes.php';

use App\Modulos\Patrimonio\Models\PatrimonioModel;

$filtros = $filtros ?? [];
$token = (string) ($csrf_token ?? '');
$varias = !empty($unidade_varias);
$patri_subtitulo = 'Conferência física dos bens por campanha. Leia o QR das etiquetas com o celular, sala por sala.';
$patri_acoes = '';
if (!empty($pode_cadastrar)) {
    $patri_acoes .= almox_btn('Novo inventário', ['icon' => 'fa-solid fa-plus',
        'attrs' => almox_abrir('campanhaForm', patri_url('/inventario/salvar'), 'Novo inventário', ['nome' => 'Inventário ' . date('m/Y')])]);
}
require __DIR__ . '/_topo.php';

almox_filtros_abre();
almox_filtro_input('Situação', 'status', (string) ($filtros['status'] ?? ''), ['opcoes' => ['' => 'Todos'] + PatrimonioModel::STATUS_CAMPANHA]);
almox_filtros_fecha(patri_url('/inventario'));

ob_start();
foreach ($campanhas ?? [] as $c):
    $r = $c['resumo'];
    $menu = almox_item_menu($c['status'] === 'aberta' ? 'Conferir' : 'Ver resultado', 'fa-solid fa-clipboard-check', ['href' => patri_url('/inventario/' . (int) $c['id'])])
        . almox_item_menu('Exportar CSV', 'fa-solid fa-file-csv', ['href' => patri_url('/exportar/inventario', ['campanha' => (int) $c['id']])]);
    $statusBadge = ['aberta' => 'info', 'encerrada' => 'ativo', 'cancelada' => 'transferido'][$c['status']] ?? 'neutro';
    ?>
    <tr class="hover:bg-gray-50">
        <td class="px-6 py-4">
            <a href="<?= almox_h(patri_url('/inventario/' . (int) $c['id'])) ?>" class="text-sm font-medium text-gray-900 hover:underline"><?= almox_h($c['nome']) ?></a>
            <div class="text-xs text-gray-500">
                <?= almox_h(implode(' · ', array_filter([$varias ? almox_unidade($c['unidade_id']) : '', $c['ambiente_nome'] ?: 'Todos os ambientes']))) ?>
            </div>
        </td>
        <td class="px-6 py-4 text-sm text-gray-700 whitespace-nowrap"><?= almox_data($c['created_at']) ?><div class="text-xs text-gray-500"><?= almox_h($c['aberta_por_nome'] ?? '') ?></div></td>
        <td class="px-6 py-4 w-56">
            <div class="flex items-center gap-2">
                <div class="flex-1 h-2 rounded-full bg-gray-100 overflow-hidden"><div class="h-2 bg-primary" style="width: <?= (int) $r['percentual'] ?>%"></div></div>
                <span class="text-xs text-gray-600 w-9 text-right"><?= (int) $r['percentual'] ?>%</span>
            </div>
            <div class="text-xs text-gray-500 mt-1"><?= (int) $r['conferidos'] ?> de <?= (int) $r['total'] ?> · <?= (int) $r['divergentes'] ?> divergência(s)</div>
        </td>
        <td class="px-6 py-4 whitespace-nowrap"><?= almox_badge($statusBadge, PatrimonioModel::STATUS_CAMPANHA[$c['status']] ?? $c['status']) ?></td>
        <td class="px-6 py-4 text-right"><?= almox_acoes('camp-' . (int) $c['id'], $menu) ?></td>
    </tr>
<?php endforeach;
$corpo = (string) ob_get_clean();
almox_tabela(['Inventário', 'Aberto em', 'Andamento', 'Situação', almox_th_direita('Ações')],
    $corpo !== '' ? $corpo : almox_vazio(5, 'Nenhum inventário ainda. Abra o primeiro e confira os bens sala por sala.', 'fa-solid fa-clipboard-check'));
?>
<div class="mt-6 p-4 rounded-lg bg-gray-50 border border-gray-200 text-sm text-gray-600">
    <p class="font-semibold text-gray-800 mb-1"><i class="fa-solid fa-circle-info mr-1"></i> Como funciona</p>
    <ol class="list-decimal ml-5 space-y-1">
        <li>Imprima as etiquetas com QR (Bens › Etiquetas QR) e cole nos bens.</li>
        <li>Abra um inventário da unidade inteira ou de um ambiente só.</li>
        <li>No celular, abra o inventário, escolha a sala onde está e leia os QR. Bem de outra sala é registrado como "achado em outro local" e o ambiente dele é atualizado.</li>
        <li>Ao encerrar, os bens que ninguém leu podem ser marcados como "não localizado".</li>
    </ol>
</div>
<?php
if (!empty($pode_cadastrar)) {
    $opUnidades = ['' => 'Selecione a unidade…'];
    foreach ($unidade_opcoes ?? [] as $u) {
        $opUnidades[(string) $u['id']] = $u['nome'];
    }
    $opAmb = almox_opcoes($ambientes ?? [], 'nome', 'Todos os ambientes da unidade', static function (array $a) use ($varias): string {
        return $a['nome'] . ($varias ? ' — ' . almox_unidade($a['unidade_id'] ?? null) : '');
    });
    almox_drawer('campanha', 'Novo inventário', patri_url('/inventario/salvar'), $token, function () use ($opUnidades, $opAmb, $varias) {
        almox_campo('Nome', 'nome', ['obrigatorio' => true, 'id' => 'camp_nome', 'span' => 'full']);
        if ($varias) {
            almox_campo('Unidade escolar', 'unidade_id', ['tipo' => 'select', 'obrigatorio' => true, 'id' => 'camp_unidade', 'span' => 'full', 'opcoes' => $opUnidades]);
        }
        almox_campo('Ambiente', 'location_id', ['tipo' => 'select', 'id' => 'camp_ambiente', 'span' => 'full', 'opcoes' => $opAmb,
            'ajuda' => 'Deixe "Todos" para conferir a unidade inteira.']);
        almox_campo('Observações', 'observacoes', ['id' => 'camp_obs', 'span' => 'full', 'placeholder' => 'Ex.: comissão de inventário, portaria nº']);
    }, ['submit' => 'Abrir inventário', 'max_w' => 'max-w-lg']);
}
require dirname(__DIR__) . '/almoxarifado/_js.php';
