<?php

namespace Tests\Modulos;

use App\Dominio\Escola\Services\BeneficiarioUnidadeService;
use App\Modulos\Bancario\DTO\PedidoEmissao;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Providers\Asaas\DescritorAsaas;
use App\Modulos\Bancario\Providers\BancoDoBrasil\DescritorBancoDoBrasil;
use App\Modulos\Bancario\Repositorios\ConfiguracaoMemoria;
use App\Modulos\Bancario\Seguranca\CofreBancario;
use App\Modulos\Bancario\Servicos\RegistroProvedores;
use App\Modulos\Bancario\Servicos\RoteadorCobranca;
use App\Modulos\Bancario\Servicos\ServicoConfiguracaoBancaria;
use PHPUnit\Framework\TestCase;

final class BancarioUnidadeTest extends TestCase
{
    public function testResolvedorLeDaUnidadeEListaOQueFalta(): void
    {
        $unidades = BancarioFase03Test::unidades();
        $sede = $unidades->resolver(1);
        $this->assertNotNull($sede);
        $this->assertSame('12345678000199', $sede['documento']);
        $this->assertSame('Recife', $sede['municipio']);
        $this->assertSame([], $unidades->faltantes($sede));

        $incompleta = $unidades->resolver(4);
        $this->assertNotNull($incompleta);
        $this->assertSame(['Endereço', 'Bairro'], $unidades->faltantes($incompleta));
        try {
            $unidades->exigirCompleto(4);
            $this->fail('Unidade sem endereço não pode emitir.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Endereço, Bairro', $e->getMessage());
        }

        $this->assertTrue($unidades->mesmaPessoaJuridica(1, 2));
        $this->assertFalse($unidades->mesmaPessoaJuridica(1, 3));
        $this->assertSame([1, 2], $unidades->unidadesPorDocumento('12.345.678/0001-99'));
    }

    public function testBancosSemAdaptadorApareceMDesabilitadosENaoEntramNaEscolha(): void
    {
        $repo = new ConfiguracaoMemoria();
        $servico = $this->servico($repo);
        $porCodigo = array_column($servico->central([], null, []), null, 'codigo');

        $this->assertSame(
            ['banco_do_brasil', 'asaas', 'itau', 'sicredi', 'sicoob', 'bradesco', 'santander', 'ksi_pay', 'lineacash'],
            array_keys($porCodigo)
        );
        $this->assertSame('nao_configurada', $porCodigo['banco_do_brasil']['api']);
        $this->assertTrue($porCodigo['itau']['suportada'], 'Itaú tem adaptador de API.');
        foreach (['sicredi', 'sicoob', 'bradesco', 'santander', 'ksi_pay', 'lineacash'] as $codigo) {
            $this->assertFalse($porCodigo[$codigo]['suportada']);
            $this->assertSame('indisponivel', $porCodigo[$codigo]['api']);
            $this->assertSame('indisponivel', $porCodigo[$codigo]['cnab']);
            $this->assertFalse($porCodigo[$codigo]['habilitado']);
            $this->assertStringStartsWith('/static/images/bancos/', $porCodigo[$codigo]['logo']);
        }
        $this->assertSame(['banco_do_brasil', 'asaas', 'itau'], array_column($servico->instituicoesNaTela(), 'codigo'));

        $payload = $this->conta(1);
        $payload['provedor_codigo'] = 'sicredi';
        try {
            $servico->gravar($payload, $this->cofre(), 'escola-a', 7);
            $this->fail('Sicredi ainda não tem adaptador.');
        } catch (BancarioException $e) {
            $this->assertSame('provedor_ausente', $e->codigo);
        }
    }

