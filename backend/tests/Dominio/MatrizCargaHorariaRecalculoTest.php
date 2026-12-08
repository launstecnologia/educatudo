<?php

use PHPUnit\Framework\TestCase;

/**
 * ITEM 3 — CH da matriz deve recalcular em input/change (delegation),
 * não só ao adicionar linha (oninput inline falha sob CSP).
 */
final class MatrizCargaHorariaRecalculoTest extends TestCase
{
    public function testViewLigaRecalculoPorDelegacaoDeEventos(): void
    {
        $src = file_get_contents(
            dirname(__DIR__, 2) . '/app/Dominio/Escola/Views/admin/matrizes-curriculares/index.php'
        );
        $this->assertNotFalse($src);
        $this->assertStringContainsString('matrizLigarRecalculoCarga', $src);
        $this->assertStringContainsString("addEventListener('input'", $src);
        $this->assertStringContainsString("addEventListener('change'", $src);
        $this->assertStringContainsString('matriz-aulas-semana', $src);
        // Não depender de oninput inline (bloqueado por CSP).
        $this->assertDoesNotMatchRegularExpression(
            '/matriz-aulas-semana[^>]*oninput\\s*=/',
            $src
        );
    }

    public function testTotalContaFilhosSemDuplicarCabecalhoDeArea(): void
    {
        $src = file_get_contents(
            dirname(__DIR__, 2) . '/app/Dominio/Escola/Views/admin/matrizes-curriculares/index.php'
        );
        $this->assertStringContainsString('.matriz-componente-row:not(.matriz-filho-row)', $src);
        $this->assertStringContainsString('matriz-filho-row[data-pai-id', $src);
        $this->assertStringContainsString('data-aulas-total', $src);
    }
}
