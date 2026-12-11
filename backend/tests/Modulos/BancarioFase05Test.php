<?php

namespace Tests\Modulos;

use App\Modulos\Bancario\Contracts\TransporteApiBancario;
use App\Modulos\Bancario\Contracts\TransporteHttpBancario;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\PagadorBoleto;
use App\Modulos\Bancario\DTO\PedidoEmissao;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ClienteOAuthBancoDoBrasil;
use App\Modulos\Bancario\Providers\BancoDoBrasil\MontadorRegistroBoleto;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ProvedorCobrancaBancoDoBrasil;
use App\Modulos\Bancario\Providers\BancoDoBrasil\TransporteCurlCobrancaBancoDoBrasil;
use App\Modulos\Bancario\Repositorios\NucleoMemoria;
use App\Modulos\Bancario\Servicos\CacheTokenMemoria;
use App\Modulos\Bancario\Servicos\EmissaoBoletoSandbox;
use App\Modulos\Bancario\Servicos\RegrasCobrancaBancaria;
use PHPUnit\Framework\TestCase;

final class TransporteTokenFase05 implements TransporteHttpBancario
{
    public int $chamadas = 0;

    public function postFormulario(string $url, array $campos, array $cabecalhos): array
    {
        $this->chamadas++;
        return ['status' => 200, 'corpo' => '{"access_token":"token-fase-05","expires_in":3600,"token_type":"Bearer"}'];
    }
}

final class TransporteCobrancaFase05 implements TransporteApiBancario
{
    public int $chamadas = 0;

    /** @var list<array{metodo:string,url:string,corpo:?string,bearer:bool}> */
    public array $pedidos = [];

    /** @var array{status:int,corpo:string,timeout:?string} */
    public array $resposta = ['status' => 201, 'corpo' => '', 'timeout' => null];

    public function enviar(string $metodo, string $url, ?string $corpo, array $cabecalhos): array
    {
        $this->chamadas++;
        $autorizacao = (string) ($cabecalhos['Authorization'] ?? '');
        $this->pedidos[] = [
            'metodo' => $metodo,
            'url' => $url,
            'corpo' => $corpo,
            'bearer' => str_starts_with($autorizacao, 'Bearer ') && str_contains($autorizacao, 'token-fase-05'),
        ];
        return $this->resposta;
    }
}

final class BancarioFase05Test extends TestCase
{
    public function testRegraDoExemploNaoUsaFloat(): void
    {
        $noPrazo = RegrasCobrancaBancaria::calcular('1500.00', '150.00', '2.00', '1.00', '2026-12-04', '2026-12-04');
        $atraso = RegrasCobrancaBancaria::calcular('1500.00', '150.00', '2.00', '1.00', '2026-12-04', '2026-12-14');
        $this->assertSame('1350.00', $noPrazo['valor_pontual']);
        $this->assertSame(0, $noPrazo['dias_atraso']);
        $this->assertSame('1350.00', $atraso['valor_pontual']);
        $this->assertSame('1535.00', $atraso['valor_atraso']);
        $this->assertSame(10, $atraso['dias_atraso']);
    }

