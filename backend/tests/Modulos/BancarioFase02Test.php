<?php

namespace Tests\Modulos;

use App\Modulos\Bancario\Catalogo\ContratosBancoDoBrasil;
use App\Modulos\Bancario\Contracts\LiquidacaoFinanceiraInterface;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\EventoNormalizado;
use App\Modulos\Bancario\DTO\PedidoEmissao;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Providers\BancoDoBrasil\DescritorBancoDoBrasil;
use App\Modulos\Bancario\Providers\Simulado\ProvedorSimulado;
use App\Modulos\Bancario\Repositorios\FilaMemoria;
use App\Modulos\Bancario\Repositorios\NucleoMemoria;
use App\Modulos\Bancario\Seguranca\CofreBancario;
use App\Modulos\Bancario\Seguranca\SanitizadorBancario;
use App\Modulos\Bancario\Servicos\BaixaRecebivelService;
use App\Modulos\Bancario\Servicos\EmissorTitulo;
use App\Modulos\Bancario\Servicos\FilaBancaria;
use App\Modulos\Bancario\Servicos\MaquinaEstadoTitulo;
use App\Modulos\Bancario\Servicos\ProcessadorEventoBancario;
use App\Modulos\Bancario\Servicos\RegistroProvedores;
use App\Modulos\Bancario\Servicos\RoteadorCobranca;
use PHPUnit\Framework\TestCase;

final class LiquidacaoEspiao implements LiquidacaoFinanceiraInterface
{
    public int $chamadas = 0;

    public function quitar(string $origemTipo, int $origemId, string $valor, string $forma, string $data, ?string $referencia = null): string
    {
        $this->chamadas++;
        return 'baixada';
    }
}

final class BancarioFase02Test extends TestCase
{
    public function testOpenApiOficialBateComHashENaoInventaHostPixSandbox(): void
    {
        $this->assertSame(ContratosBancoDoBrasil::SHA_COBRANCAS, ContratosBancoDoBrasil::sha256('cobrancas'));
        $this->assertSame(ContratosBancoDoBrasil::SHA_PIX, ContratosBancoDoBrasil::sha256('pix'));
        $cob = ContratosBancoDoBrasil::documento('cobrancas');
        $pix = ContratosBancoDoBrasil::documento('pix');
        $this->assertSame('3.2.2', $cob['info']['version']);
        $this->assertSame('2.10.7', $pix['info']['version']);
        $this->assertTrue(ContratosBancoDoBrasil::operacaoExiste('cobrancas', 'incluiBoletoBancarioId'));
        $this->assertTrue(ContratosBancoDoBrasil::operacaoExiste('cobrancas', 'gerarPixBoletoId'));
        $this->assertContains('https://api.sandbox.bb.com.br/cobrancas/v2', ContratosBancoDoBrasil::servidores('cobrancas'));
        $this->assertNotContains('https://api.sandbox.bb.com.br/pix/v2', ContratosBancoDoBrasil::servidores('pix'));
        $this->assertTrue(ContratosBancoDoBrasil::hostPermitido('https://api.bb.com.br/cobrancas/v2/boletos'));
        $this->assertFalse(ContratosBancoDoBrasil::hostPermitido('https://evil.example/cobrancas/v2/boletos'));
        $this->assertFalse(ContratosBancoDoBrasil::hostPermitido('http://api.bb.com.br/cobrancas/v2/boletos'));
    }

    public function testDescritorBbNaoAbreHttpELeEscoposDoContrato(): void
    {
        $bb = new DescritorBancoDoBrasil();
        $this->assertSame('https://oauth.hm.bb.com.br/oauth/token', $bb->urlDoToken(AmbienteBancario::Sandbox));
        $this->assertSame('https://oauth.hm.bb.com.br/oauth/token', $bb->urlDoToken(AmbienteBancario::Homologacao));
        $this->assertSame('https://oauth.bb.com.br/oauth/token', $bb->urlDoToken(AmbienteBancario::Producao));
        $this->assertContains('cobrancas.boletos-requisicao', $bb->escopos(AmbienteBancario::Sandbox));
        $caps = $bb->capacidades(AmbienteBancario::Homologacao);
        $this->assertTrue($caps->boleto);
        $this->assertTrue($caps->bolepix);
        $this->assertFalse($caps->pixAutomatico);
        $this->expectException(BancarioException::class);
        $bb->testarConexao($this->contexto(1, AmbienteBancario::Sandbox, 'banco_do_brasil'), []);
    }

