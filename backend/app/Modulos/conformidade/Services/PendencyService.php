<?php

namespace App\Modulos\Conformidade\Services;

use App\Core\Database;
use Throwable;


/**
 * EducaTudo - PendencyService
 *
 * Central de Pendências: lista, de forma consolidada, tudo o que está em
 * desacordo nos módulos (documentação do aluno, Censo/INEP, diário em atraso),
 * para a coordenação/secretaria resolver antes de auditorias e do Censo Escolar.
 */
class PendencyService
{
    /** @var Database */
    private $db;

    private const DOCS_ESSENCIAIS = [
        'cpf' => 'CPF/CIN',
        'certidao_nascimento' => 'Certidão de nascimento',
        'comprovante_residencia' => 'Comprovante de residência',
    ];

    public const AREAS = [
        'documentacao' => 'Documentação',
        'censo' => 'Censo / INEP',
        'diario' => 'Diário de Classe',
        'frequencia' => 'Frequência',
    ];

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    /**
     * Lista de pendências (opcionalmente filtrada por área).
     *
     * @return list<array{area:string,area_label:string,titulo:string,descricao:string,link:?string,severidade:string}>
     */
    public function listar(string $area = '', int $limite = 500): array
    {
        $out = [];
        if ($area === '' || $area === 'documentacao') {
            $out = array_merge($out, $this->pendenciasDocumentacao($limite));
        }
        if ($area === '' || $area === 'censo') {
            $out = array_merge($out, $this->pendenciasCenso($limite));
        }
        if ($area === '' || $area === 'diario') {
            $out = array_merge($out, $this->pendenciasDiario());
        }
        if ($area === '' || $area === 'frequencia') {
            $out = array_merge($out, $this->pendenciasFrequencia());
            $out = array_merge($out, $this->pendenciasFaltasDeOrigem());
        }
        if ($area === '' || $area === 'censo') {
            foreach ($this->anosNaoHomologados() as $anoAberto) {
                $out = array_merge($out, $this->pendenciasSaidaSemMotivo($anoAberto));
            }
        }
        return array_slice($out, 0, $limite);
    }

    /** @return list<array<string,mixed>> */
    private function pendenciasDocumentacao(int $limite): array
    {
        if (!$this->tableExists('alunos_documentos') || !$this->tableExists('alunos')) {
            return [];
        }
        $tipos = array_keys(self::DOCS_ESSENCIAIS);
        $ph = implode(',', array_fill(0, count($tipos), '?'));
        $rows = $this->db->fetchAll(
            "SELECT a.id, a.nome, t.nome AS turma_nome,
                    GROUP_CONCAT(DISTINCT CASE WHEN d.status = 'entregue' THEN d.tipo END) AS entregues
             FROM alunos a
             LEFT JOIN turmas t ON t.id = a.turma_id
             LEFT JOIN alunos_documentos d ON d.aluno_id = a.id AND d.tipo IN ($ph)
             WHERE a.ativo = 1
             GROUP BY a.id, a.nome, t.nome
             LIMIT " . (int) $limite,
            $tipos
        ) ?: [];

        $out = [];
        foreach ($rows as $r) {
            $entregues = array_filter(explode(',', (string) ($r['entregues'] ?? '')));
            $faltando = [];
            foreach (self::DOCS_ESSENCIAIS as $tipo => $label) {
                if (!in_array($tipo, $entregues, true)) {
                    $faltando[] = $label;
                }
            }
            if (!$faltando) {
                continue;
            }
            $out[] = [
                'area' => 'documentacao',
                'area_label' => self::AREAS['documentacao'],
                'titulo' => (string) $r['nome'] . (($r['turma_nome'] ?? '') !== '' ? ' (' . $r['turma_nome'] . ')' : ''),
                'descricao' => 'Documentos faltando: ' . implode(', ', $faltando) . '.',
                'link' => '/admin/students/' . (int) $r['id'],
                'severidade' => count($faltando) >= 3 ? 'alta' : 'media',
            ];
        }
        return $out;
    }

