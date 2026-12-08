<?php

use App\Modulos\ModelosDocumentos\Services\DocumentoOficialService;
use App\Modulos\ModelosDocumentos\Services\HistoricoEscolarService;
use PHPUnit\Framework\TestCase;

/**
 * Reproduz o caso Rafael 2020: quadro anual com b1_media/b2_media (MT I/II)
 * e media_final gravado como o último MT — a nota anual tem que ser a MA.
 */
class HistoricoFichaMaDoBoletimTest extends TestCase
{
    /** @return array{0:HistoricoEscolarService,1:ReflectionMethod} */
    private function historicoNotaAnual(): array
    {
        $svc = (new ReflectionClass(HistoricoEscolarService::class))->newInstanceWithoutConstructor();
        $m = new ReflectionMethod(HistoricoEscolarService::class, 'notaAnualDaLinha');
        $m->setAccessible(true);

        return [$svc, $m];
    }

    /** @return array{0:DocumentoOficialService,1:ReflectionMethod,2:ReflectionMethod} */
    private function fichaHelpers(): array
    {
        $svc = (new ReflectionClass(DocumentoOficialService::class))->newInstanceWithoutConstructor();
        $periodos = new ReflectionMethod(DocumentoOficialService::class, 'periodosDeNotasJson');
        $periodos->setAccessible(true);
        $media = new ReflectionMethod(DocumentoOficialService::class, 'mediaAnualDeNotasJson');
        $media->setAccessible(true);

        return [$svc, $periodos, $media];
    }

    public function testHistoricoUsaMaNaoMt2QuandoMediaFinalRepeteUltimoPeriodo(): void
    {
        [$svc, $m] = $this->historicoNotaAnual();

        // História: MT I 7,50 · MT II 6,50 · MA 7,00 — media_final errado = MT II
        $historia = $m->invoke($svc, [
            'b1_media' => 7.5,
            'b2_media' => 6.5,
            'media_final' => 6.5,
        ], ['media_final'], [], true);
        $this->assertEqualsWithDelta(7.0, (float) $historia, 0.01, 'História deve ser MA 7,0, não MT II 6,5');

        // Sociologia: 5,0 / 5,5 / REC 7,5 → MA 5,25
        $socio = $m->invoke($svc, [
            'b1_media' => 5.0,
            'b2_media' => 5.5,
            'rec' => 7.5,
            'media_final' => 5.5,
        ], ['media_final'], [], true);
        $this->assertEqualsWithDelta(5.25, (float) $socio, 0.01, 'Sociologia deve ser MA 5,25');

        // Arte: 5,0 / 6,0 / REC 6,5 → MA 5,50
        $arte = $m->invoke($svc, [
            'b1_media' => 5.0,
            'b2_media' => 6.0,
            'rec' => 6.5,
            'media_final' => 6.0,
        ], ['media_final'], [], true);
        $this->assertEqualsWithDelta(5.5, (float) $arte, 0.01, 'Arte deve ser MA 5,5');
    }

    public function testHistoricoPrefereChaveMaExplícita(): void
    {
        [$svc, $m] = $this->historicoNotaAnual();
        $valor = $m->invoke($svc, [
            'b1_media' => 7.5,
            'b2_media' => 6.5,
            'ma' => 7.0,
            'media_final' => 6.5,
        ], ['media_final', 'ma'], [], true);
        $this->assertEqualsWithDelta(7.0, (float) $valor, 0.001);
    }

    public function testHistoricoNaoTravaMtDePeriodoIsoladoComoAnual(): void
    {
        [$svc, $m] = $this->historicoNotaAnual();
        // Trimestre isolado: media_final = MT, sem chave MA
        $valor = $m->invoke($svc, [
            'media_final' => 6.5,
            'media_bim' => 6.5,
        ], ['media_final'], [], false);
        $this->assertNull($valor, 'Período isolado não pode virar nota anual do histórico');
    }

    public function testFichaLeTrimestresDeBMediaEMediaAnual(): void
    {
        [$svc, $periodos, $media] = $this->fichaHelpers();
        $notas = [
            'b1_media' => 7.5,
            'b2_media' => 6.5,
            'media_final' => 6.5,
        ];
        $p = $periodos->invoke($svc, $notas);
        $this->assertSame(7.5, $p[1] ?? null, '1º trimestre (= MT I) tem que sair de b1_media');
        $this->assertSame(6.5, $p[2] ?? null, '2º trimestre (= MT II) tem que sair de b2_media');

        $ma = $media->invoke($svc, $notas, 6.5);
        $this->assertEqualsWithDelta(7.0, (float) $ma, 0.01, 'Média da ficha = MA, não media_final/MT II');
    }

