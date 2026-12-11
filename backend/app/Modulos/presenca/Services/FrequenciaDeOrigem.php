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
     * A conta de antes da entrada, matéria por matéria (função pura).
     *
     * Para cada período de antes da entrada e cada matéria (as que têm aula prevista aqui nele, e
     * as que a origem informou):
     * - origem com aulas e faltas informadas: soma as aulas e as faltas da origem;
     * - senão, "usar a grade desta escola" (ou o padrão da escola "contar como presença"): as aulas
     *   daqui, com as faltas da origem (ou 0);
     * - senão, fica fora da conta. Se o período terminou antes da entrada, a matéria fica
     *   "faltando" (pendência e aviso "apurada a partir de"). O período em andamento na entrada
     *   só entra se a origem informar; sem isso, não abre pendência.
     *
     * @param array<int,array<int,array{faltas?:float|int|null,aulas?:int|null}>> $origem matéria → período → dados
     * @param array<int,array{inicio:string,fim:string}> $periodos número → datas do período no ano
     * @param callable $aulasDaqui fn(string $inicio, string $fim): array<int,int> matéria → aulas previstas aqui
     * @return array{componentes:array<int,array{aulas:int|float,faltas:int|float}>,apurada_a_partir:?string,materias:list<int>,faltando:list<int>}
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
        $out = ['componentes' => [], 'apurada_a_partir' => null, 'materias' => [], 'faltando' => []];
        $entrada = substr($entrada, 0, 10);
        if ($entrada === '' || $inicio >= $entrada) {
            return $out;
        }
        $vespera = date('Y-m-d', strtotime($entrada . ' -1 day'));
        $usarGrade = $modo === self::GRADE || ($escolaContaPresenca && $modo !== self::SEM_DADO);
        $materias = [];
        $faltando = [];
        ksort($periodos);
        foreach ($periodos as $numero => $p) {
            $pIni = max((string) $p['inicio'], $inicio);
            $pFim = min((string) $p['fim'], $fim, $vespera);
            if ($pIni > $pFim) {
                continue;
            }
            $exigido = (string) $p['fim'] < $entrada;
            $daqui = array_filter(array_map('intval', $aulasDaqui($pIni, $pFim)), static fn (int $n): bool => $n > 0);
            $mids = array_unique(array_merge(array_keys($daqui), array_map('intval', array_keys($origem))));
            foreach ($mids as $mid) {
                $mid = (int) $mid;
                if ($exigido && isset($daqui[$mid])) {
                    $materias[$mid] = true;
                }
                $d = $origem[$mid][(int) $numero] ?? null;
                if (self::informado($d)) {
                    $aulas = (int) $d['aulas'];
                    if ($aulas > 0) {
                        self::somar($out, $mid, $aulas, min((float) $d['faltas'], (float) $aulas));
                    }
                    continue;
                }
                if (!isset($daqui[$mid])) {
                    continue;
                }
                if ($usarGrade) {
                    $faltas = (float) (is_array($d) ? ($d['faltas'] ?? 0) : 0);
                    self::somar($out, $mid, $daqui[$mid], min($faltas, (float) $daqui[$mid]));
                    continue;
                }
                if ($exigido) {
                    $faltando[$mid] = true;
                }
            }
        }
        $out['materias'] = array_keys($materias);
        $out['faltando'] = array_keys($faltando);
        if ($faltando !== []) {
            $out['apurada_a_partir'] = $entrada;
        }

        return $out;
    }

    /** @param array<int,array{inicio:string,fim:string}> $periodos */
    private static function temPeriodoAntes(string $entrada, array $periodos): bool
    {
        foreach ($periodos as $p) {
            if ((string) $p['fim'] < substr($entrada, 0, 10)) {
                return true;
            }
        }

        return false;
    }

    /** Faltas e aulas da origem informadas no período (as duas; 0 vale). */
    public static function informado(mixed $d): bool
    {
        return is_array($d)
            && isset($d['aulas'], $d['faltas'])
            && $d['aulas'] !== '' && $d['faltas'] !== ''
            && is_numeric($d['aulas']) && is_numeric($d['faltas']);
    }

    /** @param array<string,mixed> $out */
    private static function somar(array &$out, int $mid, int|float $aulas, float $faltas): void
    {
        $out['componentes'][$mid]['aulas'] = ($out['componentes'][$mid]['aulas'] ?? 0) + $aulas;
        $out['componentes'][$mid]['faltas'] = ($out['componentes'][$mid]['faltas'] ?? 0) + $faltas;
    }

    /**
     * Texto da pendência e da aba Trajetória: "Faltas da origem informadas em 2 de 16 matérias.
     * Faltam 14."
     */
    public static function textoDoProgresso(int $informadas, int $total): string
    {
        if ($total <= 0) {
            return 'Faltas da escola de origem não informadas.';
        }
        $faltam = max(0, $total - $informadas);

        return 'Faltas da origem informadas em ' . $informadas . ' de ' . $total . ' ' . ($total === 1 ? 'matéria' : 'matérias') . '.'
            . ($faltam > 0 ? ' Faltam ' . $faltam . '.' : '');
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
     * Situação da pendência (decisões 11 e 15): a escolha registrada pela escola vale para o que
     * falta ("sem dado" ou "grade desta escola"); sem ela, fecha só com a origem completa.
     */
    public static function modo(?string $registrado, int $faltando): string
    {
        if ($registrado === self::SEM_DADO || $registrado === self::GRADE) {
            return $registrado;
        }

        return $faltando > 0 ? self::ABERTA : self::INFORMADO;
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
            // Chegada no meio do ano: entrada depois do início e até o fim do ano letivo da turma.
            // Matrícula com entrada depois do fim (rematrícula do ano seguinte) não é chegada.
            $fimAno = $this->fimDoAno($ano);
            $rows = $this->db()->fetchAll(
                'SELECT m.aluno_id, m.data_entrada, m.ano_letivo_id FROM matricula m
                 WHERE m.turma_id = :t AND m.data_entrada > :ini AND m.data_entrada <= :fim',
                ['t' => $turmaId, 'ini' => $inicioAno, 'fim' => $fimAno]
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

    /** Último dia do ano letivo (ano_letivo.data_fim; sem ele, o fim do último período). */
    public function fimDoAno(int $ano): string
    {
        try {
            $row = $this->db()->fetch('SELECT data_fim FROM ano_letivo WHERE ano = :a ORDER BY id DESC LIMIT 1', ['a' => $ano]);
            $fim = is_array($row) ? trim((string) ($row['data_fim'] ?? '')) : '';
            if ($fim !== '') {
                return substr($fim, 0, 10);
            }
            $periodos = $this->periodosDoAno($ano);
            if ($periodos !== []) {
                return (string) end($periodos)['fim'];
            }
        } catch (\Throwable $e) {
            error_log('[frequencia-origem] fim do ano: ' . $e->getMessage());
        }

        return $ano . '-12-31';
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

    /** Aulas previstas da grade desta turma num intervalo (os testes trocam). */
    protected function aulasDaqui(int $turmaId): callable
    {
        $fonte = new FaltasLancadasFonte($this->db);

        return static fn (string $i, string $f): array => $fonte->aulasPrevistas($turmaId, $i, $f);
    }

    /**
     * Situação de quem chegou, para a pendência e a tela do aluno: o que a escola registrou, quantas
     * matérias têm a origem completa e quais faltam (decisão 11, correção 2 do parecer).
     *
     * @return array<int,array{entrada:string,modo:string,materias:int,informadas:int,faltando:list<int>}>
     */
    public function situacaoDaTurma(int $turmaId, int $ano): array
    {
        $chegadas = $this->chegadas($turmaId, $ano);
        if ($chegadas === []) {
            return [];
        }
        $periodos = $this->periodosDoAno($ano);
        $aulasDaqui = $this->aulasDaqui($turmaId);
        $inicio = (string) (reset($periodos)['inicio'] ?? ($ano . '-01-01'));
        $fim = (string) (end($periodos)['fim'] ?? ($ano . '-12-31'));
        $out = [];
        foreach ($chegadas as $alunoId => $entrada) {
            // O progresso conta só o que a origem informou (sem grade nem padrão da escola).
            $dados = $this->dadosDaOrigem($alunoId, $ano);
            $r = self::apurar($entrada, self::ABERTA, false, $dados, $periodos, $inicio, $fim, $aulasDaqui);
            $total = count($r['materias']);
            $faltando = array_values(array_intersect($r['faltando'], $r['materias']));
            if ($total === 0 && $r['componentes'] === [] && self::temPeriodoAntes($entrada, $periodos)) {
                // Turma sem grade cadastrada: não dá para contar as matérias; fica aberta até a
                // origem informar algo ou a escola escolher.
                $faltando = [0];
            }
            $out[$alunoId] = [
                'entrada' => $entrada,
                'modo' => self::modo($this->registrado($alunoId, $turmaId, $ano), count($faltando)),
                'materias' => $total,
                'informadas' => max(0, $total - count($faltando)),
                'faltando' => $faltando,
            ];
        }

        return $out;
    }

    /**
     * Soma a parte de antes da entrada à frequência oficial (diário e lançamento já contados).
     * Cada matéria que ainda falta leva o aviso "apurada a partir de"; o ano leva o aviso enquanto
     * faltar alguma.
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
            $registrado = $this->registrado($alunoId, $turmaId, $ano);
            $r = self::apurar($entrada, $registrado ?? self::ABERTA, $escolaContaPresenca, $origem, $periodos, $inicio, $fim, $aulasDaqui);
            foreach ($r['componentes'] as $mid => $c) {
                $atual = $oficial[$alunoId][$mid] ?? ['aulas' => 0, 'faltas' => 0, 'origem' => FrequenciaOficialService::ORIGEM_DIARIO];
                $atual['aulas'] += $c['aulas'];
                $atual['faltas'] += $c['faltas'];
                $atual['escola_origem'] = true;
                $oficial[$alunoId][$mid] = $atual;
            }
            foreach ($r['faltando'] as $mid) {
                if (isset($oficial[$alunoId][$mid])) {
                    $oficial[$alunoId][$mid]['apurada_a_partir'] = $r['apurada_a_partir'];
                }
            }
            if ($r['apurada_a_partir'] !== null && isset($oficial[$alunoId])) {
                $avisos[$alunoId] = $r['apurada_a_partir'];
            }
        }

        return [$oficial, $avisos];
    }
}
