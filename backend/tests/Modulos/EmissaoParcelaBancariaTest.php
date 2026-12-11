<?php

namespace Tests\Modulos;

use App\Core\Database;
use App\Modulos\Bancario\Contracts\TransporteApiBancario;
use App\Modulos\Bancario\Contracts\TransporteHttpBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ClienteOAuthBancoDoBrasil;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ProvedorCobrancaBancoDoBrasil;
use App\Modulos\Bancario\Servicos\CacheTokenMemoria;
use App\Modulos\Bancario\Servicos\EmissaoParcelaBancaria;
use PDO;
use PHPUnit\Framework\TestCase;

final class TokenEmissaoParcela implements TransporteHttpBancario
{
    public function postFormulario(string $url, array $campos, array $cabecalhos): array
    {
        return ['status' => 200, 'corpo' => '{"access_token":"t","expires_in":3600,"token_type":"Bearer"}'];
    }
}

/** Banco falso: registra o POST e responde a consulta com o estado configurado. */
final class BancoEmissaoParcela implements TransporteApiBancario
{
    /** @var list<array{metodo:string,url:string,corpo:?string}> */
    public array $pedidos = [];
    public string $consulta = '{"codigoEstadoTituloCobranca":1,"valorPagoSacado":0}';
    public int $statusBaixa = 200;
    public int $statusPagar = 200;
    public string $corpoBaixa = '{"numeroContratoCobranca":"19581316","dataBaixa":"10.12.2026","horarioBaixa":"10:00:00"}';

    public function enviar(string $metodo, string $url, ?string $corpo, array $cabecalhos): array
    {
        $this->pedidos[] = ['metodo' => $metodo, 'url' => $url, 'corpo' => $corpo];
        if ($metodo === 'POST' && str_contains($url, '/boletos-pix/pagar')) {
            return ['status' => $this->statusPagar, 'timeout' => null, 'corpo' => $this->statusPagar === 200 ? '{}' : '{"erros":[{"codigo":"1","mensagem":"Pix nao encontrado"}]}'];
        }
        if ($metodo === 'POST' && str_contains($url, '/baixar')) {
            return ['status' => $this->statusBaixa, 'timeout' => null, 'corpo' => $this->corpoBaixa];
        }
        if ($metodo === 'POST') {
            $pedido = json_decode((string) $corpo, true);
            $numero = (string) ($pedido['numeroTituloCliente'] ?? '');
            return ['status' => 201, 'timeout' => null, 'corpo' => json_encode([
                'numero' => $numero,
                'linhaDigitavel' => '00190000090312855725764876225174616680000001234',
                'codigoBarraNumerico' => '00196166800000012340000003128557256487622517',
                'qrCode' => ($pedido['indicadorPix'] ?? 'N') === 'S' ? ['emv' => '00020101021226pix'] : null,
            ])];
        }
        return ['status' => 200, 'timeout' => null, 'corpo' => $this->consulta];
    }
}

/**
 * Boleto da parcela pela API: dados do CNAB, rota da escola, produção quita pelo serviço único.
 */
