<?php

/**
 * Publica agendamentos e envia o aviso do EducaClub.
 * A cada 5 minutos: php backend/cron/educaclub_fila.php
 */

$autoload = __DIR__ . '/../vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}

require_once __DIR__ . '/../app/Core/cron_multi_tenant_helper.php';

CronMultiTenantHelper::run(function (?int $escolaId) {
    $db = \Database::getInstance();
    $existe = $db->fetch(
        'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
        ['educaclub_fila']
    );
    if (!$existe) {
        return;
    }
    \App\Core\LayoutHelper::invalidateCache();
    $modulo = $db->fetch(
        "SELECT config_value FROM config_layout WHERE config_key = 'module_educaclub' LIMIT 1"
    );
    if ((string) ($modulo['config_value'] ?? '0') !== '1') {
        return;
    }
    $servico = new \App\Modulos\EducaClub\Services\EducaClubNotificacaoService($db);
    $servico->publicarAgendadas();
    $servico->processarFila();
    $servico->processarAvisos();
    (new \App\Modulos\EducaClub\Services\EducaClubStoryService($db))->expirar();
    $config = $db->fetch('SELECT max_video_segundos FROM educaclub_configuracoes ORDER BY id ASC LIMIT 1');
    (new \App\Modulos\EducaClub\Services\EducaClubMidiaService())->processarVideos(
        $db,
        (int) ($config['max_video_segundos'] ?? 180)
    );
});
