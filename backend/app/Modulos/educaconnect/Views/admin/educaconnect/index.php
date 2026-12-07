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
$ecContatos = is_array($ec_contatos ?? null) ? $ec_contatos : [];
$ecAba = (string) ($ec_aba ?? 'todos');
$ecContadores = is_array($ec_contadores ?? null) ? $ec_contadores : ['meus' => 0, 'fila' => 0, 'todos' => 0];
$ec_pode_assumir = !empty($ec_pode_assumir);
$ec_pode_enviar = !empty($ec_pode_enviar);
$ec_pode_transferir = !empty($ec_pode_transferir);
$ec_canal_ok = !empty($ec_canal_ok);

include __DIR__ . '/_helpers.php';

$souAtendente = $chatAberto && (int) ($atendimento['atendente_id'] ?? 0) === $usuarioId;
$nomeContato = $chatAberto
    ? (string) (($atendimento['nome'] ?? '') !== '' ? $atendimento['nome'] : ($atendimento['contato'] ?? 'Contato'))
    : '';
$fotoContatoAberto = $chatAberto ? trim((string) ($atendimento['foto_url'] ?? '')) : '';
[$textoEstadoAtend, $classeEstadoAtend] = $chatAberto
    ? $ecRotuloEstado((string) $atendimento['estado'])
    : ['', ''];

$page_header_title = 'EducaConnect';
$page_header_subtitle = 'Central de atendimento WhatsApp';
$page_header_icon = 'fa-solid fa-comments';
ob_start();
?>
<a href="<?= URL ?>/admin/educaconnect/custos"
   class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
    <i class="fa-solid fa-chart-pie mr-2 text-gray-500" aria-hidden="true"></i>
    Consumo
</a>
<a href="<?= URL ?>/admin/educaconnect/configuracao"
   class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
    <i class="fa-solid fa-gear mr-2 text-gray-500" aria-hidden="true"></i>
    Configurações
</a>
<?php
$page_header_actions = ob_get_clean();
include \App\Core\ViewPaths::adminPartial('page_header_list.php');

$flash_message = (string) ($flash['message'] ?? '');
$flash_status = $flash_message === '' ? '' : ((($flash['type'] ?? '') === 'error') ? 'error' : 'success');
include \App\Core\ViewPaths::adminPartial('flash_message.php');
$ec_nav = 'atendimentos';
include __DIR__ . '/_nav.php';
?>

