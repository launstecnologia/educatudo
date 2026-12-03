<?php

namespace App\Modulos\Financeiro\Models;


use App\Core\Database;
class FinancePlan
{
    private $db;
    private ?bool $temCursoId = null;
    /** @var array<string,bool> */
    private array $cacheColunasItem = [];

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function temColunaCursoId(): bool
    {
        if ($this->temCursoId !== null) {
            return $this->temCursoId;
        }
        $row = $this->db->fetch('SHOW COLUMNS FROM finance_plans LIKE ?', ['curso_id']);
        $this->temCursoId = (bool) $row;
        return $this->temCursoId;
    }

    public function all(?int $anoLetivoId = null, bool $apenasAtivos = true): array
    {
        $where = $apenasAtivos ? ['fp.ativo = 1'] : ['1=1'];
        $params = [];
        if ($anoLetivoId) { $where[] = 'fp.ano_letivo_id = ?'; $params[] = $anoLetivoId; }
        $joinCiclo = $this->temColunaCursoId()
            ? 'LEFT JOIN curso c ON c.id = fp.curso_id'
            : 'LEFT JOIN curso c ON c.id = s.curso_id';
        return $this->db->fetchAll(
            "SELECT fp.*, al.ano AS ano_letivo_nome, c.nome AS ciclo_nome, s.nome AS serie_nome
             FROM finance_plans fp
             LEFT JOIN ano_letivo al ON al.id = fp.ano_letivo_id
             LEFT JOIN serie s       ON s.id  = fp.serie_id
             {$joinCiclo}
             WHERE " . implode(' AND ', $where) . " ORDER BY fp.nome",
            $params
        ) ?: [];
    }

    public function findById(int $id): ?array
    {
        $joinCiclo = $this->temColunaCursoId()
            ? 'LEFT JOIN curso c ON c.id = fp.curso_id'
            : 'LEFT JOIN curso c ON c.id = s.curso_id';
        return $this->db->fetch(
            "SELECT fp.*, al.ano AS ano_letivo_nome, c.nome AS ciclo_nome, s.nome AS serie_nome
             FROM finance_plans fp
             LEFT JOIN ano_letivo al ON al.id = fp.ano_letivo_id
             LEFT JOIN serie s       ON s.id  = fp.serie_id
             {$joinCiclo}
             WHERE fp.id = ?",
            [$id]
        ) ?: null;
    }

    public function getItems(int $planId): array
    {
        // LEFT JOIN unidades only when table exists (not all tenants have it)
        $hasUnidades = $this->db->fetch(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'unidades'"
        );
        if ($hasUnidades) {
            return $this->db->fetchAll(
                "SELECT fpi.*, u.nome AS unidade_nome, u.razao_social AS unidade_razao, u.cnpj AS unidade_cnpj
                 FROM finance_plan_items fpi
                 LEFT JOIN unidades u ON u.id = fpi.unidade_id
                 WHERE fpi.plan_id = ?
                 ORDER BY fpi.ordem, fpi.id",
                [$planId]
            ) ?: [];
        }
        return $this->db->fetchAll(
            "SELECT * FROM finance_plan_items WHERE plan_id = ? ORDER BY ordem, id",
            [$planId]
        ) ?: [];
    }

