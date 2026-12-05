<?php
/**
 * Cron: App Educa — LGPD. Executa exclusões de conta vencidas (após a carência),
 * expira convites e códigos e expurga registros antigos (sessões, notificações, auditoria).
 * Recomendado: diariamente às 03:30
 * 30 3 * * * /usr/bin/php /caminho/projeto/backend/cron/app_educa_lgpd_expurgo.php >> /caminho/projeto/backend/storage/logs/cron_app_educa_lgpd.log 2>&1
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Somente CLI.');
}

$basePath = dirname(__DIR__);
date_default_timezone_set('America/Sao_Paulo');

require_once $basePath . '/vendor/autoload.php';
require_once $basePath . '/config/app.php';

$log = static function (string $msg) use ($basePath): void {
    $linha = '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
    @file_put_contents($basePath . '/storage/logs/cron_app_educa_lgpd.log', $linha, FILE_APPEND);
    echo $linha;
};

try {
    $lgpd = new \App\Modulos\AppEduca\Services\AppEducaLgpdService();
    $excluidas = $lgpd->executarVencidas();
    $retencao = $lgpd->expurgarRetencao();
    $convites = (new \App\Modulos\AppEduca\Models\AppEducaConviteModel())->marcarExpirados();
    $log('contas_excluidas=' . $excluidas . ' retencao=' . json_encode($retencao) . ' convites_expirados=' . $convites);
} catch (\Throwable $e) {
    $log('ERRO: ' . $e->getMessage());
    exit(1);
}
