<?php

namespace App\Modulos\Presenca\Services;

/**
 * Cadastro que a catraca puxa (alunos, turmas, responsáveis).
 * O código estável é o da integração (RA por padrão). Sem CPF, foto ou endereço.
 */
class PresencaCadastroCatracaService
{
    private $db;

    /** @var array<string, array<string, bool>> */
    private array $colunasCache = [];

    public function __construct(?\App\Core\Database $db = null)
    {
        $this->db = $db ?? \App\Core\Database::getInstance();
    }

    /**
     * @param array<string,mixed> $integracao
     * @return array{pagina:int,total_paginas:int,total:int,alunos:list<array<string,mixed>>}
     */
    public function alunos(array $integracao, int $pagina, int $porPagina, ?string $desde): array
    {
        [$pagina, $porPagina, $offset] = $this->pagina($pagina, $porPagina);
        $mapa = (string) ($integracao['mapeamento_identificador'] ?? 'ra');
        $cols = $this->colunas('alunos');
        $turno = isset($this->colunas('turmas')['turno']) ? 't.turno' : 'NULL';
        $status = isset($cols['status']) ? 'a.status' : "'ACTIVE'";
        $nasc = isset($cols['data_nasc']) ? 'a.data_nasc' : 'NULL';
        $cartao = $this->db->tableExists('presenca_identificadores')
            ? "(SELECT pi.valor FROM presenca_identificadores pi WHERE pi.aluno_id = a.id AND pi.tipo = 'cartao' ORDER BY pi.id DESC LIMIT 1)"
            : 'NULL';

        $where = '1=1' . $this->filtroAlunosAtivos($cols) . $this->filtroCodigoPreenchido($mapa, $cols, $cartao !== 'NULL');
        $params = [];
        if ($desde !== null && isset($cols['updated_at'])) {
            $where .= ' AND a.updated_at >= :desde';
            $params['desde'] = $desde;
        }

        $total = (int) ($this->db->fetch("SELECT COUNT(*) AS n FROM alunos a WHERE {$where}", $params)['n'] ?? 0);
        $rows = $this->db->fetchAll(
            "SELECT a.id, a.nome, a.ra, a.codigo_aluno, a.ativo, {$status} AS status, {$nasc} AS data_nasc,
                    t.id AS turma_id, t.nome AS turma_nome, {$turno} AS turma_turno, t.ano_letivo,
                    {$cartao} AS cartao
             FROM alunos a
             LEFT JOIN turmas t ON t.id = a.turma_id
             WHERE {$where}
             ORDER BY a.id ASC
             LIMIT {$porPagina} OFFSET {$offset}",
            $params
        ) ?: [];

        $alunos = [];
        foreach ($rows as $row) {
            $codigo = $this->codigoAluno($row, $mapa);
            if ($codigo === '') {
                continue;
            }
            $item = [
                'codigo' => $codigo,
                'nome' => (string) ($row['nome'] ?? ''),
                'situacao' => $this->situacaoAluno($row),
            ];
            if (!empty($row['turma_id'])) {
                $item['turma'] = [
                    'codigo' => (string) (int) $row['turma_id'],
                    'nome' => (string) ($row['turma_nome'] ?? ''),
                    'turno' => $this->turno((string) ($row['turma_turno'] ?? '')),
                    'periodo_letivo' => (string) ($row['ano_letivo'] ?? ''),
                ];
            }
            $nascValor = trim((string) ($row['data_nasc'] ?? ''));
            if ($nascValor !== '' && $nascValor !== '0000-00-00') {
                $item['nascimento'] = substr($nascValor, 0, 10);
            }
            $cartaoValor = trim((string) ($row['cartao'] ?? ''));
            if ($cartaoValor !== '') {
                $item['cartao'] = $cartaoValor;
            }
            $alunos[] = $item;
        }

        return $this->envelope($pagina, $porPagina, $total, 'alunos', $alunos);
    }