    public function testBolePixEUmSoRegistroNoSandbox(): void
    {
        $api = new TransporteCobrancaFase05();
        $api->resposta['corpo'] = json_encode([
            'numero' => '00012345671000000015',
            'linhaDigitavel' => '00190000000000000000000000000000000000000000',
            'codigoBarraNumerico' => '00191111111111111111111111111111111111111111',
            'qrCode' => ['emv' => '00020126pix-sandbox', 'txId' => 'txid-sandbox'],
        ], JSON_UNESCAPED_UNICODE);
        $nucleo = new NucleoMemoria();
        $servico = new EmissaoBoletoSandbox();
        $provedor = $this->provedor($api)->comPagador(new PagadorBoleto(1, '12345678909', 'Aluno Exemplo'));

        $resultado = $servico->emitir($nucleo, $provedor, $this->contexto(), $this->pedido('bolepix'));
        $deNovo = $servico->emitir($nucleo, $provedor, $this->contexto(), $this->pedido('bolepix'));

        $this->assertSame('emitido', $resultado->situacao);
        $this->assertFalse($resultado->quitouRecebivel);
        $this->assertTrue($deNovo->reutilizado);
        $this->assertSame(1, $api->chamadas);
        $this->assertSame('POST', $api->pedidos[0]['metodo']);
        $this->assertStringStartsWith('https://api.hm.bb.com.br/cobrancas/v2/boletos?', $api->pedidos[0]['url']);
        $this->assertStringContainsString('gw-dev-app-key=', $api->pedidos[0]['url']);
        $this->assertTrue($api->pedidos[0]['bearer']);
        $this->assertStringNotContainsString('gerar-pix', $api->pedidos[0]['url']);
        $this->assertStringNotContainsString('api.bb.com.br/cobrancas', $api->pedidos[0]['url']);

        $json = json_decode((string) $api->pedidos[0]['corpo'], true);
        $this->assertIsArray($json);
        $this->assertSame('S', $json['indicadorPix']);
        $this->assertSame(1500.0, $json['valorOriginal']);
        $this->assertSame('04.12.2026', $json['dataVencimento']);
        $this->assertSame(20, strlen($json['numeroTituloCliente']));
        $this->assertSame(1, $json['desconto']['tipo']);
        $this->assertSame('04.12.2026', $json['desconto']['dataExpiracao']);
        $this->assertArrayNotHasKey('tipoPrimeiroDesconto', $json['desconto']);
        $this->assertIsString($json['pagador']['numeroInscricao']);
        $this->assertSame('12345678909', $json['pagador']['numeroInscricao']);
        // Juros por dia e multa fixa a partir do dia seguinte ao vencimento, nos campos do registro.
        $this->assertSame(['tipo' => 1, 'valor' => 5.0], $json['jurosMora']);
        $this->assertSame(['tipo' => 1, 'data' => '05.12.2026', 'valor' => 30.0], $json['multa']);
        $this->assertStringNotContainsString('token-fase-05', (string) $api->pedidos[0]['corpo']);
        $this->assertStringNotContainsString('segredo-bb', (string) $api->pedidos[0]['corpo']);
        $this->assertStringNotContainsString('0021239456d80136bebf00505689bed', (string) $api->pedidos[0]['corpo']);

        $titulo = $nucleo->titulo((int) $resultado->tituloId);
        $this->assertSame('00190000000000000000000000000000000000000000', $titulo['linha_digitavel']);
        $this->assertSame('00191111111111111111111111111111111111111111', $titulo['codigo_barras']);
        $this->assertSame('00020126pix-sandbox', $titulo['pix_copia_cola']);
    }

    public function testHomologacaoNaoChamaAApi(): void
    {
        $api = new TransporteCobrancaFase05();
        $servico = new EmissaoBoletoSandbox();
        $provedor = $this->provedor($api)->comPagador(new PagadorBoleto(1, '12345678909'));
        $contexto = new ContextoIntegracao('escola-a', 4, '11111111-1111-4111-8111-111111111111', AmbienteBancario::Homologacao, 1, 'banco_do_brasil');
        try {
            $servico->emitir(new NucleoMemoria(), $provedor, $contexto, $this->pedido('boleto'));
            $this->fail('Homologação não deveria registrar.');
        } catch (BancarioException $e) {
            $this->assertSame('oauth_apenas_sandbox', $e->codigo);
        }
        $this->assertSame(0, $api->chamadas);
        // Etapa 3: produção abre só no host do contrato; outro host continua recusado.
        $this->assertTrue(TransporteCurlCobrancaBancoDoBrasil::urlPermitida('https://api.bb.com.br/cobrancas/v2/boletos', 'POST'));
        $this->assertFalse(TransporteCurlCobrancaBancoDoBrasil::urlPermitida('https://api.bb.com.br.exemplo.com/cobrancas/v2/boletos', 'POST'));
        $this->assertFalse(TransporteCurlCobrancaBancoDoBrasil::urlPermitida('https://api.sandbox.bb.com.br/cobrancas/v2/boletos', 'POST'));
        $this->assertFalse(TransporteCurlCobrancaBancoDoBrasil::urlPermitida('https://api.hm.bb.com.br/cobrancas/v2/boletos/00012345671000000015/gerar-pix', 'POST'));
        $this->assertTrue(TransporteCurlCobrancaBancoDoBrasil::urlPermitida('https://api.hm.bb.com.br/cobrancas/v2/boletos', 'POST'));
    }

