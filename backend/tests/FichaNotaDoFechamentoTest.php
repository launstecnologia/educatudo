<?php

use App\Modulos\Fechamento\Services\ResultadoHomologacaoService;
use App\Modulos\ModelosDocumentos\Services\DocumentoOficialService;
use PHPUnit\Framework\TestCase;

/**
 * A ficha do ano mostra a nota final que o fechamento já calculou.
 * Ano aberto fica Cursando. Homologado conserva cada componente do snapshot.
 */
class FichaNotaDoFechamentoTest extends TestCase
{
    public function testFichaAbertaUsaANotaFinalDoFechamento(): void
    {
        $linhas = DocumentoOficialService::linhasDaFichaPeloFechamento([
            [
                'materia_id' => 5,
                'materia_nome' => 'Geografia',
                'media' => 5.50,
                'recuperacao' => 8.00,
                'media_final' => 6.80,
                'rotulo' => 'Aprovado após recuperação',
            ],
            [
                'materia_id' => 4,
                'materia_nome' => 'História',
                'media' => 5.80,
                'recuperacao' => 5.50,
                'media_final' => 5.70,
                'rotulo' => 'Reprovado',
            ],
        ], false);

        $porNome = [];
        foreach ($linhas as $linha) {
            $porNome[$linha['materia_nome']] = $linha;
        }

        $this->assertEqualsWithDelta(6.80, (float) $porNome['Geografia']['media_final'], 0.001);
        $this->assertEqualsWithDelta(6.80, (float) $porNome['Geografia']['media'], 0.001);
        $this->assertEqualsWithDelta(8.00, (float) $porNome['Geografia']['recuperacao'], 0.001);
        $this->assertSame('Cursando', $porNome['Geografia']['rotulo']);
        $this->assertEqualsWithDelta(5.70, (float) $porNome['História']['media_final'], 0.001);
        $this->assertSame('Cursando', $porNome['História']['rotulo']);
    }

    public function testFichaHomologadaConservaCadaComponenteDoSnapshot(): void
    {
        $linhas = DocumentoOficialService::linhasDaFichaPeloFechamento([
            [
                'materia_id' => 149,
                'materia_nome' => 'Gramática',
                'media' => 5.77,
                'recuperacao' => 7.00,
                'media_final' => 7.00,
                'situacao' => 'aprovado_recuperacao',
                'rotulo' => 'Aprovado após recuperação',
            ],
            [
                'materia_id' => 151,
                'materia_nome' => 'Leitura e Literatura',
                'media' => 4.98,
                'recuperacao' => 8.00,
                'media_final' => 8.00,
                'situacao' => 'aprovado',
                'rotulo' => 'Aprovado',
            ],
        ], true);

        $porNome = [];
        foreach ($linhas as $linha) {
            $porNome[$linha['materia_nome']] = $linha;
        }

        $this->assertArrayHasKey('Gramática', $porNome);
        $this->assertArrayHasKey('Leitura e Literatura', $porNome);
        $this->assertArrayNotHasKey('Língua Portuguesa', $porNome);
        $this->assertEqualsWithDelta(7.00, (float) $porNome['Gramática']['media_final'], 0.001);
        $this->assertEqualsWithDelta(7.00, (float) $porNome['Gramática']['media'], 0.001);
        $this->assertSame('Aprovado após recuperação', $porNome['Gramática']['rotulo']);
        $this->assertEqualsWithDelta(8.00, (float) $porNome['Leitura e Literatura']['media_final'], 0.001);
    }

    public function testRegraDaFichaDoAnoNaoPedeBimestre(): void
    {
        $trimestre = DocumentoOficialService::contextoRegraDaFicha([
            'id' => 143,
            'curso_novo_id' => 1,
            'serie_id' => 2,
        ], 2020, 6723);
        $this->assertSame('ano', $trimestre['periodo_tipo']);
        $this->assertNull($trimestre['periodo_numero']);
        $this->assertSame(1, $trimestre['curso_id']);
        $this->assertSame(2, $trimestre['serie_id']);

        $semestre = DocumentoOficialService::contextoRegraDaFicha([
            'id' => 90,
            'curso_id' => 3,
            'serie_id' => 4,
        ], 2019, 10);
        $this->assertSame('ano', $semestre['periodo_tipo']);
        $this->assertSame(3, $semestre['curso_id']);
        $this->assertSame(4, $semestre['serie_id']);
        $this->assertSame(
            $semestre,
            ResultadoHomologacaoService::contextoDaRegra(
                ['id' => 90, 'curso_id' => 3, 'serie_id' => 4],
                2019,
                ['tipo' => 'ano', 'numero' => 0],
                10
            )
        );
    }

