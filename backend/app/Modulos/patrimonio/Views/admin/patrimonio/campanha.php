<?php
require_once __DIR__ . '/_funcoes.php';

use App\Modulos\Patrimonio\Models\PatrimonioModel;

$c = $campanha ?? [];
$r = $resumo ?? ['total' => 0, 'conferidos' => 0, 'divergentes' => 0, 'pendentes' => 0, 'percentual' => 0];
$token = (string) ($csrf_token ?? '');
$varias = !empty($unidade_varias);
$id = (int) ($c['id'] ?? 0);
$aberta = ($c['status'] ?? '') === 'aberta';
$podeConferir = $aberta && !empty($pode_alterar);
$base = defined('URL') ? URL : '';

$patri_subtitulo = implode(' · ', array_filter([
    $varias ? almox_unidade($c['unidade_id'] ?? null) : '',
    $c['ambiente_nome'] ?? '' ?: 'Todos os ambientes',
    PatrimonioModel::STATUS_CAMPANHA[$c['status'] ?? ''] ?? '',
]));
$patri_titulo = (string) ($c['nome'] ?? 'Inventário');
$patri_trilha_extra = [['rotulo' => $patri_titulo]];
$patri_acoes = almox_btn('Exportar CSV', ['variant' => 'complementar', 'icon' => 'fa-solid fa-file-csv', 'href' => patri_url('/exportar/inventario', ['campanha' => $id])]);
if ($podeConferir) {
    $patri_acoes .= almox_btn('Encerrar', ['icon' => 'fa-solid fa-flag-checkered', 'attrs' => 'data-almox-abrir="encerrarForm"']);
}
require __DIR__ . '/_topo.php';

$num = static fn (string $chave, string $rotulo, string $cor = 'text-gray-900'): string =>
    '<div><p class="text-xs uppercase tracking-wider text-gray-500">' . $rotulo . '</p><p class="text-2xl font-bold ' . $cor . '" data-resumo="' . $chave . '">' . (int) $r[$chave] . '</p></div>';
?>

<?php if ($podeConferir): ?>
<section class="bg-white rounded-xl shadow-sm border border-gray-200 p-5 mb-6" id="conferencia">
    <h3 class="text-base font-semibold text-gray-900 mb-4"><i class="fa-solid fa-qrcode mr-2 text-gray-400"></i>Conferir bens</h3>
    <form id="conferirForm" method="post" action="<?= almox_h(patri_url('/inventario/' . $id . '/conferir')) ?>" class="space-y-4" data-campanha="<?= $id ?>">
        <input type="hidden" name="_token" value="<?= almox_h($token) ?>">
        <input type="hidden" name="_voltar" value="<?= almox_h(almox_voltar()) ?>">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="md:col-span-2">
                <label for="conf_local" class="block text-sm font-medium text-gray-700 mb-1">Ambiente onde você está *</label>
                <select id="conf_local" name="location_id" required class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-white text-base focus:outline-none focus:ring-2 focus:ring-purple-500">
                    <option value="">Escolha a sala…</option>
                    <?php foreach ($ambientes_conferencia ?? [] as $a): ?>
                        <option value="<?= (int) $a['id'] ?>" <?= (int) ($c['location_id'] ?? 0) === (int) $a['id'] ? 'selected' : '' ?>><?= almox_h($a['nome'] . (!empty($a['bloco']) ? ' · ' . $a['bloco'] : '')) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="conf_status" class="block text-sm font-medium text-gray-700 mb-1">Estado</label>
                <select id="conf_status" name="status_conferencia" class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-white text-base focus:outline-none focus:ring-2 focus:ring-purple-500">
                    <option value="auto">Em ordem</option>
                    <option value="avariado">Avariado</option>
                    <option value="sem_plaqueta">Sem plaqueta / etiqueta</option>
                </select>
            </div>
        </div>
        <div class="flex flex-col sm:flex-row gap-3">
            <input id="conf_numero" name="numero" autocomplete="off" inputmode="text" placeholder="Nº de patrimônio ou leitura do QR"
                   class="flex-1 px-4 py-3 border border-gray-300 rounded-lg text-base font-mono focus:outline-none focus:ring-2 focus:ring-purple-500">
            <div class="flex gap-3">
                <button type="button" id="conf_camera" class="flex-1 inline-flex items-center justify-center px-4 py-3 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">
                    <i class="fa-solid fa-camera mr-2 text-gray-500" aria-hidden="true"></i><span>Câmera</span>
                </button>
                <?= almox_btn('Conferir', ['type' => 'submit', 'icon' => 'fa-solid fa-check', 'class' => 'flex-1 justify-center py-3']) ?>
            </div>
        </div>
        <video id="conf_video" playsinline muted hidden class="w-full max-w-md rounded-xl bg-black"></video>
        <p id="conf_aviso" role="status" aria-live="polite" class="text-sm text-gray-600"></p>
        <ul id="conf_lidos" class="divide-y divide-gray-100 text-sm"></ul>
    </form>
