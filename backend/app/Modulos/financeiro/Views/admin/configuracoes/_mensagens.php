<?php
/**
 * Aba Mensagens: um texto por tipo (lembrete, boleto, cobrança) e canal (WhatsApp, SMS, e-mail).
 *
 * @var array  $tipos
 * @var array  $canais
 * @var array  $variaveis
 * @var array  $modelos
 * @var array  $modelo_atual
 * @var string $canal
 * @var string $tipo
 * @var bool   $mensagens_ok
 * @var string $csrf_token
 * @var callable $h
 */
$variaveisDoTipo = array_filter(
    $variaveis,
    static fn (array $v): bool => $v['tipos'] === null || in_array($tipo, $v['tipos'], true)
);
$canalInfo = $canais[$canal];
$tipoInfo = $tipos[$tipo];
$limiteCanal = $canalInfo['limite'];
?>

<?php if (!$mensagens_ok): ?>
    <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
        <i class="fa-solid fa-triangle-exclamation mr-2"></i>
        Os modelos de mensagem ainda não estão disponíveis nesta escola: falta aplicar a migration
        <strong>2026_12_06_financeiro_regua_mensagens</strong> em Master &gt; Migrations. Você pode ver os textos padrão, mas não salvar.
    </div>
<?php endif; ?>

<div class="mb-4 flex flex-wrap items-center gap-2" role="tablist" aria-label="Canal da mensagem">
    <?php foreach ($canais as $chaveCanal => $info): ?>
        <?php $ativo = $chaveCanal === $canal; ?>
        <a href="<?= URL ?>/admin/finance/settings?aba=mensagens&canal=<?= $h($chaveCanal) ?>&tipo=<?= $h($tipo) ?>"
           role="tab" aria-selected="<?= $ativo ? 'true' : 'false' ?>"
           class="inline-flex items-center gap-2 rounded-lg border px-4 py-2 text-sm font-medium transition-colors <?= $ativo ? 'border-gray-900 bg-gray-900 text-white' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50' ?>">
            <i class="<?= $h($info['icone']) ?>"></i><?= $h($info['rotulo']) ?>
        </a>
    <?php endforeach; ?>
</div>

<div class="mb-6 flex flex-wrap items-center gap-2" role="tablist" aria-label="Tipo da mensagem">
    <?php foreach ($tipos as $chaveTipo => $info): ?>
        <?php $ativo = $chaveTipo === $tipo; $personalizado = !empty($modelos[$chaveTipo][$canal]['personalizado']); ?>
        <a href="<?= URL ?>/admin/finance/settings?aba=mensagens&canal=<?= $h($canal) ?>&tipo=<?= $h($chaveTipo) ?>"
           role="tab" aria-selected="<?= $ativo ? 'true' : 'false' ?>"
           class="inline-flex items-center gap-2 rounded-full border px-4 py-1.5 text-sm transition-colors <?= $ativo ? 'border-transparent bg-primary text-primary font-semibold' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50' ?>">
            <?= $h($info['rotulo']) ?>
            <?php if ($personalizado): ?>
                <span class="inline-block w-2 h-2 rounded-full <?= $ativo ? 'bg-white' : 'bg-green-500' ?>" title="Texto personalizado"></span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
    <span class="text-xs text-gray-500 ml-1"><i class="fa-solid fa-circle text-green-500" style="font-size: 0.5rem;"></i> texto personalizado pela escola</span>
</div>

