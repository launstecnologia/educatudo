<?php

use App\Modulos\EducaMail\Services\DescadastroService;
use App\Modulos\EducaMail\Services\EducaMailService;
use App\Modulos\EducaMail\Services\FilaService;
use App\Modulos\EducaMail\Services\LogsOciService;
use App\Modulos\EducaMail\Services\ModeloService;
use App\Modulos\EducaMail\Services\VerificadorDns;
use App\Modulos\EducaMail\Suporte\Cofre;
use App\Modulos\EducaMail\Suporte\DestinoSmtpSeguro;
use App\Modulos\EducaMail\Suporte\ResolvedorDns;
use App\Modulos\EducaMail\Suporte\Sanitizador;
use App\Modulos\EducaMail\Suporte\ValidadorEmail;
use App\Modulos\EducaMail\Transporte\MensagemPronta;
use App\Modulos\EducaMail\Transporte\MontadorMime;
use PHPUnit\Framework\TestCase;

final class EducaMailSegurancaTest extends TestCase
{
    protected function setUp(): void
    {
        Cofre::definirChaveParaTeste(str_repeat('k', 32));
    }

    protected function tearDown(): void
    {
        Cofre::definirChaveParaTeste(null);
    }

    public function testSsrfRecusaIpsInternosEmIpv4EIpv6(): void
    {
        foreach (['127.0.0.1', '10.0.0.5', '172.16.1.1', '192.168.0.10', '169.254.169.254', '100.64.0.1', '0.0.0.0', '::1', 'fe80::1', 'fd00::1', '::ffff:127.0.0.1', '::ffff:10.0.0.1', '64:ff9b::a9fe:a9fe', 'ff02::1', '2001:db8::1'] as $ip) {
            self::assertFalse(DestinoSmtpSeguro::ipPublico($ip), $ip);
        }
        foreach (['8.8.8.8', '200.147.67.142', '2607:f8b0:4004:c07::6c'] as $ip) {
            self::assertTrue(DestinoSmtpSeguro::ipPublico($ip), $ip);
        }
    }

    public function testSsrfComDnsQueMisturaIpPublicoEPrivadoERecusado(): void
    {
        $destino = new DestinoSmtpSeguro($this->dns(['smtp.escola.com.br' => ['200.147.67.142', '10.0.0.7']]));
        $this->expectException(InvalidArgumentException::class);
        $destino->validar('smtp.escola.com.br', 587);
    }

    public function testSsrfFixaIpResolvidoUmaVez(): void
    {
        $dns = $this->dns(['smtp.escola.com.br' => ['200.147.67.142']]);
        $r = (new DestinoSmtpSeguro($dns))->validar('SMTP.Escola.com.br', 465);
        self::assertSame(['host' => 'smtp.escola.com.br', 'ip' => '200.147.67.142', 'porta' => 465], $r);
        self::assertSame(1, $dns->consultas);
    }