    public function testListaDaFichaSubstituiAMediaDosTrimestres(): void
    {
        $svc = (new ReflectionClass(DocumentoOficialService::class))->newInstanceWithoutConstructor();
        $metodo = new ReflectionMethod(DocumentoOficialService::class, 'publicarNotaDoFechamento');
        $linhas = $metodo->invoke($svc, [
            [
                'materia_id' => 900,
                'materia_nome' => 'Língua Portuguesa',
                'media' => 5.8,
                'media_final' => 5.8,
                'recuperacao' => 7.0,
                't1' => 5.7,
                'rotulo' => 'Aprovado após recuperação',
            ],
        ], [
            'status' => 'homologado',
            'componentes' => [
                [
                    'materia_id' => 149,
                    'materia_nome' => 'Gramática',
                    'media' => 5.77,
                    'recuperacao' => 7.0,
                    'media_final' => 7.0,
                    'rotulo' => 'Aprovado após recuperação',
                    'situacao' => 'aprovado_recuperacao',
                ],
                [
                    'materia_id' => 11,
                    'materia_nome' => 'Física',
                    'media' => 5.5,
                    'recuperacao' => 5.5,
                    'media_final' => 5.5,
                    'rotulo' => 'Reprovado',
                    'situacao' => 'reprovado_rendimento',
                    'b1' => 6.0,
                ],
            ],
        ], [149 => 900], []);

        $porNome = [];
        foreach ($linhas as $linha) {
            $porNome[$linha['materia_nome']] = $linha;
        }
        // Item 0, ajuste 3: a área fica na ficha, sem nota própria; a parte tem a nota do fechamento.
        $this->assertNull($porNome['Língua Portuguesa']['media_final']);
        $this->assertEqualsWithDelta(7.0, (float) $porNome['Gramática']['media'], 0.001);
        $this->assertEqualsWithDelta(5.5, (float) $porNome['Física']['media_final'], 0.001);
        $this->assertSame('Reprovado', $porNome['Física']['rotulo']);
    }

    /**
     * Item 0, ajuste 3 (caso do retorno, trimestral): a matriz tem a área (Língua Portuguesa)
     * e o fechamento tem as partes. A ficha mostra a área com o nome oficial e a CH, sem nota
     * própria até a regra da área (C3), e cada parte logo abaixo com as notas dos trimestres.
     */
    public function testFichaMostraAAreaEAsPartesComOsTrimestres(): void
    {
        $linhas = DocumentoOficialService::linhasDaFicha(
            [
                ['materia_id' => 900, 'materia_nome' => 'Língua Portuguesa', 'carga_prevista' => 200,
                    't1' => 5.7, 't2' => 6.0, 'media' => 5.8, 'media_final' => 5.8, 'faltas' => 4],
                ['materia_id' => 11, 'materia_nome' => 'Física', 'carga_prevista' => 80, 't1' => 6.0, 'media' => 5.5],
            ],
            ['status' => 'homologado', 'componentes' => [
                ['materia_id' => 149, 'materia_nome' => 'Gramática', 'media' => 5.77, 'media_final' => 7.0,
                    'situacao' => 'aprovado_recuperacao', 'rotulo' => 'Aprovado após recuperação'],
                ['materia_id' => 150, 'materia_nome' => 'Literatura', 'media' => 6.5, 'media_final' => 6.5,
                    'situacao' => 'aprovado', 'rotulo' => 'Aprovado'],
                ['materia_id' => 11, 'materia_nome' => 'Física', 'media' => 5.5, 'media_final' => 5.5,
                    'situacao' => 'reprovado_rendimento', 'rotulo' => 'Reprovado'],
            ]],
            [149 => 900, 150 => 900],
            [
                149 => ['nome' => 'Gramática', 'bimestres' => [1 => ['media' => 5.4], 2 => ['media' => 6.1], 3 => ['media' => 5.8]]],
                150 => ['nome' => 'Literatura', 'bimestres' => [1 => ['media' => 6.0], 2 => ['media' => 5.9], 3 => ['media' => 7.6]]],
            ]
        );

        $this->assertSame(['Física', 'Língua Portuguesa', 'Gramática', 'Literatura'], array_column($linhas, 'materia_nome'));
        $area = $linhas[1];
        $this->assertTrue($area['eh_grupo_pai']);
        $this->assertSame(200, $area['carga_prevista']);
        $this->assertNull($area['media_final'], 'área sem nota própria até a C3');
        $this->assertNull($area['t1'], 'área sem a média das partes');
        $gramatica = $linhas[2];
        $this->assertTrue($gramatica['eh_grupo_filho']);
        $this->assertEqualsWithDelta(5.4, (float) $gramatica['t1'], 0.001);
        $this->assertEqualsWithDelta(5.8, (float) $gramatica['t3'], 0.001);
        $this->assertEqualsWithDelta(7.0, (float) $gramatica['media_final'], 0.001);
        $this->assertSame('aprovado_recuperacao', $gramatica['situacao']);
        $this->assertEqualsWithDelta(7.6, (float) $linhas[3]['t3'], 0.001);
        $this->assertEqualsWithDelta(5.5, (float) $linhas[0]['media_final'], 0.001);
        $this->assertEqualsWithDelta(6.0, (float) $linhas[0]['t1'], 0.001);
    }

