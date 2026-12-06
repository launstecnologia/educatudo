<?php
/** @var list<array<string,mixed>> $conversas */
/** @var array<string,array{nome:?string,foto:?string}> $ecContatos */
/** @var array{meus:int,fila:int,todos:int} $ecContadores */
/** @var string $ecAba */
/** @var int $selecionada */
/** @var bool $maisConversas */
/** @var bool $ec_canal_ok */
/** @var string $csrf_token */

$abas = [
    'meus' => ['label' => 'Meus', 'count' => (int) ($ecContadores['meus'] ?? 0)],
    'fila' => ['label' => 'Fila', 'count' => (int) ($ecContadores['fila'] ?? 0)],
    'todos' => ['label' => 'Todos', 'count' => (int) ($ecContadores['todos'] ?? 0)],
];
?>
<aside id="ec-lista" class="ec-col ec-col-lista" aria-label="Lista de conversas">
    <div id="ec-lista-topo" class="ec-col-topo">
        <div class="flex items-center justify-between gap-2">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-gray-900">Conversas</p>
                <p class="text-xs text-gray-500 truncate">Seus departamentos</p>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <?php if (!empty($ec_canal_ok)): ?>
                    <button type="button" id="ec-btn-nova"
                            class="inline-flex items-center px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                        <i class="fa-solid fa-plus mr-1" aria-hidden="true"></i>
                        Nova
                    </button>
                <?php endif; ?>
            </div>
        </div>
        <div class="mt-3">
            <label class="sr-only" for="ec-busca">Buscar conversa</label>
            <div class="relative">
                <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs" aria-hidden="true"></i>
                <input id="ec-busca" type="search" placeholder="Buscar conversa/telefone…"
                       class="w-full pl-8 pr-3 py-2 text-sm border border-gray-200 rounded-lg bg-white focus:ring-2 focus:ring-primary/30 focus:border-primary">
            </div>
        </div>
        <div class="mt-3 flex gap-1" role="tablist" aria-label="Filas de atendimento">
            <?php foreach ($abas as $chave => $meta): ?>
                <a href="<?= URL ?>/admin/educaconnect?aba=<?= urlencode($chave) ?>"
                   role="tab"
                   aria-selected="<?= $ecAba === $chave ? 'true' : 'false' ?>"
                   data-ec-aba="<?= htmlspecialchars($chave) ?>"
                   class="ec-aba flex-1 text-center px-2 py-1.5 rounded-lg text-xs font-semibold transition-colors
                          <?= $ecAba === $chave ? 'bg-primary text-primary' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' ?>">
                    <?= htmlspecialchars($meta['label']) ?>
                    <span class="ec-aba-count ml-0.5 opacity-80" data-ec-count="<?= htmlspecialchars($chave) ?>"><?= (int) $meta['count'] ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if (!empty($ec_canal_ok)): ?>
        <div id="ec-nova-conversa" class="hidden border-b border-gray-200 bg-gray-50 px-4 py-3">
            <form method="post" action="<?= URL ?>/admin/educaconnect/iniciar" class="space-y-3">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="chave" value="<?= bin2hex(random_bytes(16)) ?>">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1" for="ec-novo-tel">Telefone (DDI + DDD)</label>
                    <input id="ec-novo-tel" name="telefone" required inputmode="tel" maxlength="20"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white"
                           placeholder="5511999999999">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1" for="ec-novo-texto">Mensagem</label>
                    <textarea id="ec-novo-texto" name="texto" required maxlength="4096" rows="3"
                              class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white"
                              placeholder="Olá! Aqui é a escola…"></textarea>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" id="ec-btn-nova-cancelar"
                            class="inline-flex items-center px-3 py-2 border border-gray-300 rounded-lg text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                        Cancelar
                    </button>
                    <button type="submit"
                            class="inline-flex items-center px-3 py-2 bg-primary text-primary rounded-lg text-xs font-semibold hover:opacity-90 shadow-sm">
                        <i class="fa-solid fa-paper-plane mr-1" aria-hidden="true"></i>
                        Enviar
                    </button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <div id="ec-lista-scroll" class="ec-col-scroll">
        <ul id="ec-lista-ul" class="divide-y divide-gray-100">
            <?php if (!$conversas): ?>
                <li class="px-6 py-14 text-center">
                    <i class="fa-solid fa-inbox text-3xl text-gray-300 mb-3" aria-hidden="true"></i>
                    <p class="text-sm font-medium text-gray-700">Nenhuma conversa nesta fila</p>
                    <p class="text-xs text-gray-500 mt-1">Quando houver atendimentos, eles aparecem aqui.</p>
                </li>
            <?php else: ?>
                <?php foreach ($conversas as $conversa):
                    $idConversa = (int) $conversa['id'];
                    $ativa = $idConversa === $selecionada;
                    [$textoEstado, $classeEstado] = $ecRotuloEstado((string) $conversa['estado']);
                    $telLista = (string) $conversa['contato'];
                    $infoContato = $ecContatos[$telLista] ?? [];
                    $tituloLista = (string) (($infoContato['nome'] ?? '') !== '' ? $infoContato['nome'] : (($conversa['nome'] ?? '') !== '' ? $conversa['nome'] : $telLista));
                    $fotoLista = (string) ($infoContato['foto'] ?? ($conversa['foto'] ?? ''));
                    $resumo = (string) ($conversa['ultima_mensagem_resumo'] ?? '');
                    $horaLista = $ecFormatarHoraLista($conversa['ultima_mensagem_em'] ?? null);
                    $naoLidas = (int) ($conversa['nao_lidas'] ?? 0);
                    $canalLabel = str_starts_with((string) ($conversa['numero_meta'] ?? ''), 'qr:') ? 'WhatsApp Web' : 'WhatsApp';
                    ?>
                    <li>
                        <a href="<?= URL ?>/admin/educaconnect?aba=<?= urlencode($ecAba) ?>&amp;conversa=<?= $idConversa ?>"
                           class="ec-card-conversa flex items-start gap-3 px-4 py-3 hover:bg-gray-50 transition-colors <?= $ativa ? 'ec-card-ativa bg-gray-100' : '' ?>"
                           data-conversa-id="<?= $idConversa ?>"
                           data-busca="<?= htmlspecialchars(mb_strtolower($tituloLista . ' ' . $telLista), ENT_QUOTES) ?>">
                            <?= $ecAvatar($tituloLista, $fotoLista) ?>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="ec-card-nome text-sm font-semibold text-gray-900 truncate"><?= htmlspecialchars($tituloLista) ?></p>
                                    <span class="ec-card-hora text-[11px] text-gray-500 shrink-0"><?= htmlspecialchars($horaLista) ?></span>
                                </div>
                                <p class="ec-card-resumo text-xs text-gray-500 mt-0.5 truncate"><?= htmlspecialchars($resumo !== '' ? $resumo : 'Sem mensagens') ?></p>
                                <div class="mt-1.5 flex items-center gap-2 flex-wrap">
                                    <span class="inline-flex px-1.5 py-0.5 text-[10px] font-semibold rounded-full <?= $classeEstado ?> ec-card-estado"><?= htmlspecialchars($textoEstado) ?></span>
                                    <span class="text-[10px] text-gray-500 truncate"><?= htmlspecialchars((string) $conversa['departamento']) ?> · <?= htmlspecialchars($canalLabel) ?></span>
                                    <?php if ($naoLidas > 0): ?>
                                        <span class="ec-card-badge ml-auto inline-flex min-w-[1.25rem] h-5 items-center justify-center rounded-full bg-emerald-600 text-white text-[10px] font-bold px-1.5"><?= $naoLidas > 99 ? '99+' : $naoLidas ?></span>
                                    <?php else: ?>
                                        <span class="ec-card-badge ml-auto hidden inline-flex min-w-[1.25rem] h-5 items-center justify-center rounded-full bg-emerald-600 text-white text-[10px] font-bold px-1.5">0</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </a>
                    </li>
                <?php endforeach; ?>
            <?php endif; ?>
        </ul>
        <?php if ($maisConversas && $conversas): ?>
            <div class="border-t border-gray-200 px-4 py-3 bg-gray-50">
                <a class="inline-flex items-center text-sm font-medium text-gray-700 hover:text-gray-900"
                   href="<?= URL ?>/admin/educaconnect?aba=<?= urlencode($ecAba) ?>&amp;antes_conversa=<?= (int) $conversas[count($conversas) - 1]['id'] ?>">
                    <i class="fa-solid fa-clock-rotate-left mr-2 text-gray-500" aria-hidden="true"></i>
                    Ver conversas anteriores
                </a>
            </div>
        <?php endif; ?>
    </div>
</aside>
