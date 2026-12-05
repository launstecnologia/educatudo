<?php

namespace App\Modulos\AppEduca\Services;

use App\Infra\Services\JWTService;
use App\Modulos\AppEduca\Models\AppEducaContaModel;
use App\Modulos\AppEduca\Models\AppEducaDispositivoModel;
use App\Modulos\AppEduca\Models\AppEducaMasterModel;
use App\Modulos\AppEduca\Models\AppEducaSessaoModel;

/**
 * Sessões do App Educa: JWT de acesso curto (segredo próprio) + refresh token rotativo.
 *
 * - Access token: role=app_educa, api_version=app-v1, user_id=conta, session_id.
 * - Refresh: "{session_id}.{64 hex}" — só o sha256 fica no banco; reuso do refresh antigo revoga a sessão.
 */
class AppEducaSessaoService
{
    public const ROLE = 'app_educa';
    public const API_VERSION = 'app-v1';

    private AppEducaSessaoModel $sessoes;
    private AppEducaDispositivoModel $dispositivos;
    private AppEducaContaModel $contas;
    private AppEducaAuditoriaService $auditoria;

    public function __construct(?AppEducaSessaoModel $sessoes = null, ?AppEducaDispositivoModel $dispositivos = null,
        ?AppEducaContaModel $contas = null, ?AppEducaAuditoriaService $auditoria = null)
    {
        $this->sessoes = $sessoes ?? new AppEducaSessaoModel();
        $this->dispositivos = $dispositivos ?? new AppEducaDispositivoModel();
        $this->contas = $contas ?? new AppEducaContaModel();
        $this->auditoria = $auditoria ?? new AppEducaAuditoriaService();
    }

    public static function configurado(): bool
    {
        return strlen(trim((string) env('APP_EDUCA_JWT_SECRET', ''))) >= 32;
    }

    private function jwt(): JWTService
    {
        try {
            return JWTService::paraAppEduca();
        } catch (\RuntimeException $e) {
            throw new AppEducaExcecao('app_educa_not_configured', 'App Educa temporariamente indisponível.', 503);
        }
    }

    private function ttlRefresh(): int
    {
        return max(86400, (int) env('APP_EDUCA_REFRESH_TTL', 5184000));
    }

    /**
     * Abre uma sessão nova e devolve os tokens.
     *
     * @param array<string, mixed> $conta
     * @param array{device_id?:string,platform?:string,app_version?:string} $dispositivo
     * @return array{access_token:string,token_type:string,expires_in:int,refresh_token:string}
     */
    public function emitir(array $conta, array $dispositivo = []): array
    {
        $jwt = $this->jwt();
        $contaId = (int) $conta['id'];

        $dispositivoId = null;
        $deviceId = trim((string) ($dispositivo['device_id'] ?? ''));
        if ($deviceId !== '' && self::deviceIdValido($deviceId)) {
            $plataforma = strtolower((string) ($dispositivo['platform'] ?? 'android'));
            $dispositivoId = $this->dispositivos->upsertDispositivo(
                $contaId,
                $deviceId,
                in_array($plataforma, ['android', 'ios'], true) ? $plataforma : 'android',
                isset($dispositivo['app_version']) ? mb_substr((string) $dispositivo['app_version'], 0, 50) : null
            );
        }

        $sessaoId = AppEducaMasterModel::uuid();
        $refresh = $sessaoId . '.' . bin2hex(random_bytes(32));
        $this->sessoes->criar(
            $sessaoId,
            $contaId,
            $dispositivoId > 0 ? $dispositivoId : null,
            hash('sha256', $refresh),
            AppEducaMasterModel::agora($this->ttlRefresh()),
            AppEducaLimiteTaxaService::ipCliente(),
            isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : null
        );

        return $this->montarResposta($jwt, $contaId, (string) $conta['uuid'], $sessaoId, $refresh);
    }

    /**
     * Troca o refresh token por um novo par (rotação).
     *
     * @return array{access_token:string,token_type:string,expires_in:int,refresh_token:string}
     */
    public function renovar(string $refreshToken): array
    {
        $jwt = $this->jwt();
        $partes = explode('.', trim($refreshToken), 2);
        if (count($partes) !== 2 || !AppEducaMasterModel::uuidValido($partes[0]) || preg_match('/^[a-f0-9]{64}$/', $partes[1]) !== 1) {
            throw new AppEducaExcecao('invalid_refresh_token', 'Refresh token inválido.', 401);
        }
        $sessao = $this->sessoes->buscarPorId($partes[0]);
        if ($sessao === null || $sessao['revogada_em'] !== null || strtotime((string) $sessao['expira_em']) <= time()) {
            throw new AppEducaExcecao('invalid_refresh_token', 'Refresh token inválido ou expirado.', 401);
        }

        $hashRecebido = hash('sha256', trim($refreshToken));
        $atual = (string) $sessao['refresh_token_hash'];
        $anterior = (string) ($sessao['refresh_anterior_hash'] ?? '');

        if (!hash_equals($atual, $hashRecebido)) {
            if ($anterior !== '' && hash_equals($anterior, $hashRecebido)) {
                // Token já rotacionado reapareceu: provável cópia/roubo. Encerra a sessão.
                $this->sessoes->revogar((string) $sessao['id']);
                $this->auditoria->registrar('refresh_reutilizado', [
                    'conta_id' => (int) $sessao['conta_id'], 'ator' => 'sistema', 'detalhes' => ['sessao' => (string) $sessao['id']],
                ]);
            }
            throw new AppEducaExcecao('invalid_refresh_token', 'Refresh token inválido ou expirado.', 401);
        }

        $conta = $this->contas->buscarPorId((int) $sessao['conta_id']);
        if ($conta === null || !in_array($conta['status'], ['ativa', 'exclusao_pendente'], true)) {
            throw new AppEducaExcecao('account_inactive', 'Conta inexistente ou inativa.', 401);
        }

        $novo = (string) $sessao['id'] . '.' . bin2hex(random_bytes(32));
        $rotacionou = $this->sessoes->rotacionar((string) $sessao['id'], hash('sha256', $novo), $atual);
        if (!$rotacionou) {
            // Outra requisição paralela já rotacionou: aceita grace se o hash anterior bater.
            $sessaoAtualizada = $this->sessoes->buscarPorId((string) $sessao['id']);
            $anteriorAgora = (string) ($sessaoAtualizada['refresh_anterior_hash'] ?? '');
            if (
                $sessaoAtualizada !== null
                && $sessaoAtualizada['revogada_em'] === null
                && $anteriorAgora !== ''
                && hash_equals($anteriorAgora, $hashRecebido)
            ) {
                // Grace curto: devolve o refresh já emitido pela corrida vencedora não é possível
                // (só temos o hash). Cliente deve repetir com o token mais recente — pede novo login limpo.
                throw new AppEducaExcecao('refresh_in_progress', 'Renove a sessão e tente novamente.', 401);
            }
            throw new AppEducaExcecao('invalid_refresh_token', 'Refresh token inválido ou expirado.', 401);
        }

        return $this->montarResposta($jwt, (int) $conta['id'], (string) $conta['uuid'], (string) $sessao['id'], $novo);
    }

