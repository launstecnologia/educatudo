<?php

namespace App\Modulos\EducaFiscal\Controllers;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Repositorios\WebhookFiscalPdo;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Servicos\LimiteWebhookMemoria;
use App\Modulos\EducaFiscal\Servicos\RecebedorWebhookFocus;

/**
 * Webhook da Focus no host da escola. Responde depois de gravar. Não emite nota.
 */
final class WebhookFocusController extends \App\Core\BaseController
{
    public function receber(): void
    {
        if (!\App\Core\LayoutHelper::isModuleEnabled('educa_fiscal')) {
            $this->json(['ok' => false], 404);
            return;
        }
        try {
            $pdo = \Database::getInstance()->getPdo();
            $recebedor = new RecebedorWebhookFocus(
                new WebhookFiscalPdo($pdo),
                CofreFiscal::doAmbiente(),
                LimiteWebhookMemoria::compartilhado(),
                CofreFiscal::referenciaTenant()
            );
        } catch (FiscalException) {
            $this->json(['ok' => false], 503);
            return;
        }
        $cabecalhos = [];
        if (function_exists('getallheaders')) {
            foreach (getallheaders() ?: [] as $nome => $valor) {
                $cabecalhos[strtolower((string) $nome)] = (string) $valor;
            }
        }
        $corpo = (string) file_get_contents('php://input');
        $resultado = $recebedor->receber(
            $corpo,
            $cabecalhos,
            date('Y-m-d H:i:s'),
            hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'local')),
            time()
        );
        $this->json(['ok' => $resultado['http'] === 200], $resultado['http']);
    }
}
