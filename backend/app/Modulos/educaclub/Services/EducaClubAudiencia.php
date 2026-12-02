<?php

namespace App\Modulos\EducaClub\Services;

/**
 * Mesma regra de público do feed, reutilizada por álbum e story.
 */
class EducaClubAudiencia
{
    /**
     * @param list<array<string, mixed>> $alunos
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function sql(string $alias, string $tabela, string $fk, array $alunos, string $prefixo): array
    {
        $this->identificador($alias);
        $this->identificador($tabela);
        $this->identificador($fk);
        $this->identificador($prefixo);

        $turmas = [];
        $series = [];
        $cursos = [];
        $etapas = [];
        $ids = [];
        foreach ($alunos as $aluno) {
            $ids[] = (int) ($aluno['id'] ?? 0);
            if (!empty($aluno['turma_id'])) {
                $turmas[] = (int) $aluno['turma_id'];
            }
            if (!empty($aluno['serie_id'])) {
                $series[] = (int) $aluno['serie_id'];
            }
            if (!empty($aluno['curso_novo_id'])) {
                $cursos[] = (int) $aluno['curso_novo_id'];
            }
            if (!empty($aluno['curso_id'])) {
                $cursos[] = (int) $aluno['curso_id'];
            }
            $etapa = trim((string) ($aluno['tipo_ensino'] ?? ''));
            if ($etapa !== '') {
                $etapas[] = $etapa;
            }
        }

        $params = [];
        $partes = ["{$alias}.alcance = 'escola'"];
        foreach ([
            'turma' => $turmas,
            'serie' => $series,
            'curso' => $cursos,
            'aluno' => $ids,
        ] as $tipo => $lista) {
            $trecho = $this->referencia($alias, $tabela, $fk, $tipo, $lista, $prefixo . $tipo, $params);
            if ($trecho !== '') {
                $partes[] = $trecho;
            }
        }
        $etapas = array_values(array_unique(array_filter($etapas)));
        if ($etapas !== []) {
            $marcas = [];
            foreach ($etapas as $i => $etapa) {
                $nome = $prefixo . 'etapa' . $i;
                $marcas[] = ':' . $nome;
                $params[$nome] = $etapa;
            }
            $in = implode(', ', $marcas);
            $partes[] = "{$alias}.alcance = 'etapa' AND EXISTS (
                SELECT 1 FROM {$tabela} pp
                WHERE pp.{$fk} = {$alias}.id AND pp.tipo = 'etapa' AND pp.referencia_texto IN ({$in})
            )";
        }

        return ['(' . implode(' OR ', $partes) . ')', $params];
    }

    /**
     * @param list<int> $ids
     * @param array<string, mixed> $params
     */
    private function referencia(string $alias, string $tabela, string $fk, string $tipo, array $ids, string $prefixo, array &$params): string
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return '';
        }
        $marcas = [];
        foreach ($ids as $i => $id) {
            $nome = $prefixo . $i;
            $marcas[] = ':' . $nome;
            $params[$nome] = $id;
        }
        $in = implode(', ', $marcas);
        return "{$alias}.alcance = '{$tipo}' AND EXISTS (
            SELECT 1 FROM {$tabela} pp
            WHERE pp.{$fk} = {$alias}.id AND pp.tipo = '{$tipo}' AND pp.referencia_id IN ({$in})
        )";
    }

    private function identificador(string $nome): void
    {
        if (!preg_match('/^[a-z_]+$/', $nome)) {
            throw new \InvalidArgumentException('Identificador inválido.');
        }
    }
}
