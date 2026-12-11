<?php

namespace Tests\Modulos;

use App\Core\Database;
use App\Modulos\Bancario\Catalogo\CatalogoInstituicoes;
use App\Modulos\Bancario\Contracts\TransporteApiBancario;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\PagadorBoleto;
use App\Modulos\Bancario\DTO\PedidoEmissao;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Providers\Itau\DescritorItau;
use App\Modulos\Bancario\Providers\Itau\MontadorRegistroItau;
use App\Modulos\Bancario\Providers\Itau\ProvedorCobrancaItau;
use App\Modulos\Bancario\Providers\Itau\TransporteCurlItau;
use App\Modulos\Bancario\Servicos\CacheTokenMemoria;
use App\Modulos\Bancario\Servicos\EmissaoParcelaBancaria;
use App\Modulos\Bancario\Servicos\ServicoConfiguracaoBancaria;
use PDO;
use PHPUnit\Framework\TestCase;

/** Itaú falso: token, registro (boleto e bolecode), consulta e baixa. */
final class BancoItauFalso implements TransporteApiBancario
{
    /** @var list<array{metodo:string,url:string,corpo:?string,cabecalhos:array<string,string>}> */
    public array $pedidos = [];
    public string $situacao = 'Em Aberto';
    public string $pagamento = '';
    public int $statusBaixa = 204;

    public function enviar(string $metodo, string $url, ?string $corpo, array $cabecalhos): array
    {
        $this->pedidos[] = ['metodo' => $metodo, 'url' => $url, 'corpo' => $corpo, 'cabecalhos' => $cabecalhos];
        if (str_contains($url, '/api/jwt') || str_contains($url, '/oauth/token')) {
            return ['status' => 200, 'timeout' => null, 'corpo' => '{"access_token":"tok-itau","expires_in":300,"token_type":"Bearer"}'];
        }
        if ($metodo === 'PATCH') {
            return ['status' => $this->statusBaixa, 'timeout' => null, 'corpo' => $this->statusBaixa < 300 ? '' : '{"mensagem":"Boleto já baixado"}'];
        }
        if ($metodo === 'POST') {
            $json = json_decode((string) $corpo, true);
            $data = $json['data'] ?? $json;
            $nosso = $data['dado_boleto']['dados_individuais_boleto'][0]['numero_nosso_numero'];
            $resposta = ['dado_boleto' => ['dados_individuais_boleto' => [[
                'numero_nosso_numero' => $nosso,
                'codigo_barras' => '34191090080001500000000123456789012340000081245',
                'numero_linha_digitavel' => '34191090080001500000000123456789012340000081245',
            ]]]];
            if (isset($json['dados_qrcode'])) {
                $resposta['dados_qrcode'] = ['emv' => '00020101021226itaupix', 'txid' => 'tx1'];
            }
            return ['status' => 200, 'timeout' => null, 'corpo' => (string) json_encode(isset($json['data']) ? ['data' => $resposta] : $resposta)];
        }
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $pag = $this->pagamento !== '' ? json_decode($this->pagamento, true) : null;
        return ['status' => 200, 'timeout' => null, 'corpo' => (string) json_encode(['data' => [[
            'dado_boleto' => [
                'dados_individuais_boleto' => [[
                    'numero_nosso_numero' => $q['nosso_numero'] ?? '',
                    'situacao_geral_boleto' => $this->situacao,
                    'valor_titulo' => '812.45',
                    'data_vencimento' => '2027-01-10',
                ]],
                'pagamentos_cobranca' => $pag !== null ? [$pag] : [],
            ],
        ]]])];
    }
}

/**
 * Itaú pelo mesmo caminho do BB: emitir, atualizar (quita a parcela) e baixar; o corpo segue a API de boletos v2.
 */
final class ItauCobrancaTest extends TestCase
{
    private PDO $pdo;
    private BancoItauFalso $banco;