    public function testCofreAadRotacaoEAdulteracao(): void
    {
        $cofre = new CofreBancario(['v1' => 'chave-um', 'v2' => 'chave-dois'], 'v2');
        $aadA = CofreBancario::aad('escola-a', 10, 'sandbox', 'oauth');
        $aadB = CofreBancario::aad('escola-b', 10, 'sandbox', 'oauth');
        $pacote = $cofre->cifrar('segredo-escola-a', $aadA);
        $this->assertSame('segredo-escola-a', $cofre->decifrar($pacote, $aadA));
        $resposta = $cofre->paraResposta($pacote);
        $this->assertArrayNotHasKey('ciphertext', $resposta);
        $this->assertSame('v2', $resposta['key_id']);

        $antigo = (new CofreBancario(['v1' => 'chave-um'], 'v1'))->cifrar('segredo-antigo', $aadA);
        $this->assertSame('segredo-antigo', $cofre->decifrar($antigo, $aadA));

        try {
            $cofre->decifrar($pacote, $aadB);
            $this->fail('AAD de outro tenant deveria falhar.');
        } catch (BancarioException $e) {
            $this->assertSame('cofre_aad', $e->codigo);
        }

        $adulterado = $pacote;
        $adulterado['ciphertext'] = substr($pacote['ciphertext'], 0, -1) . ($pacote['ciphertext'][-1] === 'A' ? 'B' : 'A');
        try {
            $cofre->decifrar($adulterado, $aadA);
            $this->fail('Ciphertext adulterado deveria falhar.');
        } catch (BancarioException $e) {
            $this->assertSame('cofre_adulterado', $e->codigo);
        }

        $limpo = SanitizadorBancario::limpar(['client_secret' => 'x', 'nome' => 'conta']);
        $this->assertSame('[redigido]', $limpo['client_secret']);
        $this->assertSame('conta', $limpo['nome']);
    }

    public function testRoteamentoExplicitoEAmbiguo(): void
    {
        $roteador = new RoteadorCobranca();
        $rotas = [
            $this->rota(1, 'mensalidade', 'boleto', 10),
            $this->rota(2, 'educashop', 'boleto', 10),
            $this->rota(3, 'mensalidade', 'boleto', 10, 'sandbox', 'taxa'),
        ];
        $mensal = $roteador->resolver($rotas, $this->pedido('mensalidade'), 'sandbox', 'banco_do_brasil');
        $loja = $roteador->resolver($rotas, $this->pedido('educashop', 'cobranca'), 'sandbox', 'banco_do_brasil');
        $this->assertSame(1, $mensal->integracaoId);
        $this->assertSame(2, $loja->integracaoId);

        $especifico = $roteador->resolver(
            $rotas,
            $this->pedido('mensalidade', 'parcela', 'taxa'),
            'sandbox',
            'banco_do_brasil'
        );
        $this->assertSame(3, $especifico->integracaoId);

        $this->expectException(BancarioException::class);
        $roteador->resolver([
            $this->rota(1, 'mensalidade', 'boleto', 5),
            $this->rota(2, 'mensalidade', 'boleto', 5),
        ], $this->pedido('mensalidade'), 'sandbox', 'banco_do_brasil');
    }

    public function testSimuladoNaoRodaEmProducaoENaoReemiteDepoisDoTimeout(): void
    {
        $provedor = new ProvedorSimulado();
        $registro = new RegistroProvedores();
        $registro->registrar($provedor);
        $emissor = new EmissorTitulo(new NucleoMemoria(), $registro);

        try {
            $registro->obter('simulado', AmbienteBancario::Producao);
            $this->fail('Mock em produção.');
        } catch (BancarioException $e) {
            $this->assertSame('simulado_proibido_em_producao', $e->codigo);
        }

        $nucleo = new NucleoMemoria();
        $emissor = new EmissorTitulo($nucleo, $registro);
        $ctx = $this->contexto(7, AmbienteBancario::Sandbox, 'simulado');
        $antes = $emissor->emitir($ctx, $this->pedido('mensalidade', 'parcela', null, 'boleto', 'timeout_antes'));
        $this->assertSame('timeout_antes', $antes->codigoErro);
        $this->assertSame(1, $provedor->chamadasRegistro);
        $deNovo = $emissor->emitir($ctx, $this->pedido('mensalidade', 'parcela', null, 'boleto', 'sucesso'));
        $this->assertSame('emitido', $deNovo->situacao);
        $this->assertSame(2, $provedor->chamadasRegistro);

        $provedorDepois = new ProvedorSimulado();
        $registro2 = new RegistroProvedores();
        $registro2->registrar($provedorDepois);
        $emissor2 = new EmissorTitulo(new NucleoMemoria(), $registro2);
        $ctx2 = $this->contexto(8, AmbienteBancario::Homologacao, 'simulado');
        $desconhecido = $emissor2->emitir($ctx2, $this->pedido('mensalidade', 'parcela', null, 'bolepix', 'timeout_depois', 20));
        $this->assertSame('desconhecido', $desconhecido->statusTitulo);
        $this->assertSame(1, $provedorDepois->chamadasRegistro);
        try {
            $emissor2->emitir($ctx2, $this->pedido('mensalidade', 'parcela', null, 'bolepix', 'sucesso', 20));
            $this->fail('Reemissão após timeout.');
        } catch (BancarioException $e) {
            $this->assertSame('consulta_obrigatoria', $e->codigo);
        }
        $this->assertSame(1, $provedorDepois->chamadasRegistro);
        $consultado = $emissor2->consultar($ctx2, $this->pedido('mensalidade', 'parcela', null, 'bolepix', 'sucesso', 20));
        $this->assertSame('emitido', $consultado->statusTitulo);
        $this->assertSame(1, $provedorDepois->chamadasRegistro);

        $titulo = $emissor2->consultar($ctx2, $this->pedido('mensalidade', 'parcela', null, 'bolepix', 'sucesso', 20));
        $this->assertFalse($titulo->quitouRecebivel);
    }