    public function create(array $d): int
    {
        if ($this->temColunaCursoId()) {
            $this->db->insert(
                'INSERT INTO finance_plans (nome, descricao, ano_letivo_id, curso_id, serie_id, ativo)
                 VALUES (?,?,?,?,?,?)',
                [
                    $d['nome'],
                    $d['descricao'] ?? null,
                    (int) $d['ano_letivo_id'],
                    (int) ($d['curso_id'] ?? 0) ?: null,
                    null,
                    !empty($d['ativo']) ? 1 : 1,
                ]
            );
        } else {
            $this->db->insert(
                'INSERT INTO finance_plans (nome, descricao, ano_letivo_id, serie_id, ativo)
                 VALUES (?,?,?,?,?)',
                [
                    $d['nome'],
                    $d['descricao'] ?? null,
                    (int) $d['ano_letivo_id'],
                    (int) ($d['serie_id'] ?? 0) ?: null,
                    !empty($d['ativo']) ? 1 : 1,
                ]
            );
        }
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $d): bool
    {
        if ($id <= 0 || $this->findById($id) === null) {
            return false;
        }
        if ($this->temColunaCursoId()) {
            $this->db->update(
                'UPDATE finance_plans
                 SET nome = ?, descricao = ?, ano_letivo_id = ?, curso_id = ?, serie_id = NULL
                 WHERE id = ?',
                [
                    trim((string) ($d['nome'] ?? '')),
                    trim((string) ($d['descricao'] ?? '')) ?: null,
                    (int) ($d['ano_letivo_id'] ?? 0),
                    (int) ($d['curso_id'] ?? 0) ?: null,
                    $id,
                ]
            );
        } else {
            $this->db->update(
                'UPDATE finance_plans
                 SET nome = ?, descricao = ?, ano_letivo_id = ?
                 WHERE id = ?',
                [
                    trim((string) ($d['nome'] ?? '')),
                    trim((string) ($d['descricao'] ?? '')) ?: null,
                    (int) ($d['ano_letivo_id'] ?? 0),
                    $id,
                ]
            );
        }
        return true;
    }

    public function addItem(int $planId, array $d): int
    {
        $dados = $this->normalizarItemPlano($d);
        $cols = ['plan_id', 'categoria', 'descricao', 'valor_base', 'num_parcelas', 'mes_inicio', 'mes_fim', 'dia_vencimento', 'fornecedor_externo', 'nome_instituicao', 'unidade_id', 'ordem'];
        $vals = [
            $planId,
            $dados['categoria'],
            $dados['descricao'],
            $dados['valor_base'],
            $dados['num_parcelas'],
            $dados['mes_inicio'],
            $dados['mes_fim'],
            $dados['dia_vencimento'],
            $dados['fornecedor_externo'],
            $dados['nome_instituicao'],
            $dados['unidade_id'],
            $dados['ordem'],
        ];
        foreach (['valor_entrada', 'entrada_num_parcelas', 'entrada_mes_inicio', 'entrada_mes_fim', 'entrada_meses', 'ano_cobranca', 'permite_desconto'] as $col) {
            if ($this->temColunaItem($col)) {
                $cols[] = $col;
                $vals[] = $dados[$col];
            }
        }
        $placeholders = implode(',', array_fill(0, count($cols), '?'));
        $this->db->insert(
            'INSERT INTO finance_plan_items (' . implode(', ', $cols) . ') VALUES (' . $placeholders . ')',
            $vals
        );
        return (int)$this->db->lastInsertId();
    }

    public function findItem(int $planId, int $itemId): ?array
    {
        if ($planId <= 0 || $itemId <= 0) {
            return null;
        }
        return $this->db->fetch(
            'SELECT * FROM finance_plan_items WHERE id = ? AND plan_id = ?',
            [$itemId, $planId]
        ) ?: null;
    }

    public function updateItem(int $planId, int $itemId, array $d): bool
    {
        if ($this->findItem($planId, $itemId) === null) {
            return false;
        }
        $dados = $this->normalizarItemPlano($d);
        $sets = [
            'categoria = ?',
            'descricao = ?',
            'valor_base = ?',
            'num_parcelas = ?',
            'mes_inicio = ?',
            'mes_fim = ?',
            'dia_vencimento = ?',
            'fornecedor_externo = ?',
            'nome_instituicao = ?',
            'unidade_id = ?',
        ];
        $params = [
            $dados['categoria'],
            $dados['descricao'],
            $dados['valor_base'],
            $dados['num_parcelas'],
            $dados['mes_inicio'],
            $dados['mes_fim'],
            $dados['dia_vencimento'],
            $dados['fornecedor_externo'],
            $dados['nome_instituicao'],
            $dados['unidade_id'],
        ];
        foreach (['valor_entrada', 'entrada_num_parcelas', 'entrada_mes_inicio', 'entrada_mes_fim', 'entrada_meses', 'ano_cobranca', 'permite_desconto'] as $col) {
            if ($this->temColunaItem($col)) {
                $sets[] = $col . ' = ?';
                $params[] = $dados[$col];
            }
        }
        $params[] = $itemId;
        $params[] = $planId;
        $this->db->update(
            'UPDATE finance_plan_items SET ' . implode(', ', $sets) . ' WHERE id = ? AND plan_id = ?',
            $params
        );
        return true;
    }

