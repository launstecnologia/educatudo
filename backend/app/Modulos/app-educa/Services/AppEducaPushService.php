<?php

namespace App\Modulos\AppEduca\Services;

use App\Infra\Services\FirebaseMessagingService;
use App\Modulos\AppEduca\Models\AppEducaConfigModel;
use App\Modulos\AppEduca\Models\AppEducaDispositivoModel;
use App\Modulos\AppEduca\Models\AppEducaNotificacaoModel;
use App\Modulos\AppEduca\Models\AppEducaVinculoModel;

/**
 * Push e central de notificações do App Educa.
 *
 * Fluxo: o cron lê a fila de push do tenant (notificacoes_push_envios, role 'pai') e grava eventos
 * no MASTER (idempotente por origem). Outro passo envia FCM para os tokens ativos da conta que
 * tem vínculo ativo com aquele responsável. O payload não carrega dados sensíveis, só o tipo,
 * o id do evento e o uuid do vínculo para o app abrir a escola certa.
 */
class AppEducaPushService
{
    private const FONTE_TENANT = 'notificacoes_push_envios';

    private AppEducaDispositivoModel $dispositivos;
    private AppEducaNotificacaoModel $notificacoes;
    private AppEducaVinculoModel $vinculos;
    private AppEducaConfigModel $config;
    private AppEducaFeaturesService $features;
    private AppEducaTenantService $tenant;
    private AppEducaAuditoriaService $auditoria;
    private ?FirebaseMessagingService $firebase = null;

    public function __construct(
        ?AppEducaDispositivoModel $dispositivos = null,
        ?AppEducaNotificacaoModel $notificacoes = null,
        ?AppEducaVinculoModel $vinculos = null,
        ?AppEducaConfigModel $config = null,
        ?AppEducaFeaturesService $features = null,
        ?AppEducaTenantService $tenant = null,
        ?AppEducaAuditoriaService $auditoria = null
    ) {
        $this->dispositivos = $dispositivos ?? new AppEducaDispositivoModel();
        $this->notificacoes = $notificacoes ?? new AppEducaNotificacaoModel();
        $this->vinculos = $vinculos ?? new AppEducaVinculoModel();
        $this->config = $config ?? new AppEducaConfigModel();
        $this->features = $features ?? new AppEducaFeaturesService($this->config);
        $this->tenant = $tenant ?? new AppEducaTenantService();
        $this->auditoria = $auditoria ?? new AppEducaAuditoriaService();
    }

    // ---------------------------------------------------------------- dispositivos (API)

    /**
     * @param array<string, mixed> $entrada device_id, platform, push_token, app_version?
     */
    public function registrarDispositivo(int $contaId, array $entrada): void
    {
        $deviceId = trim((string) ($entrada['device_id'] ?? ''));
        $token = trim((string) ($entrada['push_token'] ?? $entrada['fcm_token'] ?? $entrada['token'] ?? ''));
        $plataforma = strtolower(trim((string) ($entrada['platform'] ?? $entrada['plataforma'] ?? 'android')));

        $erros = [];
        if (!AppEducaSessaoService::deviceIdValido($deviceId)) {
            $erros['device_id'] = 'Identificador do aparelho inválido.';
        }
        if (strlen($token) < 20 || strlen($token) > 4096 || preg_match('/^[A-Za-z0-9:_\-.]+$/', $token) !== 1) {
            $erros['push_token'] = 'Token de push inválido.';
        }
        if (!in_array($plataforma, ['android', 'ios'], true)) {
            $erros['platform'] = 'Plataforma inválida (android ou ios).';
        }
        if ($erros !== []) {
            throw new AppEducaExcecao('validation_error', 'Dados inválidos.', 422, $erros);
        }

        $versao = isset($entrada['app_version']) ? mb_substr(trim((string) $entrada['app_version']), 0, 50) : null;
        $dispositivoId = $this->dispositivos->upsertDispositivo($contaId, $deviceId, $plataforma, $versao !== '' ? $versao : null);
        $this->dispositivos->registrarToken($contaId, $dispositivoId, $token, $plataforma);
        $this->auditoria->registrar('dispositivo_registrado', ['conta_id' => $contaId, 'detalhes' => ['plataforma' => $plataforma]]);
    }

