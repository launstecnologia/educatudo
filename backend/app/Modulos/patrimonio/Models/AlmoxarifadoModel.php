<?php

namespace App\Modulos\Patrimonio\Models;

use App\Core\Database;
use App\Modulos\Patrimonio\Services\RecursosUnidade;
use RuntimeException;

require_once dirname(__DIR__) . '/Services/RecursosUnidade.php';

/**
 * Consultas e gravações do Almoxarifado.
 *
 * O catálogo de itens, os fornecedores e as categorias são da escola inteira.
 * Depósito pertence a uma unidade; lote, movimentação e requisição herdam a
 * unidade do depósito. Toda leitura passa pelo filtro da unidade marcada no topo.
 */
class AlmoxarifadoModel
{
    public const TIPOS_DEPOSITO = [
        'central' => 'Central',
        'cantina' => 'Cantina',
        'laboratorio' => 'Laboratório',
        'limpeza' => 'Limpeza',
        'secretaria' => 'Secretaria',
        'outro' => 'Outro',
    ];

    public const TIPOS_MOVIMENTO = [
        'entrada' => 'Entrada',
        'saida' => 'Saída',
        'transferencia' => 'Transferência',
        'ajuste' => 'Ajuste de inventário',
        'baixa' => 'Baixa (perda/vencimento)',
    ];

    public const STATUS_REQUISICAO = [
        'pendente' => 'Pendente',
        'aprovada' => 'Aprovada',
        'atendida' => 'Atendida',
        'rejeitada' => 'Rejeitada',
        'cancelada' => 'Cancelada',
    ];

    /** @var Database|object Conexão do tenant (pode ser o wrapper de monitoramento) */
    private $db;

