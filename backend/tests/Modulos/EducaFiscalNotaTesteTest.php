<?php

namespace Tests\Modulos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\ClienteFocus;
use App\Modulos\EducaFiscal\Infra\TransporteFocusMemoria;
use App\Modulos\EducaFiscal\Repositorios\ArmazenamentoIntencaoPdo;
use App\Modulos\EducaFiscal\Repositorios\EmpresaFiscalPdo;
use App\Modulos\EducaFiscal\Repositorios\LeituraFiscalPdo;
use App\Modulos\EducaFiscal\Repositorios\OutboxPdo;
use App\Modulos\EducaFiscal\Repositorios\WebhookFiscalPdo;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Servicos\CenarioNfse;
use App\Modulos\EducaFiscal\Servicos\EmissorServicoFiscal;
use App\Modulos\EducaFiscal\Servicos\IntencaoFiscalService;
use App\Modulos\EducaFiscal\Servicos\MaquinaEstadoFiscal;
use App\Modulos\EducaFiscal\Servicos\NotaTesteFiscal;
use App\Modulos\EducaFiscal\Servicos\ReconciliadorDocumentosFiscal;
use PHPUnit\Framework\TestCase;

/**
 * Nota de teste em homologação: corpo nacional, cenário vindo do cadastro e o caminho inteiro
 * (intenção → fila → Focus → consulta) num MySQL descartável.
 */
final class EducaFiscalNotaTesteTest extends TestCase
{
    private ?\mysqli $admin = null;
    private string $banco = '';

    protected function tearDown(): void
    {
        if ($this->admin instanceof \mysqli) {
            if ($this->banco !== '') {
                $this->admin->query('DROP DATABASE IF EXISTS `' . $this->banco . '`');
            }
            $this->admin->close();
        }
    }

    private const FORM = [
        'codigo_municipio' => '3550308',
        'codigo_tributacao_nacional_iss' => '08.01.01',
        'documento_tomador' => '123.456.789-09',
        'nome_tomador' => 'Responsável Teste',
        'valor' => '1,00',
        'descricao' => '',
        'ibs_cbs_situacao_tributaria' => '000',
        'ibs_cbs_classificacao_tributaria' => '000001',
    ];

    public function testCorpoNacionalSimplesComCpf(): void
    {
        $empresa = ['cnpj' => '48361685000128', 'crt' => '1', 'inscricao_municipal' => '12.345'];
        $corpo = NotaTesteFiscal::corpo($empresa, self::FORM, new \DateTimeImmutable('2026-12-10 15:04:05', new \DateTimeZone('America/Sao_Paulo')));

        $this->assertSame('2026-12-10T15:04:05-03:00', $corpo['data_emissao']);
        $this->assertSame(NotaTesteFiscal::SERIE_TESTE, $corpo['serie_dps']);
        $this->assertSame(261210150405, $corpo['numero_dps']);
        $this->assertSame(3550308, $corpo['codigo_municipio_emissora']);
        $this->assertSame('3550308', $corpo['codigo_municipio_prestacao']);
        $this->assertSame('080101', $corpo['codigo_tributacao_nacional_iss']);
        $this->assertSame('3', $corpo['codigo_opcao_simples_nacional'], 'Simples Nacional = optante ME/EPP.');
        $this->assertSame('1', $corpo['regime_tributario_simples_nacional']);
        $this->assertSame('12345', $corpo['inscricao_municipal_prestador']);
        $this->assertSame('12345678909', $corpo['cpf_tomador']);
        $this->assertArrayNotHasKey('cnpj_tomador', $corpo);
        $this->assertSame('1.00', $corpo['valor_servico']);
        $this->assertSame('Nota de teste em homologação.', $corpo['descricao_servico']);
        // Layout da reforma (NT-009): obrigatórios sempre; indDest vai em infDPS, antes de serv.
        $this->assertSame('0', $corpo['finalidade_emissao']);
        $this->assertSame('1', $corpo['consumidor_final']);
        $this->assertSame('0', $corpo['indicador_destinatario']);
        $this->assertSame('000', $corpo['ibs_cbs_situacao_tributaria']);
        $this->assertSame('000001', $corpo['ibs_cbs_classificacao_tributaria']);
        $this->assertArrayNotHasKey('codigo_indicador_operacao', $corpo, 'cIndOp é opcional: vazio não vai.');
    }