</section>
<?php endif; ?>

<section class="bg-white rounded-xl shadow-sm border border-gray-200 p-5 mb-6">
    <div class="flex items-center gap-3 mb-4">
        <div class="flex-1 h-3 rounded-full bg-gray-100 overflow-hidden"><div class="h-3 bg-primary transition-all" data-resumo-barra style="width: <?= (int) $r['percentual'] ?>%"></div></div>
        <span class="text-sm font-semibold text-gray-700"><span data-resumo="percentual"><?= (int) $r['percentual'] ?></span>%</span>
    </div>
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <?= $num('total', 'Bens no inventário') ?>
        <?= $num('conferidos', 'Conferidos', 'text-green-700') ?>
        <?= $num('pendentes', 'Pendentes', 'text-amber-700') ?>
        <?= $num('divergentes', 'Divergências', 'text-red-700') ?>
    </div>
    <?php if (!$aberta && !empty($c['encerrada_em'])): ?>
        <p class="text-xs text-gray-500 mt-4"><?= almox_h(PatrimonioModel::STATUS_CAMPANHA[$c['status']] ?? '') ?> em <?= almox_data($c['encerrada_em'], true) ?><?= !empty($c['encerrada_por_nome']) ? ' por ' . almox_h($c['encerrada_por_nome']) : '' ?>.</p>
    <?php endif; ?>
</section>


<?php
$abas = ['' => 'Todos', 'pendentes' => 'Pendentes', 'conferidos' => 'Conferidos', 'divergentes' => 'Divergências'];
?>
<nav class="mb-3 flex flex-wrap gap-1" aria-label="Filtrar bens do inventário">
    <?php foreach ($abas as $k => $rot): ?>
        <a href="<?= almox_h(patri_url('/inventario/' . $id, ['ver' => $k])) ?>" <?= ($ver ?? '') === $k ? 'aria-current="page"' : '' ?>
           class="rounded-full px-3 py-1.5 text-sm font-medium <?= ($ver ?? '') === $k ? 'bg-gray-900 text-white' : 'text-gray-600 hover:bg-gray-100' ?>"><?= almox_h($rot) ?></a>
    <?php endforeach; ?>
