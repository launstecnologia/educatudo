<?php

namespace App\Modulos\EducaConnect\Controllers;

use App\Core\Database;
use App\Modulos\EducaConnect\Services\EventosMetaService;
use App\Modulos\EducaConnect\Services\IntegracaoMetaService as Meta;

final class RetornoMetaController
{
    public function verificar(): void
    {
        $token = Meta::variavel('EDUCACONNECT_TOKEN_VERIFICACAO');
        if ($token === '' || ($_GET['hub_mode'] ?? null) !== 'subscribe' ||
            !is_string($_GET['hub_verify_token'] ?? null) || !hash_equals($token, $_GET['hub_verify_token']) ||
            !is_string($_GET['hub_challenge'] ?? null) || !ctype_digit($_GET['hub_challenge'])) {
            http_response_code(403);
            return;
        }
        header('Content-Type: text/plain');
        echo $_GET['hub_challenge'];
    }

    public function receber(): void
    {
        $corpo = file_get_contents('php://input', false, null, 0, 3000001);
        if ($corpo === false || strlen($corpo) > 3000000) {
            http_response_code(413);
            return;
        }
        if (!Meta::validarAssinatura($corpo, $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '', Meta::variavel('EDUCACONNECT_APP_SECRET'))) {
            http_response_code(403);
            return;
        }
        $lote = json_decode($corpo, true);
        if (($lote['object'] ?? null) !== 'whatsapp_business_account' || !is_array($lote['entry'] ?? null)) {
            http_response_code(400);
            return;
        }
        try {
            $pdo = Database::createMasterPdo();
            $gravar = $pdo->prepare('INSERT INTO ec_eventos_recebidos (chave, conteudo_cifrado, disponivel_em) VALUES (:chave, :conteudo, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE id=id');
            $pdo->beginTransaction();
            foreach (EventosMetaService::separar($lote) as $evento) {
                $texto = json_encode($evento, JSON_THROW_ON_ERROR);
                $gravar->execute(['chave' => hash('sha256', $texto), 'conteudo' => Meta::cifrar($texto)]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            http_response_code(503);
            return;
        }
        http_response_code(200);
    }
}
