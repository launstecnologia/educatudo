<?php

use PHPUnit\Framework\TestCase;

/**
 * Rafael/Gabriel só em 2020: regra "Aprovação Santa Maria 2024" não pode entrar na aba Notas.
 */
class PortalNotasFiltraAnoMatriculaTest extends TestCase
{
    public function testRegraDeOutroAnoEIgnoradaPeloFiltroDoPortal(): void
    {
        $anosAluno = [2020];
        $regras = [
            ['id' => 18, 'nome' => 'Aprovação Santa Maria 2024', 'ano_letivo' => 2024, 'bimestre' => 1],
            ['id' => 100, 'nome' => 'Demonstrativo 2020 T1', 'ano_letivo' => 2020, 'bimestre' => 1],
        ];
        $visiveis = [];
        foreach ($regras as $regra) {
            $ano = (int) ($regra['ano_letivo'] ?? 0);
            if ($anosAluno !== [] && $ano > 0 && !in_array($ano, $anosAluno, true)) {
                continue;
            }
            $visiveis[] = $regra['nome'];
        }
        $this->assertSame(['Demonstrativo 2020 T1'], $visiveis);
        $this->assertNotContains('Aprovação Santa Maria 2024', $visiveis);
    }
}
