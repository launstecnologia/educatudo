<?php
$page_header_title = 'Stories';
$page_header_subtitle = 'Some do feed dos responsáveis quando o prazo acaba. O arquivo permanece na escola.';
$page_header_icon = 'fa-solid fa-circle';
$page_header_actions = '<a href="' . URL . '/admin/educaclub" class="text-sm text-gray-600">← Voltar</a>';
include \App\Core\ViewPaths::adminPartial('page_header_list.php');
$titulo_form = 'Novo story';
$acao_form = URL . '/admin/educaclub/stories';
$um_arquivo = true;
include __DIR__ . '/../compartilhado/form_midia.php';
