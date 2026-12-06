<?php
/**
 * Planos B2B de TudiCoins (Master): pacote de cota mensal aplicável a uma escola.
 * Catálogo em creditos_planos_escola; vigente em escolas_creditos_plano_atual; trilha em escolas_creditos_plano_historico.
 */

namespace App\Painel\Master\Services;

use App\Core\CreditosDecimalHelper;
use App\Core\Database;

final class MasterPlanoEscolaService
{
    public const CAMPOS_COTA = ['cota_aluno', 'cota_professor', 'cota_admin', 'cota_escola'];

    public static function disponivel(): bool
    {
        try {
            Database::getInstance()->fetch('SELECT 1 FROM creditos_planos_escola LIMIT 1');
            Database::getInstance()->fetch('SELECT 1 FROM escolas_creditos_plano_atual LIMIT 1');
            Database::getInstance()->fetch('SELECT 1 FROM escolas_creditos_plano_historico LIMIT 1');
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @return list<array<string,mixed>> com tabela_nome e escolas_usando
     */
    public static function listar(bool $apenasAtivos = false): array
    {
        $sql = 'SELECT p.*, t.nome AS tabela_nome,
                       (SELECT COUNT(*) FROM escolas_creditos_plano_atual a WHERE a.plano_id = p.id) AS escolas_usando
                FROM creditos_planos_escola p
                LEFT JOIN creditos_tabela_custo t ON t.id = p.tabela_custo_id'
            . ($apenasAtivos ? ' WHERE p.ativo = 1' : '')
            . ' ORDER BY p.ativo DESC, p.nome';
        return Database::getInstance()->fetchAll($sql);
    }

    /** @return array<string,mixed>|null */
    public static function buscar(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = Database::getInstance()->fetch(
            'SELECT p.*, t.nome AS tabela_nome
             FROM creditos_planos_escola p
             LEFT JOIN creditos_tabela_custo t ON t.id = p.tabela_custo_id
             WHERE p.id = ?',
            [$id]
        );
        return $row ?: null;
    }

    /**
     * Cria ou atualiza um plano do catálogo.
     *
     * @param array<string,mixed> $dados
     * @throws \InvalidArgumentException dados inválidos
     */
    public static function salvar(int $id, array $dados): int
    {
        $nome = trim((string) ($dados['nome'] ?? ''));
        if ($nome === '' || mb_strlen($nome) > 120) {
            throw new \InvalidArgumentException('Informe o nome do plano (até 120 caracteres).');
        }
        $descricao = trim((string) ($dados['descricao'] ?? ''));
        if (mb_strlen($descricao) > 255) {
            throw new \InvalidArgumentException('A descrição aceita até 255 caracteres.');
        }
        $cotas = [];
        foreach (self::CAMPOS_COTA as $campo) {
            $v = CreditosDecimalHelper::parsePost($dados[$campo] ?? 0);
            if ($v < 0 || $v > 10000000) {
                throw new \InvalidArgumentException('Cota fora do limite permitido.');
            }
            $cotas[$campo] = round($v, CreditosDecimalHelper::SCALE);
        }
        $modoPool = !empty($dados['modo_pool']) && (string) $dados['modo_pool'] === '1' ? 1 : 0;
        $ativo = !array_key_exists('ativo', $dados) || (string) $dados['ativo'] === '1' ? 1 : 0;

        $db = Database::getInstance();
        $tabelaId = (int) ($dados['tabela_custo_id'] ?? 0);
        if ($tabelaId > 0) {
            $existe = $db->fetch('SELECT id FROM creditos_tabela_custo WHERE id = ?', [$tabelaId]);
            if (!$existe) {
                throw new \InvalidArgumentException('Tabela de preço inválida.');
            }
        } else {
            $tabelaId = 0;
        }

        $params = [
            $nome,
            $descricao !== '' ? $descricao : null,
            $cotas['cota_aluno'],
            $cotas['cota_professor'],
            $cotas['cota_admin'],
            $cotas['cota_escola'],
            $modoPool,
            $tabelaId > 0 ? $tabelaId : null,
            $ativo,
        ];

        if ($id > 0) {
            if (!self::buscar($id)) {
                throw new \InvalidArgumentException('Plano não encontrado.');
            }
            $db->query(
                'UPDATE creditos_planos_escola
                 SET nome = ?, descricao = ?, cota_aluno = ?, cota_professor = ?, cota_admin = ?, cota_escola = ?,
                     modo_pool = ?, tabela_custo_id = ?, ativo = ?
                 WHERE id = ?',
                array_merge($params, [$id])
            );
            return $id;
        }

        return (int) $db->insert(
            'INSERT INTO creditos_planos_escola
                (nome, descricao, cota_aluno, cota_professor, cota_admin, cota_escola, modo_pool, tabela_custo_id, ativo)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            $params
        );
    }

    public static function alternarAtivo(int $id): void
    {
        if ($id <= 0) {
            return;
        }
        Database::getInstance()->query('UPDATE creditos_planos_escola SET ativo = IF(ativo = 1, 0, 1) WHERE id = ?', [$id]);
    }

    /** @return array<string,mixed>|null plano vigente da escola (com dados do plano) */
    public static function atual(int $escolaId): ?array
    {
        $row = Database::getInstance()->fetch(
            'SELECT a.escola_id, a.plano_id, a.aplicado_em, a.aplicado_por, p.nome, p.descricao, p.cota_aluno, p.cota_professor,
                    p.cota_admin, p.cota_escola, p.modo_pool, p.tabela_custo_id, p.ativo, t.nome AS tabela_nome
             FROM escolas_creditos_plano_atual a
             INNER JOIN creditos_planos_escola p ON p.id = a.plano_id
             LEFT JOIN creditos_tabela_custo t ON t.id = p.tabela_custo_id
             WHERE a.escola_id = ?',
            [$escolaId]
        );
        return $row ?: null;
    }

    /** @return list<array<string,mixed>> */
    public static function historico(int $escolaId, int $limite = 15): array
    {
        $limite = max(1, min(100, $limite));
        return Database::getInstance()->fetchAll(
            'SELECT id, plano_id, plano_nome, acao, observacao, executado_por, created_at
             FROM escolas_creditos_plano_historico
             WHERE escola_id = ?
             ORDER BY id DESC
             LIMIT ' . $limite,
            [$escolaId]
        );
    }

    /**
     * Marca o plano como vigente e grava a trilha.
     *
     * @param array<string,mixed> $plano linha de creditos_planos_escola
     */
    public static function registrarAplicacao(int $escolaId, array $plano, string $por, ?string $observacao): void
    {
        $db = Database::getInstance();
        $db->query(
            'INSERT INTO escolas_creditos_plano_atual (escola_id, plano_id, aplicado_em, aplicado_por)
             VALUES (?, ?, NOW(), ?)
             ON DUPLICATE KEY UPDATE plano_id = VALUES(plano_id), aplicado_em = NOW(), aplicado_por = VALUES(aplicado_por)',
            [$escolaId, (int) $plano['id'], $por]
        );
        $snapshot = [];
        foreach (array_merge(self::CAMPOS_COTA, ['modo_pool', 'tabela_custo_id']) as $campo) {
            $snapshot[$campo] = $plano[$campo] ?? null;
        }
        $db->insert(
            "INSERT INTO escolas_creditos_plano_historico
                (escola_id, plano_id, plano_nome, acao, snapshot_json, observacao, executado_por)
             VALUES (?, ?, ?, 'aplicado', ?, ?, ?)",
            [
                $escolaId,
                (int) $plano['id'],
                (string) $plano['nome'],
                json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                $observacao,
                $por,
            ]
        );
    }

    public static function registrarRemocao(int $escolaId, string $por, ?string $observacao): void
    {
        $atual = self::atual($escolaId);
        if ($atual === null) {
            return;
        }
        $db = Database::getInstance();
        $db->query('DELETE FROM escolas_creditos_plano_atual WHERE escola_id = ?', [$escolaId]);
        $db->insert(
            "INSERT INTO escolas_creditos_plano_historico
                (escola_id, plano_id, plano_nome, acao, observacao, executado_por)
             VALUES (?, ?, ?, 'removido', ?, ?)",
            [$escolaId, (int) $atual['plano_id'], (string) $atual['nome'], $observacao, $por]
        );
    }
}