    public function removerDispositivo(int $contaId, string $deviceId): void
    {
        if (!AppEducaSessaoService::deviceIdValido($deviceId)) {
            throw new AppEducaExcecao('validation_error', 'Identificador do aparelho inválido.', 422);
        }
        $this->dispositivos->desativarTokensDoDispositivo($contaId, $deviceId);
    }

    // ---------------------------------------------------------------- central de notificações (API)

    /**
     * @return array{items:list<array<string,mixed>>,unread:int}
     */
    public function listar(int $contaId): array
    {
        $pares = $this->paresDaConta($contaId);
        $linhas = $this->notificacoes->listarDosPares($pares['pares'], 100);
        $itens = [];
        $naoLidas = 0;
        foreach ($linhas as $l) {
            if ($l['lido_em'] === null) {
                $naoLidas++;
            }
            $chave = (int) $l['escola_id'];
            $itens[] = [
                'id' => (string) $l['uuid'],
                'vinculo_id' => $pares['uuid_por_escola'][$chave] ?? null,
                'type' => (string) $l['tipo'],
                'title' => (string) $l['titulo'],
                'message' => (string) $l['corpo'],
                'url' => null,
                'student_id' => $l['aluno_id'] !== null ? (int) $l['aluno_id'] : null,
                'is_read' => $l['lido_em'] !== null,
                'read_at' => $l['lido_em'] !== null ? date(DATE_ATOM, strtotime((string) $l['lido_em'])) : null,
                'created_at' => date(DATE_ATOM, strtotime((string) $l['criado_em'])),
            ];
        }
        return ['items' => $itens, 'unread' => $naoLidas];
    }

    public function marcarLida(int $contaId, string $uuid): void
    {
        if (!\App\Modulos\AppEduca\Models\AppEducaMasterModel::uuidValido($uuid)) {
            throw new AppEducaExcecao('not_found', 'Notificação não encontrada.', 404);
        }
        $pares = $this->paresDaConta($contaId)['pares'];
        if (!$this->notificacoes->existeDosPares($uuid, $pares)) {
            throw new AppEducaExcecao('not_found', 'Notificação não encontrada.', 404);
        }
        $this->notificacoes->marcarLido($uuid, $pares);
    }

    // ---------------------------------------------------------------- cron

    /**
     * Copia novas entradas da fila de push do tenant para o master.
     *
     * @return int eventos novos
     */
    public function sincronizarEscola(int $escolaId, int $limite = 500): int
    {
        $config = $this->config->buscarEscola($escolaId);
        if ($config === null || !$this->features->habilitada($config, 'notificacoes')) {
            return 0;
        }
        $db = $this->tenant->conexao($escolaId);
        $ultimoId = $this->notificacoes->obterMarcador($escolaId, self::FONTE_TENANT);
        $limite = max(1, min(1000, $limite));

        $linhas = $db->fetchAll(
            "SELECT e.id, e.user_id, pn.titulo, pn.mensagem, pn.url
             FROM notificacoes_push_envios e
             INNER JOIN notificacoes_push pn ON pn.id = e.notificacao_id
             WHERE e.role = 'pai' AND e.id > :ultimo
             ORDER BY e.id ASC LIMIT {$limite}",
            ['ultimo' => $ultimoId]
        );
        if ($linhas === []) {
            return 0;
        }

        $novos = 0;
        $maior = $ultimoId;
        foreach ($linhas as $l) {
            $id = (int) $l['id'];
            $maior = max($maior, $id);
            $ok = $this->notificacoes->inserirEvento(
                $escolaId,
                (int) $l['user_id'],
                null,
                'comunicado',
                (string) $l['titulo'],
                (string) $l['mensagem'],
                null,
                'push_envio',
                $id
            );
            if ($ok) {
                $novos++;
            }
        }
        $this->notificacoes->gravarMarcador($escolaId, self::FONTE_TENANT, $maior);
        return $novos;
    }

    /** @return array<string, int> escola_id => eventos novos */
    public function sincronizarTodas(): array
    {
        $resumo = [];
        foreach ($this->config->listarEscolasDisponiveis() as $escolaId) {
            try {
                $resumo[$escolaId] = $this->sincronizarEscola($escolaId);
            } catch (\Throwable $e) {
                error_log('[AppEduca] sincronização de push falhou na escola ' . $escolaId . ': ' . $e->getMessage());
                $resumo[$escolaId] = -1;
            }
        }
        return $resumo;
    }

