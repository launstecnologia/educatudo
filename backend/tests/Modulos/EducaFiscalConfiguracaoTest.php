<?php

namespace Tests\Modulos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\ClienteFocus;
use App\Modulos\EducaFiscal\Infra\TransporteCurlFocus;
use App\Modulos\EducaFiscal\Infra\TransporteFocusMemoria;
use App\Modulos\EducaFiscal\Repositorios\EmpresaFiscalMemoria;
use App\Modulos\EducaFiscal\Seguranca\CertificadoA1;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Servicos\ConfiguracaoEmpresaFiscal;
use PHPUnit\Framework\TestCase;

/**
 * Configuração da empresa e upload do certificado A1. Sem rede: a Focus é simulada.
 */
final class EducaFiscalConfiguracaoTest extends TestCase
{
    private const CNPJ = '12345678000199';
    private const SENHA = 'senha-do-pfx';

    private static ?string $pfx = null;

    private function pfx(string $cn = 'ESCOLA TESTE LTDA:' . self::CNPJ): string
    {
        if ($cn === 'ESCOLA TESTE LTDA:' . self::CNPJ && self::$pfx !== null) {
            return self::$pfx;
        }
        $chave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['CN' => $cn, 'O' => 'ICP-Brasil', 'C' => 'BR'], $chave);
        $cert = openssl_csr_sign($csr, null, $chave, 365);
        $saida = '';
        $this->assertTrue(openssl_pkcs12_export($cert, $saida, $chave, self::SENHA));
        if ($cn === 'ESCOLA TESTE LTDA:' . self::CNPJ) {
            self::$pfx = $saida;
        }
        return $saida;
    }

    public function testLeCertificadoConfereCnpjEValidade(): void
    {
        $cert = CertificadoA1::ler($this->pfx(), self::SENHA);
        $this->assertTrue($cert->verificado);
        $this->assertSame(self::CNPJ, $cert->cnpj);
        $this->assertMatchesRegularExpression('/^[0-9A-F]{64}$/i', $cert->fingerprint);
        $this->assertNotNull($cert->validoAte);
        $agora = new \DateTimeImmutable('now');
        $this->assertSame([], $cert->conferir(self::CNPJ, $agora));
        $this->assertNotEmpty($cert->conferir(self::CNPJ, $agora->modify('+340 days')), 'Avisa quando faltam menos de 30 dias.');
        $this->assertErro('certificado_vencido', fn () => $cert->conferir(self::CNPJ, $agora->modify('+2 years')));
        $this->assertErro('certificado_outro_cnpj', fn () => $cert->conferir('99888777000155', $agora));
        $this->assertNotEmpty($cert->conferir('12345678000270', $agora), 'Filial do mesmo CNPJ base passa com aviso.');
    }

    public function testRecusaSenhaErradaEArquivoQueNaoECertificado(): void
    {
        $this->assertErro('senha_incorreta', fn () => CertificadoA1::ler($this->pfx(), 'errada'));
        $this->assertErro('certificado_invalido', fn () => CertificadoA1::ler('isto nao e um pfx', self::SENHA));
        $this->assertErro('senha_certificado', fn () => CertificadoA1::ler($this->pfx(), ''));
        $this->assertErro('certificado_grande', fn () => CertificadoA1::ler("\x30" . str_repeat('a', CertificadoA1::TAMANHO_MAXIMO), self::SENHA));
    }

    public function testPrimeiroCadastroSimulaEnviaEGuardaSoOQuePrecisa(): void
    {
        [$servico, $repo, $focus, $cofre] = $this->cenario();
        $focus->respostas[] = ['status' => 200, 'bruto' => '{"nome":"Escola"}'];
        $focus->respostas[] = ['status' => 201, 'bruto' => json_encode([
            'id' => 55, 'cnpj' => self::CNPJ, 'token_homologacao' => 'HOMtoken12345', 'token_producao' => 'PRODtoken6789',
            'certificado_valido_ate' => '2027-12-01T10:00:00-03:00', 'habilita_nfse' => true, 'habilita_nfe' => false,
        ])];

        $r = $servico->salvar('escola-a', 'token-revenda', $this->form(), $this->pfx(), self::SENHA, new \DateTimeImmutable('now'));

        $this->assertTrue($r['criada']);
        $this->assertSame(55, $r['focus_id']);
        $this->assertSame(['homologacao', 'producao'], $r['tokens']);
        $this->assertSame('2027-12-01 10:00:00', $r['certificado_valido_ate']);

        $this->assertSame('https://api.focusnfe.com.br/v2/empresas?dry_run=1', $focus->enviados[0]['url']);
        $this->assertSame('POST', $focus->enviados[1]['metodo']);
        $this->assertSame('https://api.focusnfe.com.br/v2/empresas', $focus->enviados[1]['url']);
        $this->assertSame('token-revenda', $focus->enviados[1]['token']);
        $this->assertSame(base64_encode($this->pfx()), $focus->enviados[1]['corpo']['arquivo_certificado_base64']);
        $this->assertSame(self::SENHA, $focus->enviados[1]['corpo']['senha_certificado']);
        $this->assertTrue($focus->enviados[1]['corpo']['habilita_nfse']);
        $this->assertFalse($focus->enviados[1]['corpo']['habilita_nfsen_producao']);
        $this->assertSame(1310100, $focus->enviados[1]['corpo']['cep'], 'Schema da Focus: cep é inteiro.');

        $this->assertCount(2, $repo->integracoes);
        foreach ($repo->integracoes as $i) {
            $this->assertSame('55', $i['provedor_empresa_id']);
            $this->assertSame(1, $i['habilitada']);
        }
        $tokens = [];
        foreach ($repo->credenciais as $c) {
            $amb = $repo->integracoes[$c['integracao_id']]['ambiente'];
            $tokens[$amb] = $cofre->decifrar($c['pacote'], CofreFiscal::aad('escola-a', (int) $c['integracao_id'], $amb, 'token'));
        }
        $this->assertSame(['homologacao' => 'HOMtoken12345', 'producao' => 'PRODtoken6789'], $tokens);
        $this->assertCount(1, $repo->certificados);
        $this->assertSame('enviado_focus', $repo->certificados[0]['status_provedor']);

        // O cenário da NFS-e sai do mesmo cadastro, para os dois ambientes: a emissão não fica sem cenário.
        $cenarios = array_values(array_filter($repo->configuracoes, static fn (array $c): bool => $c['tipo'] === 'cenario_nfse'));
        $this->assertSame(['homologacao', 'producao'], array_column($cenarios, 'ambiente'));
        $this->assertSame('A', $cenarios[0]['config']['cenario']);
        $this->assertTrue($cenarios[0]['config']['habilita_nfse']);

        $estado = json_encode([$repo->empresas, $repo->integracoes, $repo->certificados, $repo->configuracoes]);
        $this->assertStringNotContainsString(self::SENHA, $estado, 'Senha do certificado não é gravada.');
        $this->assertStringNotContainsString(substr(base64_encode($this->pfx()), 0, 40), $estado, 'Arquivo do certificado não é gravado.');
        $this->assertStringNotContainsString('HOMtoken12345', $estado, 'Token só no cofre.');
    }

    public function testAtualizacaoSemCertificadoUsaPutENaoApagaCertificado(): void
    {
        [$servico, $repo, $focus] = $this->cenario();
        $focus->respostas[] = ['status' => 200, 'bruto' => '{}'];
        $focus->respostas[] = ['status' => 201, 'bruto' => '{"id":55,"token_homologacao":"HOMtoken12345","token_producao":"PRODtoken6789"}'];
        $servico->salvar('escola-a', 'token-revenda', $this->form(), $this->pfx(), self::SENHA, new \DateTimeImmutable('now'));

        $focus->enviados = [];
        $focus->respostas[] = ['status' => 200, 'bruto' => '{}'];
        $focus->respostas[] = ['status' => 200, 'bruto' => '{"id":55}'];
        $form = $this->form();
        $form['nome'] = 'Escola Teste Nova Razão';
        $r = $servico->salvar('escola-a', 'token-revenda', $form, null, null, new \DateTimeImmutable('now'));

        $this->assertFalse($r['criada']);
        $this->assertSame('https://api.focusnfe.com.br/v2/empresas/55?dry_run=1', $focus->enviados[0]['url']);
        $this->assertSame('PUT', $focus->enviados[1]['metodo']);
        $this->assertSame('https://api.focusnfe.com.br/v2/empresas/55', $focus->enviados[1]['url']);
        $this->assertArrayNotHasKey('arquivo_certificado_base64', $focus->enviados[1]['corpo']);
        $this->assertSame('Escola Teste Nova Razão', array_values($repo->empresas)[0]['razao_social']);
        $this->assertCount(2, $repo->credenciais, 'Sem token novo na resposta, mantém os anteriores.');
    }

    public function testPrimeiroCadastroExigeCertificado(): void
    {
        [$servico] = $this->cenario();
        $this->assertErro('certificado_obrigatorio', fn () => $servico->salvar('escola-a', 'token-revenda', $this->form(), null, null, new \DateTimeImmutable('now')));
    }

    public function testSemTokenDeRevendaNaoChamaAFocus(): void
    {
        [$servico, , $focus] = $this->cenario();
        $this->assertErro('token_revenda_ausente', fn () => $servico->salvar('escola-a', '', $this->form(), $this->pfx(), self::SENHA, new \DateTimeImmutable('now')));
        $this->assertSame([], $focus->enviados);
    }

    public function testCertificadoDeOutroCnpjNaoSaiDoEduca(): void
    {
        [$servico, , $focus] = $this->cenario();
        $outro = $this->pfx('OUTRA ESCOLA:99888777000155');
        $this->assertErro('certificado_outro_cnpj', fn () => $servico->salvar('escola-a', 'token-revenda', $this->form(), $outro, self::SENHA, new \DateTimeImmutable('now')));
        $this->assertSame([], $focus->enviados);
    }

    public function testCnpjJaCadastradoNaFocusViraAtualizacao(): void
    {
        [$servico, $repo, $focus] = $this->cenario();
        $focus->respostas[] = ['status' => 422, 'bruto' => '{"codigo":"requisicao_invalida","mensagem":"CNPJ já cadastrado"}'];
        $focus->respostas[] = ['status' => 200, 'bruto' => json_encode([['id' => 77, 'cnpj' => self::CNPJ]])];
        $focus->respostas[] = ['status' => 200, 'bruto' => '{}'];
        $focus->respostas[] = ['status' => 200, 'bruto' => '{"id":77,"token_homologacao":"HOMtoken12345","token_producao":"PRODtoken6789"}'];

        $r = $servico->salvar('escola-a', 'token-revenda', $this->form(), $this->pfx(), self::SENHA, new \DateTimeImmutable('now'));

        $this->assertSame(77, $r['focus_id']);
        $this->assertSame('GET', $focus->enviados[1]['metodo']);
        $this->assertStringContainsString('/v2/empresas?offset=0&cnpj=' . self::CNPJ, $focus->enviados[1]['url']);
        $this->assertSame('https://api.focusnfe.com.br/v2/empresas/77', $focus->enviados[3]['url']);
        $this->assertSame('77', array_values($repo->integracoes)[0]['provedor_empresa_id']);
    }

    public function testTransporteSoLiberaCadastroRealComATravaLigada(): void
    {
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/empresas', 'POST'));
        $this->assertTrue(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/empresas', 'POST', true));
        $this->assertTrue(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/empresas/55', 'PUT', true));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/empresas/55', 'POST', true));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/empresas', 'PUT', true));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/empresas?x=1', 'POST', true));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/nfse', 'POST', true));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://evil.example/v2/empresas', 'POST', true));
    }

    public function testDuasEmpresasComUsosDiferentesNaoSeFundem(): void
    {
        $this->assertSame([], ConfiguracaoEmpresaFiscal::usos([]));
        $this->assertSame(['mensalidade', 'material_didatico'], ConfiguracaoEmpresaFiscal::usos([
            'usos' => ['mensalidade', 'outro', 'material_didatico', 'mensalidade'],
        ]));

        [$servico, $repo, $focus] = $this->cenario();
        $resposta = static fn (int $id): array => ['status' => 201, 'bruto' => json_encode([
            'id' => $id, 'token_homologacao' => 'HOMtoken12345', 'token_producao' => 'PRODtoken6789',
        ])];
        $focus->respostas = [
            ['status' => 200, 'bruto' => '{}'], $resposta(55),
            ['status' => 200, 'bruto' => '{}'], $resposta(56),
        ];
        $agora = new \DateTimeImmutable('now');
        $mensalidade = $servico->salvar('escola-a', 'token-revenda', $this->form(), $this->pfx(), self::SENHA, $agora);
        $material = $servico->salvar('escola-a', 'token-revenda', array_merge($this->form(), [
            'cnpj' => '12.345.678/0002-70',
            'nome' => 'Educa Material Didático Ltda',
            'usos' => ['material_didatico'],
        ]), $this->pfx(), self::SENHA, $agora);

        $this->assertNotSame($mensalidade['empresa_id'], $material['empresa_id']);
        $this->assertCount(2, $repo->empresas);
        $cadastros = array_values(array_filter($repo->configuracoes, static fn (array $c): bool => $c['tipo'] === 'cadastro_focus'));
        $usos = array_map(static fn (array $c): array => $c['config']['usos'], $cadastros);
        $this->assertSame([['mensalidade'], ['material_didatico']], $usos);
    }

    public function testEmpresaSemUsoNaoEntra(): void
    {
        [$servico] = $this->cenario();
        $form = $this->form();
        unset($form['usos']);
        $this->assertErro('uso_obrigatorio', fn () => $servico->salvar('escola-a', 'token-revenda', $form, $this->pfx(), self::SENHA, new \DateTimeImmutable('now')));
    }

    public function testFormularioViraCorpoDaFocus(): void
    {
        $e = ConfiguracaoEmpresaFiscal::entrada(array_merge($this->form(), ['nfse_tipo' => 'nacional', 'habilita_nfce' => '1', 'csc_nfce_producao' => '']));
        $this->assertSame(self::CNPJ, $e['cnpj']);
        $this->assertFalse($e['habilita_nfse']);
        $this->assertTrue($e['habilita_nfsen_producao']);
        $this->assertTrue($e['habilita_nfce']);
        $this->assertArrayNotHasKey('csc_nfce_producao', $e, 'CSC em branco não apaga o da Focus.');
        $this->assertSame('SP', $e['uf']);
    }

    /** @return array{0:ConfiguracaoEmpresaFiscal,1:EmpresaFiscalMemoria,2:TransporteFocusMemoria,3:CofreFiscal} */
    private function cenario(): array
    {
        $cofre = new CofreFiscal(['v1' => 'chave-fiscal'], 'v1');
        $repo = new EmpresaFiscalMemoria();
        $focus = new TransporteFocusMemoria();
        return [new ConfiguracaoEmpresaFiscal(new ClienteFocus($focus), $repo, $cofre), $repo, $focus, $cofre];
    }

    /** @return array<string,string> */
    private function form(): array
    {
        return [
            'cnpj' => '12.345.678/0001-99',
            'nome' => 'Escola Teste Ltda',
            'inscricao_municipal' => '1234567',
            'regime_tributario' => '1',
            'logradouro' => 'Av. Paulista',
            'numero' => '1000',
            'bairro' => 'Bela Vista',
            'municipio' => 'São Paulo',
            'uf' => 'sp',
            'cep' => '01310-100',
            'email' => 'fiscal@escola.test',
            'nfse_tipo' => 'municipal',
            'usos' => ['mensalidade'],
        ];
    }

    private function assertErro(string $codigo, callable $fn): void
    {
        try {
            $fn();
            $this->fail('Esperava FiscalException ' . $codigo);
        } catch (FiscalException $e) {
            $this->assertSame($codigo, $e->codigo, $e->getMessage());
        }
    }
}
