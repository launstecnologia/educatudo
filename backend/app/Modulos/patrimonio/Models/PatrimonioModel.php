<?php

namespace App\Modulos\Patrimonio\Models;

use App\Core\Database;
use App\Modulos\Patrimonio\Services\RecursosUnidade;
use RuntimeException;

require_once dirname(__DIR__) . '/Services/RecursosUnidade.php';

/**
 * Consultas e gravações do Patrimônio.
 *
 * Ambiente pertence a uma unidade; o bem fica na unidade do ambiente onde está
 * (ou numa unidade escolhida, se ainda não tem ambiente). Mudança de local,
 * responsável ou situação só acontece por movimentação, para ficar no histórico.
 */
class PatrimonioModel
{
    public const TIPOS_AMBIENTE = [
        'sala' => 'Sala de aula',
        'laboratorio' => 'Laboratório',
        'biblioteca' => 'Biblioteca',
        'secretaria' => 'Secretaria / administrativo',
        'cantina' => 'Cantina / cozinha',
        'quadra' => 'Quadra / esporte',
        'deposito' => 'Depósito',
        'outro' => 'Outro',
    ];

    public const STATUS_BEM = [
        'ativo' => 'Em uso',
        'emprestado' => 'Emprestado',
        'manutencao' => 'Em manutenção',
        'nao_localizado' => 'Não localizado',
        'baixado' => 'Baixado',
    ];

    public const ORIGENS = [
        'proprio' => 'Próprio (compra)',
        'doado' => 'Doação',
        'cedido' => 'Cessão',
        'comodato' => 'Comodato',
    ];

    public const TIPOS_MOVIMENTO = [
        'transferencia' => 'Transferência',
        'emprestimo' => 'Empréstimo',
        'devolucao' => 'Devolução',
        'manutencao_envio' => 'Envio para manutenção',
        'manutencao_retorno' => 'Retorno da manutenção',
        'inventario' => 'Ajuste de inventário',
        'baixa' => 'Baixa',
    ];

    /** Tipos que a tela de movimentação oferece, com a situação de onde podem partir. */
    public const ORIGEM_PERMITIDA = [
        'transferencia' => ['ativo', 'nao_localizado'],
        'emprestimo' => ['ativo'],
        'devolucao' => ['emprestado'],
        'manutencao_envio' => ['ativo', 'nao_localizado'],
        'manutencao_retorno' => ['manutencao'],
        'baixa' => ['ativo', 'emprestado', 'manutencao', 'nao_localizado'],
    ];

    public const STATUS_CONFERENCIA = [
        'ok' => 'Conferido no local',
        'local_errado' => 'Achado em outro local',
        'avariado' => 'Avariado',
        'sem_plaqueta' => 'Sem plaqueta',
        'nao_localizado' => 'Não localizado',
    ];

    public const STATUS_CAMPANHA = [
        'aberta' => 'Em andamento',
        'encerrada' => 'Encerrada',
        'cancelada' => 'Cancelada',
    ];

    /** @var Database|object */
    private $db;

