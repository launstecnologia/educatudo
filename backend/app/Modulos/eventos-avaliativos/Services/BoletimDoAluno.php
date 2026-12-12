<?php

namespace App\Modulos\EventosAvaliativos\Services;

use App\Core\Database;

/**
 * Decisão 33 (Item 2, volta 6): o boletim de um aluno é sempre o ligado à turma e ao ano dele,
 * pelo vínculo do Boletim (Acadêmico → Boletim: ano, turmas e séries). Nunca pelo nome, nunca por um
 * id fixo num modelo de documento, nunca "o primeiro", "o de menor/maior id" ou "o mais recente".
 *
 * Regra (para qualquer ano, organização de período e escola):
 * - candidatos: os boletins ativos do ano, da finalidade pedida;
 * - um boletim com turmas só vale para elas; com séries, só para elas; sem nenhum, vale para todas;
 * - vence o vínculo mais específico: a turma, depois a série, depois "todas";
 * - dois boletins no mesmo nível para a mesma turma: ambiguidade. Nenhum é escolhido e a tela do
 *   Boletim avisa (ambiguidadesDoAno).
 * - a regra de impressão (o quadro montado) de um boletim é a que aponta para ele
 *   (extras_json.layout_boletim_id). Duas: ambiguidade, também avisada.
 */
class BoletimDoAluno
{
    public const NIVEL_TURMA = 3;
    public const NIVEL_SERIE = 2;
    public const NIVEL_TODAS = 1;

    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    /**
     * @param array<string,mixed> $boletim linha de boletim_layouts (turmas_ids, series_ids)
     */
    public static function nivelDoVinculo(array $boletim, int $turmaId, int $serieId): int
    {
        $turmas = self::ids($boletim['turmas_ids'] ?? null);
        $series = self::ids($boletim['series_ids'] ?? null);
        if ($turmas !== []) {
            return $turmaId > 0 && in_array($turmaId, $turmas, true) ? self::NIVEL_TURMA : 0;
        }
        if ($series !== []) {
            return $serieId > 0 && in_array($serieId, $series, true) ? self::NIVEL_SERIE : 0;
        }

        return self::NIVEL_TODAS;
    }

    /**
     * A escolha, sem banco.
     *
     * @param list<array<string,mixed>> $boletinsDoAno
     * @return array{boletim:?array<string,mixed>,ambiguos:list<int>}
     */
    public static function escolher(array $boletinsDoAno, int $turmaId, int $serieId): array
    {
        $melhor = 0;
        $porNivel = [];
        foreach ($boletinsDoAno as $b) {
            if (!is_array($b)) {
                continue;
            }
            $nivel = self::nivelDoVinculo($b, $turmaId, $serieId);
            if ($nivel <= 0) {
                continue;
            }
            $porNivel[$nivel][] = $b;
            $melhor = max($melhor, $nivel);
        }
        if ($melhor === 0) {
            return ['boletim' => null, 'ambiguos' => []];
        }
        $empatados = $porNivel[$melhor];
        if (count($empatados) > 1) {
            return ['boletim' => null, 'ambiguos' => array_map(static fn ($b) => (int) ($b['id'] ?? 0), $empatados)];
        }

        return ['boletim' => $empatados[0], 'ambiguos' => []];
    }

    /**
     * As turmas do ano com mais de um boletim no mesmo nível (o aviso da tela do Boletim).
     *
     * @param list<array<string,mixed>> $boletinsDoAno
     * @param list<array<string,mixed>> $turmasDoAno id, nome, serie_id
     * @return list<array{turma_id:int,turma:string,boletins:list<int>}>
     */
    public static function ambiguidades(array $boletinsDoAno, array $turmasDoAno): array
    {
        $out = [];
        foreach ($turmasDoAno as $t) {
            $escolha = self::escolher($boletinsDoAno, (int) ($t['id'] ?? 0), (int) ($t['serie_id'] ?? 0));
            if ($escolha['ambiguos'] !== []) {
                $out[] = ['turma_id' => (int) $t['id'], 'turma' => (string) ($t['nome'] ?? ''), 'boletins' => $escolha['ambiguos']];
            }
        }

        return $out;
    }