    /** Itaú: campos agrupados (itau[...]) não se misturam com os do BB; segredos vão para o cofre, não para a tela. */
    public function testItauGravaCamposDoProprioGrupoESegredoNoCofre(): void
    {
        $repo = new ConfiguracaoMemoria();
        $servico = $this->servico($repo);
        $payload = $this->conta(1, 'Itaú da sede');
        unset($payload['api_key']);
        $payload['provedor_codigo'] = 'itau';
        // O formulário também manda os campos do BB (escondidos): os do grupo do Itaú valem.
        $payload['client_id'] = 'id-do-bb';
        $payload['pagadorTeste'] = '';
        $payload['itau'] = ['idBeneficiario' => '1500 0012345-6', 'codigoCarteira' => '109', 'chavePix' => '', 'client_id' => 'id-itau-xyz',
            'client_secret' => 'segredo-itau-xyz', 'certificado' => '', 'chave_privada' => '', 'pagadorTeste' => '529.982.247-25'];
        $gravado = $servico->gravar($payload, $this->cofre(), 'escola-a', 7);

        $form = $servico->formulario($gravado['id']);
        $this->assertSame('itau', $form['provedor_codigo']);
        $this->assertSame('1500 0012345-6', $form['configuracoes']['idBeneficiario']);
        $this->assertSame('529.982.247-25', $form['configuracoes']['pagadorTeste']);
        $this->assertEqualsCanonicalizing(['client_id', 'client_secret'], $form['segredos']);
        $tela = (string) json_encode([$servico->listar(), $form]);
        $this->assertStringNotContainsString('segredo-itau-xyz', $tela);
        $this->assertStringNotContainsString('id-itau-xyz', $tela);

        $semId = $payload;
        $semId['itau']['idBeneficiario'] = '';
        try {
            $servico->gravar($semId, $this->cofre(), 'escola-a', 7);
            $this->fail('Itaú sem ID do beneficiário.');
        } catch (BancarioException $e) {
            $this->assertSame('configuracao_incompleta', $e->codigo);
            $this->assertStringContainsString('idBeneficiario', $e->getMessage());
        }
    }

    public function testContaExigeUnidadeENaoGuardaCopiaDoBeneficiario(): void
    {
        $repo = new ConfiguracaoMemoria();
        $servico = $this->servico($repo);
        try {
            $servico->gravar($this->conta(0), $this->cofre(), 'escola-a', 7);
            $this->fail('Conta sem unidade.');
        } catch (BancarioException $e) {
            $this->assertSame('unidade_ausente', $e->codigo);
        }

        $gravado = $servico->gravar($this->conta(1), $this->cofre(), 'escola-a', 7);
        $linha = $repo->obterIntegracao($gravado['id']);
        $this->assertSame(1, (int) $linha['unidade_id']);
        $this->assertSame('', (string) ($linha['documento_beneficiario'] ?? ''));
        $beneficiario = $servico->beneficiarioDaIntegracao($gravado['id']);
        $this->assertSame('Escola Exemplo LTDA', $beneficiario['razao_social']);
        $this->assertSame('unidades', $beneficiario['origem']);
    }

    public function testAtivarRecusaUnidadeIncompleta(): void
    {
        $servico = $this->servico(new ConfiguracaoMemoria());
        $gravado = $servico->gravar($this->conta(4), $this->cofre(), 'escola-a', 7);
        try {
            $servico->ativar($gravado['id'], false, 7);
            $this->fail('Unidade incompleta não ativa.');
        } catch (BancarioException $e) {
            $this->assertSame('beneficiario_incompleto', $e->codigo);
            $this->assertStringContainsString('Endereço', $e->getMessage());
        }
    }

    /** Rota "todas as unidades": grava sem unidade (rota padrão); vazio continua sendo recusado. */
    public function testRotaParaTodasAsUnidadesGravaSemUnidade(): void
    {
        $repo = new ConfiguracaoMemoria();
        $servico = $this->servico($repo);
        $gravado = $servico->gravar($this->conta(1), $this->cofre(), 'escola-a', 7);
        $servico->salvarRota(['unidade_id' => 'todas'] + $this->rotaPost($gravado['id'], 1), 7);
        $this->assertNull($repo->listarRotas()[0]['unidade_id']);
        try {
            $servico->salvarRota(['unidade_id' => ''] + $this->rotaPost($gravado['id'], 1), 7);
            $this->fail('Rota sem escolher unidade.');
        } catch (BancarioException $e) {
            $this->assertSame('unidade_ausente', $e->codigo);
        }
    }