    /**
     * @return array{pagina:int,total_paginas:int,total:int,turmas:list<array<string,mixed>>}
     */
    public function turmas(int $pagina, int $porPagina, ?string $desde): array
    {
        [$pagina, $porPagina, $offset] = $this->pagina($pagina, $porPagina);
        $cols = $this->colunas('turmas');
        $turno = isset($cols['turno']) ? 'turno' : 'NULL AS turno';
        $where = '1=1';
        $params = [];
        if ($desde !== null && isset($cols['updated_at'])) {
            $where .= ' AND updated_at >= :desde';
            $params['desde'] = $desde;
        }
        $total = (int) ($this->db->fetch("SELECT COUNT(*) AS n FROM turmas WHERE {$where}", $params)['n'] ?? 0);
        $rows = $this->db->fetchAll(
            "SELECT id, nome, ano_letivo, ativo, {$turno}
             FROM turmas
             WHERE {$where}
             ORDER BY ano_letivo DESC, nome ASC
             LIMIT {$porPagina} OFFSET {$offset}",
            $params
        ) ?: [];
        $turmas = [];
        foreach ($rows as $row) {
            $turmas[] = [
                'codigo' => (string) (int) $row['id'],
                'nome' => (string) ($row['nome'] ?? ''),
                'turno' => $this->turno((string) ($row['turno'] ?? '')),
                'periodo_letivo' => (string) ($row['ano_letivo'] ?? ''),
                'situacao' => ((int) ($row['ativo'] ?? 0) === 1) ? 'ativo' : 'inativo',
            ];
        }
        return $this->envelope($pagina, $porPagina, $total, 'turmas', $turmas);
    }

