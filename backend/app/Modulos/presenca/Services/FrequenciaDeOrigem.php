<?php

namespace App\Modulos\Presenca\Services;

use App\Core\Database;
use App\Core\PeriodoLetivo;

/**
 * Item 7, decisões 11 e 15: frequência de quem chegou no meio do ano.
 *
 * - As aulas daqui de antes da entrada não contam como presença. Enquanto a escola não resolve a
 *   pendência "faltas da escola de origem não informadas", ficam fora da conta, e a frequência
 *   mostra "apurada a partir de dd/mm".
 * - Com a origem informada (faltas e aulas por período), a frequência soma as duas escolas.
 *   Período com a coluna "aulas da origem" vazia fica fora da conta.
 * - "Validar que não há dado": os períodos de antes continuam fora, e a pendência fecha.
 * - "Usar a grade desta escola" (escolha registrada): as aulas de antes da entrada são as da grade
 *   daqui, com as faltas da origem informadas (ou 0).
 * - A escola pode trocar o padrão para "contar como presença" (grade daqui, 0 falta).
 */
class FrequenciaDeOrigem
{
    public const ABERTA = 'aberta';
    public const INFORMADO = 'informado';
    public const SEM_DADO = 'sem_dado';
    public const GRADE = 'grade_desta_escola';

    public const MODOS_DA_ESCOLA = [self::INFORMADO, self::SEM_DADO, self::GRADE];

    private ?Database $db;
    /** @var callable|null fn(int $alunoId, int $ano): array<int,array<int,array{faltas:?float,aulas:?int}>> */
    private $leitorDaOrigem;

    public function __construct(?Database $db = null, ?callable $leitorDaOrigem = null)
    {
        $this->db = $db;
        $this->leitorDaOrigem = $leitorDaOrigem;
    }

    private function db(): Database
    {
        return $this->db ??= Database::getInstance();
    }

    /**
     * A conta de antes da entrada (função pura).
     *
     * @param array<int,array<int,array{faltas?:float|int|null,aulas?:int|null}>> $origem matéria → período → dados
     * @param array<int,array{inicio:string,fim:string}> $periodos número → datas do período no ano
     * @param callable $aulasDaqui fn(string $inicio, string $fim): array<int,int> matéria → aulas previstas aqui
     * @return array{componentes:array<int,array{aulas:int|float,faltas:int|float}>,apurada_a_partir:?string}
     */
    public static function apurar(
        string $entrada,
        string $modo,
        bool $escolaContaPresenca,
        array $origem,
        array $periodos,
        string $inicio,
        string $fim,
        callable $aulasDaqui
    ): array {
        $out = ['componentes' => [], 'apurada_a_partir' => null];
        $entrada = substr($entrada, 0, 10);
        if ($entrada === '' || $inicio >= $entrada) {
            return $out;
        }
        $vespera = date('Y-m-d', strtotime($entrada . ' -1 day'));
        $usarGrade = $modo === self::GRADE || ($escolaContaPresenca && $modo !== self::INFORMADO);
        $ficouFora = false;
        ksort($periodos);
        foreach ($periodos as $numero => $p) {
            $pIni = max((string) $p['inicio'], $inicio);
            $pFim = min((string) $p['fim'], $fim, $vespera);
            if ($pIni > $pFim) {
                continue;
            }
            if ($usarGrade) {
                foreach ($aulasDaqui($pIni, $pFim) as $mid => $aulas) {
                    if ((int) $aulas <= 0) {
                        continue;
                    }
                    $faltas = (float) ($origem[(int) $mid][(int) $numero]['faltas'] ?? 0);
                    $out['componentes'][(int) $mid]['aulas'] = ($out['componentes'][(int) $mid]['aulas'] ?? 0) + (int) $aulas;
                    $out['componentes'][(int) $mid]['faltas'] = ($out['componentes'][(int) $mid]['faltas'] ?? 0) + min($faltas, (float) $aulas);
                }
                continue;
            }
            if ($modo !== self::INFORMADO) {
                $ficouFora = true;
                continue;
            }
            $algum = false;
            foreach ($origem as $mid => $porPeriodo) {
                $d = $porPeriodo[(int) $numero] ?? null;
                $aulas = is_array($d) && isset($d['aulas']) && $d['aulas'] !== null && $d['aulas'] !== '' ? (int) $d['aulas'] : 0;
                if ($aulas <= 0) {
                    continue;
                }
                $algum = true;
                $faltas = (float) ($d['faltas'] ?? 0);
                $out['componentes'][(int) $mid]['aulas'] = ($out['componentes'][(int) $mid]['aulas'] ?? 0) + $aulas;
                $out['componentes'][(int) $mid]['faltas'] = ($out['componentes'][(int) $mid]['faltas'] ?? 0) + min($faltas, (float) $aulas);
            }
            if (!$algum) {
                // Aulas da origem vazias: o período fica fora da conta (decisão 15).
                $ficouFora = true;
            }
        }
        if ($ficouFora) {
            $out['apurada_a_partir'] = $entrada;
        }

        return $out;
    }

