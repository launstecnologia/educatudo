<?php
/**
 * Gates de Avaliação / geração oficial (sem banco).
 */

require_once dirname(__DIR__) . '/app/Modulos/fechamento/Services/FechamentoGates.php';

use PHPUnit\Framework\TestCase;

class FechamentoGatesTest extends TestCase
{
    public function testSalvarAvaliacaoSemModeloBloqueia(): void
    {
        $erros = FechamentoGates::errosSalvarAvaliacao(0, 12);
        $this->assertNotEmpty($erros);
        $this->assertStringContainsString('Modelo de Boletim', $erros[0]);
    }

    public function testSalvarAvaliacaoSemQuadroPassa(): void
    {
        $this->assertSame([], FechamentoGates::errosSalvarAvaliacao(7, 0));
    }

    public function testSalvarAvaliacaoComModeloEQuadroPassa(): void
    {
        $this->assertSame([], FechamentoGates::errosSalvarAvaliacao(7, 12));
    }

    public function testGerarBoletimSemRegraDeAprovacaoBloqueia(): void
    {
        $diag = FechamentoGates::diagnosticarGeracao(7, 12, 0, true, true);
        $this->assertFalse($diag['ok']);
        $this->assertNotEmpty($diag['bloqueios']);
        $this->assertStringContainsString('Regra de Aprovação', $diag['bloqueios'][0]);
    }

    public function testGerarBoletimSemModeloBloqueia(): void
    {
        $diag = FechamentoGates::diagnosticarGeracao(0, 12, 3, true, true);
        $this->assertFalse($diag['ok']);
        $this->assertStringContainsString('Modelo de Boletim', $diag['bloqueios'][0]);
    }

    public function testGerarBoletimSemQuadroPassa(): void
    {
        $diag = FechamentoGates::diagnosticarGeracao(7, 0, 3, true, true);
        $this->assertTrue($diag['ok']);
        $this->assertSame([], $diag['bloqueios']);
    }

    public function testGerarBoletimQuadroInvalidoBloqueia(): void
    {
        $diag = FechamentoGates::diagnosticarGeracao(7, 12, 3, true, false);
        $this->assertFalse($diag['ok']);
        $this->assertStringContainsString('não existe nesta escola ou está inativo', $diag['bloqueios'][0]);
    }

    public function testGerarBoletimCompletoPassa(): void
    {
        $diag = FechamentoGates::diagnosticarGeracao(7, 12, 3, true, true);
        $this->assertTrue($diag['ok']);
        $this->assertSame([], $diag['bloqueios']);
    }

    public function testHomologacaoNaoAceitaRecuperacaoNemExame(): void
    {
        $this->assertFalse(FechamentoGates::situacaoPermiteHomologar('recuperacao'));
        $this->assertFalse(FechamentoGates::situacaoPermiteHomologar('exame_final'));
        $this->assertFalse(FechamentoGates::situacaoPermiteHomologar('resultado_pendente'));
        $this->assertFalse(FechamentoGates::situacaoPermiteHomologar(''));
    }

    public function testHomologacaoAceitaResultadoDefinitivo(): void
    {
        $this->assertTrue(FechamentoGates::situacaoPermiteHomologar('aprovado'));
        $this->assertTrue(FechamentoGates::situacaoPermiteHomologar('aprovado_recuperacao'));
        $this->assertTrue(FechamentoGates::situacaoPermiteHomologar('reprovado_rendimento'));
        $this->assertTrue(FechamentoGates::situacaoPermiteHomologar('reprovado_frequencia'));
        $this->assertTrue(FechamentoGates::situacaoPermiteHomologar('transferido'));
    }

    public function testIniciarFechamentoIgnoraChamadaPendente(): void
    {
        $erros = FechamentoGates::errosIniciarFechamento([
            'total' => 10,
            'chamadas_pendentes' => 821,
            'pendencias' => 0,
            'recuperacao' => 0,
        ]);
        $this->assertSame([], $erros);
    }

    public function testMensagemAlunosEmRecuperacao(): void
    {
        $this->assertStringContainsString('aprovado ou reprovado', FechamentoGates::mensagemAlunosEmRecuperacao(1));
        $this->assertStringContainsString('3 alunos', FechamentoGates::mensagemAlunosEmRecuperacao(3));
    }

    public function testFrequenciaOpcionalEObrigatoria(): void
    {
        self::assertNotNull(FechamentoGates::pendenciaFrequencia(['exigir_frequencia' => true], 90));
        $regra = ['exigir_frequencia' => true, 'chamadas_pendentes' => 1];
        self::assertNull(FechamentoGates::pendenciaFrequencia(['chamadas_pendentes' => 1], null));
        self::assertNotNull(FechamentoGates::pendenciaFrequencia($regra, 100));
        self::assertNotNull(FechamentoGates::pendenciaFrequencia($regra, null));
        $regra['chamadas_pendentes'] = 0;
        self::assertNotNull(FechamentoGates::pendenciaFrequencia($regra, null));
        self::assertNull(FechamentoGates::pendenciaFrequencia($regra, 0));
    }
}
