<?php

namespace Tests\Modulos;

use App\Modulos\EducaFiscal\Contratos\ProvedorFiscalDesligado;
use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\ClienteFocus;
use App\Modulos\EducaFiscal\Infra\TransporteCurlFocus;
use App\Modulos\EducaFiscal\Infra\TransporteFocusMemoria;
use App\Modulos\EducaFiscal\Repositorios\EmpresaFiscalMemoria;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Servicos\CadastroEmpresaFocus;
use PHPUnit\Framework\TestCase;

/**
 * Fase 2 sem rede. O transporte de memória não chama a Focus.
 */
final class EducaFiscalFase02Test extends TestCase
{
    public function testDryRunPersisteCapacidadeSemTokenETestaCnpjEmHomologacao(): void
    {
        $transporte = new TransporteFocusMemoria();
        $transporte->respostas[] = [
            'status' => 200,
            'bruto' => json_encode([
                'id' => 99,
                'token_producao' => 'tok-prod-secreto',
                'token_homologacao' => 'tok-homolog-secreto',
                'senha_certificado' => 'segredo-cert',
                'habilita_nfse' => true,
                'certificado_valido_ate' => '2027-06-01 00:00:00',
                'certificado_cnpj' => '12345678000199',
            ], JSON_UNESCAPED_UNICODE),
        ];
        $repo = new EmpresaFiscalMemoria();
        $cofre = new CofreFiscal(['v1' => 'chave-fiscal'], 'v1');
        $cadastro = new CadastroEmpresaFocus(new ClienteFocus($transporte), $repo, $cofre);
        $pfx = base64_encode('certificado-a1');

        $resultado = $cadastro->simular('escola-a', 'token-master', $this->entrada($pfx));
        $transporte->respostas[] = ['status' => 200, 'bruto' => '{}'];
        $deNovo = $cadastro->simular('escola-a', 'token-master', $this->entrada($pfx));

        $this->assertSame(1, $resultado['empresa_id']);
        $this->assertSame($resultado['empresa_id'], $deNovo['empresa_id']);
        $this->assertCount(1, $repo->empresas);
        $this->assertSame(['habilita_nfse' => true], $resultado['capacidades']);
        $this->assertSame(0, $repo->integracoes[2]['habilitada']);
        $this->assertNull($repo->integracoes[2]['provedor_empresa_id']);
        $this->assertSame(hash('sha256', 'certificado-a1'), $repo->certificados[0]['fingerprint']);
        $this->assertSame('2027-06-01 00:00:00', $repo->certificados[0]['valido_ate']);

        $pedido = $transporte->enviados[0];
        $this->assertSame('POST', $pedido['metodo']);
        $this->assertSame('https://api.focusnfe.com.br/v2/empresas?dry_run=1', $pedido['url']);
        $this->assertStringNotContainsString('homologacao.focusnfe.com.br', $pedido['url']);
        $this->assertArrayNotHasKey('codigo_ibge', $pedido['corpo']);
        $this->assertArrayNotHasKey('unidade_id', $pedido['corpo']);
        $this->assertSame(15, $repo->empresas[1]['unidade_id']);

        $config = json_encode($repo->configuracoes, JSON_UNESCAPED_UNICODE);
        $this->assertIsString($config);
        $this->assertStringNotContainsString('tok-prod-secreto', $config);
        $this->assertStringNotContainsString('tok-homolog-secreto', $config);
        $this->assertStringNotContainsString('segredo-cert', $config);
        $this->assertStringNotContainsString($pfx, $config);
        $this->assertSame('[redigido]', $repo->configuracoes[0]['config']['resposta']['token_producao']);

        $aad = CofreFiscal::aad('escola-a', 2, 'homologacao', 'senha_certificado');
        $this->assertSame('segredo-cert', $cofre->decifrar($repo->credenciais[0]['pacote'], $aad));
        $resposta = $cadastro->guardarToken('escola-a', 2, 'homologacao', 'token-master');
        $this->assertTrue($resposta['possui_segredo']);
        $this->assertArrayNotHasKey('ciphertext', $resposta);
        $aadToken = CofreFiscal::aad('escola-a', 2, 'homologacao', 'token');
        $this->assertSame('token-master', $cofre->decifrar($repo->credenciais[2]['pacote'], $aadToken));
        try {
            $cofre->decifrar($repo->credenciais[1]['pacote'], CofreFiscal::aad('escola-b', 2, 'homologacao', 'token'));
            $this->fail('Token de outra escola não abre.');
        } catch (FiscalException $e) {
            $this->assertSame('cofre_aad', $e->codigo);
        }

        $transporte->respostas[] = ['status' => 200, 'bruto' => '{"razao_social":"Escola"}'];
        $consulta = $cadastro->testarAcesso('token-master', '12345678000199');
        $this->assertSame('Escola', $consulta['razao_social']);
        $this->assertSame(
            'https://homologacao.focusnfe.com.br/v2/cnpjs/12345678000199',
            $transporte->enviados[2]['url']
        );
        foreach ($transporte->enviados as $enviado) {
            $this->assertDoesNotMatchRegularExpression('#/v2/(nfe|nfce|nfse|nfsen)(/|$|\?)#', $enviado['url']);
        }
    }