    /**
     * @param array<string,mixed> $integracao
     * @return array{pagina:int,total_paginas:int,total:int,responsaveis:list<array<string,mixed>>}
     */
    public function responsaveis(array $integracao, int $pagina, int $porPagina, ?string $desde): array
    {
        [$pagina, $porPagina, $offset] = $this->pagina($pagina, $porPagina);
        if (!$this->db->tableExists('responsaveis')) {
            return $this->envelope($pagina, $porPagina, 0, 'responsaveis', []);
        }
        $cols = $this->colunas('responsaveis');
        if (isset($cols['celular'])) {
            $telefoneSql = 'celular';
            $telExtra = isset($cols['telefone']) ? ', telefone' : '';
        } elseif (isset($cols['telefone'])) {
            $telefoneSql = 'telefone';
            $telExtra = '';
        } else {
            $telefoneSql = 'NULL';
            $telExtra = '';
        }
        $where = '1=1';
        $params = [];
        if ($desde !== null && isset($cols['updated_at'])) {
            $where .= ' AND updated_at >= :desde';
            $params['desde'] = $desde;
        }
        $total = (int) ($this->db->fetch("SELECT COUNT(*) AS n FROM responsaveis WHERE {$where}", $params)['n'] ?? 0);
        $rows = $this->db->fetchAll(
            "SELECT id, nome, ativo, {$telefoneSql} AS celular {$telExtra}
             FROM responsaveis
             WHERE {$where}
             ORDER BY id ASC
             LIMIT {$porPagina} OFFSET {$offset}",
            $params
        ) ?: [];

        $ids = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        $vinculos = $this->vinculosDosResponsaveis($ids, (string) ($integracao['mapeamento_identificador'] ?? 'ra'));

        $lista = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            $info = $vinculos[$id] ?? ['alunos' => [], 'retirada' => false];
            $item = [
                'codigo' => (string) $id,
                'nome' => (string) ($row['nome'] ?? ''),
                'situacao' => ((int) ($row['ativo'] ?? 0) === 1) ? 'ativo' : 'inativo',
                'alunos' => $info['alunos'],
            ];
            $fone = trim((string) ($row['celular'] ?? ''));
            if ($fone === '') {
                $fone = trim((string) ($row['telefone'] ?? ''));
            }
            if ($fone !== '') {
                $item['telefone'] = $fone;
            }
            if (!empty($info['retirada'])) {
                $item['tipo_autorizacao'] = 'retirada';
            }
            $lista[] = $item;
        }
        return $this->envelope($pagina, $porPagina, $total, 'responsaveis', $lista);
    }

    public function interpretarData(?string $raw): ?string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }
        try {
            $dt = new \DateTimeImmutable($raw);
        } catch (\Throwable $e) {
            throw new \InvalidArgumentException('alterados_desde inválido. Use data ISO-8601.');
        }
        return $dt->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('Y-m-d H:i:s');
    }

    /**
     * @param list<int> $ids
     * @return array<int, array{alunos:list<string>,retirada:bool}>
     */
    private function vinculosDosResponsaveis(array $ids, string $mapa): array
    {
        $out = [];
        if ($ids === []) {
            return $out;
        }
        $ph = [];
        $params = [];
        foreach ($ids as $i => $id) {
            $k = 'r' . $i;
            $ph[] = ':' . $k;
            $params[$k] = $id;
        }
        $in = implode(',', $ph);
        $colsAluno = $this->colunas('alunos');
        $codigoSel = isset($colsAluno['codigo_aluno']) ? 'a.codigo_aluno' : 'NULL AS codigo_aluno';
        $cartaoSel = $this->db->tableExists('presenca_identificadores')
            ? "(SELECT pi.valor FROM presenca_identificadores pi WHERE pi.aluno_id = a.id AND pi.tipo = 'cartao' ORDER BY pi.id DESC LIMIT 1) AS cartao"
            : 'NULL AS cartao';

        if ($this->db->tableExists('alunos_responsaveis')) {
            $colsAr = $this->colunas('alunos_responsaveis');
            $retirada = isset($colsAr['pode_retirar']) ? 'ar.pode_retirar' : '0';
            $ativoAr = isset($colsAr['ativo']) ? 'AND ar.ativo = 1' : '';
            $rows = $this->db->fetchAll(
                "SELECT ar.responsavel_id, {$retirada} AS pode_retirar, a.id, a.ra, {$codigoSel}, {$cartaoSel}
                 FROM alunos_responsaveis ar
                 INNER JOIN alunos a ON a.id = ar.aluno_id
                 WHERE ar.responsavel_id IN ({$in}) {$ativoAr}",
                $params
            ) ?: [];
            foreach ($rows as $row) {
                $this->somarVinculo($out, $row, $mapa);
            }
        }

        if (isset($colsAluno['responsavel_id'])) {
            $rows = $this->db->fetchAll(
                "SELECT a.responsavel_id, 0 AS pode_retirar, a.id, a.ra, {$codigoSel}, {$cartaoSel}
                 FROM alunos a
                 WHERE a.responsavel_id IN ({$in})",
                $params
            ) ?: [];
            foreach ($rows as $row) {
                $this->somarVinculo($out, $row, $mapa);
            }
        }
        return $out;
    }

    /**
     * @param array<int, array{alunos:list<string>,retirada:bool}> $out
     * @param array<string,mixed> $row
     */
    private function somarVinculo(array &$out, array $row, string $mapa): void
    {
        $rid = (int) ($row['responsavel_id'] ?? 0);
        if ($rid <= 0) {
            return;
        }
        if (!isset($out[$rid])) {
            $out[$rid] = ['alunos' => [], 'retirada' => false];
        }
        $codigo = $this->codigoAluno($row, $mapa);
        if ($codigo !== '' && !in_array($codigo, $out[$rid]['alunos'], true)) {
            $out[$rid]['alunos'][] = $codigo;
        }
        if ((int) ($row['pode_retirar'] ?? 0) === 1) {
            $out[$rid]['retirada'] = true;
        }
    }

    /**
     * @param array<string,mixed> $row
     */
    private function codigoAluno(array $row, string $mapa): string
    {
        if ($mapa === 'aluno_id') {
            return (string) (int) ($row['id'] ?? 0);
        }
        if ($mapa === 'codigo_aluno') {
            $codigo = trim((string) ($row['codigo_aluno'] ?? ''));
            if ($codigo !== '') {
                return $codigo;
            }
        }
        if ($mapa === 'cartao') {
            $cartao = trim((string) ($row['cartao'] ?? ''));
            if ($cartao !== '') {
                return $cartao;
            }
        }
        return trim((string) ($row['ra'] ?? ''));
    }

    /**
     * @param array<string, bool> $cols
     */
    private function filtroAlunosAtivos(array $cols): string
    {
        $partes = [];
        if (isset($cols['ativo'])) {
            $partes[] = 'a.ativo = 1';
        }
        if (isset($cols['status'])) {
            $partes[] = "a.status IN ('ACTIVE', 'PENDING')";
        }
        return $partes === [] ? '' : ' AND ' . implode(' AND ', $partes);
    }

    /**
     * @param array<string, bool> $cols
     */
    private function filtroCodigoPreenchido(string $mapa, array $cols, bool $temCartao): string
    {
        $ra = isset($cols['ra']) ? "TRIM(COALESCE(a.ra, '')) <> ''" : '1=0';
        if ($mapa === 'aluno_id') {
            return ' AND a.id > 0';
        }
        if ($mapa === 'codigo_aluno' && isset($cols['codigo_aluno'])) {
            return " AND (TRIM(COALESCE(a.codigo_aluno, '')) <> '' OR {$ra})";
        }
        if ($mapa === 'cartao' && $temCartao) {
            return " AND (EXISTS (SELECT 1 FROM presenca_identificadores pi WHERE pi.aluno_id = a.id AND pi.tipo = 'cartao' AND TRIM(pi.valor) <> '') OR {$ra})";
        }
        return isset($cols['ra']) ? " AND {$ra}" : '';
    }

    /**
     * @param array<string,mixed> $row
     */
    private function situacaoAluno(array $row): string
    {
        $ativo = (int) ($row['ativo'] ?? 0) === 1;
        $status = strtoupper((string) ($row['status'] ?? 'ACTIVE'));
        if ($ativo && in_array($status, ['ACTIVE', 'PENDING'], true)) {
            return 'ativo';
        }
        return 'inativo';
    }

    private function turno(string $raw): ?string
    {
        $t = strtolower(trim($raw));
        $map = [
            'manha' => 'manha',
            'manhã' => 'manha',
            'm' => 'manha',
            'tarde' => 'tarde',
            't' => 'tarde',
            'noite' => 'noite',
            'n' => 'noite',
            'integral' => 'integral',
            'i' => 'integral',
        ];
        if ($t === '') {
            return null;
        }
        return $map[$t] ?? $t;
    }

    /**
     * @param list<array<string,mixed>> $itens
     * @return array{pagina:int,total_paginas:int,total:int}
     */
    private function envelope(int $pagina, int $porPagina, int $total, string $chave, array $itens): array
    {
        return [
            'pagina' => $pagina,
            'total_paginas' => $total > 0 ? (int) ceil($total / $porPagina) : 0,
            'total' => $total,
            $chave => $itens,
        ];
    }

    /**
     * @return array{0:int,1:int,2:int}
     */
    private function pagina(int $pagina, int $porPagina): array
    {
        $pagina = max(1, min(100000, $pagina));
        $porPagina = max(1, min(200, $porPagina));
        return [$pagina, $porPagina, ($pagina - 1) * $porPagina];
    }

    /**
     * @return array<string, bool>
     */
    private function colunas(string $tabela): array
    {
        if (isset($this->colunasCache[$tabela])) {
            return $this->colunasCache[$tabela];
        }
        if (!preg_match('/^[a-z_]+$/', $tabela)) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t',
            ['t' => $tabela]
        ) ?: [];
        $set = [];
        foreach ($rows as $row) {
            $nome = strtolower((string) ($row['COLUMN_NAME'] ?? ''));
            if ($nome !== '') {
                $set[$nome] = true;
            }
        }
        $this->colunasCache[$tabela] = $set;
        return $set;
    }
}

if (!class_exists('PresencaCadastroCatracaService', false) && class_exists(__NAMESPACE__ . '\\PresencaCadastroCatracaService', false)) {
    class_alias(__NAMESPACE__ . '\\PresencaCadastroCatracaService', 'PresencaCadastroCatracaService');
}