    public function testHistoricoIgnoraPecasPpPuNaMediaAnual(): void
    {
        [$svc, $m] = $this->historicoNotaAnual();
        // Caso prod: peças do quadro (pp/pu) junto de b1_media/b2_media puxavam a MA para ~6,9.
        $valor = $m->invoke($svc, [
            'b1_pp' => 8.0,
            'b1_pu' => 7.0,
            'b1_mu' => 7.2,
            'b1_media' => 7.5,
            'b2_pp' => 6.0,
            'b2_pu' => 7.0,
            'b2_mu' => 6.8,
            'b2_media' => 6.5,
            'media_final' => 6.5,
        ], ['media_final'], [], true);
        $this->assertEqualsWithDelta(7.0, (float) $valor, 0.01, 'MA = média só de b1_media/b2_media');
    }

    public function testFichaUsaMuQuandoMediaDoPeriodoAusente(): void
    {
        [$svc, $periodos, $media] = $this->fichaHelpers();
        $notas = [
            'b1_media' => null,
            'b1_mu' => 7.5,
            'b2_media' => null,
            'b2_mu' => 6.5,
            'media_final' => 6.5,
        ];
        $p = $periodos->invoke($svc, $notas);
        $this->assertSame(7.5, $p[1] ?? null);
        $this->assertSame(6.5, $p[2] ?? null);
        $this->assertEqualsWithDelta(7.0, (float) $media->invoke($svc, $notas, 6.5), 0.01);
    }

    public function testHistoricoEFichaLeemMtDoBoletimOficialEm2020(): void
    {
        [$svc, $m] = $this->historicoNotaAnual();
        // Colunas genéricas: nome MA/MT + layout_group — não depende de escola nem de media_4 fixo.
        $cols = [
            ['codigo' => 'media_bim', 'nome' => 'MT', 'layout_group' => 'b1', 'layout_type' => 'media'],
            ['codigo' => 'media_final', 'nome' => 'MT', 'layout_group' => 'b2', 'layout_type' => 'media'],
            ['codigo' => 'media_3', 'nome' => 'MT', 'layout_group' => 'b3', 'layout_type' => 'media'],
            ['codigo' => 'media_4', 'nome' => 'MA', 'layout_group' => 'final', 'layout_type' => 'media'],
        ];
        $historia = $m->invoke($svc, [
            'b1_ap' => 7.5,
            'media_bim' => 7.5,
            'b2_ap' => 7.0,
            'media_final' => 6.5,
            'b3_ap' => 6.0,
            'media_3' => null,
            'media_4' => 7.0,
        ], ['media_bim', 'media_final', 'media_3', 'media_4'], [], true, $cols);
        $this->assertEqualsWithDelta(7.0, (float) $historia, 0.01, 'Prefere coluna com nome MA');

        $semMa = $m->invoke($svc, [
            'media_bim' => 7.5,
            'media_final' => 6.5,
        ], ['media_bim', 'media_final', 'media_4'], [], true, $cols);
        $this->assertEqualsWithDelta(7.0, (float) $semMa, 0.01, 'Sem valor MA: média dos MTs de período');

        // Código ma explícito em qualquer layout
        $comMa = $m->invoke($svc, [
            'b1_media' => 7.5,
            'b2_media' => 6.5,
            'ma' => 7.0,
            'media_final' => 6.5,
        ], ['b1_media', 'b2_media', 'ma'], [], true);
        $this->assertEqualsWithDelta(7.0, (float) $comMa, 0.001);

        [$ficha, $periodos, $media] = $this->fichaHelpers();
        $notas = [
            'media_bim' => 5.0,
            'media_final' => 6.0,
            'media_4' => 5.5,
        ];
        $p = $periodos->invoke($ficha, $notas);
        $this->assertSame(5.0, $p[1] ?? null);
        $this->assertSame(6.0, $p[2] ?? null);
        $this->assertEqualsWithDelta(5.5, (float) $media->invoke($ficha, $notas, 6.0), 0.01);
    }
}
