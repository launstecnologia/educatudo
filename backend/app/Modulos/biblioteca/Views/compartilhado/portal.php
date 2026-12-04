<?php
require_once __DIR__ . '/_ui.php';
$base = defined('URL') ? URL : '';
$destino = $base . ($base_url ?? '/biblioteca');
$aba = $aba ?? 'catalogo';
?>
<div class="max-w-5xl mx-auto">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h1 class="text-2xl font-bold text-gray-900">Biblioteca</h1>
        <div class="flex gap-2 text-sm">
            <a class="px-3 py-1.5 rounded-full <?= $aba === 'catalogo' ? 'bg-primary text-white' : 'bg-white border' ?>" href="<?= biblioteca_h($destino) ?>">Catálogo</a>
            <a class="px-3 py-1.5 rounded-full <?= $aba === 'meus' ? 'bg-primary text-white' : 'bg-white border' ?>" href="<?= biblioteca_h($destino . '/meus') ?>">Meus empréstimos</a>
        </div>
    </div>
    <?php if (!empty($leitor) && (int) ($leitor['ativo'] ?? 0) !== 1): ?>
        <div class="mb-4 rounded-lg px-4 py-3 text-sm bg-amber-50 text-amber-800">Seu cadastro de leitor está desativado. Procure a secretaria para voltar a reservar.</div>
    <?php endif; ?>
    <?php if (!empty($flash_message)): ?>
        <div class="mb-4 rounded-lg px-4 py-3 text-sm <?= ($flash_type ?? '') === 'success' ? 'bg-green-50 text-green-800' : 'bg-red-50 text-red-800' ?>"><?= biblioteca_h($flash_message) ?></div>
    <?php endif; ?>

    <?php if ($aba === 'meus'): ?>
        <div class="space-y-3">
            <?php if (empty($emprestimos) && empty($reservas)): ?>
                <p class="text-gray-500 text-sm">Você não tem empréstimos nem reservas.</p>
            <?php endif; ?>
            <?php foreach ($emprestimos ?? [] as $linha): ?>
                <div class="bg-white rounded-xl shadow-sm p-4">
                    <p class="font-medium"><?= biblioteca_h($linha['titulo']) ?></p>
                    <p class="text-sm text-gray-500">Tombo <?= biblioteca_h($linha['tombo']) ?> ·
                        <?php if ($linha['status'] === 'devolvido' && !empty($linha['devolvido_em'])): ?>
                            devolvido em <?= biblioteca_data($linha['devolvido_em']) ?>
                        <?php else: ?>
                            prazo <?= biblioteca_data($linha['previsto_para']) ?>
                        <?php endif; ?></p>
                    <div class="mt-2"><?= biblioteca_badge((string) $linha['status'], (string) ($hoje ?? ''), (string) $linha['previsto_para']) ?></div>
                </div>
            <?php endforeach; ?>
            <?php foreach ($reservas ?? [] as $reserva): ?>
                <div class="bg-white rounded-xl shadow-sm p-4 flex justify-between gap-3">
                    <div>
                        <p class="font-medium"><?= biblioteca_h($reserva['titulo']) ?></p>
                        <p class="text-sm text-gray-500">Reserva <?= biblioteca_badge((string) $reserva['status']) ?></p>
                    </div>
                    <?php if (in_array($reserva['status'], ['aguardando', 'disponibilizada'], true)): ?>
                    <form method="post" action="<?= biblioteca_h($destino . '/reservas/' . (int) $reserva['id'] . '/cancelar') ?>">
                        <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
                        <button class="text-sm text-red-700" type="submit">Cancelar</button>
                    </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <form method="get" class="mb-4 flex gap-2">
            <input name="q" value="<?= biblioteca_h($filtros['q'] ?? '') ?>" placeholder="Título, autor ou ISBN" class="flex-1 px-4 py-2 border border-gray-300 rounded-lg">
            <button class="px-4 rounded-lg bg-primary text-white" type="submit">Buscar</button>
        </form>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <?php if (empty($obras)): ?>
                <p class="text-gray-500 text-sm">Nenhuma obra encontrada.</p>
            <?php else: foreach ($obras as $obra):
                $podeReservar = !empty($leitor) && (int) ($leitor['ativo'] ?? 0) === 1 && \App\Modulos\Biblioteca\Services\BibliotecaRegras::reservaHabilitada($config ?? [], (string) ($leitor['tipo_referencia'] ?? ''));
                $posicao = $posicoes[(int) $obra['id']] ?? null;
            ?>
                <article class="bg-white rounded-xl shadow-sm p-4">
                    <div class="float-left mr-3"><?= biblioteca_miniatura($obra) ?></div>
                    <h2 class="font-semibold text-gray-900"><?= biblioteca_h($obra['titulo']) ?></h2>
                    <p class="text-sm text-gray-500"><?= biblioteca_h($obra['autores']) ?></p>
                    <p class="text-sm mt-2"><?= (int) ($obra['disponiveis'] ?? 0) ?> disponível(is) de <?= (int) ($obra['exemplares'] ?? 0) ?></p>
                    <?php if ($posicao): ?><p class="text-sm text-amber-700 mt-1">Você é o <?= (int) $posicao ?>º da fila.</p><?php endif; ?>
                    <?php if ($podeReservar && !$posicao): ?>
                    <form method="post" action="<?= biblioteca_h($destino . '/reservas') ?>" class="mt-3">
                        <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
                        <input type="hidden" name="obra_id" value="<?= (int) $obra['id'] ?>">
                        <button class="text-sm text-accent" type="submit">Reservar</button>
                    </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; endif; ?>
        </div>
        <?php biblioteca_paginas($pagination ?? [], array_filter($filtros ?? [])); ?>
    <?php endif; ?>
</div>
