<?php

use App\Painel\Master\Services\Infraestrutura\VigiaContainer as C;
use PHPUnit\Framework\TestCase;

final class InfraestruturaVigiaContainerTest extends TestCase
{
    private const T = 1_800_000_000;

    public function testDeployDerrubaUmaRodadaSemAvisar(): void
    {
        $d = C::decidir([], false, 137, 10, 'php', self::T);
        $this->assertNull($d['mensagem']);
        $this->assertStringContainsString('recém-iniciado', $d['log']);
        $volta = C::decidir($d['estado'], true, 0, null, 'php', self::T + 60);
        $this->assertNull($volta['mensagem']);
        $this->assertSame(0, (int) ($volta['estado']['falhas'] ?? 0));
    }

    public function testUmaFalhaSoNaoAvisaDuasSeguidasAvisam(): void
    {
        $d1 = C::decidir([], false, 137, 3600, 'php', self::T);
        $this->assertNull($d1['mensagem']);
        $d2 = C::decidir($d1['estado'], false, 137, 3600, 'php', self::T + 60);
        $this->assertStringContainsString('há cerca de 1 min', $d2['mensagem']);
        $this->assertStringContainsString('não responde', $d2['mensagem']);
        // não repete dentro de 30 min
        $this->assertNull(C::decidir($d2['estado'], false, 137, 3600, 'php', self::T + 120)['mensagem']);
        // volta: avisa que resolveu
        $ok = C::decidir($d2['estado'], true, 0, null, 'php', self::T + 300);
        $this->assertStringContainsString('voltou a responder', $ok['mensagem']);
        $this->assertSame(self::T + 60, $ok['estado']['avisado_em']);
    }

    public function testParadoAvisaNaSegundaEReinicioEmLoopNaQuinta(): void
    {
        $d = C::decidir(['falhas' => 1, 'falha_desde' => self::T], false, 1, null, 'php', self::T + 60);
        $this->assertStringContainsString('está parado', $d['mensagem']);

        $e = ['falhas' => 3, 'falha_desde' => self::T];
        $this->assertNull(C::decidir($e, false, 137, 20, 'php', self::T + 180)['mensagem']);
        $this->assertStringContainsString('reiniciando sem parar', C::decidir(['falhas' => 4, 'falha_desde' => self::T], false, 137, 20, 'php', self::T + 240)['mensagem']);
    }

    public function testIniciadoHaLeDockerInspect(): void
    {
        $this->assertSame(12, C::iniciadoHa('true 2027-01-15T08:00:00.936827699Z', strtotime('2027-01-15T08:00:12Z')));
        $this->assertNull(C::iniciadoHa('false 2027-01-15T08:00:00Z', self::T));
        $this->assertNull(C::iniciadoHa('', self::T));
    }
}
