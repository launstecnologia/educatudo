<?php

namespace Tests\Modulos;

use App\Modulos\Financeiro\Services\MensagemCobrancaService as Msg;
use PHPUnit\Framework\TestCase;

final class MensagemCobrancaServiceTest extends TestCase
{
    public function testTextosPadraoPassamNaPropriaValidacao(): void
    {
        foreach (Msg::TIPOS as $tipo) {
            foreach (Msg::CANAIS as $canal) {
                $padrao = Msg::padrao($tipo, $canal);
                $this->assertNotSame('', $padrao['corpo'], "$tipo/$canal sem texto padrão");
                $this->assertSame([], Msg::validar($tipo, $canal, $padrao['assunto'], $padrao['corpo']), "$tipo/$canal");
                $this->assertSame($canal === 'email', $padrao['assunto'] !== null, "assunto só no e-mail ($tipo)");
            }
        }
    }

    public function testRenderizarEscapaSoNoEmailEDeixaVariavelDesconhecida(): void
    {
        $valores = ['aluno_nome' => 'Ana <b>&</b> Leo', 'valor' => '10,00'];
        $this->assertSame('Ana <b>&</b> Leo deve {inventada}', Msg::renderizar('{aluno_nome} deve {inventada}', $valores, 'whatsapp'));
        $this->assertSame('Ana &lt;b&gt;&amp;&lt;/b&gt; Leo deve {inventada}', Msg::renderizar('{aluno_nome} deve {inventada}', $valores, 'email'));
        $this->assertSame('R$ 10,00', Msg::renderizar('R$ {valor}', $valores, 'sms'));
        $this->assertSame('', Msg::renderizar('{dias_atraso}', [], 'sms'));
    }

    public function testValorRenderizadoNaoViraNovaVariavel(): void
    {
        $this->assertSame('{valor}', Msg::renderizar('{aluno_nome}', ['aluno_nome' => '{valor}', 'valor' => '99'], 'sms'));
    }

    public function testVariaveisDependemDoTipo(): void
    {
        $this->assertSame(['dias_atraso'], Msg::variaveisInvalidas('Oi {aluno_nome}, {dias_atraso} dias', 'lembrete'));
        $this->assertSame([], Msg::variaveisInvalidas('{dias_atraso} {valor_atualizado}', 'cobranca'));
        $this->assertArrayHasKey('linha_digitavel', Msg::variaveisDoTipo('boleto'));
        $this->assertArrayNotHasKey('linha_digitavel', Msg::variaveisDoTipo('cobranca'));
    }

    public function testValidacaoPorCanal(): void
    {
        $this->assertNotSame([], Msg::validar('lembrete', 'email', '', '<p>Oi</p>'), 'e-mail sem assunto');
        $this->assertNotSame([], Msg::validar('lembrete', 'whatsapp', null, '   '), 'texto vazio');
        $this->assertNotSame([], Msg::validar('lembrete', 'whatsapp', null, '{dias_atraso}'), 'variável de outro tipo');
        $longo = str_repeat('a', Msg::LIMITE_SMS + 1);
        $erros = Msg::validar('lembrete', 'sms', null, $longo);
        $this->assertCount(1, $erros);
        $this->assertStringContainsString('SMS', $erros[0]);
        $this->assertSame([], Msg::validar('lembrete', 'sms', null, str_repeat('a', Msg::LIMITE_SMS)));
        $this->assertNotSame([], Msg::validar('invalido', 'sms', null, 'x'));
    }

    public function testEmailHigienizadoMantemFormatacaoELinkComVariavel(): void
    {
        $limpo = Msg::higienizarEmail('<p>Oi <strong>{aluno_nome}</strong></p><p><a href="{link_portal}">Abrir</a></p>');
        $this->assertStringContainsString('<strong>{aluno_nome}</strong>', $limpo);
        $this->assertStringContainsString('href="{link_portal}"', $limpo);
        $this->assertStringContainsString('rel="noopener noreferrer"', $limpo);
        $this->assertSame(
            'https://exemplo.com/pais',
            $this->hrefDe(Msg::renderizar($limpo, ['link_portal' => 'https://exemplo.com/pais'], 'email'))
        );
    }

    public function testEmailHigienizadoRemoveScriptEventosEHrefPerigoso(): void
    {
        $sujo = '<p onclick="x()" style="color:red">Oi</p><script>alert(1)</script><iframe src="//x"></iframe>'
            . '<a href="javascript:alert(1)">clique</a><a href="https://ok.com/a?b=1&c=2" onmouseover="y()">ok</a>'
            . '<div class="x">dentro<img src=x onerror=z()></div><!-- comentario -->';
        $limpo = Msg::higienizarEmail($sujo);
        foreach (['script', 'alert', 'iframe', 'onclick', 'onmouseover', 'onerror', 'style=', 'javascript', '<img', '<div', 'comentario'] as $proibido) {
            $this->assertStringNotContainsString($proibido, $limpo, $proibido);
        }
        $this->assertStringContainsString('<p>Oi</p>', $limpo);
        $this->assertStringContainsString('clique', $limpo, 'texto do link perigoso permanece, sem o link');
        $this->assertStringContainsString('dentro', $limpo, 'tag desconhecida mantém o conteúdo');
        $this->assertStringContainsString('href="https://ok.com/a?b=1&amp;c=2"', $limpo);
    }

    public function testEmailVazioEAcentos(): void
    {
        $this->assertSame('', Msg::higienizarEmail('   '));
        $this->assertStringContainsString('Olá, são João', Msg::higienizarEmail('<p>Olá, são João</p>'));
    }

    public function testTextoSimplesEAssuntoSaemLimpos(): void
    {
        $this->assertSame("a\n\nb", Msg::higienizarTexto("<b>a</b>\r\n\r\n\r\n\r\nb  "));
        $this->assertSame('Olá mundo', Msg::higienizarAssunto("  Olá\n <i>mundo</i> "));
    }

    private function hrefDe(string $html): string
    {
        preg_match('/href="([^"]*)"/', $html, $m);
        return $m[1] ?? '';
    }

    public function testHrefAceitaSoLinkDoPortalComoVariavel(): void
    {
        $this->assertSame('<p><a href="{link_portal}" rel="noopener noreferrer">ir</a></p>', Msg::higienizarEmail('<p><a href="{link_portal}">ir</a></p>'));
        $this->assertSame('<p>ir</p>', Msg::higienizarEmail('<p><a href="{responsavel_nome}">ir</a></p>'));
    }
}
