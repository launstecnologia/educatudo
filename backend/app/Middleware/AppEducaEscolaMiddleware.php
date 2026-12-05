<?php

namespace App\Middleware;

use App\Core\Database;
use App\Modulos\AppEduca\Models\AppEducaVinculoModel;
use App\Modulos\AppEduca\Services\AppEducaContextoService;
use App\Modulos\AppEduca\Services\AppEducaExcecao;
use App\Modulos\AppEduca\Services\AppEducaFeaturesService;
use App\Modulos\AppEduca\Services\AppEducaRespostaApi;
use App\Modulos\AppEduca\Services\AppEducaTenantService;

/**
 * Seleciona a escola da requisição. Roda DEPOIS do AppEducaAuthMiddleware.
 *
 * Fluxo: header X-Vinculo (uuid) → vínculo da conta no MASTER (ownership) → regras master/escola →
 * abre o banco do tenant → responsável ativo → preenche os estáticos do MobileApiAuthMiddleware
 * para que os controllers do white label funcionem sem alteração.
 *
 * O escola_id NUNCA é lido da requisição.
 */
class AppEducaEscolaMiddleware
{
    public static ?int $escolaId = null;
    public static ?int $vinculoId = null;
    public static ?string $vinculoUuid = null;
    /** @var array<string, mixed>|null */
    public static ?array $configEscola = null;
    /** @var array<string, mixed>|null */
    public static ?array $vinculo = null;

    public function handle(): void
    {
        self::$escolaId = null;
        self::$vinculoId = null;
        self::$vinculoUuid = null;
        self::$configEscola = null;
        self::$vinculo = null;

        $contaId = AppEducaAuthMiddleware::$contaId;
        if ($contaId === null) {
            AppEducaRespostaApi::erro('missing_token', 'Autenticação obrigatória.', 401);
            return;
        }

        try {
            $contexto = new AppEducaContextoService();
            $uuid = trim((string) ($_SERVER['HTTP_X_VINCULO'] ?? ''));
            if ($uuid === '') {
                // Sem header: usa o vínculo guardado na sessão (selecionado antes pelo app).
                $daSessao = $contexto->vinculoDaSessao($contaId, AppEducaAuthMiddleware::$vinculoAtivoId);
                if ($daSessao === null) {
                    AppEducaRespostaApi::erro('link_required', 'Informe a escola no cabeçalho X-Vinculo.', 400);
                    return;
                }
                $uuid = (string) $daSessao['uuid'];
            }

            $resolvido = $contexto->resolverVinculo($contaId, $uuid);
            $vinculo = $resolvido['vinculo'];
            $escolaId = (int) $vinculo['escola_id'];

            // A partir daqui Database::getInstance() é o banco da escola.
            (new AppEducaTenantService())->abrirComoCorrente($escolaId);
            $db = Database::getInstance();

            $responsavel = $db->fetch('SELECT * FROM responsaveis WHERE id = :id AND ativo = 1 LIMIT 1', [
                'id' => (int) $vinculo['responsavel_id'],
            ]);
            if (!$responsavel) {
                AppEducaRespostaApi::erro('link_inactive', 'O responsável não está mais ativo nesta escola.', 403);
                return;
            }
            unset($responsavel['senha_hash'], $responsavel['password']);

            self::$escolaId = $escolaId;
            self::$vinculoId = (int) $vinculo['id'];
            self::$vinculoUuid = (string) $vinculo['uuid'];
            self::$configEscola = $resolvido['config'];
            self::$vinculo = $vinculo;

            // Compatibilidade com os controllers do white label (/api/v1).
            MobileApiAuthMiddleware::ensureRequestId();
            MobileApiAuthMiddleware::$parentId = (int) $responsavel['id'];
            MobileApiAuthMiddleware::$parent = $responsavel;
            MobileApiAuthMiddleware::$sessionId = AppEducaAuthMiddleware::$sessaoId;
            $_SERVER['MOBILE_API_PARENT_ID'] = (int) $responsavel['id'];

            (new AppEducaVinculoModel())->tocarAcesso((int) $vinculo['id']);
        } catch (AppEducaExcecao $e) {
            AppEducaRespostaApi::excecao($e);
        } catch (\Throwable $e) {
            error_log('[AppEduca] falha ao abrir a escola: ' . $e->getMessage());
            AppEducaRespostaApi::erro('internal_error', 'Falha ao abrir a escola.', 500);
        }
    }

    /**
     * Gate por funcionalidade. Uso nas rotas: $router->middleware(AppEducaEscolaMiddleware::exigirFeature('boletim'), fn...)
     * Só vale depois do handle(): a escola precisa estar resolvida.
     */
    public static function exigirFeature(string $chave): \Closure
    {
        return static function () use ($chave): void {
            $config = self::$configEscola;
            if ($config === null || !(new AppEducaFeaturesService())->habilitada($config, $chave)) {
                AppEducaRespostaApi::erro('feature_disabled', 'Esta funcionalidade não está disponível nesta escola.', 403, ['feature' => $chave]);
            }
        };
    }
}