<style <?= \App\Core\CspPolitica::attrNonce() ?>>
#ec-shell {
    display: flex;
    height: calc(100vh - 11rem);
    min-height: 28rem;
    width: 100%;
    overflow: hidden;
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 0.75rem;
}
.ec-col { display: flex; flex-direction: column; min-width: 0; min-height: 0; }
.ec-col-topo {
    flex-shrink: 0;
    padding: 0.75rem 1rem;
    border-bottom: 1px solid #e5e7eb;
    background: #f9fafb;
}
.ec-col-scroll { flex: 1 1 auto; overflow-y: auto; min-height: 0; }
#ec-lista-ul:has(.ec-lista-vazia) { min-height: 100%; display: flex; }
.ec-lista-vazia {
    flex: 1;
    width: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 2rem 1.25rem;
    list-style: none;
}
.ec-lista-vazia i {
    display: block;
    font-size: 1.875rem;
    line-height: 1;
    color: #d1d5db;
    margin: 0 0 0.75rem;
}
.ec-lista-vazia-titulo {
    margin: 0;
    max-width: 14rem;
    font-size: 0.875rem;
    font-weight: 600;
    line-height: 1.35;
    color: #374151;
    text-align: center;
}
.ec-lista-vazia-texto {
    margin: 0.35rem 0 0;
    max-width: 13rem;
    font-size: 0.75rem;
    line-height: 1.4;
    color: #6b7280;
    text-align: center;
}
.ec-col-lista {
    width: 100%;
    border-right: 1px solid #e5e7eb;
    background: #fff;
}
.ec-col-chat { display: none; flex: 1 1 auto; background: #fff; }
.ec-col-contato {
    display: none;
    width: 100%;
    border-left: 1px solid #e5e7eb;
    background: #fff;
}
.ec-chat-fundo { background: #f3f4f6; }
.ec-card-ativa { box-shadow: inset 3px 0 0 var(--color-primary, #4f46e5); }
.ec-linha { display: block; width: 100%; margin: 0 0 0.4rem; overflow: hidden; }
.ec-bolha {
    display: inline-block; float: left; clear: both; max-width: 75%;
    padding: 0.35rem 0.55rem 0.25rem; border-radius: 0.55rem 0.55rem 0.55rem 0.15rem;
    box-shadow: 0 1px 0.5px rgba(11, 20, 26, 0.08); background: #fff;
}
.ec-linha-saida .ec-bolha {
    float: right; background: #dcfce7;
    border-radius: 0.55rem 0.55rem 0.15rem 0.55rem;
}
.ec-autor { font-size: 0.75rem; font-weight: 600; color: #047857; margin: 0 0 0.1rem; }
.ec-texto {
    margin: 0; font-size: 0.875rem; line-height: 1.35; color: #111827;
    white-space: pre-wrap; overflow-wrap: anywhere; word-break: break-word;
}
.ec-meta-hora {
    display: flex; align-items: center; justify-content: flex-end; gap: 0.2rem;
    margin: 0.15rem 0 0; float: right; margin-left: 0.55rem;
    font-size: 0.68rem; color: #6b7280; white-space: nowrap;
}
.ec-editada { font-style: italic; }
.ec-btn-editar {
    border: 0; background: transparent; color: #6b7280; padding: 0 0.1rem;
    line-height: 1; cursor: pointer;
}
.ec-btn-editar:hover { color: #111827; }
.ec-ticks { font-size: 0.78rem; }
.ec-ticks-ok { color: #6b7280; }
.ec-ticks-lidas { color: #0ea5e9; }
.ec-ticks-erro { color: #dc2626; }
.ec-linha-sistema { text-align: center; margin: 0.6rem 0; }
.ec-sistema {
    display: inline-block; max-width: 90%;
    font-size: 0.72rem; color: #6b7280; background: #fff;
    border: 1px solid #e5e7eb; border-radius: 9999px; padding: 0.2rem 0.75rem;
}
.ec-linha-nota { margin: 0.5rem 0; }
.ec-nota {
    width: 100%; box-sizing: border-box;
    background: #fef9c3; border: 1px solid #fde68a;
    border-radius: 0.65rem; padding: 0.55rem 0.75rem;
}
.ec-nota-titulo { font-size: 0.72rem; font-weight: 700; color: #a16207; margin: 0 0 0.2rem; }
.ec-modo-ativo { background: #e5e7eb; color: #111827; }
.ec-modo-nota-ativo #ec-composer { background: #fffbeb; }
.ec-contato-recolhido .ec-col-contato { display: none !important; }
@media (min-width: 1024px) {
    .ec-col-lista { width: 20rem; max-width: 20rem; flex: 0 0 20rem; }
    .ec-col-chat { display: flex; }
    .ec-col-contato { display: flex; width: 20rem; max-width: 20rem; flex: 0 0 20rem; }
}
@media (max-width: 1023px) {
    <?php if ($chatAberto): ?>
    .ec-col-lista { display: none; }
    .ec-col-chat { display: flex; }
    .ec-shell-contato .ec-col-chat { display: none; }
    .ec-shell-contato .ec-col-contato { display: flex; }
    <?php endif; ?>
}
</style>

<div id="ec-shell" class="<?= $chatAberto ? '' : '' ?>" data-aba="<?= htmlspecialchars($ecAba) ?>" data-conversa="<?= (int) $selecionada ?>">
    <?php include __DIR__ . '/_lista.php'; ?>
    <?php include __DIR__ . '/_chat.php'; ?>
    <?php include __DIR__ . '/_contato.php'; ?>
</div>

<script <?= \App\Core\CspPolitica::attrNonce() ?>>
window.EC_CFG = {
    urlBase: <?= json_encode(URL . '/admin/educaconnect') ?>,
    urlAnexo: <?= json_encode(URL . '/admin/educaconnect/enviar/anexo') ?>,
    urlEnviar: <?= json_encode(URL . '/admin/educaconnect/enviar') ?>,
    urlEditar: <?= json_encode(URL . '/admin/educaconnect/editar') ?>,
    urlNota: <?= json_encode(URL . '/admin/educaconnect/nota') ?>,
    urlLer: <?= json_encode(URL . '/admin/educaconnect/ler') ?>,
    urlTempoReal: <?= json_encode(URL . '/admin/educaconnect/tempo-real') ?>,
    urlSincronizar: <?= json_encode(URL . '/admin/educaconnect/sincronizar') ?>,
    urlRespostas: <?= json_encode(URL . '/admin/educaconnect/respostas-rapidas') ?>,
    conversaId: <?= (int) $selecionada ?>,
    aba: <?= json_encode($ecAba) ?>,
    csrf: <?= json_encode($csrf_token) ?>,
    podeEnviar: <?= json_encode($souAtendente && $ec_pode_enviar) ?>,
    usuarioId: <?= (int) $usuarioId ?>
};
</script>
<script src="<?= URL ?>/static/js/educaconnect/app.js?v=9" <?= \App\Core\CspPolitica::attrNonce() ?> defer></script>