    public function __construct($db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    // ------------------------------------------------------------------
    // Esquema
    // ------------------------------------------------------------------

    /** 'ok' | 'sem_modulo' (falta 2026_07_02) | 'sem_unidade' (falta 2026_12_09_patrimonio) */
    public function esquema(): string
    {
        if (!$this->db->tableExists('patrimony_assets') || !$this->db->tableExists('school_locations')) {
            return 'sem_modulo';
        }
        if (!$this->db->tableExists('patrimony_inventory_campaigns')
            || !$this->db->tableExists('inventory_categories')
            || !$this->temColuna('patrimony_assets', 'unidade_id')) {
            return 'sem_unidade';
        }

        return 'ok';
    }

    private function temColuna(string $tabela, string $coluna): bool
    {
        try {
            return (bool) $this->db->fetch(
                'SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c LIMIT 1',
                ['t' => $tabela, 'c' => $coluna]
            );
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Valor contábil pela depreciação linear (não fica abaixo de zero). */
    public static function sqlContabil(string $a = 'a'): string
    {
        return "CASE
            WHEN {$a}.data_aquisicao IS NULL OR {$a}.valor_aquisicao <= 0 OR {$a}.vida_util_meses <= 0 THEN {$a}.valor_aquisicao
            ELSE GREATEST(0, {$a}.valor_aquisicao - ({$a}.valor_aquisicao / {$a}.vida_util_meses
                 * LEAST({$a}.vida_util_meses, TIMESTAMPDIFF(MONTH, {$a}.data_aquisicao, CURDATE()))))
        END";
    }

    /** @return array{mensal:float,meses:int,acumulada:float,contabil:float,percentual:float,fim:?string} */
    public static function depreciacao(array $bem): array
    {
        $valor = (float) ($bem['valor_aquisicao'] ?? 0);
        $vida = max(1, (int) ($bem['vida_util_meses'] ?? 60));
        $data = (string) ($bem['data_aquisicao'] ?? '');
        if ($valor <= 0 || $data === '') {
            return ['mensal' => 0.0, 'meses' => 0, 'acumulada' => 0.0, 'contabil' => $valor, 'percentual' => 0.0, 'fim' => null];
        }
        $inicio = new \DateTimeImmutable($data);
        $diff = $inicio->diff(new \DateTimeImmutable('today'));
        $meses = $diff->invert ? 0 : min($vida, $diff->y * 12 + $diff->m);
        $mensal = $valor / $vida;
        $acumulada = min($valor, $mensal * $meses);

        return [
            'mensal' => round($mensal, 2),
            'meses' => $meses,
            'acumulada' => round($acumulada, 2),
            'contabil' => round($valor - $acumulada, 2),
            'percentual' => round($acumulada / $valor * 100, 1),
            'fim' => $inicio->modify('+' . $vida . ' months')->format('Y-m-d'),
        ];
    }

    // ------------------------------------------------------------------
    // Painel
    // ------------------------------------------------------------------

    public function indicadores(): array
    {
        $params = [];
        $w = $this->filtroUnidade('a', 'ui', $params);
        $contabil = self::sqlContabil('a');
        $row = $this->db->fetch(
            "SELECT
                SUM(a.status <> 'baixado') AS bens,
                COALESCE(SUM(CASE WHEN a.status <> 'baixado' THEN a.valor_aquisicao END), 0) AS valor_aquisicao,
                COALESCE(SUM(CASE WHEN a.status <> 'baixado' THEN {$contabil} END), 0) AS valor_contabil,
                SUM(a.status = 'manutencao') AS manutencao,
                SUM(a.status = 'emprestado') AS emprestados,
                SUM(a.status = 'nao_localizado') AS nao_localizados,
                SUM(a.status <> 'baixado' AND a.location_id IS NULL) AS sem_ambiente,
                SUM(a.status <> 'baixado' AND a.garantia_ate BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 60 DAY)) AS garantia_vencendo
             FROM patrimony_assets a WHERE 1=1{$w}",
            $params
        ) ?: [];

        $saida = array_map(static fn ($v) => $v === null ? 0 : $v, $row);
        foreach (['bens', 'manutencao', 'emprestados', 'nao_localizados', 'sem_ambiente', 'garantia_vencendo'] as $k) {
            $saida[$k] = (int) ($saida[$k] ?? 0);
        }
        $saida['valor_aquisicao'] = (float) ($saida['valor_aquisicao'] ?? 0);
        $saida['valor_contabil'] = (float) ($saida['valor_contabil'] ?? 0);
        $saida['sem_unidade'] = RecursosUnidade::varias()
            ? (int) ($this->db->fetch("SELECT COUNT(*) n FROM patrimony_assets WHERE unidade_id IS NULL AND status <> 'baixado'")['n'] ?? 0)
            : 0;
        $pc = [];
        $wc = $this->filtroUnidade('c', 'uc', $pc);
        $saida['campanhas_abertas'] = (int) ($this->db->fetch(
            "SELECT COUNT(*) n FROM patrimony_inventory_campaigns c WHERE c.status = 'aberta'{$wc}",
            $pc
        )['n'] ?? 0);

        return $saida;
    }

    /** Bens por categoria (não baixados), para o painel. */
    public function porCategoria(): array
    {
        $params = [];
        $w = $this->filtroUnidade('a', 'ui', $params);

        return $this->db->fetchAll(
            "SELECT COALESCE(c.nome, 'Sem categoria') AS categoria, COUNT(*) AS total, SUM(a.valor_aquisicao) AS valor
             FROM patrimony_assets a LEFT JOIN inventory_categories c ON c.id = a.categoria_id
             WHERE a.status <> 'baixado'{$w}
             GROUP BY c.nome ORDER BY total DESC LIMIT 8",
            $params
        ) ?: [];
    }

    // ------------------------------------------------------------------
    // Ambientes
    // ------------------------------------------------------------------

    public function listarAmbientes(array $f = []): array
    {
        $params = [];
        $where = '1=1' . $this->filtroUnidade('l', 'ul', $params);
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $where .= ' AND ' . $this->like($params, 'q', $q, ['l.nome', 'l.codigo', 'l.bloco', 'l.responsavel_nome']);
        }
        $status = (string) ($f['status'] ?? '');
        if ($status === 'ativos') {
            $where .= ' AND l.ativo = 1';
        } elseif ($status === 'inativos') {
            $where .= ' AND l.ativo = 0';
        }

        return $this->db->fetchAll(
            "SELECT l.*,
                    COUNT(a.id) AS total_bens,
                    COALESCE(SUM(a.valor_aquisicao), 0) AS valor_bens
             FROM school_locations l
             LEFT JOIN patrimony_assets a ON a.location_id = l.id AND a.status <> 'baixado'
             WHERE {$where}
             GROUP BY l.id
             ORDER BY l.ativo DESC, l.nome ASC",
            $params
        ) ?: [];
    }

    /** Ambientes ativos da unidade marcada. */
    public function ambientesAtivos(): array
    {
        $params = [];
        $w = $this->filtroUnidade('l', 'ul', $params);

        return $this->db->fetchAll("SELECT l.id, l.nome, l.codigo, l.bloco, l.unidade_id FROM school_locations l WHERE l.ativo = 1{$w} ORDER BY l.nome", $params) ?: [];
    }

    /** Ambientes ativos de qualquer unidade a que o usuário tem acesso (destino de transferência). */
    public function ambientesDestino(): array
    {
        $rows = $this->db->fetchAll('SELECT id, nome, codigo, bloco, unidade_id FROM school_locations WHERE ativo = 1 ORDER BY nome') ?: [];

        return array_values(array_filter(
            $rows,
            static fn (array $l): bool => RecursosUnidade::acessa(isset($l['unidade_id']) ? (int) $l['unidade_id'] : null)
        ));
    }

    public function ambiente(int $id): ?array
    {
        $row = $this->db->fetch('SELECT * FROM school_locations WHERE id = :id', ['id' => $id]);

        return $row ?: null;
    }

    public function salvarAmbiente(array $d, int $unidadeId, ?int $id = null): void
    {
        $nome = trim((string) ($d['nome'] ?? ''));
        if ($nome === '') {
            throw new RuntimeException('Informe o nome do ambiente.');
        }
        $codigo = trim((string) ($d['codigo'] ?? ''));
        if ($codigo !== '' && $this->db->fetch('SELECT id FROM school_locations WHERE codigo = :c AND id <> :id', ['c' => $codigo, 'id' => (int) $id])) {
            throw new RuntimeException('Já existe um ambiente com o código ' . $codigo . '.');
        }
        $tipo = array_key_exists((string) ($d['tipo'] ?? ''), self::TIPOS_AMBIENTE) ? (string) $d['tipo'] : 'sala';
        $dados = [
            'codigo' => $codigo !== '' ? $codigo : null,
            'nome' => $nome,
            'tipo' => $tipo,
            'unidade_id' => $unidadeId > 0 ? $unidadeId : null,
            'bloco' => trim((string) ($d['bloco'] ?? '')) ?: null,
            'andar' => trim((string) ($d['andar'] ?? '')) ?: null,
            'responsavel' => trim((string) ($d['responsavel_nome'] ?? '')) ?: null,
        ];

        if ($id) {
            $atual = $this->ambiente($id);
            if (!$atual) {
                throw new RuntimeException('Ambiente não encontrado.');
            }
            if ((int) ($atual['unidade_id'] ?? 0) !== $unidadeId && $this->bensNoAmbiente($id) > 0) {
                throw new RuntimeException('Esse ambiente tem bens. Transfira os bens antes de trocar a unidade.');
            }
            $this->db->update(
                'UPDATE school_locations SET codigo = :codigo, nome = :nome, tipo = :tipo, unidade_id = :unidade_id,
                    bloco = :bloco, andar = :andar, responsavel_nome = :responsavel WHERE id = :id',
                $dados + ['id' => $id]
            );

            return;
        }
        $this->db->insert(
            'INSERT INTO school_locations (codigo, nome, tipo, unidade_id, bloco, andar, responsavel_nome, ativo)
             VALUES (:codigo, :nome, :tipo, :unidade_id, :bloco, :andar, :responsavel, 1)',
            $dados
        );
    }

    public function bensNoAmbiente(int $id): int
    {
        return (int) ($this->db->fetch(
            "SELECT COUNT(*) n FROM patrimony_assets WHERE location_id = :id AND status <> 'baixado'",
            ['id' => $id]
        )['n'] ?? 0);
    }

    public function alternarAmbiente(int $id): bool
    {
        $amb = $this->ambiente($id);
        if (!$amb) {
            throw new RuntimeException('Ambiente não encontrado.');
        }
        if ((int) $amb['ativo'] === 1 && $this->bensNoAmbiente($id) > 0) {
            throw new RuntimeException('Esse ambiente ainda tem bens. Transfira-os antes de inativar.');
        }
        $this->db->update('UPDATE school_locations SET ativo = 1 - ativo WHERE id = :id', ['id' => $id]);

        return (int) $amb['ativo'] !== 1;
    }

    // ------------------------------------------------------------------
    // Bens
    // ------------------------------------------------------------------

    /** @return array{0:string,1:array} */
    private function whereBens(array $f): array
    {
        $params = [];
        $where = '1=1' . $this->filtroUnidade('a', 'ua', $params);
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $where .= ' AND ' . $this->like($params, 'q', $q, ['a.numero_patrimonio', 'a.descricao', 'a.numero_serie', 'a.marca', 'a.modelo', 'a.nota_fiscal']);
        }
        if (!empty($f['categoria_id'])) {
            $where .= ' AND a.categoria_id = :categoria_id';
            $params['categoria_id'] = (int) $f['categoria_id'];
        }
        if (!empty($f['location_id'])) {
            if ((int) $f['location_id'] === -1) {
                $where .= ' AND a.location_id IS NULL';
            } else {
                $where .= ' AND a.location_id = :location_id';
                $params['location_id'] = (int) $f['location_id'];
            }
        }
        $resp = trim((string) ($f['responsavel'] ?? ''));
        if ($resp !== '') {
            $where .= ' AND a.responsavel_nome = :responsavel';
            $params['responsavel'] = $resp;
        }
        $status = (string) ($f['status'] ?? '');
        if ($status === 'todos') {
            // sem filtro
        } elseif (array_key_exists($status, self::STATUS_BEM)) {
            $where .= ' AND a.status = :status';
            $params['status'] = $status;
        } else {
            $where .= " AND a.status <> 'baixado'";
        }
        if (!empty($f['ids'])) {
            $ids = array_values(array_filter(array_map('intval', (array) $f['ids'])));
            if ($ids) {
                $marcas = [];
                foreach ($ids as $i => $id) {
                    $marcas[] = ':id' . $i;
                    $params['id' . $i] = $id;
                }
                $where .= ' AND a.id IN (' . implode(',', $marcas) . ')';
            }
        }

        return [$where, $params];
    }

