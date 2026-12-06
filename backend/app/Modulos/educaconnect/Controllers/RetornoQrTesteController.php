<?php

namespace App\Modulos\EducaConnect\Controllers;

use App\Core\Database;
use App\Core\DatabaseManager;
use App\Modulos\EducaConnect\Services\CanalQrTesteService;
use App\Modulos\EducaConnect\Services\RecepcaoService;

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

        $mensagem = $canal->mensagemRecebida($evento);
        if ($mensagem) {
            $escola = $canal->escolaId();
            $master = Database::createMasterPdo();
            $ativa = $master->prepare('SELECT id FROM escolas WHERE id=:id AND ativo=1');
            $ativa->execute(['id' => $escola]);
            if (!$ativa->fetchColumn()) {
                http_response_code(403);
                return;
            }
            $pdo = (new DatabaseManager($master))->getConnectionForTenant($escola)->getPdo();
            if ((string) $pdo->query("SELECT config_value FROM config_layout WHERE config_key='module_educaconnect'")->fetchColumn() !== '1') {
                http_response_code(403);
                return;
            }
            RecepcaoService::receberMensagem($pdo, $canal->identificador(), $mensagem);
            \App\Modulos\EducaConnect\Services\TempoRealService::publicar($pdo, $escola, $canal->identificador(), $mensagem['id']);
        }
        http_response_code(204);
    }
}
