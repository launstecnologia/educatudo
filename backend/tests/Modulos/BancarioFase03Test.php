<?php

namespace Tests\Modulos;

use App\Core\AdminPermissionMatrix;
use App\Dominio\Escola\Services\BeneficiarioUnidadeService;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Providers\Asaas\DescritorAsaas;
use App\Modulos\Bancario\Repositorios\ConfiguracaoMemoria;
use App\Modulos\Bancario\Seguranca\CofreBancario;
use App\Modulos\Bancario\Servicos\RegistroProvedores;
use App\Modulos\Bancario\Servicos\ServicoConfiguracaoBancaria;
use PHPUnit\Framework\TestCase;

final class BancarioFase03Test extends TestCase
{
    private const CHAVE = 'chave-asaas-da-escola-nao-exibir';
    private const CONTA = '987654321';

    public function testAsaasEntraNoCatalogoSemHttpESemSegredoNaTela(): void
    {
        $repo = new ConfiguracaoMemoria();
        $servico = $this->servico($repo);
        $codigos = array_column($servico->instituicoesNaTela(), 'codigo');
        $this->assertSame(['banco_do_brasil', 'asaas', 'itau'], $codigos);
        $this->assertNotContains('simulado', $codigos);

        $asaas = new DescritorAsaas();
        $nomes = array_column($asaas->esquemaConfiguracao(), 'nome');
        $this->assertSame(['api_key'], $nomes);
        $this->assertTrue($asaas->esquemaConfiguracao()[0]['segredo']);
        $this->assertFalse($asaas->capacidades(AmbienteBancario::Sandbox)->boleto);

        $gravado = $servico->gravar($this->asaas(), $this->cofre(), 'escola-a', 7);
        $lista = json_encode($servico->listar(), JSON_UNESCAPED_UNICODE);
        $formulario = json_encode($servico->formulario($gravado['id']), JSON_UNESCAPED_UNICODE);
        $logs = json_encode($servico->logs(), JSON_UNESCAPED_UNICODE);
        $this->assertIsString($lista);
        $this->assertIsString($formulario);
        $this->assertIsString($logs);
        $this->assertStringNotContainsString(self::CHAVE, $lista . $formulario . $logs);
        $this->assertStringNotContainsString(self::CONTA, $lista);
        $this->assertStringContainsString('****4321', $lista);

        $teste = $servico->testar($gravado['id'], $this->cofre(), 'escola-a', 7);
        $this->assertFalse($teste['ok']);
        $this->assertStringNotContainsString(self::CHAVE, $teste['mensagem']);
        $this->assertStringContainsString('Nenhuma cobrança foi emitida', $teste['mensagem']);
        $logsDepois = json_encode($servico->logs());
        $this->assertIsString($logsDepois);
        $this->assertStringNotContainsString(self::CHAVE, $logsDepois);

        $formulario = file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/bancario/Views/admin/bancario/formulario.php');
        $this->assertIsString($formulario);
        $this->assertStringContainsString('name="api_key"', $formulario);
        $this->assertDoesNotMatchRegularExpression('/name="api_key"[^>]*value=/', $formulario);
    }

    public function testProducaoExigeConfirmacaoERecusaSimulado(): void
    {
        $repo = new ConfiguracaoMemoria();
        $servico = $this->servico($repo);
        $gravado = $servico->gravar($this->asaas('producao'), $this->cofre(), 'escola-a', 7);
        $this->assertSame('rascunho', $servico->formulario($gravado['id'])['status']);

        try {
            $servico->ativar($gravado['id'], false, 7);
            $this->fail('Produção sem confirmação deveria falhar.');
        } catch (BancarioException $e) {
            $this->assertSame('producao_sem_confirmacao', $e->codigo);
        }
        $servico->ativar($gravado['id'], true, 7);
        $this->assertSame('ativo', $servico->formulario($gravado['id'])['status']);

        try {
            $servico->gravar($this->asaas('sandbox', 'simulado'), $this->cofre(), 'escola-a', 7);
            $this->fail('Simulado não é instituição da escola.');
        } catch (BancarioException $e) {
            $this->assertSame('provedor_ausente', $e->codigo);
        }

        $id = $repo->inserirIntegracao(
            [
                'provedor_codigo' => 'simulado',
                'documento_beneficiario' => '12345678000199',
                'agencia' => '0001',
                'digito_agencia' => null,
                'numero_conta' => '1',
                'digito_conta' => null,
                'metadados' => '{}',
            ],
            [
                'uuid' => '11111111-1111-4111-8111-111111111111',
                'provedor_codigo' => 'simulado',
                'nome' => 'Simulado',
                'ambiente' => 'producao',
                'configuracoes' => '{}',
                'capacidades' => '{}',
                'criado_por' => 1,
            ]
        );
        $this->expectException(BancarioException::class);
        $servico->ativar($id, true, 7);
    }

