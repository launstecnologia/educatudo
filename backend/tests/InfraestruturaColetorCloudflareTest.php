<?php

require_once dirname(__DIR__) . '/app/Painel/Master/Services/Infraestrutura/ColetorInfraestrutura.php';
require_once dirname(__DIR__) . '/app/Painel/Master/Services/Infraestrutura/ColetorCloudflare.php';

use App\Painel\Master\Services\Infraestrutura\ColetorCloudflare;
use PHPUnit\Framework\TestCase;

class InfraestruturaColetorCloudflareTest extends TestCase
{
    public function testDatasetForaDoPlanoNaoEhFalha(): void
    {
        $erro = "zone 'abc123' does not have access to the path. Refer to this page for more details about access controls";
        [$limitacoes, $falhas] = ColetorCloudflare::separarLimitacoesDoPlano([$erro, $erro]);

        $this->assertCount(2, $limitacoes);
        $this->assertSame([], $falhas);
    }

    public function testFalhasReaisContinuamComoFalha(): void
    {
        [$limitacoes, $falhas] = ColetorCloudflare::separarLimitacoesDoPlano([
            'rede: Could not resolve host',
            'HTTP 403',
            'Invalid API Token',
            "zone 'abc123' does not have access to the path.",
        ]);

        $this->assertSame(["zone 'abc123' does not have access to the path."], $limitacoes);
        $this->assertSame(['rede: Could not resolve host', 'HTTP 403', 'Invalid API Token'], $falhas);
    }

    public function testMinutoFechadoUsaPenultimoEPollingDoMesmoMinuto(): void
    {
        $p = static fn (string $m, int $n): array => ['count' => $n, 'dimensions' => ['datetimeMinute' => $m]];
        $r = ColetorCloudflare::minutoFechado(
            [$p('2026-12-08T22:02:00Z', 30), $p('2026-12-08T22:00:00Z', 40), $p('2026-12-08T22:01:00Z', 35)],
            [$p('2026-12-08T22:00:00Z', 14), $p('2026-12-08T22:01:00Z', 15), $p('2026-12-08T22:02:00Z', 9)]
        );
        $this->assertSame([40, 35, 30], $r['valores']);
        $this->assertSame(35, $r['pedidos']);
        $this->assertSame(15, $r['polling']);
    }

    public function testMinutoFechadoSemPollingESemSerie(): void
    {
        $p = static fn (string $m, int $n): array => ['count' => $n, 'dimensions' => ['datetimeMinute' => $m]];
        $this->assertSame(0, ColetorCloudflare::minutoFechado([$p('a', 5), $p('b', 7)], [])['polling']);
        $this->assertSame(['valores' => [], 'pedidos' => null, 'polling' => null], ColetorCloudflare::minutoFechado([], []));
    }

    public function testMensagemDeFalhaDizQueFoiAApiEOMotivo(): void
    {
        $msg = ColetorCloudflare::mensagemFalha(['rede: Operation timed out after 8001 milliseconds', 'rede: Operation timed out after 8001 milliseconds']);
        $this->assertStringContainsString('A API da Cloudflare falhou (demorou demais para responder)', $msg);
        $this->assertSame(1, substr_count($msg, 'timed out'));
        $this->assertStringNotContainsString('demorou', ColetorCloudflare::mensagemFalha(['HTTP 403']));
    }

    public function testErros5xxSomaOsDezMinutosFechadosPorCodigo(): void
    {
        $p = static fn (int $min, int $n, ?int $st = null): array => ['count' => $n, 'dimensions' => array_filter(['datetimeMinute' => sprintf('2026-12-09T15:%02d:00Z', $min), 'edgeResponseStatus' => $st])];
        $serie = array_map(static fn ($m) => $p($m, 30), range(0, 12));
        $erros = [$p(1, 9, 502), $p(3, 2, 502), $p(5, 1, 500), $p(12, 50, 502)]; // minuto 12 ainda aberto; minuto 1 fora da janela
        $this->assertSame(['502' => 2, '500' => 1], ColetorCloudflare::erros5xx($erros, $serie));
    }

    public function testSemErros(): void
    {
        $this->assertSame([[], []], ColetorCloudflare::separarLimitacoesDoPlano([]));
    }
}
