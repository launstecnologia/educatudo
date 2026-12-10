<?php

namespace Tests\Modulos;

use App\Modulos\Bancario\Contracts\LiquidacaoFinanceiraInterface;
use App\Modulos\Bancario\Contracts\TransporteApiBancario;
use App\Modulos\Bancario\Contracts\TransporteHttpBancario;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ClienteOAuthBancoDoBrasil;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ProvedorCobrancaBancoDoBrasil;
use App\Modulos\Bancario\Repositorios\FilaMemoria;
use App\Modulos\Bancario\Repositorios\NucleoMemoria;
use App\Modulos\Bancario\Servicos\BaixaRecebivelService;
use App\Modulos\Bancario\Servicos\ConciliadorWebhookBancoDoBrasil;
use App\Modulos\Bancario\Servicos\ContadorTaxaMemoria;
use App\Modulos\Bancario\Servicos\FilaBancaria;
use PHPUnit\Framework\TestCase;

final class LiquidacaoEspiaoFase06 implements LiquidacaoFinanceiraInterface
{
    public int $chamadas = 0;

    public function quitar(string $origemTipo, int $origemId, string $valor, string $forma, string $data, ?string $referencia = null): string
    {
        $this->chamadas++;
        return 'baixada';
    }
}

final class TransporteTokenFase06 implements TransporteHttpBancario
{
    public function postFormulario(string $url, array $campos, array $cabecalhos): array
    {
        return ['status' => 200, 'corpo' => '{"access_token":"token-fase-06","expires_in":3600,"token_type":"Bearer"}'];
    }
}

final class TransporteCobrancaFase06 implements TransporteApiBancario
{
    public int $chamadas = 0;

    /** @var list<string> */
    public array $urls = [];

    /** @var array{status:int,corpo:string,timeout:?string} */
    public array $resposta = ['status' => 200, 'corpo' => '', 'timeout' => null];

    public function enviar(string $metodo, string $url, ?string $corpo, array $cabecalhos): array
    {
        $this->chamadas++;
        $this->urls[] = $url;
        return $this->resposta;
    }
}

final class BancarioFase06Test extends TestCase
{
    private const NOSSO = '00012345671000000015';

    public function testSinalConfirmadoNoSandboxNaoQuitaFinanceiro(): void
    {
        [$conciliador, $nucleo, $memoria, $api, $espiao] = $this->montar();
        $api->resposta['corpo'] = '{"codigoEstadoTituloCobranca":6,"valorPagoSacado":1350.00}';
        $this->titulo($nucleo, 'emitido');

        $resposta = $conciliador->receber($this->contexto(), $this->corpo(1, '1350.00'), false);
        $resultado = $conciliador->processar($this->contexto(), $this->payload($memoria), $this->provedor($api));

        $this->assertSame(200, $resposta->http);
        $this->assertSame('enfileirado', $resposta->situacao);
        $this->assertSame('pago', $resultado->situacao);
        $this->assertFalse($resultado->quitouRecebivel);
        $this->assertSame(0, $espiao->chamadas);
        $this->assertSame('pago', $nucleo->titulo(1)['status']);
        $this->assertSame(1, $api->chamadas);
        $this->assertStringStartsWith('https://api.hm.bb.com.br/cobrancas/v2/boletos/' . self::NOSSO, $api->urls[0]);
        $this->assertStringContainsString('numeroConvenio=1234567', $api->urls[0]);
        $this->assertStringNotContainsString('gerar-pix', $api->urls[0]);
        $this->assertStringNotContainsString('CINE VENTURA', json_encode($nucleo->webhooks));
        $this->assertStringNotContainsString('98959112000179', json_encode($memoria->jobs));
        $this->assertSame(0, $nucleo->webhooks[array_key_first($nucleo->webhooks)]['autenticado']);
    }