    /** @return list<array<string,mixed>> */
    private function pendenciasCenso(int $limite): array
    {
        if (!$this->tableExists('alunos')) {
            return [];
        }
        $cols = $this->colunas('alunos');
        $mapa = [
            'codigo_inep' => 'código INEP',
            'cpf' => 'CPF/CIN',
            'nome_mae' => 'nome da mãe',
            'cor_raca' => 'cor/raça',
            'data_nasc' => 'data de nascimento',
        ];
        $checks = [];
        foreach ($mapa as $col => $label) {
            if (isset($cols[$col])) {
                $checks[$col] = $label;
            }
        }
        if (!$checks) {
            return [];
        }
        $sel = [];
        foreach ($checks as $col => $label) {
            $sel[] = "(a.$col IS NULL OR TRIM(a.$col) = '') AS falta_$col";
        }
        $rows = $this->db->fetchAll(
            "SELECT a.id, a.nome, t.nome AS turma_nome, " . implode(', ', $sel) . "
             FROM alunos a
             LEFT JOIN turmas t ON t.id = a.turma_id
             WHERE a.ativo = 1
             LIMIT " . (int) $limite
        ) ?: [];

        $out = [];
        foreach ($rows as $r) {
            $faltando = [];
            foreach ($checks as $col => $label) {
                if (!empty($r['falta_' . $col])) {
                    $faltando[] = $label;
                }
            }
            if (!$faltando) {
                continue;
            }
            $out[] = [
                'area' => 'censo',
                'area_label' => self::AREAS['censo'],
                'titulo' => (string) $r['nome'] . (($r['turma_nome'] ?? '') !== '' ? ' (' . $r['turma_nome'] . ')' : ''),
                'descricao' => 'Campos do Censo faltando: ' . implode(', ', $faltando) . '.',
                'link' => '/admin/students/' . (int) $r['id'],
                'severidade' => count($faltando) >= 3 ? 'alta' : 'media',
            ];
        }
        return $out;
    }

    /** @return list<array<string,mixed>> */
    private function pendenciasDiario(): array
    {
        if (!$this->tableExists('diario_aulas') || !$this->tableExists('grade_horaria')) {
            return [];
        }
        try {
            $service = new \App\Modulos\Diario\Services\ClassDiaryService();
            $indicadores = $service->indicadores(date('Y-m-01'), date('Y-m-d'));
        } catch (Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($indicadores as $i) {
            if (($i['situacao'] ?? '') === 'em_dia' || (int) ($i['pendentes_vencidas'] ?? 0) <= 0) {
                continue;
            }
            $out[] = [
                'area' => 'diario',
                'area_label' => self::AREAS['diario'],
                'titulo' => (string) $i['professor_nome'] . ' — ' . $i['turma_nome'] . ' / ' . $i['materia_nome'],
                'descricao' => (int) $i['pendentes_vencidas'] . ' aula(s) prevista(s) sem registro no diário.',
                'link' => '/admin/diario/indicadores',
                'severidade' => ($i['situacao'] ?? '') === 'atraso' ? 'alta' : 'media',
            ];
        }
        return $out;
    }

    /**
     * Item 7 (decisão 11, correção 2 do parecer): aluno que chegou no meio do ano sem a origem
     * completa. Fica aberta enquanto houver matéria de período de antes da entrada sem faltas e
     * aulas da origem, salvo se a escola validou que não há dado ou escolheu a grade desta escola.
     * Vale para todo ano letivo ainda não homologado na turma.
     *
     * @return list<array<string,mixed>>
     */
    public function pendenciasFaltasDeOrigem(?int $ano = null, ?\App\Modulos\Presenca\Services\FrequenciaDeOrigem $origem = null): array
    {
        if (!$this->tableExists('matricula')) {
            return [];
        }
        $origem = $origem ?? new \App\Modulos\Presenca\Services\FrequenciaDeOrigem($this->db);
        $out = [];
        foreach ($this->turmasNaoHomologadas($ano) as $turma) {
            $situacoes = $origem->situacaoDaTurma((int) $turma['id'], (int) $turma['ano_letivo']);
            $ids = array_keys(array_filter($situacoes, static fn ($s) => $s['modo'] === \App\Modulos\Presenca\Services\FrequenciaDeOrigem::ABERTA));
            if ($ids === []) {
                continue;
            }
            $nomes = [];
            foreach ($this->db->fetchAll(
                'SELECT id, nome FROM alunos WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')'
            ) ?: [] as $r) {
                $nomes[(int) $r['id']] = (string) $r['nome'];
            }
            foreach ($ids as $alunoId) {
                $s = $situacoes[$alunoId];
                $out[] = [
                    'area' => 'frequencia',
                    'area_label' => self::AREAS['frequencia'],
                    'titulo' => ($nomes[$alunoId] ?? ('Aluno #' . $alunoId)) . ' (' . $turma['nome'] . ' · ' . (int) $turma['ano_letivo'] . ')',
                    'descricao' => \App\Modulos\Presenca\Services\FrequenciaDeOrigem::textoDoProgresso((int) $s['informadas'], (int) $s['materias'])
                        . ' Chegou em ' . date('d/m/Y', strtotime((string) $s['entrada']))
                        . '; até resolver, essas matérias têm a frequência apurada a partir da entrada.',
                    'link' => '/admin/students/' . (int) $alunoId . '?tab=vida-escolar&ve_aba=trajetoria&ve_origem=meio',
                    'severidade' => 'media',
                ];
            }
        }

        return $out;
    }