    public function testRecusaEmissaoCampoForaDoSchemaEFlagsExcludentes(): void
    {
        $transporte = new TransporteFocusMemoria();
        $cliente = new ClienteFocus($transporte);
        try {
            $cliente->criarEmpresa('token-master', ['nome' => 'A', 'cnpj' => '12345678000199'], false);
            $this->fail('Cadastro real está fora desta fase.');
        } catch (FiscalException $e) {
            $this->assertSame('dry_run_obrigatorio', $e->codigo);
        }
        $this->assertSame([], $transporte->enviados);

        $repo = new EmpresaFiscalMemoria();
        $cadastro = new CadastroEmpresaFocus($cliente, $repo, new CofreFiscal(['v1' => 'chave-fiscal'], 'v1'));
        try {
            $cadastro->simular('escola-a', 'token-master', [
                'nome' => 'Escola',
                'cnpj' => '12345678000199',
                'habilita_nfse' => true,
                'habilita_nfsen_producao' => true,
            ]);
            $this->fail('As duas flags de NFS-e não podem seguir juntas.');
        } catch (FiscalException $e) {
            $this->assertSame('flags_nfse', $e->codigo);
        }
        try {
            $cadastro->simular('escola-a', 'token-master', [
                'nome' => 'Escola',
                'cnpj' => '12345678000199',
                'codigo_ibge' => '3550308',
            ]);
            $this->fail('codigo_ibge não faz parte do schema EmpresaCreate.');
        } catch (FiscalException $e) {
            $this->assertSame('campo_recusado', $e->codigo);
        }
        try {
            $cadastro->simular('escola-a', 'token-master', [
                'nome' => 'Escola',
                'cnpj' => '12345678000199',
                'inscricao_estadual' => '123.456',
            ]);
            $this->fail('IE com pontuação não deve ser enviada.');
        } catch (FiscalException $e) {
            $this->assertSame('campo_invalido', $e->codigo);
        }
        $this->assertSame([], $transporte->enviados);

        $transporte->respostas = [
            ['status' => 401, 'bruto' => 'HTTP Basic: Access denied'],
            ['status' => 404, 'bruto' => '{"codigo":"nao_encontrado"}'],
            ['status' => 422, 'bruto' => '{"mensagem":"CNPJ invalido token-master"}'],
        ];
        $this->esperar('nao_autorizado', fn () => $cadastro->testarAcesso('token-master', '12345678000199'));
        $this->esperar('nao_encontrado', fn () => $cadastro->testarAcesso('token-master', '12345678000199'));
        try {
            $cadastro->testarAcesso('token-master', '12345678000199');
            $this->fail('422 deveria rejeitar.');
        } catch (FiscalException $e) {
            $this->assertSame('rejeitado_provedor', $e->codigo);
            $this->assertStringNotContainsString('token-master', $e->getMessage());
        }

        $indice = count($transporte->enviados);
        $transporte->respostas[] = ['status' => 200, 'bruto' => '[{"id":1,"token_producao":"tok-prod-secreto"}]'];
        $lista = $cliente->listarEmpresas('token-master', '12345678000199');
        $this->assertSame('[redigido]', $lista[0]['token_producao']);
        $this->assertStringStartsWith('https://api.focusnfe.com.br/v2/empresas?', $transporte->enviados[$indice]['url']);
        $this->assertStringContainsString('cnpj=12345678000199', $transporte->enviados[$indice]['url']);
        $transporte->respostas[] = ['status' => 200, 'bruto' => '{"id":1,"habilita_nfe":false}'];
        $atualizado = $cliente->atualizarEmpresa('token-master', 1, ['nome' => 'Escola', 'cnpj' => '12345678000199']);
        $this->assertFalse($atualizado['habilita_nfe']);
        $this->assertSame('PUT', $transporte->enviados[$indice + 1]['metodo']);
        $this->assertSame('https://api.focusnfe.com.br/v2/empresas/1?dry_run=1', $transporte->enviados[$indice + 1]['url']);

        $this->assertFalse(TransporteCurlFocus::urlPermitida('http://api.focusnfe.com.br/v2/cnpjs/12345678000199'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://evil.example/v2/cnpjs/12345678000199'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://token:x@api.focusnfe.com.br/v2/empresas'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/nfse?ref=1'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://homologacao.focusnfe.com.br/v2/nfe'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/empresas/../nfe', 'POST'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/empresas/%2e%2e/nfe', 'POST'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2//nfe'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/NFE'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/%6efe'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br:444/v2/empresas?dry_run=1', 'POST'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/empresas', 'POST'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/empresas?dry.run=1', 'POST'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/empresas?dry+run=1', 'POST'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/empresas?dry%20run=1', 'POST'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/empresas?dry%2erun=1', 'POST'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/empresas?dry_run%00=1', 'POST'));
        $this->assertTrue(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/empresas?dry_run=1', 'POST'));

        $fonte = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/educa-fiscal/Infra/ClienteFocus.php');
        $this->assertDoesNotMatchRegularExpression('#/v2/(nfe|nfce|nfse|nfsen)#', $fonte);
        $curl = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/educa-fiscal/Infra/TransporteCurlFocus.php');
        $this->assertStringContainsString('CURLOPT_FOLLOWLOCATION => false', $curl);

        $provedor = new ProvedorFiscalDesligado();
        try {
            $provedor->transmitir('REF1', []);
            $this->fail('Emissão continua desligada.');
        } catch (FiscalException $e) {
            $this->assertSame('emissao_desligada', $e->codigo);
        }
    }

    /** @param array<string,mixed> $extra */
    private function entrada(string $pfx): array
    {
        return [
            'nome' => 'Escola Exemplo',
            'cnpj' => '12345678000199',
            'uf' => 'sp',
            'municipio' => 'São Paulo',
            'habilita_nfse' => true,
            'habilita_nfsen_producao' => false,
            'arquivo_certificado_base64' => $pfx,
            'senha_certificado' => 'segredo-cert',
            'unidade_id' => 15,
        ];
    }

    private function esperar(string $codigo, callable $acao): void
    {
        try {
            $acao();
            $this->fail('Esperava ' . $codigo);
        } catch (FiscalException $e) {
            $this->assertSame($codigo, $e->codigo);
        }
    }
}
