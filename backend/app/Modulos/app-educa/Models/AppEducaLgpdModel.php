<?php

namespace App\Modulos\AppEduca\Models;

/** Auditoria, consentimentos e solicitações de exclusão (LGPD). */
class AppEducaLgpdModel extends AppEducaMasterModel
{
    /** @param array<string, mixed>|null $detalhes */
    public function gravarAuditoria(?int $contaId, ?int $escolaId, ?int $vinculoId, string $acao, string $ator, ?int $atorId,
        ?string $ip, ?string $userAgent, ?string $requestId, ?array $detalhes): void
    {
        $this->executar(
            'INSERT INTO app_educa_auditoria (conta_id, escola_id, vinculo_id, acao, ator, ator_id, ip, user_agent, request_id, detalhes_json)
             VALUES (:conta_id, :escola_id, :vinculo_id, :acao, :ator, :ator_id, :ip, :user_agent, :request_id, :detalhes)',
            [
                'conta_id' => $contaId, 'escola_id' => $escolaId, 'vinculo_id' => $vinculoId,
                'acao' => mb_substr($acao, 0, 80), 'ator' => $ator, 'ator_id' => $atorId,
                'ip' => $ip, 'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
                'request_id' => $requestId, 'detalhes' => self::jsonOuNulo($detalhes),
            ]
        );
    }

    /** @return list<array<string, mixed>> */
    public function auditoriaDaEscola(int $escolaId, int $limite = 100): array
    {
        $limite = max(1, min(300, $limite));
        return $this->buscarTodos(
            "SELECT id, conta_id, vinculo_id, acao, ator, criado_em FROM app_educa_auditoria
             WHERE escola_id = :escola_id ORDER BY id DESC LIMIT {$limite}",
            ['escola_id' => $escolaId]
        );
    }

    public function registrarConsentimento(int $contaId, string $tipo, string $versao, bool $aceito, ?string $ip, ?string $userAgent): int
    {
        return $this->inserir(
            'INSERT INTO app_educa_consentimentos (conta_id, tipo, versao, aceito, ip, user_agent, revogado_em)
             VALUES (:conta_id, :tipo, :versao, :aceito, :ip, :user_agent, :revogado)',
            [
                'conta_id' => $contaId, 'tipo' => mb_substr($tipo, 0, 40), 'versao' => mb_substr($versao, 0, 20),
                'aceito' => $aceito ? 1 : 0, 'ip' => $ip,
                'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
                'revogado' => $aceito ? null : self::agora(),
            ]
        );
    }

    /** Último consentimento por tipo. @return list<array<string, mixed>> */
    public function consentimentosAtuais(int $contaId): array
    {
        return $this->buscarTodos(
            'SELECT c.tipo, c.versao, c.aceito, c.criado_em, c.revogado_em
             FROM app_educa_consentimentos c
             INNER JOIN (SELECT tipo, MAX(id) AS max_id FROM app_educa_consentimentos WHERE conta_id = :conta_id GROUP BY tipo) u
                     ON u.max_id = c.id
             ORDER BY c.tipo ASC',
            ['conta_id' => $contaId]
        );
    }

    /** @return array<string, mixed>|null */
    public function exclusaoPendente(int $contaId): ?array
    {
        return $this->buscarUm(
            "SELECT * FROM app_educa_solicitacoes_exclusao WHERE conta_id = :conta_id AND status = 'pendente' ORDER BY id DESC LIMIT 1",
            ['conta_id' => $contaId]
        );
    }

    public function criarSolicitacaoExclusao(int $contaId, ?string $motivo, string $executarApos): string
    {
        $uuid = self::uuid();
        $this->executar(
            'INSERT INTO app_educa_solicitacoes_exclusao (uuid, conta_id, motivo, executar_apos)
             VALUES (:uuid, :conta_id, :motivo, :executar_apos)',
            ['uuid' => $uuid, 'conta_id' => $contaId, 'motivo' => $motivo !== null ? mb_substr($motivo, 0, 255) : null, 'executar_apos' => $executarApos]
        );
        return $uuid;
    }

    public function cancelarSolicitacoes(int $contaId): int
    {
        return $this->afetar(
            "UPDATE app_educa_solicitacoes_exclusao SET status = 'cancelada', cancelada_em = NOW()
             WHERE conta_id = :conta_id AND status = 'pendente'",
            ['conta_id' => $contaId]
        );
    }

    /** @return list<array<string, mixed>> solicitações vencidas e ainda pendentes */
    public function solicitacoesVencidas(int $limite = 50): array
    {
        $limite = max(1, min(200, $limite));
        return $this->buscarTodos(
            "SELECT s.id, s.uuid, s.conta_id FROM app_educa_solicitacoes_exclusao s
             WHERE s.status = 'pendente' AND s.executar_apos <= NOW()
             ORDER BY s.id ASC LIMIT {$limite}"
        );
    }

    public function marcarSolicitacaoExecutada(int $id): void
    {
        $this->executar(
            "UPDATE app_educa_solicitacoes_exclusao SET status = 'executada', executada_em = NOW() WHERE id = :id",
            ['id' => $id]
        );
    }

    public function removerConsentimentosDaConta(int $contaId): void
    {
        $this->executar('DELETE FROM app_educa_consentimentos WHERE conta_id = :conta_id', ['conta_id' => $contaId]);
    }

    public function expurgarAuditoriaAntiga(int $dias): int
    {
        return $this->afetar(
            'DELETE FROM app_educa_auditoria WHERE criado_em < :limite',
            ['limite' => self::agora(-$dias * 86400)]
        );
    }
}