    public function testWebhookDuplicadoAdulteradoEForaDeOrdem(): void
    {
        [$conciliador, $nucleo, $memoria, $api] = $this->montar();
        $api->resposta['corpo'] = '{"codigoEstadoTituloCobranca":6,"valorPagoSacado":1350.00}';
        $this->titulo($nucleo, 'emitido');
        $corpo = $this->corpo(1, '1350.00');
        $conciliador->receber($this->contexto(), $corpo, true);
        $deNovo = $conciliador->receber($this->contexto(), $corpo, true);
        $this->assertSame('duplicado', $deNovo->situacao);
        $this->assertCount(1, $memoria->jobs);

        $this->assertSame(400, $conciliador->receber($this->contexto(), '{nao-json', true)->http);
        $this->assertSame(400, $conciliador->receber($this->contexto(), $this->corpo(99, '1350.00'), true)->http);
        $this->assertSame(400, $conciliador->receber($this->contexto(), $this->corpo(1, '1350.00', '10055680', '12/06/2025 16:29:30', '123'), true)->http);

        $conciliador->processar($this->contexto(), $this->payload($memoria), $this->provedor($api));
        $api->resposta['corpo'] = '{"codigoEstadoTituloCobranca":7}';
        $cancelamento = $conciliador->receber($this->contexto(), $this->corpo(10, null, '10055681', '13/06/2025 10:00:00'), true);
        $this->assertSame('enfileirado', $cancelamento->situacao);
        $ignorado = $conciliador->processar($this->contexto(), $this->payload($memoria, 1), $this->provedor($api));
        $this->assertSame('ignorado', $ignorado->situacao);
        $this->assertSame('pago', $nucleo->titulo(1)['status']);
        $this->assertFalse($ignorado->quitouRecebivel);
    }

    public function testDivergenciaParcialEConciliacaoSemConfiarNoCorpo(): void
    {
        [$conciliador, $nucleo, $memoria, $api] = $this->montar();
        $this->titulo($nucleo, 'emitido');
        $api->resposta['corpo'] = '{"codigoEstadoTituloCobranca":6,"valorPagoSacado":1350.00}';
        $conciliador->receber($this->contexto(), $this->corpo(1, '999.00'), true);
        $divergente = $conciliador->processar($this->contexto(), $this->payload($memoria), $this->provedor($api));
        $this->assertSame('divergencia', $divergente->situacao);
        $this->assertSame('emitido', $nucleo->titulo(1)['status']);
        $this->assertFalse($divergente->quitouRecebivel);

        $api->resposta['corpo'] = '{"codigoEstadoTituloCobranca":18,"valorPagoSacado":100.00}';
        $conciliador->receber($this->contexto(), $this->corpo(1, '100.00', '10055681', '13/06/2025 11:00:00'), true);
        $parcial = $conciliador->processar($this->contexto(), $this->payload($memoria, 1), $this->provedor($api));
        $this->assertSame('parcial', $parcial->situacao);
        $this->assertSame('parcialmente_pago', $nucleo->titulo(1)['status']);
        $this->assertFalse($parcial->quitouRecebivel);

        $api->chamadas = 0;
        $semWebhook = $conciliador->processar($this->contexto(99), [
            'nosso_numero' => '00012345671000000099',
            'codigo_estado' => 1,
            'valor_pago' => null,
            'data_liquidacao' => null,
            'numero_operacao' => null,
        ], $this->provedor($api));
        $this->assertSame('nao_identificado', $semWebhook->situacao);
        $this->assertSame(0, $api->chamadas);
        $this->assertFalse($semWebhook->quitouRecebivel);
    }

