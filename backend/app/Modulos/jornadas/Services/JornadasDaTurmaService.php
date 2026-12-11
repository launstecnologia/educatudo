<?php

namespace App\Modulos\Jornadas\Services;

use App\Core\Database;
use App\Modulos\Boletins\Models\JourneyBoletimLancamento;

/**
 * Jornadas ativas de uma turma: turma principal (jornadas.turma_id) ou turma listada em
 * estrutura.turmas_selecionadas. A regra de "a jornada cobre a turma" é a de
 * JourneyBoletimLancamento::jornadaCobreTurma (fonte única; aqui só é chamada).
 *
 * Primeiro filtra a turma, depois o chamador aplica LIMIT e consultas pesadas só nos ids
 * desta turma. O padrão antigo (`turma_id = X OR estrutura != ''`) trazia as jornadas da
 * escola inteira, porque toda jornada tem estrutura preenchida.
 */
class JornadasDaTurmaService
{
    /** Mesmo filtro de status/ativo usado nas telas do aluno e do responsável. */
    public const SQL_ATIVA = "(j.status = 'ativa' OR j.status = 'em_andamento' OR j.status IS NULL OR j.status = '')
               AND (j.ativo = 1 OR j.ativo IS NULL)";

    /** @var Database */
    private $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    /**
     * Ids das jornadas ativas que cobrem a turma, da mais recente para a mais antiga.
     *
     * @return list<int>
     */
    public function idsAtivasDaTurma(int $turmaId): array
    {
        return $this->idsQueCobremTurma($turmaId, self::SQL_ATIVA);
    }

    /**
     * Ids das jornadas que passam em $sqlWhere (alias j) e cobrem a turma, da mais recente
     * para a mais antiga (created_at DESC, id DESC). Use ANTES de qualquer LIMIT: limitar
     * antes de filtrar a turma esconde jornadas da turma quando a escola tem muitas ativas.
     *
     * @param array<string,mixed> $params parâmetros de $sqlWhere
     * @return list<int>
     */
    public function idsQueCobremTurma(int $turmaId, string $sqlWhere, array $params = []): array
    {
        if ($turmaId < 1) {
            return [];
        }
        $rows = $this->db->fetchAll(
            "SELECT j.id, j.turma_id, j.estrutura
             FROM jornadas j
             WHERE {$sqlWhere}
             ORDER BY j.created_at DESC, j.id DESC",
            $params
        ) ?: [];

        $ids = [];
        foreach ($rows as $row) {
            if (JourneyBoletimLancamento::jornadaCobreTurma($row, $turmaId)) {
                $ids[] = (int) $row['id'];
            }
        }
        return $ids;
    }

    /**
     * "j.id IN (:jt0, :jt1, ...)" e os parâmetros. Lista vazia vira "1 = 0".
     *
     * @param list<int> $ids
     * @return array{0:string,1:array<string,int>}
     */
    public static function sqlIdIn(array $ids, string $prefixo = 'jt'): array
    {
        if ($ids === []) {
            return ['1 = 0', []];
        }
        $ph = [];
        $params = [];
        foreach (array_values($ids) as $i => $id) {
            $ph[] = ':' . $prefixo . $i;
            $params[$prefixo . $i] = (int) $id;
        }
        return ['j.id IN (' . implode(', ', $ph) . ')', $params];
    }
}
