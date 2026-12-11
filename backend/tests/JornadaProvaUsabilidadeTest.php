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