    /** Outro cenário: bimestral, ano aberto, sem grupo na matriz (cada parte é linha da matriz). */
    public function testFichaBimestralSemGrupoContinuaUmaLinhaPorComponente(): void
    {
        $linhas = DocumentoOficialService::linhasDaFicha(
            [
                ['materia_id' => 149, 'materia_nome' => 'Gramática', 'b1' => 5.0, 'b4' => 7.0, 'carga_prevista' => 80],
                ['materia_id' => 150, 'materia_nome' => 'Literatura', 'b1' => 6.0, 'b4' => 6.5, 'carga_prevista' => 40],
            ],
            ['status' => 'aberto', 'componentes' => [
                ['materia_id' => 149, 'materia_nome' => 'Gramática', 'media' => 6.0, 'media_final' => 6.0],
                ['materia_id' => 150, 'materia_nome' => 'Literatura', 'media' => 6.3, 'media_final' => 6.3],
            ]],
            [149 => 900, 150 => 900],
            []
        );
        $this->assertSame(['Gramática', 'Literatura'], array_column($linhas, 'materia_nome'));
        $this->assertEqualsWithDelta(7.0, (float) $linhas[0]['b4'], 0.001);
        $this->assertSame(40, $linhas[1]['carga_prevista']);
        $this->assertSame('Cursando', $linhas[1]['rotulo']);
        $this->assertArrayNotHasKey('eh_grupo_pai', $linhas[0]);
    }

