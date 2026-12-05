<?php

namespace App\API\Controllers\AppV1;

use App\Core\Database;
use App\Middleware\AppEducaAuthMiddleware;
use App\Middleware\AppEducaEscolaMiddleware;
use App\Modulos\AppEduca\Services\AppEducaContextoService;
use App\Modulos\AppEduca\Services\AppEducaExcecao;
use App\Modulos\AppEduca\Services\AppEducaFeaturesService;
use App\Modulos\AppEduca\Services\AppEducaRespostaApi;

/**
 * Contexto da escola ativa. As rotas de leitura rodam atrás do AppEducaEscolaMiddleware (X-Vinculo);
 * "selecionar" roda só com autenticação e guarda a escolha na sessão.
 */
class AppContextoController extends AppBaseController
{
    /** GET /escola/context */
    public function contexto(): void
    {
        $this->executar(function (): void {
            AppEducaRespostaApi::sucesso((new AppEducaContextoService())->montar($this->resolvido(), Database::getInstance()));
        });
    }

    /** GET /escola/features — chave => liberada */
    public function features(): void
    {
        $this->executar(function (): void {
            $mapa = (new AppEducaFeaturesService())->efetivas(AppEducaEscolaMiddleware::$configEscola);
            AppEducaRespostaApi::sucesso([
                'features' => array_values(array_keys(array_filter($mapa))),
                'map' => $mapa,
            ]);
        });
    }

    /** GET /escola/theme */
    public function tema(): void
    {
        $this->executar(function (): void {
            $contexto = new AppEducaContextoService();
            $config = AppEducaEscolaMiddleware::$configEscola ?? [];
            AppEducaRespostaApi::sucesso(['theme' => $contexto->tema($config)]);
        });
    }

    /** GET /escola/students — mesmo formato do white label */
    public function alunos(): void
    {
        $this->executar(function (): void {
            $vinculo = AppEducaEscolaMiddleware::$vinculo ?? [];
            $alunos = (new AppEducaContextoService())->alunos(Database::getInstance(), (int) ($vinculo['responsavel_id'] ?? 0));
            AppEducaRespostaApi::sucesso($alunos, ['count' => count($alunos)]);
        });
    }

    /** POST /context/select {vinculo_id} — fixa o vínculo na sessão (restaurar a escola ao reabrir o app). */
    public function selecionar(): void
    {
        $this->executar(function (): void {
            $entrada = $this->entrada();
            $uuid = trim((string) ($entrada['vinculo_id'] ?? $entrada['vinculo'] ?? ''));
            if ($uuid === '') {
                throw new AppEducaExcecao('validation_error', 'Informe o vínculo.', 422, ['vinculo_id' => 'Obrigatório.']);
            }
            $contexto = new AppEducaContextoService();
            $resolvido = $contexto->selecionar((string) AppEducaAuthMiddleware::$sessaoId, $this->contaId(), $uuid);
            AppEducaRespostaApi::sucesso(['vinculo_id' => (string) $resolvido['vinculo']['uuid'], 'selected' => true]);
        });
    }

    /** @return array{vinculo:array<string,mixed>,config:array<string,mixed>} */
    private function resolvido(): array
    {
        $vinculo = AppEducaEscolaMiddleware::$vinculo;
        $config = AppEducaEscolaMiddleware::$configEscola;
        if ($vinculo === null || $config === null) {
            throw new AppEducaExcecao('link_required', 'Informe a escola no cabeçalho X-Vinculo.', 400);
        }
        return ['vinculo' => $vinculo, 'config' => $config];
    }
}
