<?php
/**
 * Inclui um widget do dashboard pelo $widget_chave.
 */
use App\Dominio\Escola\Services\MontagemDashboardService;

$chave = (string) ($widget_chave ?? '');
if ($chave === '') {
    return;
}

$partialMap = [
    'slider' => 'widget-slider.php',
    'exercicios' => 'widget-exercicios.php',
    'redacoes' => 'widget-redacoes.php',
    'chat_ia' => 'widget-chat-ia.php',
    'media_acertos' => 'widget-media-acertos.php',
    'jornadas_abertas' => 'widget-jornadas-abertas.php',
    'mural' => 'widget-mural.php',
    'resultados' => 'widget-resultados.php',
    'jornada_redacao' => 'widget-jornada-redacao.php',
    'provas_para_fazer' => 'widget-provas-para-fazer.php',
    'aulas_online' => 'widget-aulas-online.php',
    'jornadas_ativas' => 'widget-jornadas-ativas.php',
    'agenda' => 'widget-agenda.php',
    'destaque_mural' => 'widget-destaque-mural.php',
    'minicursos_andamento' => 'widget-minicursos-andamento.php',
];

$file = $partialMap[$chave] ?? null;
if ($file === null && MontagemDashboardService::ehAtalhoAluno($chave)) {
    $file = 'widget-atalho.php';
}
if ($file === null || !is_file(__DIR__ . '/' . $file)) {
    return;
}

include __DIR__ . '/' . $file;