    public function contarBens(array $f = []): int
    {
        [$where, $params] = $this->whereBens($f);

        return (int) ($this->db->fetch("SELECT COUNT(*) n FROM patrimony_assets a WHERE {$where}", $params)['n'] ?? 0);
    }

    public function listarBens(array $f = [], int $limite = 30, int $offset = 0): array
    {
        [$where, $params] = $this->whereBens($f);
        $contabil = self::sqlContabil('a');
        $limite = max(1, $limite);
        $offset = max(0, $offset);
        $ordem = ($f['ordem'] ?? '') === 'numero' ? 'a.numero_patrimonio ASC' : "FIELD(a.status, 'ativo', 'emprestado', 'manutencao', 'nao_localizado', 'baixado'), a.descricao ASC";

        return $this->db->fetchAll(
            "SELECT a.*, l.nome AS ambiente_nome, l.bloco AS ambiente_bloco, c.nome AS categoria_nome, {$contabil} AS valor_contabil
             FROM patrimony_assets a
             LEFT JOIN school_locations l ON l.id = a.location_id
             LEFT JOIN inventory_categories c ON c.id = a.categoria_id
             WHERE {$where}
             ORDER BY {$ordem}
             LIMIT {$limite} OFFSET {$offset}",
            $params
        ) ?: [];
    }

    /** Nomes de responsáveis já usados (para o filtro e o termo). */
    public function responsaveis(): array
    {
        $params = [];
        $w = $this->filtroUnidade('a', 'ua', $params);
        $rows = $this->db->fetchAll(
            "SELECT DISTINCT a.responsavel_nome AS nome FROM patrimony_assets a
             WHERE a.responsavel_nome IS NOT NULL AND a.responsavel_nome <> '' AND a.status <> 'baixado'{$w}
             ORDER BY a.responsavel_nome",
            $params
        ) ?: [];

        return array_column($rows, 'nome');
    }

    public function bem(int $id): ?array
    {
        $contabil = self::sqlContabil('a');
        $row = $this->db->fetch(
            "SELECT a.*, l.nome AS ambiente_nome, l.bloco AS ambiente_bloco, l.andar AS ambiente_andar,
                    c.nome AS categoria_nome, f.nome AS fornecedor_nome, {$contabil} AS valor_contabil
             FROM patrimony_assets a
             LEFT JOIN school_locations l ON l.id = a.location_id
             LEFT JOIN inventory_categories c ON c.id = a.categoria_id
             LEFT JOIN inventory_suppliers f ON f.id = a.fornecedor_id
             WHERE a.id = :id",
            ['id' => $id]
        );

        return $row ?: null;
    }

    public function bemPorNumero(string $numero): ?array
    {
        $row = $this->db->fetch('SELECT * FROM patrimony_assets WHERE numero_patrimonio = :n', ['n' => trim($numero)]);

        return $row ?: null;
    }