    public function testTimeoutDepoisNaoReemite(): void
    {
        $api = new TransporteCobrancaFase05();
        $api->resposta = ['status' => 0, 'corpo' => '', 'timeout' => 'depois'];
        $nucleo = new NucleoMemoria();
        $servico = new EmissaoBoletoSandbox();
        $provedor = $this->provedor($api)->comPagador(new PagadorBoleto(2, '12345678000199'));
        $primeiro = $servico->emitir($nucleo, $provedor, $this->contexto(), $this->pedido('boleto'));
        $this->assertSame('desconhecido', $primeiro->situacao);
        $this->assertFalse($primeiro->quitouRecebivel);
        try {
            $servico->emitir($nucleo, $provedor, $this->contexto(), $this->pedido('boleto'));
            $this->fail('Reemissão após timeout deveria exigir consulta.');
        } catch (BancarioException $e) {
            $this->assertSame('consulta_obrigatoria', $e->codigo);
        }
        $this->assertSame(1, $api->chamadas);
        $json = json_decode((string) $api->pedidos[0]['corpo'], true);
        $this->assertSame('N', $json['indicadorPix']);

        $api->resposta = [
            'status' => 200,
            'corpo' => json_encode([
                'codigoLinhaDigitavel' => '00192222222222222222222222222222222222222222',
                'textoCodigoBarrasTituloCobranca' => '00193333333333333333333333333333333333333333',
            ], JSON_UNESCAPED_UNICODE),
            'timeout' => null,
        ];
        $consulta = $servico->consultar($nucleo, $provedor, $this->contexto(), $this->pedido('boleto'));
        $this->assertSame('consultado', $consulta->situacao);
        $this->assertFalse($consulta->quitouRecebivel);
        $this->assertSame(2, $api->chamadas);
        $this->assertSame('GET', $api->pedidos[1]['metodo']);
        $this->assertStringContainsString('/boletos/' . $json['numeroTituloCliente'], $api->pedidos[1]['url']);
        $this->assertStringContainsString('numeroConvenio=1234567', $api->pedidos[1]['url']);
        $this->assertStringContainsString('gw-dev-app-key=', $api->pedidos[1]['url']);
        $this->assertStringNotContainsString('gerar-pix', $api->pedidos[1]['url']);
    }

    public function testResposta201IlegivelNaoReemite(): void
    {
        $api = new TransporteCobrancaFase05();
        $api->resposta = ['status' => 201, 'corpo' => 'nao-json', 'timeout' => null];
        $nucleo = new NucleoMemoria();
        $servico = new EmissaoBoletoSandbox();
        $provedor = $this->provedor($api)->comPagador(new PagadorBoleto(1, '12345678909'));
        $primeiro = $servico->emitir($nucleo, $provedor, $this->contexto(), $this->pedido('boleto'));
        $this->assertSame('desconhecido', $primeiro->situacao);
        $this->assertSame('registro_incerto', $primeiro->codigoErro);
        $titulo = $nucleo->titulo((int) $primeiro->tituloId);
        $this->assertSame(20, strlen((string) $titulo['nosso_numero']));
        try {
            $servico->emitir($nucleo, $provedor, $this->contexto(), $this->pedido('boleto'));
            $this->fail('201 ilegível deveria exigir consulta.');
        } catch (BancarioException $e) {
            $this->assertSame('consulta_obrigatoria', $e->codigo);
        }
        $this->assertSame(1, $api->chamadas);
    }

    public function testMontadorNaoIncluiCampoForaDoContrato(): void
    {
        $montado = (new MontadorRegistroBoleto())->montar(
            $this->pedido('bolepix'),
            new PagadorBoleto(1, '12345678909'),
            ['numeroConvenio' => '1234567'],
            true
        );
        $this->assertSame(
            ['numeroConvenio', 'dataVencimento', 'valorOriginal', 'indicadorPix', 'numeroTituloCliente', 'pagador', 'desconto', 'jurosMora', 'multa'],
            array_keys($montado['corpo'])
        );
    }

