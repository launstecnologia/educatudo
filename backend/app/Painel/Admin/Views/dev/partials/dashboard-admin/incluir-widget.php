<?php
use App\Dominio\Escola\Services\MontagemDashboardService;

$chave = (string) ($widget_chave ?? '');
if ($chave === '') {
    return;
}

if (MontagemDashboardService::ehAtalhoAdmin($chave)) {
    $atalho_meta = MontagemDashboardService::metaAtalhoAdmin($chave);
    include __DIR__ . '/widget-atalho.php';
    return;
}

include __DIR__ . '/widget-bloco.php';
