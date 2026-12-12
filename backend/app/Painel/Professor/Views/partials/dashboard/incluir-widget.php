<?php
use App\Dominio\Escola\Services\MontagemDashboardService;

$chave = (string) ($widget_chave ?? '');
if ($chave === '') {
    return;
}

$mapa = [
    'resumo' => 'widget-resumo.php',
    'jornadas_recentes' => 'widget-jornadas-recentes.php',
    'provas' => 'widget-provas.php',
    'calendario' => 'widget-calendario.php',
    'aulas_hoje' => 'widget-aulas-hoje.php',
    'desempenho' => 'widget-desempenho.php',
];

$arquivo = $mapa[$chave] ?? null;
if ($arquivo === null && MontagemDashboardService::ehAtalhoProfessor($chave)) {
    $arquivo = 'widget-atalho.php';
}
if ($arquivo === null || !is_file(__DIR__ . '/' . $arquivo)) {
    return;
}

include __DIR__ . '/' . $arquivo;
