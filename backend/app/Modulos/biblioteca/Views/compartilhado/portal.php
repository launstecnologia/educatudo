<?php
require_once __DIR__ . '/_ui.php';
$base = defined('URL') ? URL : '';
$destino = $base . ($base_url ?? '/biblioteca');
$aba = $aba ?? 'catalogo';
$detalhe = $detalhe ?? false;
$consultaOrigem = array_filter($filtros ?? []) + ['page' => $paginaOrigem ?? $pagination['page'] ?? 1];
?>
<div class="w-full biblioteca-portal">
    <style>
        .biblioteca-portal .cartao-obra {position:relative}
        .biblioteca-portal .abrir-obra::after {content:"";position:absolute;inset:0;border-radius:14px}
        .biblioteca-portal .abrir-obra:hover::after,.biblioteca-portal .abrir-obra:focus-visible::after {box-shadow:0 0 0 2px #53769a}
        .biblioteca-portal .cartao-obra button,.biblioteca-portal .cartao-obra a.acao {position:relative;z-index:1}
    </style>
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
    <?php if (!empty($pendencias_abertas)): ?>
        <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">Há <?= (int) $pendencias_abertas ?> pendência(s) em aberto nesta biblioteca.</p>
    <?php endif; ?>
    <?php $escopoPortal = $biblioteca_escopo ?? []; ?>
    <?php if (!empty($escopoPortal['sem_acesso'])): ?>
        <div class="mb-4 rounded-lg px-4 py-3 text-sm bg-amber-50 text-amber-800">Não há biblioteca disponível para a sua turma.</div>
    <?php elseif (!empty($escopoPortal['mostrar'])): ?>
        <form method="post" action="<?= biblioteca_h($destino . '/ativa') ?>" class="mb-4 flex flex-wrap items-center gap-2">
            <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token ?? '') ?>">
            <label for="biblioteca_portal" class="text-sm font-medium text-gray-700">Biblioteca</label>
            <select id="biblioteca_portal" name="biblioteca_id" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" onchange="this.form.submit()">
                <?php foreach ($escopoPortal['itens'] as $bibliotecaItem): ?>
                    <option value="<?= (int) $bibliotecaItem['id'] ?>" <?= (int) ($escopoPortal['ativa_id'] ?? 0) === (int) $bibliotecaItem['id'] ? 'selected' : '' ?>><?= biblioteca_h($bibliotecaItem['nome'] ?? '') ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">Usar</button>
        </form>
    <?php endif; ?>
    <?php if (!empty($leitor) && (int) ($leitor['ativo'] ?? 0) !== 1): ?>
        <div class="mb-4 rounded-lg px-4 py-3 text-sm bg-amber-50 text-amber-800">Seu cadastro de leitor está desativado. Procure a secretaria para voltar a reservar.</div>
    <?php endif; ?>
    <?php if (!empty($flash_message)): ?>
        <div class="mb-4 rounded-lg px-4 py-3 text-sm <?= ($flash_type ?? '') === 'success' ? 'bg-green-50 text-green-800' : 'bg-red-50 text-red-800' ?>"><?= biblioteca_h($flash_message) ?></div>
    <?php endif; ?>

    <?php if ($aba === 'meus'): ?>
        <?php
        $grupos = ['Minhas reservas' => [], 'Comigo' => [], 'Histórico' => []];
        foreach ($reservas ?? [] as $item) {
            $aberta = in_array($item['status'], ['aguardando', 'disponibilizada'], true);
            $grupos[$aberta ? 'Minhas reservas' : 'Histórico'][] = $item + ['tipo_item' => 'reserva'];
        }
        foreach ($emprestimos ?? [] as $item) {
            $grupos[$item['status'] === 'ativo' ? 'Comigo' : 'Histórico'][] = $item + ['tipo_item' => 'emprestimo'];
        }
        usort($grupos['Comigo'], static fn($a, $b) => strcmp($a['previsto_para'], $b['previsto_para']));
        $dataMovimento = static fn($item) => $item['devolvido_em'] ?? $item['emprestado_em'] ?? $item['criado_em'] ?? '';
        usort($grupos['Histórico'], static fn($a, $b) => strcmp($dataMovimento($b), $dataMovimento($a)));
        ?>
        <style>
            .biblioteca-portal .movimentos {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,420px),1fr));gap:20px}
            .biblioteca-portal .movimentos section {min-width:0}
            .biblioteca-portal .movimento {display:flex;align-items:center;gap:16px;padding:18px;border:1px solid #e2e8f0;border-radius:14px;background:white;box-shadow:0 2px 4px #0f172a06}
            .biblioteca-portal .movimento + .movimento {margin-top:10px}
            .biblioteca-portal .mini > * {width:68px!important;height:98px!important;border-radius:6px;box-shadow:0 3px 8px #0f172a24}
            .biblioteca-portal .mini {flex:none}
            .biblioteca-portal .movimento h3 {overflow-wrap:anywhere}
            .biblioteca-portal .cancelar {border:1px solid #fecaca;color:#b91c1c;border-radius:8px;padding:7px 12px;font-size:13px;font-weight:500}
            .biblioteca-portal .cancelar:hover {background:#fef2f2}
            @media(max-width:520px){.biblioteca-portal .movimento{gap:12px;padding:14px;align-items:flex-start}.biblioteca-portal .mini > *{width:54px!important;height:78px!important}}
        </style>
        <div class="movimentos">
            <?php foreach ($grupos as $nome => $itens):
                $historico = $nome === 'Histórico';
                if (!$itens) continue;
            ?>
                <section>
                    <h2 class="flex items-center gap-2 mb-3 text-lg font-semibold text-gray-900">
                        <?= $nome === 'Comigo' ? 'Empréstimos ativos' : $nome ?>
                        <span class="rounded-full px-2 py-1 bg-gray-100 text-gray-600 text-xs"><?= count($itens) ?></span>
                    </h2>
                    <?php foreach ($itens as $item):
                        $reserva = $item['tipo_item'] === 'reserva';
                        $status = $item['status'];
                        $prazo = $item['previsto_para'] ?? '';
                        $atrasado = $status === 'ativo' && $prazo && $prazo < ($hoje ?? date('Y-m-d'));
                    ?>
                        <article class="movimento cartao-obra">
                            <div class="mini"><?= biblioteca_miniatura($item) ?></div>
                            <div class="min-w-0 flex-1">
                                <h3 class="font-semibold text-gray-900 text-lg"><a class="abrir-obra" href="<?= biblioteca_h($destino . '?origem=meus&obra=' . (int) $item['obra_id']) ?>"><?= biblioteca_h($item['titulo']) ?></a></h3>
                                <div class="mt-1">
                                    <?php if ($status === 'disponibilizada'): ?>
                                        <span class="rounded-full px-2 py-1 text-xs font-semibold bg-green-100 text-green-800">Pronto para retirada</span>
                                    <?php else: ?>
                                        <?= biblioteca_badge($status, $hoje ?? date('Y-m-d'), $prazo) ?>
                                    <?php endif; ?>
                                </div>
                                <p class="mt-2 text-sm <?= $atrasado ? 'text-red-700 font-semibold' : 'text-gray-600' ?>">
                                    <?php if ($status === 'disponibilizada' && !empty($item['expira_em'])): ?>
                                        Retire até <strong><?= date('d/m/Y à\s H:i', strtotime($item['expira_em'])) ?></strong>
                                    <?php elseif ($status === 'aguardando'): ?>
                                        Aguardando um exemplar disponível.
                                    <?php elseif ($status === 'ativo'): ?>
                                        <?= $atrasado ? 'Devolução vencida em' : 'Devolva até' ?> <?= biblioteca_data($prazo) ?>
                                    <?php elseif ($status === 'devolvido'): ?>
                                        Devolução em <?= biblioteca_data($item['devolvido_em'] ?? '') ?>
                                    <?php else: ?>
                                        <?= $reserva ? 'Reserva' : 'Empréstimo' ?> de <?= biblioteca_data($dataMovimento($item)) ?>
                                    <?php endif; ?>
                                </p>
                                <?php if (!$reserva && !empty($item['tombo'])): ?>
                                    <p class="text-xs text-gray-500 mt-1">Tombo <?= biblioteca_h($item['tombo']) ?></p>
                                <?php endif; ?>
                                <?php if ($reserva && !$historico): ?>
                                    <form method="post" class="mt-3" action="<?= biblioteca_h($destino . '/reservas/' . (int) $item['id'] . '/cancelar') ?>">
                                        <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
                                        <button class="cancelar" type="submit" aria-label="Cancelar reserva de <?= biblioteca_h($item['titulo']) ?>">Cancelar reserva</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </section>
            <?php endforeach; ?>
            <?php if (empty($reservas) && empty($emprestimos)): ?>
                <div class="bg-white rounded-xl border p-6 text-center">
                    <p class="mb-3">Você ainda não tem reservas ou empréstimos.</p>
                    <a class="inline-block bg-primary text-white rounded-lg px-4 py-2" href="<?= biblioteca_h($destino) ?>">Explorar catálogo</a>
                </div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php
        $podeReservar = !empty($leitor['ativo']) && \App\Modulos\Biblioteca\Services\BibliotecaRegras::reservaHabilitada($config ?? [], (string) $leitor['tipo_referencia']);
        ?>
        <?php if ($detalhe): ?>
            <a class="inline-block mb-4 text-accent font-medium" href="<?= biblioteca_h($destino . (!empty($origemMeus) ? '/meus' : '?' . http_build_query($consultaOrigem))) ?>">
                ← <?= !empty($origemMeus) ? 'Voltar às reservas e empréstimos' : 'Voltar ao catálogo' ?>
            </a>
        <?php else: ?>
        <form method="get" role="search" class="mb-5 flex gap-2 rounded-xl bg-white p-3 shadow-sm">
            <input type="search" name="q" aria-label="Buscar no acervo" value="<?= biblioteca_h($filtros['q'] ?? '') ?>" placeholder="Título, autor ou ISBN" class="min-w-0 flex-1 px-4 py-2 border border-gray-300 rounded-lg">
            <button class="px-5 py-2 rounded-lg bg-primary text-white font-medium" type="submit">Buscar</button>
        </form>
        <?php endif; ?>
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
            .biblioteca-portal .livro.detalhes {align-items:flex-start;gap:28px;padding:clamp(18px,3vw,36px)}
            .biblioteca-portal .detalhes .capa {width:clamp(150px,20vw,240px)}
            .biblioteca-portal .detalhes dl {display:grid;gap:14px;grid-template-columns:repeat(auto-fit,minmax(135px,1fr));margin:20px 0;padding:16px 0;border-block:1px solid #e2e8f0}
            .biblioteca-portal .detalhes dt {color:#64748b;font-size:13px}
            @media(max-width:640px){.biblioteca-portal .livro.detalhes{flex-direction:column;gap:16px}.biblioteca-portal .detalhes .capa{align-self:center}.biblioteca-portal .detalhes .ficha{width:100%}}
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
                <article class="livro bg-white rounded-xl shadow-sm <?= $detalhe ? 'detalhes' : 'cartao-obra' ?>">
                    <div class="capa"><?= biblioteca_miniatura($obra) ?></div>
                    <div class="ficha">
                        <?php if ($detalhe): ?>
                            <h2 class="text-2xl font-bold text-gray-900"><?= biblioteca_h($obra['titulo']) ?></h2>
                            <?php if (!empty($obra['subtitulo'])): ?><p><?= biblioteca_h($obra['subtitulo']) ?></p><?php endif; ?>
                            <p class="mt-1 text-gray-600"><?= biblioteca_h($obra['autores'] ?: 'Autoria não informada') ?></p>
                            <h3 class="mt-5 mb-2 font-semibold">Sinopse</h3>
                            <p class="text-gray-700 leading-relaxed"><?= nl2br(biblioteca_h(trim((string) ($obra['descricao'] ?? '')) ?: 'Sinopse ainda não cadastrada.')) ?></p>
                            <dl>
                                <?php foreach (['categoria_nome'=>'Categoria', 'editora_nome'=>'Editora', 'edicao'=>'Edição', 'ano_publicacao'=>'Ano', 'paginas'=>'Páginas', 'idioma'=>'Idioma', 'isbn'=>'ISBN', 'colecao'=>'Coleção', 'volume'=>'Volume'] as $campo => $rotulo):
                                    if (empty($obra[$campo])) continue; ?>
                                    <div><dt><?= $rotulo ?></dt><dd class="font-medium"><?= biblioteca_h($obra[$campo]) ?></dd></div>
                                <?php endforeach; ?>
                            </dl>
                        <?php else: ?>
                            <h2 class="font-semibold text-lg text-gray-900"><a class="abrir-obra" href="<?= biblioteca_h($destino . '?' . http_build_query(['obra' => (int) $obra['id']] + $consultaOrigem)) ?>"><?= biblioteca_h($obra['titulo']) ?></a></h2>
                            <p class="text-sm text-gray-500"><?= biblioteca_h($obra['autores']) ?></p>
                        <?php endif; ?>
                        <?php if ($ativa): ?>
                            <?php if ($ativa['status'] === 'disponibilizada'): ?>
                                <p class="mt-3 text-sm font-semibold text-green-800">Pronto para retirada</p>
                                <?php if (!empty($ativa['expira_em'])): ?>
                                    <p class="text-sm">Retire até <?= date('d/m/Y H:i', strtotime($ativa['expira_em'])) ?></p>
                                <?php endif; ?>
                            <?php else: ?>
                                <p class="mt-3 text-sm font-semibold text-amber-800">Sua posição na fila: <?= (int) $ativa['posicao'] ?>ª</p>
                            <?php endif; ?>
                            <?php if ($detalhe): ?>
                                <a class="acao mt-3 border text-accent" href="<?= biblioteca_h($destino . '/meus') ?>">Ver reserva</a>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="mt-3 text-sm font-medium <?= $livres ? 'text-green-800' : 'text-gray-500' ?>">
                                <?= $livres ? ($livres === 1 ? '1 exemplar disponível' : $livres . ' exemplares disponíveis') : ($total ? 'Todos os exemplares estão ocupados' : 'Sem exemplares') ?>
                            </p>
                            <?php if ($detalhe && $podeReservar && $total): ?>
                                <form method="post" action="<?= biblioteca_h($destino . '/reservas') ?>" class="mt-3">
                                    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
                                    <input type="hidden" name="obra_id" value="<?= (int) $obra['id'] ?>">
                                    <button class="acao bg-primary text-white" type="submit"><?= $livres ? 'Reservar livro' : 'Entrar na fila' ?></button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if (!$detalhe): ?>
                            <a class="acao mt-3 bg-primary text-white" href="<?= biblioteca_h($destino . '?' . http_build_query(['obra' => (int) $obra['id']] + $consultaOrigem)) ?>">Detalhes</a>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; endif; ?>
        </div>
        <?php biblioteca_paginas($pagination ?? [], array_filter($filtros ?? [])); ?>
    <?php endif; ?>
</div>
