<?php

use App\Modulos\DashboardGestao\Services\LeituraFichaPainel;
use PHPUnit\Framework\TestCase;

class PainelFichaLeituraTest extends TestCase
{
    public function testNotaRecebidaEntraNaMediaENotaVaziaFicaDeFora(): void
    {
        $this->assertContains('externa', LeituraFichaPainel::origensComNota());
        $this->assertContains('calculada', LeituraFichaPainel::origensComNota());
        $this->assertContains('mista', LeituraFichaPainel::origensComNota());
        $this->assertNotContains('vazia', LeituraFichaPainel::origensComNota());
        $this->assertSame(
            "c.origem IN ('calculada', 'externa', 'mista')",
            LeituraFichaPainel::sqlOrigemNota('c')
        );
    }

    public function testFaixasAcompanhamAEscalaDasNotas(): void
    {
        $cem = LeituraFichaPainel::faixas([96, 40, 79]);
        $this->assertSame('90,1–100', $cem[4]['faixa']);
        $this->assertSame(1, $cem[4]['total']);
        $this->assertSame(1, $cem[1]['total']);
        $this->assertSame(100, LeituraFichaPainel::escala([96, 79]));

        $dez = LeituraFichaPainel::faixas([9.6, 6.5, 4.0]);
        $this->assertSame('9,1–10', $dez[4]['faixa']);
        $this->assertSame(1, $dez[4]['total']);
        $this->assertSame(1, $dez[2]['total']);
        $this->assertSame(1, $dez[1]['total']);
        $this->assertSame(10, LeituraFichaPainel::escala([9.6, 6.5]));
    }

    public function testFrequenciaDoDiarioVenceEAFaltaSemAulaNaoViraPercentual(): void
    {
        $comChamada = LeituraFichaPainel::apresentarFrequencia(91.5, [
            'alunos' => 10,
            'faltas' => 40,
            'aulas' => 0,
        ]);
        $this->assertSame(91.5, $comChamada['valor']);
        $this->assertSame('%', $comChamada['sufixo']);

        $this->assertNull(LeituraFichaPainel::percentualPresenca(0, 65));
        $soFalta = LeituraFichaPainel::apresentarFrequencia(null, [
            'alunos' => 2,
            'faltas' => 65,
            'aulas' => 0,
        ]);
        $this->assertSame(32.5, $soFalta['valor']);
        $this->assertSame('', $soFalta['sufixo']);
        $this->assertSame('boletim_faltas', $soFalta['modo']);

        $this->assertSame(80.0, LeituraFichaPainel::percentualPresenca(100, 20));
        $comAulas = LeituraFichaPainel::apresentarFrequencia(null, [
            'alunos' => 2,
            'faltas' => 20,
            'aulas' => 100,
        ]);
        $this->assertSame(80.0, $comAulas['valor']);
        $this->assertSame('%', $comAulas['sufixo']);
        $this->assertSame('boletim_percentual', $comAulas['modo']);
    }
}
