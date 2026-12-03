<?php
$nav = (string) ($biblioteca_nav ?? '');
$base = defined('URL') ? URL : '';
$circulacao = in_array($nav, ['biblioteca_circulacao', 'biblioteca_devolucoes', 'biblioteca_reservas'], true);
$gestao = in_array($nav, ['biblioteca_exemplares', 'biblioteca_pendencias', 'biblioteca_inventario'], true);
$ativo = 'bg-primary text-white shadow-sm';
$inativo = 'text-gray-600 hover:bg-gray-100';
$item = 'inline-flex items-center gap-2 rounded-full px-3.5 py-2 text-sm font-medium';
?>
<div class="relative z-30 mb-6 flex flex-wrap gap-1 pb-1">
    <a href="<?= biblioteca_h($base . '/admin/biblioteca') ?>" class="<?= $item ?> <?= $nav === 'biblioteca' ? $ativo : $inativo ?>">
        <i class="fa-solid fa-table-cells-large text-xs" aria-hidden="true"></i> Visão geral
    </a>
    <a href="<?= biblioteca_h($base . '/admin/biblioteca/acervo') ?>" class="<?= $item ?> <?= $nav === 'biblioteca_acervo' ? $ativo : $inativo ?>">
        <i class="fa-solid fa-book-open text-xs" aria-hidden="true"></i> Acervo
    </a>
    <details class="relative shrink-0">
        <summary class="<?= $item ?> cursor-pointer list-none marker:content-none [&::-webkit-details-marker]:hidden <?= $circulacao ? $ativo : $inativo ?>">
            <i class="fa-solid fa-right-left text-xs" aria-hidden="true"></i> Circulação
            <i class="fa-solid fa-chevron-down text-[10px] opacity-70" aria-hidden="true"></i>
        </summary>
        <div class="absolute left-0 z-20 mt-2 w-52 rounded-xl border border-gray-200 bg-white py-1 shadow-lg">
            <a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" href="<?= biblioteca_h($base . '/admin/biblioteca/emprestimos') ?>">Empréstimos</a>
            <a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" href="<?= biblioteca_h($base . '/admin/biblioteca/devolucoes') ?>">Devoluções</a>
            <a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" href="<?= biblioteca_h($base . '/admin/biblioteca/reservas') ?>">Reservas</a>
        </div>
    </details>
    <a href="<?= biblioteca_h($base . '/admin/biblioteca/leitores') ?>" class="<?= $item ?> <?= $nav === 'biblioteca_leitores' ? $ativo : $inativo ?>">
        <i class="fa-solid fa-users text-xs" aria-hidden="true"></i> Leitores
    </a>
    <details class="relative shrink-0">
        <summary class="<?= $item ?> cursor-pointer list-none marker:content-none [&::-webkit-details-marker]:hidden <?= $gestao ? $ativo : $inativo ?>">
            <i class="fa-solid fa-sliders text-xs" aria-hidden="true"></i> Gestão
            <i class="fa-solid fa-chevron-down text-[10px] opacity-70" aria-hidden="true"></i>
        </summary>
        <div class="absolute left-0 z-20 mt-2 w-52 rounded-xl border border-gray-200 bg-white py-1 shadow-lg">
            <a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" href="<?= biblioteca_h($base . '/admin/biblioteca/exemplares') ?>">Exemplares</a>
            <a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" href="<?= biblioteca_h($base . '/admin/biblioteca/pendencias') ?>">Pendências</a>
            <a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" href="<?= biblioteca_h($base . '/admin/biblioteca/inventario') ?>">Inventário</a>
        </div>
    </details>
    <a href="<?= biblioteca_h($base . '/admin/biblioteca/relatorios') ?>" class="<?= $item ?> <?= $nav === 'biblioteca_relatorios' ? $ativo : $inativo ?>">
        <i class="fa-solid fa-chart-column text-xs" aria-hidden="true"></i> Relatórios
    </a>
    <a href="<?= biblioteca_h($base . '/admin/biblioteca/configuracoes') ?>" class="<?= $item ?> <?= $nav === 'biblioteca_configuracoes' ? $ativo : $inativo ?>">
        <i class="fa-solid fa-gear text-xs" aria-hidden="true"></i> Configurações
    </a>
</div>
