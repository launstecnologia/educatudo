<?php
$nav = (string) ($biblioteca_nav ?? '');
$base = defined('URL') ? URL : '';
$circulacao = in_array($nav, ['biblioteca_circulacao', 'biblioteca_devolucoes', 'biblioteca_reservas', 'biblioteca_balcao'], true);
$gestao = in_array($nav, ['biblioteca_exemplares', 'biblioteca_etiquetas', 'biblioteca_pendencias', 'biblioteca_inventario'], true);
$ativo = 'bg-primary text-white shadow-sm';
$inativo = 'text-gray-600 hover:bg-gray-100';
$item = 'inline-flex items-center gap-2 rounded-full px-3.5 py-2 text-sm font-medium';
$escopo = $biblioteca_escopo ?? [];
?>
<style>
    /* Esconde a setinha padrão do <details> (o Tailwind compilado não tem marker:/webkit-details-marker). */
    .bib-sumario::marker { content: ''; }
    .bib-sumario::-webkit-details-marker { display: none; }
</style>
<?php if (!empty($escopo['sem_acesso'])): ?>
    <div class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">Você não está na equipe de nenhuma biblioteca. Peça à direção para vincular seu usuário.</div>
<?php elseif (!empty($escopo['mostrar'])): ?>
    <form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/ativa') ?>" class="mb-4 flex flex-wrap items-center gap-2">
        <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token ?? '') ?>">
        <input type="hidden" name="voltar" value="<?= biblioteca_h(parse_url($_SERVER['REQUEST_URI'] ?? '/admin/biblioteca', PHP_URL_PATH) ?: '/admin/biblioteca') ?>">
        <label for="biblioteca_ativa" class="text-sm font-medium text-gray-700">Biblioteca</label>
        <select id="biblioteca_ativa" name="biblioteca_id" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" onchange="this.form.submit()">
            <?php foreach ($escopo['itens'] as $bibliotecaItem): ?>
                <option value="<?= (int) $bibliotecaItem['id'] ?>" <?= (int) ($escopo['ativa_id'] ?? 0) === (int) $bibliotecaItem['id'] ? 'selected' : '' ?>><?= biblioteca_h($bibliotecaItem['nome'] ?? '') ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">Usar</button>
    </form>
<?php endif; ?>
<div class="relative z-30 mb-6 flex flex-wrap gap-1 pb-1">
    <a href="<?= biblioteca_h($base . '/admin/biblioteca') ?>" class="<?= $item ?> <?= $nav === 'biblioteca' ? $ativo : $inativo ?>">
        <i class="fa-solid fa-table-cells-large text-xs" aria-hidden="true"></i> Visão geral
    </a>
    <a href="<?= biblioteca_h($base . '/admin/biblioteca/acervo') ?>" class="<?= $item ?> <?= $nav === 'biblioteca_acervo' ? $ativo : $inativo ?>">
        <i class="fa-solid fa-book-open text-xs" aria-hidden="true"></i> Acervo
    </a>
    <details class="relative shrink-0">
        <summary class="<?= $item ?> cursor-pointer list-none bib-sumario <?= $circulacao ? $ativo : $inativo ?>">
            <i class="fa-solid fa-right-left text-xs" aria-hidden="true"></i> Circulação
            <i class="fa-solid fa-chevron-down text-[10px] opacity-70" aria-hidden="true"></i>
        </summary>
        <div class="absolute left-0 z-20 mt-2 w-52 rounded-xl border border-gray-200 bg-white py-1 shadow-lg">
            <a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" href="<?= biblioteca_h($base . '/admin/biblioteca/balcao') ?>">Balcão</a>
            <a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" href="<?= biblioteca_h($base . '/admin/biblioteca/emprestimos') ?>">Empréstimos</a>
            <a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" href="<?= biblioteca_h($base . '/admin/biblioteca/devolucoes') ?>">Devoluções</a>
            <a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" href="<?= biblioteca_h($base . '/admin/biblioteca/reservas') ?>">Reservas</a>
        </div>
    </details>
    <a href="<?= biblioteca_h($base . '/admin/biblioteca/leitores') ?>" class="<?= $item ?> <?= $nav === 'biblioteca_leitores' ? $ativo : $inativo ?>">
        <i class="fa-solid fa-users text-xs" aria-hidden="true"></i> Leitores
    </a>
    <details class="relative shrink-0">
        <summary class="<?= $item ?> cursor-pointer list-none bib-sumario <?= $gestao ? $ativo : $inativo ?>">
            <i class="fa-solid fa-sliders text-xs" aria-hidden="true"></i> Gestão
            <i class="fa-solid fa-chevron-down text-[10px] opacity-70" aria-hidden="true"></i>
        </summary>
        <div class="absolute left-0 z-20 mt-2 w-52 rounded-xl border border-gray-200 bg-white py-1 shadow-lg">
            <a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" href="<?= biblioteca_h($base . '/admin/biblioteca/exemplares') ?>">Exemplares</a>
            <a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" href="<?= biblioteca_h($base . '/admin/biblioteca/etiquetas') ?>">Etiquetas</a>
            <a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" href="<?= biblioteca_h($base . '/admin/biblioteca/pendencias') ?>">Pendências</a>
            <a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" href="<?= biblioteca_h($base . '/admin/biblioteca/inventario') ?>">Inventário</a>
        </div>
    </details>
    <a href="<?= biblioteca_h($base . '/admin/biblioteca/relatorios') ?>" class="<?= $item ?> <?= $nav === 'biblioteca_relatorios' ? $ativo : $inativo ?>">
        <i class="fa-solid fa-chart-column text-xs" aria-hidden="true"></i> Relatórios
    </a>
    <a href="<?= biblioteca_h($base . '/admin/biblioteca/configuracoes') ?>" class="<?= $item ?> <?= $nav === 'biblioteca_configuracoes' && strpos($_SERVER['REQUEST_URI'] ?? '', '/admin/biblioteca/bibliotecas') === false ? $ativo : $inativo ?>">
        <i class="fa-solid fa-gear text-xs" aria-hidden="true"></i> Configurações
    </a>
    <a href="<?= biblioteca_h($base . '/admin/biblioteca/bibliotecas') ?>" class="<?= $item ?> <?= strpos($_SERVER['REQUEST_URI'] ?? '', '/admin/biblioteca/bibliotecas') !== false ? $ativo : $inativo ?>">
        <i class="fa-solid fa-building-columns text-xs" aria-hidden="true"></i> Bibliotecas
    </a>
    <a href="<?= biblioteca_h($base . '/admin/biblioteca/classificacoes') ?>" class="<?= $item ?> <?= $nav === 'biblioteca_classificacoes' ? $ativo : $inativo ?>">
        <i class="fa-solid fa-palette text-xs" aria-hidden="true"></i> Classificação
    </a>
</div>
