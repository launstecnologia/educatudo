<?php

use App\Modulos\EducaMail\Oci\AssinadorOci;
use App\Modulos\EducaMail\Oci\ClienteHttp;
use App\Modulos\EducaMail\Oci\ClienteOciEmail;
use App\Modulos\EducaMail\Oci\ClienteOciEnvio;
use App\Modulos\EducaMail\Oci\ClienteOciLogs;
use App\Modulos\EducaMail\Oci\CredencialOci;
use App\Modulos\EducaMail\Oci\ErroOci;
use App\Modulos\EducaMail\Oci\ErroTransporteHttp;
use App\Modulos\EducaMail\Oci\Regioes;
use App\Modulos\EducaMail\Oci\RespostaHttp;
use App\Modulos\EducaMail\Transporte\MensagemPronta;
use App\Modulos\EducaMail\Transporte\ResultadoTransporte;
use App\Modulos\EducaMail\Transporte\TransporteOciHttps;
use PHPUnit\Framework\TestCase;

/**
 * Chave de teste e signing string publicadas em
 * https://docs.oracle.com/en-us/iaas/Content/API/Concepts/signingrequests.htm (seção "Test Values").
 */
final class EducaMailOciTest extends TestCase
{
    private const CHAVE_PRIVADA = "-----BEGIN RSA PRIVATE KEY-----\nMIICXgIBAAKBgQDCFENGw33yGihy92pDjZQhl0C36rPJj+CvfSC8+q28hxA161QF\nNUd13wuCTUcq0Qd2qsBe/2hFyc2DCJJg0h1L78+6Z4UMR7EOcpfdUE9Hf3m/hs+F\nUR45uBJeDK1HSFHD8bHKD6kv8FPGfJTotc+2xjJwoYi+1hqp1fIekaxsyQIDAQAB\nAoGBAJR8ZkCUvx5kzv+utdl7T5MnordT1TvoXXJGXK7ZZ+UuvMNUCdN2QPc4sBiA\nQWvLw1cSKt5DsKZ8UETpYPy8pPYnnDEz2dDYiaew9+xEpubyeW2oH4Zx71wqBtOK\nkqwrXa/pzdpiucRRjk6vE6YY7EBBs/g7uanVpGibOVAEsqH1AkEA7DkjVH28WDUg\nf1nqvfn2Kj6CT7nIcE3jGJsZZ7zlZmBmHFDONMLUrXR/Zm3pR5m0tCmBqa5RK95u\n412jt1dPIwJBANJT3v8pnkth48bQo/fKel6uEYyboRtA5/uHuHkZ6FQF7OUkGogc\nmSJluOdc5t6hI1VsLn0QZEjQZMEOWr+wKSMCQQCC4kXJEsHAve77oP6HtG/IiEn7\nkpyUXRNvFsDE0czpJJBvL/aRFUJxuRK91jhjC68sA7NsKMGg5OXb5I5Jj36xAkEA\ngIT7aFOYBFwGgQAQkWNKLvySgKbAZRTeLBacpHMuQdl1DfdntvAyqpAZ0lY0RKmW\nG6aFKaqQfOXKCyWoUiVknQJAXrlgySFci/2ueKlIE1QqIiLSZ8V8OlpFLRnb1pzI\n7U1yQXnTAEFYM560yJlzUpOb1V4cScGd365tiSMvxLOvTA==\n-----END RSA PRIVATE KEY-----\n";
    private const CHAVE_PUBLICA = "-----BEGIN PUBLIC KEY-----\nMIGfMA0GCSqGSIb3DQEBAQUAA4GNADCBiQKBgQDCFENGw33yGihy92pDjZQhl0C3\n6rPJj+CvfSC8+q28hxA161QFNUd13wuCTUcq0Qd2qsBe/2hFyc2DCJJg0h1L78+6\nZ4UMR7EOcpfdUE9Hf3m/hs+FUR45uBJeDK1HSFHD8bHKD6kv8FPGfJTotc+2xjJw\noYi+1hqp1fIekaxsyQIDAQAB\n-----END PUBLIC KEY-----\n";

