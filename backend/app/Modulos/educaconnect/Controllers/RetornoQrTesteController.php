<?php

namespace App\Modulos\EducaConnect\Controllers;

use App\Core\Database;
use App\Core\DatabaseManager;
use App\Modulos\EducaConnect\Services\CanalQrTesteService;
use App\Modulos\EducaConnect\Services\RecepcaoService;
use App\Modulos\EducaConnect\Services\TempoRealService;
use PDO;

final class RetornoQrTesteController
{
    public function receber(): void
    {
        $dados = file_get_contents('php://input', false, null, 0, 1000001);
        if (!is_string($dados) || strlen($dados) > 1000000 || !is_array($evento = json_decode($dados, true))) {
            http_response_code(400);
            return;
        }

        $tokenQuery = isset($_GET['token']) ? (string) $_GET['token'] : null;
        $header = $_SERVER['HTTP_X_EDUCACONNECT_TESTE'] ?? null;
        $tokenPayload = isset($evento['token']) ? (string) $evento['token'] : null;
        $escolaQuery = filter_var($_GET['escola'] ?? null, FILTER_VALIDATE_INT);

        $canal = null;
        if (is_int($escolaQuery) && $escolaQuery > 0) {
            $canal = CanalQrTesteService::daEscola($escolaQuery);
        }
        if (!$canal && is_string($tokenPayload) && $tokenPayload !== '') {
            $canal = CanalQrTesteService::daTokenInstancia($tokenPayload);
        }

        if (!$canal || !$canal->autorizarWebhook(
            $tokenQuery,
            is_string($header) ? $header : null,
            null,
            $tokenPayload
        )) {
            http_response_code(403);
            return;
        }

        $pdo = $this->pdoTenantAtivo($canal->escolaId());
        if (!$pdo) {
            http_response_code(403);
            return;
        }

        $mensagem = $canal->mensagemRecebida($evento);
        if ($mensagem) {
            RecepcaoService::receberMensagem($pdo, $canal->identificador(), $mensagem);
            TempoRealService::publicar($pdo, $canal->escolaId(), $canal->identificador(), $mensagem['id']);
        }

        foreach ($canal->atualizacoesStatus($evento) as $status) {
            if (RecepcaoService::atualizarStatusSaida($pdo, $canal->identificador(), $status['id'], $status['status'])) {
                TempoRealService::publicar($pdo, $canal->escolaId(), $canal->identificador(), $status['id']);
            }
        }

        http_response_code(204);
    }

    private function pdoTenantAtivo(int $escola): ?PDO
    {
        if ($escola < 1) {
            return null;
        }
        $master = Database::createMasterPdo();
        $ativa = $master->prepare('SELECT id FROM escolas WHERE id=:id AND ativo=1');
        $ativa->execute(['id' => $escola]);
        if (!$ativa->fetchColumn()) {
            return null;
        }
        $pdo = (new DatabaseManager($master))->getConnectionForTenant($escola)->getPdo();
        if ((string) $pdo->query("SELECT config_value FROM config_layout WHERE config_key='module_educaconnect'")->fetchColumn() !== '1') {
            return null;
        }
        return $pdo;
    }
}
