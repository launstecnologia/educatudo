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
        if ($turmaId < 1) {
            return [];
        }
        $rows = $this->db->fetchAll(
            "SELECT j.id, j.turma_id, j.estrutura
             FROM jornadas j
             WHERE " . self::SQL_ATIVA . "
             ORDER BY j.created_at DESC, j.id DESC"
        ) ?: [];

        $ids = [];
        foreach ($rows as $row) {
            if (JourneyBoletimLancamento::jornadaCobreTurma($row, $turmaId)) {
                $ids[] = (int) $row['id'];
            }
        }
        return $ids;
    }
}