    public function testRotaDesativadaDeixaDeSerEscolhidaEPodeVoltar(): void
    {
        $repo = new ConfiguracaoMemoria();
        $servico = $this->servico($repo);
        $gravado = $servico->gravar($this->conta(1), $this->cofre(), 'escola-a', 7);
        $id = $servico->salvarRota(['unidade_id' => 'todas'] + $this->rotaPost($gravado['id'], 1), 7);
        $this->assertSame(1, (int) $repo->listarRotas()[0]['ativo']);

        $servico->definirRotaAtiva($id, false, 7);
        $this->assertSame(0, (int) $repo->listarRotas()[0]['ativo']);
        $this->assertSame('desativar_rota', $repo->listarLogs(1)[0]['acao']);
        $servico->definirRotaAtiva($id, true, 7);
        $this->assertSame(1, (int) $repo->listarRotas()[0]['ativo']);
        try {
            $servico->definirRotaAtiva(999, false, 7);
            $this->fail('Rota inexistente.');
        } catch (BancarioException $e) {
            $this->assertSame('rota_nao_encontrada', $e->codigo);
        }
    }

    public function testCobrancaNuncaVaiParaOutraPessoaJuridica(): void
    {
        $servico = $this->servico(new ConfiguracaoMemoria());
        $gravado = $servico->gravar($this->conta(1), $this->cofre(), 'escola-a', 7);
        $servico->exigirCompatibilidade($gravado['id'], 2);
        try {
            $servico->exigirCompatibilidade($gravado['id'], 3);
            $this->fail('Outra PJ.');
        } catch (BancarioException $e) {
            $this->assertSame('unidade_incompativel', $e->codigo);
        }

        try {
            $servico->salvarRota($this->rotaPost($gravado['id'], 3), 7);
            $this->fail('Rota de outra PJ.');
        } catch (BancarioException $e) {
            $this->assertSame('unidade_incompativel', $e->codigo);
        }

        $unidades = BancarioFase03Test::unidades();
        $roteador = new RoteadorCobranca(
            static fn(int $a, int $b): bool => $unidades->mesmaPessoaJuridica($a, $b)
        );
        $rotas = [$this->rota(10, 3), $this->rota(20, 1)];
        $escolhida = $roteador->resolver($rotas, $this->pedido(2), 'sandbox', 'banco_do_brasil');
        $this->assertSame(20, $escolhida->integracaoId);
    }

    public function testVinculoDeContaAntigaPedeConfirmacaoQuandoOCnpjDiverge(): void
    {
        $repo = new ConfiguracaoMemoria();
        $servico = $this->servico($repo);
        $id = $repo->inserirIntegracao(
            [
                'provedor_codigo' => 'asaas',
                'documento_beneficiario' => '12345678000199',
                'agencia' => '0001',
                'digito_agencia' => null,
                'numero_conta' => '1',
                'digito_conta' => null,
                'metadados' => '{}',
            ],
            [
                'uuid' => '22222222-2222-4222-8222-222222222222',
                'provedor_codigo' => 'asaas',
                'nome' => 'Conta antiga',
                'ambiente' => 'sandbox',
                'configuracoes' => '{}',
                'capacidades' => '{}',
                'criado_por' => 1,
            ]
        );
        $this->assertSame('conta_sem_unidade', $servico->beneficiarioDaIntegracao($id)['origem']);

        try {
            $servico->vincularUnidade($id, 3, false, 7);
            $this->fail('CNPJ diferente sem confirmação.');
        } catch (BancarioException $e) {
            $this->assertSame('vinculo_divergente', $e->codigo);
        }
        try {
            $servico->gravar($this->conta(3) + ['id' => $id], $this->cofre(), 'escola-a', 7);
            $this->fail('Editar a conta não pode pular a confirmação de CNPJ.');
        } catch (BancarioException $e) {
            $this->assertSame('vinculo_divergente', $e->codigo);
        }
        $servico->vincularUnidade($id, 1, false, 7);
        $this->assertSame(1, (int) $repo->obterIntegracao($id)['unidade_id']);
        $this->assertSame('12345678000199', (string) $repo->obterIntegracao($id)['documento_beneficiario']);

        try {
            $servico->vincularUnidade($id, 3, true, 7);
            $this->fail('Conta já vinculada não passa pelo vincular.');
        } catch (BancarioException $e) {
            $this->assertSame('ja_vinculada', $e->codigo);
        }
    }

