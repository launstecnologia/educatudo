<?php
$conversas = is_array($conversas ?? null) ? $conversas : [];
$mensagens = is_array($mensagens ?? null) ? $mensagens : [];
$destinos = is_array($destinos ?? null) ? $destinos : [];
$atendimento = is_array($atendimento ?? null) ? $atendimento : null;
$selecionada = (int) ($selecionada ?? 0);
$maisConversas = !empty($maisConversas);
$maisAntigas = !empty($maisAntigas);
$csrf_token = (string) ($csrf_token ?? '');
$user = is_array($user ?? null) ? $user : [];
$usuarioId = (int) ($user['id'] ?? 0);
$chatAberto = $selecionada > 0 && $atendimento !== null;

$rotuloEstado = static function (string $estado): array {
    return match ($estado) {
        'aguardando' => ['Aguardando', 'bg-amber-100 text-amber-800'],
        'atribuida' => ['Em atendimento', 'bg-blue-100 text-blue-800'],
        'resolvida' => ['Resolvida', 'bg-green-100 text-green-800'],
        default => [ucfirst($estado), 'bg-slate-100 text-slate-700'],
    };
};

$formatarHora = static function (?string $valor): string {
    if ($valor === null || $valor === '') {
        return '';
    }
    $ts = strtotime($valor . ' UTC');
    if ($ts === false) {
        return '';
    }
    return date('H:i', $ts);
};

$iniciais = static function (string $texto): string {
    $texto = trim($texto);
    if ($texto === '') {
        return '?';
    }
    $partes = preg_split('/\s+/u', $texto) ?: [];
    $letras = '';
    foreach (array_slice($partes, 0, 2) as $parte) {
        $letras .= mb_strtoupper(mb_substr($parte, 0, 1));
    }
    return $letras !== '' ? $letras : '?';
};

$page_header_title = 'EducaConnect';
$page_header_subtitle = 'Atendimentos escolares pelo WhatsApp';
$page_header_icon = 'fa-solid fa-comments';
ob_start();
?>
<a href="<?= URL ?>/admin/educaconnect/custos"
   class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
    <i class="fa-solid fa-chart-pie mr-2 text-gray-500" aria-hidden="true"></i>
    Consumo e orçamento
</a>
<a href="<?= URL ?>/admin/educaconnect/configuracao"
   class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
    <i class="fa-solid fa-gear mr-2 text-gray-500" aria-hidden="true"></i>
    Configurar WhatsApp
</a>
<?php
$page_header_actions = ob_get_clean();
include \App\Core\ViewPaths::adminPartial('page_header_list.php');

$flash_message = (string) ($flash['message'] ?? '');
$flash_status = $flash_message === '' ? '' : ((($flash['type'] ?? '') === 'error') ? 'error' : 'success');
include \App\Core\ViewPaths::adminPartial('flash_message.php');

$souAtendente = $chatAberto && (int) ($atendimento['atendente_id'] ?? 0) === $usuarioId;
$canalOficial = $chatAberto && ctype_digit((string) ($atendimento['numero_meta'] ?? ''));
$ecContatos = is_array($ec_contatos ?? null) ? $ec_contatos : [];
$nomeContato = $chatAberto
    ? (string) (($atendimento['nome'] ?? '') !== '' ? $atendimento['nome'] : ($atendimento['contato'] ?? 'Contato'))
    : '';
$fotoContatoAberto = $chatAberto ? trim((string) ($atendimento['foto_url'] ?? '')) : '';
[$textoEstadoAtend, $classeEstadoAtend] = $chatAberto
    ? $rotuloEstado((string) $atendimento['estado'])
    : ['', ''];

/** Ticks estilo WhatsApp: ✓ enviado · ✓✓ entregue · ✓✓ azul lido. */
$ticksEstadoMsg = static function (string $estado, bool $entrada): string {
    if ($entrada) {
        return '';
    }
    return match ($estado) {
        'queued', 'sending' => '<i class="fa-regular fa-clock ec-ticks ec-ticks-ok" title="Enviando" aria-label="Enviando"></i>',
        'accepted', 'sent' => '<i class="fa-solid fa-check ec-ticks ec-ticks-ok" title="Enviada" aria-label="Enviada"></i>',
        'delivered' => '<i class="fa-solid fa-check-double ec-ticks ec-ticks-ok" title="Entregue" aria-label="Entregue"></i>',
        'read' => '<i class="fa-solid fa-check-double ec-ticks ec-ticks-lidas" title="Lida" aria-label="Lida"></i>',
        'failed', 'unknown' => '<i class="fa-solid fa-exclamation ec-ticks ec-ticks-erro" title="Falhou" aria-label="Falhou"></i>',
        default => '',
    };
};

$avatarHtml = static function (string $titulo, string $foto, string $tamanho = 'h-11 w-11'): string {
    $foto = trim($foto);
    $classe = "flex {$tamanho} shrink-0 items-center justify-center rounded-full bg-slate-200 text-sm font-semibold text-slate-700 overflow-hidden";
    if ($foto !== '' && preg_match('#^https://#i', $foto)) {
        return '<span class="' . $classe . '"><img src="' . htmlspecialchars($foto, ENT_QUOTES) . '" alt="" class="h-full w-full object-cover" loading="lazy" referrerpolicy="no-referrer"></span>';
    }
    $letras = '';
    $partes = preg_split('/\s+/u', trim($titulo)) ?: [];
    foreach (array_slice($partes, 0, 2) as $parte) {
        $letras .= mb_strtoupper(mb_substr($parte, 0, 1));
    }
    if ($letras === '') {
        $letras = '?';
    }
    return '<span class="' . $classe . '">' . htmlspecialchars($letras) . '</span>';
};
?>

