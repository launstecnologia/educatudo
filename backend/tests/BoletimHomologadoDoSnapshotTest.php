<?php

namespace Tests;

use App\Modulos\Fechamento\Services\NotaFinalSaida;
use PHPUnit\Framework\TestCase;

/**
 * Parecer do Item 1, pontos 3 e 8, no ano homologado: o boletim da Vida escolar lia só
 * resultado_academico_itens (média e nota final). A ficha lê o snapshot_json, que guarda
 * também a MT arredondada de cada período e se o aluno foi convocado para a RF. As duas
 * saídas passam a ler os mesmos componentes do snapshot.
 */
class BoletimHomologadoDoSnapshotTest extends TestCase
{
    /** (a) Felipe 2020 (143 homologada), layout MT · REC: RF não convocada some, MT arredondada. */
    public function testFelipeHomologadoUsaOSnapshotCompleto(): void
    {
        $snapshot = json_encode(['componentes' => [
            ['materia_id' => 11, 'materia_nome' => 'Física', 'media' => 7.0, 'media_final' => 7.0,
                'mts_periodo' => [1 => 4.5, 2 => 4.5, 3 => 5.2], 'medias_periodo' => [1 => 9.0, 2 => 6.5, 3 => 5.5], 'rf_convocado' => false],
            ['materia_id' => 12, 'materia_nome' => 'História', 'media' => 6.6, 'media_final' => 6.6,
                'mts_periodo' => [1 => 5.5, 2 => 5.0, 3 => 6.3], 'medias_periodo' => [1 => 6.5, 2 => 7.0, 3 => 6.3], 'rf_convocado' => false],
            ['materia_id' => 13, 'materia_nome' => 'Biologia', 'media' => 5.8, 'media_final' => 5.9,
                'mts_periodo' => [1 => 5.5, 2 => 5.8, 3 => 5.3], 'medias_periodo' => [1 => 5.5, 2 => 6.5, 3 => 5.3], 'rf_convocado' => true],
        ]]);
        $itens = [['materia_id' => 11, 'media' => 7.0, 'media_final' => 7.0]];
        $componentes = NotaFinalSaida::componentesDoSnapshot($snapshot, $itens);

        $linhas = NotaFinalSaida::aplicarAnuais([
            ['materia_id' => 11, 'materia_nome' => 'Física', 'notas' => ['m1' => 4.5, 'r1' => 9.0, 'm2' => 4.5, 'r2' => 6.5, 'm3' => 5.2, 'r3' => 5.5, 'ma' => 7.0, 'pf' => 7.0, 'nf' => 7.0]],
            ['materia_id' => 12, 'materia_nome' => 'História', 'notas' => ['m1' => 5.5, 'm2' => 5.0, 'm3' => 6.25, 'ma' => 6.6, 'pf' => 7.5, 'nf' => 6.6]],
            ['materia_id' => 13, 'materia_nome' => 'Biologia', 'notas' => ['m1' => 5.5, 'm2' => 5.75, 'm3' => 5.3, 'ma' => 5.8, 'pf' => 6.0, 'nf' => 5.9]],
        ], NotaFinalSaida::codigosAnuais($this->layout2020()), $componentes, $this->layout2020());

        [$fis, $his, $bio] = array_map(static fn ($l) => $l['notas'], $linhas);
        $this->assertNull($fis['pf'], 'Física: RF não convocada fica "—" (oráculo)');
        $this->assertNull($his['pf'], 'História: RF não convocada fica "—" (oráculo)');
        $this->assertEqualsWithDelta(6.3, $his['m3'], 0.001, 'MT3 arredondada pela D1 (oráculo 6,30)');
        $this->assertEqualsWithDelta(5.8, $bio['m2'], 0.001, 'MT2 arredondada (oráculo 5,80)');
        $this->assertEqualsWithDelta(6.0, $bio['pf'], 0.001, 'Biologia foi convocada: RF 6,0 fica');
        $this->assertEqualsWithDelta(5.9, $bio['nf'], 0.001);
    }

    /** (b) Snapshot antigo, sem componentes: continua lendo os itens da tabela. */
    public function testSnapshotSemComponentesUsaOsItens(): void
    {
        $itens = [['materia_id' => 1, 'media' => 6.0, 'media_final' => 6.0]];
        $this->assertSame($itens, NotaFinalSaida::componentesDoSnapshot(null, $itens));
        $this->assertSame($itens, NotaFinalSaida::componentesDoSnapshot('{"componentes":[]}', $itens));
        $this->assertSame($itens, NotaFinalSaida::componentesDoSnapshot('não é json', $itens));
    }

    /** @return list<array<string,mixed>> */
    private function layout2020(): array
    {
        $c = [];
        foreach ([1, 2, 3] as $n) {
            $c[] = ['codigo' => "m$n", 'layout_group' => "t$n", 'layout_type' => 'media', 'source_type' => 'calculado', 'expressao' => "media_ponderada(ap$n, 3, pt$n, 5)"];
            $c[] = ['codigo' => "r$n", 'layout_group' => '', 'layout_type' => 'rec'];
        }
        $c[] = ['codigo' => 'ma', 'layout_group' => 'quadro_comum', 'layout_type' => 'media', 'source_type' => 'calculado', 'expressao' => 'media_lancado(m1, m2, m3)'];
        $c[] = ['codigo' => 'pf', 'layout_group' => 'final', 'layout_type' => 'rec'];
        $c[] = ['codigo' => 'nf', 'layout_group' => 'quadro_comum', 'layout_type' => 'media', 'source_type' => 'calculado', 'expressao' => 'media_lancado(ma, pf)'];

        return $c;
    }
}
