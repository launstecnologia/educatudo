<?php

namespace App\Middleware;

use App\Modulos\AppEduca\Services\AppEducaExcecao;
use App\Modulos\AppEduca\Services\AppEducaRespostaApi;
use App\Modulos\AppEduca\Services\AppEducaSessaoService;

/**
 * Autenticação da API App Educa (/api/app/v1): JWT com role=app_educa e api_version=app-v1.
 * Token do white label (role=parent) NÃO é aceito aqui, e o inverso também vale (segredos separados).
 * A sessão e a conta são revalidadas no MASTER a cada requisição.
 */
class AppEducaAuthMiddleware
{
    public static ?int $contaId = null;
    /** @var array<string, mixed>|null */
    public static ?array $conta = null;
    public static ?string $sessaoId = null;
    public static ?int $vinculoAtivoId = null;

    public function handle(): void
    {
        self::$contaId = null;
        self::$conta = null;
        self::$sessaoId = null;
        self::$vinculoAtivoId = null;
        AppEducaRespostaApi::requestId();

        $cabecalho = trim((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
        if (preg_match('/^Bearer\s+(.+)$/i', $cabecalho, $m) !== 1) {
            AppEducaRespostaApi::erro('missing_token', 'Token de acesso não informado.', 401);
        }

        try {
            $autenticado = (new AppEducaSessaoService())->autenticar(trim($m[1]));
        } catch (AppEducaExcecao $e) {
            AppEducaRespostaApi::excecao($e);
            return;
        } catch (\Throwable $e) {
            error_log('[AppEduca] falha na autenticação: ' . $e->getMessage());
            AppEducaRespostaApi::erro('internal_error', 'Falha ao validar a sessão.', 500);
            return;
        }

        self::$contaId = (int) $autenticado['conta']['id'];
        self::$conta = $autenticado['conta'];
        self::$sessaoId = $autenticado['sessao_id'];
        self::$vinculoAtivoId = $autenticado['vinculo_ativo_id'];
    }
}