    /**
     * Envia os eventos pendentes por FCM.
     *
     * @return array{enviados:int,ignorados:int,falhas:int}
     */
    public function enviarPendentes(int $limite = 200): array
    {
        $resumo = ['enviados' => 0, 'ignorados' => 0, 'falhas' => 0];
        $fcm = $this->firebase();
        if (!$fcm->isConfigured()) {
            return $resumo; // sem FCM os eventos ficam pendentes e já aparecem na central do app
        }

        foreach ($this->notificacoes->pendentes($limite) as $evento) {
            $id = (int) $evento['id'];
            $escolaId = (int) $evento['escola_id'];
            $responsavelId = (int) $evento['responsavel_id'];

            $config = $this->config->buscarEscola($escolaId);
            if ($config === null || !$this->features->habilitada($config, 'notificacoes')) {
                $this->notificacoes->marcarIgnorado($id, 'recurso_desligado');
                $resumo['ignorados']++;
                continue;
            }
            $vinculos = $this->vinculos->ativosPorEscolaResponsaveis($escolaId, [$responsavelId]);
            if ($vinculos === []) {
                $this->notificacoes->marcarIgnorado($id, 'sem_vinculo_ativo');
                $resumo['ignorados']++;
                continue;
            }
            $vinculo = $this->vinculos->buscarPorId((int) $vinculos[0]['id']);
            $tokens = $this->dispositivos->tokensAtivosDaConta((int) $vinculos[0]['conta_id']);
            if ($tokens === []) {
                $this->notificacoes->marcarIgnorado($id, 'sem_token');
                $resumo['ignorados']++;
                continue;
            }

            $algumSucesso = false;
            $ultimoErro = '';
            foreach ($tokens as $t) {
                $resposta = $fcm->sendToToken($t['fcm_token'], (string) $evento['titulo'], (string) $evento['corpo'], [
                    'tipo' => (string) $evento['tipo'],
                    'evento_id' => (string) $evento['uuid'],
                    'vinculo_id' => (string) ($vinculo['uuid'] ?? ''),
                ]);
                if (!empty($resposta['success'])) {
                    $algumSucesso = true;
                    $this->dispositivos->marcarEnvio($t['id']);
                } else {
                    $ultimoErro = (string) ($resposta['error'] ?? 'erro');
                    if (!empty($resposta['invalid_token'])) {
                        $this->dispositivos->desativarTokenPorValor($t['fcm_token']);
                    }
                }
            }
            if ($algumSucesso) {
                $this->notificacoes->marcarEnviado($id);
                $resumo['enviados']++;
            } else {
                $this->notificacoes->registrarFalha($id, $ultimoErro !== '' ? $ultimoErro : 'falha_envio');
                $resumo['falhas']++;
            }
        }
        return $resumo;
    }

    // ---------------------------------------------------------------- internos

    private function firebase(): FirebaseMessagingService
    {
        if ($this->firebase === null) {
            $projeto = trim((string) env('APP_EDUCA_FCM_PROJECT_ID', ''));
            $credenciais = trim((string) env('APP_EDUCA_FCM_SERVICE_ACCOUNT_PATH', ''));
            $credenciaisJson = trim((string) env('APP_EDUCA_FCM_SERVICE_ACCOUNT_JSON', ''));
            $proprio = $credenciais !== '' || $credenciaisJson !== '';
            // Sem projeto próprio do App Educa, cai nas variáveis FIREBASE_* do ambiente.
            $this->firebase = new FirebaseMessagingService(
                $projeto !== '' ? $projeto : null,
                $proprio ? $credenciais : null,
                $proprio ? 'APP_EDUCA_FCM_SERVICE_ACCOUNT_JSON' : null
            );
        }
        return $this->firebase;
    }

    /**
     * @return array{pares:list<array{escola_id:int,responsavel_id:int}>,uuid_por_escola:array<int,string>}
     */
    private function paresDaConta(int $contaId): array
    {
        $pares = [];
        $uuids = [];
        foreach ($this->vinculos->listarDaConta($contaId, true) as $v) {
            $pares[] = ['escola_id' => (int) $v['escola_id'], 'responsavel_id' => (int) $v['responsavel_id']];
            $uuids[(int) $v['escola_id']] = (string) $v['uuid'];
        }
        return ['pares' => $pares, 'uuid_por_escola' => $uuids];
    }
}
