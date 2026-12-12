<?php
require __DIR__ . '/_helpers.php';

$atalho_meta = [
    'titulo' => 'Desempenho das turmas',
    'texto' => 'Acompanhe andamento e resultados das jornadas.',
    'cta' => 'Ver relatório →',
    'href' => '/professor/jornadas/relatorio',
    'borda' => 'border-violet-500',
    'bg_icone' => 'bg-violet-100',
    'cor_icone' => 'text-violet-600',
    'cor_cta' => 'text-violet-600',
    'icone' => 'fa-solid fa-chart-line',
];
include __DIR__ . '/widget-atalho.php';
