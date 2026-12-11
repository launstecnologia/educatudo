<?php

namespace Tests\Modulos;

use App\Modulos\Bancario\Contracts\LiquidacaoFinanceiraInterface;
use App\Modulos\Bancario\Contracts\TransporteApiBancario;
use App\Modulos\Bancario\Contracts\TransporteHttpBancario;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\DetalheBoletoConsultado;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ClienteOAuthBancoDoBrasil;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ProvedorCobrancaBancoDoBrasil;
use App\Modulos\Bancario\Repositorios\NucleoMemoria;
use App\Modulos\Bancario\Servicos\EmissaoParcelaBancaria;
use App\Modulos\Bancario\Servicos\AtualizadorTituloBancario;
use App\Modulos\Bancario\Servicos\CacheTokenMemoria;
use PHPUnit\Framework\TestCase;

final class LiquidacaoEspiaoAtualizar implements LiquidacaoFinanceiraInterface
{
    /** @var list<array<int,mixed>> */
    public array $chamadas = [];
    public string $resposta = 'baixada';

    public function quitar(string $origemTipo, int $origemId, string $valor, string $forma, string $data, ?string $referencia = null): string
    {
        $this->chamadas[] = [$origemTipo, $origemId, $valor, $forma, $data, $referencia];
        return $this->resposta;
    }
}

final class TokenAtualizar implements TransporteHttpBancario
{
    public function postFormulario(string $url, array $campos, array $cabecalhos): array
    {
        return ['status' => 200, 'corpo' => '{"access_token":"t","expires_in":3600,"token_type":"Bearer"}'];
    }
}

final class BancoAtualizar implements TransporteApiBancario
{
    /** @var array{status:int,corpo:string,timeout:?string} */
    public array $resposta = ['status' => 200, 'corpo' => '', 'timeout' => null];

    public function enviar(string $metodo, string $url, ?string $corpo, array $cabecalhos): array
    {
        return $this->resposta;
    }
}

/**
 * Botão Atualizar: a situação do título vem da consulta ao banco, por uma regra só.
 */
final class AtualizadorTituloBancarioTest extends TestCase
{
    private const NOSSO = '00031285570000000015';

    public function testBoletoPagoNoBancoViraPagoComValorEDataMasSandboxNaoQuita(): void
    {
        [$nucleo, $espiao, $banco, $atualizador] = $this->montar();
        $id = $this->titulo($nucleo, 'sandbox', 'emitido');
        $banco->resposta['corpo'] = '{"codigoEstadoTituloCobranca":6,"valorPagoSacado":450.00,"dataCreditoLiquidacao":"12.12.2026"}';

        $r = $atualizador->atualizar($this->contexto(AmbienteBancario::Sandbox), $nucleo->titulo($id), $this->provedor($banco));

        $this->assertSame('pago', $r->situacao);
        $titulo = $nucleo->titulo($id);
        $this->assertSame('pago', $titulo['status']);
        $this->assertSame('450.00', $titulo['valor_pago']);
        $this->assertSame('2026-12-12', $titulo['pago_em']);
        $this->assertSame('6 - liquidado', $titulo['status_provedor']);
        $this->assertSame([], $espiao->chamadas, 'sandbox não quita mensalidade');
    }

    public function testEmAbertoConfirmaRegistroIncertoESemRespostaNaoMexe(): void
    {
        [$nucleo, , $banco, $atualizador] = $this->montar();
        $id = $this->titulo($nucleo, 'sandbox', 'desconhecido');
        $banco->resposta['corpo'] = '{"codigoEstadoTituloCobranca":1,"valorPagoSacado":0}';
        $r = $atualizador->atualizar($this->contexto(AmbienteBancario::Sandbox), $nucleo->titulo($id), $this->provedor($banco));
        $this->assertSame('em_aberto', $r->situacao);
        $this->assertSame('emitido', $nucleo->titulo($id)['status']);
        $this->assertSame('1 - normal', $nucleo->titulo($id)['status_provedor']);

        $banco->resposta = ['status' => 503, 'corpo' => '', 'timeout' => null];
        $r = $atualizador->atualizar($this->contexto(AmbienteBancario::Sandbox), $nucleo->titulo($id), $this->provedor($banco));
        $this->assertSame('sem_resposta', $r->situacao);
        $this->assertSame('emitido', $nucleo->titulo($id)['status']);
    }