    public function testHomologacaoNaoConsultaEOReplayEstouraATaxa(): void
    {
        [$conciliador, $nucleo, $memoria, $api] = $this->montar(3);
        $this->titulo($nucleo, 'emitido');
        $homolog = new ContextoIntegracao('escola-a', 4, '11111111-1111-4111-8111-111111111111', AmbienteBancario::Homologacao, 1, 'banco_do_brasil');
        $resposta = $conciliador->receber($homolog, $this->corpo(1, '1350.00'), true);
        $this->assertSame('fora_do_sandbox', $resposta->situacao);
        $this->assertSame('emitido', $nucleo->titulo(1)['status']);
        $this->assertSame([], $memoria->jobs);
        $bloqueado = $conciliador->processar($homolog, ['nosso_numero' => self::NOSSO, 'codigo_estado' => 1], $this->provedor($api));
        $this->assertSame('bloqueado', $bloqueado->situacao);
        $this->assertSame(0, $api->chamadas);
        $this->assertSame('emitido', $nucleo->titulo(1)['status']);

        $primeiro = $conciliador->receber($this->contexto(), $this->corpo(1, '1350.00'), true);
        $segundo = $conciliador->receber($this->contexto(), $this->corpo(2, '1350.00', '10055681'), true);
        $terceiro = $conciliador->receber($this->contexto(), $this->corpo(1, '1350.00', '10055682', '14/06/2025 09:00:00'), true);
        $this->assertSame(200, $primeiro->http);
        $this->assertSame(200, $segundo->http);
        $this->assertSame(429, $terceiro->http);
    }

    /** @return array{0:ConciliadorWebhookBancoDoBrasil,1:NucleoMemoria,2:FilaMemoria,3:TransporteCobrancaFase06,4:LiquidacaoEspiaoFase06} */
    private function montar(int $limite = 30): array
    {
        $nucleo = new NucleoMemoria();
        $memoria = new FilaMemoria();
        $api = new TransporteCobrancaFase06();
        $espiao = new LiquidacaoEspiaoFase06();
        $conciliador = new ConciliadorWebhookBancoDoBrasil(
            $nucleo,
            new FilaBancaria($memoria),
            new ContadorTaxaMemoria($limite),
            new BaixaRecebivelService($espiao)
        );
        return [$conciliador, $nucleo, $memoria, $api, $espiao];
    }

    private function provedor(TransporteCobrancaFase06 $api): ProvedorCobrancaBancoDoBrasil
    {
        return new ProvedorCobrancaBancoDoBrasil([
            'numeroConvenio' => '1234567',
            'client_id' => 'cliente-bb',
            'client_secret' => 'segredo-bb',
            'gw-dev-app-key' => '0021239456d80136bebf00505689bed',
        ], new ClienteOAuthBancoDoBrasil(new TransporteTokenFase06(), new \App\Modulos\Bancario\Servicos\CacheTokenMemoria()), $api);
    }

    private function contexto(int $integracaoId = 4): ContextoIntegracao
    {
        return new ContextoIntegracao('escola-a', $integracaoId, '11111111-1111-4111-8111-111111111111', AmbienteBancario::Sandbox, 1, 'banco_do_brasil');
    }

    private function titulo(NucleoMemoria $nucleo, string $status): void
    {
        $nucleo->inserirTitulo([
            'integracao_id' => 4,
            'ambiente' => 'sandbox',
            'origem_tipo' => 'parcela',
            'origem_id' => 15,
            'status' => $status,
            'nosso_numero' => self::NOSSO,
            'valor_original' => '1500.00',
            'valor_desconto' => '150.00',
        ]);
    }

    /** @return array<string,mixed> */
    private function payload(FilaMemoria $memoria, int $indice = 0): array
    {
        $jobs = array_values($memoria->jobs);
        return $jobs[$indice]['payload'];
    }

    private function corpo(int $estado, ?string $valor, string $operacao = '10055680', string $data = '12/06/2025 16:29:30', string $id = self::NOSSO): string
    {
        $pago = $valor === null ? '' : ',"valorPagoSacado":' . $valor;
        return '{"id":"' . $id . '","codigoEstadoBaixaOperacional":' . $estado . $pago
            . ',"numeroOperacao":' . $operacao . ',"dataLiquidacao":"' . $data
            . '","nomePortador":"CINE VENTURA","identidadePortador":"98959112000179"}';
    }
}