    public function __construct($db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function db()
    {
        return $this->db;
    }

    // ------------------------------------------------------------------
    // Esquema
    // ------------------------------------------------------------------

    /** 'ok' | 'sem_modulo' (falta 2026_07_02) | 'sem_unidade' (falta 2026_12_09) */
    public function esquema(): string
    {
        if (!$this->db->tableExists('inventory_items') || !$this->db->tableExists('inventory_movements')) {
            return 'sem_modulo';
        }
        if (!$this->db->tableExists('inventory_categories') || !$this->temColuna('inventory_warehouses', 'unidade_id')) {
            return 'sem_unidade';
        }

        return 'ok';
    }

    private function temColuna(string $tabela, string $coluna): bool
    {
        try {
            return $this->db->fetch(
                'SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c LIMIT 1',
                ['t' => $tabela, 'c' => $coluna]
            ) !== false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ------------------------------------------------------------------
    // Painel
    // ------------------------------------------------------------------

    public function indicadores(): array
    {
        [$wu, $pu] = $this->filtroDeposito('w', 'ind');
        $estoque = $this->db->fetch(
            "SELECT COALESCE(SUM(l.quantidade_atual * l.custo_unitario), 0) AS valor,
                    COUNT(DISTINCT l.item_id) AS itens_com_saldo
             FROM inventory_lots l
             JOIN inventory_warehouses w ON w.id = l.warehouse_id
             WHERE l.quantidade_atual > 0{$wu}",
            $pu
        ) ?: [];
        [$wr, $pr] = $this->filtroDeposito('w', 'req');
        $pendentes = $this->db->fetch(
            "SELECT COUNT(*) AS n FROM inventory_requisitions r
             JOIN inventory_warehouses w ON w.id = r.warehouse_id
             WHERE r.status IN ('pendente','aprovada'){$wr}",
            $pr
        ) ?: [];
        [$wd, $pd] = $this->filtroDeposito('w', 'dep');
        $depositos = $this->db->fetch(
            "SELECT COUNT(*) AS n, SUM(CASE WHEN w.unidade_id IS NULL THEN 1 ELSE 0 END) AS sem_unidade
             FROM inventory_warehouses w WHERE w.ativo = 1{$wd}",
            $pd
        ) ?: [];

        return [
            'itens_ativos' => (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM inventory_items WHERE ativo = 1')['n'] ?? 0),
            'itens_com_saldo' => (int) ($estoque['itens_com_saldo'] ?? 0),
            'valor_estoque' => (float) ($estoque['valor'] ?? 0),
            'requisicoes_abertas' => (int) ($pendentes['n'] ?? 0),
            'depositos' => (int) ($depositos['n'] ?? 0),
            'depositos_sem_unidade' => (int) ($depositos['sem_unidade'] ?? 0),
            'abaixo_minimo' => $this->contarItens(['situacao' => 'abaixo_minimo']),
            'vencendo' => count($this->lotesVencendo(30, 500)),
        ];
    }

    public function lotesVencendo(int $dias = 30, int $limite = 10): array
    {
        [$wu, $pu] = $this->filtroDeposito('w', 'venc');
        $pu['dias'] = $dias;

        return $this->db->fetchAll(
            "SELECT l.*, i.descricao AS item_descricao, i.codigo AS item_codigo, i.unidade_medida,
                    w.nome AS deposito_nome, w.unidade_id
             FROM inventory_lots l
             JOIN inventory_items i ON i.id = l.item_id
             JOIN inventory_warehouses w ON w.id = l.warehouse_id
             WHERE l.quantidade_atual > 0 AND l.validade IS NOT NULL
               AND l.validade <= DATE_ADD(CURDATE(), INTERVAL :dias DAY){$wu}
             ORDER BY l.validade ASC
             LIMIT " . max(1, $limite),
            $pu
        ) ?: [];
    }

    // ------------------------------------------------------------------
    // Categorias
    // ------------------------------------------------------------------

    public function categorias(string $tipo = 'consumo', bool $apenasAtivas = false): array
    {
        $contagem = $tipo === 'patrimonio'
            ? "(SELECT COUNT(*) FROM patrimony_assets i WHERE i.categoria_id = c.id AND i.status <> 'baixado')"
            : '(SELECT COUNT(*) FROM inventory_items i WHERE i.categoria_id = c.id)';
        $sql = "SELECT c.*, {$contagem} AS total_itens
                FROM inventory_categories c WHERE c.tipo = :tipo";
        if ($apenasAtivas) {
            $sql .= ' AND c.ativo = 1';
        }

        return $this->db->fetchAll($sql . ' ORDER BY c.ativo DESC, c.nome ASC', ['tipo' => $tipo]) ?: [];
    }

    public function categoria(int $id): ?array
    {
        $row = $this->db->fetch('SELECT * FROM inventory_categories WHERE id = :id', ['id' => $id]);

        return $row ?: null;
    }

    public function salvarCategoria(string $tipo, string $nome, ?int $id = null): void
    {
        $nome = trim($nome);
        if ($nome === '') {
            throw new RuntimeException('Informe o nome da categoria.');
        }
        $existe = $this->db->fetch(
            'SELECT id FROM inventory_categories WHERE tipo = :tipo AND nome = :nome AND id <> :id',
            ['tipo' => $tipo, 'nome' => $nome, 'id' => (int) $id]
        );
        if ($existe) {
            throw new RuntimeException('Já existe uma categoria com esse nome.');
        }
        if ($id) {
            $this->db->update('UPDATE inventory_categories SET nome = :nome WHERE id = :id', ['nome' => $nome, 'id' => $id]);
            return;
        }
        $this->db->insert('INSERT INTO inventory_categories (tipo, nome) VALUES (:tipo, :nome)', ['tipo' => $tipo, 'nome' => $nome]);
    }

    public function alternarCategoria(int $id): void
    {
        $this->db->update('UPDATE inventory_categories SET ativo = 1 - ativo WHERE id = :id', ['id' => $id]);
    }

    // ------------------------------------------------------------------
    // Depósitos
    // ------------------------------------------------------------------

    public function listarDepositos(array $f = []): array
    {
        $where = ['1=1'];
        $params = [];
        RecursosUnidade::aplicar($where, $params, 'w', 'dl');
        if (($f['q'] ?? '') !== '') {
            $where[] = $this->like($params, 'qd', $f['q'], ['w.nome', 'w.responsavel_nome']);
        }
        if (($f['status'] ?? '') === 'ativos') {
            $where[] = 'w.ativo = 1';
        } elseif (($f['status'] ?? '') === 'inativos') {
            $where[] = 'w.ativo = 0';
        }

        return $this->db->fetchAll(
            'SELECT w.*,
                    (SELECT COALESCE(SUM(l.quantidade_atual * l.custo_unitario), 0) FROM inventory_lots l WHERE l.warehouse_id = w.id) AS valor_estoque,
                    (SELECT COUNT(DISTINCT l.item_id) FROM inventory_lots l WHERE l.warehouse_id = w.id AND l.quantidade_atual > 0) AS itens_com_saldo
             FROM inventory_warehouses w
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY w.ativo DESC, w.nome ASC',
            $params
        ) ?: [];
    }

    /** Depósitos ativos que o usuário enxerga (para selects). */
    public function depositosAtivos(): array
    {
        return $this->listarDepositos(['status' => 'ativos']);
    }

    /** Depósitos ativos de qualquer unidade a que o usuário tem acesso (destino de transferência). */
    public function depositosDestino(): array
    {
        $rows = $this->db->fetchAll('SELECT * FROM inventory_warehouses WHERE ativo = 1 ORDER BY nome ASC') ?: [];

        return array_values(array_filter(
            $rows,
            static fn (array $w): bool => RecursosUnidade::acessa(isset($w['unidade_id']) ? (int) $w['unidade_id'] : null)
        ));
    }

    public function deposito(int $id): ?array
    {
        $row = $this->db->fetch('SELECT * FROM inventory_warehouses WHERE id = :id', ['id' => $id]);

        return $row ?: null;
    }

    public function salvarDeposito(array $d, ?int $id = null): void
    {
        if (trim((string) ($d['nome'] ?? '')) === '') {
            throw new RuntimeException('Informe o nome do depósito.');
        }
        $params = [
            'nome' => trim((string) $d['nome']),
            'tipo' => array_key_exists($d['tipo'] ?? '', self::TIPOS_DEPOSITO) ? $d['tipo'] : 'central',
            'unidade_id' => ($d['unidade_id'] ?? 0) > 0 ? (int) $d['unidade_id'] : null,
            'responsavel' => trim((string) ($d['responsavel_nome'] ?? '')),
        ];
        if ($id) {
            $params['id'] = $id;
            $this->db->update(
                'UPDATE inventory_warehouses SET nome = :nome, tipo = :tipo, unidade_id = :unidade_id,
                        responsavel_nome = :responsavel, updated_at = NOW() WHERE id = :id',
                $params
            );
            return;
        }
        $this->db->insert(
            'INSERT INTO inventory_warehouses (nome, tipo, unidade_id, responsavel_nome, ativo)
             VALUES (:nome, :tipo, :unidade_id, :responsavel, 1)',
            $params
        );
    }

    public function saldoDeposito(int $id): float
    {
        return (float) ($this->db->fetch(
            'SELECT COALESCE(SUM(quantidade_atual), 0) AS q FROM inventory_lots WHERE warehouse_id = :id',
            ['id' => $id]
        )['q'] ?? 0);
    }

    public function alternarDeposito(int $id): void
    {
        $this->db->update('UPDATE inventory_warehouses SET ativo = 1 - ativo, updated_at = NOW() WHERE id = :id', ['id' => $id]);
    }

    // ------------------------------------------------------------------
    // Fornecedores
    // ------------------------------------------------------------------

    public function listarFornecedores(array $f = []): array
    {
        $where = ['1=1'];
        $params = [];
        if (($f['q'] ?? '') !== '') {
            $where[] = $this->like($params, 'qf', $f['q'], ['s.nome', 's.cnpj', 's.contato', 's.email']);
        }
        if (($f['status'] ?? '') === 'ativos') {
            $where[] = 's.ativo = 1';
        } elseif (($f['status'] ?? '') === 'inativos') {
            $where[] = 's.ativo = 0';
        }

        return $this->db->fetchAll(
            'SELECT s.*,
                    (SELECT COUNT(*) FROM inventory_movements m WHERE m.fornecedor_id = s.id AND m.tipo = \'entrada\') AS total_entradas,
                    (SELECT MAX(m.created_at) FROM inventory_movements m WHERE m.fornecedor_id = s.id) AS ultima_entrada
             FROM inventory_suppliers s
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY s.ativo DESC, s.nome ASC',
            $params
        ) ?: [];
    }

    public function fornecedoresAtivos(): array
    {
        return $this->db->fetchAll('SELECT id, nome FROM inventory_suppliers WHERE ativo = 1 ORDER BY nome ASC') ?: [];
    }

    public function fornecedor(int $id): ?array
    {
        $row = $this->db->fetch('SELECT * FROM inventory_suppliers WHERE id = :id', ['id' => $id]);

        return $row ?: null;
    }

    public function salvarFornecedor(array $d, ?int $id = null): void
    {
        if (trim((string) ($d['nome'] ?? '')) === '') {
            throw new RuntimeException('Informe o nome do fornecedor.');
        }
        $params = [
            'nome' => trim((string) $d['nome']),
            'cnpj' => trim((string) ($d['cnpj'] ?? '')),
            'contato' => trim((string) ($d['contato'] ?? '')),
            'telefone' => trim((string) ($d['telefone'] ?? '')),
            'email' => trim((string) ($d['email'] ?? '')),
            'obs' => trim((string) ($d['observacoes'] ?? '')),
        ];
        if ($id) {
            $params['id'] = $id;
            $this->db->update(
                'UPDATE inventory_suppliers SET nome = :nome, cnpj = :cnpj, contato = :contato, telefone = :telefone,
                        email = :email, observacoes = :obs, updated_at = NOW() WHERE id = :id',
                $params
            );
            return;
        }
        $this->db->insert(
            'INSERT INTO inventory_suppliers (nome, cnpj, contato, telefone, email, observacoes, ativo)
             VALUES (:nome, :cnpj, :contato, :telefone, :email, :obs, 1)',
            $params
        );
    }

    public function alternarFornecedor(int $id): void
    {
        $this->db->update('UPDATE inventory_suppliers SET ativo = 1 - ativo, updated_at = NOW() WHERE id = :id', ['id' => $id]);
    }

    // ------------------------------------------------------------------
    // Itens
    // ------------------------------------------------------------------

    /** Saldo do item somado nos depósitos da unidade marcada. */
    private function sqlSaldo(string $prefixo, array &$params): string
    {
        [$wu, $pu] = $this->filtroDeposito('ws', $prefixo);
        $params += $pu;

        return "COALESCE((SELECT SUM(ls.quantidade_atual) FROM inventory_lots ls
                 JOIN inventory_warehouses ws ON ws.id = ls.warehouse_id
                 WHERE ls.item_id = i.id{$wu}), 0)";
    }

    private function whereItens(array $f, array &$params): array
    {
        $where = ['1=1'];
        if (($f['q'] ?? '') !== '') {
            $where[] = $this->like($params, 'qi', $f['q'], ['i.descricao', 'i.codigo']);
        }
        if ((int) ($f['categoria_id'] ?? 0) > 0) {
            $where[] = 'i.categoria_id = :categoria_id';
            $params['categoria_id'] = (int) $f['categoria_id'];
        }
        $situacao = (string) ($f['situacao'] ?? '');
        if ($situacao === 'inativos') {
            $where[] = 'i.ativo = 0';
        } elseif ($situacao !== 'todos') {
            $where[] = 'i.ativo = 1';
        }
        if ($situacao === 'abaixo_minimo') {
            $saldo = $this->sqlSaldo('wmin', $params);
            $where[] = "(GREATEST(i.estoque_minimo, i.ponto_reposicao) > 0 AND {$saldo} <= GREATEST(i.estoque_minimo, i.ponto_reposicao))";
        }

        return $where;
    }

    public function contarItens(array $f = []): int
    {
        $params = [];
        $where = $this->whereItens($f, $params);

        return (int) ($this->db->fetch(
            'SELECT COUNT(*) AS n FROM inventory_items i WHERE ' . implode(' AND ', $where),
            $params
        )['n'] ?? 0);
    }

    public function listarItens(array $f = [], int $limite = 20, int $offset = 0): array
    {
        $params = [];
        $where = $this->whereItens($f, $params);
        $saldo = $this->sqlSaldo('wsal', $params);

        return $this->db->fetchAll(
            "SELECT i.*, c.nome AS categoria_nome, {$saldo} AS estoque_atual
             FROM inventory_items i
             LEFT JOIN inventory_categories c ON c.id = i.categoria_id
             WHERE " . implode(' AND ', $where) . '
             ORDER BY i.ativo DESC, i.descricao ASC
             LIMIT ' . max(1, $limite) . ' OFFSET ' . max(0, $offset),
            $params
        ) ?: [];
    }

    /** Itens ativos para selects. */
    public function itensAtivos(): array
    {
        return $this->db->fetchAll(
            'SELECT id, codigo, descricao, unidade_medida FROM inventory_items WHERE ativo = 1 ORDER BY descricao ASC'
        ) ?: [];
    }

    public function item(int $id): ?array
    {
        $row = $this->db->fetch('SELECT * FROM inventory_items WHERE id = :id', ['id' => $id]);

        return $row ?: null;
    }

    public function salvarItem(array $d, ?int $id = null): void
    {
        $codigo = trim((string) ($d['codigo'] ?? ''));
        $descricao = trim((string) ($d['descricao'] ?? ''));
        if ($codigo === '' || $descricao === '') {
            throw new RuntimeException('Informe código e descrição.');
        }
        $dup = $this->db->fetch(
            'SELECT id FROM inventory_items WHERE codigo = :codigo AND id <> :id',
            ['codigo' => $codigo, 'id' => (int) $id]
        );
        if ($dup) {
            throw new RuntimeException('Já existe um item com o código ' . $codigo . '.');
        }
        $minimo = max(0, (float) ($d['estoque_minimo'] ?? 0));
        $maximo = ($d['estoque_maximo'] ?? '') === '' ? null : max(0, (float) $d['estoque_maximo']);
        if ($maximo !== null && $maximo > 0 && $maximo < $minimo) {
            throw new RuntimeException('O estoque máximo não pode ser menor que o mínimo.');
        }
        $params = [
            'codigo' => $codigo,
            'descricao' => $descricao,
            'unidade' => trim((string) ($d['unidade_medida'] ?? '')) ?: 'un',
            'categoria_id' => (int) ($d['categoria_id'] ?? 0) ?: null,
            'minimo' => $minimo,
            'maximo' => $maximo,
            'reposicao' => max(0, (float) ($d['ponto_reposicao'] ?? 0)),
        ];
        if ($id) {
            $params['id'] = $id;
            $this->db->update(
                'UPDATE inventory_items SET codigo = :codigo, descricao = :descricao, unidade_medida = :unidade,
                        categoria_id = :categoria_id, estoque_minimo = :minimo, estoque_maximo = :maximo,
                        ponto_reposicao = :reposicao, updated_at = NOW()
                 WHERE id = :id',
                $params
            );
            return;
        }
        $this->db->insert(
            'INSERT INTO inventory_items (codigo, descricao, unidade_medida, categoria_id, estoque_minimo, estoque_maximo, ponto_reposicao, custo_medio, ativo)
             VALUES (:codigo, :descricao, :unidade, :categoria_id, :minimo, :maximo, :reposicao, 0, 1)',
            $params
        );
    }

    public function alternarItem(int $id): void
    {
        $this->db->update('UPDATE inventory_items SET ativo = 1 - ativo, updated_at = NOW() WHERE id = :id', ['id' => $id]);
    }

    // ------------------------------------------------------------------
    // Estoque
    // ------------------------------------------------------------------

    /** Saldo por item × depósito. */
    public function posicao(array $f = []): array
    {
        $where = ['l.quantidade_atual > 0'];
        $params = [];
        RecursosUnidade::aplicar($where, $params, 'w', 'pos');
        if ((int) ($f['deposito_id'] ?? 0) > 0) {
            $where[] = 'w.id = :deposito_id';
            $params['deposito_id'] = (int) $f['deposito_id'];
        }
        if (($f['q'] ?? '') !== '') {
            $where[] = $this->like($params, 'qp', $f['q'], ['i.descricao', 'i.codigo']);
        }
        if ((int) ($f['categoria_id'] ?? 0) > 0) {
            $where[] = 'i.categoria_id = :categoria_id';
            $params['categoria_id'] = (int) $f['categoria_id'];
        }

        return $this->db->fetchAll(
            'SELECT i.id AS item_id, i.codigo, i.descricao, i.unidade_medida, i.estoque_minimo, i.ponto_reposicao,
                    c.nome AS categoria_nome,
                    w.id AS deposito_id, w.nome AS deposito_nome, w.unidade_id,
                    SUM(l.quantidade_atual) AS quantidade,
                    SUM(l.quantidade_atual * l.custo_unitario) AS valor,
                    MIN(l.validade) AS proxima_validade,
                    COUNT(*) AS lotes
             FROM inventory_lots l
             JOIN inventory_items i ON i.id = l.item_id
             JOIN inventory_warehouses w ON w.id = l.warehouse_id
             LEFT JOIN inventory_categories c ON c.id = i.categoria_id
             WHERE ' . implode(' AND ', $where) . '
             GROUP BY i.id, w.id
             ORDER BY i.descricao ASC, w.nome ASC',
            $params
        ) ?: [];
    }

    public function lotes(int $itemId, int $depositoId): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM inventory_lots
             WHERE item_id = :item AND warehouse_id = :dep AND quantidade_atual > 0
             ORDER BY CASE WHEN validade IS NULL THEN 1 ELSE 0 END, validade ASC, entrada_em ASC, id ASC',
            ['item' => $itemId, 'dep' => $depositoId]
        ) ?: [];
    }

    // ------------------------------------------------------------------
    // Movimentações
    // ------------------------------------------------------------------

    private function whereMovimentos(array $f, array &$params): array
    {
        $where = ['1=1'];
        [$wo, $po] = $this->filtroDeposito('w', 'mo', false);
        [$wd, $pd] = $this->filtroDeposito('wd', 'md', false);
        if ($wo !== '') {
            $where[] = "({$wo} OR {$wd})";
            $params += $po + $pd;
        }
        if (isset(self::TIPOS_MOVIMENTO[$f['tipo'] ?? ''])) {
            $where[] = 'm.tipo = :tipo';
            $params['tipo'] = $f['tipo'];
        }
        if ((int) ($f['deposito_id'] ?? 0) > 0) {
            $where[] = '(m.warehouse_id = :dep_o OR m.warehouse_destino_id = :dep_d)';
            $params['dep_o'] = (int) $f['deposito_id'];
            $params['dep_d'] = (int) $f['deposito_id'];
        }
        if ((int) ($f['item_id'] ?? 0) > 0) {
            $where[] = 'm.item_id = :item_id';
            $params['item_id'] = (int) $f['item_id'];
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($f['de'] ?? ''))) {
            $where[] = 'm.created_at >= :de';
            $params['de'] = $f['de'] . ' 00:00:00';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($f['ate'] ?? ''))) {
            $where[] = 'm.created_at <= :ate';
            $params['ate'] = $f['ate'] . ' 23:59:59';
        }

