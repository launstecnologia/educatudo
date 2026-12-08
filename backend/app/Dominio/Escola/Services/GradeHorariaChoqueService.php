<?php

namespace App\Dominio\Escola\Services;

use App\Core\Database;

/**
 * Choque de horário na grade: mesma turma ou mesmo professor, só entre
 * anos letivos iguais ou com datas que se sobrepõem de verdade.
 *
 * Usado por: aula manual (store/update), importação por imagem e por Excel.
 */
final class GradeHorariaChoqueService
{
    private $db;

    public function __construct($db = null)
    {
        $this->db = $db;
    }

    private function db()
    {
        return $this->db ?? Database::getInstance();
    }

    /**
     * store / update / salvarImportacaoIA — null se não há choque.
     */
    public function mensagemChoqueHorario(
        int $diaSemana,
        string $horarioDe,
        string $horarioAte,
        int $turmaId,
        int $professorId,
        int $ignorarGradeId = 0
    ): ?string {
        $horarioDe = self::normalizarHora($horarioDe);
        $horarioAte = self::normalizarHora($horarioAte);
        if ($diaSemana < 1 || $horarioDe === '' || $horarioAte === '' || $turmaId <= 0 || $professorId <= 0) {
            return null;
        }

        $turma = $this->carregarTurma($turmaId);
        if ($turma === null) {
            return null;
        }

        $existentes = $this->carregarAulasExistentes($diaSemana, $ignorarGradeId);
        $mapaAnos = $this->carregarMapaAnos();

        $candidata = [
            'dia_semana' => $diaSemana,
            'horario_de' => $horarioDe,
            'horario_ate' => $horarioAte,
            'turma_id' => $turmaId,
            'professor_id' => $professorId,
            'turma_nome' => (string) ($turma['nome'] ?? ''),
            'ano_letivo' => (int) ($turma['ano_letivo'] ?? 0),
            'ano_letivo_id' => (int) ($turma['ano_letivo_id'] ?? 0),
        ];

        foreach ($existentes as $existente) {
            if (!self::aulasConflitam($candidata, $existente, $mapaAnos)) {
                continue;
            }
            if ((int) ($existente['turma_id'] ?? 0) === $turmaId) {
                return 'Esta turma já tem aula neste horário.';
            }
            $anoExibicao = self::anoExibicaoTurma($existente, $mapaAnos);

            return self::formatarMensagemProfessor(
                (string) ($existente['professor_nome'] ?? 'Este professor'),
                (string) ($existente['turma_nome'] ?? 'outra turma'),
                $anoExibicao
            );
        }

        return null;
    }

    /**
     * Preview em lote (imagem + Excel). Marca pode_inserir / motivo.
     *
     * @param list<array<string,mixed>> $itens
     * @param list<array<string,mixed>>|null $existentes Fixture opcional (testes); null carrega do banco.
     * @param array<int,array<string,mixed>>|null $mapaAnos
     * @param array<int,array<string,mixed>>|null $mapaTurmas
     * @return list<array<string,mixed>>
     */
    public function marcarChoquesPreview(
        array $itens,
        ?array $existentes = null,
        ?array $mapaAnos = null,
        ?array $mapaTurmas = null
    ): array {
        if ($existentes === null) {
            $existentes = $this->carregarAulasExistentes(0, 0);
        }
        if ($mapaAnos === null) {
            $mapaAnos = $this->carregarMapaAnos();
        }
        if ($mapaTurmas === null) {
            $mapaTurmas = $this->carregarMapaTurmasDosItens($itens, $existentes);
        }

        $vistos = [];
        foreach ($itens as &$item) {
            if (empty($item['pode_inserir'])) {
                continue;
            }
            $turmaId = (int) ($item['turma_id'] ?? 0);
            $professorId = (int) ($item['professor_id'] ?? 0);
            if ($turmaId <= 0 || $professorId <= 0) {
                continue;
            }

            $metaTurma = $mapaTurmas[$turmaId] ?? [
                'nome' => (string) ($item['turma_nome'] ?? ''),
                'ano_letivo' => 0,
                'ano_letivo_id' => 0,
            ];
            $candidata = [
                'dia_semana' => (int) ($item['dia_semana'] ?? 0),
                'horario_de' => self::normalizarHora((string) ($item['horario_de'] ?? '')),
                'horario_ate' => self::normalizarHora((string) ($item['horario_ate'] ?? '')),
                'turma_id' => $turmaId,
                'professor_id' => $professorId,
                'turma_nome' => (string) ($metaTurma['nome'] ?? $item['turma_nome'] ?? ''),
                'ano_letivo' => (int) ($metaTurma['ano_letivo'] ?? 0),
                'ano_letivo_id' => (int) ($metaTurma['ano_letivo_id'] ?? 0),
                'professor_nome' => (string) ($item['professor_nome'] ?? ''),
            ];

            $choqueBd = null;
            foreach ($existentes as $existente) {
                if (!self::aulasConflitam($candidata, $existente, $mapaAnos)) {
                    continue;
                }
                $choqueBd = $existente;
                break;
            }

            $choqueLista = null;
            foreach ($vistos as $visto) {
                if (!self::aulasConflitam($candidata, $visto, $mapaAnos)) {
                    continue;
                }
                $choqueLista = $visto;
                break;
            }

            if ($choqueBd !== null) {
                $item['pode_inserir'] = false;
                if ((int) ($choqueBd['turma_id'] ?? 0) === $turmaId) {
                    $item['motivo'] = 'Esta turma já tem aula neste horário.';
                } else {
                    $item['motivo'] = self::formatarMensagemProfessor(
                        (string) ($item['professor_nome'] ?: ($choqueBd['professor_nome'] ?? 'Este professor')),
                        (string) ($choqueBd['turma_nome'] ?? 'outra turma'),
                        self::anoExibicaoTurma($choqueBd, $mapaAnos)
                    );
                }
            } elseif ($choqueLista !== null) {
                $item['pode_inserir'] = false;
                if ((int) ($choqueLista['turma_id'] ?? 0) === $turmaId) {
                    $item['motivo'] = 'Choque de horário nesta importação';
                } else {
                    $item['motivo'] = self::formatarMensagemProfessor(
                        (string) ($item['professor_nome'] ?: ($choqueLista['professor_nome'] ?? 'Este professor')),
                        (string) ($choqueLista['turma_nome'] ?? 'outra turma'),
                        self::anoExibicaoTurma($choqueLista, $mapaAnos)
                    ) . ' (nesta importação)';
                }
            }

            $vistos[] = $candidata;
        }
        unset($item);

        return $itens;
    }

