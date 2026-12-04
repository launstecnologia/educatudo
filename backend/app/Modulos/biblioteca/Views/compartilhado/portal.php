<?php
require_once __DIR__ . '/_ui.php';
$base = defined('URL') ? URL : '';
$destino = $base . ($base_url ?? '/biblioteca');
$aba = $aba ?? 'catalogo';
?>
<div class="w-full biblioteca-portal">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <div class="flex items-center gap-3">
            <span class="bg-primary rounded-xl p-3 text-white">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 6Q7 3 2 5v14q5-2 10 1 5-3 10-1V5q-5-2-10 1v14"/></svg>
            </span>
            <div><h1 class="text-2xl font-bold text-gray-900">Biblioteca</h1>
            <p class="text-sm text-gray-500">Consulte o acervo e acompanhe suas retiradas.</p></div>
        </div>
        <div class="flex gap-2 text-sm">
            <a class="px-3 py-1.5 rounded-full <?= $aba === 'catalogo' ? 'bg-primary text-white' : 'bg-white border' ?>" href="<?= biblioteca_h($destino) ?>">Catálogo</a>
            <a class="px-3 py-1.5 rounded-full <?= $aba === 'meus' ? 'bg-primary text-white' : 'bg-white border' ?>" href="<?= biblioteca_h($destino . '/meus') ?>">Reservas e empréstimos</a>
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
            <?php if (!empty($reservas)): ?><h2 class="font-semibold">Minhas reservas</h2><?php endif; ?>
            <?php foreach ($reservas ?? [] as $reserva): ?>
                <div class="bg-white rounded-xl shadow-sm p-4 flex justify-between gap-3">
                    <div>
                        <p class="font-medium"><?= biblioteca_h($reserva['titulo']) ?></p>
                        <p class="text-sm text-gray-500">Reserva <?= biblioteca_badge((string) $reserva['status']) ?></p>
                        <?php if ($reserva['status'] === 'disponibilizada' && !empty($reserva['expira_em'])): ?>
                            <p class="text-sm font-medium">Retire até <?= date('d/m/Y H:i', strtotime($reserva['expira_em'])) ?></p>
                        <?php endif; ?>
                    </div>
                    <?php if (in_array($reserva['status'], ['aguardando', 'disponibilizada'], true)): ?>
                    <form method="post" action="<?= biblioteca_h($destino . '/reservas/' . (int) $reserva['id'] . '/cancelar') ?>">
                        <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
                        <button class="text-sm text-red-700" type="submit">Cancelar reserva</button>
                    </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <?php if (!empty($emprestimos)): ?><h2 class="font-semibold">Meus empréstimos</h2><?php endif; ?>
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

        </div>
    <?php else: ?>
        <?php
        $podeReservar = !empty($leitor['ativo']) && \App\Modulos\Biblioteca\Services\BibliotecaRegras::reservaHabilitada($config ?? [], (string) $leitor['tipo_referencia']);
        ?>
        <form method="get" role="search" class="mb-5 flex gap-2 rounded-xl bg-white p-3 shadow-sm">
            <input type="search" name="q" aria-label="Buscar no acervo" value="<?= biblioteca_h($filtros['q'] ?? '') ?>" placeholder="Título, autor ou ISBN" class="min-w-0 flex-1 px-4 py-2 border border-gray-300 rounded-lg">
            <button class="px-5 py-2 rounded-lg bg-primary text-white font-medium" type="submit">Buscar</button>
        </form>
        <?php if (!$podeReservar && !empty($leitor['ativo'])): ?>
            <p class="mb-4 text-sm">A escola desativou as reservas para seu perfil.</p>
        <?php endif; ?>
        <style>
            .biblioteca-portal .estante {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));gap:16px}
            .biblioteca-portal .livro {display:flex;gap:18px;align-items:center;padding:18px;border:1px solid #e2e8f0}
            .biblioteca-portal .capa {width:clamp(78px,9vw,112px);flex:none}
            .biblioteca-portal .capa > * {width:100%!important;height:auto!important;aspect-ratio:2/3;box-shadow:0 4px 9px #0f172a21;border-radius:6px}
            .biblioteca-portal .ficha {flex:1;min-width:0;overflow-wrap:anywhere}
            .biblioteca-portal .acao {display:inline-flex;align-items:center;justify-content:center;min-height:38px;padding:8px 16px;border-radius:9px;font-size:14px;font-weight:600}
            .biblioteca-portal .acao:hover {filter:brightness(1.15)}
            @media(max-width:480px){.biblioteca-portal .livro{padding:12px;gap:12px}}
        </style>
        <div class="estante">
            <?php if (empty($obras)): ?>
                <p class="text-gray-500 text-sm">Nenhuma obra encontrada. <a class="underline" href="<?= biblioteca_h($destino) ?>">Ver catálogo completo</a></p>
            <?php else: foreach ($obras as $obra):
                $ativa = $ativas[(int) $obra['id']] ?? null;
                $livres = (int) ($obra['disponiveis'] ?? 0);
                $total = (int) ($obra['exemplares'] ?? 0);
            ?>
                <article class="livro bg-white rounded-xl shadow-sm">
                    <div class="capa"><?= biblioteca_miniatura($obra) ?></div>
                    <div class="ficha">
                        <h2 class="font-semibold text-lg text-gray-900"><?= biblioteca_h($obra['titulo']) ?></h2>
                        <p class="text-sm text-gray-500"><?= biblioteca_h($obra['autores']) ?></p>
                        <?php if ($ativa): ?>
                            <?php if ($ativa['status'] === 'disponibilizada'): ?>
                                <p class="mt-3 text-sm font-semibold text-green-800">Pronto para retirada</p>
                                <?php if (!empty($ativa['expira_em'])): ?>
                                    <p class="text-sm">Retire até <?= date('d/m/Y H:i', strtotime($ativa['expira_em'])) ?></p>
                                <?php endif; ?>
                            <?php else: ?>
                                <p class="mt-3 text-sm font-semibold text-amber-800">Sua posição na fila: <?= (int) $ativa['posicao'] ?>ª</p>
                            <?php endif; ?>
                            <a class="acao mt-3 border text-accent" href="<?= biblioteca_h($destino . '/meus') ?>">Ver reserva</a>
                        <?php else: ?>
                            <p class="mt-3 text-sm font-medium <?= $livres ? 'text-green-800' : 'text-gray-500' ?>">
                                <?= $livres ? ($livres === 1 ? '1 exemplar disponível' : $livres . ' exemplares disponíveis') : ($total ? 'Todos os exemplares estão ocupados' : 'Sem exemplares') ?>
                            </p>
                            <?php if ($podeReservar && $total): ?>
                                <form method="post" action="<?= biblioteca_h($destino . '/reservas') ?>" class="mt-3">
                                    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
                                    <input type="hidden" name="obra_id" value="<?= (int) $obra['id'] ?>">
                                    <button class="acao bg-primary text-white" type="submit"><?= $livres ? 'Reservar livro' : 'Entrar na fila' ?></button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; endif; ?>
        </div>
        <?php biblioteca_paginas($pagination ?? [], array_filter($filtros ?? [])); ?>
    <?php endif; ?>
</div>
