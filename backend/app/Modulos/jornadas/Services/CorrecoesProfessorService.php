<?php

namespace App\Modulos\Jornadas\Services;

use App\Core\Database;

/**
 * Contagens de correção de exercícios do professor (painel inicial do professor).
 *
 * Um exercício respondido pertence ao professor quando a jornada dele aparece por
 * um dos dois caminhos:
 *   - módulo:    jornadas → jornadas_modulos → jornadas_modulos_exercicios → progresso.exercicio_modulo_id
 *   - exercício: jornadas → jornadas_exercicios → progresso.exercicio_id
 * A mesma resposta é contada uma vez só, mesmo que apareça pelos dois caminhos (UNION).
 *
 * As consultas partem das jornadas do professor (índice idx_professor) e chegam ao
 * progresso pelos índices exercicio_modulo_id / exercicio_id. Antes partiam do
 * progresso com `JOIN jornadas ON (… OR …)` e `DATE(updated_at) = CURDATE()`, o que
 * obrigava a ler a tabela inteira de progresso (~800 mil linhas no Colag) a cada
 * abertura do painel.
 */
class CorrecoesProfessorService
{
    /** Resposta do aluno ainda sem nota do professor. */
    public const SQL_PENDENTE = "jpa.resposta IS NOT NULL AND jpa.resposta <> '' AND jpa.pontuacao IS NULL";

    /** @var Database */
    private $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    /**
     * Exercícios respondidos e ainda sem nota, nas jornadas do professor.
     */
    public function contarExerciciosParaCorrigir(int $professorId): int
    {
        if ($professorId < 1) {
            return 0;
        }
        return $this->contarRespostasDoProfessor($professorId, self::SQL_PENDENTE, []);
    }

    /**
     * Exercícios com nota cuja última alteração foi no dia informado (Y-m-d).
     */
    public function contarExerciciosCorrigidosNoDia(int $professorId, string $dia): int
    {
        if ($professorId < 1) {
            return 0;
        }
        [$inicio, $fim] = self::faixaDoDia($dia);
        return $this->contarRespostasDoProfessor(
            $professorId,
            'jpa.pontuacao IS NOT NULL AND jpa.updated_at >= ? AND jpa.updated_at < ?',
            [$inicio, $fim]
        );
    }

    /**
     * Início (inclusive) e fim (exclusivo) do dia, para filtrar a coluna sem função
     * em volta dela (assim o MySQL pode usar índice).
     *
     * @return array{0:string,1:string}
     */
    public static function faixaDoDia(string $dia): array
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $dia);
        if ($d === false) {
            throw new \InvalidArgumentException("Dia inválido: {$dia}");
        }
        return [$d->format('Y-m-d 00:00:00'), $d->modify('+1 day')->format('Y-m-d 00:00:00')];
    }

    /**
     * @param list<string> $paramsFiltro parâmetros posicionais do $filtroJpa
     */
    private function contarRespostasDoProfessor(int $professorId, string $filtroJpa, array $paramsFiltro): int
    {
        // Caminho módulo: a dica JOIN_ORDER (comentário; quem não é MySQL ignora) faz o
        // MySQL partir das jornadas do professor (idx_professor) em vez de varrer todo o
        // índice de jornadas_modulos_exercicios (Colag: 34 ms → 13–20 ms).
        // Caminho exercício: SEM dica de propósito; forçar a ordem ali troca o acesso por
        // índice (exercicio_id) por hash join com leitura da tabela inteira de progresso.
        $sql = "SELECT COUNT(*) AS total FROM (
                    SELECT /*+ JOIN_ORDER(j, jm, jme, jpa) */ jpa.id
                    FROM jornadas j
                    JOIN jornadas_modulos jm ON jm.jornada_id = j.id
                    JOIN jornadas_modulos_exercicios jme ON jme.modulo_id = jm.id
                    JOIN jornadas_progresso_alunos jpa ON jpa.exercicio_modulo_id = jme.id
                    WHERE j.professor_id = ? AND {$filtroJpa}
                    UNION
                    SELECT jpa.id
                    FROM jornadas j
                    JOIN jornadas_exercicios je ON je.jornada_id = j.id
                    JOIN jornadas_progresso_alunos jpa ON jpa.exercicio_id = je.id
                    WHERE j.professor_id = ? AND {$filtroJpa}
                ) respostas";
        $params = array_merge([$professorId], $paramsFiltro, [$professorId], $paramsFiltro);
        $row = $this->db->fetch($sql, $params);
        return (int) ($row['total'] ?? 0);
    }
}