    /** @return array<string,mixed> */
    private function normalizarItemPlano(array $d): array
    {
        $categoria = (string) ($d['categoria'] ?? 'mensalidade');
        if ($categoria === '') {
            $categoria = 'mensalidade';
        }
        $valorBase = $this->parseDinheiro($d['valor_base'] ?? '0') ?? 0.0;
        $valorEntrada = $this->parseDinheiro($d['valor_entrada'] ?? '');
        if ($valorEntrada !== null && $categoria === 'matricula' && $valorBase > 0 && $valorEntrada > $valorBase) {
            // No item de taxa, a entrada não passa do total do item.
            $valorEntrada = $valorBase;
        }
        $anoCobranca = (string) ($d['ano_cobranca'] ?? 'ano_letivo');
        if (!in_array($anoCobranca, ['ano_letivo', 'ano_anterior'], true)) {
            $anoCobranca = 'ano_letivo';
        }
        // Checkbox + hidden: POST pode vir como "0"/"1" ou array [0,1].
        $permiteRaw = $d['permite_desconto'] ?? 1;
        if (is_array($permiteRaw)) {
            $permiteRaw = end($permiteRaw);
        }
        $permiteDesconto = !empty($permiteRaw) && (string) $permiteRaw !== '0' ? 1 : 0;

        $habRaw = $d['entrada_habilitada'] ?? null;
        if (is_array($habRaw)) {
            $habRaw = end($habRaw);
        }
        $entradaHabilitadaExplicita = $habRaw !== null && $habRaw !== '';
        $entradaHabilitada = $entradaHabilitadaExplicita
            ? ((string) $habRaw === '1' || $habRaw === 1 || $habRaw === true)
            : null;

        $entradaNumRaw = $d['entrada_num_parcelas'] ?? 0;
        if (is_array($entradaNumRaw)) {
            $entradaNumRaw = end($entradaNumRaw);
        }
        $entradaNum = max(0, min(13, (int) $entradaNumRaw));
        $mesesInformados = $this->lerMesesEntrada($d['entrada_meses_json'] ?? ($d['entrada_meses'] ?? null));
        if ($entradaHabilitada !== false && count($mesesInformados) > $entradaNum) {
            $entradaNum = min(13, count($mesesInformados));
        }
        $entradaMeses = $this->normalizarEntradaMeses($mesesInformados, $entradaNum);
        $mesesCalendario = array_values(array_filter($entradaMeses, static fn ($m) => (int) $m >= 1 && (int) $m <= 12));
        $entradaMesI = $mesesCalendario !== [] ? min($mesesCalendario) : (int) ($d['entrada_mes_inicio'] ?? 0);
        $entradaMesF = $mesesCalendario !== [] ? max($mesesCalendario) : (int) ($d['entrada_mes_fim'] ?? 0);

        $numParcelas = max(1, min(13, (int) ($d['num_parcelas'] ?? 1)));

        $comEntrada = in_array($categoria, ['mensalidade', 'matricula'], true);
        // Flag explícita do formulário: desligar zera o bloco da entrada.
        if ($entradaHabilitada === false) {
            $valorEntrada = null;
            $entradaNum = 0;
            $entradaMesI = 0;
            $entradaMesF = 0;
            $entradaMeses = [];
            $anoCobranca = 'ano_letivo';
        }
        // 12x sem pagamento inicial: não grava entrada. Com saldo de 11 e entrada
        // ligada, num_parcelas também chega 12, mas o valor e a quantidade vêm preenchidos.
        $entradaInformada = $valorEntrada !== null || $entradaNum > 0;
        if ($entradaHabilitada !== true && $categoria === 'mensalidade' && $numParcelas === 12 && !$entradaInformada) {
            $valorEntrada = null;
            $entradaNum = 0;
            $entradaMesI = 0;
            $entradaMesF = 0;
            $entradaMeses = [];
            $anoCobranca = 'ano_letivo';
        }
        if (!$comEntrada) {
            $permiteDesconto = 1;
            $valorEntrada = null;
            $anoCobranca = 'ano_letivo';
            $entradaNum = 0;
            $entradaMesI = 0;
            $entradaMesF = 0;
            $entradaMeses = [];
        }

        // Entrada ligada e valor vazio: uma cota da anuidade (valor ÷ N).
        $deveCalcularEntrada = $entradaHabilitada === true
            || ($entradaHabilitada === null && ($numParcelas > 12 || $entradaNum > 0));
        if ($categoria === 'mensalidade' && $valorBase > 0 && $valorEntrada === null && $deveCalcularEntrada) {
            $divisor = max(1, $numParcelas);
            $valorEntrada = round($valorBase / $divisor, 2);
            if ($entradaNum <= 0) {
                $entradaNum = 1;
                $entradaMeses = $this->normalizarEntradaMeses(null, $entradaNum);
                $mesesCalendario = array_values(array_filter(
                    $entradaMeses,
                    static fn ($m) => (int) $m >= 1 && (int) $m <= 12
                ));
                $entradaMesI = $mesesCalendario !== [] ? min($mesesCalendario) : 0;
                $entradaMesF = $mesesCalendario !== [] ? max($mesesCalendario) : 0;
            }
        }

        return [
            'categoria' => $categoria,
            'descricao' => (string) ($d['descricao'] ?? ''),
            'valor_base' => $valorBase,
            'valor_entrada' => $valorEntrada,
            'entrada_num_parcelas' => $entradaNum > 0 ? $entradaNum : null,
            'entrada_mes_inicio' => ($entradaMesI >= 1 && $entradaMesI <= 12) ? $entradaMesI : null,
            'entrada_mes_fim' => ($entradaMesF >= 1 && $entradaMesF <= 12) ? $entradaMesF : null,
            'entrada_meses' => $entradaMeses !== [] ? json_encode(array_values($entradaMeses), JSON_UNESCAPED_UNICODE) : null,
            'num_parcelas' => $numParcelas,
            'mes_inicio' => max(1, min(12, (int) ($d['mes_inicio'] ?? 1))),
            'mes_fim' => (int) ($d['mes_fim'] ?? $d['mes_inicio'] ?? 1) ?: null,
            'ano_cobranca' => $anoCobranca,
            'permite_desconto' => $permiteDesconto,
            'dia_vencimento' => (int) ($d['dia_vencimento'] ?? 0) ?: null,
            'fornecedor_externo' => !empty($d['fornecedor_externo']) ? 1 : 0,
            'nome_instituicao' => trim((string) ($d['nome_instituicao'] ?? '')) ?: null,
            'unidade_id' => (int) ($d['unidade_id'] ?? 0) ?: null,
            'ordem' => (int) ($d['ordem'] ?? 0),
        ];
    }

