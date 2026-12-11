<?php

namespace App\Modulos\Presenca\Services;

use App\Core\Database;
use App\Core\PeriodoLetivo;
use App\Modulos\Diario\Models\ClassDiary;

/**
 * Lançamentos consolidados de faltas (Eventos de Faltas) que cobrem períodos inteiros de uma
 * turma. É a fonte que a decisão D7 põe na frente do diário: se a turma tem lançamento do
 * período para o componente, ele vale; senão, a chamada do diário.
 *
 * Evento com origem "diario" é a cópia do diário feita pela consolidação da Presença e não
 * conta como lançamento (senão as faltas do diário seriam contadas duas vezes).
 */
class FaltasLancadasFonte
{
    private ?Database $db;
    private ?ClassDiary $diario;

    public function __construct(?Database $db = null, ?ClassDiary $diario = null)
    {
        $this->db = $db;
        $this->diario = $diario;
    }

    private function db(): Database
    {
        return $this->db ??= Database::getInstance();
    }

    /**
     * Períodos com lançamento que cabem inteiros em [inicio, fim].
     *
     * @return list<array{
     *   periodo:int, inicio:string, fim:string, evento_id:int,
     *   materias:list<int>, faltas:array<int,array<int,float>>, aulas:array<int,int>, alunos:array<int,string>
     * }>
     */
    public function periodos(int $turmaId, string $inicio, string $fim): array
    {
        if ($turmaId <= 0 || $inicio === '' || $fim === '' || !$this->tabelasProntas()) {
            return [];
        }
        $anos = array_values(array_unique([(int) substr($inicio, 0, 4), (int) substr($fim, 0, 4)]));
        $marcas = implode(',', array_fill(0, count($anos), '?'));
        $temOrigem = $this->temColuna('faltas_eventos', 'origem');
        $temMaterias = $this->temColuna('faltas_eventos', 'materias_json');
        $sql = 'SELECT id, bimestre, ano_letivo, turmas_json'
            . ($temMaterias ? ', materias_json' : ", '' AS materias_json")
            . ' FROM faltas_eventos WHERE ativo = 1 AND ano_letivo IN (' . $marcas . ')'
            . ($temOrigem ? " AND (origem IS NULL OR origem <> 'diario')" : '')
            . ' ORDER BY id DESC';
        $eventos = $this->db()->fetchAll($sql, $anos) ?: [];

        $out = [];
        foreach ($eventos as $ev) {
            if (!in_array($turmaId, self::ids((string) ($ev['turmas_json'] ?? '')), true)) {
                continue;
            }
            $numero = self::numeroDoPeriodo((string) ($ev['bimestre'] ?? ''));
            $ano = (int) ($ev['ano_letivo'] ?? 0);
            if ($numero < 1 || $ano <= 0) {
                continue;
            }
            $intervalo = PeriodoLetivo::intervalo($ano, $numero);
            if ($intervalo['inicio'] < $inicio || $intervalo['fim'] > $fim) {
                continue;
            }
            $chave = $ano . '-' . $numero;
            $eventoId = (int) $ev['id'];
            $faltas = $this->faltasDoEvento($eventoId);
            $materias = self::ids((string) ($ev['materias_json'] ?? ''));
            foreach ($faltas as $porMateria) {
                foreach (array_keys($porMateria) as $mid) {
                    $materias[] = (int) $mid;
                }
            }
            $materias = array_values(array_unique(array_filter($materias, static fn ($m) => $m > 0)));
            if ($materias === []) {
                continue;
            }
            if (isset($out[$chave])) {
                // Dois eventos do mesmo período: vale o mais recente para cada componente.
                $materias = array_values(array_diff($materias, $out[$chave]['materias']));
                if ($materias === []) {
                    continue;
                }
                foreach ($faltas as $alunoId => $porMateria) {
                    foreach ($porMateria as $mid => $qtd) {
                        if (in_array($mid, $materias, true)) {
                            $out[$chave]['faltas'][$alunoId][$mid] = $qtd;
                        }
                    }
                }
                $out[$chave]['materias'] = array_merge($out[$chave]['materias'], $materias);
                continue;
            }
            $out[$chave] = [
                'periodo' => $numero,
                'inicio' => $intervalo['inicio'],
                'fim' => $intervalo['fim'],
                'evento_id' => $eventoId,
                'materias' => $materias,
                'faltas' => $faltas,
                'aulas' => $this->aulasPrevistas($turmaId, $intervalo['inicio'], $intervalo['fim']),
                'alunos' => $this->alunosDaTurma($turmaId, $ano, $intervalo['inicio'], $intervalo['fim']),
            ];
        }

        return array_values($out);
    }

    /** "1", "1º Trimestre", "2º bimestre" → número do período. */
    public static function numeroDoPeriodo(string $rotulo): int
    {
        return preg_match('/([1-4])/', $rotulo, $m) === 1 ? (int) $m[1] : 0;
    }

    /** @return list<int> */
    private static function ids(string $json): array
    {
        $dec = json_decode($json, true);
        if (!is_array($dec)) {
            return [];
        }
        $out = [];
        foreach ($dec as $v) {
            $id = (int) (is_array($v) ? ($v['id'] ?? 0) : $v);
            if ($id > 0) {
                $out[] = $id;
            }
        }

        return $out;
    }

    /** @return array<int,array<int,float>> aluno → matéria → faltas (só lançamento por componente) */
    private function faltasDoEvento(int $eventoId): array
    {
        $rows = $this->db()->fetchAll(
            'SELECT aluno_id, materia_id, faltas FROM faltas_lancamentos WHERE evento_id = :e AND materia_id > 0',
            ['e' => $eventoId]
        ) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $aluno = (int) ($r['aluno_id'] ?? 0);
            $mid = (int) ($r['materia_id'] ?? 0);
            if ($aluno > 0 && $mid > 0) {
                $out[$aluno][$mid] = (float) ($r['faltas'] ?? 0);
            }
        }

        return $out;
    }

    /** @return array<int,int> matéria → aulas previstas pela grade no calendário */
    private function aulasPrevistas(int $turmaId, string $inicio, string $fim): array
    {
        try {
            return ($this->diario ??= new ClassDiary())->aulasPrevistas($turmaId, $inicio, $fim);
        } catch (\Throwable $e) {
            error_log('[frequencia] aulas previstas: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Alunos que o lançamento de faltas mostra para a turma no período (início ou fim).
     *
     * @return array<int,string>
     */
    private function alunosDaTurma(int $turmaId, int $ano, string $inicio, string $fim): array
    {
        $out = [];
        try {
            $absence = new \App\Modulos\VidaEscolar\Models\SchoolAbsence();
            foreach ([$inicio, $fim] as $data) {
                foreach ($absence->listAlunosByTurmas([$turmaId], $ano, $data) as $a) {
                    $out[(int) $a['id']] = (string) ($a['nome'] ?? '');
                }
            }
        } catch (\Throwable $e) {
            error_log('[frequencia] alunos da turma: ' . $e->getMessage());
        }

        return $out;
    }

    private function tabelasProntas(): bool
    {
        try {
            return $this->db()->tableExists('faltas_eventos') && $this->db()->tableExists('faltas_lancamentos');
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function temColuna(string $tabela, string $coluna): bool
    {
        try {
            return (bool) $this->db()->fetch("SHOW COLUMNS FROM {$tabela} LIKE '{$coluna}'");
        } catch (\Throwable $e) {
            return false;
        }
    }
}
