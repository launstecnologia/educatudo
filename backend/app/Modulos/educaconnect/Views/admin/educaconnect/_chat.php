<?php
/** @var ?array<string,mixed> $atendimento */
/** @var list<array<string,mixed>> $mensagens */
/** @var list<array<string,mixed>> $destinos */
/** @var int $selecionada */
/** @var bool $maisAntigas */
/** @var bool $chatAberto */
/** @var bool $souAtendente */
/** @var bool $ec_pode_assumir */
/** @var bool $ec_pode_enviar */
/** @var bool $ec_pode_transferir */
/** @var string $nomeContato */
/** @var string $fotoContatoAberto */
/** @var string $textoEstadoAtend */
/** @var string $classeEstadoAtend */
/** @var string $ecAba */
/** @var string $csrf_token */
/** @var int $usuarioId */
?>
<section id="ec-chat" class="ec-col ec-col-chat" aria-label="Conversa">
    <?php if (!$chatAberto): ?>
        <div class="flex-1 flex flex-col items-center justify-center px-6 text-center bg-gray-50">
            <span class="flex h-16 w-16 items-center justify-center rounded-full bg-white border border-gray-200 mb-4">
                <i class="fa-solid fa-comments text-2xl text-gray-400" aria-hidden="true"></i>
            </span>
            <p class="text-base font-semibold text-gray-900">EducaConnect</p>
            <p class="text-sm text-gray-500 mt-2 max-w-sm">
                Selecione uma conversa à esquerda para atender.
            </p>
        </div>
    <?php else: ?>
        <header id="ec-chat-topo" class="ec-col-topo flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <button type="button" id="ec-btn-voltar-lista"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-full text-gray-600 hover:bg-gray-200 lg:hidden"
                        aria-label="Voltar para conversas">
                    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                </button>
                <?= $ecAvatar($nomeContato, $fotoContatoAberto, 'h-10 w-10') ?>
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-gray-900 truncate"><?= htmlspecialchars($nomeContato) ?></p>
                    <p class="text-xs text-gray-500 truncate">
                        <?= htmlspecialchars((string) ($atendimento['contato'] ?? '')) ?>
                        · <?= htmlspecialchars((string) ($atendimento['departamento'] ?? '')) ?>
                        <?php if (!empty($atendimento['protocolo'])): ?>
                            · <?= htmlspecialchars((string) $atendimento['protocolo']) ?>
                        <?php endif; ?>
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <span class="hidden sm:inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= $classeEstadoAtend ?>">
                    <?= htmlspecialchars($textoEstadoAtend) ?>
                </span>
                <?php if (($atendimento['estado'] ?? '') === 'aguardando' && !empty($ec_pode_assumir)): ?>
                    <form method="post" action="<?= URL ?>/admin/educaconnect/assumir" class="inline">
                        <input type="hidden" name="conversa" value="<?= $selecionada ?>">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <button type="submit" class="inline-flex items-center px-3 py-1.5 bg-primary text-primary rounded-lg text-xs font-semibold hover:opacity-90">
                            Assumir
                        </button>
                    </form>
                <?php endif; ?>
                <?php if ($souAtendente && !empty($ec_pode_transferir) && $destinos): ?>
                    <button type="button" data-ec-painel="transferir"
                            class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-lg text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                        Transferir
                    </button>
                <?php endif; ?>
                <?php if ($souAtendente && !empty($ec_pode_assumir)): ?>
                    <form method="post" action="<?= URL ?>/admin/educaconnect/assumir/concluir" class="inline-flex items-center gap-1">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="conversa" value="<?= $selecionada ?>">
                        <input type="hidden" name="versao" value="<?= (int) $atendimento['versao'] ?>">
                        <?php if (!empty($ec_motivos)): ?>
                            <select name="motivo" class="hidden sm:block max-w-[8rem] px-2 py-1.5 border border-gray-300 rounded-lg text-xs bg-white">
                                <option value="0">Motivo</option>
                                <?php foreach ($ec_motivos as $motivo): ?>
                                    <option value="<?= (int) $motivo['id'] ?>"><?= htmlspecialchars((string) $motivo['nome']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                        <button type="submit" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-lg text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                            Finalizar
                        </button>
                    </form>
                <?php endif; ?>
                <button type="button" id="ec-btn-toggle-contato"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-full text-gray-600 hover:bg-gray-200"
                        aria-label="Dados do contato" title="Dados do contato">
                    <i class="fa-solid fa-address-card" aria-hidden="true"></i>
                </button>
            </div>
        </header>

        <div id="ec-caixa-mensagens" class="ec-col-scroll ec-chat-fundo px-3 sm:px-5 py-4">
            <?php if ($maisAntigas): ?>
                <div class="mb-4 text-center">
                    <a class="inline-flex items-center rounded-full bg-white px-3 py-1.5 text-xs font-medium text-gray-700 border border-gray-200 hover:bg-gray-50"
                       data-ec-nav
                       href="<?= URL ?>/admin/educaconnect?aba=<?= urlencode($ecAba) ?>&amp;conversa=<?= $selecionada ?>&amp;antes=<?= (int) ($mensagens[0]['id'] ?? 0) ?>">
                        <i class="fa-solid fa-arrow-up mr-2 text-gray-500" aria-hidden="true"></i>
                        Ver mensagens anteriores
                    </a>
                </div>
            <?php endif; ?>

            <div id="ec-historico">
                <?php if (!$mensagens): ?>
                    <div class="ec-vazio py-16 text-center text-sm text-gray-500">
                        Nenhuma mensagem nesta conversa ainda.
                    </div>
                <?php else:
                    $dataAnterior = '';
                    foreach ($mensagens as $item):
                        $dados = json_decode((string) $item['conteudo'], true);
                        if (!is_array($dados)) {
                            $dados = [];
                        }
                        $corpo = (string) ($dados['body'] ?? '');
                        $autorNome = trim((string) ($dados['autor_nome'] ?? ''));
                        $tipo = (string) ($item['tipo'] ?? 'text');
                        $direcao = (string) ($item['direcao'] ?? '');
                        $entrada = $direcao === 'entrada';
                        $urlAnexo = \App\Modulos\EducaConnect\Services\MidiaService::urlAnexo($tipo, (int) $item['id'], (string) ($dados['mime'] ?? ''));
                        $podeEditar = !$entrada
                            && $souAtendente
                            && !empty($ec_pode_enviar)
                            && \App\Modulos\EducaConnect\Services\MensagemService::podeEditar($item, $dados);
                        $editada = !empty($dados['editada']);
                        $hora = $ecFormatarHora($item['criada_em'] ?? null);
                        $ticksHtml = $ecTicks((string) ($item['estado'] ?? ''), $entrada || $tipo === 'sistema' || $tipo === 'nota_interna');
                        $dia = '';
                        if (!empty($item['criada_em'])) {
                            $ts = strtotime($item['criada_em'] . ' UTC');
                            if ($ts !== false) {
                                $dia = date('Y-m-d', $ts);
                            }
                        }
                        if ($dia !== '' && $dia !== $dataAnterior):
                            $dataAnterior = $dia;
                            $rotuloDia = date('d/m/Y', strtotime($dia));
                            ?>
                            <div class="ec-sep-data my-3 flex justify-center">
                                <span class="rounded-full bg-white/90 border border-gray-200 px-3 py-0.5 text-[11px] font-medium text-gray-600"><?= htmlspecialchars($rotuloDia) ?></span>
                            </div>
                        <?php endif; ?>

                        <?php if ($tipo === 'sistema'): ?>
                            <div class="ec-linha ec-linha-sistema" data-msg-id="<?= (int) $item['id'] ?>" data-estado="<?= htmlspecialchars((string) ($item['estado'] ?? ''), ENT_QUOTES) ?>">
                                <div class="ec-sistema"><?= htmlspecialchars($corpo) ?><?php if ($hora !== ''): ?> · <?= htmlspecialchars($hora) ?><?php endif; ?></div>
                            </div>
                        <?php elseif ($tipo === 'nota_interna'): ?>
                            <div class="ec-linha ec-linha-nota" data-msg-id="<?= (int) $item['id'] ?>" data-estado="<?= htmlspecialchars((string) ($item['estado'] ?? ''), ENT_QUOTES) ?>">
                                <div class="ec-nota">
                                    <p class="ec-nota-titulo">Nota interna<?= $autorNome !== '' ? ' — ' . htmlspecialchars($autorNome) : '' ?></p>
                                    <p class="ec-texto"><?= htmlspecialchars($corpo) ?></p>
                                    <?php if ($hora !== ''): ?><span class="ec-meta-hora"><span class="ec-hora"><?= htmlspecialchars($hora) ?></span></span><?php endif; ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="ec-linha <?= $entrada ? 'ec-linha-entrada' : 'ec-linha-saida' ?>" data-msg-id="<?= (int) $item['id'] ?>" data-estado="<?= htmlspecialchars((string) ($item['estado'] ?? ''), ENT_QUOTES) ?>">
                                <div class="ec-bolha">
                                    <?php if (!$entrada && $autorNome !== ''): ?>
                                        <p class="ec-autor"><?= htmlspecialchars($autorNome) ?></p>
                                    <?php endif; ?>
                                    <?php if ($tipo === 'image'): ?>
                                        <a href="<?= htmlspecialchars($urlAnexo) ?>" target="_blank" rel="noopener" class="block">
                                            <img src="<?= htmlspecialchars($urlAnexo) ?>" alt="Imagem" class="max-h-64 rounded-md object-contain bg-black/5">
                                        </a>
                                    <?php elseif ($tipo === 'audio'): ?>
                                        <audio controls preload="metadata" class="w-56 max-w-full" src="<?= htmlspecialchars($urlAnexo) ?>"></audio>
                                    <?php elseif ($tipo === 'video'): ?>
                                        <video controls preload="metadata" class="max-h-64 rounded-md bg-black max-w-full"><source src="<?= htmlspecialchars($urlAnexo) ?>"></video>
                                    <?php elseif ($tipo === 'document'): ?>
                                        <a href="<?= htmlspecialchars($urlAnexo) ?>" class="inline-flex items-center gap-2 rounded-md bg-black/5 px-3 py-2 text-sm text-gray-800 hover:bg-black/10">
                                            <i class="fa-solid fa-file-lines text-gray-600" aria-hidden="true"></i> Documento
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($corpo !== '' && $corpo !== 'Anexo'): ?>
                                        <p class="ec-texto<?= in_array($tipo, ['image', 'audio', 'video', 'document'], true) ? ' mt-2' : '' ?>"><?= htmlspecialchars($corpo) ?></p>
                                    <?php elseif ($tipo === 'text'): ?>
                                        <p class="ec-texto"><?= htmlspecialchars($corpo !== '' ? $corpo : $tipo) ?></p>
                                    <?php endif; ?>
                                    <span class="ec-meta-hora">
                                        <?php if ($editada): ?><span class="ec-editada">editada</span><?php endif; ?>
                                        <?php if ($hora !== ''): ?><span class="ec-hora"><?= htmlspecialchars($hora) ?></span><?php endif; ?>
                                        <?php if ($podeEditar): ?>
                                            <button type="button" class="ec-btn-editar" data-ec-editar="<?= (int) $item['id'] ?>" title="Editar" aria-label="Editar mensagem">
                                                <i class="fa-solid fa-pen" aria-hidden="true"></i>
                                            </button>
                                        <?php endif; ?>
                                        <span class="ec-ticks-wrap"><?= $ticksHtml ?></span>
                                    </span>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($souAtendente && !empty($ec_pode_enviar)): ?>
            <footer id="ec-composer" class="border-t border-gray-200 px-3 py-2 bg-white">
                <div class="flex gap-2 mb-2" role="tablist">
                    <button type="button" id="ec-modo-mensagem" class="ec-modo-btn ec-modo-ativo px-3 py-1 rounded-lg text-xs font-semibold" data-modo="mensagem">Mensagem</button>
                    <button type="button" id="ec-modo-nota" class="ec-modo-btn px-3 py-1 rounded-lg text-xs font-semibold text-gray-600" data-modo="nota">Nota interna</button>
                </div>
                <form id="ec-form-texto" method="post" action="<?= URL ?>/admin/educaconnect/enviar" class="flex items-end gap-2">
                    <input type="hidden" name="conversa" value="<?= $selecionada ?>">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" name="chave" id="ec-chave-texto" value="<?= bin2hex(random_bytes(16)) ?>">
                    <button type="button" id="ec-btn-anexo"
                            class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-gray-600 hover:bg-gray-100"
                            title="Anexar arquivo" aria-label="Anexar arquivo">
                        <i class="fa-solid fa-paperclip text-lg" aria-hidden="true"></i>
                    </button>
                    <input id="ec-input-anexo" type="file" class="sr-only"
                           accept="image/jpeg,image/png,application/pdf,audio/mpeg,audio/ogg,audio/webm,video/mp4">
                    <div class="flex-1">
                        <label class="sr-only" for="ec-resposta">Mensagem</label>
                        <textarea id="ec-resposta" name="texto" maxlength="4096" rows="1" required
                                  class="w-full max-h-32 resize-none rounded-xl border border-gray-200 px-4 py-3 text-sm text-gray-900 focus:ring-2 focus:ring-primary/30 focus:border-primary"
                                  placeholder="Digite uma mensagem…"></textarea>
                    </div>
                    <button type="button" id="ec-btn-mic"
                            class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-gray-600 hover:bg-gray-100"
                            title="Gravar áudio" aria-label="Gravar áudio">
                        <i class="fa-solid fa-microphone text-lg" aria-hidden="true"></i>
                    </button>
                    <button type="submit" id="ec-btn-enviar"
                            class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-primary text-primary hover:opacity-90 shadow-sm"
                            aria-label="Enviar">
                        <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                    </button>
                </form>
                <p id="ec-status-midia" class="hidden mt-1 px-2 text-xs text-gray-600" role="status"></p>
            </footer>
        <?php elseif (($atendimento['estado'] ?? '') !== 'aguardando'): ?>
            <div id="ec-composer" class="border-t border-gray-200 px-4 py-3 text-center text-sm text-gray-600 bg-white">
                Somente o atendente responsável pode responder nesta conversa.
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
