<?php

use App\Core\Database;
use App\Core\DatabaseManager;
use App\Modulos\EducaConnect\Services\CanalQrTesteService;
use App\Modulos\EducaConnect\Services\IntegracaoMetaService as Meta;
use App\Modulos\EducaConnect\Services\OperacaoService;
use App\Modulos\EducaConnect\Services\RespostaService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/vendor/autoload.php';
$configApp = require dirname(__DIR__) . '/config/app.php';
$configApp = is_array($configApp) ? $configApp : [];

$master = Database::createMasterPdo();
$conexoes = new DatabaseManager($master);
$ativos = $master->query("SELECT a.escola_id,a.identificador FROM ec_ativos a JOIN escolas e ON e.id=a.escola_id AND e.ativo=1 WHERE a.tipo='numero' AND a.ativo=1");
foreach ($ativos as $ativo) {
    try {
        $tenant = $conexoes->getConnectionForTenant((int) $ativo['escola_id'])->getPdo();
        $servico = new RespostaService($tenant, $configApp);
        $credencial = $master->prepare("SELECT a.credencial_cifrada FROM ec_ativos a JOIN escolas e ON e.id=a.escola_id AND e.ativo=1 WHERE a.identificador=? AND a.tipo='numero' AND a.escola_id=? AND a.ativo=1");
        for ($i = 0; $i < 50; ++$i) {
            if ((string) $tenant->query("SELECT config_value FROM config_layout WHERE config_key='module_educaconnect'")->fetchColumn() !== '1') {
                break;
            }
            $credencial->execute([$ativo['identificador'], $ativo['escola_id']]);
            $valor = $credencial->fetchColumn();
            if (!$valor || !$servico->despachar($ativo['identificador'], Meta::decifrar($valor), new Meta())) {
                break;
            }
        }
    } catch (\Throwable $erro) {
        error_log('EducaConnect: falha no processamento do número para escola ' . (int) $ativo['escola_id']);
    }
}

$slugEscola = $master->prepare('SELECT slug FROM escolas WHERE id=? AND ativo=1 LIMIT 1');
foreach (CanalQrTesteService::todosAtivos() as $canal) {
    try {
        $escola = $canal->escolaId();
        $tenant = $conexoes->getConnectionForTenant($escola)->getPdo();
        $slugEscola->execute([$escola]);
        $slug = (string) ($slugEscola->fetchColumn() ?: '');
        $configTenant = $configApp;
        $configTenant['tenant']['id'] = $escola;
        $configTenant['tenant']['slug'] = $slug;
        $respostas = new RespostaService($tenant, $configTenant);
        for ($i = 0; $i < 50; ++$i) {
            if ((string) $tenant->query("SELECT config_value FROM config_layout WHERE config_key='module_educaconnect'")->fetchColumn() !== '1') {
                break;
            }
            if (!$respostas->despachar($canal->identificador(), '', $canal)) {
                break;
            }
        }
        (new OperacaoService($tenant))->processarAgendamentos($respostas);
        for ($i = 0; $i < 20; ++$i) {
            if (!$respostas->despachar($canal->identificador(), '', $canal)) {
                break;
            }
        }
    } catch (\Throwable $erro) {
        error_log('EducaConnect: falha no canal uazapi da escola ' . $canal->escolaId());
    }
}