    public function testContaAtivaNaoTrocaDePessoaJuridica(): void
    {
        $servico = $this->servico(new ConfiguracaoMemoria());
        $gravado = $servico->gravar($this->conta(1), $this->cofre(), 'escola-a', 7);
        $servico->ativar($gravado['id'], false, 7);

        $servico->gravar($this->conta(2) + ['id' => $gravado['id']], $this->cofre(), 'escola-a', 7);
        $this->assertSame(2, (int) $servico->formulario($gravado['id'])['unidade_id']);

        try {
            $servico->gravar($this->conta(3) + ['id' => $gravado['id']], $this->cofre(), 'escola-a', 7);
            $this->fail('Conta ativa não troca de CNPJ.');
        } catch (BancarioException $e) {
            $this->assertSame('troca_pj_conta_ativa', $e->codigo);
        }

        $servico->suspender($gravado['id'], 7);
        $servico->salvarRota($this->rotaPost($gravado['id'], 1), 7);
        try {
            $servico->gravar($this->conta(3) + ['id' => $gravado['id']], $this->cofre(), 'escola-a', 7);
            $this->fail('Conta com rotas não troca de CNPJ.');
        } catch (BancarioException $e) {
            $this->assertSame('troca_pj_com_rotas', $e->codigo);
        }
    }

    public function testCentralContaContasPorBancoEAgrupaPorUnidade(): void
    {
        $servico = $this->servico(new ConfiguracaoMemoria());
        $servico->gravar($this->conta(1), $this->cofre(), 'escola-a', 7);
        $servico->gravar($this->conta(1, 'Conta 2'), $this->cofre(), 'escola-a', 7);
        $servico->gravar($this->conta(3, 'Outra PJ'), $this->cofre(), 'escola-a', 7);
        $contas = $servico->listar();

        $cards = array_column($servico->central($contas, null), null, 'codigo');
        $this->assertSame(3, $cards['asaas']['contas']);
        $this->assertSame(0, $cards['banco_do_brasil']['contas']);

        $filtrado = array_column($servico->central($contas, 3), null, 'codigo');
        $this->assertSame(1, $filtrado['asaas']['contas']);

        $grupos = array_column($servico->agruparPorUnidade($contas), null, 'unidade_id');
        $this->assertEqualsCanonicalizing([1, 3], array_keys($grupos));
        $this->assertCount(2, $grupos[1]['contas']);
        $this->assertCount(1, $grupos[3]['contas']);
    }

    public function testSnapshotNaoMudaQuandoAUnidadeMuda(): void
    {
        $unidades = BancarioFase03Test::unidades();
        $snapshot = $unidades->snapshot($unidades->resolver(1));
        $pedido = $this->pedido(1)->comBeneficiario($snapshot);
        $depois = BeneficiarioUnidadeService::emMemoria([
            ['id' => 1, 'nome' => 'Sede', 'razao_social' => 'Nome Novo LTDA', 'cnpj' => '12345678000199'],
        ]);
        $this->assertSame('Nome Novo LTDA', $depois->resolver(1)['razao_social']);
        $this->assertSame('Escola Exemplo LTDA', $pedido->beneficiario['razao_social']);
    }