    private function credencial(string $regiao = 'sa-saopaulo-1'): CredencialOci
    {
        return new CredencialOci('ocid1.tenancy.oc1..aaaa', 'ocid1.user.oc1..bbbb', '20:3b:97:13:55:1c:5b:0d:d3:37:d8:50:4e:c5:3a:34', self::CHAVE_PRIVADA, $regiao, 'ocid1.compartment.oc1..cccc');
    }

    public function testSigningStringGetIgualAoExemploOficial(): void
    {
        $url = 'https://iaas.us-phoenix-1.oraclecloud.com/20160918/instances?availabilityDomain=Pjwf%3A%20PHX-AD-1&compartmentId=ocid1.compartment.oc1..aaaaaaaam3we6vgnherjq5q2idnccdflvjsnog7mlr6rtdb25gilchfeyjxa&displayName=TeamXInstances&volumeId=ocid1.volume.oc1.phx.abyhqljrgvttnlx73nmrwfaux7kcvzfs3s66izvxf2h4lgvyndsdsnoiwr5q';
        $headers = (new AssinadorOci($this->credencial()))->assinar('GET', $url, ['date' => 'Thu, 05 Jan 2014 21:31:40 GMT']);
        $esperado = "date: Thu, 05 Jan 2014 21:31:40 GMT\n"
            . "(request-target): get /20160918/instances?availabilityDomain=Pjwf%3A%20PHX-AD-1&compartmentId=ocid1.compartment.oc1..aaaaaaaam3we6vgnherjq5q2idnccdflvjsnog7mlr6rtdb25gilchfeyjxa&displayName=TeamXInstances&volumeId=ocid1.volume.oc1.phx.abyhqljrgvttnlx73nmrwfaux7kcvzfs3s66izvxf2h4lgvyndsdsnoiwr5q\n"
            . 'host: iaas.us-phoenix-1.oraclecloud.com';
        $texto = AssinadorOci::stringAssinatura('get', parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY), $headers, ['date', '(request-target)', 'host']);
        self::assertSame($esperado, $texto);