<style <?= \App\Core\CspPolitica::attrNonce() ?>>
#ec-shell {
    display: flex;
    height: calc(100vh - 12rem);
    min-height: 32rem;
    width: 100%;
    max-width: 100%;
    overflow: hidden;
}
#ec-lista {
    display: flex;
    flex-direction: column;
    width: 100%;
    min-width: 0;
    border-right: 1px solid #e5e7eb;
    background: #fff;
}
#ec-chat {
    display: none;
    flex-direction: column;
    flex: 1 1 auto;
    min-width: 0;
    background: #efeae2;
}
#ec-lista-topo,
#ec-chat-topo,
#ec-composer {
    background: #f0f2f5;
}
#ec-historico {
    display: block;
    width: 100%;
}
.ec-linha {
    display: block;
    width: 100%;
    margin: 0 0 0.4rem;
    overflow: hidden; /* contém o float */
}
.ec-bolha {
    display: inline-block;
    float: left;
    clear: both;
    max-width: 75%;
    width: auto;
    min-width: 0;
    box-sizing: border-box;
    padding: 0.35rem 0.55rem 0.25rem;
    border-radius: 0.55rem 0.55rem 0.55rem 0.15rem;
    text-align: left;
    box-shadow: 0 1px 0.5px rgba(11, 20, 26, 0.13);
    vertical-align: top;
}
.ec-linha-saida .ec-bolha {
    float: right;
    clear: both;
    background: #d9fdd3;
    border-radius: 0.55rem 0.55rem 0.15rem 0.55rem;
}
.ec-linha-entrada .ec-bolha {
    float: left;
    clear: both;
    background: #fff;
}
.ec-autor {
    font-size: 0.75rem;
    font-weight: 600;
    color: #008069;
    margin: 0 0 0.1rem;
    text-align: left;
}
.ec-texto {
    margin: 0;
    font-size: 0.875rem;
    line-height: 1.35;
    color: #111b21;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    word-break: break-word;
    text-align: left;
}
.ec-meta-hora {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.2rem;
    margin: 0.15rem 0 0;
    float: right;
    margin-left: 0.55rem;
    font-size: 0.68rem;
    line-height: 1.15;
    color: #667781;
    white-space: nowrap;
}
.ec-ticks {
    font-size: 0.78rem;
}
.ec-ticks-ok { color: #667781; }
.ec-ticks-lidas { color: #53bdeb; }
.ec-ticks-erro { color: #e53935; }
#ec-chat { position: relative; }
#ec-painel-contato,
#ec-painel-transferir {
    position: absolute;
    inset: 0;
    z-index: 30;
    display: none;
    flex-direction: column;
    background: #fff;
    overflow-y: auto;
}
#ec-painel-contato.ec-painel-aberto,
#ec-painel-transferir.ec-painel-aberto {
    display: flex;
}
.ec-contato-hero {
    background: linear-gradient(180deg, #008069 0%, #008069 42%, #f0f2f5 42%, #f0f2f5 100%);
    padding: 1.25rem 1.25rem 1.5rem;
    text-align: center;
}
.ec-contato-hero-avatar {
    margin: 0.75rem auto 0.85rem;
    width: 6.5rem;
    height: 6.5rem;
    border-radius: 9999px;
    overflow: hidden;
    border: 4px solid #fff;
    box-shadow: 0 2px 8px rgba(11, 20, 26, 0.18);
    background: #d1d5db;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.75rem;
    font-weight: 700;
    color: #374151;
}
.ec-contato-hero-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
@media (min-width: 768px) {
    #ec-lista {
        width: 24rem;
        max-width: 24rem;
        flex: 0 0 24rem;
    }
    #ec-chat {
        display: flex;
    }
}
<?php if ($chatAberto): ?>
@media (max-width: 767px) {
    #ec-lista { display: none; }
    #ec-chat { display: flex; }
}
<?php endif; ?>
</style>

