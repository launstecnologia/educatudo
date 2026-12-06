<?php

namespace Tests\Modulos;

use App\Modulos\Bancario\Contracts\TransporteHttpBancario;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Providers\Asaas\DescritorAsaas;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ClienteOAuthBancoDoBrasil;
use App\Modulos\Bancario\Providers\BancoDoBrasil\DescritorBancoDoBrasil;
use App\Modulos\Bancario\Providers\BancoDoBrasil\TransporteCurlBancoDoBrasil;
use App\Modulos\Bancario\Providers\Simulado\ProvedorSimulado;
use App\Modulos\Bancario\Repositorios\ConfiguracaoMemoria;
use App\Modulos\Bancario\Seguranca\CofreBancario;
use App\Modulos\Bancario\Servicos\CacheTokenMemoria;
use App\Modulos\Bancario\Servicos\RegistroProvedores;
use App\Modulos\Bancario\Servicos\ServicoConfiguracaoBancaria;
use PHPUnit\Framework\TestCase;

final class TransporteOAuthFalso implements TransporteHttpBancario
{
    public int $chamadas = 0;

    /** @var list<string> */
    public array $urls = [];

    /** @var list<array<string,string>> */
    public array $campos = [];

    public int $status = 200;

    public string $corpo = '{"access_token":"token-sandbox-teste","expires_in":3600,"token_type":"Bearer"}';

    public function postFormulario(string $url, array $campos, array $cabecalhos): array
    {
        $this->chamadas++;
        $this->urls[] = $url;
        $this->campos[] = $campos;
        return ['status' => $this->status, 'corpo' => $this->corpo];
    }
}

final class BancarioFase04Test extends TestCase
{
    private const SEGREDO = 'segredo-oauth-sandbox';

    public function testSandboxPedeSoOTokenDoContratoEGuardaComTtlMenor(): void
    {
        $transporte = new TransporteOAuthFalso();
        $cache = new CacheTokenMemoria();
        $cliente = new ClienteOAuthBancoDoBrasil($transporte, $cache);

        $primeiro = $cliente->obterToken(AmbienteBancario::Sandbox, 'escola-a', 4, 1, 'cliente-teste', self::SEGREDO);
        $segundo = $cliente->obterToken(AmbienteBancario::Sandbox, 'escola-a', 4, 1, 'cliente-teste', self::SEGREDO);

        $this->assertFalse($primeiro['em_cache']);
        $this->assertTrue($segundo['em_cache']);
        $this->assertSame(1, $transporte->chamadas);
        $this->assertSame(['https://oauth.sandbox.bb.com.br/oauth/token'], $transporte->urls);
        $this->assertSame(['grant_type', 'scope'], array_keys($transporte->campos[0]));
        $this->assertSame('client_credentials', $transporte->campos[0]['grant_type']);
        $this->assertStringNotContainsString(self::SEGREDO, $transporte->campos[0]['scope']);
        $this->assertNotContains('https://api.sandbox.bb.com.br/cobrancas/v2', $transporte->urls);

        $escopos = (new DescritorBancoDoBrasil())->escopos(AmbienteBancario::Sandbox);
        sort($escopos);
        $this->assertSame(implode(' ', $escopos), $transporte->campos[0]['scope']);

        $chave = ClienteOAuthBancoDoBrasil::chave('escola-a', 4, 1, $escopos);
        $this->assertSame('token-sandbox-teste', $cache->valores[$chave]);
        $this->assertSame(3540, $cache->ttls[$chave]);
        $this->assertSame(['em_cache'], array_keys($primeiro));
    }

    public function testForaDoSandboxNaoAbreHttp(): void
    {
        $transporte = new TransporteOAuthFalso();
        $cliente = new ClienteOAuthBancoDoBrasil($transporte, new CacheTokenMemoria());
        try {
            $cliente->obterToken(AmbienteBancario::Homologacao, 'escola-a', 4, 1, 'cliente-teste', self::SEGREDO);
            $this->fail('Homologação não deveria pedir token nesta fase.');
        } catch (BancarioException $e) {
            $this->assertSame('oauth_apenas_sandbox', $e->codigo);
        }
        $this->assertSame(0, $transporte->chamadas);

        $curl = new TransporteCurlBancoDoBrasil();
        try {
            $curl->postFormulario('https://api.sandbox.bb.com.br/cobrancas/v2/boletos', ['grant_type' => 'client_credentials'], []);
            $this->fail('A API de cobrança não é o host do token.');
        } catch (BancarioException $e) {
            $this->assertSame('host_recusado', $e->codigo);
        }
    }