    public function testTresAmbientesTravaEIntegracaoOriginal(): void
    {
        $registro = new RegistroProvedores();
        $registro->registrar(new ProvedorSimulado());
        $nucleo = new NucleoMemoria();
        $emissor = new EmissorTitulo($nucleo, $registro);
        $pedido = $this->pedido('mensalidade', 'parcela', null, 'boleto', 'sucesso', 30);
        $this->assertSame('emitido', $emissor->emitir($this->contexto(1, AmbienteBancario::Sandbox, 'simulado'), $pedido)->situacao);
        $this->assertSame('emitido', $emissor->emitir($this->contexto(1, AmbienteBancario::Homologacao, 'simulado'), $pedido)->situacao);
        try {
            $emissor->emitir($this->contexto(2, AmbienteBancario::Sandbox, 'simulado'), $pedido);
            $this->fail('Outra integração não pode assumir o título ativo.');
        } catch (BancarioException $e) {
            $this->assertSame('titulo_de_outra_integracao', $e->codigo);
        }
        $ativo = $nucleo->tituloAtivo('parcela', 30, 'sandbox');
        $this->assertNotNull($ativo);
        $this->assertSame(1, (int) $ativo['integracao_id']);
    }

    public function testEventosDuplicadosForaDeOrdemEDivergenciaNaoQuitam(): void
    {
        $espiao = new LiquidacaoEspiao();
        $nucleo = new NucleoMemoria();
        $processador = new ProcessadorEventoBancario($nucleo, new MaquinaEstadoTitulo(), new BaixaRecebivelService($espiao));
        $ctx = $this->contexto(4, AmbienteBancario::Sandbox, 'simulado');
        $titulo = [
            'id' => 1,
            'integracao_id' => 4,
            'origem_tipo' => 'cobranca',
            'origem_id' => 9,
            'ambiente' => 'sandbox',
            'status' => 'emitido',
            'valor_original' => '1500.00',
        ];
        $nucleo->inserirTitulo($titulo + ['versao' => 1, 'metodo' => 'boleto', 'data_vencimento' => '2026-12-10', 'valor_desconto' => '0.00', 'valor_multa' => '0.00', 'valor_juros' => '0.00']);
        $titulo['id'] = 1;

        $evento = new EventoNormalizado('pag-1', 'pagamento', 'sim-1', '1500.00', 'pago', 'tx-1');
        $ok = $processador->aplicar($ctx, $evento, true, $titulo);
        $dup = $processador->aplicar($ctx, $evento, true, $titulo);
        $this->assertSame('pago', $ok->situacao);
        $this->assertFalse($ok->quitouRecebivel);
        $this->assertSame('duplicado', $dup->situacao);
        $this->assertSame(0, $espiao->chamadas);

        $fora = $processador->aplicar($ctx, new EventoNormalizado('reg-1', 'registro', 'sim-1', '1500.00', 'emitido'), true, ['id' => 1, 'integracao_id' => 4, 'origem_tipo' => 'cobranca', 'origem_id' => 9, 'status' => 'pago', 'valor_original' => '1500.00']);
        $this->assertSame('regressao_estado', $fora->codigoErro);
        $this->assertSame('pago', $nucleo->titulo(1)['status']);

        $div = $processador->aplicar($ctx, new EventoNormalizado('pag-2', 'pagamento', 'sim-1', '10.00', 'pago', 'tx-2'), true, $nucleo->titulo(1));
        $this->assertSame('divergencia', $div->situacao);
        $this->assertSame('pago', $nucleo->titulo(1)['status']);
        $this->assertCount(1, $nucleo->conciliacoes);
        $this->assertSame(0, $espiao->chamadas);

        $baixa = new BaixaRecebivelService($espiao);
        $this->assertSame('ambiente_nao_quita', $baixa->avaliar(AmbienteBancario::Homologacao, '10.00', '10.00', false)->codigoErro);
        $this->assertSame('fase_02', $baixa->avaliar(AmbienteBancario::Producao, '10.00', '10.00', false)->codigoErro);
        $this->assertSame(0, $espiao->chamadas);
    }