    /**
     * @param array<string,mixed> $candidata
     * @param array<string,mixed> $existente
     * @param array<int,array<string,mixed>> $mapaAnos
     */
    public static function aulasConflitam(array $candidata, array $existente, array $mapaAnos = []): bool
    {
        if ((int) ($candidata['dia_semana'] ?? 0) !== (int) ($existente['dia_semana'] ?? 0)) {
            return false;
        }
        if (!self::intervalosHorarioSobrepostos(
            (string) ($candidata['horario_de'] ?? ''),
            (string) ($candidata['horario_ate'] ?? ''),
            (string) ($existente['horario_de'] ?? ''),
            (string) ($existente['horario_ate'] ?? '')
        )) {
            return false;
        }

        $mesmaTurma = (int) ($candidata['turma_id'] ?? 0) > 0
            && (int) ($candidata['turma_id'] ?? 0) === (int) ($existente['turma_id'] ?? 0);
        if ($mesmaTurma) {
            return true;
        }

        $mesmoProfessor = (int) ($candidata['professor_id'] ?? 0) > 0
            && (int) ($candidata['professor_id'] ?? 0) === (int) ($existente['professor_id'] ?? 0);
        if (!$mesmoProfessor) {
            return false;
        }

        return self::anosLetivosConflitam($candidata, $existente, $mapaAnos);
    }

    /**
     * Mesmo ano civil OU intervalos de data sobrepostos.
     *
     * @param array<string,mixed> $turmaA
     * @param array<string,mixed> $turmaB
     * @param array<int,array<string,mixed>> $mapaAnos
     */
    public static function anosLetivosConflitam(array $turmaA, array $turmaB, array $mapaAnos = []): bool
    {
        $anoA = (int) ($turmaA['ano_letivo'] ?? 0);
        $anoB = (int) ($turmaB['ano_letivo'] ?? 0);
        if ($anoA > 0 && $anoB > 0 && $anoA === $anoB) {
            return true;
        }

        $idA = (int) ($turmaA['ano_letivo_id'] ?? 0);
        $idB = (int) ($turmaB['ano_letivo_id'] ?? 0);
        $metaA = $idA > 0 ? ($mapaAnos[$idA] ?? null) : null;
        $metaB = $idB > 0 ? ($mapaAnos[$idB] ?? null) : null;

        $iniA = self::dataOuNull($metaA['data_inicio'] ?? null);
        $fimA = self::dataOuNull($metaA['data_fim'] ?? null);
        $iniB = self::dataOuNull($metaB['data_inicio'] ?? null);
        $fimB = self::dataOuNull($metaB['data_fim'] ?? null);

        if ($iniA && $fimA && $iniB && $fimB) {
            return $iniA <= $fimB && $fimA >= $iniB;
        }

        // Sem datas: só conflita se o ano civil for o mesmo (já tratado) ou ambos zerados.
        if ($anoA <= 0 || $anoB <= 0) {
            return true;
        }

        return false;
    }

