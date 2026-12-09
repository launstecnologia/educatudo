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
        ]);

        $porNome = [];
        foreach ($linhas as $linha) {
            $porNome[$linha['materia_nome']] = $linha;
        }
        $this->assertArrayNotHasKey('Língua Portuguesa', $porNome);
        $this->assertEqualsWithDelta(7.0, (float) $porNome['Gramática']['media'], 0.001);
        $this->assertEqualsWithDelta(5.5, (float) $porNome['Física']['media_final'], 0.001);
        $this->assertSame('Reprovado', $porNome['Física']['rotulo']);
    }
}
