<?php
/**
 * Cron: App Educa — copia a fila de push dos responsáveis (tenant) para as notificações da conta (MASTER)
 * e envia o FCM pendente. Idempotente: pode rodar a cada minuto.
 * Recomendado: * * * * * /usr/bin/php /caminho/projeto/backend/cron/app_educa_push_sincronizar.php >> /caminho/projeto/backend/storage/logs/cron_app_educa_push.log 2>&1
 *
 * Só toca em escolas com o App Educa disponível (master autoriza + escola habilita).
 * Não itera tenants com CronMultiTenantHelper: o serviço abre cada escola sozinho.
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
    @file_put_contents($basePath . '/storage/logs/cron_app_educa_push.log', $linha, FILE_APPEND);
    echo $linha;
};

try {
    $servico = new \App\Modulos\AppEduca\Services\AppEducaPushService();
    $sincronizadas = $servico->sincronizarTodas();
    $envio = $servico->enviarPendentes();
    $log('escolas=' . count($sincronizadas) . ' sync=' . json_encode($sincronizadas, JSON_UNESCAPED_UNICODE) . ' envio=' . json_encode($envio));
} catch (\Throwable $e) {
    $log('ERRO: ' . $e->getMessage());
    exit(1);
}