    public function testCorpoRegimeNormalComCnpjEValorComMilhar(): void
    {
        $empresa = ['cnpj' => '12345678000199', 'crt' => '3', 'inscricao_municipal' => null];
        $form = ['documento_tomador' => '11.222.333/0001-81', 'valor' => '1.000,00', 'codigo_indicador_operacao' => '100301', 'ibs_cbs_situacao_tributaria' => '000', 'ibs_cbs_classificacao_tributaria' => '000001'] + self::FORM;
        $corpo = NotaTesteFiscal::corpo($empresa, $form, new \DateTimeImmutable('2027-03-01 08:00:00'));

        $this->assertSame('1', $corpo['codigo_opcao_simples_nacional'], 'Regime normal = não optante.');
        $this->assertArrayNotHasKey('regime_tributario_simples_nacional', $corpo);
        $this->assertArrayNotHasKey('inscricao_municipal_prestador', $corpo);
        $this->assertSame('11222333000181', $corpo['cnpj_tomador']);
        $this->assertArrayNotHasKey('cpf_tomador', $corpo);
        $this->assertSame('1000.00', $corpo['valor_servico']);
        $this->assertSame('000', $corpo['ibs_cbs_situacao_tributaria']);
        $this->assertSame('000001', $corpo['ibs_cbs_classificacao_tributaria']);
        $this->assertSame('100301', $corpo['codigo_indicador_operacao']);
    }

    public function testReformaSemCstOuClassificacaoERecusadaAntesDeEnviar(): void
    {
        foreach ([[], ['ibs_cbs_situacao_tributaria' => '000'], ['ibs_cbs_classificacao_tributaria' => '000001', 'codigo_indicador_operacao' => '100301']] as $form) {
            try {
                NotaTesteFiscal::reforma($form);
                $this->fail('Aceitou reforma incompleta: ' . json_encode($form));
            } catch (FiscalException $e) {
                $this->assertSame('reforma_incompleta', $e->codigo);
            }
        }
    }