    /**
     * A regra de impressão de um boletim: a única que aponta para ele. 0 sem nenhuma ou com duas.
     *
     * @param list<array<string,mixed>> $regras linhas de boletim_regras (id, extras_json)
     */
    public static function regraDeImpressaoDe(int $boletimId, array $regras): int
    {
        $achadas = [];
        foreach ($regras as $r) {
            $extras = is_array($r['extras_json'] ?? null) ? $r['extras_json'] : json_decode((string) ($r['extras_json'] ?? ''), true);
            if (is_array($extras) && (int) ($extras['layout_boletim_id'] ?? 0) === $boletimId && $boletimId > 0) {
                $achadas[] = (int) ($r['id'] ?? 0);
            }
        }

        return count($achadas) === 1 ? $achadas[0] : 0;
    }

    /**
     * O boletim do aluno (linha de boletim_layouts) para a turma e o ano. null sem vínculo ou
     * com ambiguidade.
     *
     * @return array<string,mixed>|null
     */
    public function daTurma(int $ano, int $turmaId, int $serieId = 0, string $finalidade = 'oficial'): ?array
    {
        if ($ano <= 0 || $turmaId <= 0) {
            return null;
        }
        if ($serieId <= 0) {
            $serieId = $this->serieDaTurma($turmaId);
        }

        return self::escolher($this->boletinsDoAno($ano, $finalidade), $turmaId, $serieId)['boletim'];
    }

    /** O id do boletim do aluno (0 sem vínculo ou com ambiguidade). */
    public function idDaTurma(int $ano, int $turmaId, int $serieId = 0, string $finalidade = 'oficial'): int
    {
        return (int) ($this->daTurma($ano, $turmaId, $serieId, $finalidade)['id'] ?? 0);
    }

    /** A regra de impressão (o quadro montado) do boletim do aluno. 0 sem ela. */
    public function regraDeImpressaoDaTurma(int $ano, int $turmaId, int $serieId = 0, string $finalidade = 'oficial'): int
    {
        $id = $this->idDaTurma($ano, $turmaId, $serieId, $finalidade);
        if ($id <= 0) {
            return 0;
        }
        try {
            $regras = $this->db->fetchAll(
                "SELECT id, extras_json FROM boletim_regras
                 WHERE ativo = 1 AND exibir_em = 'boletim' AND extras_json LIKE :lk",
                ['lk' => '%layout_boletim_id%']
            ) ?: [];
        } catch (\Throwable $e) {
            return 0;
        }

        return self::regraDeImpressaoDe($id, $regras);
    }

    /**
     * Aviso da tela do Boletim: as turmas de cada ano com mais de um boletim no mesmo nível.
     *
     * @return list<array{ano:int,turma_id:int,turma:string,boletins:list<int>}>
     */
    public function ambiguidadesDaEscola(string $finalidade = 'oficial'): array
    {
        try {
            $anos = $this->db->fetchAll(
                'SELECT DISTINCT ano_letivo FROM boletim_layouts WHERE ativo = 1 AND finalidade = :f',
                ['f' => $finalidade]
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($anos as $row) {
            $ano = (int) ($row['ano_letivo'] ?? 0);
            if ($ano <= 0) {
                continue;
            }
            $turmas = $this->db->fetchAll('SELECT id, nome, serie_id FROM turmas WHERE ano_letivo = :a', ['a' => $ano]) ?: [];
            foreach (self::ambiguidades($this->boletinsDoAno($ano, $finalidade), $turmas) as $a) {
                $out[] = ['ano' => $ano] + $a;
            }
        }

        return $out;
    }

    /** @return list<array<string,mixed>> */
    private function boletinsDoAno(int $ano, string $finalidade): array
    {
        try {
            return $this->db->fetchAll(
                'SELECT * FROM boletim_layouts WHERE ano_letivo = :ano AND ativo = 1 AND finalidade = :f',
                ['ano' => $ano, 'f' => $finalidade]
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function serieDaTurma(int $turmaId): int
    {
        try {
            $row = $this->db->fetch('SELECT serie_id FROM turmas WHERE id = :id', ['id' => $turmaId]);
        } catch (\Throwable $e) {
            return 0;
        }

        return (int) ($row['serie_id'] ?? 0);
    }

    /** @return list<int> */
    private static function ids(mixed $valor): array
    {
        $lista = is_array($valor) ? $valor : json_decode((string) $valor, true);
        if (!is_array($lista)) {
            return [];
        }

        return array_values(array_filter(array_map('intval', $lista), static fn (int $i) => $i > 0));
    }
}
