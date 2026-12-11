<?php

namespace Tests;

use PHPUnit\Framework\TestCase;

/**
 * Teste de usabilidade da jornada da prova (11/12/2026, Colégio Educa, evento REF #221).
 *
 * Cada teste trava um ajuste da lista: o que a tela manda ao servidor, o que ela mostra e o
 * diálogo único da plataforma (EducaDialogo) no lugar de confirm/alert/prompt nativos.
 */
class JornadaProvaUsabilidadeTest extends TestCase
{
    private function arquivo(string $relativo): string
    {
        $caminho = dirname(__DIR__) . '/' . $relativo;
        $this->assertFileExists($caminho);

        return (string) file_get_contents($caminho);
    }

    /** Corpo JS de uma função nomeada de uma view (do "function nome(" até a chave que fecha). */
    private function funcaoJs(string $codigo, string $nome): string
    {
        $ini = strpos($codigo, 'function ' . $nome . '(');
        $this->assertNotFalse($ini, "função {$nome} não encontrada");
        $abre = strpos($codigo, '{', $ini);
        $nivel = 0;
        for ($i = $abre, $n = strlen($codigo); $i < $n; $i++) {
            if ($codigo[$i] === '{') {
                $nivel++;
            } elseif ($codigo[$i] === '}') {
                $nivel--;
                if ($nivel === 0) {
                    return substr($codigo, $ini, $i - $ini + 1);
                }
            }
        }
        $this->fail("função {$nome} sem fim");
    }

    // ── Reprovar prova ──────────────────────────────────────────────────────

    public function testReprovarNaTelaDoBlocoPedeEEnviaOMotivo(): void
    {
        $view = $this->arquivo('app/Modulos/provas/Views/admin/blocks/manage.php');
        $js = $this->funcaoJs($view, 'reprovarProva');

        $this->assertStringContainsString('EducaDialogo.pedirTexto', $js, 'a tela tem que pedir o motivo');
        $this->assertStringContainsString('obrigatorio: true', $js);
        $this->assertStringContainsString('motivo_reprovacao: motivo', $js, 'o motivo tem que ir no corpo do POST');
    }

    public function testControllerContinuaExigindoMotivoNoMesmoCampo(): void
    {
        $controller = $this->arquivo('app/Modulos/provas/Controllers/ExamController.php');

        $this->assertStringContainsString("\$input['motivo_reprovacao']", $controller);
        $this->assertStringContainsString('O motivo da reprovação é obrigatório.', $controller);
    }

    public function testEditorDoProfessorMostraOMotivoDaReprovacao(): void
    {
        $view = $this->arquivo('app/Modulos/provas/Views/professor/edit.php');

        $this->assertMatchesRegularExpression("/status'\\] \\?\\? ''\\) === 'reprovada' && !empty\\(\\\$prova\\['motivo_reprovacao'\\]\\)/", $view);
        $this->assertStringContainsString("htmlspecialchars(\$prova['motivo_reprovacao'])", $view);
    }

    // ── Imagem embutida na questão do banco ─────────────────────────────────

    private const PNG_1PX = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    public function testFiguraEmbutidaDaQuestaoDoBancoApareceNaProva(): void
    {
        // (a) Questão 95108 (FUVEST 2018, heredogramas): figuras em data URI no meio do texto.
        $enunciado = '<p>Os heredogramas representam quatro famílias, em que ocorrem pessoas com surdez '
            . '<img src="' . self::PNG_1PX . '" width="58" height="19"></p>'
            . '<p style="text-align:center;"><img src="' . self::PNG_1PX . '" width="171" height="192"></p>'
            . '<p>A(s) família(s) em que o padrão de herança permite afastar a possibilidade...</p>';

        $importado = \App\Utils\HtmlSanitizer::cleanEnunciadoWithImages($enunciado);
        $exibido = \App\Core\LayoutHelper::renderEnunciadoProva($importado);

        $this->assertSame(2, substr_count($exibido, '<img src="data:image/png;base64,'), $exibido);
    }

    public function testFiguraEmbutidaEmOutroFormatoEFiltrosDeSeguranca(): void
    {
        // (b) JPEG numa alternativa; SVG e javascript: continuam fora.
        $jpeg = 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBD';
        $html = '<p>Alternativa <img src="' . $jpeg . '"></p>'
            . '<p><img src="data:image/svg+xml;base64,PHN2Zy8+"></p>'
            . '<p><img src="javascript:alert(1)"></p>';

        $exibido = \App\Core\LayoutHelper::renderEnunciadoProva($html);

        $this->assertStringContainsString('<img src="' . $jpeg . '"', $exibido);
        $this->assertStringNotContainsString('svg+xml', $exibido);
        $this->assertStringNotContainsString('javascript:', $exibido);
        $this->assertTrue(\App\Utils\HtmlSanitizer::dataUriImagemRaster('data:image/webp;base64,UklGR'));
        $this->assertFalse(\App\Utils\HtmlSanitizer::dataUriImagemRaster('data:text/html;base64,PGI+'));
    }

    // ── Diálogo único ───────────────────────────────────────────────────────

    public function testDialogoUnicoOfereceConfirmarAvisarEPedirTextoComEsc(): void
    {
        $js = $this->arquivo('public/static/js/csp-event-delegation.js');

        $this->assertStringContainsString('window.EducaDialogo = {', $js);
        foreach (['confirmar:', 'avisar:', 'pedirTexto:'] as $metodo) {
            $this->assertStringContainsString($metodo, $js);
        }
        $this->assertStringContainsString("ev.key === 'Escape'", $js);
        $this->assertStringContainsString('educaAvisoPendente', $js, 'aviso seguido de reload não pode sumir');
    }

    /**
     * @dataProvider telasDaJornada
     */
    public function testTelasDaJornadaNaoUsamDialogoNativo(string $relativo): void
    {
        $codigo = $this->arquivo($relativo);
        preg_match_all('/<script\b(?![^>]*\bsrc=)[^>]*>(.*?)<\/script>/si', $codigo, $m);
        $js = implode("\n", $m[1]);
        $js = preg_replace('#//[^\n]*#', '', $js);

        $this->assertDoesNotMatchRegularExpression('/(?<![.\w$])(confirm|alert|prompt)\s*\(/', (string) $js, $relativo);
    }

    public static function telasDaJornada(): array
    {
        return [
            'bloco da coordenação' => ['app/Modulos/provas/Views/admin/blocks/manage.php'],
        ];
    }
}
