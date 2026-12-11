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

    // ── Gabarito na transcrição ─────────────────────────────────────────────

    private function transcricao(): \App\Modulos\provas\Services\TranscricaoQuestaoArquivoService
    {
        return (new \ReflectionClass(\App\Modulos\provas\Services\TranscricaoQuestaoArquivoService::class))
            ->newInstanceWithoutConstructor();
    }

    private function questao(int $numero, int $alternativas = 5): array
    {
        $alts = [];
        for ($i = 0; $i < $alternativas; $i++) {
            $alts[] = ['texto' => 'opção ' . chr(65 + $i), 'correta' => 0, 'ordem' => $i];
        }

        return ['numero' => $numero, 'enunciado' => 'Questão ' . $numero, 'tipo' => 'multipla_escolha', 'alternativas' => $alts];
    }

    private function letraMarcada(array $questao): string
    {
        foreach ($questao['alternativas'] as $i => $a) {
            if (!empty($a['correta'])) {
                return chr(65 + $i);
            }
        }

        return '';
    }

    public function testTranscricaoCasaOGabaritoPeloNumeroImpressoDaQuestao(): void
    {
        // (a) A imagem do teste: questões 4 e 5 da prova original e "Gabarito: 4-B, 5-C".
        $texto = "4. Qual organela realiza a fotossíntese?\nA) ...\n5. Qual é a função da mitocôndria?\nA) ...\nGabarito: 4-B, 5-C";
        $saida = $this->transcricao()->aplicarGabaritoCompacto($texto, [$this->questao(4), $this->questao(5)]);

        $this->assertSame(['B', 'C'], array_map([$this, 'letraMarcada'], $saida));
    }

    public function testTranscricaoSemNumeracaoLidaUsaAOrdemDaChaveENaoConfundeArtigo(): void
    {
        $servico = $this->transcricao();
        // (b) Numeração não lida (0) e chave da 11 à 13 numa folha à parte, com formatos variados.
        $texto = "GABARITO\n11. C\n12) a\n13 – E\n";
        $saida = $servico->aplicarGabaritoCompacto($texto, [$this->questao(0), $this->questao(0), $this->questao(0)]);
        $this->assertSame(['C', 'A', 'E'], array_map([$this, 'letraMarcada'], $saida));

        // "A" artigo no começo do enunciado não é resposta.
        $this->assertSame([], $servico->gabaritoCompacto("Marque no gabarito.\n1. A fotossíntese ocorre\n2. A respiração"));
        // Questão dissertativa ou letra que não existe fica sem marcação.
        $saida = $servico->aplicarGabaritoCompacto('Gabarito: 1-E', [$this->questao(1, 4)]);
        $this->assertSame('', $this->letraMarcada($saida[0]));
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