    public function testRotaEducashopApontaParaAIntegracaoEscolhida(): void
    {
        $servico = $this->servico(new ConfiguracaoMemoria());
        $gravado = $servico->gravar($this->asaas(), $this->cofre(), 'escola-a', 7);
        $servico->salvarRota([
            'unidade_id' => 1,
            'finalidade' => 'educashop',
            'modalidade' => 'pix',
            'ambiente' => 'sandbox',
            'integracao_id' => $gravado['id'],
            'prioridade' => 10,
            'vigencia_inicio' => '2026-12-04',
        ], 7);
        $rotas = $servico->rotas();
        $this->assertSame('educashop', $rotas[0]['finalidade']);
        $this->assertSame($gravado['id'], $rotas[0]['integracao_id']);
        $this->assertSame('asaas', $servico->formulario($gravado['id'])['provedor_codigo']);
    }

    public function testPermissoesNaoTiramOFinanceiroDeQuemJaTemOModulo(): void
    {
        $lista = AdminPermissionMatrix::resolveModuleAndAction('/admin/finance/bancario', 'GET');
        $this->assertSame('bancario', $lista['module_key']);
        $this->assertSame('visualizar', $lista['action_key']);

        $salvar = AdminPermissionMatrix::resolveModuleAndAction('/admin/finance/bancario/salvar', 'POST');
        $this->assertSame('bancario_credenciais', $salvar['module_key']);
        $this->assertSame('cadastrar', $salvar['action_key']);

        $financeiro = AdminPermissionMatrix::resolveModuleAndAction('/admin/finance', 'GET');
        $this->assertSame('financeiro_dashboard', $financeiro['module_key']);

        $bruto = [
            'financeiro_dashboard' => [
                'visualizar' => true,
                'cadastrar' => true,
                'alterar' => true,
                'excluir' => false,
            ],
        ];
        $efetivas = AdminPermissionMatrix::completarAusentes(
            AdminPermissionMatrix::sanitizePermissions($bruto),
            $bruto,
            'coordenador'
        );
        $this->assertTrue($efetivas['bancario']['visualizar']);
        $this->assertFalse($efetivas['bancario']['excluir']);

        $negado = $bruto + [
            'bancario' => [
                'visualizar' => false,
                'cadastrar' => false,
                'alterar' => false,
                'excluir' => false,
            ],
        ];
        $mantido = AdminPermissionMatrix::completarAusentes(
            AdminPermissionMatrix::sanitizePermissions($negado),
            $negado,
            'coordenador'
        );
        $this->assertFalse($mantido['bancario']['visualizar']);
    }

    public function testCatalogoMasterDoAsaasNaoGuardaSegredo(): void
    {
        $sql = file_get_contents(dirname(__DIR__, 2) . '/database/migrations/2026_12_05_bancario_asaas_catalogo_master.sql');
        $this->assertIsString($sql);
        $this->assertStringContainsString("'asaas'", $sql);
        $this->assertStringNotContainsString('ciphertext', $sql);
        $this->assertStringNotContainsString('api_key', $sql);
        $this->assertStringNotContainsString('asaas_master_config', $sql);
    }

    private function servico(ConfiguracaoMemoria $repo): ServicoConfiguracaoBancaria
    {
        $registro = new RegistroProvedores();
        $registro->registrar(new \App\Modulos\Bancario\Providers\BancoDoBrasil\DescritorBancoDoBrasil());
        $registro->registrar(new DescritorAsaas());
        $registro->registrar(new \App\Modulos\Bancario\Providers\Itau\DescritorItau());
        $registro->registrar(new \App\Modulos\Bancario\Providers\Simulado\ProvedorSimulado());
        return new ServicoConfiguracaoBancaria($repo, $registro, null, null, self::unidades());
    }

    public static function unidades(): BeneficiarioUnidadeService
    {
        $base = [
            'tipo' => 'matriz', 'endereco' => 'Rua A', 'numero' => '10', 'complemento' => '',
            'bairro' => 'Centro', 'cidade' => 'Recife', 'uf' => 'PE', 'cep' => '50000-000',
            'telefone' => '81 3000-0000', 'email' => 'escola@exemplo.com', 'ativo' => 1,
        ];
        return BeneficiarioUnidadeService::emMemoria([
            ['id' => 1, 'nome' => 'Sede', 'razao_social' => 'Escola Exemplo LTDA', 'cnpj' => '12.345.678/0001-99'] + $base,
            ['id' => 2, 'nome' => 'Filial mesmo CNPJ', 'razao_social' => 'Escola Exemplo LTDA', 'cnpj' => '12345678000199', 'tipo' => 'filial'] + $base,
            ['id' => 3, 'nome' => 'Outra empresa', 'razao_social' => 'Outra PJ LTDA', 'cnpj' => '98765432000110', 'tipo' => 'filial'] + $base,
            ['id' => 4, 'nome' => 'Sem endereço', 'razao_social' => 'Escola Exemplo LTDA', 'cnpj' => '11222333000144', 'endereco' => '', 'bairro' => ''] + $base,
        ]);
    }

    private function cofre(): CofreBancario
    {
        return new CofreBancario(['v1' => 'chave-de-teste-fase-03'], 'v1');
    }

    /** @return array<string,mixed> */
    private function asaas(string $ambiente = 'sandbox', string $provedor = 'asaas'): array
    {
        return [
            'nome' => 'Conta da escola',
            'provedor_codigo' => $provedor,
            'ambiente' => $ambiente,
            'unidade_id' => 1,
            'agencia' => '0001',
            'numero_conta' => self::CONTA,
            'api_key' => self::CHAVE,
            'boleto' => '1',
        ];
    }
}
