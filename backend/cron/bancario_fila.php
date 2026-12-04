<?php

/**
 * Fila do núcleo bancário. Recupera lease expirado e processa sinais de webhook
 * só no sandbox, com consulta autenticada. Não quita mensalidade e não altera o EducaShop.
 *
 *   php backend/cron/bancario_fila.php
 */

require_once __DIR__ . '/../app/Core/cron_multi_tenant_helper.php';

use App\Modulos\Bancario\Servicos\ConsumidorFilaBancaria;
use App\Modulos\Bancario\Servicos\ProcessadorFilaWebhook;

CronMultiTenantHelper::run(function (?int $escolaId) {
    $db = \Database::getInstance();
    $tableCheck = $db->fetch(
        'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
        ['bancario_fila']
    );
    if (!$tableCheck) {
        return 0;
    }
    $pdo = $db->getPdo();
    return (new ConsumidorFilaBancaria())->recuperar($pdo)
        + (new ProcessadorFilaWebhook())->processarSandbox($pdo, $escolaId);
});