    public function testFilaLeaseExpiradoEDlq(): void
    {
        $mem = new FilaMemoria();
        $fila = new FilaBancaria($mem);
        $t0 = new \DateTimeImmutable('2026-12-04 10:00:00');
        $id = $fila->enfileirar(1, 'sandbox', 'emitir', ['client_secret' => 'nao'], $t0->format('Y-m-d H:i:s'), 3);
        $this->assertNotNull($fila->reservar('worker-a', $t0, 30));
        $this->assertNull($fila->reservar('worker-b', $t0, 30));
        $depois = $t0->modify('+31 seconds');
        $this->assertSame(1, $fila->recuperarExpirados($depois));
        $deNovo = $fila->reservar('worker-b', $depois, 30);
        $this->assertNotNull($deNovo);
        $this->assertSame($id, $deNovo['id']);
        $fila->falhar($id, 'erro', $depois);
        $this->assertSame('pendente', $mem->buscar($id)['status']);
        $tarde = $depois->modify('+10 seconds');
        $this->assertNotNull($fila->reservar('worker-c', $tarde, 30));
        $fila->falhar($id, 'erro final', $tarde);
        $this->assertSame('dlq', $mem->buscar($id)['status']);
        $this->assertNull($fila->reservar('worker-d', $tarde->modify('+1 day'), 30));
    }

    public function testAsaasEBaixaManualPermanecemEMigrationNaoMexeEmFinancePayments(): void
    {
        $raiz = dirname(__DIR__, 3);
        $checkout = file_get_contents($raiz . '/backend/app/Modulos/educashop/Services/EducaShopCheckoutAsaasService.php');
        $fulfillment = file_get_contents($raiz . '/backend/app/Modulos/educashop/Services/EducaShopPagamentoFulfillmentService.php');
        $financeiro = file_get_contents($raiz . '/backend/app/Modulos/financeiro/Controllers/FinanceController.php');
        $sql = file_get_contents($raiz . '/backend/database/migrations/2026_12_04_bancario_nucleo.sql');
        $this->assertIsString($checkout);
        $this->assertStringContainsString('asaas_master_config', (string) $checkout);
        $this->assertStringContainsString("EXTERNAL_REF_PREFIX = 'educatudo|shop|'", (string) $fulfillment);
        $this->assertStringContainsString('function installmentPay', (string) $financeiro);
        $this->assertStringNotContainsString('finance_payments', (string) $sql);
        $this->assertStringNotContainsString('escola_id', (string) $sql);
    }

    private function contexto(int $integracaoId, AmbienteBancario $ambiente, string $provedor): ContextoIntegracao
    {
        return new ContextoIntegracao('escola-teste', $integracaoId, '11111111-1111-1111-1111-111111111111', $ambiente, 1, $provedor);
    }

    private function pedido(
        string $finalidade,
        string $origem = 'parcela',
        ?string $categoria = null,
        string $metodo = 'boleto',
        string $cenario = 'sucesso',
        int $origemId = 15
    ): PedidoEmissao {
        return new PedidoEmissao(
            $origem,
            $origemId,
            1,
            $metodo,
            '1500.00',
            '0.00',
            '0.00',
            '0.00',
            '2026-12-20',
            $finalidade,
            'boleto',
            $categoria,
            null,
            $cenario
        );
    }

    /** @return array<string,mixed> */
    private function rota(int $integracao, string $finalidade, string $modalidade, int $prioridade, string $ambiente = 'sandbox', ?string $categoria = null): array
    {
        return [
            'ativo' => 1,
            'ambiente' => $ambiente,
            'finalidade' => $finalidade,
            'modalidade' => $modalidade,
            'categoria' => $categoria,
            'unidade_id' => null,
            'vigencia_inicio' => '2026-01-01',
            'vigencia_fim' => null,
            'prioridade' => $prioridade,
            'integracao_id' => $integracao,
            'provedor_codigo' => 'banco_do_brasil',
        ];
    }
}
