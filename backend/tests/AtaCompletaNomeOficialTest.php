<?php

namespace Tests;

use App\Modulos\ModelosDocumentos\Services\AtaCompletaTurmaService;
use PHPUnit\Framework\TestCase;

/**
 * Decisão 2 do parecer do Item 1: a ata completa é documento oficial e lê o nome oficial
 * do resultado (rotuloOficialDoCodigo), como os outros documentos. Quem o conselho aprovou
 * recebe a sigla de "Aprovado" (P); "PC" só existirá quando a escola escolher (C5).
 */
class AtaCompletaNomeOficialTest extends TestCase
{
    /** (a) Kamila 2019, aprovada pelo conselho, na ata homologada. */
    public function testAprovadoPeloConselhoSaiComoAprovado(): void
    {
        $this->assertSame('P', AtaCompletaTurmaService::codigoResultado([
            'aluno' => ['id' => 6770],
            'situacao' => 'aprovado_conselho',
            'status' => 'homologado',
        ]));
    }

    /** (b) As outras siglas não mudam (bimestral, retido, transferido, aprovado após RF). */
    public function testOutrasSiglasNaoMudam(): void
    {
        $this->assertSame('R', AtaCompletaTurmaService::codigoResultado(['situacao' => 'reprovado_rendimento', 'status' => 'homologado']));
        $this->assertSame('TR', AtaCompletaTurmaService::codigoResultado(['situacao' => 'transferido', 'status' => 'homologado']));
        $this->assertSame('P', AtaCompletaTurmaService::codigoResultado(['situacao' => 'aprovado_recuperacao', 'status' => 'homologado']));
    }

    public function testLegendaSemPromovidoPeloConselho(): void
    {
        $this->assertStringNotContainsString('PC', AtaCompletaTurmaService::legendaResultados());
        $this->assertStringContainsString('(P) PROMOVIDO', AtaCompletaTurmaService::legendaResultados());
    }
}