    public function testEditarComCredencialEmBrancoMantemAGravada(): void
    {
        $repo = new ConfiguracaoMemoria();
        $servico = $this->servico($repo);
        $post = [
            'nome' => 'BB teste',
            'provedor_codigo' => 'banco_do_brasil',
            'ambiente' => 'sandbox',
            'unidade_id' => 1,
            'agencia' => '0001',
            'numero_conta' => '12345',
            'numeroConvenio' => 'df',
            'client_id' => 'id-1',
            'client_secret' => 'segredo-1',
            'gw-dev-app-key' => 'chave-1',
            'boleto' => '1',
        ];
        $gravado = $servico->gravar($post, $this->cofre(), 'escola-a', 7);
        $versao = (int) $repo->obterIntegracao($gravado['id'])['versao_credencial'];

        // A tela diz "deixe em branco para manter": editar só o convênio não pode pedir as chaves de novo.
        $edicao = ['id' => $gravado['id'], 'numeroConvenio' => '3128557', 'client_id' => '', 'client_secret' => '', 'gw-dev-app-key' => ''] + $post;
        $servico->gravar($edicao, $this->cofre(), 'escola-a', 7);

        $linha = $repo->obterIntegracao($gravado['id']);
        $this->assertSame('3128557', json_decode((string) $linha['configuracoes'], true)['numeroConvenio']);
        $this->assertSame($versao, (int) $linha['versao_credencial']);
        $this->assertEqualsCanonicalizing(['client_id', 'client_secret', 'gw-dev-app-key'], $repo->propositosComSegredo($gravado['id']));

        // Integração nova continua exigindo as chaves.
        try {
            $servico->gravar(['client_id' => ''] + $post, $this->cofre(), 'escola-a', 7);
            $this->fail('Integração nova sem client_id.');
        } catch (BancarioException $e) {
            $this->assertSame('configuracao_incompleta', $e->codigo);
        }
    }

    private function servico(ConfiguracaoMemoria $repo): ServicoConfiguracaoBancaria
    {
        $registro = new RegistroProvedores();
        $registro->registrar(new DescritorBancoDoBrasil());
        $registro->registrar(new DescritorAsaas());
        $registro->registrar(new \App\Modulos\Bancario\Providers\Itau\DescritorItau());
        return new ServicoConfiguracaoBancaria($repo, $registro, null, null, BancarioFase03Test::unidades());
    }

    private function cofre(): CofreBancario
    {
        return new CofreBancario(['v1' => 'chave-de-teste-unidade'], 'v1');
    }

    /** @return array<string,mixed> */
    private function conta(int $unidade, string $nome = 'Conta da sede'): array
    {
        return [
            'nome' => $nome,
            'provedor_codigo' => 'asaas',
            'ambiente' => 'sandbox',
            'unidade_id' => $unidade,
            'agencia' => '0001',
            'numero_conta' => '12345',
            'api_key' => 'chave-asaas-teste',
            'boleto' => '1',
        ];
    }

    /** @return array<string,mixed> */
    private function rotaPost(int $integracao, int $unidade): array
    {
        return [
            'unidade_id' => $unidade,
            'finalidade' => 'mensalidade',
            'modalidade' => 'boleto',
            'ambiente' => 'sandbox',
            'integracao_id' => $integracao,
            'prioridade' => 10,
            'vigencia_inicio' => '2026-12-06',
        ];
    }

    /** @return array<string,mixed> */
    private function rota(int $integracao, int $unidadeConta): array
    {
        return [
            'ativo' => 1,
            'ambiente' => 'sandbox',
            'finalidade' => 'mensalidade',
            'modalidade' => 'boleto',
            'categoria' => null,
            'unidade_id' => null,
            'conta_unidade_id' => $unidadeConta,
            'vigencia_inicio' => '2026-01-01',
            'vigencia_fim' => null,
            'prioridade' => 10,
            'integracao_id' => $integracao,
            'provedor_codigo' => 'banco_do_brasil',
        ];
    }

    private function pedido(int $unidade): PedidoEmissao
    {
        return new PedidoEmissao(
            'parcela', 15, 1, 'boleto', '1500.00', '0.00', '0.00', '0.00',
            '2026-12-20', 'mensalidade', 'boleto', null, $unidade
        );
    }
}