    /** "apurada a partir de 15/08 (entrada)" */
    public static function aviso(?string $data): string
    {
        if ($data === null || strlen($data) < 10) {
            return '';
        }

        return 'apurada a partir de ' . substr($data, 8, 2) . '/' . substr($data, 5, 2) . ' (entrada)';
    }

    /**
     * Situação da pendência (decisão 11): a escolha registrada pela escola; sem ela, "informado"
     * se a origem já tem faltas lançadas; senão, aberta.
     *
     * @param array<int,array<int,array{faltas?:mixed,aulas?:mixed}>> $origem
     */
    public static function modo(?string $registrado, array $origem): string
    {
        if ($registrado !== null && in_array($registrado, self::MODOS_DA_ESCOLA, true)) {
            return $registrado;
        }
        foreach ($origem as $porPeriodo) {
            foreach ($porPeriodo as $d) {
                if (is_array($d) && (($d['faltas'] ?? null) !== null || ($d['aulas'] ?? null) !== null)) {
                    return self::INFORMADO;
                }
            }
        }

        return self::ABERTA;
    }

    // ── Banco ───────────────────────────────────────────────────────────────

    /**
     * Quem chegou à turma depois do início do ano letivo, vindo de fora da escola (o remanejado
     * tem a turma anterior aqui mesmo e não abre pendência).
     *
     * @return array<int,string> aluno → data de entrada
     */
    public function chegadas(int $turmaId, int $ano): array
    {
        if ($turmaId <= 0 || $ano <= 0) {
            return [];
        }
        try {
            if (!$this->db()->tableExists('matricula')) {
                return [];
            }
            $inicioAno = $this->inicioDoAno($ano);
            if ($inicioAno === null) {
                return [];
            }
            $rows = $this->db()->fetchAll(
                'SELECT m.aluno_id, m.data_entrada, m.ano_letivo_id FROM matricula m
                 WHERE m.turma_id = :t AND m.data_entrada > :ini',
                ['t' => $turmaId, 'ini' => $inicioAno]
            ) ?: [];
            $out = [];
            foreach ($rows as $r) {
                $outra = $this->db()->fetch(
                    'SELECT 1 AS x FROM matricula WHERE aluno_id = :a AND ano_letivo_id = :y AND turma_id <> :t AND data_entrada < :e LIMIT 1',
                    ['a' => (int) $r['aluno_id'], 'y' => (int) $r['ano_letivo_id'], 't' => $turmaId, 'e' => (string) $r['data_entrada']]
                );
                if (!$outra) {
                    $out[(int) $r['aluno_id']] = substr((string) $r['data_entrada'], 0, 10);
                }
            }

            return $out;
        } catch (\Throwable $e) {
            error_log('[frequencia-origem] chegadas: ' . $e->getMessage());
            return [];
        }
    }