<form method="POST" action="<?= URL ?>/admin/finance/settings" class="w-full" data-mensagem-form>
    <input type="hidden" name="_token" value="<?= $h($csrf_token) ?>">
    <input type="hidden" name="aba" value="mensagens">
    <input type="hidden" name="canal" value="<?= $h($canal) ?>">
    <input type="hidden" name="tipo" value="<?= $h($tipo) ?>">

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gray-900 text-white">
                    <i class="<?= $h($canalInfo['icone']) ?>"></i>
                </span>
                <div>
                    <p class="text-sm font-semibold text-gray-900"><?= $h($tipoInfo['rotulo']) ?> por <?= $h($canalInfo['rotulo']) ?></p>
                    <p class="text-sm text-gray-500 mt-0.5"><?= $h($tipoInfo['descricao']) ?></p>
                </div>
            </div>
            <label class="lx-flag <?= !empty($modelo_atual['ativo']) ? 'is-on' : '' ?>">
                <input type="checkbox" name="ativo" value="1" <?= !empty($modelo_atual['ativo']) ? 'checked' : '' ?>>
                <span class="lx-switch" aria-hidden="true"></span>
                <span>Enviar por este canal</span>
            </label>
        </div>

        <div class="p-5 grid grid-cols-1 xl:grid-cols-3 gap-6">
            <div class="xl:col-span-2 space-y-5 min-w-0">
                <?php if ($canal === 'email'): ?>
                    <div>
                        <label for="mensagem-assunto" class="fin-rotulo">Assunto</label>
                        <input type="text" id="mensagem-assunto" name="assunto" maxlength="200" class="fin-campo"
                               value="<?= $h($modelo_atual['assunto'] ?? '') ?>" data-mensagem-assunto>
                    </div>
                <?php endif; ?>

                <div>
                    <label for="mensagem-corpo" class="fin-rotulo">Texto da mensagem</label>
                    <?php if ($canal === 'whatsapp'): ?>
                        <div class="fin-barra flex flex-wrap gap-1 mb-2" aria-label="Formatação do WhatsApp">
                            <button type="button" data-formato="*" title="Negrito (*texto*)" aria-label="Negrito"><i class="fa-solid fa-bold"></i></button>
                            <button type="button" data-formato="_" title="Itálico (_texto_)" aria-label="Itálico"><i class="fa-solid fa-italic"></i></button>
                            <button type="button" data-formato="~" title="Tachado (~texto~)" aria-label="Tachado"><i class="fa-solid fa-strikethrough"></i></button>
                            <button type="button" data-formato="```" title="Monoespaçado" aria-label="Monoespaçado"><i class="fa-solid fa-code"></i></button>
                        </div>
                    <?php endif; ?>
                    <div class="<?= $canal === 'email' ? 'fin-mensagem-ck' : '' ?>">
                        <textarea id="mensagem-corpo" name="corpo" class="fin-campo" data-mensagem-corpo
                                  rows="<?= $canal === 'sms' ? 4 : 12 ?>"
                                  <?= $canal === 'email' ? '' : 'style="font-family: ui-monospace, SFMono-Regular, Menlo, monospace; line-height: 1.5;"' ?>><?= $h($modelo_atual['corpo'] ?? '') ?></textarea>
                    </div>
                    <?php if ($canal === 'whatsapp'): ?>
                        <p class="fin-ajuda">Use *negrito*, _itálico_ e ~tachado~ como no WhatsApp. Limite de <?= (int) $limiteCanal ?> caracteres.</p>
                    <?php elseif ($canal === 'sms'): ?>
                        <p class="fin-ajuda flex flex-wrap items-center justify-between gap-2">
                            <span>Sem acentos, cada SMS comporta <?= (int) $limiteCanal ?> caracteres. Texto simples, sem formatação.</span>
                            <span data-contador-sms data-limite="<?= (int) $limiteCanal ?>" class="font-medium"></span>
                        </p>
                    <?php else: ?>
                        <p class="fin-ajuda">Use os botões do editor para formatar. O e-mail é limpo antes de salvar: só texto, listas, títulos e links.</p>
                    <?php endif; ?>
                </div>

                <div>
                    <p class="fin-rotulo">Prévia com dados de exemplo</p>
                    <?php if ($canal === 'whatsapp'): ?>
                        <div class="rounded-lg bg-gray-100 p-4"><div class="fin-bolha fin-bolha-whatsapp" data-previa></div></div>
                    <?php elseif ($canal === 'sms'): ?>
                        <div class="rounded-lg bg-gray-100 p-4"><div class="fin-bolha fin-bolha-sms" data-previa></div></div>
                    <?php else: ?>
                        <div class="rounded-lg bg-gray-100 p-4">
                            <p class="text-sm text-gray-600 mb-2">Assunto: <strong class="text-gray-900" data-previa-assunto></strong></p>
                            <div class="fin-previa-email p-4" data-previa></div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <aside class="min-w-0">
                <p class="fin-rotulo">Variáveis</p>
                <p class="text-xs text-gray-500 mb-3">Clique para inserir no texto, na posição do cursor. Na hora do envio, cada variável vira o dado real da parcela.</p>
                <div class="space-y-2">
                    <?php foreach ($variaveisDoTipo as $chaveVariavel => $variavel): ?>
                        <button type="button" class="fin-chip" data-variavel="<?= $h($chaveVariavel) ?>"
                                title="Exemplo: <?= $h($variavel['exemplo']) ?>">
                            <code>{<?= $h($chaveVariavel) ?>}</code>
                            <span><?= $h($variavel['rotulo']) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </aside>
        </div>

        <div class="px-5 py-4 bg-gray-50/70 border-t border-gray-200 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3">
            <button type="submit" form="fin-form-restaurar"
                    data-confirmar="Voltar para o texto padrão? O texto atual será descartado."
                    class="inline-flex items-center justify-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors"
                    <?= $mensagens_ok ? '' : 'disabled' ?>>
                <i class="fa-solid fa-rotate-left mr-2"></i>Restaurar padrão
            </button>
            <button type="submit" name="acao" value="salvar"
                    class="inline-flex items-center justify-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm"
                    <?= $mensagens_ok ? '' : 'disabled' ?>>
                <i class="fa-solid fa-check mr-2"></i>Salvar mensagem
            </button>
        </div>
    </div>
</form>

<form method="POST" action="<?= URL ?>/admin/finance/settings" id="fin-form-restaurar">
    <input type="hidden" name="_token" value="<?= $h($csrf_token) ?>">
    <input type="hidden" name="aba" value="mensagens">
    <input type="hidden" name="canal" value="<?= $h($canal) ?>">
    <input type="hidden" name="tipo" value="<?= $h($tipo) ?>">
    <input type="hidden" name="acao" value="restaurar">
</form>
