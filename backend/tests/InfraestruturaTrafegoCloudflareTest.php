<?php

use App\Painel\Master\Services\Infraestrutura\TrafegoCloudflareService;
use PHPUnit\Framework\TestCase;

final class InfraestruturaTrafegoCloudflareTest extends TestCase
{
    private static function ip(string $ip, string $pais, int $pedidos, array $caminhos, array $uas, int $erros4xx = 0): array
    {
        return [
            'ip' => $ip, 'pais' => $pais, 'pedidos' => $pedidos, 'erros_4xx' => $erros4xx,
            'caminhos' => array_map(static fn ($c) => ['host' => 'x.educatudo.com', 'caminho' => $c, 'pedidos' => 1], $caminhos),
            'navegadores' => array_map(static fn ($u) => ['ua' => $u, 'pedidos' => 1], $uas),
        ];
    }

    public function testClassificaVarreduraFerramentaEErros(): void
    {
        $chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36';

        $r = TrafegoCloudflareService::classificar(self::ip('45.148.10.1', 'NL', 31, ['/backup.zip', '/.env', '/'], [$chrome], 19));
        $this->assertSame('suspeito', $r['tipo']);
        $this->assertStringContainsString('arquivos sensíveis', $r['motivos'][0]);

        $r = TrafegoCloudflareService::classificar(self::ip('2804:14c::1', 'BR', 1000, ['/carteira/click'], ['Fuzz Faster U Fool v2.1.0-dev'], 950));
        $this->assertSame('suspeito', $r['tipo']);
        $this->assertStringContainsString('ferramenta de varredura', $r['motivos'][0]);

        $r = TrafegoCloudflareService::classificar(self::ip('20.74.245.1', 'AE', 170, ['/'], [''], 85));
        $this->assertSame('suspeito', $r['tipo']);

        $r = TrafegoCloudflareService::classificar(self::ip('172.71.119.9', 'FR', 50, ['/x'], [$chrome], 50));
        $this->assertSame('suspeito', $r['tipo']);
        $this->assertStringContainsString('rede da própria Cloudflare', implode(' ', $r['motivos']));
    }

    public function testClassificaIntegracaoBuscadorRoboENormal(): void
    {
        $this->assertSame('integracao', TrafegoCloudflareService::classificar(self::ip('186.209.113.1', 'BR', 58, ['/api/metrics'], ['EducaTudo-Monitor/1.0.0']))['tipo']);
        $this->assertSame('buscador', TrafegoCloudflareService::classificar(self::ip('157.55.39.1', 'US', 2, ['/'], ['Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)']))['tipo']);
        $this->assertSame('robo', TrafegoCloudflareService::classificar(self::ip('9.129.8.1', 'US', 1, ['/'], ['python-requests/2.31']))['tipo']);
        $this->assertSame('robo', TrafegoCloudflareService::classificar(self::ip('200.1.1.1', 'BR', 3, ['/'], ['']))['tipo']);
        $normal = TrafegoCloudflareService::classificar(self::ip('2804:388::1', 'BR', 1720, ['/admin/educaconnect/sincronizar'], ['Mozilla/5.0 (Macintosh) Chrome/156 Safari/537.36']));
        $this->assertSame('normal', $normal['tipo']);
        $this->assertSame([], $normal['motivos']);
    }

    public function testFaixasDaCloudflare(): void
    {
        $this->assertTrue(TrafegoCloudflareService::daCloudflare('104.22.100.1'));
        $this->assertTrue(TrafegoCloudflareService::daCloudflare('2606:4700::1'));
        $this->assertFalse(TrafegoCloudflareService::daCloudflare('20.74.245.1'));
        $this->assertFalse(TrafegoCloudflareService::daCloudflare('2804:14c::1'));
        $this->assertFalse(TrafegoCloudflareService::daCloudflare('lixo'));
    }

    public function testMontarJuntaDadosPorIpEResumo(): void
    {
        $g = static fn (int $n, array $dims) => ['count' => $n, 'dimensions' => $dims];
        $r = TrafegoCloudflareService::montar([
            'ips' => [$g(30, ['clientIP' => '45.148.10.1', 'clientCountryName' => 'NL']), $g(70, ['clientIP' => '200.1.1.1', 'clientCountryName' => 'BR'])],
            'ipCaminhos' => [$g(20, ['clientIP' => '45.148.10.1', 'clientRequestHTTPHost' => 'a', 'clientRequestPath' => '/.env']), $g(70, ['clientIP' => '200.1.1.1', 'clientRequestHTTPHost' => 'a', 'clientRequestPath' => '/'])],
            'ipNavegadores' => [$g(30, ['clientIP' => '45.148.10.1', 'userAgent' => 'curl/8']), $g(70, ['clientIP' => '200.1.1.1', 'userAgent' => 'Mozilla/5.0 Chrome/158'])],
            'ipStatus' => [$g(25, ['clientIP' => '45.148.10.1', 'edgeResponseStatus' => 404]), $g(5, ['clientIP' => '45.148.10.1', 'edgeResponseStatus' => 200]), $g(70, ['clientIP' => '200.1.1.1', 'edgeResponseStatus' => 200])],
            'status' => [$g(75, ['edgeResponseStatus' => 200]), $g(25, ['edgeResponseStatus' => 404])],
            'paises' => [$g(70, ['clientCountryName' => 'BR'])],
        ]);
        $this->assertSame(100, $r['total']);
        $this->assertSame(['2xx_3xx' => 75, '4xx' => 25, '5xx' => 0], $r['resumo']);
        $this->assertSame(1, $r['tipos']['suspeito']);
        $this->assertSame(1, $r['tipos']['normal']);
        $this->assertSame(25, $r['ips'][0]['erros_4xx']);
        $this->assertSame(30.0, $r['ips'][0]['parcela_pct']);
        $this->assertSame('/.env', $r['ips'][0]['caminhos'][0]['caminho']);
        $this->assertSame([], $r['erros']);
    }

    public function testErroDaApiNaoVazaIdDaZona(): void
    {
        $r = TrafegoCloudflareService::listar('1h', static fn () => ['errors' => [['message' => "zone '3000dd47270bc1564c033a275ff862bd' does not have access"]]]);
        $this->assertArrayHasKey('erro', $r);
        $this->assertStringNotContainsString('3000dd', $r['erro']);
    }
}
