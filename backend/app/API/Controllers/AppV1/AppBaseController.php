<?php

namespace App\API\Controllers\AppV1;

use App\Middleware\AppEducaAuthMiddleware;
use App\Modulos\AppEduca\Services\AppEducaExcecao;
use App\Modulos\AppEduca\Services\AppEducaRespostaApi;

/**
 * Base dos controllers de /api/app/v1. Controllers finos: validam entrada, chamam o Service
 * e devolvem o envelope JSON. Toda AppEducaExcecao vira erro HTTP padronizado.
 */
abstract class AppBaseController
{
    /** @return array<string, mixed> */
    protected function entrada(): array
    {
        return AppEducaRespostaApi::entrada();
    }

    protected function contaId(): int
    {
        return (int) AppEducaAuthMiddleware::$contaId;
    }

    /** @return array<string, mixed> */
    protected function conta(): array
    {
        return AppEducaAuthMiddleware::$conta ?? [];
    }

    /**
     * Executa a ação convertendo exceções de domínio em resposta de erro.
     * Qualquer outra exceção vira 500 genérico (detalhe só no log, nunca no corpo).
     */
    protected function executar(callable $acao): void
    {
        AppEducaRespostaApi::requestId();
        try {
            $acao();
        } catch (AppEducaExcecao $e) {
            AppEducaRespostaApi::excecao($e);
        } catch (\Throwable $e) {
            error_log('[AppEduca] erro inesperado: ' . get_class($e) . ': ' . $e->getMessage());
            AppEducaRespostaApi::erro('internal_error', 'Erro interno. Tente novamente.', 500);
        }
    }

    /** @param array<string, mixed> $entrada */
    protected function dispositivoDaEntrada(array $entrada): array
    {
        $dispositivo = is_array($entrada['device'] ?? null) ? $entrada['device'] : $entrada;
        return [
            'device_id' => (string) ($dispositivo['device_id'] ?? ''),
            'platform' => (string) ($dispositivo['platform'] ?? 'android'),
            'app_version' => isset($dispositivo['app_version']) ? (string) $dispositivo['app_version'] : null,
        ];
    }
}
