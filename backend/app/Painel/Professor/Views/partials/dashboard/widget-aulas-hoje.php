<?php
require __DIR__ . '/_helpers.php';

$atalho_meta = [
    'titulo' => 'Aulas de hoje',
    'texto' => 'Veja a grade e os horários do dia.',
    'cta' => 'Abrir grade →',
    'href' => '/professor/grade-horaria',
    'borda' => 'border-sky-500',
    'bg_icone' => 'bg-sky-100',
    'cor_icone' => 'text-sky-600',
    'cor_cta' => 'text-sky-600',
    'icone' => 'fa-solid fa-chalkboard',
];
include __DIR__ . '/widget-atalho.php';
