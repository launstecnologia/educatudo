<?php

namespace App\Modulos\AppEduca\Models;

/** Aparelhos (app_educa_dispositivos) e tokens FCM (app_educa_tokens_push). */
class AppEducaDispositivoModel extends AppEducaMasterModel
{
    public function upsertDispositivo(int $contaId, string $deviceId, string $plataforma, ?string $versaoApp): int
    {
        $this->executar(
            'INSERT INTO app_educa_dispositivos (conta_id, device_id, plataforma, versao_app, ultimo_acesso_em)
             VALUES (:conta_id, :device_id, :plataforma, :versao_app, NOW())
             ON DUPLICATE KEY UPDATE plataforma = VALUES(plataforma), versao_app = VALUES(versao_app), ultimo_acesso_em = NOW()',
            ['conta_id' => $contaId, 'device_id' => $deviceId, 'plataforma' => $plataforma, 'versao_app' => $versaoApp]
        );
        $linha = $this->buscarUm(
            'SELECT id FROM app_educa_dispositivos WHERE conta_id = :conta_id AND device_id = :device_id LIMIT 1',
            ['conta_id' => $contaId, 'device_id' => $deviceId]
        );
        return (int) ($linha['id'] ?? 0);
    }

    /** @return array<string, mixed>|null */
    public function buscarDispositivo(int $contaId, string $deviceId): ?array
    {
        return $this->buscarUm(
            'SELECT * FROM app_educa_dispositivos WHERE conta_id = :conta_id AND device_id = :device_id LIMIT 1',
            ['conta_id' => $contaId, 'device_id' => $deviceId]
        );
    }

    public function registrarToken(int $contaId, int $dispositivoId, string $token, string $plataforma): void
    {
        // Um token FCM pertence a um único aparelho/conta: se mudou de dono, transfere.
        $this->executar(
            'INSERT INTO app_educa_tokens_push (conta_id, dispositivo_id, token_hash, fcm_token, plataforma, ativo)
             VALUES (:conta_id, :dispositivo_id, :hash, :token, :plataforma, 1)
             ON DUPLICATE KEY UPDATE conta_id = VALUES(conta_id), dispositivo_id = VALUES(dispositivo_id),
                fcm_token = VALUES(fcm_token), plataforma = VALUES(plataforma), ativo = 1',
            [
                'conta_id' => $contaId, 'dispositivo_id' => $dispositivoId,
                'hash' => hash('sha256', $token), 'token' => $token, 'plataforma' => $plataforma,
            ]
        );
        // Aparelho com token novo: desativa os tokens antigos do mesmo aparelho.
        $this->executar(
            'UPDATE app_educa_tokens_push SET ativo = 0, fcm_token = NULL
             WHERE conta_id = :conta_id AND dispositivo_id = :dispositivo_id AND token_hash <> :hash AND ativo = 1',
            ['conta_id' => $contaId, 'dispositivo_id' => $dispositivoId, 'hash' => hash('sha256', $token)]
        );
    }

    public function desativarTokensDoDispositivo(int $contaId, string $deviceId): int
    {
        return $this->afetar(
            'UPDATE app_educa_tokens_push t
             INNER JOIN app_educa_dispositivos d ON d.id = t.dispositivo_id
             SET t.ativo = 0, t.fcm_token = NULL
             WHERE t.conta_id = :conta_id AND d.device_id = :device_id',
            ['conta_id' => $contaId, 'device_id' => $deviceId]
        );
    }

    public function desativarTokenPorValor(string $token): void
    {
        $this->executar(
            'UPDATE app_educa_tokens_push SET ativo = 0, fcm_token = NULL WHERE token_hash = :hash',
            ['hash' => hash('sha256', $token)]
        );
    }

    public function desativarTodosDaConta(int $contaId): void
    {
        $this->executar(
            'UPDATE app_educa_tokens_push SET ativo = 0, fcm_token = NULL WHERE conta_id = :conta_id',
            ['conta_id' => $contaId]
        );
    }

    /** @return list<array{id:int,fcm_token:string}> */
    public function tokensAtivosDaConta(int $contaId): array
    {
        $linhas = $this->buscarTodos(
            'SELECT id, fcm_token FROM app_educa_tokens_push
             WHERE conta_id = :conta_id AND ativo = 1 AND fcm_token IS NOT NULL',
            ['conta_id' => $contaId]
        );
        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'fcm_token' => (string) $l['fcm_token']], $linhas);
    }

    public function marcarEnvio(int $tokenId): void
    {
        $this->executar('UPDATE app_educa_tokens_push SET ultimo_envio_em = NOW() WHERE id = :id', ['id' => $tokenId]);
    }

    public function removerDispositivosDaConta(int $contaId): void
    {
        $this->executar('DELETE FROM app_educa_dispositivos WHERE conta_id = :conta_id', ['conta_id' => $contaId]);
    }
}