    /**
     * Decisão 4 do parecer (a): Felipe 2020. Os períodos saem com a recuperação do período,
     * "Média" é a MA, a RF lançada sem convocação aparece "—" e "Final" é a NF.
     */
    public function testFichaFelipeMediaEFinalSemRfNaoConvocada(): void
    {
        $regra = $this->regraDoOraculo('regra-2020.json');
        $fisica = \App\Modulos\Fechamento\Services\CalculoResultadoService::fecharMedias($regra, [
            1 => ['mt' => 4.5, 'rec' => 9.0], 2 => ['mt' => 4.5, 'rec' => 6.5], 3 => ['mt' => 5.2, 'rec' => 5.5],
        ], 7.0);
        $espanhol = \App\Modulos\Fechamento\Services\CalculoResultadoService::fecharMedias($regra, [
            1 => ['mt' => 5.0, 'rec' => 9.0], 2 => ['mt' => 5.5, 'rec' => 4.5], 3 => ['mt' => 5.6, 'rec' => 5.0],
        ], 4.5);
        $this->assertSame([1 => 9.0, 2 => 6.5, 3 => 5.5], $fisica['mf']);
        $this->assertFalse($fisica['convocado']);

        $linhas = DocumentoOficialService::linhasDaFicha(
            [['materia_id' => 11, 'materia_nome' => 'Física', 't1' => 4.5, 't2' => 4.5, 't3' => 5.2, 'carga_prevista' => 80],
             ['materia_id' => 12, 'materia_nome' => 'Língua Espanhola', 't1' => 5.0, 't2' => 5.5, 't3' => 5.6, 'carga_prevista' => 40]],
            ['status' => 'homologado', 'componentes' => [
                ['materia_id' => 11, 'materia_nome' => 'Física', 'media' => $fisica['ma'], 'media_final' => $fisica['nf'],
                    'recuperacao' => 7.0, 'medias_periodo' => $fisica['mf'], 'rf_convocado' => $fisica['convocado'],
                    'situacao' => 'aprovado', 'rotulo' => 'Aprovado'],
                ['materia_id' => 12, 'materia_nome' => 'Língua Espanhola', 'media' => $espanhol['ma'], 'media_final' => $espanhol['nf'],
                    'recuperacao' => 4.5, 'medias_periodo' => $espanhol['mf'], 'rf_convocado' => $espanhol['convocado'],
                    'situacao' => 'aprovado', 'rotulo' => 'Aprovado'],
            ]]
        );
        [$f, $e] = $linhas;
        $this->assertSame([9.0, 6.5, 5.5], [$f['t1'], $f['t2'], $f['t3']]);
        $this->assertEqualsWithDelta(7.0, (float) $f['media'], 0.001);
        $this->assertNull($f['recuperacao'], 'RF de quem não foi convocado não entra na ficha');
        $this->assertEqualsWithDelta(7.0, (float) $f['media_final'], 0.001);
        $this->assertSame([9.0, 5.5, 5.6], [$e['t1'], $e['t2'], $e['t3']]);
        $this->assertEqualsWithDelta(6.7, (float) $e['media'], 0.001);
        $this->assertNull($e['recuperacao']);
        $this->assertEqualsWithDelta(6.7, (float) $e['media_final'], 0.001);

        $html = (new \ReflectionMethod(DocumentoOficialService::class, 'quadroFichaHtml'))
            ->invoke((new ReflectionClass(DocumentoOficialService::class))->newInstanceWithoutConstructor(), $linhas, ['status' => 'homologado']);
        $this->assertStringContainsString('>Média<', $html);
        $this->assertStringContainsString('>Rec. final<', $html);
        $this->assertStringContainsString('>Final<', $html);
    }

    /** Decisão 4 (b): Kamila 2019, Química, convocada para a RF: a RF aparece e decide a Final. */
    public function testFichaKamilaQuimicaComRfConvocada(): void
    {
        $regra = $this->regraDoOraculo('regra-2019.json');
        $quimica = \App\Modulos\Fechamento\Services\CalculoResultadoService::fecharMedias($regra, [
            1 => ['mt' => 5.7, 'rec' => null], 2 => ['mt' => 5.5, 'rec' => null], 3 => ['mt' => 5.4, 'rec' => 6.0],
        ], 6.0);
        $this->assertTrue($quimica['convocado']);
        $linhas = DocumentoOficialService::linhasDaFicha(
            [['materia_id' => 20, 'materia_nome' => 'Química', 't1' => 5.7, 't2' => 5.5, 't3' => 5.4]],
            ['status' => 'aberto', 'componentes' => [
                ['materia_id' => 20, 'materia_nome' => 'Química', 'media' => $quimica['ma'], 'media_final' => $quimica['nf'],
                    'recuperacao' => 6.0, 'medias_periodo' => $quimica['mf'], 'rf_convocado' => $quimica['convocado']],
            ]]
        );
        $this->assertSame([5.7, 5.5, 6.0], [$linhas[0]['t1'], $linhas[0]['t2'], $linhas[0]['t3']]);
        $this->assertEqualsWithDelta(5.7, (float) $linhas[0]['media'], 0.001);
        $this->assertEqualsWithDelta(6.0, (float) $linhas[0]['recuperacao'], 0.001);
        $this->assertEqualsWithDelta(6.0, (float) $linhas[0]['media_final'], 0.001);
    }

    /** @return array<string,mixed> */
    private function regraDoOraculo(string $arquivo): array
    {
        $dir = \Tests\Oraculo::dir();
        if ($dir === null || !is_file($dir . '/' . $arquivo)) {
            $this->markTestSkipped('oráculo não encontrado');
        }
        $dados = json_decode((string) file_get_contents($dir . '/' . $arquivo), true);
        $this->assertIsArray($dados);

        return $dados;
    }
}