    public function testCorpoRecusaDadosIncompletos(): void
    {
        $empresa = ['cnpj' => '12345678000199', 'crt' => '1'];
        foreach ([
            ['codigo_municipio' => '355030'] + self::FORM,
            ['codigo_tributacao_nacional_iss' => '0801'] + self::FORM,
            ['documento_tomador' => '123'] + self::FORM,
            ['valor' => '5000,00'] + self::FORM,
            ['codigo_nbs' => '12'] + self::FORM,
        ] as $form) {
            try {
                NotaTesteFiscal::corpo($empresa, $form, new \DateTimeImmutable('2026-12-10 10:00:00'));
                $this->fail('Aceitou: ' . json_encode($form));
            } catch (FiscalException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testCenarioVemDoCadastroEPassaNaConferencia(): void
    {
        $hoje = new \DateTimeImmutable('2026-12-10');
        $c = CenarioNfse::doCadastro(['habilita_nfse' => false, 'habilita_nfsen_producao' => true], '1');
        $this->assertSame(['cenario' => 'C', 'regime' => 'simples_nacional', 'habilita_nfse' => false, 'habilita_nfsen_producao' => true], $c);
        $this->assertSame('C', CenarioNfse::conferir($c['cenario'], $c['habilita_nfse'], $c['habilita_nfsen_producao'], $c['regime'], $hoje));

        $a = CenarioNfse::doCadastro(['habilita_nfse' => true], '3');
        $this->assertSame('A', $a['cenario']);
        $this->assertNull($a['regime']);
        $this->assertSame('A', CenarioNfse::conferir($a['cenario'], $a['habilita_nfse'], $a['habilita_nfsen_producao'], $a['regime'], $hoje));

        $this->assertSame('mei', CenarioNfse::doCadastro(['habilita_nfsen_homologacao' => true], '4')['regime']);
        $this->assertNull(CenarioNfse::doCadastro(['habilita_nfe' => true], '1'), 'Sem NFS-e não há cenário.');
    }

    public function testStatusNegadoDaFocusViraRejeitado(): void
    {
        $this->assertSame('rejeitado', (new MaquinaEstadoFiscal())->aplicarStatusProvedor('processando', 'negado'));
    }

    public function testResumoGuardaNumeroLinkEErrosSemOResto(): void
    {
        $r = ReconciliadorDocumentosFiscal::resumo([
            'status' => 'erro_autorizacao',
            'numero' => '15',
            'url_danfse' => 'https://exemplo/danfse',
            'erros' => [['codigo' => 'E0014', 'mensagem' => 'DPS já existe', 'correcao' => 'Troque o número']],
            'caminho_xml_nota_fiscal' => '/arquivos/x.xml',
        ]);
        $this->assertSame('15', $r['numero']);
        $this->assertSame('https://exemplo/danfse', $r['url_danfse']);
        $this->assertSame([['codigo' => 'E0014', 'mensagem' => 'DPS já existe', 'correcao' => 'Troque o número']], $r['erros']);
        $this->assertArrayNotHasKey('caminho_xml_nota_fiscal', $r);
    }

    /**
     * Caminho inteiro no banco: emite em homologação com o token de homologação, a Focus aceita (202),
     * a consulta traz erro da prefeitura e a tela lê o motivo.
     */
    public function testEmiteNaHomologacaoPelaFilaEConsultaOErro(): void
    {
        $pdo = $this->bancoDescartavel();
        $cofre = new CofreFiscal(['v2' => CofreFiscal::chaveDaEscola('escola-teste', 'mestra-de-teste')], 'v2');
        $empresas = new EmpresaFiscalPdo($pdo);
        $empresa = $empresas->salvarEmpresa(['cnpj' => '48361685000128', 'razao_social' => 'Empresa Teste', 'crt' => '1']);
        $empresaId = (int) $empresa['id'];
        foreach (['homologacao' => 'token-homolog', 'producao' => 'token-producao'] as $ambiente => $token) {
            $integracao = $empresas->garantirIntegracao($empresaId, $ambiente);
            $empresas->salvarCredencial((int) $integracao['id'], 'token', $cofre->cifrar($token, CofreFiscal::aad('escola-teste', (int) $integracao['id'], $ambiente, 'token')));
        }
        // Cadastro feito antes de o cenário ser gravado: a nota de teste grava a partir das capacidades.
        $empresas->salvarConfiguracao($empresaId, 'homologacao', 'cadastro_focus', [
            'capacidades' => ['habilita_nfse' => false, 'habilita_nfsen_producao' => true, 'habilita_nfsen_homologacao' => true],
        ]);

        $transporte = new TransporteFocusMemoria();
        $transporte->respostas[] = ['status' => 202, 'bruto' => '{"status":"processando_autorizacao","ref":"x"}'];
        $transporte->respostas[] = ['status' => 200, 'bruto' => json_encode([
            'status' => 'erro_autorizacao',
            'erros' => [['codigo' => 'E0312', 'mensagem' => 'Código de tributação nacional inexistente', 'correcao' => 'Use um código da lista']],
        ])];
        $repo = new WebhookFiscalPdo($pdo);
        $outbox = new OutboxPdo($pdo);
        $cliente = new ClienteFocus($transporte);
        $servico = new NotaTesteFiscal(
            $empresas,
            $repo,
            new IntencaoFiscalService(new ArmazenamentoIntencaoPdo($pdo)),
            new EmissorServicoFiscal($repo, $outbox, $cliente, $cofre, 'escola-teste')
        );

        $agora = new \DateTimeImmutable('2026-12-10 15:00:00');
        $r = $servico->emitir($empresaId, self::FORM, $agora);

        $this->assertSame('processando', $r['situacao']);
        $this->assertCount(1, $transporte->enviados);
        $envio = $transporte->enviados[0];
        $this->assertSame('POST', $envio['metodo']);
        $this->assertStringStartsWith('https://homologacao.focusnfe.com.br/v2/nfsen?ref=' . $r['referencia'], $envio['url']);
        $this->assertSame('token-homolog', $envio['token'], 'Nunca o token de produção.');
        $this->assertSame('12345678909', $envio['corpo']['cpf_tomador']);
        $this->assertSame('48361685000128', $envio['corpo']['cnpj_prestador']);
        $integracaoHomolog = (int) $repo->documentoPorId($r['documento_id'])['integracao_id'];
        $this->assertSame('C', $repo->contextoNfse($integracaoHomolog)['cenario']);

        $consulta = (new ReconciliadorDocumentosFiscal($repo, $outbox, $cliente, $cofre, 'escola-teste'))
            ->consultarAgora($r['documento_id'], $agora->modify('+30 seconds'));
        $this->assertSame('rejeitado', $consulta['situacao']);
        $this->assertSame('E0312', $consulta['resumo']['erros'][0]['codigo']);
        $this->assertStringContainsString('/v2/nfsen/' . $r['referencia'], $transporte->enviados[1]['url']);

        $notas = (new LeituraFiscalPdo($pdo))->notasTeste();
        $this->assertCount(1, $notas);
        $this->assertSame('rejeitado', $notas[0]['situacao']);
        $this->assertSame('Código de tributação nacional inexistente', $notas[0]['retorno']['erros'][0]['mensagem']);
    }

    public function testCorpoMunicipalComCcmEServicoDaPrefeitura(): void
    {
        $empresa = ['cnpj' => '48361685000128', 'crt' => '3', 'inscricao_municipal' => '1.234.567-8'];
        $form = ['codigo_servico_municipal' => '02.692', 'aliquota_iss' => '2,9', 'email_tomador' => 'tomador@exemplo.com'] + self::FORM;
        $corpo = NotaTesteFiscal::corpoMunicipal($empresa, $form, new \DateTimeImmutable('2026-12-10 15:04:05', new \DateTimeZone('America/Sao_Paulo')));

        $this->assertSame('2026-12-10T15:04:05-03:00', $corpo['data_emissao']);
        $this->assertSame('1', $corpo['natureza_operacao']);
        $this->assertFalse($corpo['optante_simples_nacional'], 'Regime normal não é optante.');
        $this->assertSame(['cnpj' => '48361685000128', 'inscricao_municipal' => '12345678', 'codigo_municipio' => '3550308'], $corpo['prestador'], 'A Focus exige o município do prestador.');
        $this->assertSame(['cpf' => '12345678909', 'razao_social' => 'Responsável Teste', 'email' => 'tomador@exemplo.com'], $corpo['tomador']);
        $this->assertSame('02692', $corpo['servico']['item_lista_servico']);
        $this->assertSame('3550308', $corpo['servico']['codigo_municipio']);
        $this->assertSame('1.00', $corpo['servico']['valor_servicos']);
        $this->assertSame('2.90', $corpo['servico']['aliquota']);
        $this->assertFalse($corpo['servico']['iss_retido']);
    }

    public function testCorpoMunicipalSimplesSemAliquotaEExigeCcm(): void
    {
        $corpo = NotaTesteFiscal::corpoMunicipal(['cnpj' => '12345678000199', 'crt' => '1', 'inscricao_municipal' => '999'], ['codigo_servico_municipal' => '08567'] + self::FORM, new \DateTimeImmutable('2027-02-01 09:00:00'));
        $this->assertTrue($corpo['optante_simples_nacional']);
        $this->assertArrayNotHasKey('aliquota', $corpo['servico'], 'Em branco, a prefeitura calcula.');
        $this->assertArrayNotHasKey('email', $corpo['tomador']);

        try {
            NotaTesteFiscal::corpoMunicipal(['cnpj' => '12345678000199', 'crt' => '3', 'inscricao_municipal' => null], ['codigo_servico_municipal' => '02692'] + self::FORM, new \DateTimeImmutable('2026-12-10'));
            $this->fail('Emitiu municipal sem inscrição municipal.');
        } catch (FiscalException $e) {
            $this->assertSame('sem_inscricao_municipal', $e->codigo);
        }
        try {
            NotaTesteFiscal::corpoMunicipal(['cnpj' => '12345678000199', 'crt' => '3', 'inscricao_municipal' => '1'], self::FORM, new \DateTimeImmutable('2026-12-10'));
            $this->fail('Emitiu municipal sem código de serviço.');
        } catch (FiscalException $e) {
            $this->assertSame('servico_invalido', $e->codigo);
        }
    }

    public function testCorpoMunicipalSemMunicipioNoPrestadorUsaODoServico(): void
    {
        // Caminho do Financeiro: a regra traz só CNPJ e inscrição no prestador.
        $corpo = \App\Modulos\EducaFiscal\Servicos\CorpoNfseMunicipal::montar([
            'data_emissao' => '2026-12-10T10:00:00-03:00',
            'natureza_operacao' => '1',
            'optante_simples_nacional' => false,
            'prestador' => ['cnpj' => '12345678000199', 'inscricao_municipal' => '12345'],
            'tomador' => ['cpf' => '12345678909'],
            'servico' => ['valor_servicos' => '10.00', 'iss_retido' => false, 'item_lista_servico' => '0107', 'discriminacao' => 'Mensalidade', 'codigo_municipio' => '4106902'],
        ]);
        $this->assertSame('4106902', $corpo['prestador']['codigo_municipio']);
    }

    public function testEmpresaMunicipalEmiteNoFormatoMunicipalPelaFila(): void
    {
        $pdo = $this->bancoDescartavel();
        $cofre = new CofreFiscal(['v2' => str_repeat('k', 32)], 'v2');
        $empresas = new EmpresaFiscalPdo($pdo);
        $empresaId = (int) $empresas->salvarEmpresa(['cnpj' => '48361685000128', 'razao_social' => 'Municipal', 'crt' => '3', 'inscricao_municipal' => '12345678'])['id'];
        foreach (['homologacao' => 'token-homolog', 'producao' => 'token-producao'] as $ambiente => $token) {
            $integracao = $empresas->garantirIntegracao($empresaId, $ambiente);
            $empresas->salvarCredencial((int) $integracao['id'], 'token', $cofre->cifrar($token, CofreFiscal::aad('escola-teste', (int) $integracao['id'], $ambiente, 'token')));
        }
        $empresas->salvarConfiguracao($empresaId, 'homologacao', 'cadastro_focus', ['capacidades' => ['habilita_nfse' => true, 'habilita_nfsen_producao' => false]]);
        $this->assertSame('A', NotaTesteFiscal::cenarioDaEmpresa($empresas->resumoEmpresas()[0]));

        $transporte = new TransporteFocusMemoria();
        $transporte->respostas[] = ['status' => 202, 'bruto' => '{"status":"processando_autorizacao"}'];
        $repo = new WebhookFiscalPdo($pdo);
        $servico = new NotaTesteFiscal(
            $empresas,
            $repo,
            new IntencaoFiscalService(new ArmazenamentoIntencaoPdo($pdo)),
            new EmissorServicoFiscal($repo, new OutboxPdo($pdo), new ClienteFocus($transporte), $cofre, 'escola-teste')
        );
        $r = $servico->emitir($empresaId, ['codigo_servico_municipal' => '02692'] + self::FORM, new \DateTimeImmutable('2026-12-10 15:00:00'));

        $this->assertSame('processando', $r['situacao']);
        $envio = $transporte->enviados[0];
        $this->assertStringStartsWith('https://homologacao.focusnfe.com.br/v2/nfse?ref=' . $r['referencia'], $envio['url'], 'Municipal vai para /v2/nfse.');
        $this->assertSame('token-homolog', $envio['token']);
        $this->assertSame('12345678', $envio['corpo']['prestador']['inscricao_municipal']);
        $this->assertSame('3550308', $envio['corpo']['prestador']['codigo_municipio']);
        $this->assertSame('02692', $envio['corpo']['servico']['item_lista_servico']);
        $this->assertArrayNotHasKey('cnpj_prestador', $envio['corpo'], 'Nada do layout nacional.');
        $this->assertSame('nfse', $pdo->query('SELECT tipo FROM fiscal_documentos')->fetchColumn());
        $this->assertArrayNotHasKey('ibs_cbs_situacao_tributaria', $envio['corpo']['servico'], 'Sem a opção, layout sem reforma (Paulistana versão 1).');

        $notas = (new LeituraFiscalPdo($pdo))->notasTeste();
        $this->assertSame($envio['corpo'], $notas[0]['enviado'], 'A tela mostra exatamente o JSON que saiu para a Focus.');
        $this->assertArrayNotHasKey('snapshot', $notas[0]);
    }

    public function testCorpoMunicipalComCamposDaReformaQuandoPedido(): void
    {
        $empresa = ['cnpj' => '48361685000128', 'crt' => '3', 'inscricao_municipal' => '74884697'];
        $form = ['codigo_servico_municipal' => '02660', 'layout_reforma' => '1', 'ibs_cbs_situacao_tributaria' => '000', 'ibs_cbs_classificacao_tributaria' => '000001', 'codigo_nbs' => '1.1502.10.00', 'codigo_indicador_operacao' => '100301', 'valor' => '150,00'] + self::FORM;
        $corpo = NotaTesteFiscal::corpoMunicipal($empresa, $form, new \DateTimeImmutable('2026-12-10 12:00:00'));
        $this->assertArrayNotHasKey('ibs_cbs_situacao_tributaria', $corpo['servico'], 'CST fora do layout municipal (guia de São Paulo e exemplo do suporte da Focus).');
        $this->assertSame('000001', $corpo['servico']['ibs_cbs_classificacao_tributaria']);
        $this->assertSame('115021000', $corpo['servico']['codigo_nbs']);
        $this->assertSame('100301', $corpo['servico']['codigo_indicador_operacao']);
        // Guia da Focus para São Paulo: sem valor final cobrado, o XML sai com cLocPrestacao fora de ordem (erro 422).
        $this->assertSame('150.00', $corpo['servico']['valor_final_cobrado']);
        $this->assertSame('0.00', $corpo['servico']['valor_ipi']);
        $this->assertSame(['0', '1', '0', '0'], [$corpo['finalidade_emissao'], $corpo['consumidor_final'], $corpo['indicador_destinatario'], $corpo['exigibilidade_suspensa']], 'Indicadores da reforma vão na raiz.');
        $this->assertArrayNotHasKey('finalidade_emissao', $corpo['servico']);

        try {
            NotaTesteFiscal::corpoMunicipal($empresa, ['codigo_nbs' => ''] + $form, new \DateTimeImmutable('2026-12-10'));
            $this->fail('Layout da reforma municipal sem NBS.');
        } catch (FiscalException $e) {
            $this->assertSame('reforma_incompleta', $e->codigo);
        }

        // Outro município, Simples, sem a opção: nenhum campo da reforma, mesmo com CST preenchido no formulário.
        $sem = NotaTesteFiscal::corpoMunicipal(['cnpj' => '12345678000199', 'crt' => '1', 'inscricao_municipal' => '55'], ['codigo_municipio' => '4106902', 'codigo_servico_municipal' => '0801', 'ibs_cbs_situacao_tributaria' => '000', 'ibs_cbs_classificacao_tributaria' => '000001'] + self::FORM, new \DateTimeImmutable('2027-03-01'));
        $this->assertArrayNotHasKey('ibs_cbs_situacao_tributaria', $sem['servico']);
        $this->assertSame('4106902', $sem['prestador']['codigo_municipio']);

        try {
            NotaTesteFiscal::corpoMunicipal($empresa, ['layout_reforma' => '1', 'ibs_cbs_classificacao_tributaria' => '', 'codigo_servico_municipal' => '02660'] + self::FORM, new \DateTimeImmutable('2026-12-10'));
            $this->fail('Pediu a reforma sem cClassTrib.');
        } catch (FiscalException $e) {
            $this->assertSame('reforma_incompleta', $e->codigo);
        }
    }

    private function bancoDescartavel(): \PDO
    {
        $this->admin = @new \mysqli('127.0.0.1', 'root', 'root', '', 3307);
        if ($this->admin->connect_errno) {
            $this->markTestSkipped('MySQL local indisponível.');
        }
        $this->banco = 'educatudo_fiscal_teste_' . getmypid() . '_' . bin2hex(random_bytes(3));
        $this->admin->query('CREATE DATABASE `' . $this->banco . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $raiz = dirname(__DIR__, 2) . '/database/migrations';
        foreach (['2026_12_04_educa_fiscal_fundacao.sql', '2026_12_04_educa_fiscal_fundacao_aluno.sql'] as $arquivo) {
            $db = new \mysqli('127.0.0.1', 'root', 'root', $this->banco, 3307);
            $db->multi_query((string) file_get_contents($raiz . '/' . $arquivo));
            do {
                if ($res = $db->store_result()) {
                    $res->free();
                }
                $this->assertSame(0, $db->errno, $arquivo . ': ' . $db->error);
            } while ($db->more_results() && $db->next_result());
            $db->close();
        }
        return new \PDO('mysql:host=127.0.0.1;port=3307;dbname=' . $this->banco . ';charset=utf8mb4', 'root', 'root', [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
    }
}