    public static function intervalosHorarioSobrepostos(
        string $deA,
        string $ateA,
        string $deB,
        string $ateB
    ): bool {
        $deA = self::normalizarHora($deA);
        $ateA = self::normalizarHora($ateA);
        $deB = self::normalizarHora($deB);
        $ateB = self::normalizarHora($ateB);
        if ($deA === '' || $ateA === '' || $deB === '' || $ateB === '') {
            return false;
        }

        return $deA < $ateB && $ateA > $deB;
    }

    public static function formatarMensagemProfessor(
        string $professorNome,
        string $turmaNome,
        int|string $anoExibicao
    ): string {
        $professorNome = trim($professorNome) !== '' ? trim($professorNome) : 'Este professor';
        $turmaNome = trim($turmaNome) !== '' ? trim($turmaNome) : 'outra turma';
        $ano = trim((string) $anoExibicao);
        if ($ano !== '' && $ano !== '0') {
            return $professorNome . ' já tem aula neste horário em ' . $turmaNome . ' · ' . $ano . '.';
        }

        return $professorNome . ' já tem aula neste horário em ' . $turmaNome . '.';
    }

    public static function normalizarHora(string $valor): string
    {
        $valor = trim($valor);
        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $valor, $m)) {
            return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
        }
        if (preg_match('/(\d{1,2})\D+(\d{2})/', $valor, $m)) {
            return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
        }

        return '';
    }

    /**
     * @param array<string,mixed> $turma
     * @param array<int,array<string,mixed>> $mapaAnos
     */
    public static function anoExibicaoTurma(array $turma, array $mapaAnos = []): int|string
    {
        $id = (int) ($turma['ano_letivo_id'] ?? 0);
        if ($id > 0 && isset($mapaAnos[$id]['ano'])) {
            return (int) $mapaAnos[$id]['ano'];
        }
        $ano = (int) ($turma['ano_letivo'] ?? 0);

        return $ano > 0 ? $ano : '';
    }

    private static function dataOuNull($valor): ?string
    {
        $valor = trim((string) $valor);
        if ($valor === '' || !preg_match('/^\d{4}-\d{2}-\d{2}/', $valor)) {
            return null;
        }

        return substr($valor, 0, 10);
    }

    /**
     * @return array<string,mixed>|null
     */
    private function carregarTurma(int $turmaId): ?array
    {
        $row = $this->db()->fetch(
            'SELECT id, nome, ano_letivo, ano_letivo_id FROM turmas WHERE id = :id LIMIT 1',
            ['id' => $turmaId]
        );

        return is_array($row) ? $row : null;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function carregarAulasExistentes(int $diaSemana, int $ignorarGradeId): array
    {
        $sql = "SELECT g.id, g.turma_id, g.professor_id, g.dia_semana,
                       TIME_FORMAT(g.horario_de, '%H:%i') AS horario_de,
                       TIME_FORMAT(g.horario_ate, '%H:%i') AS horario_ate,
                       t.nome AS turma_nome, t.ano_letivo, t.ano_letivo_id,
                       p.nome AS professor_nome
                FROM grade_horaria g
                INNER JOIN turmas t ON t.id = g.turma_id
                INNER JOIN professores p ON p.id = g.professor_id
                WHERE g.id <> :ignorar";
        $params = ['ignorar' => $ignorarGradeId];
        if ($diaSemana > 0) {
            $sql .= ' AND g.dia_semana = :dia';
            $params['dia'] = $diaSemana;
        }

        return $this->db()->fetchAll($sql, $params) ?: [];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function carregarMapaAnos(): array
    {
        $rows = $this->db()->fetchAll(
            'SELECT id, ano, data_inicio, data_fim FROM ano_letivo'
        ) ?: [];
        $mapa = [];
        foreach ($rows as $row) {
            $mapa[(int) $row['id']] = $row;
        }

        return $mapa;
    }

    /**
     * @param list<array<string,mixed>> $itens
     * @param list<array<string,mixed>> $existentes
     * @return array<int,array<string,mixed>>
     */
    private function carregarMapaTurmasDosItens(array $itens, array $existentes): array
    {
        $ids = [];
        foreach ($itens as $item) {
            $id = (int) ($item['turma_id'] ?? 0);
            if ($id > 0) {
                $ids[$id] = true;
            }
        }
        foreach ($existentes as $row) {
            $id = (int) ($row['turma_id'] ?? 0);
            if ($id > 0) {
                $ids[$id] = true;
            }
        }
        if ($ids === []) {
            return [];
        }

        $listaIds = array_keys($ids);
        $placeholders = [];
        $params = [];
        foreach ($listaIds as $i => $id) {
            $key = 't' . $i;
            $placeholders[] = ':' . $key;
            $params[$key] = $id;
        }
        $rows = $this->db()->fetchAll(
            'SELECT id, nome, ano_letivo, ano_letivo_id FROM turmas WHERE id IN (' . implode(',', $placeholders) . ')',
            $params
        ) ?: [];
        $mapa = [];
        foreach ($rows as $row) {
            $mapa[(int) $row['id']] = $row;
        }

        return $mapa;
    }
}