    public function testRecusaDoBancoGuardaOMotivoParaAEscolaVer(): void
    {
        $api = new TransporteCobrancaFase05();
        $api->resposta = ['status' => 400, 'corpo' => json_encode(['erros' => [
            ['codigo' => '4874915', 'versao' => '1', 'mensagem' => 'Convenio nao encontrado', 'ocorrencia' => 'x'],
            ['codigo' => '4678420', 'mensagem' => 'CPF do pagador invalido'],
        ]]), 'timeout' => null];
        $provedor = $this->provedor($api)->comPagador(new PagadorBoleto(1, '12345678909', 'Aluno Exemplo'));
        $resultado = (new EmissaoBoletoSandbox())->emitir(new NucleoMemoria(), $provedor, $this->contexto(), $this->pedido('boleto'));

        $this->assertNotSame('emitido', $resultado->situacao);
        $this->assertSame('HTTP 400: 4874915 Convenio nao encontrado; 4678420 CPF do pagador invalido', $provedor->ultimoErro());
        $this->assertSame('HTTP 401: invalid_client', ProvedorCobrancaBancoDoBrasil::motivoDoBanco(401, '{"error":"invalid_client"}'));
        $this->assertSame('HTTP 404', ProvedorCobrancaBancoDoBrasil::motivoDoBanco(404, '<html>'));
        $this->assertStringNotContainsString('abc', ProvedorCobrancaBancoDoBrasil::motivoDoBanco(400, '{"errors":[{"code":"1","message":"token=abc"}]}'));
    }

    public function testAppKeyAceitaOFormatoAtualDoPortal(): void
    {
        foreach (['0021239456d80136bebf00505689bed', '0123456789abcdef0123456789ABCDEF'] as $chave) {
            $api = new TransporteCobrancaFase05();
            $provedor = $this->provedorComChave($api, $chave)->comPagador(new PagadorBoleto(1, '12345678909', 'Aluno Exemplo'));
            (new EmissaoBoletoSandbox())->emitir(new NucleoMemoria(), $provedor, $this->contexto(), $this->pedido('boleto'));
            $this->assertSame(1, $api->chamadas, strlen($chave) . ' caracteres');
            $this->assertStringContainsString('gw-dev-app-key=' . $chave, $api->pedidos[0]['url']);
        }
        $api = new TransporteCobrancaFase05();
        $provedor = $this->provedorComChave($api, 'xyz')->comPagador(new PagadorBoleto(1, '12345678909', 'Aluno Exemplo'));
        (new EmissaoBoletoSandbox())->emitir(new NucleoMemoria(), $provedor, $this->contexto(), $this->pedido('boleto'));
        $this->assertSame(0, $api->chamadas);
        $this->assertStringContainsString('31 ou 32', (string) $provedor->ultimoErro());
    }

    private function provedor(TransporteCobrancaFase05 $api): ProvedorCobrancaBancoDoBrasil
    {
        return $this->provedorComChave($api, '0021239456d80136bebf00505689bed');
    }

    private function provedorComChave(TransporteCobrancaFase05 $api, string $chave): ProvedorCobrancaBancoDoBrasil
    {
        $oauth = new ClienteOAuthBancoDoBrasil(new TransporteTokenFase05(), new CacheTokenMemoria());
        return new ProvedorCobrancaBancoDoBrasil([
            'numeroConvenio' => '1234567',
            'client_id' => 'cliente-bb',
            'client_secret' => 'segredo-bb',
            'gw-dev-app-key' => $chave,
        ], $oauth, $api);
    }

    private function contexto(): ContextoIntegracao
    {
        return new ContextoIntegracao('escola-a', 4, '11111111-1111-4111-8111-111111111111', AmbienteBancario::Sandbox, 1, 'banco_do_brasil');
    }

    private function pedido(string $metodo): PedidoEmissao
    {
        return new PedidoEmissao('parcela', 15, 1, $metodo, '1500.00', '150.00', '30.00', '5.00', '2026-12-04', 'mensalidade', $metodo);
    }
}