    /** Próximo número sequencial (maior número só de dígitos + 1, com 6 casas). */
    public function proximoNumero(): string
    {
        $row = $this->db->fetch(
            "SELECT MAX(CAST(numero_patrimonio AS UNSIGNED)) n FROM patrimony_assets WHERE numero_patrimonio REGEXP '^[0-9]+$'"
        );

        return str_pad((string) (((int) ($row['n'] ?? 0)) + 1), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Cadastra ou edita um bem. Na edição, local, responsável e situação não
     * mudam: isso é feito por movimentação, para ficar no histórico.
     *
     * @return int id do bem
     */
    public function salvarBem(array $d, int $unidadeEscolhida, ?int $id = null): int
    {
        $descricao = trim((string) ($d['descricao'] ?? ''));
        if ($descricao === '') {
            throw new RuntimeException('Informe a descrição do bem.');
        }
        $numero = trim((string) ($d['numero_patrimonio'] ?? ''));
        if ($numero === '' && !$id) {
            $numero = $this->proximoNumero();
        }
        if ($numero === '') {
            throw new RuntimeException('Informe o número de patrimônio.');
        }
        if ($this->db->fetch('SELECT id FROM patrimony_assets WHERE numero_patrimonio = :n AND id <> :id', ['n' => $numero, 'id' => (int) $id])) {
            throw new RuntimeException('Já existe um bem com o número ' . $numero . '.');
        }
        $data = $this->dataOuNull($d['data_aquisicao'] ?? null);
        $garantia = $this->dataOuNull($d['garantia_ate'] ?? null);
        $valor = max(0, round((float) str_replace(',', '.', (string) ($d['valor_aquisicao'] ?? 0)), 2));
        $vida = (int) ($d['vida_util_meses'] ?? 60);
        if ($vida < 1 || $vida > 600) {
            throw new RuntimeException('A vida útil deve ficar entre 1 e 600 meses.');
        }
        $origem = array_key_exists((string) ($d['origem'] ?? ''), self::ORIGENS) ? (string) $d['origem'] : 'proprio';
        $categoriaId = (int) ($d['categoria_id'] ?? 0);
        $fornecedorId = (int) ($d['fornecedor_id'] ?? 0);

        $dados = [
            'numero' => $numero,
            'descricao' => $descricao,
            'categoria_id' => $categoriaId > 0 ? $categoriaId : null,
            'categoria' => $this->categoriaLegada($categoriaId),
            'serie' => trim((string) ($d['numero_serie'] ?? '')) ?: null,
            'marca' => trim((string) ($d['marca'] ?? '')) ?: null,
            'modelo' => trim((string) ($d['modelo'] ?? '')) ?: null,
            'data' => $data,
            'valor' => $valor,
            'nf' => trim((string) ($d['nota_fiscal'] ?? '')) ?: null,
            'fornecedor_id' => $fornecedorId > 0 ? $fornecedorId : null,
            'garantia' => $garantia,
            'vida' => $vida,
            'origem' => $origem,
            'obs' => trim((string) ($d['observacoes'] ?? '')) ?: null,
        ];

        if ($id) {
            $atual = $this->bem($id);
            if (!$atual) {
                throw new RuntimeException('Bem não encontrado.');
            }
            $dados['id'] = $id;
            $sets = 'numero_patrimonio = :numero, descricao = :descricao, categoria_id = :categoria_id, categoria = :categoria,
                     numero_serie = :serie, marca = :marca, modelo = :modelo, data_aquisicao = :data, valor_aquisicao = :valor,
                     nota_fiscal = :nf, fornecedor_id = :fornecedor_id, garantia_ate = :garantia, vida_util_meses = :vida,
                     origem = :origem, observacoes = :obs';
            // Bem sem ambiente: a unidade pode ser corrigida na edição.
            if (empty($atual['location_id']) && $unidadeEscolhida > 0) {
                $sets .= ', unidade_id = :unidade_id';
                $dados['unidade_id'] = $unidadeEscolhida;
            }
            $this->db->update("UPDATE patrimony_assets SET {$sets} WHERE id = :id", $dados);

            return $id;
        }

        $locationId = (int) ($d['location_id'] ?? 0);
        $unidadeId = $unidadeEscolhida;
        if ($locationId > 0) {
            $amb = $this->ambiente($locationId);
            if (!$amb || (int) $amb['ativo'] !== 1) {
                throw new RuntimeException('Escolha um ambiente ativo.');
            }
            if (!RecursosUnidade::pode(isset($amb['unidade_id']) ? (int) $amb['unidade_id'] : null)) {
                throw new RuntimeException('Esse ambiente é de outra unidade.');
            }
            $unidadeId = (int) ($amb['unidade_id'] ?? 0);
        }
        if (RecursosUnidade::varias() && $unidadeId <= 0) {
            throw new RuntimeException('Escolha o ambiente ou a unidade do bem.');
        }

        return (int) $this->db->insert(
            'INSERT INTO patrimony_assets
             (numero_patrimonio, descricao, categoria_id, categoria, numero_serie, marca, modelo, data_aquisicao, valor_aquisicao,
              nota_fiscal, fornecedor_id, garantia_ate, vida_util_meses, location_id, unidade_id, responsavel_nome, origem, status, observacoes)
             VALUES (:numero, :descricao, :categoria_id, :categoria, :serie, :marca, :modelo, :data, :valor,
              :nf, :fornecedor_id, :garantia, :vida, :location_id, :unidade_id, :responsavel, :origem, \'ativo\', :obs)',
            $dados + [
                'location_id' => $locationId > 0 ? $locationId : null,
                'unidade_id' => $unidadeId > 0 ? $unidadeId : null,
                'responsavel' => trim((string) ($d['responsavel_nome'] ?? '')) ?: null,
            ]
        );
    }

    /** Mantém a coluna ENUM antiga preenchida para relatórios antigos. */
    private function categoriaLegada(int $categoriaId): string
    {
        if ($categoriaId <= 0) {
            return 'outro';
        }
        $nome = (string) ($this->db->fetch('SELECT nome FROM inventory_categories WHERE id = :id', ['id' => $categoriaId])['nome'] ?? '');
        $mapa = ['Mobiliário' => 'mobiliario', 'Informática' => 'informatica', 'Projetor' => 'projetor', 'Climatização' => 'climatizacao',
            'Laboratório' => 'laboratorio', 'Veículo' => 'veiculo', 'Instrumento' => 'instrumento'];

        return $mapa[$nome] ?? 'outro';
    }

    // ------------------------------------------------------------------
    // Movimentação
    // ------------------------------------------------------------------

    /**
     * Registra uma movimentação e atualiza o bem.
     *
     * d: asset_id, tipo, location_destino_id, responsavel_destino, motivo, documento
     */
    public function movimentar(array $d, ?int $usuarioId): string
    {
        $tipo = (string) ($d['tipo'] ?? '');
        if (!array_key_exists($tipo, self::ORIGEM_PERMITIDA)) {
            throw new RuntimeException('Tipo de movimentação inválido.');
        }
        $motivo = trim((string) ($d['motivo'] ?? ''));
        $respDestino = trim((string) ($d['responsavel_destino'] ?? ''));
        $destinoId = (int) ($d['location_destino_id'] ?? 0);

        $this->db->beginTransaction();
        try {
            $bem = $this->db->fetch('SELECT * FROM patrimony_assets WHERE id = :id FOR UPDATE', ['id' => (int) ($d['asset_id'] ?? 0)]);
            if (!$bem) {
                throw new RuntimeException('Bem não encontrado.');
            }
            if (!RecursosUnidade::pode(isset($bem['unidade_id']) ? (int) $bem['unidade_id'] : null)) {
                throw new RuntimeException('Esse bem é de outra unidade.');
            }
            if (!in_array($bem['status'], self::ORIGEM_PERMITIDA[$tipo], true)) {
                throw new RuntimeException(sprintf(
                    '%s não é possível com o bem "%s".',
                    self::TIPOS_MOVIMENTO[$tipo],
                    mb_strtolower(self::STATUS_BEM[$bem['status']] ?? $bem['status'])
                ));
            }

            $novoLocal = $bem['location_id'] !== null ? (int) $bem['location_id'] : null;
            $novaUnidade = $bem['unidade_id'] !== null ? (int) $bem['unidade_id'] : null;
            $novoResp = $bem['responsavel_nome'];
            $novoStatus = $bem['status'];

            switch ($tipo) {
                case 'transferencia':
                    if ($destinoId <= 0 && $respDestino === '') {
                        throw new RuntimeException('Informe o novo ambiente ou o novo responsável.');
                    }
                    $novoStatus = 'ativo';
                    break;
                case 'emprestimo':
                    if ($respDestino === '') {
                        throw new RuntimeException('Informe com quem o bem fica emprestado.');
                    }
                    $novoStatus = 'emprestado';
                    break;
                case 'devolucao':
                case 'manutencao_retorno':
                    $novoStatus = 'ativo';
                    break;
                case 'manutencao_envio':
                    $novoStatus = 'manutencao';
                    break;
                case 'baixa':
                    if ($motivo === '') {
                        throw new RuntimeException('Informe o motivo da baixa (ex.: inservível, furto, doação).');
                    }
                    $novoStatus = 'baixado';
                    $destinoId = 0;
                    break;
            }

            if ($destinoId > 0) {
                $dest = $this->ambiente($destinoId);
                if (!$dest || (int) $dest['ativo'] !== 1) {
                    throw new RuntimeException('Escolha um ambiente de destino ativo.');
                }
                if (!RecursosUnidade::acessa(isset($dest['unidade_id']) ? (int) $dest['unidade_id'] : null)) {
                    throw new RuntimeException('Você não tem acesso à unidade do ambiente de destino.');
                }
                $novoLocal = $destinoId;
                $novaUnidade = $dest['unidade_id'] !== null ? (int) $dest['unidade_id'] : $novaUnidade;
            }
            if ($respDestino !== '' && $tipo !== 'emprestimo') {
                $novoResp = $respDestino;
            }
            if ($motivo === '') {
                $motivo = self::TIPOS_MOVIMENTO[$tipo];
            }

            $this->gravarMovimento($bem, $tipo, $novoLocal, $novaUnidade, $respDestino !== '' ? $respDestino : $novoResp, $motivo, trim((string) ($d['documento'] ?? '')), $usuarioId);
            $this->db->update(
                'UPDATE patrimony_assets SET location_id = :loc, unidade_id = :un, responsavel_nome = :resp, status = :st WHERE id = :id',
                ['loc' => $novoLocal, 'un' => $novaUnidade, 'resp' => $novoResp, 'st' => $novoStatus, 'id' => (int) $bem['id']]
            );
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }

        return self::TIPOS_MOVIMENTO[$tipo] . ' registrada.';
    }

    private function gravarMovimento(array $bem, string $tipo, ?int $destino, ?int $unidadeDestino, ?string $respDestino, string $motivo, string $documento, ?int $usuarioId): void
    {
        $this->db->insert(
            'INSERT INTO patrimony_movements
             (asset_id, tipo, location_origem_id, location_destino_id, unidade_origem_id, unidade_destino_id,
              responsavel_origem, responsavel_destino, motivo, documento, realizado_por)
             VALUES (:asset_id, :tipo, :origem, :destino, :un_origem, :un_destino, :resp_origem, :resp_destino, :motivo, :documento, :usuario)',
            [
                'asset_id' => (int) $bem['id'],
                'tipo' => $tipo,
                'origem' => $bem['location_id'] !== null ? (int) $bem['location_id'] : null,
                'destino' => $destino,
                'un_origem' => $bem['unidade_id'] !== null ? (int) $bem['unidade_id'] : null,
                'un_destino' => $unidadeDestino,
                'resp_origem' => $bem['responsavel_nome'] ?: null,
                'resp_destino' => $respDestino ?: null,
                'motivo' => mb_substr($motivo, 0, 255),
                'documento' => $documento !== '' ? mb_substr($documento, 0, 120) : null,
                'usuario' => $usuarioId,
            ]
        );
    }

    /** @return array{0:string,1:array} */
    private function whereMovimentos(array $f): array
    {
        $params = [];
        $where = '1=1';
        $fo = RecursosUnidade::filtro('m', 'mo');
        if ($fo['sql'] !== '') {
            $fd = RecursosUnidade::filtro('m', 'md');
            $where .= ' AND (' . str_replace('m.unidade_id', 'm.unidade_origem_id', $fo['sql'])
                . ' OR ' . str_replace('m.unidade_id', 'm.unidade_destino_id', $fd['sql']) . ')';
            $params += $fo['params'] + $fd['params'];
        }
        $tipo = (string) ($f['tipo'] ?? '');
        if (array_key_exists($tipo, self::TIPOS_MOVIMENTO)) {
            $where .= ' AND m.tipo = :tipo';
            $params['tipo'] = $tipo;
        }
        if (!empty($f['asset_id'])) {
            $where .= ' AND m.asset_id = :asset_id';
            $params['asset_id'] = (int) $f['asset_id'];
        }
        if (!empty($f['location_id'])) {
            $where .= ' AND (m.location_origem_id = :loc_o OR m.location_destino_id = :loc_d)';
            $params['loc_o'] = (int) $f['location_id'];
            $params['loc_d'] = (int) $f['location_id'];
        }
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $where .= ' AND ' . $this->like($params, 'q', $q, ['a.numero_patrimonio', 'a.descricao', 'm.responsavel_destino', 'm.documento']);
        }
        if ($this->dataOuNull($f['de'] ?? null)) {
            $where .= ' AND m.created_at >= :de';
            $params['de'] = $this->dataOuNull($f['de']) . ' 00:00:00';
        }
        if ($this->dataOuNull($f['ate'] ?? null)) {
            $where .= ' AND m.created_at <= :ate';
            $params['ate'] = $this->dataOuNull($f['ate']) . ' 23:59:59';
        }

        return [$where, $params];
    }

    public function contarMovimentos(array $f = []): int
    {
        [$where, $params] = $this->whereMovimentos($f);

        return (int) ($this->db->fetch(
            "SELECT COUNT(*) n FROM patrimony_movements m JOIN patrimony_assets a ON a.id = m.asset_id WHERE {$where}",
            $params
        )['n'] ?? 0);
    }

    public function listarMovimentos(array $f = [], int $limite = 30, int $offset = 0): array
    {
        [$where, $params] = $this->whereMovimentos($f);
        $limite = max(1, $limite);
        $offset = max(0, $offset);

        return $this->db->fetchAll(
            "SELECT m.*, a.numero_patrimonio, a.descricao, lo.nome AS origem_nome, ld.nome AS destino_nome, u.nome AS usuario_nome
             FROM patrimony_movements m
             JOIN patrimony_assets a ON a.id = m.asset_id
             LEFT JOIN school_locations lo ON lo.id = m.location_origem_id
             LEFT JOIN school_locations ld ON ld.id = m.location_destino_id
             LEFT JOIN usuarios u ON u.id = m.realizado_por
             WHERE {$where}
             ORDER BY m.created_at DESC, m.id DESC
             LIMIT {$limite} OFFSET {$offset}",
            $params
        ) ?: [];
    }

    /** Movimentações e conferências do bem, da mais nova para a mais antiga. */
    public function historico(int $assetId): array
    {
        $movs = $this->db->fetchAll(
            "SELECT 'movimento' AS origem, m.id, m.tipo, m.created_at, m.motivo, m.documento, m.responsavel_origem, m.responsavel_destino,
                    m.unidade_origem_id, m.unidade_destino_id, lo.nome AS origem_nome, ld.nome AS destino_nome, u.nome AS usuario_nome, NULL AS campanha_nome
             FROM patrimony_movements m
             LEFT JOIN school_locations lo ON lo.id = m.location_origem_id
             LEFT JOIN school_locations ld ON ld.id = m.location_destino_id
             LEFT JOIN usuarios u ON u.id = m.realizado_por
             WHERE m.asset_id = :id",
            ['id' => $assetId]
        ) ?: [];
        $checks = $this->db->fetchAll(
            "SELECT 'conferencia' AS origem, c.id, c.status_conferencia AS tipo, c.created_at, c.observacoes AS motivo, NULL AS documento,
                    NULL AS responsavel_origem, NULL AS responsavel_destino, NULL AS unidade_origem_id, NULL AS unidade_destino_id,
                    NULL AS origem_nome, l.nome AS destino_nome, u.nome AS usuario_nome, cp.nome AS campanha_nome
             FROM patrimony_inventory_checks c
             LEFT JOIN school_locations l ON l.id = c.location_id
             LEFT JOIN usuarios u ON u.id = c.conferido_por
             LEFT JOIN patrimony_inventory_campaigns cp ON cp.id = c.campaign_id
             WHERE c.asset_id = :id",
            ['id' => $assetId]
        ) ?: [];
        $todos = array_merge($movs, $checks);
        usort($todos, static fn ($a, $b) => [$b['created_at'], $b['id']] <=> [$a['created_at'], $a['id']]);

        return $todos;
    }

    // ------------------------------------------------------------------
    // Campanhas de inventário
    // ------------------------------------------------------------------

    public function listarCampanhas(array $f = []): array
    {
        $params = [];
        $where = '1=1' . $this->filtroUnidade('c', 'uc', $params);
        $status = (string) ($f['status'] ?? '');
        if (array_key_exists($status, self::STATUS_CAMPANHA)) {
            $where .= ' AND c.status = :status';
            $params['status'] = $status;
        }
        $rows = $this->db->fetchAll(
            "SELECT c.*, l.nome AS ambiente_nome, u.nome AS aberta_por_nome
             FROM patrimony_inventory_campaigns c
             LEFT JOIN school_locations l ON l.id = c.location_id
             LEFT JOIN usuarios u ON u.id = c.aberta_por
             WHERE {$where}
             ORDER BY c.status = 'aberta' DESC, c.created_at DESC
             LIMIT 100",
            $params
        ) ?: [];
        foreach ($rows as &$r) {
            $r['resumo'] = $this->resumoCampanha($r);
        }

        return $rows;
    }

    public function campanha(int $id): ?array
    {
        $row = $this->db->fetch(
            'SELECT c.*, l.nome AS ambiente_nome, u.nome AS aberta_por_nome, ue.nome AS encerrada_por_nome
             FROM patrimony_inventory_campaigns c
             LEFT JOIN school_locations l ON l.id = c.location_id
             LEFT JOIN usuarios u ON u.id = c.aberta_por
             LEFT JOIN usuarios ue ON ue.id = c.encerrada_por
             WHERE c.id = :id',
            ['id' => $id]
        );

        return $row ?: null;
    }

    public function abrirCampanha(array $d, int $unidadeId, ?int $usuarioId): int
    {
        $nome = trim((string) ($d['nome'] ?? ''));
        if ($nome === '') {
            $nome = 'Inventário ' . date('m/Y');
        }
        if (RecursosUnidade::varias() && $unidadeId <= 0) {
            throw new RuntimeException('Escolha a unidade do inventário.');
        }
        $locationId = (int) ($d['location_id'] ?? 0);
        if ($locationId > 0) {
            $amb = $this->ambiente($locationId);
            if (!$amb || ($unidadeId > 0 && (int) $amb['unidade_id'] !== $unidadeId)) {
                throw new RuntimeException('O ambiente escolhido não é dessa unidade.');
            }
        }
        $params = ['un' => $unidadeId > 0 ? $unidadeId : 0];
        $aberta = $this->db->fetch(
            "SELECT nome FROM patrimony_inventory_campaigns
             WHERE status = 'aberta' AND COALESCE(unidade_id, 0) = :un
               AND (location_id IS NULL OR :loc1 = 0 OR location_id = :loc2) LIMIT 1",
            $params + ['loc1' => $locationId, 'loc2' => $locationId]
        );
        if ($aberta) {
            throw new RuntimeException('Já existe um inventário em andamento que cobre esses bens: ' . $aberta['nome'] . '.');
        }

        return (int) $this->db->insert(
            'INSERT INTO patrimony_inventory_campaigns (nome, unidade_id, location_id, observacoes, aberta_por)
             VALUES (:nome, :un, :loc, :obs, :usuario)',
            [
                'nome' => mb_substr($nome, 0, 120),
                'un' => $unidadeId > 0 ? $unidadeId : null,
                'loc' => $locationId > 0 ? $locationId : null,
                'obs' => trim((string) ($d['observacoes'] ?? '')) ?: null,
                'usuario' => $usuarioId,
            ]
        );
    }

    /** @return array{0:string,1:array} Bens que a campanha deve conferir. */
    private function whereEscopo(array $c): array
    {
        $where = "a.status <> 'baixado'";
        $params = [];
        if (!empty($c['unidade_id'])) {
            $where .= ' AND a.unidade_id = :esc_un';
            $params['esc_un'] = (int) $c['unidade_id'];
        }
        if (!empty($c['location_id'])) {
            $where .= ' AND a.location_id = :esc_loc';
            $params['esc_loc'] = (int) $c['location_id'];
        }

        return [$where, $params];
    }

    /**
     * Bens da campanha com a última conferência feita nela.
     *
     * filtro: '' | pendentes | conferidos | divergentes
     */
    public function itensCampanha(array $c, string $filtro = '', int $limite = 500): array
    {
        [$escopo, $params] = $this->whereEscopo($c);
        $params['cid'] = (int) $c['id'];
        // Bens do escopo + bens achados nesta campanha que eram de fora dele.
        $where = "(({$escopo}) OR ck.id IS NOT NULL)";
        if ($filtro === 'pendentes') {
            $where .= ' AND ck.id IS NULL';
        } elseif ($filtro === 'conferidos') {
            $where .= ' AND ck.id IS NOT NULL';
        } elseif ($filtro === 'divergentes') {
            $where .= " AND ck.status_conferencia <> 'ok'";
        }
        $limite = max(1, $limite);

        return $this->db->fetchAll(
            "SELECT a.id, a.numero_patrimonio, a.descricao, a.status, a.location_id, l.nome AS ambiente_nome,
                    ck.status_conferencia, ck.created_at AS conferido_em, ck.observacoes AS conferencia_obs, lc.nome AS conferido_local
             FROM patrimony_assets a
             LEFT JOIN school_locations l ON l.id = a.location_id
             LEFT JOIN patrimony_inventory_checks ck ON ck.id = (
                 SELECT MAX(x.id) FROM patrimony_inventory_checks x WHERE x.campaign_id = :cid AND x.asset_id = a.id
             )
             LEFT JOIN school_locations lc ON lc.id = ck.location_id
             WHERE {$where}
             ORDER BY ck.id IS NOT NULL, ck.id DESC, l.nome, a.descricao
             LIMIT {$limite}",
            $params
        ) ?: [];
    }

    /** @return array{total:int,conferidos:int,divergentes:int,pendentes:int,percentual:int} */
    public function resumoCampanha(array $c): array
    {
        [$where, $params] = $this->whereEscopo($c);
        if (($c['status'] ?? '') === 'aberta') {
            $total = (int) ($this->db->fetch("SELECT COUNT(*) n FROM patrimony_assets a WHERE {$where}", $params)['n'] ?? 0);
        } else {
            $total = 0;
        }
        $ult = $this->db->fetchAll(
            'SELECT ck.status_conferencia, ck.asset_id FROM patrimony_inventory_checks ck
             WHERE ck.id IN (SELECT MAX(x.id) FROM patrimony_inventory_checks x WHERE x.campaign_id = :cid GROUP BY x.asset_id)',
            ['cid' => (int) $c['id']]
        ) ?: [];
        $conferidos = 0;
        $divergentes = 0;
        foreach ($ult as $u) {
            if ($u['status_conferencia'] === 'nao_localizado') {
                $divergentes++;
                continue;
            }
            $conferidos++;
            if ($u['status_conferencia'] !== 'ok') {
                $divergentes++;
            }
        }
        $verificados = count($ult);
        if (($c['status'] ?? '') !== 'aberta') {
            $total = $verificados;
        }
        $total = max($total, $verificados);

        return [
            'total' => $total,
            'conferidos' => $conferidos,
            'divergentes' => $divergentes,
            'pendentes' => max(0, $total - $verificados),
            'percentual' => $total > 0 ? (int) floor($verificados / $total * 100) : 0,
        ];
    }

    /**
     * Confere um bem na campanha (leitura do QR ou número digitado).
     *
     * status 'auto': conferido se estiver no ambiente informado; senão "achado
     * em outro local" e o bem passa para esse ambiente (com movimentação).
     *
     * @return array{bem:array,status:string,mensagem:string,repetido:bool}
     */
    public function conferir(int $campanhaId, string $numero, int $locationId, string $status, string $obs, ?int $usuarioId): array
    {
        $numero = self::numeroLido($numero);
        if ($numero === '') {
            throw new RuntimeException('Leia o QR ou digite o número de patrimônio.');
        }
        $c = $this->campanha($campanhaId);
        if (!$c || $c['status'] !== 'aberta') {
            throw new RuntimeException('Esse inventário não está em andamento.');
        }
        $bem = $this->bemPorNumero($numero);
        if (!$bem) {
            throw new RuntimeException('Nenhum bem com o número ' . $numero . '.');
        }
        if ($bem['status'] === 'baixado') {
            throw new RuntimeException('O bem ' . $numero . ' está baixado.');
        }
        if (!RecursosUnidade::acessa(isset($bem['unidade_id']) ? (int) $bem['unidade_id'] : null)) {
            throw new RuntimeException('O bem ' . $numero . ' é de uma unidade que você não acessa.');
        }

        if ($status !== 'nao_localizado') {
            if ($locationId <= 0) {
                throw new RuntimeException('Escolha o ambiente onde você está conferindo.');
            }
            $amb = $this->ambiente($locationId);
            if (!$amb || (int) $amb['ativo'] !== 1 || !RecursosUnidade::acessa(isset($amb['unidade_id']) ? (int) $amb['unidade_id'] : null)) {
                throw new RuntimeException('Ambiente inválido.');
            }
        } else {
            $locationId = 0;
        }
        $noLugar = $locationId > 0 && (int) $bem['location_id'] === $locationId;
        if ($status === 'auto' || $status === '') {
            $status = $noLugar ? 'ok' : 'local_errado';
        }
        if (!array_key_exists($status, self::STATUS_CONFERENCIA)) {
            throw new RuntimeException('Situação de conferência inválida.');
        }
        if ($status === 'ok' && !$noLugar) {
            $status = 'local_errado';
        }

        $anterior = $this->db->fetch(
            'SELECT status_conferencia, location_id FROM patrimony_inventory_checks WHERE campaign_id = :c AND asset_id = :a ORDER BY id DESC LIMIT 1',
            ['c' => $campanhaId, 'a' => (int) $bem['id']]
        );

        $this->db->beginTransaction();
        try {
            $this->db->insert(
                'INSERT INTO patrimony_inventory_checks (campaign_id, asset_id, location_id, status_conferencia, observacoes, conferido_por)
                 VALUES (:c, :a, :l, :s, :o, :u)',
                ['c' => $campanhaId, 'a' => (int) $bem['id'], 'l' => $locationId > 0 ? $locationId : null, 's' => $status,
                    'o' => $obs !== '' ? mb_substr($obs, 0, 255) : null, 'u' => $usuarioId]
            );
            if ($status === 'nao_localizado') {
                $this->db->update("UPDATE patrimony_assets SET status = 'nao_localizado' WHERE id = :id", ['id' => (int) $bem['id']]);
            } else {
                $novoStatus = $bem['status'] === 'nao_localizado' ? 'ativo' : $bem['status'];
                if (!$noLugar) {
                    $amb = $this->ambiente($locationId);
                    $unidade = $amb['unidade_id'] !== null ? (int) $amb['unidade_id'] : ($bem['unidade_id'] !== null ? (int) $bem['unidade_id'] : null);
                    $this->gravarMovimento($bem, 'inventario', $locationId, $unidade, $bem['responsavel_nome'], 'Encontrado no inventário "' . $c['nome'] . '"', '', $usuarioId);
                    $this->db->update(
                        'UPDATE patrimony_assets SET location_id = :l, unidade_id = :u, status = :s WHERE id = :id',
                        ['l' => $locationId, 'u' => $unidade, 's' => $novoStatus, 'id' => (int) $bem['id']]
                    );
                } elseif ($novoStatus !== $bem['status']) {
                    $this->db->update('UPDATE patrimony_assets SET status = :s WHERE id = :id', ['s' => $novoStatus, 'id' => (int) $bem['id']]);
                }
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }

        $mensagens = [
            'ok' => 'Conferido no local.',
            'local_errado' => 'Estava em outro local; o ambiente do bem foi atualizado.',
            'avariado' => 'Registrado como avariado.',
            'sem_plaqueta' => 'Registrado sem plaqueta.',
            'nao_localizado' => 'Marcado como não localizado.',
        ];

        return [
            'bem' => ['id' => (int) $bem['id'], 'numero' => $bem['numero_patrimonio'], 'descricao' => $bem['descricao']],
            'status' => $status,
            'rotulo' => self::STATUS_CONFERENCIA[$status],
            'mensagem' => $mensagens[$status],
            'repetido' => (bool) $anterior,
        ];
    }

    /** Aceita o número puro ou o link do QR (…/admin/patrimonio/qr?n=NUM). */
    public static function numeroLido(string $lido): string
    {
        $lido = trim($lido);
        if (preg_match('#^https?://#i', $lido)) {
            $q = (string) parse_url($lido, PHP_URL_QUERY);
            parse_str($q, $p);

            return trim((string) ($p['n'] ?? ''));
        }

        return $lido;
    }

    /**
     * Encerra a campanha. Se pedido, os bens não conferidos viram "não localizado".
     *
     * @return int quantos bens foram marcados como não localizados
     */
    public function encerrarCampanha(int $id, bool $marcarPendentes, ?int $usuarioId): int
    {
        $c = $this->campanha($id);
        if (!$c || $c['status'] !== 'aberta') {
            throw new RuntimeException('Esse inventário não está em andamento.');
        }
        $marcados = 0;
        $this->db->beginTransaction();
        try {
            if ($marcarPendentes) {
                foreach ($this->itensCampanha($c, 'pendentes', 100000) as $p) {
                    $this->db->insert(
                        "INSERT INTO patrimony_inventory_checks (campaign_id, asset_id, location_id, status_conferencia, observacoes, conferido_por)
                         VALUES (:c, :a, NULL, 'nao_localizado', 'Não conferido até o encerramento', :u)",
                        ['c' => $id, 'a' => (int) $p['id'], 'u' => $usuarioId]
                    );
                    $this->db->update("UPDATE patrimony_assets SET status = 'nao_localizado' WHERE id = :id", ['id' => (int) $p['id']]);
                    $marcados++;
                }
            }
            $n = $this->db->update(
                "UPDATE patrimony_inventory_campaigns SET status = 'encerrada', encerrada_por = :u, encerrada_em = NOW() WHERE id = :id AND status = 'aberta'",
                ['u' => $usuarioId, 'id' => $id]
            );
            if ($n === 0) {
                throw new RuntimeException('O inventário já foi encerrado por outra pessoa.');
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }

        return $marcados;
    }

    public function cancelarCampanha(int $id, ?int $usuarioId): void
    {
        $n = $this->db->update(
            "UPDATE patrimony_inventory_campaigns SET status = 'cancelada', encerrada_por = :u, encerrada_em = NOW() WHERE id = :id AND status = 'aberta'",
            ['u' => $usuarioId, 'id' => $id]
        );
        if ($n === 0) {
            throw new RuntimeException('Esse inventário não está em andamento.');
        }
    }

    // ------------------------------------------------------------------
    // Apoio
    // ------------------------------------------------------------------

    public function fornecedoresAtivos(): array
    {
        if (!$this->db->tableExists('inventory_suppliers')) {
            return [];
        }

        return $this->db->fetchAll('SELECT id, nome FROM inventory_suppliers WHERE ativo = 1 ORDER BY nome') ?: [];
    }

    private function filtroUnidade(string $alias, string $prefixo, array &$params): string
    {
        $f = RecursosUnidade::filtro($alias, $prefixo);
        if ($f['sql'] === '') {
            return '';
        }
        $params += $f['params'];

        return ' AND ' . $f['sql'];
    }

    private function like(array &$params, string $prefixo, string $termo, array $colunas): string
    {
        $partes = [];
        foreach ($colunas as $i => $coluna) {
            $params[$prefixo . $i] = '%' . $termo . '%';
            $partes[] = $coluna . ' LIKE :' . $prefixo . $i;
        }

        return '(' . implode(' OR ', $partes) . ')';
    }

    private function dataOuNull($v): ?string
    {
        $v = trim((string) $v);
        if ($v === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }
        [$a, $m, $d] = array_map('intval', explode('-', $v));

        return checkdate($m, $d, $a) ? $v : null;
    }
}