    public function testCredencialRecusadaNaoDevolveCorpoNemEmiteCobranca(): void
    {
        $transporte = new TransporteOAuthFalso();
        $transporte->status = 401;
        $transporte->corpo = '{"error":"invalid_client","access_token":"nao-usar","client_secret":"' . self::SEGREDO . '"}';
        $cliente = new ClienteOAuthBancoDoBrasil($transporte, new CacheTokenMemoria());
        try {
            $cliente->obterToken(AmbienteBancario::Sandbox, 'escola-a', 4, 1, 'cliente-teste', self::SEGREDO);
            $this->fail('401 deveria falhar.');
        } catch (BancarioException $e) {
            $this->assertSame('falha_credencial', $e->codigo);
            $this->assertStringNotContainsString(self::SEGREDO, $e->getMessage());
            $this->assertStringNotContainsString('nao-usar', $e->getMessage());
            $this->assertStringContainsString('Nenhuma cobrança foi emitida', $e->getMessage());
        }
    }

    public function testRenovacaoEmAndamentoNaoDisparaOutraTroca(): void
    {
        $transporte = new TransporteOAuthFalso();
        $cache = new CacheTokenMemoria();
        $escopos = (new DescritorBancoDoBrasil())->escopos(AmbienteBancario::Sandbox);
        sort($escopos);
        $chave = ClienteOAuthBancoDoBrasil::chave('escola-a', 4, 1, $escopos);
        $cache->travar($chave . ':lock', 15);
        $cliente = new ClienteOAuthBancoDoBrasil($transporte, $cache);
        try {
            $cliente->obterToken(AmbienteBancario::Sandbox, 'escola-a', 4, 1, 'cliente-teste', self::SEGREDO);
            $this->fail('A trava deveria impedir a segunda troca.');
        } catch (BancarioException $e) {
            $this->assertSame('renovacao_em_andamento', $e->codigo);
        }
        $this->assertSame(0, $transporte->chamadas);
    }

    public function testTelaNaoRecebeOToken(): void
    {
        $transporte = new TransporteOAuthFalso();
        $servico = new ServicoConfiguracaoBancaria(
            new ConfiguracaoMemoria(),
            $this->registro(),
            null,
            new ClienteOAuthBancoDoBrasil($transporte, new CacheTokenMemoria()),
            BancarioFase03Test::unidades()
        );
        $gravado = $servico->gravar([
            'nome' => 'BB sandbox',
            'provedor_codigo' => 'banco_do_brasil',
            'ambiente' => 'sandbox',
            'unidade_id' => 1,
            'agencia' => '0001',
            'numero_conta' => '12345',
            'numeroConvenio' => '1234567',
            'client_id' => 'cliente-teste',
            'client_secret' => self::SEGREDO,
            'gw-dev-app-key' => 'app-key-teste',
        ], new CofreBancario(['v1' => 'chave-de-teste-fase-04'], 'v1'), 'escola-a', 7);

        $teste = $servico->testar($gravado['id'], new CofreBancario(['v1' => 'chave-de-teste-fase-04'], 'v1'), 'escola-a', 7);
        $this->assertTrue($teste['ok']);
        $this->assertStringNotContainsString('token-sandbox-teste', $teste['mensagem']);
        $this->assertStringNotContainsString(self::SEGREDO, $teste['mensagem']);
        $logs = json_encode($servico->logs());
        $this->assertIsString($logs);
        $this->assertStringNotContainsString('token-sandbox-teste', $logs);
        $this->assertStringNotContainsString(self::SEGREDO, $logs);
        $this->assertStringNotContainsString('app-key-teste', json_encode($transporte->campos));
    }

    private function registro(): RegistroProvedores
    {
        $registro = new RegistroProvedores();
        $registro->registrar(new DescritorBancoDoBrasil());
        $registro->registrar(new DescritorAsaas());
        $registro->registrar(new ProvedorSimulado());
        return $registro;
    }
}
