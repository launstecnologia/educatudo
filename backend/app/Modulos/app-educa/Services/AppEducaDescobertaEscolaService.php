<?php

namespace App\Modulos\AppEduca\Services;

use App\Modulos\AppEduca\Models\AppEducaConfigModel;
use App\Modulos\AppEduca\Models\AppEducaConviteModel;

/**
 * Descoberta de escola antes do vínculo: por código público ou pré-visualização de convite.
 * Devolve só identidade pública (nunca escola_id, slug ou dados internos).
 */
class AppEducaDescobertaEscolaService
{
    private AppEducaConfigModel $config;
    private AppEducaConviteModel $convites;
    private AppEducaConfigService $configService;
    private AppEducaLimiteTaxaService $limite;

    public function __construct(?AppEducaConfigModel $config = null, ?AppEducaConviteModel $convites = null,
        ?AppEducaConfigService $configService = null, ?AppEducaLimiteTaxaService $limite = null)
    {
        $this->config = $config ?? new AppEducaConfigModel();
        $this->convites = $convites ?? new AppEducaConviteModel();
        $this->configService = $configService ?? new AppEducaConfigService($this->config);
        $this->limite = $limite ?? new AppEducaLimiteTaxaService();
    }

    public static function normalizarCodigo(string $codigo): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $codigo) ?? '');
    }

    /**
     * @return array<string, mixed> identidade pública da escola (contrato de /schools/resolve)
     */
    public function resolverPorCodigo(string $codigo, ?int $contaId = null): array
    {
        $ip = AppEducaLimiteTaxaService::ipCliente() ?? 'desconhecido';
        $this->limite->exigir('resolve_ip', $ip, 30, 600);
        if ($contaId !== null) {
            $this->limite->exigir('resolve_conta', (string) $contaId, 20, 600);
        }

        $codigo = self::normalizarCodigo($codigo);
        $config = strlen($codigo) === 8 ? $this->config->buscarPorCodigo($codigo) : null;
        // Resolve por código mostra a identidade mesmo se a escola só aceitar convite
        // (permite_codigo = 0). O bloqueio de CPF+senha fica no vínculo, não na descoberta.
        if ($config === null || !$this->configService->disponivel($config)) {
            throw new AppEducaExcecao('school_not_found', 'Escola não encontrada ou indisponível.', 404);
        }
        $identidade = $this->configService->identidadePublica($config);
        if (($identidade['link_methods'] ?? []) === []) {
            // Nenhum método liberado: mesma resposta genérica (não vaza existência).
            throw new AppEducaExcecao('school_not_found', 'Escola não encontrada ou indisponível.', 404);
        }
        return $identidade;
    }

    /**
     * Pré-visualiza um convite sem consumi-lo.
     *
     * @return array<string, mixed> identidade pública da escola, com o código para o vínculo posterior
     */
    public function resolverPorConvite(string $token, ?int $contaId = null): array
    {
        $ip = AppEducaLimiteTaxaService::ipCliente() ?? 'desconhecido';
        $this->limite->exigir('resolve_ip', $ip, 30, 600);
        if ($contaId !== null) {
            $this->limite->exigir('resolve_conta', (string) $contaId, 20, 600);
        }

        $convite = AppEducaConviteService::buscarValido($this->convites, $token);
        $config = $convite !== null ? $this->config->buscarEscola((int) $convite['escola_id']) : null;
        if ($convite === null || $config === null || !$this->configService->disponivel($config) || (int) $config['permite_convite'] !== 1) {
            throw new AppEducaExcecao('invite_invalid', 'Convite inválido, expirado ou indisponível.', 404);
        }
        return $this->configService->identidadePublica($config);
    }
}