        preg_match('/headers="([^"]+)",signature="([^"]+)"/', $headers['authorization'], $m);
        self::assertSame('date (request-target) host', $m[1]);
        self::assertSame(1, openssl_verify($esperado, base64_decode($m[2]), self::CHAVE_PUBLICA, OPENSSL_ALGO_SHA256));
        self::assertStringContainsString('keyId="ocid1.tenancy.oc1..aaaa/ocid1.user.oc1..bbbb/20:3b:97:13:55:1c:5b:0d:d3:37:d8:50:4e:c5:3a:34"', $headers['authorization']);
        self::assertStringContainsString('algorithm="rsa-sha256"', $headers['authorization']);
        self::assertStringNotContainsString('Bearer', $headers['authorization']);
    }

    public function testPostAssinaCorpoComSha256EContentLength(): void
    {
        $corpo = '{"compartmentId":"ocid1.compartment.oc1..x"}';
        $h = (new AssinadorOci($this->credencial()))->assinar('POST', 'https://iaas.us-phoenix-1.oraclecloud.com/20160918/volumeAttachments', ['date' => 'Thu, 05 Jan 2014 21:31:40 GMT'], $corpo);
        self::assertSame(base64_encode(hash('sha256', $corpo, true)), $h['x-content-sha256']);
        self::assertSame((string) strlen($corpo), $h['content-length']);
        self::assertSame('application/json', $h['content-type']);
        preg_match('/headers="([^"]+)",signature="([^"]+)"/', $h['authorization'], $m);
        self::assertSame('date (request-target) host content-length content-type x-content-sha256', $m[1]);
        $texto = "date: Thu, 05 Jan 2014 21:31:40 GMT\n(request-target): post /20160918/volumeAttachments\nhost: iaas.us-phoenix-1.oraclecloud.com\n"
            . 'content-length: ' . strlen($corpo) . "\ncontent-type: application/json\nx-content-sha256: " . $h['x-content-sha256'];
        self::assertSame(1, openssl_verify($texto, base64_decode($m[2]), self::CHAVE_PUBLICA, OPENSSL_ALGO_SHA256));
    }

    public function testCorpoVazioEmPostTambemAssinaHash(): void
    {
        $h = (new AssinadorOci($this->credencial()))->assinar('POST', 'https://x.oraclecloud.com/a', []);
        self::assertSame('47DEQpj8HBSa+/TImW+5JCeuQeRkm5NMpJWZG3hSuFU=', $h['x-content-sha256']);
        self::assertSame('0', $h['content-length']);
    }

    public function testRecusaHttpSemTls(): void
    {
        $this->expectException(RuntimeException::class);
        (new AssinadorOci($this->credencial()))->assinar('GET', 'http://ctrl.email.sa-saopaulo-1.oci.oraclecloud.com/x', []);
    }

    public function testFingerprintDaChaveOficial(): void
    {
        $fp = AssinadorOci::fingerprint(self::CHAVE_PRIVADA);
        $der = base64_decode(preg_replace('/-----[^-]+-----|\s/', '', self::CHAVE_PUBLICA));
        self::assertSame(implode(':', str_split(md5($der), 2)), $fp);
    }

    public function testEndpointsESpfPorRegiao(): void
    {
        self::assertSame('https://ctrl.email.sa-saopaulo-1.oci.oraclecloud.com/20170907', Regioes::controle('sa-saopaulo-1'));
        self::assertSame('https://cell0.submit.email.sa-saopaulo-1.oci.oraclecloud.com/20220926', Regioes::envio('sa-saopaulo-1'));
        self::assertSame('https://cell1.submit.email.sa-saopaulo-1.oci.oraclecloud.com/20220926', Regioes::envio('sa-saopaulo-1', 'cell1.submit.email.sa-saopaulo-1.oci.oraclecloud.com'));
        self::assertSame('https://logging.sa-saopaulo-1.oci.oraclecloud.com/20190909', Regioes::logs('sa-saopaulo-1'));
        self::assertSame(['rp.oracleemaildelivery.com'], Regioes::includesSpf('sa-vinhedo-1'));
        self::assertSame(['eu.rp.oracleemaildelivery.com'], Regioes::includesSpf('eu-frankfurt-1'));
        self::assertSame(['ap.rp.oracleemaildelivery.com'], Regioes::includesSpf('ap-tokyo-1'));
        self::assertCount(3, Regioes::includesSpf('me-dubai-1'));
    }

    public function testEndpointConfiguradoForaDaOracleERecusado(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Regioes::envio('sa-saopaulo-1', 'evil.example.com');
    }

    public function testRetryEm429ComJitterESemRetryEm400(): void
    {
        $http = new HttpRoteirizado([
            new RespostaHttp(429, [], '{"code":"TooManyRequests","message":"slow"}'),
            new RespostaHttp(200, ['opc-request-id' => 'r1'], '{"compartmentId":"c","httpSubmitEndpoint":"h","smtpSubmitEndpoint":"s"}'),
        ]);
        $esperas = [];
        $cliente = new ClienteOciEmail($this->credencial(), $http, 5, 3, function (int $ms) use (&$esperas) { $esperas[] = $ms; });
        self::assertSame('h', $cliente->configuracao()['httpSubmitEndpoint']);
        self::assertCount(2, $http->pedidos);
        self::assertCount(1, $esperas);
        self::assertGreaterThanOrEqual(500, $esperas[0]);
        self::assertStringStartsWith('https://ctrl.email.sa-saopaulo-1.oci.oraclecloud.com/20170907/configuration?compartmentId=ocid1.compartment.oc1..cccc', $http->pedidos[0]['url']);

        $http = new HttpRoteirizado([new RespostaHttp(400, ['opc-request-id' => 'abc'], '{"code":"InvalidParameter","message":"ruim"}')]);
        $cliente = new ClienteOciEmail($this->credencial(), $http, 5, 3, fn() => null);
        try {
            $cliente->obterDominio('ocid1.emaildomain.oc1..x');
            self::fail('esperava ErroOci');
        } catch (ErroOci $e) {
            self::assertSame(400, $e->status);
            self::assertSame('InvalidParameter', $e->codigoOci);
            self::assertStringContainsString('abc', $e->resumo());
        }
        self::assertCount(1, $http->pedidos);
    }

    public function testCriacaoUsaRetryTokenEstavelEPaginacao(): void
    {
        $http = new HttpRoteirizado([new RespostaHttp(200, ['opc-work-request-id' => 'wr1'], '{"id":"ocid1.emaildomain.oc1..d","lifecycleState":"CREATING"}')]);
        $cliente = new ClienteOciEmail($this->credencial(), $http, 5, 1);
        [$d, $wr] = $cliente->criarDominio('escola.com.br', 'x');
        self::assertSame('wr1', $wr);
        self::assertSame(ClienteOciEmail::tokenRetry('dominio', 'escola.com.br'), $http->pedidos[0]['headers']['opc-retry-token']);
        self::assertSame(['name' => 'escola.com.br', 'compartmentId' => 'ocid1.compartment.oc1..cccc', 'description' => 'x'], json_decode($http->pedidos[0]['corpo'], true));

        $http = new HttpRoteirizado([
            new RespostaHttp(200, ['opc-next-page' => 'p2'], '[{"id":"s1","emailAddress":"a@x.com"}]'),
            new RespostaHttp(200, [], '[{"id":"s2","emailAddress":"b@x.com"}]'),
        ]);
        $lista = (new ClienteOciEmail($this->credencial(), $http, 5, 1))->listarRemetentes();
        self::assertSame(['s1', 's2'], array_column($lista, 'id'));
        self::assertStringContainsString('page=p2', $http->pedidos[1]['url']);
    }

    public function testSubmitEmailContratoEResultado(): void
    {
        $http = new HttpRoteirizado([new RespostaHttp(200, [], '{"messageId":"m@x","envelopeId":"env-1","suppressedRecipients":[]}')]);
        $cliente = new ClienteOciEnvio($this->credencial(), $http, 5, 1);
        $r = (new TransporteOciHttps($cliente))->enviar($this->mensagem());
        self::assertSame(ResultadoTransporte::ACEITO, $r->tipo);
        self::assertSame('env-1', $r->idProvedor);
        $p = $http->pedidos[0];
        self::assertSame('https://cell0.submit.email.sa-saopaulo-1.oci.oraclecloud.com/20220926/actions/submitEmail', $p['url']);
        $json = json_decode($p['corpo'], true);
        self::assertSame('em-1-2-abc@escola.com.br', $json['messageId']);
        self::assertSame(['email' => 'contato@escola.com.br', 'name' => 'Escola'], $json['sender']['senderAddress']);
        self::assertSame('ocid1.compartment.oc1..cccc', $json['sender']['compartmentId']);
        self::assertSame([['email' => 'pai@exemplo.com', 'name' => 'Pai']], $json['recipients']['to']);
        self::assertArrayHasKey('bodyHtml', $json);
        self::assertArrayHasKey('bodyText', $json);
        self::assertSame([['email' => 'secretaria@escola.com.br']], $json['replyTo']);
    }

    public function testComListUnsubscribeUsaSubmitRaw(): void
    {
        $http = new HttpRoteirizado([new RespostaHttp(200, [], '{"messageId":"m","envelopeId":"e","suppressedRecipients":["pai@exemplo.com"]}')]);
        $m = $this->mensagem(['List-Unsubscribe' => '<https://escola.exemplo/educamail/descadastro/1.2.x>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click']);
        $r = (new TransporteOciHttps(new ClienteOciEnvio($this->credencial(), $http, 5, 1)))->enviar($m);
        $p = $http->pedidos[0];
        self::assertStringEndsWith('/actions/submitRawEmail', $p['url']);
        self::assertSame('message/rfc822', $p['headers']['content-type']);
        self::assertSame('ocid1.compartment.oc1..cccc', $p['headers']['compartment-id']);
        self::assertSame('contato@escola.com.br', $p['headers']['sender']);
        self::assertSame('pai@exemplo.com', $p['headers']['recipients']);
        self::assertStringContainsString('List-Unsubscribe-Post: List-Unsubscribe=One-Click', $p['corpo']);
        self::assertStringContainsString('Message-ID: <em-1-2-abc@escola.com.br>', $p['corpo']);
        self::assertSame(['pai@exemplo.com'], $r->suprimidos);
    }

    public function testClassificacaoDeFalhasDoEnvio(): void
    {
        $casos = [
            [new ErroTransporteHttp('timeout', true), ResultadoTransporte::INCERTO],
            [new ErroTransporteHttp('dns', false), ResultadoTransporte::TRANSITORIO],
            [new RespostaHttp(500, [], '{}'), ResultadoTransporte::TRANSITORIO],
            [new RespostaHttp(429, [], '{}'), ResultadoTransporte::TRANSITORIO],
            [new RespostaHttp(401, [], '{"code":"NotAuthenticated"}'), ResultadoTransporte::TRANSITORIO],
            [new RespostaHttp(400, [], '{"code":"InvalidParameter"}'), ResultadoTransporte::PERMANENTE],
        ];
        foreach ($casos as [$resposta, $esperado]) {
            $http = new HttpRoteirizado([$resposta]);
            $r = (new TransporteOciHttps(new ClienteOciEnvio($this->credencial(), $http, 5, 3, fn() => null)))->enviar($this->mensagem());
            self::assertSame($esperado, $r->tipo);
            self::assertCount(1, $http->pedidos, 'submissão nunca repete dentro do cliente');
        }
    }

    public function testLoggingSearchConsultaEPaginacao(): void
    {
        $http = new HttpRoteirizado([
            new RespostaHttp(200, ['opc-next-page' => 'n'], '{"results":[{"data":{"id":"e1"}}]}'),
            new RespostaHttp(200, [], '{"results":[{"data":{"id":"e2"}}]}'),
        ]);
        $logs = new ClienteOciLogs($this->credencial(), $http, 5, 1);
        $r = $logs->buscar(ClienteOciLogs::consultaEmailDelivery('ocid1.compartment.oc1..cccc'), new DateTimeImmutable('2026-01-01T00:00:00Z'), new DateTimeImmutable('2026-01-01T01:00:00Z'));
        self::assertSame(['e1', 'e2'], array_column($r, 'id'));
        $corpo = json_decode($http->pedidos[0]['corpo'], true);
        self::assertSame("search \"ocid1.compartment.oc1..cccc\" | type='com.oraclecloud.emaildelivery.emaildomain.outbound*' | sort by datetime asc", $corpo['searchQuery']);
        self::assertSame('2026-01-01T00:00:00.000Z', $corpo['timeStart']);
        self::assertStringStartsWith('https://logging.sa-saopaulo-1.oci.oraclecloud.com/20190909/search?limit=500', $http->pedidos[0]['url']);
    }

    public function testConsultaRecusaCompartimentoComAspas(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ClienteOciLogs::consultaEmailDelivery('ocid1.compartment.oc1..x" | delete');
    }

    private function mensagem(array $cabecalhos = []): MensagemPronta
    {
        return new MensagemPronta('em-1-2-abc@escola.com.br', 'contato@escola.com.br', 'Escola', [['email' => 'pai@exemplo.com', 'nome' => 'Pai']],
            'Aviso', '<p>Olá</p>', 'Olá', 'secretaria@escola.com.br', $cabecalhos);
    }
}

final class HttpRoteirizado implements ClienteHttp
{
    public array $pedidos = [];

    /** @param list<RespostaHttp|ErroTransporteHttp> $roteiro */
    public function __construct(private array $roteiro)
    {
    }

    public function enviar(string $metodo, string $url, array $headers, string $corpo, int $timeout): RespostaHttp
    {
        $this->pedidos[] = ['metodo' => $metodo, 'url' => $url, 'headers' => $headers, 'corpo' => $corpo];
        $proximo = array_shift($this->roteiro) ?? new RespostaHttp(500, [], '{}');
        if ($proximo instanceof ErroTransporteHttp) {
            throw $proximo;
        }
        return $proximo;
    }
}
