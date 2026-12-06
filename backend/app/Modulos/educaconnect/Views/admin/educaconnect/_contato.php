<?php
/** @var ?array<string,mixed> $atendimento */
/** @var bool $chatAberto */
/** @var string $nomeContato */
/** @var string $fotoContatoAberto */
/** @var string $textoEstadoAtend */
/** @var string $csrf_token */
/** @var int $selecionada */
?>
<aside id="ec-contato" class="ec-col ec-col-contato<?= $chatAberto ? '' : ' hidden' ?>" aria-label="Dados do contato">
    <?php if ($chatAberto && $atendimento): ?>
        <div class="ec-col-topo flex items-center justify-between gap-2">
            <p class="text-sm font-semibold text-gray-900">Dados do contato</p>
            <button type="button" id="ec-btn-fechar-contato"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-full text-gray-500 hover:bg-gray-200 lg:hidden"
                    aria-label="Fechar painel">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>
        <div class="ec-col-scroll">
            <div class="px-4 pt-5 pb-4 text-center border-b border-gray-100">
                <div class="mx-auto mb-3">
                    <?= $ecAvatar($nomeContato, $fotoContatoAberto, 'h-20 w-20 text-xl') ?>
                </div>
                <p class="text-base font-semibold text-gray-900"><?= htmlspecialchars($nomeContato) ?></p>
                <p class="text-sm text-gray-600 mt-0.5"><?= htmlspecialchars((string) ($atendimento['contato'] ?? '')) ?></p>
                <p class="text-xs text-gray-500 mt-1"><?= htmlspecialchars($textoEstadoAtend) ?></p>
            </div>

            <div class="px-4 py-4 space-y-4 border-b border-gray-100">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-1">Atendimento</p>
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-2">
                            <dt class="text-gray-500">Protocolo</dt>
                            <dd class="font-medium text-gray-900"><?= htmlspecialchars((string) ($atendimento['protocolo'] ?? '—')) ?></dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-gray-500">Atendente</dt>
                            <dd class="font-medium text-gray-900 truncate"><?= htmlspecialchars((string) (($atendimento['atendente_nome'] ?? '') !== '' ? $atendimento['atendente_nome'] : '—')) ?></dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-gray-500">Departamento</dt>
                            <dd class="font-medium text-gray-900 truncate"><?= htmlspecialchars((string) ($atendimento['departamento'] ?? '—')) ?></dd>
                        </div>
                    </dl>
                </div>
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-1">Alunos vinculados</p>
                    <p class="text-sm text-gray-500">Nenhum vínculo cadastrado neste contato.</p>
                </div>
            </div>

            <div class="px-4 py-4 border-b border-gray-100 space-y-3">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Etiquetas e prioridade</p>
                <form method="post" action="<?= URL ?>/admin/educaconnect/prioridade" class="flex gap-2">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" name="conversa" value="<?= $selecionada ?>">
                    <select name="prioridade" class="flex-1 px-2 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                        <?php foreach (['baixa' => 'Baixa', 'normal' => 'Normal', 'alta' => 'Alta'] as $valor => $rotulo): ?>
                            <option value="<?= $valor ?>" <?= (($atendimento['prioridade'] ?? 'normal') === $valor) ? 'selected' : '' ?>><?= $rotulo ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="px-3 py-1.5 border border-gray-300 rounded-lg text-xs">Salvar</button>
                </form>
                <div class="flex flex-wrap gap-1">
                    <?php
                    $marcadas = array_map('intval', array_column($ec_etiquetas_conversa ?? [], 'id'));
                    foreach ($ec_etiquetas ?? [] as $et):
                        $ativa = in_array((int) $et['id'], $marcadas, true);
                        ?>
                        <form method="post" action="<?= URL ?>/admin/educaconnect/etiqueta">
                            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                            <input type="hidden" name="conversa" value="<?= $selecionada ?>">
                            <input type="hidden" name="etiqueta" value="<?= (int) $et['id'] ?>">
                            <button class="px-2 py-1 rounded-full text-[11px] border <?= $ativa ? 'bg-gray-900 text-white border-gray-900' : 'bg-white text-gray-700 border-gray-300' ?>"><?= htmlspecialchars((string) $et['nome']) ?></button>
                        </form>
                    <?php endforeach; ?>
                </div>
                <?php if ($souAtendente): ?>
                    <form method="post" action="<?= URL ?>/admin/educaconnect/agendar" class="space-y-2">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="conversa" value="<?= $selecionada ?>">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Agendar mensagem</p>
                        <input type="datetime-local" name="enviar_em" required class="w-full px-2 py-1.5 border border-gray-300 rounded-lg text-sm">
                        <textarea name="texto" required maxlength="4096" rows="2" placeholder="Texto" class="w-full px-2 py-1.5 border border-gray-300 rounded-lg text-sm"></textarea>
                        <button class="px-3 py-1.5 border border-gray-300 rounded-lg text-xs">Agendar</button>
                    </form>
                <?php endif; ?>
            </div>
            <form method="post" action="<?= URL ?>/admin/educaconnect/configuracao/contato" class="px-4 py-4 space-y-3">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="conversa" value="<?= $selecionada ?>">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Cadastro escolar</p>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1" for="ec-contato-nome">Nome</label>
                    <input id="ec-contato-nome" name="nome" required maxlength="160"
                           value="<?= htmlspecialchars((string) ($atendimento['nome'] ?? '')) ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1" for="ec-contato-mercado">País</label>
                        <input id="ec-contato-mercado" name="mercado" required maxlength="2"
                               value="<?= htmlspecialchars((string) ($atendimento['mercado'] ?? 'BR')) ?>"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white" placeholder="BR">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1" for="ec-contato-usuario">Usuário ID</label>
                        <input id="ec-contato-usuario" type="number" name="usuario_vinculado"
                               value="<?= htmlspecialchars((string) ($atendimento['usuario_vinculado'] ?? '')) ?>"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white" placeholder="Opcional">
                    </div>
                </div>
                <button type="submit" class="w-full inline-flex items-center justify-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90">
                    Salvar contato
                </button>
            </form>

            <?php if (!empty($destinos)): ?>
                <div id="ec-painel-transferir" class="hidden border-t border-gray-200 px-4 py-4 bg-gray-50">
                    <p class="text-sm font-semibold text-gray-900 mb-3">Transferir atendimento</p>
                    <form method="post" action="<?= URL ?>/admin/educaconnect/transferir" class="space-y-3">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="conversa" value="<?= $selecionada ?>">
                        <input type="hidden" name="versao" value="<?= (int) $atendimento['versao'] ?>">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1" for="ec-destino">Departamento</label>
                            <select id="ec-destino" name="destino" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                                <?php foreach ($destinos as $destino): ?>
                                    <option value="<?= (int) $destino['id'] ?>"><?= htmlspecialchars((string) $destino['nome']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1" for="ec-motivo">Motivo</label>
                            <input id="ec-motivo" name="motivo" required maxlength="255"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm" placeholder="Motivo">
                        </div>
                        <div class="flex gap-2">
                            <button type="button" data-ec-fechar="transferir"
                                    class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm text-gray-700 bg-white hover:bg-gray-50">
                                Cancelar
                            </button>
                            <button type="submit" class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">
                                Transferir
                            </button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="flex-1 flex items-center justify-center px-4 text-center text-sm text-gray-500">
            Selecione uma conversa para ver o contato.
        </div>
    <?php endif; ?>
</aside>
