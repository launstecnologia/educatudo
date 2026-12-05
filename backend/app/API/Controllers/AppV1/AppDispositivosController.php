<?php

namespace App\API\Controllers\AppV1;

use App\Modulos\AppEduca\Services\AppEducaPushService;
use App\Modulos\AppEduca\Services\AppEducaRespostaApi;

/** Aparelhos e tokens de push da conta global (um token vale para todas as escolas vinculadas). */
class AppDispositivosController extends AppBaseController
{
    /** PUT /devices/{deviceId} {fcm_token|push_token, platform, app_version?} */
    public function registrar($deviceId): void
    {
        $this->executar(function () use ($deviceId): void {
            $entrada = $this->entrada();
            $entrada['device_id'] = (string) $deviceId;
            (new AppEducaPushService())->registrarDispositivo($this->contaId(), $entrada);
            AppEducaRespostaApi::sucesso(['registered' => true]);
        });
    }

    /** DELETE /devices/{deviceId} */
    public function remover($deviceId): void
    {
        $this->executar(function () use ($deviceId): void {
            (new AppEducaPushService())->removerDispositivo($this->contaId(), (string) $deviceId);
            AppEducaRespostaApi::semConteudo();
        });
    }
}
