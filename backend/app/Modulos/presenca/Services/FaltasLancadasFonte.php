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
            . ($temOrigem ? ', origem' : ", 'manual' AS origem")
            . ' FROM faltas_eventos WHERE ativo = 1 AND ano_letivo IN (' . $marcas . ')'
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
            $alunos = $this->alunosDaTurma($turmaId, $ano, $intervalo['inicio'], $intervalo['fim']);
            // Só os alunos desta turma: um evento cobre várias turmas.
            $linhas = array_intersect_key($this->linhasDoEvento($eventoId), $alunos);
            [$materias, $faltas] = self::lancado(
                $linhas,
                (string) ($ev['origem'] ?? 'manual') === 'diario',
                self::ids((string) ($ev['materias_json'] ?? ''))
            );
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
                'alunos' => $alunos,
                'aulas_por_aluno' => $this->aulasNaVigencia($turmaId, $intervalo['inicio'], $intervalo['fim'], array_keys($alunos)),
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

    /**
     * O que o evento lança para a turma (D7).
     *
     * Evento de lançamento da escola: valem os componentes do evento e os que têm linha.
     * Evento consolidado do diário pela Presença (origem "diario"): a linha sem autor é a cópia
     * do diário e não é lançamento; o componente só conta como lançado quando alguém digitou
     * falta nele (linha com autor). Nos componentes lançados, valem todas as linhas do evento.
     *
     * @param array<int,array<int,array{faltas:float,mao:bool}>> $linhas aluno → matéria
     * @param list<int> $materiasDoEvento
     * @return array{0:list<int>,1:array<int,array<int,float>>}
     */
    public static function lancado(array $linhas, bool $origemDiario, array $materiasDoEvento): array
    {
        $materias = $origemDiario ? [] : $materiasDoEvento;
        foreach ($linhas as $porMateria) {
            foreach ($porMateria as $mid => $l) {
                if (!$origemDiario || !empty($l['mao'])) {
                    $materias[] = (int) $mid;
                }
            }
        }
        $materias = array_values(array_unique(array_filter(array_map('intval', $materias), static fn ($m) => $m > 0)));
        $cobertas = array_flip($materias);
        $faltas = [];
        foreach ($linhas as $alunoId => $porMateria) {
            foreach ($porMateria as $mid => $l) {
                if (isset($cobertas[(int) $mid])) {
                    $faltas[(int) $alunoId][(int) $mid] = (float) $l['faltas'];
                }
            }
        }

        return [$materias, $faltas];
    }

    /** @return array<int,array<int,array{faltas:float,mao:bool}>> aluno → matéria (só por componente) */
    private function linhasDoEvento(int $eventoId): array
    {
        $autor = $this->temColuna('faltas_lancamentos', 'created_by') ? 'created_by' : 'NULL';
        $rows = $this->db()->fetchAll(
            'SELECT aluno_id, materia_id, faltas, ' . $autor . ' AS autor FROM faltas_lancamentos WHERE evento_id = :e AND materia_id > 0',
            ['e' => $eventoId]
        ) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $aluno = (int) ($r['aluno_id'] ?? 0);
            $mid = (int) ($r['materia_id'] ?? 0);
            if ($aluno > 0 && $mid > 0) {
                $out[$aluno][$mid] = ['faltas' => (float) ($r['faltas'] ?? 0), 'mao' => ($r['autor'] ?? null) !== null];
            }
        }

        return $out;
    }

    /**
     * Item 7: o aluno que entrou ou saiu no meio do período só tem as aulas da sua vigência na
     * turma (entrada até a saída), como no diário. Fora da vigência, nenhuma aula.
     *
     * @param list<int> $alunos
     * @return array<int,array<int,int>> aluno → matéria → aulas (só de quem não cobre o período inteiro)
     */
    private function aulasNaVigencia(int $turmaId, string $inicio, string $fim, array $alunos): array
    {
        $out = [];
        $situacoes = (new \App\Dominio\Pessoas\Services\SituacaoNaTurma($this->db))->daTurma($turmaId);
        $cache = [];
        foreach ($alunos as $alunoId) {
            $s = $situacoes[(int) $alunoId] ?? null;
            if ($s === null) {
                continue;
            }
            $janela = self::janelaNaVigencia($inicio, $fim, $s['data_entrada'] ?? null, $s['saiu'] ? ($s['data_saida'] ?? null) : null);
            if ($janela === [$inicio, $fim]) {
                continue;
            }
            if ($janela === null) {
                $out[(int) $alunoId] = [];
                continue;
            }
            $k = $janela[0] . '|' . $janela[1];
            $out[(int) $alunoId] = $cache[$k] ??= $this->aulasPrevistas($turmaId, $janela[0], $janela[1]);
        }

        return $out;
    }

    /**
     * Parte do período dentro da vigência do aluno na turma (função pura). Null: nenhuma.
     *
     * @return array{0:string,1:string}|null
     */
    public static function janelaNaVigencia(string $inicio, string $fim, ?string $entrada, ?string $saida): ?array
    {
        $ini = $inicio;
        $f = $fim;
        if ($entrada !== null && trim($entrada) !== '' && substr($entrada, 0, 10) > $ini) {
            $ini = substr($entrada, 0, 10);
        }
        if ($saida !== null && trim($saida) !== '' && substr($saida, 0, 10) < $f) {
            $f = substr($saida, 0, 10);
        }

        return $ini <= $f ? [$ini, $f] : null;
    }

    /** @return array<int,int> matéria → aulas previstas pela grade no calendário */
    public function aulasPrevistas(int $turmaId, string $inicio, string $fim): array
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
            // Os mesmos alunos do fechamento da turma no ano (matrícula do ano e lista de chamada),
            // e não a turma atual do cadastro: num ano passado o aluno já está em outra turma.
            foreach ((new \App\Modulos\Fechamento\Models\ResultadoAcademico())->alunosDaTurma($turmaId, $ano) as $a) {
                $out[(int) $a['id']] = (string) ($a['nome'] ?? '');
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
