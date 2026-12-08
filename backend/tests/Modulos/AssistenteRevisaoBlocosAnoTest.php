<?php

use PHPUnit\Framework\TestCase;

/**
 * Ref 453: blocos_ids guardam IDs de subevento (eventos_avaliativos), não de eventos_prova.
 * O filtro por ano não pode zerar a revisão ("0 evento(s) marcado(s)").
 */
final class AssistenteRevisaoBlocosAnoTest extends TestCase
{
    public function testWizardResolveAnoViaSubeventoDeEventosAvaliativos(): void
    {
        $src = file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/boletins/Views/admin/boletim/_assistente_wizard.php');
        $this->assertNotFalse($src);

        $this->assertStringContainsString('function anoLetivoDoBlocoId', $src);
        $fn = null;
        if (preg_match('/function anoLetivoDoBlocoId\(id\)\s*\{([\s\S]*?)\n    \}/', $src, $m)) {
            $fn = $m[1];
        }
        $this->assertNotNull($fn, 'anoLetivoDoBlocoId deve existir');
        $this->assertStringContainsString('eventos_avaliativos', $fn);
        $this->assertStringContainsString('subeventos', $fn);
        $this->assertStringContainsString('function blocosIdsDaPecaNoAno', $src);
        $this->assertStringContainsString('anoLetivoDoBlocoId(id)', $src);
    }

    public function testSanitizarNaoDescartaIdDesconhecidoComoForaDoAno(): void
    {
        $src = file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/boletins/Views/admin/boletim/_assistente_wizard.php');
        $this->assertNotFalse($src);
        $fn = null;
        if (preg_match('/function blocosIdsDaPecaNoAno\(opts\)\s*\{([\s\S]*?)\n    \}/', $src, $m)) {
            $fn = $m[1];
        }
        $this->assertNotNull($fn);
        // Se o ID não estiver no catálogo, manter (ea === null → true).
        $this->assertStringContainsString('ea === null', $fn);
        $this->assertDoesNotMatchRegularExpression('/if\s*\(\s*!ev\s*\)\s*return\s+false/', $fn);
    }
}
