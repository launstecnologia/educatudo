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
}
