<?php

namespace App\API\Controllers\AppV1;

use App\Modulos\AppEduca\Services\AppEducaPushService;
use App\Modulos\AppEduca\Services\AppEducaRespostaApi;

/** Central de notificações: junta os eventos de todas as escolas com vínculo ativo da conta. */
class AppNotificacoesController extends AppBaseController
{
    /** GET /notifications */
    public function listar(): void
    {
        $this->executar(function (): void {
            $resultado = (new AppEducaPushService())->listar($this->contaId());
            AppEducaRespostaApi::sucesso($resultado['items'], [
                'count' => count($resultado['items']),
                'unread_count' => $resultado['unread'],
            ]);
        });
    }

    /** POST /notifications/{id}/read */
    public function marcarLida($id): void
    {
        $this->executar(function () use ($id): void {
            (new AppEducaPushService())->marcarLida($this->contaId(), (string) $id);
            AppEducaRespostaApi::sucesso(['read' => true]);
        });
    }
}
