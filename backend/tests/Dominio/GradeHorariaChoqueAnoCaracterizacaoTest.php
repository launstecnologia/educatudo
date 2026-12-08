<?php

use PHPUnit\Framework\TestCase;

/**
 * Preview da importação da grade deve usar GradeHorariaChoqueService
 * (respeita ano letivo). Não pode voltar o marcarChoquesGrade sem filtro de ano.
 */
final class GradeHorariaChoqueAnoCaracterizacaoTest extends TestCase
{
    public function testPreviewImagemUsaServiceDeChoque(): void
    {
        $src = file_get_contents(dirname(__DIR__, 2) . '/app/Infra/Services/AIJobService.php');
        $this->assertNotFalse($src);
        $this->assertStringContainsString('GradeHorariaChoqueService', $src);
        $this->assertStringNotContainsString('function marcarChoquesGrade', $src);
    }

    public function testPreviewExcelUsaServiceDeChoque(): void
    {
        $src = file_get_contents(
            dirname(__DIR__, 2) . '/app/Dominio/Escola/Services/ImportacaoGradeHorariaPlanilha.php'
        );
        $this->assertNotFalse($src);
        $this->assertStringContainsString('GradeHorariaChoqueService', $src);
        $this->assertStringContainsString('marcarChoquesPreview', $src);
    }

    public function testManualUsaServiceDeChoque(): void
    {
        $src = file_get_contents(
            dirname(__DIR__, 2) . '/app/Dominio/Escola/Controllers/GradeHorariaController.php'
        );
        $this->assertNotFalse($src);
        $this->assertStringContainsString('GradeHorariaChoqueService', $src);
        $this->assertStringNotContainsString('private function mensagemChoqueHorario', $src);
    }

    public function testServiceUnificadoExiste(): void
    {
        $path = dirname(__DIR__, 2) . '/app/Dominio/Escola/Services/GradeHorariaChoqueService.php';
        $this->assertFileExists($path);
    }
}