    public function inicioDoAno(int $ano): ?string
    {
        try {
            $row = $this->db()->fetch('SELECT data_inicio FROM ano_letivo WHERE ano = :a ORDER BY id DESC LIMIT 1', ['a' => $ano]);
            $ini = is_array($row) ? trim((string) ($row['data_inicio'] ?? '')) : '';
            if ($ini !== '') {
                return substr($ini, 0, 10);
            }

            return (string) PeriodoLetivo::intervalo($ano, 1)['inicio'];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** @return array<int,array{inicio:string,fim:string}> */
    public function periodosDoAno(int $ano): array
    {
        $out = [];
        try {
            $tipo = PeriodoLetivo::doAno($ano)['tipo'] ?? null;
            $qtd = PeriodoLetivo::quantidade(PeriodoLetivo::normalizarTipo(is_string($tipo) ? $tipo : null));
            for ($n = 1; $n <= $qtd; $n++) {
                $p = PeriodoLetivo::intervalo($ano, $n);
                $out[$n] = ['inicio' => (string) $p['inicio'], 'fim' => (string) $p['fim']];
            }
        } catch (\Throwable $e) {
            error_log('[frequencia-origem] períodos: ' . $e->getMessage());
        }

        return $out;
    }

    public function registrado(int $alunoId, int $turmaId, int $ano): ?string
    {
        try {
            if (!$this->db()->tableExists('frequencia_origem_resolucao')) {
                return null;
            }
            $row = $this->db()->fetch(
                'SELECT modo FROM frequencia_origem_resolucao WHERE aluno_id = :a AND turma_id = :t AND ano_letivo = :y',
                ['a' => $alunoId, 't' => $turmaId, 'y' => $ano]
            );

            return is_array($row) ? (string) $row['modo'] : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** A escola resolve a pendência (decisão 11): sem dado, grade desta escola ou origem informada. */
    public function registrar(int $alunoId, int $turmaId, int $ano, string $modo, ?int $usuarioId): void
    {
        if (!in_array($modo, self::MODOS_DA_ESCOLA, true)) {
            throw new \InvalidArgumentException('Escolha inválida para as faltas da escola de origem.');
        }
        $this->db()->query(
            'DELETE FROM frequencia_origem_resolucao WHERE aluno_id = :a AND turma_id = :t AND ano_letivo = :y',
            ['a' => $alunoId, 't' => $turmaId, 'y' => $ano]
        );
        $this->db()->query(
            'INSERT INTO frequencia_origem_resolucao (aluno_id, turma_id, ano_letivo, modo, usuario_id) VALUES (:a, :t, :y, :m, :u)',
            ['a' => $alunoId, 't' => $turmaId, 'y' => $ano, 'm' => $modo, 'u' => $usuarioId]
        );
    }

    /** @return array<int,array<int,array{faltas:?float,aulas:?int}>> */
    public function dadosDaOrigem(int $alunoId, int $ano): array
    {
        try {
            if ($this->leitorDaOrigem !== null) {
                return ($this->leitorDaOrigem)($alunoId, $ano);
            }

            return (new \App\Modulos\VidaEscolar\Services\VidaEscolarService())->faltasExternasPorMateria($alunoId, $ano);
        } catch (\Throwable $e) {
            error_log('[frequencia-origem] origem: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Situação de quem chegou: para a pendência e para a tela do aluno.
     *
     * @return array<int,array{entrada:string,modo:string}>
     */
    public function situacaoDaTurma(int $turmaId, int $ano): array
    {
        $out = [];
        foreach ($this->chegadas($turmaId, $ano) as $alunoId => $entrada) {
            $out[$alunoId] = [
                'entrada' => $entrada,
                'modo' => self::modo($this->registrado($alunoId, $turmaId, $ano), $this->dadosDaOrigem($alunoId, $ano)),
            ];
        }

        return $out;
    }

    /**
     * Soma a parte de antes da entrada à frequência oficial (diário e lançamento já contados).
     *
     * @param array<int,array<int,array{aulas:int|float,faltas:int|float,origem:string}>> $oficial
     * @param callable $aulasDaqui fn(string $inicio, string $fim): array<int,int>
     * @return array{0:array<int,array<int,array<string,mixed>>>,1:array<int,string>} [oficial, aluno → apurada a partir de]
     */
    public function aplicar(int $turmaId, string $inicio, string $fim, array $oficial, callable $aulasDaqui, bool $escolaContaPresenca): array
    {
        $ano = (int) substr($inicio, 0, 4);
        $chegadas = $this->chegadas($turmaId, $ano);
        if ($chegadas === []) {
            return [$oficial, []];
        }
        $periodos = $this->periodosDoAno($ano);
        $avisos = [];
        foreach ($chegadas as $alunoId => $entrada) {
            $origem = $this->dadosDaOrigem($alunoId, $ano);
            $modo = self::modo($this->registrado($alunoId, $turmaId, $ano), $origem);
            $r = self::apurar($entrada, $modo, $escolaContaPresenca, $origem, $periodos, $inicio, $fim, $aulasDaqui);
            foreach ($r['componentes'] as $mid => $c) {
                $atual = $oficial[$alunoId][$mid] ?? ['aulas' => 0, 'faltas' => 0, 'origem' => FrequenciaOficialService::ORIGEM_DIARIO];
                $atual['aulas'] += $c['aulas'];
                $atual['faltas'] += $c['faltas'];
                $atual['escola_origem'] = true;
                $oficial[$alunoId][$mid] = $atual;
            }
            if ($r['apurada_a_partir'] !== null && isset($oficial[$alunoId])) {
                $avisos[$alunoId] = $r['apurada_a_partir'];
            }
        }

        return [$oficial, $avisos];
    }
}