<div id="ec-shell" class="rounded-xl border border-gray-200 bg-white shadow-sm">
    <aside id="ec-lista">
        <div id="ec-lista-topo" class="flex items-center justify-between gap-3 px-4 py-3 border-b border-gray-200">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-gray-900">Conversas</p>
                <p class="text-xs text-gray-500 truncate">Seus departamentos</p>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <?php if (!empty($ec_canal_ok)): ?>
                    <button type="button" id="ec-btn-nova"
                            class="inline-flex items-center px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs font-medium text-gray-700 bg-white hover:bg-gray-50"
                            title="Iniciar conversa com um número">
                        <i class="fa-solid fa-plus mr-1" aria-hidden="true"></i>
                        Nova
                    </button>
                <?php endif; ?>
                <span class="inline-flex items-center rounded-full bg-white border border-gray-200 px-2.5 py-1 text-xs font-semibold text-slate-700">
                    <?= count($conversas) ?>
                </span>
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

        <div class="flex-1 overflow-y-auto">
            <?php if (!$conversas):
                $canalOk = !empty($ec_canal_ok);
                $totalConversas = (int) ($ec_total_conversas ?? 0);
                ?>
                <div class="px-6 py-14 text-center">
                    <i class="fa-solid fa-inbox text-4xl text-gray-300 mb-4" aria-hidden="true"></i>
                    <p class="text-gray-700 font-medium">Nenhuma conversa ainda</p>
                    <?php if (!$canalOk): ?>
                        <p class="text-sm text-gray-500 mt-2">
                            Configure o WhatsApp Web (uazapi), cole a URL do webhook no painel e pareie o QR.
                        </p>
                        <a href="<?= URL ?>/admin/educaconnect/configuracao"
                           class="inline-flex items-center mt-5 px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm">
                            <i class="fa-solid fa-gear mr-2" aria-hidden="true"></i>
                            Ir para configuração
                        </a>
                    <?php elseif ($totalConversas > 0): ?>
                        <p class="text-sm text-gray-500 mt-2">
                            Há conversas na escola, mas nenhuma nos seus departamentos. Inclua seu usuário na equipe em Configuração.
                        </p>
                        <a href="<?= URL ?>/admin/educaconnect/configuracao"
                           class="inline-flex items-center mt-5 px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm">
                            <i class="fa-solid fa-user-plus mr-2" aria-hidden="true"></i>
                            Ajustar equipe
                        </a>
                    <?php else: ?>
                        <p class="text-sm text-gray-500 mt-2">
                            WhatsApp conectado. Clique em <strong>Nova</strong> para chamar um número, ou aguarde alguém escrever.
                        </p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <ul class="divide-y divide-gray-100">
                    <?php foreach ($conversas as $conversa):
                        $idConversa = (int) $conversa['id'];
                        $ativa = $idConversa === $selecionada;
                        [$textoEstado, $classeEstado] = $rotuloEstado((string) $conversa['estado']);
                        $canal = str_starts_with((string) $conversa['numero_meta'], 'qr:') ? 'WhatsApp Web (uazapi)' : 'WhatsApp oficial';
                        $telLista = (string) $conversa['contato'];
                        $infoContato = $ecContatos[$telLista] ?? [];
                        $tituloLista = (string) (($infoContato['nome'] ?? '') !== '' ? $infoContato['nome'] : $telLista);
                        $fotoLista = (string) ($infoContato['foto'] ?? '');
                        ?>
                        <li>
                            <a href="<?= URL ?>/admin/educaconnect?conversa=<?= $idConversa ?>"
                               class="flex items-center gap-3 px-4 py-3 hover:bg-gray-50 transition-colors <?= $ativa ? 'bg-gray-100' : '' ?>">
                                <?= $avatarHtml($tituloLista, $fotoLista) ?>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <p class="text-sm font-semibold text-gray-900 truncate"><?= htmlspecialchars($tituloLista) ?></p>
                                        <span class="inline-flex shrink-0 px-2 py-0.5 text-xs font-semibold rounded-full <?= $classeEstado ?>">
                                            <?= htmlspecialchars($textoEstado) ?>
                                        </span>
                                    </div>
                                    <p class="text-xs text-gray-500 mt-0.5 truncate">
                                        <?= htmlspecialchars((string) $conversa['departamento']) ?> · <?= htmlspecialchars($canal) ?>
                                    </p>
                                </div>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($maisConversas): ?>
                    <div class="border-t border-gray-200 px-4 py-3 bg-gray-50">
                        <a class="inline-flex items-center text-sm font-medium text-gray-700 hover:text-gray-900"
                           href="<?= URL ?>/admin/educaconnect?antes_conversa=<?= (int) $conversas[count($conversas) - 1]['id'] ?>">
                            <i class="fa-solid fa-clock-rotate-left mr-2 text-gray-500" aria-hidden="true"></i>
                            Ver conversas anteriores
                        </a>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </aside>

    <section id="ec-chat">
        <?php if (!$chatAberto): ?>
            <div class="flex-1 flex flex-col items-center justify-center px-6 text-center bg-slate-50">
                <span class="flex h-16 w-16 items-center justify-center rounded-full bg-white border border-gray-200 shadow-sm mb-4">
                    <i class="fa-solid fa-comments text-2xl text-gray-400" aria-hidden="true"></i>
                </span>
                <p class="text-lg font-semibold text-gray-900">EducaConnect</p>
                <p class="text-sm text-gray-500 mt-2 max-w-sm">
                    Selecione uma conversa à esquerda para atender pelo WhatsApp.
                </p>
            </div>
        <?php else: ?>
            <header id="ec-chat-topo" class="flex items-center justify-between gap-3 px-4 py-3 border-b border-gray-200">
                <div class="flex items-center gap-3 min-w-0">
                    <a href="<?= URL ?>/admin/educaconnect"
                       class="inline-flex h-9 w-9 items-center justify-center rounded-full text-gray-600 hover:bg-gray-200 md:hidden"
                       aria-label="Voltar para conversas">
                        <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                    </a>
                    <?= $avatarHtml($nomeContato, $fotoContatoAberto, 'h-10 w-10') ?>
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-gray-900 truncate"><?= htmlspecialchars($nomeContato) ?></p>
                        <p class="text-xs text-gray-500 truncate">
                            <?= htmlspecialchars((string) ($atendimento['contato'] ?? '')) ?>
                            · <?= htmlspecialchars((string) ($atendimento['departamento'] ?? '')) ?>
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= $classeEstadoAtend ?>">
                        <?= htmlspecialchars($textoEstadoAtend) ?>
                    </span>
                    <div class="relative" data-dropdown>
                        <button type="button" data-dropdown-toggle
                                class="inline-flex h-9 w-9 items-center justify-center rounded-full text-gray-600 hover:bg-gray-200"
                                aria-label="Ações do atendimento">
                            <i class="fa-solid fa-ellipsis-vertical" aria-hidden="true"></i>
                        </button>
                        <div data-dropdown-menu class="hidden absolute right-0 z-40 mt-2 w-56 origin-top-right rounded-lg bg-white shadow-lg ring-1 ring-black ring-opacity-5 overflow-hidden">
                            <div class="py-1">
                                <button type="button" data-ec-painel="contato"
                                        class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                    <i class="fa-solid fa-address-card w-4 mr-2 text-gray-500" aria-hidden="true"></i>
                                    Contato escolar
                                </button>
                                <?php if ($destinos): ?>
                                    <button type="button" data-ec-painel="transferir"
                                            class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                        <i class="fa-solid fa-right-left w-4 mr-2 text-gray-500" aria-hidden="true"></i>
                                        Transferir
                                    </button>
                                <?php endif; ?>
                                <?php if ($canalOficial): ?>
                                    <a href="<?= URL ?>/admin/educaconnect/enviar/modelos?conversa=<?= $selecionada ?>"
                                       class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                        <i class="fa-solid fa-file-lines w-4 mr-2 text-gray-500" aria-hidden="true"></i>
                                        Template oficial
                                    </a>
                                <?php endif; ?>
                                <?php if ($souAtendente): ?>
                                    <form method="post" action="<?= URL ?>/admin/educaconnect/assumir/concluir">
                                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                        <input type="hidden" name="conversa" value="<?= $selecionada ?>">
                                        <input type="hidden" name="versao" value="<?= (int) $atendimento['versao'] ?>">
                                        <button type="submit" class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                            <i class="fa-solid fa-check w-4 mr-2 text-gray-500" aria-hidden="true"></i>
                                            Concluir atendimento
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            <?php if (($atendimento['estado'] ?? '') === 'aguardando'): ?>
                <div class="px-4 py-3 bg-amber-50 border-b border-amber-100 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm text-amber-900">Esta conversa está aguardando um atendente.</p>
                    <form method="post" action="<?= URL ?>/admin/educaconnect/assumir">
                        <input type="hidden" name="conversa" value="<?= $selecionada ?>">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <button type="submit"
                                class="inline-flex items-center px-4 py-2 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm">
                            <i class="fa-solid fa-hand mr-2" aria-hidden="true"></i>
                            Assumir atendimento
                        </button>
                    </form>
                </div>
            <?php endif; ?>

            <div id="ec-caixa-mensagens" class="flex-1 overflow-y-auto px-3 sm:px-6 py-4">
                <?php if ($maisAntigas): ?>
                    <div class="mb-4 text-center">
                        <a class="inline-flex items-center rounded-full bg-white/80 px-3 py-1.5 text-xs font-medium text-gray-700 shadow-sm hover:bg-white"
                           href="<?= URL ?>/admin/educaconnect?conversa=<?= $selecionada ?>&amp;antes=<?= (int) ($mensagens[0]['id'] ?? 0) ?>">
                            <i class="fa-solid fa-arrow-up mr-2 text-gray-500" aria-hidden="true"></i>
                            Ver mensagens anteriores
                        </a>
                    </div>
                <?php endif; ?>

                <div id="ec-historico">
                    <?php if (!$mensagens): ?>
                        <div class="ec-vazio py-16 text-center text-sm text-gray-600">
                            Nenhuma mensagem nesta conversa ainda.
                        </div>
                    <?php else: ?>
                        <?php foreach ($mensagens as $item):
                            $dados = json_decode((string) $item['conteudo'], true);
                            if (!is_array($dados)) {
                                $dados = [];
                            }
                            $corpo = (string) ($dados['body'] ?? '');
                            $autorNome = trim((string) ($dados['autor_nome'] ?? ''));
                            $entrada = ($item['direcao'] ?? '') === 'entrada';
                            $tipo = (string) ($item['tipo'] ?? 'text');
                            $urlAnexo = URL . '/admin/educaconnect/anexo?id=' . (int) $item['id'];
                            $hora = $formatarHora($item['criada_em'] ?? null);
                            $ticksHtml = $ticksEstadoMsg((string) ($item['estado'] ?? ''), $entrada);
                            ?>
                            <div class="ec-linha <?= $entrada ? 'ec-linha-entrada' : 'ec-linha-saida' ?>" data-msg-id="<?= (int) $item['id'] ?>" data-estado="<?= htmlspecialchars((string) ($item['estado'] ?? ''), ENT_QUOTES) ?>">
                                <div class="ec-bolha">
                                    <?php if (!$entrada && $autorNome !== ''): ?>
                                        <p class="ec-autor"><?= htmlspecialchars($autorNome) ?></p>
                                    <?php endif; ?>
                                    <?php if ($tipo === 'image'): ?>
                                        <a href="<?= htmlspecialchars($urlAnexo) ?>" target="_blank" rel="noopener" class="block">
                                            <img src="<?= htmlspecialchars($urlAnexo) ?>" alt="Imagem enviada"
                                                 class="max-h-64 rounded-md object-contain bg-black/5">
                                        </a>
                                    <?php elseif ($tipo === 'audio'): ?>
                                        <audio controls preload="metadata" class="w-56 max-w-full">
                                            <source src="<?= htmlspecialchars($urlAnexo) ?>">
                                        </audio>
                                    <?php elseif ($tipo === 'video'): ?>
                                        <video controls preload="metadata" class="max-h-64 rounded-md bg-black max-w-full">
                                            <source src="<?= htmlspecialchars($urlAnexo) ?>">
                                        </video>
                                    <?php elseif ($tipo === 'document'): ?>
                                        <a href="<?= htmlspecialchars($urlAnexo) ?>"
                                           class="inline-flex items-center gap-2 rounded-md bg-black/5 px-3 py-2 text-sm text-gray-800 hover:bg-black/10">
                                            <i class="fa-solid fa-file-lines text-gray-600" aria-hidden="true"></i>
                                            Baixar documento
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($corpo !== '' && $corpo !== 'Anexo'): ?>
                                        <p class="ec-texto<?= in_array($tipo, ['image', 'audio', 'video', 'document'], true) ? ' mt-2' : '' ?>"><?= htmlspecialchars($corpo) ?></p>
                                    <?php elseif ($tipo === 'text'): ?>
                                        <p class="ec-texto"><?= htmlspecialchars($corpo !== '' ? $corpo : (string) $tipo) ?></p>
                                    <?php endif; ?>

                                    <span class="ec-meta-hora">
                                        <?php if ($hora !== ''): ?><span class="ec-hora"><?= htmlspecialchars($hora) ?></span><?php endif; ?>
                                        <span class="ec-ticks-wrap"><?php if ($ticksHtml !== ''): ?><?= $ticksHtml ?><?php endif; ?></span>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div id="ec-painel-contato" aria-hidden="true">
                <div class="ec-contato-hero relative">
                    <button type="button" data-ec-fechar="contato"
                            class="absolute left-3 top-3 inline-flex h-9 w-9 items-center justify-center rounded-full text-white/90 hover:bg-white/15"
                            aria-label="Fechar contato">
                        <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                    </button>
                    <p class="text-sm font-medium text-white/95">Dados do contato</p>
                    <?php
                    $fotoPainel = trim($fotoContatoAberto);
                    $iniciaisPainel = $iniciais($nomeContato);
                    ?>
                    <div class="ec-contato-hero-avatar">
                        <?php if ($fotoPainel !== '' && preg_match('#^https://#i', $fotoPainel)): ?>
                            <img src="<?= htmlspecialchars($fotoPainel) ?>" alt="" referrerpolicy="no-referrer">
                        <?php else: ?>
                            <?= htmlspecialchars($iniciaisPainel) ?>
                        <?php endif; ?>
                    </div>
                    <p class="text-lg font-semibold text-gray-900"><?= htmlspecialchars($nomeContato) ?></p>
                    <p class="text-sm text-gray-600 mt-0.5"><?= htmlspecialchars((string) ($atendimento['contato'] ?? '')) ?></p>
                    <p class="text-xs text-gray-500 mt-1">
                        <?= htmlspecialchars((string) ($atendimento['departamento'] ?? '')) ?>
                        · <?= htmlspecialchars($textoEstadoAtend) ?>
                    </p>
                </div>
                <form method="post" action="<?= URL ?>/admin/educaconnect/configuracao/contato" class="px-4 py-4 space-y-4">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" name="conversa" value="<?= $selecionada ?>">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1" for="ec-contato-nome">Nome na escola</label>
                        <input id="ec-contato-nome" name="nome" required maxlength="160"
                               value="<?= htmlspecialchars((string) ($atendimento['nome'] ?? '')) ?>"
                               class="w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm bg-white focus:ring-2 focus:ring-emerald-600/30 focus:border-emerald-600">
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1" for="ec-contato-mercado">País (ISO)</label>
                            <input id="ec-contato-mercado" name="mercado" required maxlength="2"
                                   value="<?= htmlspecialchars((string) ($atendimento['mercado'] ?? 'BR')) ?>"
                                   class="w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm bg-white focus:ring-2 focus:ring-emerald-600/30 focus:border-emerald-600" placeholder="BR">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1" for="ec-contato-usuario">ID usuário vinculado</label>
                            <input id="ec-contato-usuario" type="number" name="usuario_vinculado"
                                   value="<?= htmlspecialchars((string) ($atendimento['usuario_vinculado'] ?? '')) ?>"
                                   class="w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm bg-white focus:ring-2 focus:ring-emerald-600/30 focus:border-emerald-600"
                                   placeholder="Opcional">
                        </div>
                    </div>
                    <div class="pt-1 flex justify-end">
                        <button type="submit" class="inline-flex items-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 shadow-sm">
                            <i class="fa-solid fa-floppy-disk mr-2" aria-hidden="true"></i>
                            Salvar contato
                        </button>
                    </div>
                </form>
            </div>

            <?php if ($destinos): ?>
                <div id="ec-painel-transferir" aria-hidden="true">
                    <div class="flex items-center gap-3 px-4 py-3 border-b border-gray-200 bg-[#f0f2f5]">
                        <button type="button" data-ec-fechar="transferir"
                                class="inline-flex h-9 w-9 items-center justify-center rounded-full text-gray-600 hover:bg-gray-200"
                                aria-label="Fechar transferência">
                            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                        </button>
                        <p class="text-sm font-semibold text-gray-900">Transferir atendimento</p>
                    </div>
                    <form method="post" action="<?= URL ?>/admin/educaconnect/transferir" class="px-4 py-4 space-y-4">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="conversa" value="<?= $selecionada ?>">
                        <input type="hidden" name="versao" value="<?= (int) $atendimento['versao'] ?>">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1" for="ec-destino">Departamento</label>
                            <select id="ec-destino" name="destino" required class="w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm bg-white">
                                <?php foreach ($destinos as $destino): ?>
                                    <option value="<?= (int) $destino['id'] ?>"><?= htmlspecialchars((string) $destino['nome']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1" for="ec-motivo">Motivo</label>
                            <input id="ec-motivo" name="motivo" required maxlength="255"
                                   class="w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm"
                                   placeholder="Descreva o motivo">
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">
                                Transferir
                            </button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>

            <?php if ($souAtendente): ?>
                <footer id="ec-composer" class="border-t border-gray-200 px-3 py-2">
                    <form id="ec-form-texto" method="post" action="<?= URL ?>/admin/educaconnect/enviar" class="flex items-end gap-2">
                        <input type="hidden" name="conversa" value="<?= $selecionada ?>">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="chave" id="ec-chave-texto" value="<?= bin2hex(random_bytes(16)) ?>">

                        <button type="button" id="ec-btn-anexo"
                                class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-gray-600 hover:bg-gray-200"
                                title="Anexar arquivo" aria-label="Anexar arquivo">
                            <i class="fa-solid fa-paperclip text-lg" aria-hidden="true"></i>
                        </button>
                        <input id="ec-input-anexo" type="file" class="sr-only"
                               accept="image/jpeg,image/png,application/pdf,audio/mpeg,audio/ogg,audio/webm,video/mp4">

                        <div class="flex-1">
                            <label class="sr-only" for="ec-resposta">Mensagem</label>
                            <textarea id="ec-resposta" name="texto" maxlength="4096" rows="1" required
                                      class="w-full max-h-32 resize-none rounded-xl border-0 px-4 py-3 text-sm text-gray-900 shadow-sm focus:ring-2 focus:ring-purple-500"
                                      placeholder="Digite uma mensagem"></textarea>
                        </div>

                        <button type="button" id="ec-btn-mic"
                                class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-gray-600 hover:bg-gray-200"
                                title="Gravar áudio" aria-label="Gravar áudio">
                            <i class="fa-solid fa-microphone text-lg" aria-hidden="true"></i>
                        </button>

                        <button type="submit" id="ec-btn-enviar"
                                class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-primary text-primary hover:opacity-90 shadow-sm"
                                title="Enviar" aria-label="Enviar mensagem">
                            <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                        </button>
                    </form>
                    <p id="ec-status-midia" class="hidden mt-1 px-2 text-xs text-gray-600" role="status"></p>
                </footer>
            <?php elseif (($atendimento['estado'] ?? '') !== 'aguardando'): ?>
                <div id="ec-composer" class="border-t border-gray-200 px-4 py-3 text-center text-sm text-gray-600">
                    Somente o atendente responsável pode responder nesta conversa.
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>

<script <?= \App\Core\CspPolitica::attrNonce() ?>>
(() => {
    const urlAnexo = <?= json_encode(URL . '/admin/educaconnect/enviar/anexo') ?>;
    const urlEnviar = <?= json_encode(URL . '/admin/educaconnect/enviar') ?>;
    const urlTempoReal = <?= json_encode(URL . '/admin/educaconnect/tempo-real') ?>;
    const urlSincronizar = <?= json_encode(URL . '/admin/educaconnect/sincronizar') ?>;
    const conversaId = <?= (int) $selecionada ?>;
    const csrf = <?= json_encode($csrf_token) ?>;
    const podeEnviar = <?= json_encode($souAtendente) ?>;

    const historico = document.getElementById('ec-historico');
    const caixa = document.getElementById('ec-caixa-mensagens') || historico?.parentElement;
    const formTexto = document.getElementById('ec-form-texto');
    const textarea = document.getElementById('ec-resposta');
    const btnEnviar = document.getElementById('ec-btn-enviar');

    function novaChave() {
        const bytes = new Uint8Array(16);
        crypto.getRandomValues(bytes);
        return Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
    }

    function escapar(texto) {
        return String(texto ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function ticksHtml(estado, entrada) {
        if (entrada) return '';
        switch (estado) {
            case 'queued':
            case 'sending':
                return '<i class="fa-regular fa-clock ec-ticks ec-ticks-ok" title="Enviando" aria-label="Enviando"></i>';
            case 'accepted':
            case 'sent':
                return '<i class="fa-solid fa-check ec-ticks ec-ticks-ok" title="Enviada" aria-label="Enviada"></i>';
            case 'delivered':
                return '<i class="fa-solid fa-check-double ec-ticks ec-ticks-ok" title="Entregue" aria-label="Entregue"></i>';
            case 'read':
                return '<i class="fa-solid fa-check-double ec-ticks ec-ticks-lidas" title="Lida" aria-label="Lida"></i>';
            case 'failed':
            case 'unknown':
                return '<i class="fa-solid fa-exclamation ec-ticks ec-ticks-erro" title="Falhou" aria-label="Falhou"></i>';
            default:
                return '';
        }
    }

    function pertoDoFundo() {
        if (!caixa) return true;
        return (caixa.scrollHeight - caixa.scrollTop - caixa.clientHeight) < 96;
    }

    function rolarFundo(forcar = false) {
        if (!caixa) return;
        if (forcar || pertoDoFundo()) caixa.scrollTop = caixa.scrollHeight;
    }

    function ultimoIdMensagem() {
        let max = 0;
        historico?.querySelectorAll('[data-msg-id]').forEach((el) => {
            const id = Number(el.getAttribute('data-msg-id') || 0);
            if (id > max) max = id;
        });
        return max;
    }

    function idsParaEstado() {
        const ids = [];
        historico?.querySelectorAll('.ec-linha-saida[data-msg-id]').forEach((el) => {
            const estado = el.getAttribute('data-estado') || '';
            if (estado === 'read' || estado === 'failed') return;
            ids.push(el.getAttribute('data-msg-id'));
        });
        return ids.slice(-80).join(',');
    }

    function montarLinha(msg) {
        const entrada = msg.direcao === 'entrada';
        const tipo = msg.tipo || 'text';
        const corpo = String(msg.corpo || '');
        const autor = String(msg.autor_nome || '');
        const hora = String(msg.hora || '');
        const anexo = msg.anexo || null;
        let midia = '';
        if (tipo === 'image' && anexo) {
            midia = `<a href="${escapar(anexo)}" target="_blank" rel="noopener" class="block"><img src="${escapar(anexo)}" alt="Imagem enviada" class="max-h-64 rounded-md object-contain bg-black/5"></a>`;
        } else if (tipo === 'audio' && anexo) {
            midia = `<audio controls preload="metadata" class="w-56 max-w-full"><source src="${escapar(anexo)}"></audio>`;
        } else if (tipo === 'video' && anexo) {
            midia = `<video controls preload="metadata" class="max-h-64 rounded-md bg-black max-w-full"><source src="${escapar(anexo)}"></video>`;
        } else if (tipo === 'document' && anexo) {
            midia = `<a href="${escapar(anexo)}" class="inline-flex items-center gap-2 rounded-md bg-black/5 px-3 py-2 text-sm text-gray-800 hover:bg-black/10"><i class="fa-solid fa-file-lines text-gray-600" aria-hidden="true"></i>Baixar documento</a>`;
        }
        const temTexto = corpo !== '' && corpo !== 'Anexo';
        const textoHtml = temTexto
            ? `<p class="ec-texto${midia ? ' mt-2' : ''}">${escapar(corpo)}</p>`
            : (tipo === 'text' ? `<p class="ec-texto">${escapar(corpo || tipo)}</p>` : '');
        const autorHtml = (!entrada && autor !== '') ? `<p class="ec-autor">${escapar(autor)}</p>` : '';
        const ticks = ticksHtml(msg.estado || '', entrada);
        const linha = document.createElement('div');
        linha.className = 'ec-linha ' + (entrada ? 'ec-linha-entrada' : 'ec-linha-saida');
        linha.setAttribute('data-msg-id', String(msg.id));
        linha.setAttribute('data-estado', String(msg.estado || ''));
        linha.innerHTML = `<div class="ec-bolha">${autorHtml}${midia}${textoHtml}<span class="ec-meta-hora">${hora ? `<span class="ec-hora">${escapar(hora)}</span>` : ''}<span class="ec-ticks-wrap">${ticks}</span></span></div>`;
        return linha;
    }

    function inserirMensagem(msg, forcarScroll = false) {
        if (!historico || !msg?.id) return;
        if (historico.querySelector(`[data-msg-id="${msg.id}"]`)) {
            atualizarEstado(msg.id, msg.estado || '');
            return;
        }
        historico.querySelector('.ec-vazio')?.remove();
        historico.appendChild(montarLinha(msg));
        rolarFundo(forcarScroll);
    }

    function atualizarEstado(id, estado) {
        const el = historico?.querySelector(`[data-msg-id="${id}"]`);
        if (!el || !estado) return;
        if (el.getAttribute('data-estado') === estado) return;
        el.setAttribute('data-estado', estado);
        const wrap = el.querySelector('.ec-ticks-wrap');
        if (wrap) wrap.innerHTML = ticksHtml(estado, el.classList.contains('ec-linha-entrada'));
    }

    function setEnviando(ativo) {
        enviandoTexto = ativo;
        if (btnEnviar) {
            btnEnviar.disabled = ativo;
            btnEnviar.classList.toggle('opacity-60', ativo);
            btnEnviar.classList.toggle('pointer-events-none', ativo);
        }
        if (textarea) {
            if (ativo) textarea.setAttribute('readonly', 'readonly');
            else textarea.removeAttribute('readonly');
        }
    }

    let enviandoTexto = false;
    let enviandoAnexo = false;
    formTexto?.addEventListener('submit', async (evento) => {
        evento.preventDefault();
        if (!podeEnviar || !conversaId || enviandoTexto || enviandoAnexo) return;
        const texto = (textarea?.value || '').trim();
        if (!texto) return;
        const chaveEl = document.getElementById('ec-chave-texto');
        const chave = novaChave();
        if (chaveEl) chaveEl.value = chave;
        setEnviando(true);
        const dados = new FormData(formTexto);
        dados.set('chave', chave);
        dados.set('texto', texto);
        try {
            const resposta = await fetch(urlEnviar, {
                method: 'POST',
                body: dados,
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const json = await resposta.json().catch(() => ({}));
            if (!resposta.ok || json.erro) {
                throw new Error(json.erro || 'Não foi possível enviar.');
            }
            if (textarea) {
                textarea.value = '';
                textarea.style.height = 'auto';
            }
            if (json.mensagem) inserirMensagem(json.mensagem, true);
            else await atualizar(true);
        } catch (e) {
            statusMidia(e.message || 'Falha no envio.', true);
        } finally {
            setEnviando(false);
            textarea?.focus();
        }
    });

    document.querySelector('#ec-nova-conversa form')?.addEventListener('submit', (evento) => {
        const form = evento.currentTarget;
        if (form.dataset.enviando === '1') {
            evento.preventDefault();
            return;
        }
        form.dataset.enviando = '1';
        encerrado = true;
        form.querySelectorAll('button[type="submit"]').forEach((b) => {
            b.disabled = true;
            b.classList.add('opacity-60');
        });
    });

    function statusMidia(texto, erro = false) {
        const el = document.getElementById('ec-status-midia');
        if (!el) return;
        if (!texto) {
            el.classList.add('hidden');
            el.textContent = '';
            return;
        }
        el.textContent = texto;
        el.classList.toggle('text-red-600', erro);
        el.classList.toggle('text-gray-600', !erro);
        el.classList.remove('hidden');
    }

    async function enviarAnexo(arquivo, opcoes = {}) {
        if (!podeEnviar || !conversaId || !arquivo || enviandoAnexo || enviandoTexto) return;
        enviandoAnexo = true;
        const dados = new FormData();
        dados.append('_token', csrf);
        dados.append('conversa', String(conversaId));
        dados.append('chave', novaChave());
        dados.append('arquivo', arquivo, arquivo.name || 'anexo');
        if (opcoes.ptt) dados.append('ptt', '1');
        statusMidia(opcoes.ptt ? 'Enviando áudio…' : 'Enviando anexo…');
        try {
            const resposta = await fetch(urlAnexo, {
                method: 'POST',
                body: dados,
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const json = await resposta.json().catch(() => ({}));
            if (!resposta.ok || json.erro) {
                throw new Error(json.erro || 'Não foi possível enviar o anexo.');
            }
            statusMidia('');
            if (json.mensagem) inserirMensagem(json.mensagem, true);
            else await atualizar(true);
        } catch (e) {
            statusMidia(e.message || 'Falha no envio.', true);
        } finally {
            enviandoAnexo = false;
        }
    }

    const inputAnexo = document.getElementById('ec-input-anexo');
    document.getElementById('ec-btn-anexo')?.addEventListener('click', () => {
        if (!podeEnviar || enviandoAnexo || enviandoTexto) return;
        inputAnexo?.click();
    });
    inputAnexo?.addEventListener('change', () => {
        const arquivo = inputAnexo.files?.[0];
        if (arquivo) enviarAnexo(arquivo);
        inputAnexo.value = '';
    });

    textarea?.addEventListener('keydown', (evento) => {
        if (evento.key === 'Enter' && !evento.shiftKey) {
            evento.preventDefault();
            formTexto?.requestSubmit();
        }
    });
    textarea?.addEventListener('input', () => {
        textarea.style.height = 'auto';
        textarea.style.height = Math.min(textarea.scrollHeight, 128) + 'px';
    });

    const btnMic = document.getElementById('ec-btn-mic');
    let gravando = false;
    let recorder = null;
    let chunks = [];
    let stream = null;

    async function pararGravacao() {
        if (!recorder) return;
        return new Promise((resolve) => {
            recorder.addEventListener('stop', () => resolve(), { once: true });
            recorder.stop();
            stream?.getTracks().forEach((t) => t.stop());
        });
    }

    btnMic?.addEventListener('click', async () => {
        if (!podeEnviar) return;
        if (gravando) {
            gravando = false;
            btnMic.classList.remove('bg-red-100', 'text-red-700');
            btnMic.innerHTML = '<i class="fa-solid fa-microphone text-lg" aria-hidden="true"></i>';
            await pararGravacao();
            const tipo = recorder?.mimeType || 'audio/webm';
            const blob = new Blob(chunks, { type: tipo });
            chunks = [];
            recorder = null;
            stream = null;
            if (blob.size < 1) {
                statusMidia('Gravação vazia.', true);
                return;
            }
            const ext = tipo.includes('ogg') ? 'ogg' : 'webm';
            await enviarAnexo(new File([blob], 'audio.' + ext, { type: tipo.split(';')[0] }), { ptt: true });
            return;
        }
        if (!window.isSecureContext && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
            statusMidia('Áudio exige HTTPS (ou localhost).', true);
            return;
        }
        if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) {
            statusMidia('Este navegador não grava áudio.', true);
            return;
        }
        try {
            stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            const preferidos = ['audio/ogg;codecs=opus', 'audio/webm;codecs=opus', 'audio/webm'];
            const mime = preferidos.find((t) => window.MediaRecorder?.isTypeSupported?.(t)) || '';
            chunks = [];
            recorder = mime ? new MediaRecorder(stream, { mimeType: mime }) : new MediaRecorder(stream);
            recorder.ondataavailable = (e) => { if (e.data?.size) chunks.push(e.data); };
            recorder.start();
            gravando = true;
            btnMic.classList.add('bg-red-100', 'text-red-700');
            btnMic.innerHTML = '<i class="fa-solid fa-stop text-lg" aria-hidden="true"></i>';
            statusMidia('Gravando… toque novamente para enviar.');
        } catch {
            statusMidia('Permita o microfone no navegador para gravar.', true);
            stream?.getTracks().forEach((t) => t.stop());
            stream = null;
        }
    });

    function painel(nome) {
        return document.getElementById('ec-painel-' + nome);
    }
    function abrirPainel(nome) {
        ['contato', 'transferir'].forEach((id) => {
            const el = painel(id);
            if (!el) return;
            const aberto = id === nome;
            el.classList.toggle('ec-painel-aberto', aberto);
            el.setAttribute('aria-hidden', aberto ? 'false' : 'true');
        });
    }
    function fecharPaineis() {
        ['contato', 'transferir'].forEach((id) => {
            const el = painel(id);
            if (!el) return;
            el.classList.remove('ec-painel-aberto');
            el.setAttribute('aria-hidden', 'true');
        });
    }
    document.querySelectorAll('[data-ec-painel]').forEach((botao) => {
        botao.addEventListener('click', () => {
            abrirPainel(botao.getAttribute('data-ec-painel'));
        });
    });
    document.querySelectorAll('[data-ec-fechar]').forEach((botao) => {
        botao.addEventListener('click', () => {
            fecharPaineis();
        });
    });

    document.getElementById('ec-shell')?.addEventListener('click', (evento) => {
        if (evento.target.closest('#ec-btn-nova')) {
            document.getElementById('ec-nova-conversa')?.classList.toggle('hidden');
            document.getElementById('ec-novo-tel')?.focus();
        }
        if (evento.target.closest('#ec-btn-nova-cancelar')) {
            document.getElementById('ec-nova-conversa')?.classList.add('hidden');
        }
    });

    rolarFundo(true);

    let ocupado = false, repetir = false, encerrado = false, socket, timer;
    async function atualizar(forcarScroll = false) {
        if (encerrado || enviandoTexto || enviandoAnexo || document.hidden) return;
        if (ocupado) { repetir = true; return; }
        ocupado = true;
        try {
            const params = new URLSearchParams();
            if (conversaId > 0) {
                params.set('conversa', String(conversaId));
                params.set('depois', String(ultimoIdMensagem()));
                const ids = idsParaEstado();
                if (ids) params.set('ids', ids);
            }
            const resposta = await fetch(urlSincronizar + '?' + params.toString(), {
                cache: 'no-store',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            });
            if (!resposta.ok) return;
            const dados = await resposta.json();
            const manterFundo = forcarScroll || pertoDoFundo();
            (dados.mensagens || []).forEach((msg) => inserirMensagem(msg, false));
            (dados.estados || []).forEach((item) => atualizarEstado(item.id, item.estado));
            if (manterFundo) rolarFundo(true);
        } catch { /* próxima rodada recupera */ }
        finally {
            ocupado = false;
            if (repetir && !encerrado && !enviandoTexto) {
                repetir = false;
                atualizar();
            }
        }
    }

    let comWebsocket = false;
    async function conectar() {
        if (encerrado) return;
        try {
            const resposta = await fetch(urlTempoReal, { cache: 'no-store' });
            const acesso = await resposta.json();
            if (!acesso.ticket || !acesso.url) return;
            socket = new WebSocket(acesso.url);
            socket.onopen = () => {
                comWebsocket = true;
                socket.send(acesso.ticket);
            };
            socket.onmessage = () => atualizar();
            socket.onclose = () => {
                comWebsocket = false;
                if (!encerrado) timer = setTimeout(conectar, 3000);
            };
        } catch {
            comWebsocket = false;
            if (!encerrado) timer = setTimeout(conectar, 5000);
        }
    }
    conectar();
    const consulta = setInterval(() => {
        if (document.hidden || comWebsocket) return;
        atualizar();
    }, 3000);
    const consultaReserva = setInterval(() => {
        if (!document.hidden && comWebsocket) atualizar();
    }, 20000);
    window.addEventListener('pagehide', () => {
        encerrado = true;
        clearTimeout(timer);
        clearInterval(consulta);
        clearInterval(consultaReserva);
        socket?.close();
        stream?.getTracks().forEach((t) => t.stop());
    });
})();
</script>
