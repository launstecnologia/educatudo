<?php

/**
 * Esteira de Matrícula — expira reservas de vaga e termos não assinados no prazo, liberando a vaga.
 * Recomendado a cada hora:
 *   0 * * * * php /path/to/backend/cron/matricula_reservas_expirar.php
 */

$basePath = dirname(__DIR__);
date_default_timezone_set('America/Sao_Paulo');

require_once $basePath . '/vendor/autoload.php';
require_once $basePath . '/config/app.php';
require_once $basePath . '/app/Core/Database.php';
require_once $basePath . '/app/Core/cron_multi_tenant_helper.php';

CronMultiTenantHelper::run(function (?int $escolaId) {
    $db = \Database::getInstance();
    $existe = $db->fetch(
        "SELECT COUNT(*) AS total FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'matricula_processos' AND COLUMN_NAME = 'fluxo'"
    );
    if ((int) ($existe['total'] ?? 0) === 0) {
        return;
    }

    require_once __DIR__ . '/../app/Core/LayoutHelper.php';
    if (!LayoutHelper::isModuleEnabled('processo_matricula')) {
        return;
    }

    try {
        $r = (new \App\Modulos\Matricula\Services\MatriculaEsteiraService($db))->expirarReservas();
        if ($r['expiradas'] > 0 || $r['assinaturas_expiradas'] > 0) {
            error_log('matricula_reservas_expirar escola=' . ($escolaId ?? 0)
                . ' reservas=' . $r['expiradas'] . ' assinaturas=' . $r['assinaturas_expiradas']);
        }
    } catch (Throwable $e) {
        error_log('matricula_reservas_expirar: ' . $e->getMessage());
    }
});
