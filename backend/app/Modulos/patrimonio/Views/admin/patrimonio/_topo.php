<?php
/**
 * Cabeçalho comum do Patrimônio: trilha, título, abas, unidade e flash.
 *
 * Antes de incluir, a página define:
 * - $patri_subtitulo (string)
 * - $patri_acoes (string HTML, opcional) — botões à direita
 * - $patri_trilha_extra (lista, opcional) — itens a mais na trilha
 */
require_once __DIR__ . '/_funcoes.php';

$nav = (string) ($patri_nav ?? 'painel');
$tituloPagina = (string) ($patri_titulo ?? 'Patrimônio');
$abas = [
    'painel' => ['Visão geral', 'fa-solid fa-table-cells-large', ''],
    'bens' => ['Bens', 'fa-solid fa-chair', '/bens'],
    'ambientes' => ['Ambientes', 'fa-solid fa-door-open', '/ambientes'],
    'movimentacoes' => ['Movimentações', 'fa-solid fa-right-left', '/movimentacoes'],
    'inventario' => ['Inventário', 'fa-solid fa-clipboard-check', '/inventario'],
    'categorias' => ['Categorias', 'fa-solid fa-folder-tree', '/categorias'],
];

$trilha = [
    ['rotulo' => 'Recursos', 'url' => null],
    ['rotulo' => 'Patrimônio', 'url' => $nav === 'painel' ? null : '/admin/patrimonio'],
];
if ($nav !== 'painel') {
    $trilha[] = ['rotulo' => $abas[$nav][0] ?? $tituloPagina, 'url' => empty($patri_trilha_extra) ? null : '/admin/patrimonio' . ($abas[$nav][2] ?? '')];
}
foreach ($patri_trilha_extra ?? [] as $extra) {
    $trilha[] = $extra;
}
$trilhaItens = \App\Helpers\TrilhaAdmin::montar('', '', $trilha);
?>
<div class="mb-4">
    <?php include \App\Core\ViewPaths::layoutComponent('trilha.php'); ?>
</div>

<div class="mb-6 flex flex-wrap items-start justify-between gap-4">
    <div class="flex items-center gap-3 min-w-0">
        <span class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-2xl bg-primary text-white">
            <i class="fa-solid fa-building-columns text-lg" aria-hidden="true"></i>
        </span>
        <div class="min-w-0">
            <h2 class="text-2xl font-bold text-gray-900 mb-1 break-words"><?= almox_h($nav === 'painel' ? 'Patrimônio' : $tituloPagina) ?></h2>
            <p class="text-gray-600 text-sm">
                <?= almox_h($patri_subtitulo ?? '') ?>
                <?php if (!empty($unidade_varias)): ?>
                    <span class="ml-1 inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">
                        <i class="fa-solid fa-school text-[10px]" aria-hidden="true"></i> <?= almox_h($unidade_rotulo ?? '') ?>
                    </span>
                <?php endif; ?>
            </p>
        </div>
    </div>
    <?php if (trim((string) ($patri_acoes ?? '')) !== ''): ?>
        <div class="flex items-center gap-3 flex-wrap"><?= $patri_acoes ?></div>
    <?php endif; ?>
</div>

<?php
$clsAtivo = 'bg-primary text-white shadow-sm';
$clsInativo = 'text-gray-600 hover:bg-gray-100';
?>
<nav aria-label="Seções do patrimônio" class="mb-6 flex flex-wrap gap-1 pb-1">
    <?php foreach ($abas as $chave => [$rotulo, $icone, $caminho]): ?>
        <a href="<?= almox_h(patri_url($caminho)) ?>"
           <?= $nav === $chave ? 'aria-current="page"' : '' ?>
           class="inline-flex items-center gap-2 rounded-full px-3.5 py-2 text-sm font-medium <?= $nav === $chave ? $clsAtivo : $clsInativo ?>">
            <i class="<?= $icone ?> text-xs" aria-hidden="true"></i> <?= almox_h($rotulo) ?>
        </a>
    <?php endforeach; ?>
</nav>

<?php if (!empty($flash_message)): ?>
    <div class="mb-6 p-4 rounded-lg text-sm <?= ($flash_type ?? '') === 'success' ? 'bg-green-100 text-green-800 border border-green-200' : 'bg-red-100 text-red-800 border border-red-200' ?>" role="status">
        <?= almox_h($flash_message) ?>
    </div>
<?php endif; ?>