    public function testSsrfRecusaPortaForaDaListaEIpLiteral(): void
    {
        $destino = new DestinoSmtpSeguro($this->dns(['smtp.escola.com.br' => ['200.147.67.142']]));
        foreach ([[ 'smtp.escola.com.br', 25], ['smtp.escola.com.br', 6379], ['200.147.67.142', 587], ['localhost', 587]] as [$host, $porta]) {
            try {
                $destino->validar($host, $porta);
                self::fail("aceitou $host:$porta");
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testValidadorRecusaInjecaoDeCabecalho(): void
    {
        self::assertFalse(ValidadorEmail::endereco("a@b.com\r\nBcc: x@y.com"));
        self::assertFalse(ValidadorEmail::textoCabecalho("Assunto\nBcc: x@y.com"));
        self::assertTrue(ValidadorEmail::endereco('responsavel@escola.com.br'));
        self::assertFalse(ValidadorEmail::endereco('a@localhost'));
        self::assertTrue(ValidadorEmail::pertenceAoDominio('Financeiro@Escola.com.br', 'escola.com.br'));
        self::assertFalse(ValidadorEmail::pertenceAoDominio('x@malescola.com.br', 'escola.com.br'));
        self::assertFalse(ValidadorEmail::slug('a..b'));
        self::assertTrue(ValidadorEmail::slug('colegio-sao-jose'));
    }

    public function testMimeRecusaCrlfEMontaCabecalhos(): void
    {
        $m = new MensagemPronta('em-1-9-aaaaaaaaaaaa@escola.com.br', 'contato@escola.com.br', 'Escola São José', [['email' => 'pai@exemplo.com', 'nome' => 'José']],
            'Reunião de pais', '<p>Olá</p>', 'Olá', 'secretaria@escola.com.br', ['List-Unsubscribe' => '<https://e.exemplo/x>']);
        $mime = MontadorMime::gerar($m);
        self::assertStringContainsString('Message-ID: <em-1-9-aaaaaaaaaaaa@escola.com.br>', $mime);
        self::assertStringContainsString('Reply-To: secretaria@escola.com.br', $mime);
        self::assertStringContainsString('List-Unsubscribe: <https://e.exemplo/x>', $mime);
        self::assertStringContainsString('multipart/alternative', $mime);

        $ruim = new MensagemPronta('id@x.com', 'contato@escola.com.br', 'Escola', [['email' => 'pai@exemplo.com']], "Oi\r\nBcc: alvo@x.com", '', 'x');
        $this->expectException(InvalidArgumentException::class);
        MontadorMime::gerar($ruim);
    }

    public function testMimeRecusaCabecalhoForaDaListaPermitida(): void
    {
        $m = new MensagemPronta('id@x.com', 'contato@escola.com.br', 'Escola', [['email' => 'pai@exemplo.com']], 'Oi', '', 'x', null, ['Bcc' => 'alvo@x.com']);
        $this->expectException(InvalidArgumentException::class);
        MontadorMime::gerar($m);
    }

    public function testModeloEscapaVariaveisEFiltraUrls(): void
    {
        $html = ModeloService::substituir('<p>{{nome}}</p><a href="{{link_url}}">x</a>{{segredo}}', [
            'nome' => '<script>alert(1)</script>', 'link_url' => 'javascript:alert(1)', 'segredo' => 'vazou',
        ], ['nome', 'link_url'], 'html');
        self::assertSame('<p>&lt;script&gt;alert(1)&lt;/script&gt;</p><a href="">x</a>', $html);
        self::assertSame('Oi Ana Bcc: x', ModeloService::substituir('Oi {{nome}}', ['nome' => "Ana\r\nBcc: x"], ['nome'], 'texto', true));
        self::assertStringContainsString('https://escola.exemplo/r?a=1&amp;b=2', ModeloService::substituir('{{link_url}}', ['link_url' => 'https://escola.exemplo/r?a=1&b=2'], ['link_url'], 'html'));
    }

    public function testModeloRecusaVariavelDesconhecidaEPurificaHtml(): void
    {
        try {
            ModeloService::validarPlaceholders('Olá {{senha_hash}}', ['nome']);
            self::fail('aceitou variável desconhecida');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
        $limpo = ModeloService::purificar('<p onclick="x()">Olá {{nome}}</p><script>alert(1)</script><a href="{{link_url}}">ir</a><a href="javascript:alert(1)">mal</a><iframe src="https://x"></iframe>');
        self::assertStringNotContainsString('script', $limpo);
        self::assertStringNotContainsString('onclick', $limpo);
        self::assertStringNotContainsString('iframe', $limpo);
        self::assertStringNotContainsString('javascript:', $limpo);
        self::assertStringContainsString('Olá {{nome}}', $limpo);
        self::assertStringContainsString('href="{{link_url}}"', $limpo);
    }

    public function testSanitizadorRemoveSegredos(): void
    {
        $msg = Sanitizador::erro("falha -----BEGIN RSA PRIVATE KEY-----\nMIIabc\n-----END RSA PRIVATE KEY----- Authorization: Signature x password=hunter2 smtp://user:segredo@host " . str_repeat('A', 80));
        self::assertStringNotContainsString('MIIabc', $msg);
        self::assertStringNotContainsString('hunter2', $msg);
        self::assertStringNotContainsString('segredo', $msg);
        self::assertStringNotContainsString(str_repeat('A', 80), $msg);
        self::assertSame('pa***@exemplo.com', Sanitizador::mascararEmail('pai@exemplo.com'));
    }

    public function testCofreCifraEDetectaAdulteracao(): void
    {
        $c = Cofre::cifrar('senha-smtp');
        self::assertNotSame('senha-smtp', $c);
        self::assertSame('senha-smtp', Cofre::decifrar($c));
        $bin = base64_decode($c);
        $bin[strlen($bin) - 1] = chr(ord($bin[strlen($bin) - 1]) ^ 1);
        $this->expectException(RuntimeException::class);
        Cofre::decifrar(base64_encode($bin));
    }

    public function testTokenDeDescadastroAssinado(): void
    {
        $t = DescadastroService::token(12, 345);
        self::assertSame(['escola' => 12, 'mensagem' => 345], DescadastroService::validar($t));
        self::assertNull(DescadastroService::validar('12.346.' . explode('.', $t)[2]));
        self::assertNull(DescadastroService::validar('13.345.' . explode('.', $t)[2]));
        self::assertNull(DescadastroService::validar('lixo'));
        self::assertSame(['List-Unsubscribe' => '<https://e.exemplo/educamail/descadastro/' . $t . '>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'],
            DescadastroService::cabecalhos(DescadastroService::url('https://e.exemplo/', $t)));
    }

    public function testMessageIdAssinadoIdentificaEscola(): void
    {
        $id = FilaService::messageId(7, 991, 'Escola.com.br');
        self::assertMatchesRegularExpression('/^em-7-991-[0-9a-f]{12}@escola\.com\.br$/', $id);
        self::assertSame(['escola' => 7, 'mensagem' => 991], FilaService::lerMessageId('<' . $id . '>'));
        self::assertNull(FilaService::lerMessageId(str_replace('em-7-', 'em-8-', $id)));
    }

    public function testSpfMesclaSemDuplicarRegistro(): void
    {
        self::assertSame('v=spf1 include:rp.oracleemaildelivery.com ~all', VerificadorDns::spfSugerido(null, ['rp.oracleemaildelivery.com']));
        self::assertSame('v=spf1 include:_spf.google.com include:rp.oracleemaildelivery.com ~all', VerificadorDns::spfSugerido('v=spf1 include:_spf.google.com ~all', ['rp.oracleemaildelivery.com']));
        self::assertSame('v=spf1 include:rp.oracleemaildelivery.com -all', VerificadorDns::spfSugerido('v=spf1 include:rp.oracleemaildelivery.com -all', ['rp.oracleemaildelivery.com']));
        $v = new VerificadorDns($this->dns([], ['escola.com.br' => ['v=spf1 a ~all', 'v=spf1 mx ~all']]));
        self::assertFalse($v->spfOk('escola.com.br', ['rp.oracleemaildelivery.com'])['ok']);
    }

    public function testPrecedenciaDeEstadosParaEventosForaDeOrdem(): void
    {
        self::assertTrue(LogsOciService::podeAvancar('accepted', 'relayed'));
        self::assertFalse(LogsOciService::podeAvancar('relayed', 'accepted'));
        self::assertTrue(LogsOciService::podeAvancar('relayed', 'bounced'));
        self::assertTrue(LogsOciService::podeAvancar('unknown', 'accepted'));
        self::assertFalse(LogsOciService::podeAvancar('cancelled', 'accepted'));
        self::assertSame(['soft_bounce', null], LogsOciService::mapear('bounce', 'soft'));
        self::assertSame(['open', null], LogsOciService::mapear('open', ''));
        self::assertSame(['suppressed', 'suppressed'], LogsOciService::mapear('accept', 'Recipient suppressed'));
        self::assertSame(['novidade', null], LogsOciService::mapear('novidade', ''));
    }

    public function testTextoAlternativoDeHtml(): void
    {
        self::assertSame("Olá\nVeja (https://e.exemplo/a)", EducaMailService::textoDeHtml('<style>p{}</style><p>Olá</p><a href="https://e.exemplo/a">Veja</a>'));
    }

    private function dns(array $enderecos, array $txt = []): ResolvedorDns
    {
        return new class($enderecos, $txt) implements ResolvedorDns {
            public int $consultas = 0;

            public function __construct(private array $enderecos, private array $txt)
            {
            }

            public function enderecos(string $host): array
            {
                $this->consultas++;
                return $this->enderecos[$host] ?? [];
            }

            public function txt(string $nome): array
            {
                return $this->txt[$nome] ?? [];
            }

            public function cname(string $nome): array
            {
                return [];
            }
        };
    }
}
