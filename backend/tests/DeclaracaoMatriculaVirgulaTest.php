<?php

use App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService;
use PHPUnit\Framework\TestCase;

/**
 * Alice sem CPF: o HTML final não pode ficar "RA IMP… ," com espaço antes da vírgula.
 */
class DeclaracaoMatriculaVirgulaTest extends TestCase
{
    private function omitir(string $html): string
    {
        $svc = (new ReflectionClass(ModeloDocumentoService::class))->newInstanceWithoutConstructor();
        $m = new ReflectionMethod(ModeloDocumentoService::class, 'omitirCpfVazio');

        return (string) $m->invoke($svc, $html);
    }

    private function limparHtmlFinal(string $html): string
    {
        $svc = (new ReflectionClass(ModeloDocumentoService::class))->newInstanceWithoutConstructor();
        $m = new ReflectionMethod(ModeloDocumentoService::class, 'limparPontuacaoAposPlaceholders');

        return (string) $m->invoke($svc, $html);
    }

    public function testRaSemCpfNaoDeixaEspacoAntesDaVirgula(): void
    {
        // Modelo típico: "{{aluno_ra}} {{aluno_cpf}}, está" → CPF vazio deixa espaço.
        $corpo = 'do RA IMP261207002 , está regularmente matriculado(a)';
        $limpo = $this->limparHtmlFinal($this->omitir($corpo));
        $this->assertStringContainsString('IMP261207002, está', $limpo);
        $this->assertStringNotContainsString(' ,', $limpo);
        $this->assertStringNotContainsString("\xC2\xA0,", $limpo);
    }

    public function testNbspEQuebraDeLinhaAntesDaVirgula(): void
    {
        $casos = [
            'do RA IMP261207002&nbsp;, está',
            "do RA IMP261207002\n, está",
            'do RA IMP261207002</span> , está',
            'do RA IMP261207002<span></span> , está',
        ];
        foreach ($casos as $html) {
            $limpo = $this->limparHtmlFinal($this->omitir($html));
            $this->assertStringContainsString('IMP261207002', $limpo, $html);
            $this->assertMatchesRegularExpression('/IMP261207002(?:<\/span>|<span><\/span>)*?, está/', $limpo, $html);
            $this->assertStringNotContainsString(' ,', preg_replace('/<[^>]+>/', '', $limpo) ?? $limpo, $html);
        }
    }

    /**
     * Caso real da Alice: espaço (ou nbsp) fica DENTRO do <strong> do RA,
     * antes do </strong>, e a vírgula vem logo depois — "002 </strong>,".
     */
    public function testEspacoDentroDeStrongAntesDaVirgula(): void
    {
        $casos = [
            'portador(a) do RA <strong>IMP261207002 </strong>, está regularmente',
            'portador(a) do RA <strong>IMP261207002&nbsp;</strong>, está regularmente',
            'portador(a) do RA <strong>IMP261207002</strong> , está regularmente',
            'portador(a) do RA <b>IMP261207002 </b> , está regularmente',
        ];
        foreach ($casos as $html) {
            $limpo = $this->limparHtmlFinal($this->omitir($html));
            $texto = html_entity_decode(strip_tags($limpo), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $texto = preg_replace('/\s+/u', ' ', $texto) ?? $texto;
            $this->assertStringContainsString('IMP261207002, está', $texto, $html);
            $this->assertStringNotContainsString(' ,', $texto, $html);
            $this->assertStringNotContainsString("\xC2\xA0,", $limpo, $html);
            // Não pode deixar <strong>/<b> aberto sem fechar.
            if (preg_match_all('/<(strong|b)\b/i', $limpo, $abertas)) {
                foreach ($abertas[1] as $tag) {
                    $this->assertMatchesRegularExpression(
                        '/<' . preg_quote($tag, '/') . '\b[^>]*>[\s\S]*?<\/' . preg_quote($tag, '/') . '>/i',
                        $limpo,
                        'Tag <' . $tag . '> ficou aberta em: ' . $html
                    );
                }
            }
        }
    }
}