    private const CONFIG = [
        'idBeneficiario' => '150000123456',
        'codigoCarteira' => '109',
        'chavePix' => 'financeiro@escola.com.br',
        'client_id' => 'cliente-itau',
        'client_secret' => 'segredo-itau',
        'certificado' => "-----BEGIN CERTIFICATE-----\nAAA\n-----END CERTIFICATE-----",
        'chave_privada' => "-----BEGIN PRIVATE KEY-----\nBBB\n-----END PRIVATE KEY-----",
        'pagadorTeste' => '111.444.777-35',
    ];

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
            (1, '11111111-1111-4111-8111-111111111111', '{\"pagadorTeste\":\"111.444.777-35\"}', 'teste itau', 'itau', 'sandbox', 'validando', 1, 1),
            (2, '22222222-2222-4222-8222-222222222222', NULL, 'producao itau', 'itau', 'producao', 'ativo', 1, 1)");
        $this->pdo = $pdo;
        $this->banco = new BancoItauFalso();
        Database::setCurrentInstance(Database::createFromPdo($pdo));
    }

    protected function tearDown(): void
    {
        Database::setCurrentInstance(null);
    }

    /** Boleto comum: corpo embrulhado em "data", valores de 17 dígitos, nosso número de 8, CPF como pessoa física. */
    public function testCorpoDoBoletoSemPix(): void
    {
        $corpo = (new MontadorRegistroItau())->montar($this->pedido(15, 1), $this->pagador('529.982.247-25'), self::CONFIG, false, '10000015', '2026-12-11');
        $this->assertArrayHasKey('data', $corpo);
        $d = $corpo['data'];
        $this->assertSame(['efetivacao', 'API', '150000123456'], [$d['etapa_processo_boleto'], $d['codigo_canal_operacao'], $d['beneficiario']['id_beneficiario']]);
        $b = $d['dado_boleto'];
        $this->assertSame(['boleto', '109', '01', '2026-12-11'], [$b['descricao_instrumento_cobranca'], $b['codigo_carteira'], $b['codigo_especie'], $b['data_emissao']]);
        $this->assertSame(['codigo_tipo_pessoa' => 'F', 'numero_cadastro_pessoa_fisica' => '52998224725'], $b['pagador']['pessoa']['tipo_pessoa']);
        $this->assertSame('01310100', $b['pagador']['endereco']['numero_CEP']);
        $i = $b['dados_individuais_boleto'][0];
        $this->assertSame(['10000015', '2027-01-10', '00000000000081245', 'p15-1'], [$i['numero_nosso_numero'], $i['data_vencimento'], $i['valor_titulo'], $i['texto_seu_numero']]);
        $this->assertSame(['data_desconto' => '2027-01-05', 'valor_desconto' => '00000000000004062'], $b['desconto']['descontos'][0]);
        $this->assertSame('00000000000001625', $b['multa']['valor_multa']);
        $this->assertSame('00000000000000054', $b['juros']['valor_juros']);
        $this->assertArrayNotHasKey('dados_qrcode', $d);
    }

    /** Bolecode: corpo sem embrulho, valores decimais, chave Pix da conta; CNPJ vira pessoa jurídica. */
    public function testCorpoDoBolecodeComCnpj(): void
    {
        $corpo = (new MontadorRegistroItau())->montar($this->pedido(7, 2), $this->pagador('11.222.333/0001-81'), self::CONFIG, true, '20000007', '2026-12-11');
        $this->assertArrayNotHasKey('data', $corpo);
        $this->assertSame(['chave' => 'financeiro@escola.com.br'], $corpo['dados_qrcode']);
        $b = $corpo['dado_boleto'];
        $this->assertSame(['boleto_pix', '812.45', '812.45'], [$b['descricao_instrumento_cobranca'], $b['valor_total_titulo'], $b['dados_individuais_boleto'][0]['valor_titulo']]);
        $this->assertSame('J', $b['pagador']['pessoa']['tipo_pessoa']['codigo_tipo_pessoa']);
        $this->assertSame('11222333000181', $b['pagador']['pessoa']['tipo_pessoa']['numero_cadastro_nacional_pessoa_juridica']);

        $semChave = self::CONFIG;
        $semChave['chavePix'] = '';
        $this->expectExceptionMessage('chave Pix');
        (new MontadorRegistroItau())->montar($this->pedido(7, 2), $this->pagador('52998224725'), $semChave, true, '20000007', '2026-12-11');
    }

    public function testNossoNumeroDeOitoDigitosPorVersao(): void
    {
        $p = $this->provedor();
        $this->assertSame('10000015', $p->nossoNumeroDe(1, 15));
        $this->assertSame('29999999', $p->nossoNumeroDe(2, 9999999));
        $this->assertNull($p->nossoNumeroDe(1, 10000000), 'Parcela que não cabe em 7 dígitos não gera número.');
        $this->assertNull($p->nossoNumeroDe(10, 1));
        $this->assertTrue($p->nossoNumeroValido('10000015'));
        $this->assertFalse($p->nossoNumeroValido('00031285571000000015'));
    }

    /** Token pedido uma vez e reaproveitado; toda chamada leva a apikey e ids de rastreio. */
    public function testTokenEmCacheECabecalhosDoItau(): void
    {
        $p = $this->provedor()->comPagador($this->pagador('52998224725'));
        $ctx = $this->contexto(AmbienteBancario::Sandbox);
        $r = $p->registrarBoleto($ctx, $this->pedido(15, 1), 'k1');
        $p->registrarBolePix($ctx, $this->pedido(16, 1), 'k2');

        $this->assertTrue($r->ok);
        $this->assertSame(['10000015', '34191090080001500000000123456789012340000081245'], [$r->nossoNumero, $r->linhaDigitavel]);
        $tokens = array_filter($this->banco->pedidos, static fn ($x) => str_contains($x['url'], '/api/jwt'));
        $this->assertCount(1, $tokens, 'O token de 5 minutos vale para as duas chamadas.');
        $this->assertStringContainsString('grant_type=client_credentials', (string) reset($tokens)['corpo']);
        $registro = $this->banco->pedidos[1];
        $this->assertSame('https://devportal.itau.com.br/sandboxapi/cash_management_ext_v2/v2/boletos', $registro['url']);
        $this->assertSame('cliente-itau', $registro['cabecalhos']['x-itau-apikey']);
        $this->assertSame('Bearer tok-itau', $registro['cabecalhos']['Authorization']);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $registro['cabecalhos']['x-itau-correlationID']);
        $pix = end($this->banco->pedidos);
        $this->assertSame('https://devportal.itau.com.br/sandboxapi/pix_recebimentos_ext_v2/v2/boletos-pix', $pix['url']);
        $this->assertSame('Bearer tok-itau', $pix['cabecalhos']['auth']);
    }

    /** Produção sem certificado não chama o banco. */
    public function testProducaoSemCertificadoNaoChamaOBanco(): void
    {
        $config = self::CONFIG;
        unset($config['certificado'], $config['chave_privada']);
        $p = (new ProvedorCobrancaItau($config, $this->banco, new CacheTokenMemoria()))->comPagador($this->pagador('52998224725'));
        $r = $p->registrarBoleto($this->contexto(AmbienteBancario::Producao), $this->pedido(15, 1), 'k');
        $this->assertFalse($r->ok);
        $this->assertStringContainsString('certificado', (string) $p->ultimoErro());
        $this->assertSame([], $this->banco->pedidos);
    }

    public function testSituacaoDoItauNaTabelaDoAtualizar(): void
    {
        $this->assertSame(6, ProvedorCobrancaItau::situacao([], ['situacao_geral_boleto' => 'Pago']));
        $this->assertSame(6, ProvedorCobrancaItau::situacao([], ['situacao_geral_boleto' => 'LIQUIDADO']));
        $this->assertSame(7, ProvedorCobrancaItau::situacao([], ['situacao_geral_boleto' => 'Baixado']));
        $this->assertSame(1, ProvedorCobrancaItau::situacao([], ['situacao_geral_boleto' => 'Em Aberto']));
        $this->assertSame(['812.45', '2027-01-10'], ProvedorCobrancaItau::pagamento(['pagamentos_cobranca' => [['valor_pago_total_cobranca' => '00000000000081245', 'data_inclusao_pagamento' => '2027-01-10']]], []));
    }

    public function testTransporteSoFalaComOsServidoresDoItau(): void
    {
        $this->assertTrue(TransporteCurlItau::urlPermitida('https://devportal.itau.com.br/sandboxapi/cash_management_ext_v2/v2/boletos'));
        $this->assertTrue(TransporteCurlItau::urlPermitida('https://sts.itau.com.br/api/oauth/token'));
        $this->assertFalse(TransporteCurlItau::urlPermitida('http://devportal.itau.com.br/api/jwt'), 'Só HTTPS.');
        $this->assertFalse(TransporteCurlItau::urlPermitida('https://api.hm.bb.com.br/cobrancas/v2/boletos'));
        $this->assertFalse(TransporteCurlItau::urlPermitida('https://devportal.itau.com.br.evil.com/api/jwt'));
    }

    /** A escola cadastra o Itaú: aparece na lista, aceita "Itaú" e o descritor pede ID do beneficiário e credenciais. */
    public function testCadastroDoItau(): void
    {
        $this->assertSame('itau', ServicoConfiguracaoBancaria::codigoDaEscolha('Itaú'));
        $this->assertContains('itau', ServicoConfiguracaoBancaria::PROVEDORES_ESCOLA);
        $this->assertTrue(CatalogoInstituicoes::suportada('itau'));
        $this->assertSame('itau', CatalogoInstituicoes::obter('itau', AmbienteBancario::Sandbox)->codigo());
        $erros = (new DescritorItau())->validarConfiguracao(['idBeneficiario' => '12', 'client_id' => 'x', 'certificado' => 'abc']);
        $this->assertContains('client_secret', $erros);
        $this->assertContains('idBeneficiario (agência, conta e dígito, só números)', $erros);
        $this->assertContains('certificado e chave_privada (informe os dois)', $erros);
        $this->assertSame([], (new DescritorItau())->validarConfiguracao(self::CONFIG));
    }

    /** Emitir na rota do Itaú (teste): pagador de teste, mensagem com o nome do banco. */
    public function testEmissaoDaParcelaPelaRotaDoItau(): void
    {
        $this->rota('sandbox', 1, 'bolepix');
        $r = $this->servico()->emitir(15);
        $this->assertSame(['emitido', 'sandbox'], [$r['situacao'], $r['ambiente']]);
        $this->assertSame('Boleto registrado no Itaú. Boleto de teste, não pagável.', EmissaoParcelaBancaria::mensagemEmissao($r));
        $pix = end($this->banco->pedidos);
        $this->assertStringEndsWith('/boletos-pix', $pix['url']);
        $corpo = json_decode((string) $pix['corpo'], true);
        $this->assertSame('11144477735', $corpo['dado_boleto']['pagador']['pessoa']['tipo_pessoa']['numero_cadastro_pessoa_fisica']);
        $titulo = $this->linha('SELECT nosso_numero, pix_copia_cola, status FROM bancario_titulos WHERE id = ' . (int) $r['titulo_id']);
        $this->assertSame(['10000015', '00020101021226itaupix', 'emitido'], [$titulo['nosso_numero'], $titulo['pix_copia_cola'], $titulo['status']]);
    }

    /** Produção: emitir, o Itaú informa pago, Atualizar quita a parcela uma vez só. */
    public function testProducaoItauEmiteEAtualizarQuita(): void
    {
        $this->rota('producao', 2, 'boleto');
        $this->pdo->exec("INSERT INTO finance_installments (id, contract_id, status, valor_cobrado) VALUES (15, 1, 'pendente', 812.45)");
        $r = $this->servico()->emitir(15);
        $this->assertSame('emitido', $r['situacao']);
        $registro = end($this->banco->pedidos);
        $this->assertSame('https://api.itau.com.br/cash_management/v2/boletos', $registro['url']);
        $this->assertSame('52998224725', json_decode((string) $registro['corpo'], true)['data']['dado_boleto']['pagador']['pessoa']['tipo_pessoa']['numero_cadastro_pessoa_fisica']);

        $this->banco->situacao = 'Pago';
        $this->banco->pagamento = '{"valor_pago_total_cobranca":"812.45","data_inclusao_pagamento":"2027-01-09"}';
        $t = $this->servico()->atualizar((int) $r['titulo_id']);
        $consulta = end($this->banco->pedidos);
        $this->assertStringStartsWith('https://secure.api.cloud.itau.com.br/boletoscash/v2/boletos?id_beneficiario=150000123456&codigo_carteira=109&nosso_numero=10000015', $consulta['url']);
        $this->assertSame('pago', $t['situacao_atualizacao']);
        $parcela = $this->linha('SELECT status, data_pagamento FROM finance_installments WHERE id = 15');
        $this->assertSame(['pago', '2027-01-09'], [$parcela['status'], substr((string) $parcela['data_pagamento'], 0, 10)]);
        $this->assertSame('ja_pago', $this->servico()->atualizar((int) $r['titulo_id'])['situacao_atualizacao']);
        $this->assertSame(1, (int) $this->linha('SELECT COUNT(*) AS n FROM finance_payments')['n']);
    }

    /** Baixa: PATCH no id do boleto (beneficiário + carteira + nosso número); a parcela recebe boleto novo. */
    public function testBaixaNoItauEDeixaEmitirOutro(): void
    {
        $this->rota('sandbox', 1, 'boleto');
        $r = $this->servico()->emitir(15);
        $b = $this->servico()->baixar((int) $r['titulo_id']);
        $this->assertSame('baixado', $b['situacao']);
        $ultimo = end($this->banco->pedidos);
        $this->assertSame(['PATCH', 'https://devportal.itau.com.br/sandboxapi/cash_management_ext_v2/v2/boletos/15000012345610910000015/baixa'], [$ultimo['metodo'], $ultimo['url']]);
        $this->assertStringContainsString('Boleto baixado no Itaú', EmissaoParcelaBancaria::mensagemBaixa($b));
        $novo = $this->servico()->emitir(15);
        $this->assertSame('emitido', $novo['situacao']);
        $this->assertSame('20000015', $this->linha('SELECT nosso_numero FROM bancario_titulos WHERE id = ' . (int) $novo['titulo_id'])['nosso_numero'], 'Versão 2 muda o nosso número.');
    }

    private function provedor(): ProvedorCobrancaItau
    {
        return new ProvedorCobrancaItau(self::CONFIG, $this->banco, new CacheTokenMemoria(), new MontadorRegistroItau(), static fn (): string => '2026-12-11');
    }

    private function servico(): EmissaoParcelaBancaria
    {
        $banco = $this->banco;
        $parcela = static fn (int $parcelaId): array => [
            'parcela' => ['id' => $parcelaId, 'valor_cobrado' => '812.45', 'data_vencimento' => '2027-01-10', 'categoria' => 'mensalidade'],
            'documento' => '52998224725',
            'nome' => 'Responsável Teste',
            'endereco' => ['logradouro' => 'Rua das Flores 10', 'bairro' => 'Centro', 'cidade' => 'São Paulo', 'uf' => 'SP', 'cep' => '01310100'],
            'encargos' => ['valor_desconto' => '40.62', 'data_desconto' => '2027-01-05', 'valor_multa' => '16.25', 'data_multa' => '2027-01-11',
                'valor_juros_dia' => '0.54', 'data_juros' => '2027-01-11'],
        ];
        return new EmissaoParcelaBancaria(
            $this->pdo,
            'escola-teste',
            static fn (int $integracaoId, string $tenant): ProvedorCobrancaItau => new ProvedorCobrancaItau(self::CONFIG, $banco, new CacheTokenMemoria()),
            $parcela,
            static fn (int $integracaoId): ?array => null,
            static fn (int $parcelaId): array => [],
            $parcela
        );
    }

    private function pedido(int $origemId, int $versao): PedidoEmissao
    {
        return new PedidoEmissao('parcela', $origemId, $versao, 'boleto', '812.45', '40.62', '16.25', '0.54', '2027-01-10', 'mensalidade', 'boleto',
            null, null, null, '2026-12-11', null, '2027-01-05', '2027-01-11');
    }

    private function pagador(string $documento): PagadorBoleto
    {
        $digitos = preg_replace('/\D+/', '', $documento);
        return new PagadorBoleto(strlen($digitos) === 14 ? 2 : 1, $digitos, 'Responsável Teste',
            ['endereco' => 'Rua das Flores 10', 'bairro' => 'Centro', 'cidade' => 'São Paulo', 'uf' => 'SP', 'cep' => '01310-100']);
    }

    private function contexto(AmbienteBancario $ambiente): ContextoIntegracao
    {
        return new ContextoIntegracao('escola-teste', 1, '11111111-1111-4111-8111-111111111111', $ambiente, 1, 'itau');
    }

    private function rota(string $ambiente, int $integracaoId, string $modalidade): void
    {
        $st = $this->pdo->prepare("INSERT INTO bancario_rotas (finalidade, categoria, unidade_id, modalidade, ambiente, integracao_id, prioridade, vigencia_inicio, vigencia_fim, ativo)
            VALUES ('mensalidade', NULL, NULL, ?, ?, ?, 100, '2026-01-01', NULL, 1)");
        $st->execute([$modalidade, $ambiente, $integracaoId]);
    }

    /** @return array<string,mixed> */
    private function linha(string $sql): array
    {
        return $this->pdo->query($sql)->fetch(PDO::FETCH_ASSOC) ?: [];
    }
}