    public function testBaixadoNoBancoCancelaEPagamentoParcialViraPendencia(): void
    {
        [$nucleo, $espiao, , $atualizador] = $this->montar();
        $ctx = $this->contexto(AmbienteBancario::Producao);
        $baixado = $this->titulo($nucleo, 'producao', 'emitido', 15);
        $this->assertSame('cancelado', $atualizador->aplicar($ctx, $nucleo->titulo($baixado), new DetalheBoletoConsultado(true, '0.00', 7))->situacao);
        $this->assertSame('cancelado', $nucleo->titulo($baixado)['status']);

        $parcial = $this->titulo($nucleo, 'producao', 'emitido', 16);
        $this->assertSame('parcial', $atualizador->aplicar($ctx, $nucleo->titulo($parcial), new DetalheBoletoConsultado(true, '100.00', 18))->situacao);
        $this->assertSame('parcialmente_pago', $nucleo->titulo($parcial)['status']);
        $this->assertSame('pagamento_parcial', end($nucleo->conciliacoes)['tipo_divergencia']);
        $this->assertSame([], $espiao->chamadas);
    }

    public function testBoletoBaixadoNoSistemaNaoReabreEPagamentoDepoisDaBaixaViraPendencia(): void
    {
        [$nucleo, $espiao, , $atualizador] = $this->montar();
        foreach ([AmbienteBancario::Sandbox, AmbienteBancario::Producao] as $i => $ambiente) {
            $ctx = $this->contexto($ambiente);
            $id = $this->titulo($nucleo, $ambiente === AmbienteBancario::Producao ? 'producao' : 'sandbox', 'cancelado', 40 + $i);

            $r = $atualizador->aplicar($ctx, $nucleo->titulo($id), new DetalheBoletoConsultado(true, '0.00', 1));
            $this->assertSame('baixa_pendente', $r->situacao, 'Banco ainda em aberto: não é "em aberto" para a escola.');
            $this->assertSame('cancelado', $nucleo->titulo($id)['status']);
            $this->assertSame('1 - normal', $nucleo->titulo($id)['status_provedor']);
            $this->assertStringContainsString('baixado no sistema, mas o banco ainda mostra a situação 1 - normal',
                EmissaoParcelaBancaria::mensagemAtualizacao(['situacao_atualizacao' => $r->situacao] + $nucleo->titulo($id)));

            $r = $atualizador->aplicar($ctx, $nucleo->titulo($id), new DetalheBoletoConsultado(true, '450.00', 6, null, '2026-12-12'));
            $this->assertSame('pago_apos_baixa', $r->situacao);
            $this->assertFalse($r->quitouRecebivel);
            $this->assertSame('cancelado', $nucleo->titulo($id)['status']);
            $this->assertSame('pago_apos_baixa', end($nucleo->conciliacoes)['tipo_divergencia']);
            $this->assertStringStartsWith('Atenção: o banco informa este boleto PAGO',
                EmissaoParcelaBancaria::mensagemAtualizacao(['situacao_atualizacao' => $r->situacao, 'valor_pago' => '450.00'] + $nucleo->titulo($id)));

            $this->assertSame('cancelado', $atualizador->aplicar($ctx, $nucleo->titulo($id), new DetalheBoletoConsultado(true, '0.00', 7))->situacao);
        }
        $this->assertSame([], $espiao->chamadas, 'Pagamento em boleto baixado não quita a parcela sozinho.');
    }

