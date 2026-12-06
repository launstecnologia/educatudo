<?php

namespace App\Modulos\EducaConnect\Services;

use PDO;

/** Listagem e contadores da inbox (Meus / Fila / Todos). */
final class ConversaListaService
{
    public const ABA_MEUS = 'meus';
    public const ABA_FILA = 'fila';
    public const ABA_TODOS = 'todos';

    public function __construct(private PDO $tenant)
    {
    }

    public static function abaValida(string $aba): string
    {
        return in_array($aba, [self::ABA_MEUS, self::ABA_FILA, self::ABA_TODOS], true)
            ? $aba
            : self::ABA_TODOS;
    }

    /**
     * @return array{meus:int,fila:int,todos:int}
     */
    public function contadores(int $usuarioId): array
    {
        if ($usuarioId < 1) {
            return ['meus' => 0, 'fila' => 0, 'todos' => 0];
        }
        $base = 'SELECT
            SUM(CASE WHEN c.estado=\'atribuida\' AND c.atendente_id=:u1 THEN 1 ELSE 0 END) AS meus,
            SUM(CASE WHEN c.estado=\'aguardando\' THEN 1 ELSE 0 END) AS fila,
            SUM(CASE WHEN c.estado IN (\'aguardando\',\'atribuida\') THEN 1 ELSE 0 END) AS todos
         FROM ec_conversas c
         JOIN ec_equipe e ON e.departamento_id=c.departamento_id
         WHERE e.usuario_id=:u2';
        $consulta = $this->tenant->prepare($base);
        $consulta->execute(['u1' => $usuarioId, 'u2' => $usuarioId]);
        $row = $consulta->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'meus' => (int) ($row['meus'] ?? 0),
            'fila' => (int) ($row['fila'] ?? 0),
            'todos' => (int) ($row['todos'] ?? 0),
        ];
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listar(int $usuarioId, string $aba, int $antesId = 0, int $limite = 40): array
    {
        $aba = self::abaValida($aba);
        $limite = max(1, min(100, $limite));
        $filtroAba = match ($aba) {
            self::ABA_MEUS => "c.estado='atribuida' AND c.atendente_id=:atendente",
            self::ABA_FILA => "c.estado='aguardando'",
            default => "c.estado IN ('aguardando','atribuida')",
        };
        $params = ['usuario' => $usuarioId, 'primeira' => (int) ($antesId === 0), 'antes' => $antesId];
        if ($aba === self::ABA_MEUS) {
            $params['atendente'] = $usuarioId;
        }
        $sql = "SELECT c.id,c.protocolo,c.numero_meta,c.contato,c.estado,c.atendente_id,
                       c.ultima_mensagem_em,c.ultima_mensagem_resumo,c.nao_lidas,c.prioridade,
                       d.nome AS departamento, u.nome AS atendente_nome
                FROM ec_conversas c
                JOIN ec_departamentos d ON d.id=c.departamento_id
                JOIN ec_equipe e ON e.departamento_id=d.id
                LEFT JOIN usuarios u ON u.id=c.atendente_id
                WHERE e.usuario_id=:usuario
                  AND ($filtroAba)
                  AND (:primeira=1 OR c.id<:antes)
                ORDER BY c.id DESC
                LIMIT " . (int) ($limite + 1);
        $consulta = $this->tenant->prepare($sql);
        $consulta->execute($params);
        return $consulta->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Snapshot leve para sync da lista (sem paginação cursor).
     *
     * @return list<array<string,mixed>>
     */
    public function listarSync(int $usuarioId, string $aba, int $limite = 40): array
    {
        $aba = self::abaValida($aba);
        $limite = max(1, min(80, $limite));
        $filtroAba = match ($aba) {
            self::ABA_MEUS => "c.estado='atribuida' AND c.atendente_id=:atendente",
            self::ABA_FILA => "c.estado='aguardando'",
            default => "c.estado IN ('aguardando','atribuida')",
        };
        $params = ['usuario' => $usuarioId];
        if ($aba === self::ABA_MEUS) {
            $params['atendente'] = $usuarioId;
        }
        $sql = "SELECT c.id,c.protocolo,c.numero_meta,c.contato,c.estado,c.atendente_id,
                       c.ultima_mensagem_em,c.ultima_mensagem_resumo,c.nao_lidas,c.prioridade,
                       d.nome AS departamento, u.nome AS atendente_nome
                FROM ec_conversas c
                JOIN ec_departamentos d ON d.id=c.departamento_id
                JOIN ec_equipe e ON e.departamento_id=d.id
                LEFT JOIN usuarios u ON u.id=c.atendente_id
                WHERE e.usuario_id=:usuario AND ($filtroAba)
                ORDER BY COALESCE(c.ultima_mensagem_em, c.ultima_entrada, c.id) DESC, c.id DESC
                LIMIT " . $limite;
        $consulta = $this->tenant->prepare($sql);
        $consulta->execute($params);
        return $consulta->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
