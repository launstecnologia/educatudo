<?php

namespace App\Modulos\AppEduca\Models;

/** Sessões com refresh rotativo (app_educa_sessoes). */
class AppEducaSessaoModel extends AppEducaMasterModel
{
    public function criar(string $id, int $contaId, ?int $dispositivoId, string $refreshHash, string $expiraEm, ?string $ip, ?string $userAgent): string
    {
        $this->executar(
            'INSERT INTO app_educa_sessoes (id, conta_id, dispositivo_id, refresh_token_hash, expira_em, ip, user_agent, ultimo_uso_em)
             VALUES (:id, :conta_id, :dispositivo_id, :refresh_hash, :expira_em, :ip, :user_agent, NOW())',
            [
                'id' => $id, 'conta_id' => $contaId, 'dispositivo_id' => $dispositivoId,
                'refresh_hash' => $refreshHash, 'expira_em' => $expiraEm,
                'ip' => $ip, 'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
            ]
        );
        return $id;
    }

    /** @return array<string, mixed>|null */
    public function buscarPorId(string $id): ?array
    {
        return $this->buscarUm('SELECT * FROM app_educa_sessoes WHERE id = :id LIMIT 1', ['id' => $id]);
    }

    /** Sessão válida (não revogada, não expirada) junto da conta ativa. @return array<string, mixed>|null */
    public function buscarAtivaComConta(string $id, int $contaId): ?array
    {
        return $this->buscarUm(
            "SELECT s.id AS sessao_id, s.vinculo_ativo_id, c.*
             FROM app_educa_sessoes s
             INNER JOIN app_educa_contas c ON c.id = s.conta_id
             WHERE s.id = :id AND s.conta_id = :conta_id
               AND s.revogada_em IS NULL AND s.expira_em > NOW()
               AND c.status IN ('ativa','exclusao_pendente')
             LIMIT 1",
            ['id' => $id, 'conta_id' => $contaId]
        );
    }

    /**
     * Rotaciona o refresh de forma atômica: só um cliente vence a corrida.
     * @return bool true se esta chamada aplicou a rotação
     */
    public function rotacionar(string $id, string $novoHash, string $hashAnterior): bool
    {
        return $this->afetar(
            'UPDATE app_educa_sessoes
             SET refresh_token_hash = :novo, refresh_anterior_hash = :anterior, ultimo_uso_em = NOW()
             WHERE id = :id AND refresh_token_hash = :atual AND revogada_em IS NULL',
            [
                'novo' => $novoHash,
                'anterior' => $hashAnterior,
                'id' => $id,
                'atual' => $hashAnterior,
            ]
        ) === 1;
    }

    public function revogar(string $id): void
    {
        $this->executar(
            'UPDATE app_educa_sessoes SET revogada_em = NOW() WHERE id = :id AND revogada_em IS NULL',
            ['id' => $id]
        );
    }

    public function revogarDaConta(int $contaId, ?string $exceto = null): int
    {
        if ($exceto === null) {
            return $this->afetar(
                'UPDATE app_educa_sessoes SET revogada_em = NOW() WHERE conta_id = :conta_id AND revogada_em IS NULL',
                ['conta_id' => $contaId]
            );
        }
        return $this->afetar(
            'UPDATE app_educa_sessoes SET revogada_em = NOW()
             WHERE conta_id = :conta_id AND revogada_em IS NULL AND id <> :exceto',
            ['conta_id' => $contaId, 'exceto' => $exceto]
        );
    }

    public function limparSelecaoDoVinculo(int $vinculoId): void
    {
        $this->executar(
            'UPDATE app_educa_sessoes SET vinculo_ativo_id = NULL WHERE vinculo_ativo_id = :vinculo_id',
            ['vinculo_id' => $vinculoId]
        );
    }

    public function selecionarVinculo(string $id, ?int $vinculoId): void
    {
        $this->executar(
            'UPDATE app_educa_sessoes SET vinculo_ativo_id = :vinculo_id WHERE id = :id',
            ['vinculo_id' => $vinculoId, 'id' => $id]
        );
    }

    /** Limpeza de sessões expiradas há mais de N dias (cron). */
    public function expurgarExpiradas(int $dias): int
    {
        return $this->afetar(
            'DELETE FROM app_educa_sessoes WHERE expira_em < :limite',
            ['limite' => self::agora(-$dias * 86400)]
        );
    }
}
