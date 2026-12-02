<?php

namespace App\Modulos\Jornadas\Services;

/**
 * Regra para a jornada aparecer para o aluno:
 * precisa ter ao menos um bloco ativo e, se o bloco for de exercícios,
 * ao menos um exercício publicado.
 */
class JornadaLiberacaoService
{
    /** @var object */
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Trecho SQL (sem AND) que a jornada do alias informado está liberada.
     */
    public static function sqlWhereLiberada(string $alias = 'j'): string
    {
        return "(
            EXISTS (
                SELECT 1
                FROM jornadas_modulos jm_lib
                WHERE jm_lib.jornada_id = {$alias}.id
                  AND (jm_lib.status = 'ativo' OR jm_lib.status IS NULL OR jm_lib.status = '')
            )
            AND NOT EXISTS (
                SELECT 1
                FROM jornadas_modulos jm_ex
                WHERE jm_ex.jornada_id = {$alias}.id
                  AND (jm_ex.status = 'ativo' OR jm_ex.status IS NULL OR jm_ex.status = '')
                  AND jm_ex.tipo_modulo IN ('exercicios', 'exercicio')
                  AND NOT EXISTS (
                      SELECT 1
                      FROM jornadas_modulos_exercicios me_lib
                      WHERE me_lib.modulo_id = jm_ex.id
                        AND me_lib.status = 'publicado'
                  )
            )
        )";
    }

    /**
     * @param list<int> $jornadaIds
     * @return array<int, list<string>>
     */
    public function pendenciasPorJornada(array $jornadaIds): array
    {
        $ids = [];
        foreach ($jornadaIds as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        $ids = array_values($ids);
        if ($ids === []) {
            return [];
        }

        $saida = [];
        foreach ($ids as $id) {
            $saida[$id] = ['A jornada precisa ter pelo menos um bloco.'];
        }

        $ph = [];
        $params = [];
        foreach ($ids as $i => $id) {
            $chave = 'jid_' . $i;
            $ph[] = ':' . $chave;
            $params[$chave] = $id;
        }
        $inSql = implode(', ', $ph);

        $modulos = $this->db->fetchAll(
            "SELECT id, jornada_id, titulo, tipo_modulo
             FROM jornadas_modulos
             WHERE jornada_id IN ({$inSql})
               AND (status = 'ativo' OR status IS NULL OR status = '')
             ORDER BY ordem ASC, id ASC",
            $params
        ) ?: [];

        $porJornada = [];
        $idsExercicio = [];
        foreach ($modulos as $modulo) {
            $jid = (int) ($modulo['jornada_id'] ?? 0);
            if ($jid <= 0 || !isset($saida[$jid])) {
                continue;
            }
            $porJornada[$jid][] = $modulo;
            $tipo = strtolower(trim((string) ($modulo['tipo_modulo'] ?? '')));
            if ($tipo === 'exercicios' || $tipo === 'exercicio') {
                $idsExercicio[] = (int) $modulo['id'];
            }
        }

        $publicados = [];
        if ($idsExercicio !== []) {
            $phEx = [];
            $paramsEx = [];
            foreach ($idsExercicio as $i => $moduloId) {
                $chave = 'mid_' . $i;
                $phEx[] = ':' . $chave;
                $paramsEx[$chave] = $moduloId;
            }
            $linhas = $this->db->fetchAll(
                "SELECT modulo_id, COUNT(*) AS total
                 FROM jornadas_modulos_exercicios
                 WHERE modulo_id IN (" . implode(', ', $phEx) . ")
                   AND status = 'publicado'
                 GROUP BY modulo_id",
                $paramsEx
            ) ?: [];
            foreach ($linhas as $linha) {
                $publicados[(int) $linha['modulo_id']] = (int) $linha['total'];
            }
        }

        foreach ($ids as $jid) {
            $blocos = $porJornada[$jid] ?? [];
            if ($blocos === []) {
                continue;
            }
            $mensagens = [];
            foreach ($blocos as $modulo) {
                $tipo = strtolower(trim((string) ($modulo['tipo_modulo'] ?? '')));
                if ($tipo !== 'exercicios' && $tipo !== 'exercicio') {
                    continue;
                }
                if (($publicados[(int) $modulo['id']] ?? 0) > 0) {
                    continue;
                }
                $titulo = trim((string) ($modulo['titulo'] ?? ''));
                if ($titulo === '') {
                    $titulo = 'Exercícios';
                }
                $mensagens[] = 'O bloco "' . $titulo . '" é de exercícios e precisa ter pelo menos um exercício publicado.';
            }
            $saida[$jid] = $mensagens;
        }

        return $saida;
    }

    /**
     * @return list<string>
     */
    public function pendencias(int $jornadaId): array
    {
        if ($jornadaId <= 0) {
            return ['A jornada precisa ter pelo menos um bloco.'];
        }
        $mapa = $this->pendenciasPorJornada([$jornadaId]);

        return $mapa[$jornadaId] ?? ['A jornada precisa ter pelo menos um bloco.'];
    }

    public function liberada(int $jornadaId): bool
    {
        return $this->pendencias($jornadaId) === [];
    }

    /**
     * @param list<string> $pendencias
     */
    public function mensagemBloqueio(array $pendencias): string
    {
        $texto = trim(implode(' ', $pendencias));
        if ($texto === '') {
            $texto = 'A jornada precisa ter pelo menos um bloco.';
        }

        return 'A jornada não pode ser liberada para o aluno. ' . $texto;
    }

    public function mensagemAluno(): string
    {
        return 'Esta jornada ainda não foi liberada. O professor precisa concluir os blocos antes de disponibilizá-la.';
    }

    /**
     * @param list<array<string, mixed>> $jornadas
     */
    public function anexarNasJornadas(array &$jornadas): void
    {
        $ids = [];
        foreach ($jornadas as $jornada) {
            $ids[] = (int) ($jornada['id'] ?? 0);
        }
        $mapa = $this->pendenciasPorJornada($ids);
        foreach ($jornadas as &$jornada) {
            $id = (int) ($jornada['id'] ?? 0);
            $jornada['pendencias_liberacao'] = $mapa[$id] ?? [];
        }
        unset($jornada);
    }
}