    public function testProducaoQuitaAParcelaPeloServicoUnicoUmaVezSo(): void
    {
        [$nucleo, $espiao, , $atualizador] = $this->montar();
        $ctx = $this->contexto(AmbienteBancario::Producao);
        $id = $this->titulo($nucleo, 'producao', 'vencido', 812);
        $detalhe = new DetalheBoletoConsultado(true, '812.45', 6, null, '2026-12-11');

        $r = $atualizador->aplicar($ctx, $nucleo->titulo($id), $detalhe);
        $this->assertSame('pago', $r->situacao);
        $this->assertTrue($r->quitouRecebivel);
        $this->assertSame([['parcela', 812, '812.45', 'boleto', '2026-12-11', 'BB:' . self::NOSSO]], $espiao->chamadas);

        // Clicar de novo não gera segundo pagamento.
        $this->assertSame('ja_pago', $atualizador->aplicar($ctx, $nucleo->titulo($id), $detalhe)->situacao);
        $this->assertCount(1, $espiao->chamadas);
    }

    public function testParcelaJaQuitadaPorOutroCanalViraPendencia(): void
    {
        [$nucleo, $espiao, , $atualizador] = $this->montar();
        $espiao->resposta = 'ja_paga';
        $id = $this->titulo($nucleo, 'producao', 'emitido', 900);
        $r = $atualizador->aplicar($this->contexto(AmbienteBancario::Producao), $nucleo->titulo($id), new DetalheBoletoConsultado(true, '300.00', 16, null, '2026-12-09'));
        $this->assertFalse($r->quitouRecebivel);
        $this->assertSame('pagamento_duplicado', end($nucleo->conciliacoes)['tipo_divergencia']);
    }

    public function testDataDoBancoNoFormatoDoBb(): void
    {
        $this->assertSame('2026-12-12', ProvedorCobrancaBancoDoBrasil::dataDoBanco('{"dataCreditoLiquidacao":"12.12.2026"}'));
        $this->assertSame('2026-01-05', ProvedorCobrancaBancoDoBrasil::dataDoBanco('{"dataCreditoLiquidacao":"","dataRecebimentoTitulo":"05.01.2026"}'));
        $this->assertNull(ProvedorCobrancaBancoDoBrasil::dataDoBanco('{"dataCreditoLiquidacao":"31.02.2026"}'));
    }

    /** @return array{0:NucleoMemoria,1:LiquidacaoEspiaoAtualizar,2:BancoAtualizar,3:AtualizadorTituloBancario} */
    private function montar(): array
    {
        $nucleo = new NucleoMemoria();
        $espiao = new LiquidacaoEspiaoAtualizar();
        return [$nucleo, $espiao, new BancoAtualizar(), new AtualizadorTituloBancario($nucleo, $espiao)];
    }

    private function titulo(NucleoMemoria $nucleo, string $ambiente, string $status, int $origem = 15): int
    {
        return $nucleo->inserirTitulo([
            'integracao_id' => 4,
            'ambiente' => $ambiente,
            'origem_tipo' => 'parcela',
            'origem_id' => $origem,
            'status' => $status,
            'nosso_numero' => self::NOSSO,
            'valor_original' => '450.00',
            'valor_desconto' => '0.00',
        ]);
    }

    private function provedor(BancoAtualizar $banco): ProvedorCobrancaBancoDoBrasil
    {
        return new ProvedorCobrancaBancoDoBrasil([
            'numeroConvenio' => '1234567',
            'client_id' => 'cliente-bb',
            'client_secret' => 'segredo-bb',
            'gw-dev-app-key' => '0021239456d80136bebf00505689bed',
        ], new ClienteOAuthBancoDoBrasil(new TokenAtualizar(), new CacheTokenMemoria()), $banco);
    }

    private function contexto(AmbienteBancario $ambiente): ContextoIntegracao
    {
        return new ContextoIntegracao('escola-teste', 4, '11111111-1111-4111-8111-111111111111', $ambiente, 1, 'banco_do_brasil');
    }
}
