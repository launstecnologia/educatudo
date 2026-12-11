<?php

/**
 * Data de corte do lançamento (decisões 24 e 28 do Item 2).
 * Uma vez por dia (sugestão 7h): lembrete ao professor 2 dias antes do corte, com o que falta;
 * na primeira execução depois da migração, o aviso à coordenação e à direção.
 *   0 7 * * *  php /path/to/backend/cron/prazo_lancamento.php
 */

require_once __DIR__ . '/../app/Core/cron_multi_tenant_helper.php';

CronMultiTenantHelper::run(function (?int $escolaId) {
    $db = \Database::getInstance();
    $coluna = $db->fetch(
        "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ano_letivo_periodos' AND COLUMN_NAME = 'prazo_lancamento'"
    );
    // Escopo do Item 2: só a escola com o padrão Educa tem data de corte e lembrete.
    if (!$coluna || !\App\Core\PadraoEduca::ativo()) {
        return;
    }
    $svc = new \App\Modulos\Fechamento\Services\LembretePrazoService();
    $hoje = date('Y-m-d');
    try {
        $svc->avisarDeploy($hoje);
    } catch (Throwable $e) {
        error_log('prazo_lancamento aviso: ' . $e->getMessage());
    }
    try {
        $svc->lembrar($hoje);
    } catch (Throwable $e) {
        error_log('prazo_lancamento lembrete: ' . $e->getMessage());
    }
});
