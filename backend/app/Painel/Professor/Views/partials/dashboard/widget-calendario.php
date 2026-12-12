<?php
require __DIR__ . '/_helpers.php';

$atalho_meta = [
    'titulo' => 'Calendário escolar',
    'texto' => 'Datas letivas e informações do calendário.',
    'cta' => 'Abrir calendário →',
    'href' => '/professor/calendario-letivo',
    'borda' => 'border-indigo-500',
    'bg_icone' => 'bg-indigo-100',
    'cor_icone' => 'text-indigo-600',
    'cor_cta' => 'text-indigo-600',
    'icone' => 'fa-regular fa-calendar',
];
include __DIR__ . '/widget-atalho.php';