        return $where;
    }

    private function fromMovimentos(): string
    {
        return 'FROM inventory_movements m
                JOIN inventory_items i ON i.id = m.item_id
                JOIN inventory_warehouses w ON w.id = m.warehouse_id
                LEFT JOIN inventory_warehouses wd ON wd.id = m.warehouse_destino_id
                LEFT JOIN inventory_lots l ON l.id = m.lot_id
                LEFT JOIN inventory_suppliers s ON s.id = m.fornecedor_id
                LEFT JOIN usuarios u ON u.id = m.realizado_por';
    }

    public function contarMovimentos(array $f = []): int
    {
        $params = [];
        $where = $this->whereMovimentos($f, $params);

        return (int) ($this->db->fetch(
            'SELECT COUNT(*) AS n ' . $this->fromMovimentos() . ' WHERE ' . implode(' AND ', $where),
            $params
        )['n'] ?? 0);
    }

    public function listarMovimentos(array $f = [], int $limite = 30, int $offset = 0): array
    {
        $params = [];
        $where = $this->whereMovimentos($f, $params);

        return $this->db->fetchAll(
            'SELECT m.*, i.codigo AS item_codigo, i.descricao AS item_descricao, i.unidade_medida,
                    w.nome AS deposito_nome, w.unidade_id AS deposito_unidade_id,
                    wd.nome AS deposito_destino_nome, wd.unidade_id AS destino_unidade_id,
                    l.lote AS lote_codigo, l.validade AS lote_validade,
                    s.nome AS fornecedor_nome, u.nome AS usuario_nome
             ' . $this->fromMovimentos() . '
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY m.created_at DESC, m.id DESC
             LIMIT ' . max(1, $limite) . ' OFFSET ' . max(0, $offset),
            $params
        ) ?: [];
    }

    /** Consumo (saídas e baixas) agrupado por unidade, setor e item. */
    public function consumo(array $f = []): array
    {
        $params = [];
        $f['tipo'] = '';
        $where = $this->whereMovimentos($f, $params);
        $where[] = "m.tipo IN ('saida','baixa')";

        return $this->db->fetchAll(
            "SELECT w.unidade_id, COALESCE(NULLIF(m.setor, ''), 'Sem setor') AS setor,
                    m.tipo, i.codigo AS item_codigo, i.descricao AS item_descricao, i.unidade_medida,
                    SUM(m.quantidade) AS quantidade,
                    SUM(m.quantidade * COALESCE(m.custo_unitario, i.custo_medio)) AS valor
             " . $this->fromMovimentos() . '
             WHERE ' . implode(' AND ', $where) . '
             GROUP BY w.unidade_id, setor, m.tipo, i.id
             ORDER BY w.unidade_id, setor, i.descricao',
            $params
        ) ?: [];
    }

    /**
     * Registra a movimentação em transação. Saída, baixa e transferência
     * consomem os lotes que vencem primeiro (depois os mais antigos).
     *
     * @param array<string,mixed> $d
     */
    public function movimentar(array $d, ?int $usuarioId): void
    {
        $tipo = (string) ($d['tipo'] ?? '');
        if (!isset(self::TIPOS_MOVIMENTO[$tipo])) {
            throw new RuntimeException('Tipo de movimentação inválido.');
        }
        $itemId = (int) ($d['item_id'] ?? 0);
        $depId = (int) ($d['warehouse_id'] ?? 0);
        $qtd = round((float) ($d['quantidade'] ?? 0), 3);
        $item = $itemId > 0 ? $this->item($itemId) : null;
        $dep = $depId > 0 ? $this->deposito($depId) : null;
        if (!$item || !$dep) {
            throw new RuntimeException('Informe o item e o depósito.');
        }
        if ((int) $item['ativo'] !== 1 && $tipo === 'entrada') {
            throw new RuntimeException('O item está inativo. Reative-o antes de dar entrada.');
        }
        if ((int) $dep['ativo'] !== 1) {
            throw new RuntimeException('O depósito está inativo.');
        }
        if (!RecursosUnidade::pode(isset($dep['unidade_id']) ? (int) $dep['unidade_id'] : null)) {
            throw new RuntimeException('Esse depósito é de outra unidade.');
        }
        if ($tipo === 'ajuste' ? $qtd < 0 : $qtd <= 0) {
            throw new RuntimeException('Informe uma quantidade válida.');
        }
        $motivo = trim((string) ($d['motivo'] ?? ''));
        if ($motivo === '' && in_array($tipo, ['ajuste', 'baixa', 'saida'], true)) {
            throw new RuntimeException('Informe o motivo.');
        }
        $base = [
            'item_id' => $itemId,
            'warehouse_id' => $depId,
            'tipo' => $tipo,
            'documento' => trim((string) ($d['documento'] ?? '')),
            'fornecedor_id' => (int) ($d['fornecedor_id'] ?? 0) ?: null,
            'setor' => trim((string) ($d['setor'] ?? '')),
            'turma_id' => (int) ($d['turma_id'] ?? 0) ?: null,
            'motivo' => $motivo !== '' ? $motivo : self::TIPOS_MOVIMENTO[$tipo],
            'realizado_por' => $usuarioId,
        ];

        $this->db->beginTransaction();
        try {
            switch ($tipo) {
                case 'entrada':
                    $custo = max(0, (float) ($d['custo_unitario'] ?? 0));
                    $validade = $this->data($d['validade'] ?? '');
                    $loteId = $this->criarLote($itemId, $depId, trim((string) ($d['lote'] ?? '')), $validade, $qtd, $custo);
                    $this->gravarMovimento($base + ['quantidade' => $qtd, 'lot_id' => $loteId, 'custo_unitario' => $custo]);
                    break;

                case 'transferencia':
                    $destId = (int) ($d['warehouse_destino_id'] ?? 0);
                    $dest = $destId > 0 ? $this->deposito($destId) : null;
                    if (!$dest || $destId === $depId || (int) $dest['ativo'] !== 1) {
                        throw new RuntimeException('Escolha um depósito de destino ativo e diferente da origem.');
                    }
                    if (!RecursosUnidade::acessa(isset($dest['unidade_id']) ? (int) $dest['unidade_id'] : null)) {
                        throw new RuntimeException('Você não tem acesso à unidade do depósito de destino.');
                    }
                    foreach ($this->consumirLotes($itemId, $depId, $qtd) as $parte) {
                        $novoLote = $this->criarLote($itemId, $destId, (string) $parte['lote'], $parte['validade'], $parte['quantidade'], $parte['custo']);
                        $this->gravarMovimento($base + [
                            'quantidade' => $parte['quantidade'],
                            'lot_id' => $novoLote,
                            'custo_unitario' => $parte['custo'],
                            'warehouse_destino_id' => $destId,
                        ]);
                    }
                    break;

                case 'ajuste':
                    // Quantidade informada = saldo contado no depósito.
                    $saldo = $this->saldoItemDeposito($itemId, $depId, true);
                    $diff = round($qtd - $saldo, 3);
                    if (abs($diff) < 0.0005) {
                        throw new RuntimeException('O saldo contado é igual ao saldo do sistema. Nada a ajustar.');
                    }
                    if ($diff > 0) {
                        $custo = (float) $item['custo_medio'];
                        $loteId = $this->criarLote($itemId, $depId, 'AJUSTE-' . date('Ymd'), null, $diff, $custo);
                        $this->gravarMovimento($base + ['quantidade' => $diff, 'lot_id' => $loteId, 'custo_unitario' => $custo]);
                    } else {
                        foreach ($this->consumirLotes($itemId, $depId, -$diff) as $parte) {
                            $this->gravarMovimento($base + [
                                'quantidade' => -$parte['quantidade'],
                                'lot_id' => $parte['lot_id'],
                                'custo_unitario' => $parte['custo'],
                            ]);
                        }
                    }
                    break;

                default: // saida | baixa
                    foreach ($this->consumirLotes($itemId, $depId, $qtd) as $parte) {
                        $this->gravarMovimento($base + [
                            'quantidade' => $parte['quantidade'],
                            'lot_id' => $parte['lot_id'],
                            'custo_unitario' => $parte['custo'],
                            'requisicao_id' => (int) ($d['requisicao_id'] ?? 0) ?: null,
                        ]);
                    }
            }
            $this->recalcularCustoMedio($itemId);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    private function data($valor): ?string
    {
        $valor = trim((string) $valor);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) ? $valor : null;
    }

    private function criarLote(int $itemId, int $depId, string $lote, ?string $validade, float $qtd, float $custo): int
    {
        return (int) $this->db->insert(
            'INSERT INTO inventory_lots (item_id, warehouse_id, lote, validade, quantidade_atual, custo_unitario, entrada_em)
             VALUES (:item, :dep, :lote, :validade, :qtd, :custo, NOW())',
            ['item' => $itemId, 'dep' => $depId, 'lote' => $lote, 'validade' => $validade, 'qtd' => $qtd, 'custo' => $custo]
        );
    }

    public function saldoItemDeposito(int $itemId, int $depId, bool $travar = false): float
    {
        $row = $this->db->fetch(
            'SELECT COALESCE(SUM(quantidade_atual), 0) AS q FROM inventory_lots
             WHERE item_id = :item AND warehouse_id = :dep' . ($travar ? ' FOR UPDATE' : ''),
            ['item' => $itemId, 'dep' => $depId]
        );

        return (float) ($row['q'] ?? 0);
    }

    /**
     * Baixa a quantidade dos lotes (validade mais próxima primeiro, depois PEPS).
     *
     * @return list<array{lot_id:int,lote:string,validade:?string,quantidade:float,custo:float}>
     */
    private function consumirLotes(int $itemId, int $depId, float $qtd): array
    {
        $lotes = $this->db->fetchAll(
            'SELECT * FROM inventory_lots
             WHERE item_id = :item AND warehouse_id = :dep AND quantidade_atual > 0
             ORDER BY CASE WHEN validade IS NULL THEN 1 ELSE 0 END, validade ASC, entrada_em ASC, id ASC
             FOR UPDATE',
            ['item' => $itemId, 'dep' => $depId]
        ) ?: [];
        $disponivel = array_sum(array_map(static fn (array $l): float => (float) $l['quantidade_atual'], $lotes));
        if ($disponivel + 0.0005 < $qtd) {
            throw new RuntimeException(sprintf(
                'Estoque insuficiente: há %s no depósito e foram pedidos %s.',
                rtrim(rtrim(number_format($disponivel, 3, ',', '.'), '0'), ','),
                rtrim(rtrim(number_format($qtd, 3, ',', '.'), '0'), ',')
            ));
        }
        $resto = $qtd;
        $partes = [];
        foreach ($lotes as $lote) {
            if ($resto <= 0.0005) {
                break;
            }
            $tira = round(min($resto, (float) $lote['quantidade_atual']), 3);
            $this->db->update(
                'UPDATE inventory_lots SET quantidade_atual = quantidade_atual - :tira WHERE id = :id',
                ['tira' => $tira, 'id' => (int) $lote['id']]
            );
            $partes[] = [
                'lot_id' => (int) $lote['id'],
                'lote' => (string) ($lote['lote'] ?? ''),
                'validade' => $lote['validade'] ?: null,
                'quantidade' => $tira,
                'custo' => (float) $lote['custo_unitario'],
            ];
            $resto = round($resto - $tira, 3);
        }

        return $partes;
    }

    private function gravarMovimento(array $m): void
    {
        $this->db->insert(
            'INSERT INTO inventory_movements
             (item_id, warehouse_id, warehouse_destino_id, lot_id, tipo, quantidade, custo_unitario, documento,
              fornecedor_id, requisicao_id, setor, turma_id, professor_id, motivo, realizado_por)
             VALUES (:item_id, :warehouse_id, :warehouse_destino_id, :lot_id, :tipo, :quantidade, :custo_unitario, :documento,
              :fornecedor_id, :requisicao_id, :setor, :turma_id, NULL, :motivo, :realizado_por)',
            [
                'item_id' => $m['item_id'],
                'warehouse_id' => $m['warehouse_id'],
                'warehouse_destino_id' => $m['warehouse_destino_id'] ?? null,
                'lot_id' => $m['lot_id'] ?? null,
                'tipo' => $m['tipo'],
                'quantidade' => $m['quantidade'],
                'custo_unitario' => $m['custo_unitario'] ?? null,
                'documento' => $m['documento'] ?? '',
                'fornecedor_id' => $m['tipo'] === 'entrada' ? ($m['fornecedor_id'] ?? null) : null,
                'requisicao_id' => $m['requisicao_id'] ?? null,
                'setor' => $m['setor'] ?? '',
                'turma_id' => $m['turma_id'] ?? null,
                'motivo' => $m['motivo'],
                'realizado_por' => $m['realizado_por'] ?? null,
            ]
        );
    }

    private function recalcularCustoMedio(int $itemId): void
    {
        $row = $this->db->fetch(
            'SELECT SUM(quantidade_atual * custo_unitario) AS total, SUM(quantidade_atual) AS qtd
             FROM inventory_lots WHERE item_id = :item AND quantidade_atual > 0',
            ['item' => $itemId]
        );
        $qtd = (float) ($row['qtd'] ?? 0);
        if ($qtd <= 0) {
            return; // sem saldo: mantém o último custo médio conhecido
        }
        $this->db->update(
            'UPDATE inventory_items SET custo_medio = :custo WHERE id = :id',
            ['custo' => (float) $row['total'] / $qtd, 'id' => $itemId]
        );
    }

    // ------------------------------------------------------------------
    // Requisições
    // ------------------------------------------------------------------

    private function whereRequisicoes(array $f, array &$params): array
    {
        $where = ['1=1'];
        RecursosUnidade::aplicar($where, $params, 'w', 'rq');
        if (isset(self::STATUS_REQUISICAO[$f['status'] ?? ''])) {
            $where[] = 'r.status = :status';
            $params['status'] = $f['status'];
        } elseif (($f['status'] ?? '') === 'abertas') {
            $where[] = "r.status IN ('pendente','aprovada')";
        }
        if (($f['q'] ?? '') !== '') {
            $where[] = $this->like($params, 'qr', $f['q'], ['i.descricao', 'r.solicitante_nome', 'r.setor']);
        }

        return $where;
    }

    public function contarRequisicoes(array $f = []): int
    {
        $params = [];
        $where = $this->whereRequisicoes($f, $params);

        return (int) ($this->db->fetch(
            'SELECT COUNT(*) AS n FROM inventory_requisitions r
             JOIN inventory_items i ON i.id = r.item_id
             JOIN inventory_warehouses w ON w.id = r.warehouse_id
             WHERE ' . implode(' AND ', $where),
            $params
        )['n'] ?? 0);
    }

    public function listarRequisicoes(array $f = [], int $limite = 20, int $offset = 0): array
    {
        $params = [];
        $where = $this->whereRequisicoes($f, $params);

        return $this->db->fetchAll(
            "SELECT r.*, i.codigo AS item_codigo, i.descricao AS item_descricao, i.unidade_medida,
                    w.nome AS deposito_nome, w.unidade_id, t.nome AS turma_nome,
                    COALESCE((SELECT SUM(l.quantidade_atual) FROM inventory_lots l
                              WHERE l.item_id = r.item_id AND l.warehouse_id = r.warehouse_id), 0) AS saldo_deposito
             FROM inventory_requisitions r
             JOIN inventory_items i ON i.id = r.item_id
             JOIN inventory_warehouses w ON w.id = r.warehouse_id
             LEFT JOIN turmas t ON t.id = r.turma_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY FIELD(r.status, 'pendente', 'aprovada', 'atendida', 'rejeitada', 'cancelada'), r.created_at DESC
             LIMIT " . max(1, $limite) . ' OFFSET ' . max(0, $offset),
            $params
        ) ?: [];
    }

    public function requisicao(int $id): ?array
    {
        $row = $this->db->fetch(
            'SELECT r.*, w.unidade_id FROM inventory_requisitions r
             JOIN inventory_warehouses w ON w.id = r.warehouse_id
             WHERE r.id = :id',
            ['id' => $id]
        );

        return $row ?: null;
    }

    public function criarRequisicao(array $d, ?int $usuarioId): void
    {
        $item = $this->item((int) ($d['item_id'] ?? 0));
        $dep = $this->deposito((int) ($d['warehouse_id'] ?? 0));
        $qtd = round((float) ($d['quantidade'] ?? 0), 3);
        if (!$item || !$dep || $qtd <= 0) {
            throw new RuntimeException('Informe item, depósito e quantidade.');
        }
        if (!RecursosUnidade::pode(isset($dep['unidade_id']) ? (int) $dep['unidade_id'] : null)) {
            throw new RuntimeException('Esse depósito é de outra unidade.');
        }
        if (trim((string) ($d['solicitante_nome'] ?? '')) === '' || trim((string) ($d['justificativa'] ?? '')) === '') {
            throw new RuntimeException('Informe o solicitante e a justificativa.');
        }
        $this->db->insert(
            'INSERT INTO inventory_requisitions (item_id, warehouse_id, quantidade, setor, turma_id, solicitante_nome, justificativa, solicitado_por)
             VALUES (:item, :dep, :qtd, :setor, :turma, :solicitante, :justificativa, :usuario)',
            [
                'item' => (int) $item['id'],
                'dep' => (int) $dep['id'],
                'qtd' => $qtd,
                'setor' => trim((string) ($d['setor'] ?? '')),
                'turma' => (int) ($d['turma_id'] ?? 0) ?: null,
                'solicitante' => trim((string) $d['solicitante_nome']),
                'justificativa' => trim((string) $d['justificativa']),
                'usuario' => $usuarioId,
            ]
        );
    }

    /** pendente → aprovada|rejeitada; pendente|aprovada → cancelada. */
    public function mudarStatusRequisicao(int $id, string $status, ?int $usuarioId, string $obs = ''): void
    {
        $de = $status === 'cancelada' ? "('pendente','aprovada')" : "('pendente')";
        $ok = $this->db->update(
            "UPDATE inventory_requisitions
             SET status = :status, aprovado_por = :usuario, aprovado_em = NOW(),
                 observacoes = NULLIF(:obs, ''), updated_at = NOW()
             WHERE id = :id AND status IN {$de}",
            ['status' => $status, 'usuario' => $usuarioId, 'obs' => trim($obs), 'id' => $id]
        );
        if (!$ok) {
            throw new RuntimeException('A requisição já foi tratada por outra pessoa.');
        }
    }

    /** Atende a requisição: baixa o estoque e marca como atendida. */
    public function atenderRequisicao(int $id, ?int $usuarioId): void
    {
        $req = $this->requisicao($id);
        if (!$req || !in_array($req['status'], ['pendente', 'aprovada'], true)) {
            throw new RuntimeException('Essa requisição não pode mais ser atendida.');
        }
        $this->db->beginTransaction();
        try {
            $this->db->fetch('SELECT id FROM inventory_requisitions WHERE id = :id FOR UPDATE', ['id' => $id]);
            foreach ($this->consumirLotes((int) $req['item_id'], (int) $req['warehouse_id'], (float) $req['quantidade']) as $parte) {
                $this->gravarMovimento([
                    'item_id' => (int) $req['item_id'],
                    'warehouse_id' => (int) $req['warehouse_id'],
                    'tipo' => 'saida',
                    'quantidade' => $parte['quantidade'],
                    'lot_id' => $parte['lot_id'],
                    'custo_unitario' => $parte['custo'],
                    'requisicao_id' => $id,
                    'setor' => (string) ($req['setor'] ?? ''),
                    'turma_id' => $req['turma_id'] ?? null,
                    'motivo' => 'Atendimento da requisição #' . $id . ' (' . $req['solicitante_nome'] . ')',
                    'realizado_por' => $usuarioId,
                ]);
            }
            $this->db->update(
                "UPDATE inventory_requisitions
                 SET status = 'atendida', atendido_por = :usuario, atendido_em = NOW(),
                     aprovado_por = COALESCE(aprovado_por, :usuario2), aprovado_em = COALESCE(aprovado_em, NOW()), updated_at = NOW()
                 WHERE id = :id",
                ['usuario' => $usuarioId, 'usuario2' => $usuarioId, 'id' => $id]
            );
            $this->recalcularCustoMedio((int) $req['item_id']);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    // ------------------------------------------------------------------
    // Apoio
    // ------------------------------------------------------------------

    /** Turmas da unidade marcada, para vincular requisição e saída. */
    public function turmas(): array
    {
        if (!$this->db->tableExists('turmas')) {
            return [];
        }
        $where = ['t.ativo = 1'];
        $params = [];
        if ($this->temColuna('turmas', 'unidade_id')) {
            RecursosUnidade::aplicar($where, $params, 't', 'tu');
        }

        return $this->db->fetchAll(
            'SELECT t.id, t.nome FROM turmas t WHERE ' . implode(' AND ', $where) . ' ORDER BY t.nome ASC',
            $params
        ) ?: [];
    }

    /**
     * "(c1 LIKE :p0 OR c2 LIKE :p1)" sem repetir o nome do parâmetro.
     *
     * @param list<string> $colunas
     */
    private function like(array &$params, string $prefixo, string $termo, array $colunas): string
    {
        $partes = [];
        foreach ($colunas as $i => $coluna) {
            $params[$prefixo . $i] = '%' . $termo . '%';
            $partes[] = $coluna . ' LIKE :' . $prefixo . $i;
        }

        return '(' . implode(' OR ', $partes) . ')';
    }

    /**
     * Filtro de unidade sobre o alias do depósito.
     *
     * @return array{0:string,1:array<string,int>} [" AND …" ou "…", params]
     */
    private function filtroDeposito(string $alias, string $prefixo, bool $comAnd = true): array
    {
        $f = RecursosUnidade::filtro($alias, $prefixo);
        if ($f['sql'] === '') {
            return ['', []];
        }

        return [($comAnd ? ' AND ' : '') . $f['sql'], $f['params']];
    }
}
