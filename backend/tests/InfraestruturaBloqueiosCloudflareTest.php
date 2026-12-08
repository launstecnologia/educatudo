<?php

use App\Painel\Master\Services\Infraestrutura\BloqueiosCloudflareService;
use PHPUnit\Framework\TestCase;

final class InfraestruturaBloqueiosCloudflareTest extends TestCase
{
    public function testRecusaIpsQueNaoPodemSerBloqueados(): void
    {
        $this->assertSame('IP inválido.', BloqueiosCloudflareService::motivoRecusa('1.2.3'));
        $this->assertStringContainsString('privado', (string) BloqueiosCloudflareService::motivoRecusa('192.168.0.10'));
        $this->assertStringContainsString('privado', (string) BloqueiosCloudflareService::motivoRecusa('127.0.0.1'));
        $this->assertStringContainsString('rede da Cloudflare', (string) BloqueiosCloudflareService::motivoRecusa('104.22.100.69'));
        $this->assertStringContainsString('é o seu', (string) BloqueiosCloudflareService::motivoRecusa('2804:388::1', ['2804:0388:0000::1']));
        $this->assertNull(BloqueiosCloudflareService::motivoRecusa('45.148.10.14', ['200.1.1.1']));
        $this->assertNull(BloqueiosCloudflareService::motivoRecusa('2804:14c:6d:8301::1'));
    }

    public function testBloquearMandaRegraComNotaEAlvoCerto(): void
    {
        $chamadas = [];
        $http = function (string $m, string $c, ?string $corpo) use (&$chamadas): array {
            $chamadas[] = [$m, $c, json_decode((string) $corpo, true)];
            return ['status' => 200, 'json' => ['success' => true, 'result' => ['id' => str_repeat('a', 32)]]];
        };
        $s = new BloqueiosCloudflareService('t', 'zona', $http);

        $r = $s->bloquear('45.148.10.14', 'procurou backup.zip', 'Lucas');
        $this->assertTrue($r['ok']);
        $this->assertSame(['POST', '/zones/zona/firewall/access_rules/rules'], array_slice($chamadas[0], 0, 2));
        $this->assertSame('block', $chamadas[0][2]['mode']);
        $this->assertSame(['target' => 'ip', 'value' => '45.148.10.14'], $chamadas[0][2]['configuration']);
        $this->assertStringStartsWith('Mapa infra (Lucas em ', $chamadas[0][2]['notes']);
        $this->assertStringEndsWith('procurou backup.zip', $chamadas[0][2]['notes']);

        $s->bloquear('2804:14c:6d:8301::1', '', 'Lucas');
        $this->assertSame('ip6', $chamadas[1][2]['configuration']['target']);

        $r = $s->bloquear('10.0.0.1', '', 'Lucas');
        $this->assertFalse($r['ok']);
        $this->assertCount(2, $chamadas, 'IP privado não pode chegar à API');
    }

    public function testErrosDaApi(): void
    {
        $semPermissao = new BloqueiosCloudflareService('t', 'zona', fn () => ['status' => 403, 'json' => ['success' => false, 'errors' => [['message' => 'Authentication error']]]]);
        $this->assertStringContainsString('Firewall Services', $semPermissao->bloquear('45.148.10.14', '', 'x')['erro']);
        $this->assertStringContainsString('Firewall Services', $semPermissao->listar()['erro']);

        $duplicado = new BloqueiosCloudflareService('t', 'zona', fn () => ['status' => 400, 'json' => ['success' => false, 'errors' => [['message' => 'firewallaccessrules.api.duplicate_of_existing']]]]);
        $r = $duplicado->bloquear('45.148.10.14', '', 'x');
        $this->assertTrue($r['ok']);
        $this->assertSame('Este IP já estava bloqueado.', $r['erro']);

        $s = new BloqueiosCloudflareService('t', 'zona', fn () => ['status' => 200, 'json' => ['success' => true]]);
        $this->assertFalse($s->desbloquear('../zones')['ok']);
        $this->assertTrue($s->desbloquear(str_repeat('b', 32))['ok']);
    }

    public function testListar(): void
    {
        $s = new BloqueiosCloudflareService('t', 'zona', fn () => ['status' => 200, 'json' => ['success' => true, 'result' => [
            ['id' => 'abc', 'configuration' => ['target' => 'ip', 'value' => '45.148.10.14'], 'notes' => 'Mapa infra: x', 'created_on' => '2026-12-08T20:20:00Z'],
        ]]]);
        $this->assertSame([['id' => 'abc', 'ip' => '45.148.10.14', 'nota' => 'Mapa infra: x', 'criado_em' => '2026-12-08T20:20:00Z']], $s->listar()['bloqueios']);
    }
}