    /**
     * Turmas cujo ano ainda não está homologado (o ano homologado só muda por retificação).
     *
     * @return list<array{id:int,nome:string,ano_letivo:int}>
     */
    private function turmasNaoHomologadas(?int $ano = null): array
    {
        try {
            $sql = 'SELECT id, nome, ano_letivo FROM turmas WHERE ano_letivo IS NOT NULL';
            $params = [];
            if ($ano !== null && $ano > 0) {
                $sql .= ' AND ano_letivo = :a';
                $params['a'] = $ano;
            }
            if ($this->db->tableExists('resultado_academico')) {
                $sql .= " AND id NOT IN (SELECT turma_id FROM resultado_academico WHERE periodo_tipo = 'ano' AND status = 'homologado')";
            }
            $rows = $this->db->fetchAll($sql . ' ORDER BY ano_letivo DESC, nome', $params) ?: [];
        } catch (Throwable $e) {
            return [];
        }

        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'nome' => (string) $r['nome'], 'ano_letivo' => (int) $r['ano_letivo']], $rows);
    }

    /** @return list<int> anos com alguma turma não homologada */
    private function anosNaoHomologados(): array
    {
        return array_values(array_unique(array_map(static fn ($t) => $t['ano_letivo'], $this->turmasNaoHomologadas())));
    }

    /**
     * Decisão 18: saída antiga sem motivo em lugar nenhum. A escola escolhe o motivo na lista de
     * chamada; o Censo (Situação do Aluno) não sai enquanto houver alguma.
     *
     * @return list<array<string,mixed>>
     */
    public function pendenciasSaidaSemMotivo(int $ano): array
    {
        $out = [];
        foreach ((new \App\Dominio\Pessoas\Services\SituacaoNaTurma($this->db))->saidasSemMotivo($ano) as $s) {
            $out[] = [
                'area' => 'censo',
                'area_label' => self::AREAS['censo'],
                'titulo' => $s['aluno_nome'] . ' (' . $s['turma_nome'] . ')',
                'descricao' => 'Saída' . ($s['data_saida'] ? ' em ' . date('d/m/Y', strtotime($s['data_saida'])) : '')
                    . ' sem motivo informado. Escolha o motivo na lista de chamada; sem ele, a saída não vai ao Censo.',
                'link' => '/admin/turmas/' . $s['turma_id'] . '/lista-chamada',
                'severidade' => 'alta',
            ];
        }

        return $out;
    }

    /** @return list<array<string,mixed>> */
    private function pendenciasFrequencia(): array
    {
        if (!$this->tableExists('diario_frequencias') || !$this->tableExists('diario_aulas')) {
            return [];
        }
        // Item 6: a mesma frequência oficial do fechamento (lançamento do período ou diário).
        $freq = new \App\Modulos\Presenca\Services\FrequenciaOficialService($this->db);
        $turmas = $this->db->fetchAll("SELECT id, nome FROM turmas ORDER BY nome") ?: [];
        $inicio = date('Y-01-01');
        $fim = date('Y-m-d');
        $out = [];
        foreach ($turmas as $turma) {
            $abaixo = $freq->abaixoDoMinimo((int) $turma['id'], $inicio, $fim);
            foreach ($abaixo as $aluno) {
                $out[] = [
                    'area' => 'frequencia',
                    'area_label' => self::AREAS['frequencia'],
                    'titulo' => (string) $aluno['nome'] . ' (' . $turma['nome'] . ')',
                    'descricao' => 'Frequência de ' . number_format((float) $aluno['percentual'], 1, ',', '') . '% — abaixo do mínimo legal de 75%.',
                    'link' => '/admin/students/' . (int) $aluno['aluno_id'],
                    'severidade' => 'alta',
                ];
            }
        }
        return $out;
    }

    private function tableExists(string $tabela): bool
    {
        static $cache = [];
        if (array_key_exists($tabela, $cache)) {
            return $cache[$tabela];
        }
        try {
            $row = $this->db->fetch(
                "SELECT 1 AS ok FROM information_schema.tables
                 WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1",
                [$tabela]
            );
            $cache[$tabela] = !empty($row['ok']);
        } catch (Throwable $e) {
            $cache[$tabela] = false;
        }
        return $cache[$tabela];
    }

    /** @return array<string,bool> */
    private function colunas(string $tabela): array
    {
        $cols = [];
        try {
            $rows = $this->db->fetchAll(
                "SELECT COLUMN_NAME FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = ?",
                [$tabela]
            ) ?: [];
            foreach ($rows as $r) {
                $cols[(string) $r['COLUMN_NAME']] = true;
            }
        } catch (Throwable $e) {
            $cols = [];
        }
        return $cols;
    }
}

if (!class_exists('PendencyService', false) && class_exists(__NAMESPACE__ . '\\PendencyService', false)) {
    class_alias(__NAMESPACE__ . '\\PendencyService', 'PendencyService');
}