final class EmissaoParcelaBancariaTest extends TestCase
{
    private PDO $pdo;
    private BancoEmissaoParcela $banco;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite indisponível.');
        }
        $pdo = class_exists(\Pdo\Sqlite::class) ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $agora = static fn () => date('Y-m-d H:i:s');
        $pdo instanceof \Pdo\Sqlite ? $pdo->createFunction('NOW', $agora, 0) : $pdo->sqliteCreateFunction('NOW', $agora, 0);
        foreach ([
            'CREATE TABLE bancario_contas (id INTEGER PRIMARY KEY, agencia TEXT, digito_agencia TEXT, numero_conta TEXT, digito_conta TEXT, documento_beneficiario TEXT, metadados TEXT)',
            'CREATE TABLE bancario_integracoes (id INTEGER PRIMARY KEY, uuid TEXT, nome TEXT, provedor_codigo TEXT, ambiente TEXT, status TEXT, configuracoes TEXT, capacidades TEXT,
                versao_credencial INT, ultima_conexao_em TEXT, ultimo_sucesso_em TEXT, ultimo_erro_em TEXT, conta_id INT)',
            'CREATE TABLE bancario_rotas (id INTEGER PRIMARY KEY, finalidade TEXT, categoria TEXT, unidade_id INT, modalidade TEXT, ambiente TEXT, integracao_id INT,
                prioridade INT, vigencia_inicio TEXT, vigencia_fim TEXT, ativo INT)',
            'CREATE TABLE bancario_operacoes (id INTEGER PRIMARY KEY, integracao_id INT, ambiente TEXT, origem_tipo TEXT, origem_id INT, versao INT, operacao TEXT,
                chave_idempotencia TEXT UNIQUE, status TEXT, titulo_id INT, UNIQUE (integracao_id, ambiente, origem_tipo, origem_id, versao, operacao))',
            'CREATE TABLE bancario_titulos (id INTEGER PRIMARY KEY, integracao_id INT, ambiente TEXT, origem_tipo TEXT, origem_id INT, versao INT, metodo TEXT,
                id_externo TEXT, nosso_numero TEXT, seu_numero TEXT, txid TEXT, valor_original TEXT, valor_desconto TEXT, valor_multa TEXT, valor_juros TEXT,
                valor_pago TEXT, data_vencimento TEXT, expira_em TEXT, codigo_barras TEXT, linha_digitavel TEXT, pix_copia_cola TEXT, status TEXT,
                status_provedor TEXT, emitido_em TEXT, pago_em TEXT, cancelado_em TEXT, snapshot_regras TEXT)',
            'CREATE TABLE bancario_logs (id INTEGER PRIMARY KEY, integracao_id INT, ambiente TEXT, ator TEXT, acao TEXT, resultado TEXT, detalhe TEXT)',
            'CREATE TABLE bancario_titulo_eventos (id INTEGER PRIMARY KEY, titulo_id INT, evento TEXT, status_anterior TEXT, status_novo TEXT)',
            'CREATE TABLE bancario_conciliacoes (id INTEGER PRIMARY KEY, titulo_id INT, origem_tipo TEXT, origem_id INT, tipo_divergencia TEXT, resolucao TEXT, evidencia TEXT)',
            'CREATE TABLE cnab_carteiras (id INTEGER PRIMARY KEY, convenio TEXT)',
            'CREATE TABLE cnab_titulos (id INTEGER PRIMARY KEY, carteira_id INT, origem_tipo TEXT, origem_id INT, status_bancario TEXT, nosso_numero TEXT)',
            'CREATE TABLE finance_installments (id INTEGER PRIMARY KEY, contract_id INT, status TEXT, valor_cobrado REAL, valor_pago REAL, data_pagamento TEXT, updated_at TEXT)',
            'CREATE TABLE finance_payments (id INTEGER PRIMARY KEY, installment_id INT UNIQUE, valor TEXT, data_pagamento TEXT, forma_pagamento TEXT, referencia TEXT, observacoes TEXT, registrado_por INT)',
            'CREATE TABLE finance_audit (id INTEGER PRIMARY KEY, entidade TEXT, entidade_id INT, acao TEXT, dados_antes TEXT, dados_depois TEXT, usuario_id INT, usuario_nome TEXT, ip TEXT)',
        ] as $ddl) {
            $pdo->exec($ddl);
        }
        $pdo->exec("INSERT INTO bancario_contas (id) VALUES (1)");
        $pdo->exec("INSERT INTO bancario_integracoes (id, uuid, configuracoes, nome, provedor_codigo, ambiente, status, versao_credencial, conta_id) VALUES
            (1, '11111111-1111-4111-8111-111111111111', '{\"pagadorTeste\":\"111.444.777-35\"}', 'teste', 'banco_do_brasil', 'sandbox', 'validando', 1, 1),
            (2, '22222222-2222-4222-8222-222222222222', NULL, 'producao', 'banco_do_brasil', 'producao', 'ativo', 1, 1)");
        $pdo->exec("INSERT INTO cnab_carteiras VALUES (1, '3128557')");
        $this->pdo = $pdo;
        $this->banco = new BancoEmissaoParcela();
        Database::setCurrentInstance(Database::createFromPdo($pdo));
    }

    protected function tearDown(): void
    {
        Database::setCurrentInstance(null);
    }

    public function testSemRotaPedeParaCadastrar(): void
    {
        $this->assertNull($this->servico()->ambienteDisponivel());
        $this->expectException(BancarioException::class);
        $this->expectExceptionMessage('Rotas');
        $this->servico()->emitir(15);
    }

    /** Teste: vai o pagador de teste da integração, sem nenhum dado do responsável real. */
    public function testEmiteNoTesteComPagadorDeTesteSemDadoReal(): void
    {
        $this->rota('sandbox', 1, 'bolepix');
        $r = $this->servico()->emitir(15);

        $this->assertSame(['emitido', 'sandbox'], [$r['situacao'], $r['ambiente']]);
        $this->assertStringStartsWith('https://api.hm.bb.com.br/cobrancas/v2/boletos?', $this->banco->pedidos[0]['url']);
        $corpo = (string) $this->banco->pedidos[0]['corpo'];
        $json = json_decode($corpo, true);
        $this->assertSame('00031285571000000015', $json['numeroTituloCliente']);
        $this->assertSame('S', $json['indicadorPix']);
        $this->assertSame('10.01.2027', $json['dataVencimento'], 'Vencimento futuro fica como está.');
        $this->assertSame(11144477735, (int) $json['pagador']['numeroInscricao']);
        $this->assertSame('PAGADOR DE TESTE', $json['pagador']['nome']);
        foreach (['52998224725', 'Responsável Teste', 'Rua das Flores', 'resp@exemplo.com', '01310100'] as $real) {
            $this->assertStringNotContainsString($real, $corpo, 'Dado real no boleto de teste.');
        }
    }

    public function testTesteSemPagadorConfiguradoNaoEmite(): void
    {
        $this->pdo->exec("UPDATE bancario_integracoes SET configuracoes = '{}' WHERE id = 1");
        $this->rota('sandbox', 1, 'bolepix');
        try {
            $this->servico()->emitir(15);
            $this->fail('Emitiu teste sem pagador de teste.');
        } catch (BancarioException $e) {
            $this->assertSame('pagador_teste_ausente', $e->codigo);
        }
        $this->assertSame([], $this->banco->pedidos);
    }

    /** Parcela vencida: no teste o vencimento vai para daqui a 7 dias e desconto/encargos andam junto. */
    public function testDatasDoTesteParaParcelaVencida(): void
    {
        $this->assertSame(
            ['2026-12-17', '2026-12-12', '2026-12-18'],
            EmissaoParcelaBancaria::datasDeTeste('2025-09-10', '2025-09-05', '2025-09-11', '2026-12-10')
        );
        $this->assertSame(['2026-12-17', null, '2026-12-18'], EmissaoParcelaBancaria::datasDeTeste('2025-09-10', '2025-01-01', '2025-09-11', '2026-12-10'),
            'Desconto que cairia no passado sai.');
        $this->assertSame(['2027-01-10', '2027-01-05', null], EmissaoParcelaBancaria::datasDeTeste('2027-01-10', '2027-01-05', null, '2026-12-10'));
    }

    /** Produção: responsável, endereço e encargos da parcela (os mesmos do CNAB), datas reais. */
    public function testProducaoLevaResponsavelEnderecoEEncargos(): void
    {
        $this->rota('producao', 2, 'boleto');
        $this->servico()->emitir(15);
        $corpo = json_decode((string) $this->banco->pedidos[0]['corpo'], true);
        $this->assertSame(812.45, $corpo['valorOriginal']);
        $this->assertSame('10.01.2027', $corpo['dataVencimento']);
        $this->assertSame(['tipo' => 1, 'dataExpiracao' => '05.01.2027', 'valor' => 40.62], $corpo['desconto']);
        $this->assertSame(['tipo' => 1, 'valor' => 0.54], $corpo['jurosMora']);
        $this->assertSame(['tipo' => 1, 'data' => '11.01.2027', 'valor' => 16.25], $corpo['multa']);
        $this->assertSame(52998224725, (int) $corpo['pagador']['numeroInscricao']);
        $this->assertSame('Rua das Flores 10', $corpo['pagador']['endereco']);
        $this->assertSame(1310100, $corpo['pagador']['cep']);
        $this->assertSame('SP', $corpo['pagador']['uf']);
    }

    public function testProducaoEmiteEAtualizarQuitaAParcelaUmaVezSo(): void
    {
        $this->rota('sandbox', 1, 'bolepix');
        $this->rota('producao', 2, 'boleto');
        $this->pdo->exec("INSERT INTO finance_installments (id, contract_id, status, valor_cobrado) VALUES (15, 1, 'pendente', 812.45)");
        $this->assertSame('producao', $this->servico()->ambienteDisponivel());

        $r = $this->servico()->emitir(15);
        $this->assertSame(['emitido', 'producao'], [$r['situacao'], $r['ambiente']]);
        $this->assertStringStartsWith('https://api.bb.com.br/cobrancas/v2/boletos?', $this->banco->pedidos[0]['url']);
        $this->assertSame('N', json_decode((string) $this->banco->pedidos[0]['corpo'], true)['indicadorPix']);

        $this->banco->consulta = '{"codigoEstadoTituloCobranca":6,"valorPagoSacado":812.45,"dataCreditoLiquidacao":"10.01.2027"}';
        $titulo = $this->servico()->atualizar((int) $r['titulo_id']);
        $this->assertSame('pago', $titulo['situacao_atualizacao']);
        $this->assertTrue($titulo['quitou_parcela']);
        $parcela = $this->linha('SELECT status, valor_pago, data_pagamento FROM finance_installments WHERE id = 15');
        $this->assertSame('pago', $parcela['status']);
        $this->assertSame('2027-01-10', substr((string) $parcela['data_pagamento'], 0, 10));
        $this->assertSame('boleto', $this->linha('SELECT forma_pagamento FROM finance_payments WHERE installment_id = 15')['forma_pagamento']);

        $this->assertSame('ja_pago', $this->servico()->atualizar((int) $r['titulo_id'])['situacao_atualizacao']);
        $this->assertSame(1, (int) $this->linha('SELECT COUNT(*) AS n FROM finance_payments')['n']);
    }

    public function testProducaoPulaNossoNumeroQueOCnabJaUsou(): void
    {
        $this->rota('producao', 2, 'boleto');
        $this->pdo->exec("INSERT INTO cnab_titulos VALUES (1, 1, 'parcela', 999, 'liquidado', '1000000015')");
        $this->servico()->emitir(15);
        $corpo = json_decode((string) $this->banco->pedidos[0]['corpo'], true);
        $this->assertSame('00031285572000000015', $corpo['numeroTituloCliente']);
    }

    public function testProducaoRecusaQuandoOCnabTemBoletoAtivo(): void
    {
        $this->rota('producao', 2, 'boleto');
        $this->pdo->exec("INSERT INTO cnab_titulos VALUES (1, 1, 'parcela', 15, 'registrado', '0000000500')");
        try {
            $this->servico()->emitir(15);
            $this->fail('Emitiu com boleto CNAB ativo.');
        } catch (BancarioException $e) {
            $this->assertSame('boleto_em_outro_canal', $e->codigo);
        }
        $this->assertSame([], $this->banco->pedidos);
    }

    /** A tela e a emissão acham a rota pela unidade da parcela (rota cadastrada por unidade). */
    public function testRotaDaUnidadeApareceParaAParcelaDaquelaUnidade(): void
    {
        $this->rota('sandbox', 1, 'bolepix', 1);
        $this->assertSame('sandbox', $this->servico([1])->ambienteDaParcela(15, 'mensalidade'));
        $this->assertNull($this->servico([2])->ambienteDaParcela(15, 'mensalidade'), 'Parcela de outra unidade não usa a rota.');
        $this->assertSame('sandbox', $this->servico([1])->emitir(15)['ambiente']);
    }

    /** Parcela sem unidade usa a rota de todas as unidades; a da unidade ganha quando existe. */
    public function testParcelaSemUnidadeUsaRotaDeTodasAsUnidades(): void
    {
        $this->rota('sandbox', 1, 'bolepix', 1);
        $this->assertNull($this->servico([])->ambienteDaParcela(15, 'mensalidade'), 'Só rota de unidade: parcela sem unidade fica sem rota.');
        $this->rota('sandbox', 1, 'boleto', null);
        $this->assertSame('sandbox', $this->servico([])->ambienteDaParcela(15, 'mensalidade'));
        $this->servico([1])->emitir(15);
        $this->assertSame('S', json_decode((string) $this->banco->pedidos[0]['corpo'], true)['indicadorPix'], 'Rota da unidade (BolePix) vence a de todas.');
    }

    /** @param list<int> $unidades */
    public function testBaixaOBoletoEmAbertoEDeixaEmitirOutro(): void
    {
        $this->rota('sandbox', 1, 'bolepix');
        $r = $this->servico()->emitir(15);

        $b = $this->servico()->baixar((int) $r['titulo_id']);
        $this->assertSame('baixado', $b['situacao']);
        $ultimo = end($this->banco->pedidos);
        $this->assertSame('POST', $ultimo['metodo']);
        $this->assertStringStartsWith('https://api.hm.bb.com.br/cobrancas/v2/boletos/00031285571000000015/baixar?', $ultimo['url']);
        $this->assertSame(['numeroConvenio' => 3128557], json_decode((string) $ultimo['corpo'], true));
        $this->assertSame('cancelado', $this->linha('SELECT status FROM bancario_titulos WHERE id = ' . (int) $r['titulo_id'])['status']);
        $this->assertStringContainsString('Boleto baixado', EmissaoParcelaBancaria::mensagemBaixa($b));

        $novo = $this->servico()->emitir(15);
        $this->assertSame('emitido', $novo['situacao'], 'Depois da baixa a parcela recebe boleto novo.');
        $this->assertNotSame($r['titulo_id'], $novo['titulo_id']);
    }

    public function testBoletoPagoNaoEBaixadoEAParcelaQuita(): void
    {
        $this->rota('producao', 2, 'boleto');
        $this->pdo->exec("INSERT INTO finance_installments (id, contract_id, status, valor_cobrado) VALUES (15, 1, 'pendente', 812.45)");
        $r = $this->servico()->emitir(15);
        $this->banco->consulta = '{"codigoEstadoTituloCobranca":6,"valorPagoSacado":812.45,"dataCreditoLiquidacao":"10.01.2027"}';

        $b = $this->servico()->baixar((int) $r['titulo_id']);
        $this->assertSame('pago', $b['situacao']);
        foreach ($this->banco->pedidos as $pedido) {
            $this->assertStringNotContainsString('/baixar', $pedido['url'], 'Boleto pago não vai para baixa.');
        }
        $this->assertSame('pago', $this->linha('SELECT status FROM finance_installments WHERE id = 15')['status']);
        $this->assertStringStartsWith('O boleto não foi baixado', EmissaoParcelaBancaria::mensagemBaixa($b));
    }

    public function testBaixaRecusadaPeloBancoMantemOBoletoEMostraOMotivo(): void
    {
        $this->rota('sandbox', 1, 'bolepix');
        $r = $this->servico()->emitir(15);
        $this->banco->statusBaixa = 400;
        $this->banco->corpoBaixa = '{"erros":[{"codigo":"4874915","mensagem":"Titulo ja baixado ou liquidado"}]}';

        $b = $this->servico()->baixar((int) $r['titulo_id']);
        $this->assertSame('falha', $b['situacao']);
        $this->assertStringContainsString('Titulo ja baixado', (string) $b['motivo']);
        $this->assertSame('emitido', $this->linha('SELECT status FROM bancario_titulos WHERE id = ' . (int) $r['titulo_id'])['status']);
    }

    public function testPdfDoBoletoDeTesteTemLinhaPixEPagadorDeTeste(): void
    {
        $this->rota('sandbox', 1, 'bolepix');
        $r = $this->servico()->emitir(15);

        $pagina = $this->servico()->paginaBoleto((int) $r['titulo_id']);
        $this->assertSame('teste', $pagina['modo']);
        $this->assertSame('PAGADOR DE TESTE', $pagina['titulo']['pagador_nome']);
        $this->assertSame('11144477735', $pagina['titulo']['pagador_documento']);
        $this->assertSame('00031285571000000015', $pagina['boleto']['nosso_numero_impresso']);
        $this->assertSame('00190.00009 03128.557257 64876.225174 6 16680000001234', $pagina['boleto']['linha_digitavel']);
        $this->assertSame('2027-01-05', $pagina['titulo']['data_desconto'], 'Desconto 5 dias antes do vencimento, como na parcela.');
        $this->assertSame('00020101021226pix', $pagina['pix']);
        $this->assertStringNotContainsString('52998224725', json_encode($pagina));

        $pdf = (new \App\Modulos\Cnab\Bb\Services\CnabBoletoService())->pdfDaApi($pagina);
        $texto = preg_replace('/\s+/u', ' ', (new \Smalot\PdfParser\Parser())->parseContent($pdf)->getText());
        $this->assertStringContainsString('00190.00009 03128.557257 64876.225174 6 16680000001234', $texto);
        $this->assertStringContainsString('Pague com Pix PIX COPIA E COLA 00020101021226pix', $texto);
        $this->assertStringContainsString('NÃO PAGÁVEL', $texto);
        // Desconto, juros e multa saem uma vez só, da ficha (que lê o título), sem repetir nas instruções.
        $this->assertSame(1, substr_count($texto, 'Juros de mora: R$ 0,54 ao dia'), $texto);
        $this->assertSame(1, substr_count($texto, 'Multa: R$ 16,25'), $texto);
        $this->assertSame(1, substr_count($texto, 'Desconto: R$ 40,62 até 05/01/2027'), $texto);
    }

    public function testPdfDeProducaoLevaOResponsavelESoSaiComBoletoEmAberto(): void
    {
        $this->rota('producao', 2, 'boleto');
        $r = $this->servico()->emitir(15);
        $pagina = $this->servico()->paginaBoleto((int) $r['titulo_id']);
        $this->assertSame('oficial', $pagina['modo']);
        $this->assertSame(['Responsável Teste', '52998224725', 'SP'], [
            $pagina['titulo']['pagador_nome'], $pagina['titulo']['pagador_documento'], $pagina['titulo']['pagador_uf'],
        ]);
        $this->assertSame('', $pagina['pix'], 'Boleto sem Pix não mostra QR.');

        $this->servico()->baixar((int) $r['titulo_id']);
        $this->expectException(BancarioException::class);
        $this->servico()->paginaBoleto((int) $r['titulo_id']);
    }

    public function testAtualizarConfereOQueOBancoGravouEAvisaDiferencaUmaVez(): void
    {
        $this->rota('sandbox', 1, 'bolepix');
        $r = $this->servico()->emitir(15);
        $igual = '{"codigoEstadoTituloCobranca":1,"valorPagoSacado":0,"dataVencimentoTituloCobranca":"10.01.2027",'
            . '"valorOriginalTituloCobranca":812.45,"valorDescontoTitulo":40.62,"valorMultaTituloCobranca":16.25,"valorJuroMoraTitulo":0.54}';
        $this->banco->consulta = $igual;
        $t = $this->servico()->atualizar((int) $r['titulo_id']);
        $this->assertNull($t['divergencias']);
        $this->assertStringNotContainsString('Atenção', EmissaoParcelaBancaria::mensagemAtualizacao($t));
        $this->assertStringContainsString('Conferido com o banco: valor, vencimento, desconto, multa, juros.', EmissaoParcelaBancaria::mensagemAtualizacao($t));

        $this->banco->consulta = str_replace(['16.25', '10.01.2027'], ['0.00', '11.01.2027'], $igual);
        foreach ([1, 2] as $vez) {
            $t = $this->servico()->atualizar((int) $r['titulo_id']);
            $this->assertSame('multa enviado R$ 16.25, no banco R$ 0.00; vencimento enviado 2027-01-10, no banco 2027-01-11', $t['divergencias']);
        }
        $this->assertStringContainsString('Atenção: o banco gravou diferente do que enviamos (multa enviado R$ 16.25',
            EmissaoParcelaBancaria::mensagemAtualizacao($t));
        $this->assertSame(1, (int) $this->linha("SELECT COUNT(*) AS n FROM bancario_conciliacoes WHERE tipo_divergencia = 'valores_divergentes'")['n'],
            'A mesma diferença não vira pendência nova a cada clique.');
    }

    public function testResponsavelSoVeBoletoDeProducaoEmAbertoDoProprioFilho(): void
    {
        $this->pdo->exec('CREATE TABLE finance_contracts (id INTEGER PRIMARY KEY, aluno_id INT)');
        $this->pdo->exec('INSERT INTO finance_contracts VALUES (1, 7), (2, 8)');
        $this->pdo->exec("INSERT INTO finance_installments (id, contract_id, status) VALUES (50, 1, 'pendente'), (51, 1, 'pendente'), (52, 1, 'pendente'), (53, 2, 'pendente')");
        $barras = '00190000090312855700000000500000100000045000';
        foreach ([
            [1, 'producao', 50, 'cancelado', $barras, null],   // baixado: não aparece
            [2, 'producao', 50, 'emitido', $barras, '000201pix'], // o atual
            [3, 'sandbox', 51, 'emitido', $barras, '000201pix'],  // teste: nunca chega aos pais
            [4, 'producao', 52, 'pago', $barras, null],        // pago: nada a pagar
            [5, 'producao', 53, 'vencido', $barras, null],     // de outro aluno
        ] as [$id, $amb, $parcela, $status, $cb, $pix]) {
            $st = $this->pdo->prepare("INSERT INTO bancario_titulos (id, ambiente, origem_tipo, origem_id, status, codigo_barras, pix_copia_cola) VALUES (?, ?, 'parcela', ?, ?, ?, ?)");
            $st->execute([$id, $amb, $parcela, $status, $cb, $pix]);
        }
        $servico = $this->servico();

        $vistos = $servico->boletosDoResponsavel([50, 51, 52, 53]);
        $chaves = array_keys($vistos);
        sort($chaves);
        $this->assertSame([50, 53], $chaves);
        $this->assertSame(2, $vistos[50]['id']);
        $this->assertSame('000201pix', $vistos[50]['pix_copia_cola']);
        $this->assertSame(\App\Modulos\Cnab\Bb\Util\CnabBoletoCodigo::linhaDigitavel($barras), $vistos[50]['linha_digitavel']);
        $this->assertNull($vistos[53]['pix_copia_cola'], 'Boleto sem Pix: só a linha.');

        $this->assertTrue($servico->boletoDoAluno(2, 7));
        $this->assertFalse($servico->boletoDoAluno(1, 7), 'Boleto baixado não abre.');
        $this->assertFalse($servico->boletoDoAluno(3, 7), 'Boleto de teste não abre para os pais.');
        $this->assertFalse($servico->boletoDoAluno(5, 7), 'Boleto de outro aluno não abre.');
        $this->assertTrue($servico->boletoDoAluno(5, 8));
    }

    public function testSimularPagamentoNoTesteMandaOPixENaoMexeNoTitulo(): void
    {
        $this->rota('sandbox', 1, 'bolepix');
        $r = $this->servico()->emitir(15);
        $antes = $this->linha('SELECT status FROM bancario_titulos WHERE id = ' . (int) $r['titulo_id'])['status'];

        $s = $this->servico()->simularPagamentoTeste((int) $r['titulo_id']);
        $this->assertSame('enviado', $s['situacao']);
        $ultimo = end($this->banco->pedidos);
        $this->assertStringStartsWith('https://api.hm.bb.com.br/testes-portal-desenvolvedor/v1/boletos-pix/pagar?gw-dev-app-key=', $ultimo['url']);
        $this->assertSame(['pix' => '00020101021226pix'], json_decode((string) $ultimo['corpo'], true));
        $this->assertSame($antes, $this->linha('SELECT status FROM bancario_titulos WHERE id = ' . (int) $r['titulo_id'])['status'], 'Quem quita é o Atualizar.');
        $this->assertStringContainsString('Clique em Atualizar', EmissaoParcelaBancaria::mensagemSimulacao($s));

        $this->banco->statusPagar = 400;
        $f = $this->servico()->simularPagamentoTeste((int) $r['titulo_id']);
        $this->assertSame('falha', $f['situacao']);
        $this->assertStringContainsString('Pix nao encontrado', EmissaoParcelaBancaria::mensagemSimulacao($f));
    }

    public function testSimularPagamentoRecusaProducaoEBoletoSemPix(): void
    {
        $this->rota('sandbox', 1, 'boleto');
        $semPix = $this->servico()->emitir(15);
        $this->pdo->exec("INSERT INTO bancario_titulos (id, integracao_id, ambiente, origem_tipo, origem_id, versao, metodo, status, pix_copia_cola)
            VALUES (90, 2, 'producao', 'parcela', 16, 1, 'bolepix', 'emitido', '000201pix')");
        foreach ([(int) $semPix['titulo_id'] => 'sem Pix', 90 => 'só existe no ambiente de teste'] as $id => $motivo) {
            $pedidos = count($this->banco->pedidos);
            try {
                $this->servico()->simularPagamentoTeste($id);
                $this->fail('Simulou o título ' . $id);
            } catch (\App\Modulos\Bancario\Exceptions\BancarioException $e) {
                $this->assertStringContainsString($motivo, $e->getMessage());
            }
            $this->assertCount($pedidos, $this->banco->pedidos, 'Nada vai ao banco.');
        }
    }

    public function testLoteEmiteCadaParcelaEUmaRecusaNaoParaAsOutras(): void
    {
        $this->rota('producao', 2, 'boleto');
        // A parcela 16 já tem boleto ativo em produção: a trava de emissão recusa só ela.
        $this->pdo->exec("INSERT INTO bancario_titulos (integracao_id, ambiente, origem_tipo, origem_id, versao, metodo, status, nosso_numero)
            VALUES (2, 'producao', 'parcela', 16, 1, 'boleto', 'emitido', '00031285571000000016')");

        $r = $this->servico()->emitirLote([15, 16, 17, 15, 0, -3]);
        $this->assertSame([15, 16, 17], array_column($r, 'parcela_id'), 'Repetidas e inválidas saem do lote.');
        $this->assertSame(['emitido', 'falha', 'emitido'], array_column($r, 'situacao'));
        $this->assertStringContainsString('Já existe boleto ativo', $r[1]['mensagem']);
        $this->assertSame('Boleto registrado no Banco do Brasil.', $r[0]['mensagem']);

        $this->assertCount(EmissaoParcelaBancaria::LOTE_MAXIMO, $this->servico()->emitirLote(range(100, 160)), 'Um pedido não passa do tamanho do lote.');
    }

    private function servico(array $unidades = []): EmissaoParcelaBancaria
    {
        $banco = $this->banco;
        $pdo = $this->pdo;
        $parcela = static fn (int $parcelaId): array => [
            'parcela' => ['id' => $parcelaId, 'valor_cobrado' => '812.45', 'data_vencimento' => '2027-01-10', 'categoria' => 'mensalidade',
                'responsavel_email' => 'resp@exemplo.com'],
            'documento' => '52998224725',
            'nome' => 'Responsável Teste',
            'endereco' => ['logradouro' => 'Rua das Flores 10', 'bairro' => 'Centro', 'cidade' => 'São Paulo', 'uf' => 'SP', 'cep' => '01310100'],
            'encargos' => ['valor_desconto' => '40.62', 'data_desconto' => '2027-01-05', 'valor_multa' => '16.25', 'data_multa' => '2027-01-11',
                'valor_juros_dia' => '0.54', 'data_juros' => '2027-01-11'],
        ];
        // Como CnabTituloService::dadosCobranca: recusa parcela com boleto ativo em produção (trava de emissão).
        $cobranca = static function (int $parcelaId) use ($pdo, $parcela): array {
            $ativo = $pdo->query("SELECT COUNT(*) FROM bancario_titulos WHERE origem_tipo = 'parcela' AND origem_id = " . $parcelaId
                . " AND ambiente = 'producao' AND status IN ('emitido','vencido','processando','desconhecido')")->fetchColumn();
            if ((int) $ativo > 0) {
                throw new \InvalidArgumentException('Já existe boleto ativo pela API do banco para esta parcela.');
            }
            return $parcela($parcelaId);
        };
        return new EmissaoParcelaBancaria(
            $this->pdo,
            'escola-teste',
            static fn (int $integracaoId, string $tenant): ProvedorCobrancaBancoDoBrasil => new ProvedorCobrancaBancoDoBrasil([
                'numeroConvenio' => '3128557',
                'numeroCarteira' => '17',
                'numeroVariacaoCarteira' => '35',
                'client_id' => 'cliente-bb',
                'client_secret' => 'segredo-bb',
                'gw-dev-app-key' => '0021239456d80136bebf00505689bed',
            ], new ClienteOAuthBancoDoBrasil(new TokenEmissaoParcela(), new CacheTokenMemoria()), $banco),
            $cobranca,
            static fn (int $integracaoId): ?array => null,
            static fn (int $parcelaId): array => $unidades,
            $parcela
        );
    }

    private function rota(string $ambiente, int $integracaoId, string $modalidade, ?int $unidade = null): void
    {
        $st = $this->pdo->prepare("INSERT INTO bancario_rotas (finalidade, categoria, unidade_id, modalidade, ambiente, integracao_id, prioridade, vigencia_inicio, vigencia_fim, ativo)
            VALUES ('mensalidade', NULL, ?, ?, ?, ?, 100, '2026-01-01', NULL, 1)");
        $st->execute([$unidade, $modalidade, $ambiente, $integracaoId]);
    }

    /** @return array<string,mixed> */
    private function linha(string $sql): array
    {
        return $this->pdo->query($sql)->fetch(PDO::FETCH_ASSOC) ?: [];
    }
}