    public function revogar(string $sessaoId): void
    {
        $this->sessoes->revogar($sessaoId);
    }

    /** Revoga a sessão dona do refresh token informado (logout sem depender de um access token válido). */
    public function revogarPorRefresh(string $refreshToken): bool
    {
        $partes = explode('.', trim($refreshToken), 2);
        if (count($partes) !== 2 || !AppEducaMasterModel::uuidValido($partes[0])) {
            return false;
        }
        $sessao = $this->sessoes->buscarPorId($partes[0]);
        if ($sessao === null) {
            return false;
        }
        $hash = hash('sha256', trim($refreshToken));
        if (!hash_equals((string) $sessao['refresh_token_hash'], $hash)) {
            return false;
        }
        $this->sessoes->revogar((string) $sessao['id']);
        return true;
    }

    /** Encerra todas as sessões da conta (opcionalmente preservando uma). */
    public function revogarTodas(int $contaId, ?string $exceto = null): int
    {
        return $this->sessoes->revogarDaConta($contaId, $exceto);
    }

    public function selecionarVinculo(string $sessaoId, ?int $vinculoId): void
    {
        $this->sessoes->selecionarVinculo($sessaoId, $vinculoId);
    }

    public function limparSelecaoDoVinculo(int $vinculoId): void
    {
        $this->sessoes->limparSelecaoDoVinculo($vinculoId);
    }

    /**
     * Valida o Bearer de uma requisição autenticada e devolve conta + sessão.
     *
     * @return array{conta:array<string,mixed>,sessao_id:string,vinculo_ativo_id:?int}
     */
    public function autenticar(string $bearer): array
    {
        $payload = $this->jwt()->decode($bearer);
        if (!is_array($payload)) {
            throw new AppEducaExcecao('invalid_token', 'Token inválido ou expirado.', 401);
        }
        if (($payload['role'] ?? '') !== self::ROLE || ($payload['api_version'] ?? '') !== self::API_VERSION) {
            throw new AppEducaExcecao('invalid_token', 'Token incompatível com o App Educa.', 401);
        }
        $contaId = (int) ($payload['user_id'] ?? 0);
        $sessaoId = (string) ($payload['session_id'] ?? '');
        if ($contaId <= 0 || !AppEducaMasterModel::uuidValido($sessaoId)) {
            throw new AppEducaExcecao('invalid_token', 'Token inválido.', 401);
        }
        $linha = $this->sessoes->buscarAtivaComConta($sessaoId, $contaId);
        if ($linha === null) {
            throw new AppEducaExcecao('account_inactive', 'Sessão encerrada ou conta inativa.', 401);
        }
        $vinculoAtivo = $linha['vinculo_ativo_id'] !== null ? (int) $linha['vinculo_ativo_id'] : null;
        unset($linha['sessao_id'], $linha['vinculo_ativo_id']);
        return ['conta' => $linha, 'sessao_id' => $sessaoId, 'vinculo_ativo_id' => $vinculoAtivo];
    }

    public static function deviceIdValido(string $deviceId): bool
    {
        return strlen($deviceId) >= 8 && strlen($deviceId) <= 128 && preg_match('/^[A-Za-z0-9._:-]+$/', $deviceId) === 1;
    }

    /**
     * @return array{access_token:string,token_type:string,expires_in:int,refresh_token:string}
     */
    private function montarResposta(JWTService $jwt, int $contaId, string $contaUuid, string $sessaoId, string $refresh): array
    {
        $acesso = $jwt->encode([
            'user_id' => $contaId,
            'conta_uuid' => $contaUuid,
            'role' => self::ROLE,
            'api_version' => self::API_VERSION,
            'session_id' => $sessaoId,
        ]);
        return [
            'access_token' => $acesso,
            'token_type' => 'Bearer',
            'expires_in' => $jwt->ttl(),
            'refresh_token' => $refresh,
        ];
    }
}
