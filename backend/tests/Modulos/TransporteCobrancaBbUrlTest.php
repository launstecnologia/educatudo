<?php

namespace Tests\Modulos;

use App\Modulos\Bancario\Providers\BancoDoBrasil\TransporteCurlCobrancaBancoDoBrasil as T;
use PHPUnit\Framework\TestCase;

/**
 * O transporte só fala com os servidores de cobrança do BB e só nas operações que o sistema usa.
 */
final class TransporteCobrancaBbUrlTest extends TestCase
{
    public function testBaixaDoBoletoEPermitidaNosDoisAmbientes(): void
    {
        $this->assertTrue(T::urlPermitida('https://api.hm.bb.com.br/cobrancas/v2/boletos/00031285571000000015/baixar?gw-dev-app-key=x', 'POST'));
        $this->assertTrue(T::urlPermitida('https://api.bb.com.br/cobrancas/v2/boletos/00031285571000000015/baixar', 'POST'));
    }

    public function testSimularPagamentoSoNoServidorDeTeste(): void
    {
        $this->assertTrue(T::urlPermitida('https://api.hm.bb.com.br/testes-portal-desenvolvedor/v1/boletos-pix/pagar?gw-dev-app-key=x', 'POST'));
        $this->assertFalse(T::urlPermitida('https://api.bb.com.br/testes-portal-desenvolvedor/v1/boletos-pix/pagar', 'POST'), 'Produção nunca.');
        $this->assertFalse(T::urlPermitida('https://api.hm.bb.com.br/testes-portal-desenvolvedor/v1/boletos-pix/pagar', 'GET'));
        $this->assertFalse(T::urlPermitida('https://api.hm.bb.com.br/testes-portal-desenvolvedor/v1/outra-coisa', 'POST'));
    }

    public function testContinuaFechadoParaOResto(): void
    {
        $this->assertTrue(T::urlPermitida('https://api.hm.bb.com.br/cobrancas/v2/boletos?x=1', 'POST'));
        $this->assertTrue(T::urlPermitida('https://api.hm.bb.com.br/cobrancas/v2/boletos/00031285571000000015?x=1', 'GET'));
        $this->assertFalse(T::urlPermitida('https://api.hm.bb.com.br/cobrancas/v2/boletos/00031285571000000015/baixar', 'GET'));
        $this->assertFalse(T::urlPermitida('https://api.hm.bb.com.br/cobrancas/v2/boletos/123/baixar', 'POST'));
        $this->assertFalse(T::urlPermitida('https://api.hm.bb.com.br/cobrancas/v2/boletos/00031285571000000015/gerar-pix', 'POST'));
        $this->assertFalse(T::urlPermitida('https://api.hm.bb.com.br/cobrancas/v2/boletos/00031285571000000015/baixar/x', 'POST'));
        $this->assertFalse(T::urlPermitida('https://outro.exemplo/cobrancas/v2/boletos/00031285571000000015/baixar', 'POST'));
        $this->assertFalse(T::urlPermitida('http://api.bb.com.br/cobrancas/v2/boletos/00031285571000000015/baixar', 'POST'));
        $this->assertFalse(T::urlPermitida('https://api.bb.com.br/cobrancas/v2/boletos/00031285571000000015', 'PATCH'));
    }
}
