<?php

namespace Tests\Modulos;

use App\Core\AdminPermissionMatrix;
use App\Core\ModuloCatalogo;
use App\Core\ModuloRegistry;
use App\Modulos\EducaFiscal\Contratos\ProvedorFiscalDesligado;
use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Repositorios\ArmazenamentoIntencaoMemoria;
use App\Modulos\EducaFiscal\Seguranca\AutorizacaoFiscal;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Seguranca\SanitizadorFiscal;
use App\Modulos\EducaFiscal\Servicos\ConsumidorOutboxFiscal;
use App\Modulos\EducaFiscal\Servicos\DinheiroFiscal;
use App\Modulos\EducaFiscal\Servicos\IntencaoFiscalService;
use App\Modulos\EducaFiscal\Servicos\MaquinaEstadoFiscal;
use App\Modulos\EducaFiscal\Servicos\ReconciliacaoFiscal;
use PHPUnit\Framework\TestCase;

final class EducaFiscalFase01Test extends TestCase
{
    public function testModuloNasceDesligadoENaoEntraNoPerfilFinanceiro(): void
    {
        $this->assertSame('0', ModuloRegistry::featureDefault('educa_fiscal'));
        $manifest = ModuloRegistry::get('educa-fiscal');
        $this->assertIsArray($manifest);
        $this->assertTrue($manifest['feature_gate']);
        $this->assertSame('/admin/educa-fiscal', $manifest['menu']['admin'][0]['path']);

        $financeiro = AdminPermissionMatrix::defaultPermissionsByProfile('financeiro');
        $this->assertFalse(AutorizacaoFiscal::permite($financeiro, 'consultar'));
        $this->assertFalse(AutorizacaoFiscal::permite($financeiro, 'emitir'));
        $this->assertFalse(AutorizacaoFiscal::permite($financeiro, 'cancelar'));
        $this->assertFalse(AutorizacaoFiscal::permite($financeiro, 'configurar'));
        $this->assertFalse(AutorizacaoFiscal::permite($financeiro, 'dados_pessoais'));

        $dev = AdminPermissionMatrix::defaultPermissionsByProfile('dev');
        $this->assertTrue(AutorizacaoFiscal::permite($dev, 'emitir'));
        $this->assertFalse(AutorizacaoFiscal::permite([
            'educa_fiscal_emitir' => ['cadastrar' => true],
        ], 'cancelar'));
        $this->assertTrue(AutorizacaoFiscal::permite([
            'educa_fiscal_emitir' => ['cadastrar' => true],
        ], 'emitir'));
    }

    public function testFiscalAcompanhaOFinanceiroLigado(): void
    {
        $this->assertSame('1', ModuloCatalogo::statusEfetivo('educa_fiscal', []));
        $this->assertSame('1', ModuloCatalogo::statusEfetivo('educa_fiscal', [
            'module_financeiro' => '1',
            'module_educa_fiscal' => '0',
        ]));
        $gravado = ModuloCatalogo::configFromPost(['geral_financeiro' => '1'], ['0', '1', '2'], 'escola-a');
        $this->assertSame('1', $gravado['module_financeiro']);
        $this->assertSame('1', $gravado['module_educa_fiscal']);
    }

    public function testFiscalAcompanhaOFinanceiroDesligadoMesmoComFlagPropria(): void
    {
        $this->assertSame('0', ModuloCatalogo::statusEfetivo('educa_fiscal', [
            'module_financeiro' => '0',
            'module_educa_fiscal' => '1',
        ]));
        $this->assertSame('2', ModuloCatalogo::statusEfetivo('educa_fiscal', [
            'module_financeiro' => '2',
        ]));
        $gravado = ModuloCatalogo::configFromPost(['geral_financeiro' => '0'], ['0', '1', '2'], 'escola-b');
        $this->assertSame('0', $gravado['module_financeiro']);
        $this->assertSame('0', $gravado['module_educa_fiscal']);
    }

    public function testCofreNaoAbreSegredoDeOutraEscola(): void
    {
        $cofre = new CofreFiscal(['v1' => 'chave-fiscal'], 'v1');
        $aadA = CofreFiscal::aad('escola-a', 4, 'homologacao', 'token');
        $aadB = CofreFiscal::aad('escola-b', 4, 'homologacao', 'token');
        $pacote = $cofre->cifrar('token-homologacao', $aadA);
        $this->assertSame('token-homologacao', $cofre->decifrar($pacote, $aadA));
        $this->assertArrayNotHasKey('ciphertext', $cofre->paraResposta($pacote));

        try {
            $cofre->decifrar($pacote, $aadB);
            $this->fail('Segredo de outra escola não pode abrir.');
        } catch (FiscalException $e) {
            $this->assertSame('cofre_aad', $e->codigo);
        }

        $limpo = SanitizadorFiscal::limpar([
            'cpf' => '12345678901',
            'token' => 'segredo',
            'referencia' => 'NFSE1',
        ]);
        $this->assertSame('[redigido]', $limpo['cpf']);
        $this->assertSame('[redigido]', $limpo['token']);
        $this->assertSame('NFSE1', $limpo['referencia']);
    }