    /** Aceita "2000.00", "2000" ou "2.000,00". */
    private function parseDinheiro(mixed $raw): ?float
    {
        $s = trim((string) $raw);
        if ($s === '') {
            return null;
        }
        if (str_contains($s, ',')) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        }
        if (!is_numeric($s)) {
            return null;
        }
        $v = round((float) $s, 2);
        return $v > 0 ? $v : null;
    }

    /**
     * Meses enviados pelo formulário, sem cortar pela quantidade.
     *
     * @return list<int>
     */
    private function lerMesesEntrada(mixed $raw): array
    {
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $m) {
            $n = (int) $m;
            if ($n === 0 || ($n >= 1 && $n <= 12)) {
                $out[] = $n;
            }
            if (count($out) >= 13) {
                break;
            }
        }
        return $out;
    }

    /**
     * Lista de meses da entrada: 0 = Entrada/reserva, 1–12 = mês civil.
     *
     * @param mixed $raw
     * @return list<int>
     */
    private function normalizarEntradaMeses(mixed $raw, int $entradaNum): array
    {
        if ($entradaNum <= 0) {
            return [];
        }
        $out = $this->lerMesesEntrada($raw);
        if ($out === []) {
            // Padrão: 1ª na contratação; se 13, preenche Jan–Dez.
            $out = [0];
            if ($entradaNum >= 13) {
                for ($i = 1; $i <= 12; $i++) {
                    $out[] = $i;
                }
            } elseif ($entradaNum > 1) {
                for ($i = 1; $i < $entradaNum; $i++) {
                    $out[] = min(12, $i);
                }
            }
        }
        while (count($out) > $entradaNum) {
            array_pop($out);
        }
        while (count($out) < $entradaNum) {
            $ocupados = [];
            foreach ($out as $mesOcupado) {
                $mesOcupado = (int) $mesOcupado;
                if ($mesOcupado >= 1 && $mesOcupado <= 12) {
                    $ocupados[$mesOcupado] = true;
                }
            }
            $proximo = 1;
            for ($c = 1; $c <= 12; $c++) {
                if (!isset($ocupados[$c])) {
                    $proximo = $c;
                    break;
                }
            }
            $out[] = $proximo;
        }
        // 0 = na contratação. Meses 1–12 não se repetem.
        $usados = [];
        foreach ($out as $i => $m) {
            $m = (int) $m;
            if ($m === 0) {
                $out[$i] = 0;
                continue;
            }
            if ($m < 1 || $m > 12 || isset($usados[$m])) {
                for ($c = 1; $c <= 12; $c++) {
                    if (!isset($usados[$c])) {
                        $m = $c;
                        break;
                    }
                }
            }
            $usados[$m] = true;
            $out[$i] = $m;
        }
        return array_values(array_map('intval', $out));
    }

    private function temColunaItem(string $coluna): bool
    {
        if (array_key_exists($coluna, $this->cacheColunasItem)) {
            return $this->cacheColunasItem[$coluna];
        }
        try {
            $row = $this->db->fetch('SHOW COLUMNS FROM finance_plan_items LIKE ?', [$coluna]);
            $this->cacheColunasItem[$coluna] = !empty($row);
        } catch (\Throwable $e) {
            $this->cacheColunasItem[$coluna] = false;
        }
        return $this->cacheColunasItem[$coluna];
    }

    public function removeItem(int $planId, int $itemId): bool
    {
        if ($this->findItem($planId, $itemId) === null) {
            return false;
        }
        $this->db->delete(
            'DELETE FROM finance_plan_items WHERE id = ? AND plan_id = ?',
            [$itemId, $planId]
        );
        return true;
    }

    public function toggle(int $id): void
    {
        $this->db->update("UPDATE finance_plans SET ativo = NOT ativo WHERE id = ?", [$id]);
    }

    public function delete(int $id): void
    {
        $this->db->update("DELETE FROM finance_plan_items WHERE plan_id = ?", [$id]);
        $this->db->update("DELETE FROM finance_plans WHERE id = ?", [$id]);
    }

    public function totalPlan(int $planId): float
    {
        $items = $this->getItems($planId);
        return array_sum(array_column($items, 'valor_base'));
    }
}

if (!class_exists('FinancePlan', false) && class_exists(__NAMESPACE__ . '\\FinancePlan', false)) {
    class_alias(__NAMESPACE__ . '\\FinancePlan', 'FinancePlan');
}