</nav>
<?php
$formLinha = static function (array $i, string $status, string $rotulo, string $icone, bool $perigo) use ($id, $token): string {
    $cor = $perigo ? 'text-red-600 hover:bg-red-50' : 'text-gray-700 hover:bg-gray-50';

    return '<form method="post" action="' . almox_h(patri_url('/inventario/' . $id . '/conferir')) . '"'
        . ($perigo ? ' data-almox-confirmar="Marcar ' . almox_h($i['numero_patrimonio']) . ' como não localizado?"' : '') . '>'
        . '<input type="hidden" name="_token" value="' . almox_h($token) . '">'
        . '<input type="hidden" name="_voltar" value="' . almox_h(almox_voltar()) . '">'
        . '<input type="hidden" name="numero" value="' . almox_h($i['numero_patrimonio']) . '">'
        . '<input type="hidden" name="location_id" value="' . (int) $i['location_id'] . '">'
        . '<input type="hidden" name="status_conferencia" value="' . almox_h($status) . '">'
        . '<button type="submit" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm ' . $cor . '"><i class="' . $icone . ' w-4 text-center"></i> ' . almox_h($rotulo) . '</button></form>';
};
ob_start();
foreach ($itens ?? [] as $i):
    $menu = almox_item_menu('Abrir ficha', 'fa-solid fa-id-card', ['href' => patri_url('/bens/' . (int) $i['id'])]);
    if ($podeConferir) {
        if (!empty($i['location_id'])) {
            $menu .= $formLinha($i, 'ok', 'Conferido no local', 'fa-solid fa-check', false);
        }
        $menu .= $formLinha($i, 'nao_localizado', 'Não localizado', 'fa-solid fa-magnifying-glass', true);
    }
    ?>
    <tr class="hover:bg-gray-50">
        <td class="px-6 py-3 whitespace-nowrap text-sm font-mono text-gray-700"><?= almox_h($i['numero_patrimonio']) ?></td>
        <td class="px-6 py-3 text-sm text-gray-900"><?= almox_h($i['descricao']) ?></td>
        <td class="px-6 py-3 text-sm text-gray-700"><?= almox_h($i['ambiente_nome'] ?: 'Sem ambiente') ?></td>
        <td class="px-6 py-3 whitespace-nowrap"><?= patri_badge_conferencia($i['status_conferencia']) ?></td>
        <td class="px-6 py-3 text-sm text-gray-600">
            <?php if (!empty($i['conferido_em'])): ?>
                <?= almox_data($i['conferido_em'], true) ?><?= !empty($i['conferido_local']) ? ' · ' . almox_h($i['conferido_local']) : '' ?>
                <?php if (!empty($i['conferencia_obs'])): ?><div class="text-xs text-gray-500"><?= almox_h($i['conferencia_obs']) ?></div><?php endif; ?>
            <?php else: ?>—<?php endif; ?>
        </td>
        <td class="px-6 py-3 text-right"><?= almox_acoes('ci-' . (int) $i['id'], $menu) ?></td>
    </tr>
<?php endforeach;
$corpo = (string) ob_get_clean();
almox_tabela(['Nº', 'Bem', 'Ambiente', 'Resultado', 'Conferência', almox_th_direita('Ações')],
    $corpo !== '' ? $corpo : almox_vazio(6, 'Nenhum bem nesta lista.', 'fa-solid fa-clipboard-check'));

if ($podeConferir) {
    almox_drawer('encerrar', 'Encerrar inventário', patri_url('/inventario/' . $id . '/encerrar'), $token, function () use ($r) {
        ?>
        <div class="md:col-span-2 space-y-4 text-sm text-gray-700">
            <p>Ao encerrar, não dá mais para conferir bens neste inventário. O resultado continua disponível e pode ser exportado.</p>
            <?php if ((int) $r['pendentes'] > 0): ?>
                <label class="flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 p-4">
                    <input type="checkbox" name="marcar_pendentes" value="1" checked class="mt-1 rounded border-gray-300">
                    <span>Marcar os <b><?= (int) $r['pendentes'] ?></b> bem(ns) não conferido(s) como <b>não localizado</b>.</span>
                </label>
            <?php else: ?>
                <p class="rounded-lg bg-green-50 border border-green-200 p-4 text-green-800">Todos os bens foram conferidos.</p>
            <?php endif; ?>
        </div>
        <?php
    }, ['submit' => 'Encerrar inventário', 'max_w' => 'max-w-lg']);
    ?>
    <form method="post" action="<?= almox_h(patri_url('/inventario/' . $id . '/cancelar')) ?>" class="mt-6 text-right"
          data-almox-confirmar="Cancelar este inventário? As conferências feitas continuam no histórico dos bens.">
        <input type="hidden" name="_token" value="<?= almox_h($token) ?>">
        <button type="submit" class="text-sm text-red-600 hover:underline">Cancelar inventário</button>
    </form>
    <script defer src="<?= almox_h($base) ?>/assets/zxing-browser/zxing-browser.min.js"></script>
    <?php require __DIR__ . '/_leitura_js.php';
}
require dirname(__DIR__) . '/almoxarifado/_js.php';