    public function testIntencaoRepetidaConservaReferenciaEDoisConsumidoresNaoDividem(): void
    {
        $memoria = new ArmazenamentoIntencaoMemoria();
        $servico = new IntencaoFiscalService($memoria);
        $pedido = $this->pedido('MENSAL12026', 'parcela-30-2026-12');
        $pedido['snapshot'] = ['cpf' => '12345678901', 'descricao' => 'Mensalidade'];

        $primeiro = $servico->registrar($pedido);
        $segundo = $servico->registrar(array_merge($pedido, ['referencia' => 'OUTRAREF']));
        $this->assertSame($primeiro['id'], $segundo['id']);
        $this->assertSame('MENSAL12026', $segundo['referencia']);
        $this->assertCount(1, $memoria->outbox);
        $payload = json_encode($memoria->outbox[1]['payload']);
        $this->assertStringNotContainsString('12345678901', (string) $payload);

        $agora = new \DateTimeImmutable('2026-12-04 12:00:00');
        $consumidor = new ConsumidorOutboxFiscal($memoria);
        $jobA = $consumidor->reservar('worker-a', $agora);
        $jobB = $consumidor->reservar('worker-b', $agora);
        $this->assertNotNull($jobA);
        $this->assertNull($jobB);
        $this->assertSame(1, $consumidor->recuperar($agora->modify('+31 seconds')));
        $jobC = $consumidor->reservar('worker-c', $agora->modify('+31 seconds'));
        $this->assertNotNull($jobC);
        $this->assertSame('MENSAL12026', $memoria->buscar((int) $primeiro['id'])['referencia']);
        $this->assertSame('na_fila', $memoria->buscar((int) $primeiro['id'])['situacao']);
    }

    public function testReferenciaEmUsoTimeoutEProvedorDesligado(): void
    {
        $memoria = new ArmazenamentoIntencaoMemoria();
        $servico = new IntencaoFiscalService($memoria);
        $servico->registrar($this->pedido('REF1', 'parcela-1'));
        try {
            $servico->registrar(array_merge($this->pedido('COMSEGREDO', 'parcela-segredo'), [
                'snapshot' => ['token' => 'nao-pode'],
            ]));
            $this->fail('Snapshot com segredo deveria ser recusado.');
        } catch (FiscalException $e) {
            $this->assertSame('snapshot_com_segredo', $e->codigo);
        }
        try {
            $servico->registrar($this->pedido('REF1', 'parcela-2'));
            $this->fail('A mesma referência não pode abrir outra intenção.');
        } catch (FiscalException $e) {
            $this->assertSame('referencia_em_uso', $e->codigo);
        }

        $this->assertSame('0.30', DinheiroFiscal::somar('0.10', '0.20'));
        $maquina = new MaquinaEstadoFiscal();
        $this->assertSame('autorizado', $maquina->aplicarStatusProvedor('autorizado', 'processando_autorizacao'));
        $this->assertSame('cancelado', $maquina->aplicarStatusProvedor('cancelamento_pendente', 'cancelado'));
        $reconciliado = (new ReconciliacaoFiscal())->marcarDesconhecido([
            'situacao' => 'transmitindo',
            'referencia' => 'REF1',
        ]);
        $this->assertSame('desconhecido', $reconciliado['situacao']);
        $this->assertSame('REF1', $reconciliado['referencia']);

        $provedor = new ProvedorFiscalDesligado();
        $this->assertFalse($provedor->capacidades()['nfse']);
        $this->expectException(FiscalException::class);
        $provedor->transmitir('REF1', []);
    }

    public function testMigrationNaoDeclaraEscolaId(): void
    {
        $sql = file_get_contents(dirname(__DIR__, 2) . '/database/migrations/2026_12_04_educa_fiscal_fundacao.sql');
        $this->assertIsString($sql);
        $this->assertStringNotContainsString('escola_id', $sql);
        $this->assertStringNotContainsString('tenant_id', $sql);
    }

    /** @return array<string,mixed> */
    private function pedido(string $referencia, string $chave): array
    {
        return [
            'empresa_id' => 1,
            'integracao_id' => 9,
            'ambiente' => 'homologacao',
            'tipo' => 'nfse',
            'referencia' => $referencia,
            'chave_negocio' => $chave,
            'competencia' => '2026-12',
            'total' => '100.00',
            'base_tributavel' => '100.00',
            'snapshot' => ['descricao' => 'Mensalidade'],
            'agora' => '2026-12-04 12:00:00',
        ];
    }
}
