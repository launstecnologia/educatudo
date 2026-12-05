<?php

namespace App\Modulos\AppEduca\Models;

/** Eventos de notificação (app_educa_eventos_notificacao) e marcadores de sincronização. */
class AppEducaNotificacaoModel extends AppEducaMasterModel
{
    /**
     * Insere de forma idempotente (escola, responsável, origem). Devolve true se criou.
     *
     * @param array<string, mixed>|null $dados
     */
    public function inserirEvento(int $escolaId, int $responsavelId, ?int $alunoId, string $tipo, string $titulo, string $corpo,
        ?array $dados, string $origemTipo, int $origemId): bool
    {
        $afetadas = $this->afetar(
            "INSERT IGNORE INTO app_educa_eventos_notificacao
                (uuid, escola_id, responsavel_id, aluno_id, tipo, titulo, corpo, dados_json, origem_tipo, origem_id, status, enviar_apos)
             VALUES (:uuid, :escola_id, :responsavel_id, :aluno_id, :tipo, :titulo, :corpo, :dados, :origem_tipo, :origem_id, 'pendente', NOW())",
            [
                'uuid' => self::uuid(), 'escola_id' => $escolaId, 'responsavel_id' => $responsavelId, 'aluno_id' => $alunoId,
                'tipo' => mb_substr($tipo, 0, 60), 'titulo' => mb_substr($titulo, 0, 160), 'corpo' => mb_substr($corpo, 0, 500),
                'dados' => self::jsonOuNulo($dados), 'origem_tipo' => mb_substr($origemTipo, 0, 40), 'origem_id' => $origemId,
            ]
        );
        return $afetadas > 0;
    }

    /** @return list<array<string, mixed>> */
    public function pendentes(int $limite): array
    {
        $limite = max(1, min(500, $limite));
        return $this->buscarTodos(
            "SELECT * FROM app_educa_eventos_notificacao
             WHERE status = 'pendente' AND (enviar_apos IS NULL OR enviar_apos <= NOW()) AND tentativas < 5
             ORDER BY id ASC LIMIT {$limite}"
        );
    }

    public function marcarEnviado(int $id): void
    {
        $this->executar(
            "UPDATE app_educa_eventos_notificacao SET status = 'enviado', enviado_em = NOW(), erro = NULL WHERE id = :id",
            ['id' => $id]
        );
    }

    public function marcarIgnorado(int $id, string $motivo): void
    {
        $this->executar(
            "UPDATE app_educa_eventos_notificacao SET status = 'ignorado', erro = :erro WHERE id = :id",
            ['erro' => mb_substr($motivo, 0, 255), 'id' => $id]
        );
    }

    public function registrarFalha(int $id, string $erro): void
    {
        $this->executar(
            "UPDATE app_educa_eventos_notificacao
             SET status = CASE WHEN tentativas + 1 >= 5 THEN 'falhou' ELSE 'pendente' END,
                 tentativas = tentativas + 1, erro = :erro,
                 enviar_apos = :proxima
             WHERE id = :id",
            ['erro' => mb_substr($erro, 0, 255), 'proxima' => self::agora(300), 'id' => $id]
        );
    }

    /**
     * Histórico central da conta: eventos dos pares (escola, responsável) dos vínculos ativos.
     *
     * @param list<array{escola_id:int,responsavel_id:int}> $pares
     * @return list<array<string, mixed>>
     */
    public function listarDosPares(array $pares, int $limite = 100): array
    {
        if ($pares === []) {
            return [];
        }
        $limite = max(1, min(200, $limite));
        $condicoes = [];
        $params = [];
        foreach (array_values($pares) as $i => $par) {
            $condicoes[] = "(n.escola_id = :e{$i} AND n.responsavel_id = :r{$i})";
            $params['e' . $i] = (int) $par['escola_id'];
            $params['r' . $i] = (int) $par['responsavel_id'];
        }
        return $this->buscarTodos(
            "SELECT n.uuid, n.escola_id, n.aluno_id, n.tipo, n.titulo, n.corpo, n.dados_json, n.status, n.criado_em, n.enviado_em, n.lido_em
             FROM app_educa_eventos_notificacao n
             WHERE " . implode(' OR ', $condicoes) . "
             ORDER BY n.id DESC LIMIT {$limite}",
            $params
        );
    }

    /** Marca como lida somente se o evento pertencer a um dos pares (ownership). */
    public function marcarLido(string $uuid, array $pares): bool
    {
        if ($pares === []) {
            return false;
        }
        $condicoes = [];
        $params = ['uuid' => $uuid];
        foreach (array_values($pares) as $i => $par) {
            $condicoes[] = "(escola_id = :e{$i} AND responsavel_id = :r{$i})";
            $params['e' . $i] = (int) $par['escola_id'];
            $params['r' . $i] = (int) $par['responsavel_id'];
        }
        return $this->afetar(
            'UPDATE app_educa_eventos_notificacao SET lido_em = COALESCE(lido_em, NOW())
             WHERE uuid = :uuid AND (' . implode(' OR ', $condicoes) . ')',
            $params
        ) > 0;
    }

    public function existeDosPares(string $uuid, array $pares): bool
    {
        if ($pares === []) {
            return false;
        }
        $condicoes = [];
        $params = ['uuid' => $uuid];
        foreach (array_values($pares) as $i => $par) {
            $condicoes[] = "(escola_id = :e{$i} AND responsavel_id = :r{$i})";
            $params['e' . $i] = (int) $par['escola_id'];
            $params['r' . $i] = (int) $par['responsavel_id'];
        }
        return $this->buscarUm(
            'SELECT 1 AS ok FROM app_educa_eventos_notificacao WHERE uuid = :uuid AND (' . implode(' OR ', $condicoes) . ') LIMIT 1',
            $params
        ) !== null;
    }

    public function obterMarcador(int $escolaId, string $fonte): int
    {
        $linha = $this->buscarUm(
            'SELECT ultimo_id FROM app_educa_push_marcadores WHERE escola_id = :escola_id AND fonte = :fonte LIMIT 1',
            ['escola_id' => $escolaId, 'fonte' => $fonte]
        );
        return (int) ($linha['ultimo_id'] ?? 0);
    }

    public function gravarMarcador(int $escolaId, string $fonte, int $ultimoId): void
    {
        $this->executar(
            'INSERT INTO app_educa_push_marcadores (escola_id, fonte, ultimo_id) VALUES (:escola_id, :fonte, :ultimo_id)
             ON DUPLICATE KEY UPDATE ultimo_id = GREATEST(ultimo_id, VALUES(ultimo_id))',
            ['escola_id' => $escolaId, 'fonte' => $fonte, 'ultimo_id' => $ultimoId]
        );
    }

    public function expurgarAntigos(int $dias): int
    {
        return $this->afetar(
            "DELETE FROM app_educa_eventos_notificacao WHERE criado_em < :limite AND status IN ('enviado','falhou','ignorado')",
            ['limite' => self::agora(-$dias * 86400)]
        );
    }
}
