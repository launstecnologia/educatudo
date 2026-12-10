<?php
/**
 * Cabeçalho comum do Almoxarifado: trilha, título, abas, unidade e flash.
 *
 * Antes de incluir, a página define:
 * - $almox_subtitulo (string)
 * - $almox_acoes (string HTML, opcional) — botões à direita
 */
require_once __DIR__ . '/_funcoes.php';

$nav = (string) ($almox_nav ?? 'painel');
$tituloPagina = (string) ($almox_titulo ?? 'Almoxarifado');

$trilha = [
    ['rotulo' => 'Recursos', 'url' => null],
    ['rotulo' => 'Almoxarifado', 'url' => $nav === 'painel' ? null : '/admin/almoxarifado'],
];
if ($nav !== 'painel') {
    $trilha[] = ['rotulo' => $tituloPagina];
}
$trilhaItens = \App\Helpers\TrilhaAdmin::montar('', '', $trilha);
?>
<div class="mb-4">
    <?php include \App\Core\ViewPaths::layoutComponent('trilha.php'); ?>
</div>

<div class="mb-6 flex flex-wrap items-start justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-primary text-white">
            <i class="fa-solid fa-box-open text-lg" aria-hidden="true"></i>
        </span>
        <div>
            <h2 class="text-2xl font-bold text-gray-900 mb-1"><?= almox_h($nav === 'painel' ? 'Almoxarifado' : $tituloPagina) ?></h2>
            <p class="text-gray-600 text-sm">
                <?= almox_h($almox_subtitulo ?? '') ?>
                <?php if (!empty($unidade_varias)): ?>
                    <span class="ml-1 inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">
                        <i class="fa-solid fa-school text-[10px]" aria-hidden="true"></i> <?= almox_h($unidade_rotulo ?? '') ?>
                    </span>
                <?php endif; ?>
            </p>
        </div>
    </div>
    <?php if (trim((string) ($almox_acoes ?? '')) !== ''): ?>
        <div class="flex items-center gap-3 flex-wrap"><?= $almox_acoes ?></div>
    <?php endif; ?>
</div>

<?php
$abas = [
    'painel' => ['Visão geral', 'fa-solid fa-table-cells-large', ''],
    'itens' => ['Itens', 'fa-solid fa-tags', '/itens'],
    'estoque' => ['Estoque', 'fa-solid fa-cubes', '/estoque'],
    'movimentacoes' => ['Movimentações', 'fa-solid fa-right-left', '/movimentacoes'],
    'requisicoes' => ['Requisições', 'fa-solid fa-clipboard-list', '/requisicoes'],
    'depositos' => ['Depósitos', 'fa-solid fa-warehouse', '/depositos'],
    'fornecedores' => ['Fornecedores', 'fa-solid fa-truck', '/fornecedores'],
    'categorias' => ['Categorias', 'fa-solid fa-folder-tree', '/categorias'],
];
$clsAtivo = 'bg-primary text-white shadow-sm';
$clsInativo = 'text-gray-600 hover:bg-gray-100';
?>
<nav aria-label="Seções do almoxarifado" class="mb-6 flex flex-wrap gap-1 pb-1">
    <?php foreach ($abas as $chave => [$rotulo, $icone, $caminho]): ?>
        <a href="<?= almox_h(almox_url($caminho)) ?>"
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
