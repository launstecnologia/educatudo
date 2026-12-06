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
    /**
     * @param array<string,mixed> $filtros
     * @return list<array<string,mixed>>
     */
    public function listar(int $usuarioId, string $aba, int $antesId = 0, int $limite = 40, array $filtros = []): array
    {
        $aba = self::abaValida($aba);
        $limite = max(1, min(100, $limite));
        [$filtroAba, $params] = $this->filtroAba($aba, $usuarioId);
        $params += ['primeira' => (int) ($antesId === 0), 'antes' => $antesId];
        $extra = $this->clausulas($filtros, $params);
        $sql = 'SELECT ' . $this->colunasLista() . '
                FROM ec_conversas c
                JOIN ec_departamentos d ON d.id=c.departamento_id
                JOIN ec_equipe e ON e.departamento_id=d.id
                LEFT JOIN usuarios u ON u.id=c.atendente_id
                WHERE e.usuario_id=:usuario
                  AND (' . $filtroAba . ')
                  AND (:primeira=1 OR c.id<:antes)
                  ' . $extra . '
                ORDER BY ' . $this->ordem((string) ($filtros['ordem'] ?? '')) . '
                LIMIT ' . (int) ($limite + 1);
        $consulta = $this->tenant->prepare($sql);
        $consulta->execute($params);
        return $consulta->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Snapshot leve para sync da lista (sem paginação cursor).
     *
     * @return list<array<string,mixed>>
     */
    /**
     * @param array<string,mixed> $filtros
     * @return list<array<string,mixed>>
     */
    public function listarSync(int $usuarioId, string $aba, int $limite = 40, array $filtros = []): array
    {
        $aba = self::abaValida($aba);
        $limite = max(1, min(80, $limite));
        [$filtroAba, $params] = $this->filtroAba($aba, $usuarioId);
        $extra = $this->clausulas($filtros, $params);
        $sql = 'SELECT ' . $this->colunasLista() . '
                FROM ec_conversas c
                JOIN ec_departamentos d ON d.id=c.departamento_id
                JOIN ec_equipe e ON e.departamento_id=d.id
                LEFT JOIN usuarios u ON u.id=c.atendente_id
                WHERE e.usuario_id=:usuario AND (' . $filtroAba . ') ' . $extra . '
                ORDER BY ' . $this->ordem((string) ($filtros['ordem'] ?? '')) . '
                LIMIT ' . $limite;
        $consulta = $this->tenant->prepare($sql);
        $consulta->execute($params);
        return $consulta->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array{0:string,1:array<string,mixed>} */
    private function filtroAba(string $aba, int $usuarioId): array
    {
        $params = ['usuario' => $usuarioId];
        $sql = match ($aba) {
            self::ABA_MEUS => "c.estado='atribuida' AND c.atendente_id=:atendente",
            self::ABA_FILA => "c.estado='aguardando'",
            default => "c.estado IN ('aguardando','atribuida')",
        };
        if ($aba === self::ABA_MEUS) {
            $params['atendente'] = $usuarioId;
        }
        return [$sql, $params];
    }

    /** @param array<string,mixed> $filtros @param array<string,mixed> $params */
    private function clausulas(array $filtros, array &$params): string
    {
        $sql = '';
        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $limpo = str_replace(['%', '_'], ['\\%', '\\_'], mb_substr($q, 0, 60));
            $params['q'] = '%' . $limpo . '%';
            $sql .= ' AND (c.contato LIKE :q OR c.protocolo LIKE :q OR c.ultima_mensagem_resumo LIKE :q)';
        }
        $prio = (string) ($filtros['prioridade'] ?? '');
        if ($this->temColuna('prioridade') && in_array($prio, ['baixa', 'normal', 'alta'], true)) {
            $params['prio'] = $prio;
            $sql .= ' AND c.prioridade=:prio';
        }
        if (!empty($filtros['nao_lidas'])) {
            $sql .= ' AND c.nao_lidas>0';
        }
        if (!empty($filtros['sem_responsavel'])) {
            $sql .= ' AND c.atendente_id IS NULL';
        }
        if (!empty($filtros['sla']) && $this->temColuna('sla_vence_em')) {
            $sql .= " AND c.sla_vence_em IS NOT NULL AND c.sla_vence_em < UTC_TIMESTAMP() AND c.estado='aguardando'";
        }
        $etiqueta = (int) ($filtros['etiqueta'] ?? 0);
        if ($etiqueta > 0 && $this->temTabela('ec_conversa_etiquetas')) {
            $params['etq'] = $etiqueta;
            $sql .= ' AND EXISTS (SELECT 1 FROM ec_conversa_etiquetas ce WHERE ce.conversa_id=c.id AND ce.etiqueta_id=:etq)';
        }
        return $sql;
    }

    private function ordem(string $ordem): string
    {
        $recente = $this->temColuna('ultima_mensagem_em')
            ? 'COALESCE(c.ultima_mensagem_em, c.ultima_entrada, c.id) DESC, c.id DESC'
            : 'COALESCE(c.ultima_entrada, c.id) DESC, c.id DESC';
        return match ($ordem) {
            'antiga' => 'c.id ASC',
            'espera' => 'COALESCE(c.ultima_entrada, c.id) ASC',
            'prioridade' => $this->temColuna('prioridade')
                ? "FIELD(c.prioridade,'alta','normal','baixa'), c.id DESC"
                : $recente,
            default => $recente,
        };
    }

    private function colunasLista(): string
    {
        $protocolo = $this->temColuna('protocolo')
            ? 'c.protocolo'
            : "CONCAT('EC', LPAD(c.id, 10, '0')) AS protocolo";
        $preview = $this->temColuna('ultima_mensagem_em')
            ? 'c.ultima_mensagem_em,c.ultima_mensagem_resumo,c.nao_lidas'
            : 'c.ultima_entrada AS ultima_mensagem_em, NULL AS ultima_mensagem_resumo, 0 AS nao_lidas';
        $prioridade = $this->temColuna('prioridade') ? 'c.prioridade' : "'normal' AS prioridade";
        $sla = $this->temColuna('sla_vence_em')
            ? "c.sla_vence_em, (c.sla_vence_em IS NOT NULL AND c.sla_vence_em < UTC_TIMESTAMP() AND c.estado='aguardando') AS sla_vencido"
            : 'NULL AS sla_vence_em, 0 AS sla_vencido';
        return "c.id,$protocolo,c.numero_meta,c.contato,c.estado,c.atendente_id,
                $preview,$prioridade,$sla,
                d.nome AS departamento, u.nome AS atendente_nome";
    }

    private function temColuna(string $coluna): bool
    {
        $mapa = $this->mapaColunas();
        return !empty($mapa[$coluna]);
    }

    private function temTabela(string $tabela): bool
    {
        static $cache = [];
        if (isset($cache[$tabela])) {
            return $cache[$tabela];
        }
        if (!preg_match('/^[a-z_]+$/', $tabela)) {
            return $cache[$tabela] = false;
        }
        $consulta = $this->tenant->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
        );
        $consulta->execute([$tabela]);
        return $cache[$tabela] = ((int) $consulta->fetchColumn()) > 0;
    }

    /** @return array<string,true> */
    private function mapaColunas(): array
    {
        static $cache = null;
        if (is_array($cache)) {
            return $cache;
        }
        $consulta = $this->tenant->query(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ec_conversas'"
        );
        $cache = [];
        foreach ($consulta->fetchAll(PDO::FETCH_COLUMN) ?: [] as $nome) {
            $cache[(string) $nome] = true;
        }
        return $cache;
    }

    /** @param array<string,mixed> $get */
    public static function filtrosDe(array $get): array
    {
        $ordem = (string) ($get['ordem'] ?? '');
        if (!in_array($ordem, ['recente', 'antiga', 'espera', 'prioridade'], true)) {
            $ordem = 'recente';
        }
        return [
            'q' => trim((string) ($get['q'] ?? '')),
            'prioridade' => (string) ($get['prioridade'] ?? ''),
            'nao_lidas' => !empty($get['nao_lidas']) ? 1 : 0,
            'sem_responsavel' => !empty($get['sem_responsavel']) ? 1 : 0,
            'sla' => !empty($get['sla']) ? 1 : 0,
            'etiqueta' => max(0, (int) ($get['etiqueta'] ?? 0)),
            'ordem' => $ordem,
        ];
    }
}
