<?php
$numeros = is_array($numeros ?? null) ? $numeros : [];
$cadastro = is_array($cadastro ?? null) ? $cadastro : [];
$pareamento = is_array($pareamento ?? null) ? $pareamento : null;
$qrDisponivel = !empty($qrDisponivel);
$csrf_token = (string) ($csrf_token ?? '');
$campo = 'w-full px-4 py-2 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-purple-500 focus:border-transparent';

$page_header_title = 'Configurar WhatsApp';
$page_header_subtitle = 'Conecte o número da escola e monte a equipe de atendimento';
$page_header_icon = 'fa-solid fa-gear';
$page_header_back_url = URL . '/admin/educaconnect';
$page_header_back_label = 'Voltar';
include \App\Core\ViewPaths::adminPartial('page_header_form.php');

$flash_message = (string) ($flash['message'] ?? '');
$flash_status = $flash_message === '' ? '' : ((($flash['type'] ?? '') === 'error') ? 'error' : 'success');
include \App\Core\ViewPaths::adminPartial('flash_message.php');
?>

<div class="space-y-6">
    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">1</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Conectar número do WhatsApp</p>
                    <p class="text-sm text-gray-500 mt-0.5">Vínculo manual com a conta de mensagens da Meta</p>
                </div>
            </div>
        </div>
        <div class="p-5">
            <form method="post" action="<?= URL ?>/admin/educaconnect/configuracao/vincular" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="ec-conta">Identificador da conta de mensagens <span class="text-red-500">*</span></label>
                    <input id="ec-conta" class="<?= $campo ?>" required name="conta" inputmode="numeric">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="ec-numero">Identificador do número na Meta <span class="text-red-500">*</span></label>
                    <input id="ec-numero" class="<?= $campo ?>" required name="numero" inputmode="numeric">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="ec-token">Token de acesso para validação manual <span class="text-red-500">*</span></label>
                    <input id="ec-token" class="<?= $campo ?>" required type="password" autocomplete="new-password" name="access_token">
                </div>
                <div class="md:col-span-2 flex justify-end">
                    <button type="submit"
                            class="inline-flex items-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm">
                        <i class="fa-solid fa-link mr-2" aria-hidden="true"></i>
                        Validar vínculo na Meta
                    </button>
                </div>
            </form>

            <?php if ($numeros): ?>
                <div class="mt-6 pt-6 border-t border-gray-100 space-y-3">
                    <p class="text-sm font-medium text-gray-900">Números vinculados</p>
                    <?php foreach ($numeros as $registro): ?>
                        <form method="post" action="<?= URL ?>/admin/educaconnect/configuracao/desconectar"
                              class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3">
                            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                            <input type="hidden" name="numero" value="<?= htmlspecialchars((string) $registro['identificador']) ?>">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-gray-900 truncate">Número <?= htmlspecialchars((string) $registro['identificador']) ?></p>
                                <p class="text-xs text-gray-500 mt-0.5">Conta <?= htmlspecialchars((string) ($registro['conta_mensagens'] ?? '—')) ?></p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button formaction="<?= URL ?>/admin/educaconnect/configuracao/assinar" type="submit"
                                        class="inline-flex items-center px-3 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
                                    <i class="fa-solid fa-bell mr-2 text-gray-500" aria-hidden="true"></i>
                                    Assinar eventos
                                </button>
                                <button type="submit"
                                        class="inline-flex items-center px-3 py-2 border border-red-200 rounded-lg text-sm font-medium text-red-700 bg-white hover:bg-red-50 transition-colors">
                                    <i class="fa-solid fa-unlink mr-2" aria-hidden="true"></i>
                                    Desconectar
                                </button>
                            </div>
                        </form>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">2</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Equipe de atendimento</p>
                    <p class="text-sm text-gray-500 mt-0.5">Departamento e administrador escolar responsável</p>
                </div>
            </div>
        </div>
        <div class="p-5 space-y-6">
            <form method="post" action="<?= URL ?>/admin/educaconnect/configuracao/equipe" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="ec-departamento">Departamento <span class="text-red-500">*</span></label>
                    <input id="ec-departamento" name="departamento" required maxlength="120" class="<?= $campo ?>" placeholder="Ex.: Secretaria">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="ec-usuario">ID do administrador escolar <span class="text-red-500">*</span></label>
                    <input id="ec-usuario" name="usuario" required type="number" min="1" class="<?= $campo ?>"
                           value="<?= (int) ($user['id'] ?? 0) ?>">
                </div>
                <div class="md:col-span-2 flex justify-end">
                    <button type="submit"
                            class="inline-flex items-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm">
                        <i class="fa-solid fa-user-plus mr-2" aria-hidden="true"></i>
                        Adicionar à equipe
                    </button>
                </div>
            </form>

            <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                <form method="post" action="<?= URL ?>/admin/educaconnect/configuracao/preferencias" class="space-y-3">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <p class="text-sm font-semibold text-gray-900">Assinatura do atendente</p>
                    <p class="text-xs text-gray-500">
                        No WhatsApp, a mensagem sai como <code>*Maria:*</code> + texto — padrão de multi-atendimento.
                    </p>
                    <label class="inline-flex items-start gap-3 cursor-pointer">
                        <input type="checkbox" name="prefixo_atendente" value="1" class="mt-1 rounded border-gray-300 text-primary focus:ring-purple-500"
                               <?= !empty($prefixo_atendente) ? 'checked' : '' ?>>
                        <span class="text-sm text-gray-700">
                            Incluir o nome do usuário que envia a mensagem
                        </span>
                    </label>
                    <div class="flex justify-end">
                        <button type="submit"
                                class="inline-flex items-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm">
                            <i class="fa-solid fa-floppy-disk mr-2" aria-hidden="true"></i>
                            Salvar preferência
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </section>

    <?php
    $zapiWebhookUrl = (string) ($zapi_webhook_url ?? '');
    $zapiWebhookHttps = !empty($zapi_webhook_https);
    $zapiWebhookPronto = !empty($zapi_webhook_pronto);
    $uazapiBaseUrl = (string) ($uazapi_base_url ?? '');
    $uazapiInstanciaId = (string) ($uazapi_instancia_id ?? '');
    $uazapiTemAdmin = !empty($uazapi_tem_admin);
    $campo = 'w-full px-4 py-2 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-purple-500 focus:border-transparent';
    ?>
    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">3</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">WhatsApp Web (uazapi)</p>
                    <p class="text-sm text-gray-500 mt-0.5">Credenciais desta escola — <a class="text-primary underline" href="https://docs.uazapi.com/docs/authentication" target="_blank" rel="noopener">docs.uazapi.com</a></p>
                </div>
            </div>
        </div>
        <div class="p-5 space-y-6">
            <form method="post" action="<?= URL ?>/admin/educaconnect/configuracao/zapi" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <div class="md:col-span-2 space-y-2">
                    <p class="text-sm text-gray-600">
                        Cada escola usa a própria <strong>Server URL</strong>, <strong>admintoken</strong> e <strong>token da instância</strong>.
                        Com admintoken, deixe o token da instância em branco na primeira vez para criar a instância.
                        Campos de senha vazios mantêm o valor já salvo.
                    </p>
                    <?php if ($uazapiInstanciaId !== ''): ?>
                        <p class="text-xs text-gray-500">Instância vinculada: <code><?= htmlspecialchars($uazapiInstanciaId) ?></code>
                            <?= $uazapiTemAdmin ? ' · admintoken salvo' : '' ?></p>
                    <?php endif; ?>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="uazapi-server">Server URL <span class="text-red-500">*</span></label>
                    <input id="uazapi-server" name="url_servidor" required maxlength="220" autocomplete="off"
                           value="<?= htmlspecialchars($uazapiBaseUrl) ?>"
                           class="<?= $campo ?>" placeholder="https://seu-servidor.uazapi.com">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="uazapi-admin">admintoken</label>
                    <input id="uazapi-admin" name="token_admin" type="password" autocomplete="new-password"
                           class="<?= $campo ?>"
                           placeholder="<?= $uazapiTemAdmin ? '•••••••• (deixe vazio para manter)' : 'Para criar instância nesta escola' ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="uazapi-token">Token da instância</label>
                    <input id="uazapi-token" name="token_instancia" type="password" autocomplete="new-password"
                           class="<?= $campo ?>"
                           placeholder="<?= $qrDisponivel
                               ? '•••••••• (deixe vazio para manter)'
                               : 'Ou deixe vazio e use o admintoken' ?>">
                </div>
                <div class="md:col-span-2 flex flex-wrap gap-3 justify-end">
                    <?php if ($qrDisponivel): ?>
                        <button type="submit" formaction="<?= URL ?>/admin/educaconnect/configuracao/zapi/desativar" formnovalidate
                                class="inline-flex items-center px-4 py-2.5 border border-red-200 rounded-lg text-sm font-medium text-red-700 bg-white hover:bg-red-50 transition-colors"
                                onclick="return confirm('Desvincular a instância uazapi desta escola?');">
                            Desvincular
                        </button>
                    <?php endif; ?>
                    <button type="submit"
                            class="inline-flex items-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm">
                        <i class="fa-solid fa-floppy-disk mr-2" aria-hidden="true"></i>
                        Salvar instância uazapi
                    </button>
                </div>
            </form>

            <div class="rounded-lg border border-gray-200 bg-gray-50 p-4 space-y-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-sm font-semibold text-gray-900">Webhook de recebimento</p>
                        <p class="text-xs text-gray-500 mt-0.5">
                            <?= $zapiWebhookPronto
                                ? 'Copie esta URL e cole no painel da uazapi com os eventos messages e messages_update (ticks de entregue/lido).'
                                : 'Prévia pelo domínio da escola. O token secreto é gerado ao salvar a instância.' ?>
                        </p>
                    </div>
                    <?php if ($zapiWebhookPronto && $zapiWebhookUrl !== '' && str_starts_with($zapiWebhookUrl, 'http')): ?>
                        <button type="button" id="ec-copiar-webhook"
                                data-url="<?= htmlspecialchars($zapiWebhookUrl, ENT_QUOTES) ?>"
                                class="inline-flex items-center px-3 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
                            <i class="fa-solid fa-copy mr-2 text-gray-500" aria-hidden="true"></i>
                            Copiar
                        </button>
                    <?php endif; ?>
                </div>
                <code id="ec-webhook-url" class="block text-xs break-all bg-white border border-gray-200 rounded-lg px-3 py-2"><?= htmlspecialchars($zapiWebhookUrl !== '' ? $zapiWebhookUrl : 'Domínio da escola ainda não definido.') ?></code>
                <?php if (!$zapiWebhookHttps): ?>
                    <div class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">
                        Domínio atual não é HTTPS — a uazapi precisa de URL pública HTTPS para o webhook.
                    </div>
                <?php endif; ?>
                <?php if (!$zapiWebhookPronto): ?>
                    <p class="text-xs text-gray-500">Salve a instância para gerar a URL completa com token.</p>
                <?php endif; ?>
            </div>

            <?php if ($qrDisponivel): ?>
                <div class="space-y-3">
                    <p class="text-sm text-gray-600">
                        No celular: WhatsApp → <strong>Aparelhos conectados</strong> → <strong>Conectar um aparelho</strong>.
                    </p>
                    <?php if (!empty($pareamento['conectado'])): ?>
                        <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800" role="status">
                            Instância uazapi conectada ao WhatsApp.
                        </div>
                    <?php elseif (isset($pareamento['imagem'])): ?>
                        <img alt="QR Code uazapi para conectar o WhatsApp" width="260" height="260"
                             class="rounded-lg border border-gray-200 bg-white p-2"
                             src="<?= htmlspecialchars((string) $pareamento['imagem'], ENT_QUOTES) ?>">
                        <p class="text-xs text-gray-500">O QR expira em poucos segundos — atualize se necessário.</p>
                    <?php endif; ?>
                    <form method="post" action="<?= URL ?>/admin/educaconnect/configuracao/qr">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <button type="submit"
                                class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
                            <i class="fa-solid fa-qrcode mr-2 text-gray-500" aria-hidden="true"></i>
                            Consultar conexão ou gerar QR
                        </button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </section>
    <script <?= \App\Core\CspPolitica::attrNonce() ?>>
    (function () {
        var botao = document.getElementById('ec-copiar-webhook');
        if (!botao) return;
        botao.addEventListener('click', function () {
            var url = botao.getAttribute('data-url') || '';
            if (!url || !navigator.clipboard) return;
            navigator.clipboard.writeText(url).then(function () {
                botao.textContent = 'Copiado';
                setTimeout(function () {
                    botao.innerHTML = '<i class="fa-solid fa-copy mr-2 text-gray-500" aria-hidden="true"></i>Copiar';
                }, 1500);
            });
        });
    })();
    </script>

    <?php if ($cadastro): ?>
        <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
                <div class="flex items-center gap-3 min-w-0">
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">4</span>
                    <div>
                        <p class="text-sm font-semibold text-gray-900">Cadastro oficial da escola na Meta</p>
                        <p class="text-sm text-gray-500 mt-0.5">Embedded Signup para conectar o número oficial</p>
                    </div>
                </div>
            </div>
            <div class="p-5 space-y-3">
                <button type="button" id="cadastro-meta" disabled
                        class="inline-flex items-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm disabled:opacity-50">
                    <i class="fa-brands fa-meta mr-2" aria-hidden="true"></i>
                    Conectar com a Meta
                </button>
                <p role="status" id="status-cadastro-meta" class="text-sm text-gray-600"></p>
            </div>
        </section>
        <script <?= \App\Core\CspPolitica::attrNonce() ?>>
        (() => {
            const config = <?= json_encode($cadastro, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
            const botao = document.getElementById('cadastro-meta');
            const status = document.getElementById('status-cadastro-meta');
            let codigo, ativos, enviando = false;
            async function concluir() {
                if (!codigo || !ativos || enviando) return;
                enviando = true;
                try {
                    const resposta = await fetch(<?= json_encode(URL . '/admin/educaconnect/configuracao/cadastro') ?>, {
                        method: 'POST', body: new URLSearchParams({ codigo, conta: ativos.messaging_account_id || ativos.waba_id,
                            numero: ativos.phone_number_id, estado: config.estado, _token: <?= json_encode($csrf_token) ?> })
                    });
                    const dados = await resposta.json();
                    if (!resposta.ok || !dados.conectado) throw new Error(dados.erro || 'Falha no cadastro.');
                    location.reload();
                } catch (erro) {
                    status.textContent = erro.message + ' Recarregue para tentar novamente.';
                }
            }
            window.addEventListener('message', evento => {
                if (!['https://www.facebook.com','https://web.facebook.com'].includes(evento.origin)) return;
                let mensagem;
                try { mensagem = typeof evento.data === 'string' ? JSON.parse(evento.data) : evento.data; } catch { return; }
                if (mensagem?.type === 'WA_EMBEDDED_SIGNUP' && mensagem.event === 'FINISH' && mensagem.data?.phone_number_id) {
                    ativos = mensagem.data;
                    concluir();
                }
            });
            window.fbAsyncInit = () => {
                FB.init({appId: config.app, version: config.versao, xfbml: false});
                botao.disabled = false;
                botao.addEventListener('click', () => {
                    codigo = null; ativos = null;
                    FB.login(res => {
                        codigo = res.authResponse?.code;
                        if (codigo) concluir();
                        else status.textContent = 'O cadastro foi interrompido.';
                    }, {config_id: config.config, response_type: 'code', override_default_response_type: true, extras: {setup: {}}});
                });
            };
            const sdk = document.createElement('script');
            sdk.src = 'https://connect.facebook.net/pt_BR/sdk.js';
            sdk.onerror = () => { status.textContent = 'Não foi possível carregar o cadastro da Meta.'; };
            document.head.appendChild(sdk);
        })();
        </script>
    <?php endif; ?>
</div>
