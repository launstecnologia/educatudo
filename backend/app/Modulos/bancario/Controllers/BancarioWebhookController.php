<?php

namespace App\Modulos\Bancario\Controllers;

use App\Modulos\Bancario\Servicos\EntradaHttpWebhook;

/**
 * POST público. O UUID não autentica e a resposta não devolve o corpo recebido.
 */
class BancarioWebhookController extends \App\Core\BaseController
{
    public function receber(string $provedor, string $uuid): void
    {
        $corpo = file_get_contents('php://input');
        $mtls = (($_SERVER['SSL_CLIENT_VERIFY'] ?? '') === 'SUCCESS');
        $resposta = (new EntradaHttpWebhook())->receber($provedor, $uuid, is_string($corpo) ? $corpo : '', $mtls);
        $this->json(['recebido' => $resposta->aceito], $resposta->http);
    }
}
