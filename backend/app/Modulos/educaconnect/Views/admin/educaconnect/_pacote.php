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

ob_start();
include __DIR__ . '/_lista.php';
$htmlLista = ob_get_clean();
ob_start();
include __DIR__ . '/_chat.php';
$htmlChat = ob_get_clean();
ob_start();
include __DIR__ . '/_contato.php';
$htmlContato = ob_get_clean();

return [
    'aba' => $ecAba,
    'conversaId' => $selecionada,
    'podeEnviar' => $souAtendente && $ec_pode_enviar,
    'htmlLista' => $htmlLista,
    'htmlChat' => $htmlChat,
    'htmlContato' => $htmlContato,
];
