<?php

namespace Tests;

use App\Core\PadraoEduca;
use App\Modulos\Fechamento\Services\ResultadoHomologacaoService;
use PHPUnit\Framework\TestCase;

/**
 * Item 2, volta 5, defeito 8 (parecer de 11/12/2026): os cartões do período juntavam
 * "Atingiu a média no período" e "Atingiu a média após recuperação" num cartão só.
 *
 * Regra geral: no período, cada nome que a linha mostra (chaveNoPeriodo) tem o seu cartão, e o
 * cartão conta as linhas com aquele nome. Vale para bimestre, trimestre e semestre.
 *
 * Cenário (a): 145, 3º trimestre de 2019. Linhas: 11 "no período", 5 "após recuperação",
 * 4 "Abaixo", 1 "Frequência" e 1 "Falecido" (fora). Esperado do parecer: 11 · 5 · 4 · 1.
 * Cenário (b): bimestral, com um aluno recuperado.
 */
class CartoesDoPeriodoTest extends TestCase
{
    protected function setUp(): void
    {
        PadraoEduca::definir(true);
    }

    protected function tearDown(): void
    {
        PadraoEduca::definir(null);
        parent::tearDown();
    }

    /** @param list<string> $situacoes @return array<string,int> */
    private function cartoes(array $situacoes, string $tipo, int $numero): array
    {
        $resumo = ['aprovados' => 0, 'aprovados_recuperacao' => 0, 'reprovados' => 0, 'frequencia_periodo' => 0, 'recuperacao' => 0, 'outros' => 0];
        foreach ($situacoes as $s) {
            $resumo[ResultadoHomologacaoService::grupoDoResumo($s, $tipo, $numero)]++;
        }
        $out = [];
        foreach (ResultadoHomologacaoService::cartoesDoResultado($resumo, $tipo, $numero) as $c) {
            $out[$c['rotulo']] = $c['valor'];
        }
        return $out;
    }

    /** O grupo do resumo separa "após recuperação" de "no período" (fonte: chaveNoPeriodo). */
    public function testGrupoDoResumoSeparaAposRecuperacao(): void
    {
        foreach ([['trimestre', 3], ['bimestre', 2], ['semestre', 1]] as [$tipo, $n]) {
            self::assertSame('aprovados', ResultadoHomologacaoService::grupoDoResumo('aprovado', $tipo, $n));
            self::assertSame('aprovados_recuperacao', ResultadoHomologacaoService::grupoDoResumo('aprovado_recuperacao', $tipo, $n), $tipo);
        }
        self::assertSame('aprovados', ResultadoHomologacaoService::grupoDoResumo('aprovado_recuperacao', 'ano', 0), 'no ano, aprovado é aprovado');
    }

    public function testTurma145TerceiroTrimestreUmCartaoPorNome(): void
    {
        $linhas = array_merge(
            array_fill(0, 11, 'aprovado'),
            array_fill(0, 5, 'aprovado_recuperacao'),
            ['segue_periodo', 'segue_periodo', 'segue_periodo', 'reprovado_rendimento'],
            ['reprovado_frequencia'],
            ['falecido']
        );
        self::assertSame([
            'Atingiu a média no período' => 11,
            'Atingiu a média após recuperação' => 5,
            'Abaixo da média no período' => 4,
            'Frequência abaixo do mínimo no período' => 1,
        ], $this->cartoes($linhas, 'trimestre', 3));
    }

    public function testBimestralComAlunoRecuperado(): void
    {
        $linhas = ['aprovado', 'aprovado', 'aprovado_recuperacao', 'segue_periodo', 'transferido'];
        self::assertSame([
            'Atingiu a média no período' => 2,
            'Atingiu a média após recuperação' => 1,
            'Abaixo da média no período' => 1,
            'Frequência abaixo do mínimo no período' => 0,
        ], $this->cartoes($linhas, 'bimestre', 2));
    }

    /** O cartão conta as linhas pelo mesmo nome que a linha mostra (rotuloDoResultado). */
    public function testCartaoEhAContagemDasLinhasPeloNome(): void
    {
        $linhas = ['aprovado', 'aprovado_recuperacao', 'aprovado_recuperacao', 'segue_periodo', 'reprovado', 'reprovado_frequencia'];
        foreach ([['trimestre', 1], ['bimestre', 4], ['semestre', 2]] as [$tipo, $n]) {
            $nomes = [];
            foreach ($linhas as $s) {
                $nome = ResultadoHomologacaoService::rotuloDoResultado($s, $s, $tipo, $n, ['situacoes_json' => null]);
                $nomes[$nome] = ($nomes[$nome] ?? 0) + 1;
            }
            foreach ($this->cartoes($linhas, $tipo, $n) as $rotulo => $valor) {
                self::assertSame($nomes[$rotulo] ?? 0, $valor, "$tipo $n: $rotulo");
            }
        }
    }

    /** No ano os cartões continuam Aprovados / Reprovados, sem o cartão do período. */
    public function testNoAnoOsCartoesSaoOsDoResultado(): void
    {
        $rotulos = array_keys($this->cartoes(['aprovado', 'aprovado_recuperacao', 'reprovado_rendimento'], 'ano', 0));
        self::assertSame(['Aprovados', 'Reprovados'], $rotulos);
        self::assertSame(2, $this->cartoes(['aprovado', 'aprovado_recuperacao', 'reprovado_rendimento'], 'ano', 0)['Aprovados']);
    }
}
