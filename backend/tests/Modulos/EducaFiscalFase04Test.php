<?php

namespace Tests\Modulos;

use App\Modulos\EducaFiscal\Contratos\ProvedorFiscalDesligado;
use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\ClienteFocus;
use App\Modulos\EducaFiscal\Infra\TransporteCurlFocus;
use App\Modulos\EducaFiscal\Infra\TransporteFocusMemoria;
use App\Modulos\EducaFiscal\Repositorios\ArmazenamentoIntencaoMemoria;
use App\Modulos\EducaFiscal\Repositorios\WebhookFiscalMemoria;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Servicos\CorpoNfseMunicipal;
use App\Modulos\EducaFiscal\Servicos\CorpoNfseNacional;
use App\Modulos\EducaFiscal\Servicos\EmissorServicoFiscal;
use PHPUnit\Framework\TestCase;

/**
 * Fase 4 sem rede. A emissão de teste não chama a Focus.
 */
final class EducaFiscalFase04Test extends TestCase
{
    public function testEmiteNoCenarioCertoENaoTrocaAReferencia(): void
    {
        [$cofre, $repo, $outbox, $transporte, $emissor] = $this->cenario();
        $transporte->respostas[] = [
            'status' => 201,
            'bruto' => '{"status":"processando_autorizacao","ref":"MENSAL1","caminho_xml_nota_fiscal":"/arquivos/202512/nota.xml","url":"https://evil.example/nota.xml"}',
        ];
        $this->assertSame(1, $emissor->emitirUma('worker', new \DateTimeImmutable('2026-12-04 16:00:00')));
        $this->assertSame('processando', $repo->documentos[7]['situacao']);
        $this->assertSame('MENSAL1', $repo->documentos[7]['referencia']);
        $this->assertSame('POST', $transporte->enviados[0]['metodo']);
        $this->assertSame('https://homologacao.focusnfe.com.br/v2/nfse?ref=MENSAL1', $transporte->enviados[0]['url']);
        $this->assertSame('100.00', $transporte->enviados[0]['corpo']['servico']['valor_servicos']);
        $this->assertSame('/arquivos/202512/nota.xml', $repo->documentoEventos[1]['payload']['caminho_xml']);
        $this->assertStringNotContainsString('evil.example', (string) json_encode($repo->documentoEventos));
        $outbox->enfileirarEmissao(1, 7, 'MENSAL1', 'nfse', '2026-12-04 16:00:00');
        $antes = count($transporte->enviados);
        $this->assertSame(1, $emissor->emitirUma('worker', new \DateTimeImmutable('2026-12-04 16:00:30')));
        $this->assertCount($antes, $transporte->enviados);
        $this->assertSame('MENSAL1', $repo->documentos[7]['referencia']);

        $repo->documentos[8] = $repo->documentos[7];
        $repo->documentos[8]['id'] = 8;
        $repo->documentos[8]['tipo'] = 'nfse';
        $repo->documentos[8]['referencia'] = 'MENSAL2';
        $repo->documentos[8]['situacao'] = 'na_fila';
        $repo->contextos[1]['cenario'] = 'C';
        $repo->contextos[1]['habilita_nfse'] = false;
        $repo->contextos[1]['habilita_nfsen_producao'] = true;
        $outbox->enfileirarConsulta(1, 8, 'MENSAL2', 'nfse', '2026-12-04 16:00:00');
        $outbox->outbox[array_key_last($outbox->outbox)]['tipo_evento'] = 'intencao_registrada';
        $antes = count($transporte->enviados);
        $this->assertSame(1, $emissor->emitirUma('worker', new \DateTimeImmutable('2026-12-04 16:01:00')));
        $this->assertCount($antes, $transporte->enviados);
        $this->assertSame('rejeitado', $repo->documentos[8]['situacao']);
        $this->assertSame('MENSAL2', $repo->documentos[8]['referencia']);

        $this->assertTrue(TransporteCurlFocus::urlPermitida('https://homologacao.focusnfe.com.br/v2/nfe?ref=MENSAL1', 'POST'));
        $this->assertTrue(TransporteCurlFocus::urlPermitida('https://homologacao.focusnfe.com.br/v2/nfce?ref=MENSAL1', 'POST'));
        $this->assertTrue(TransporteCurlFocus::urlPermitida('https://homologacao.focusnfe.com.br/v2/nfse?ref=MENSAL1', 'POST'));
        $this->assertTrue(TransporteCurlFocus::urlPermitida('https://homologacao.focusnfe.com.br/v2/nfsen?ref=MENSAL1', 'POST'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://homologacao.focusnfe.com.br/v2/nfse', 'POST'));
        try {
            (new ProvedorFiscalDesligado())->transmitir('MENSAL1', []);
            $this->fail('O provedor genérico continua desligado.');
        } catch (FiscalException $e) {
            $this->assertSame('emissao_desligada', $e->codigo);
        }
    }

    public function testFalhaMantemReferenciaCancelaESeparaLayouts(): void
    {
        [$cofre, $repo, $outbox, $transporte, $emissor] = $this->cenario();
        $transporte->respostas[] = ['status' => 500, 'bruto' => '{"mensagem":"indisponivel"}'];
        $this->assertSame(1, $emissor->emitirUma('worker', new \DateTimeImmutable('2026-12-04 16:00:00')));
        $this->assertSame('desconhecido', $repo->documentos[7]['situacao']);
        $this->assertSame('MENSAL1', $repo->documentos[7]['referencia']);
        $consultas = array_values(array_filter($outbox->outbox, static fn (array $job): bool => $job['tipo_evento'] === 'consulta'));
        $this->assertCount(1, $consultas);
        $this->assertSame('MENSAL1', $consultas[0]['payload']['referencia']);

        $repo->documentos[7]['situacao'] = 'autorizado';
        $transporte->respostas[] = ['status' => 200, 'bruto' => '{"status":"cancelado","ref":"MENSAL1"}'];
        $emissor->cancelar(7, 'Erro na emissao da nota de servico', new \DateTimeImmutable('2026-12-04 17:00:00'));
        $this->assertSame('cancelado', $repo->documentos[7]['situacao']);
        $this->assertSame('MENSAL1', $repo->documentos[7]['referencia']);
        $this->assertSame('DELETE', $transporte->enviados[1]['metodo']);
        $this->assertSame('https://homologacao.focusnfe.com.br/v2/nfse/MENSAL1', $transporte->enviados[1]['url']);
        try {
            $emissor->cancelar(7, 'curta', new \DateTimeImmutable('2026-12-04 17:01:00'));
            $this->fail('Justificativa curta não segue.');
        } catch (FiscalException $e) {
            $this->assertSame('justificativa_invalida', $e->codigo);
        }

        try {
            CorpoNfseNacional::montar(['item_lista_servico' => '0107', 'valor_servico' => '10.00']);
            $this->fail('Campo municipal não entra no layout nacional.');
        } catch (FiscalException $e) {
            $this->assertSame('campo_recusado', $e->codigo);
        }
        $nacional = CorpoNfseNacional::montar([
            'data_competencia' => '2026-12-01',
            'cnpj_prestador' => '12345678000199',
            'valor_servico' => '10.00',
            'descricao_servico' => 'Mensalidade',
        ]);
        $this->assertSame('10.00', $nacional['valor_servico']);
        try {
            CorpoNfseNacional::montar(['valor_servico' => 10.10]);
            $this->fail('Valor numérico não entra no corpo.');
        } catch (FiscalException $e) {
            $this->assertSame('campo_invalido', $e->codigo);
        }
        $this->assertArrayNotHasKey('item_lista_servico', $nacional);
        try {
            CorpoNfseMunicipal::montar(['natureza_operacao' => '1']);
            $this->fail('Corpo municipal incompleto.');
        } catch (FiscalException $e) {
            $this->assertSame('campo_obrigatorio', $e->codigo);
        }
    }

    /** @return array{0:CofreFiscal,1:WebhookFiscalMemoria,2:ArmazenamentoIntencaoMemoria,3:TransporteFocusMemoria,4:EmissorServicoFiscal} */
    private function cenario(): array
    {
        $cofre = new CofreFiscal(['v1' => 'chave-fiscal'], 'v1');
        $repo = new WebhookFiscalMemoria();
        $repo->documentos[7] = [
            'id' => 7,
            'empresa_id' => 1,
            'integracao_id' => 1,
            'ambiente' => 'homologacao',
            'tipo' => 'nfse',
            'referencia' => 'MENSAL1',
            'situacao' => 'na_fila',
            'status_provedor' => null,
            'protocolo' => null,
            'chave_acesso' => null,
            'snapshot' => [
                'data_emissao' => '2026-12-04T10:00:00-03:00',
                'natureza_operacao' => '1',
                'optante_simples_nacional' => false,
                'prestador' => ['cnpj' => '12345678000199', 'inscricao_municipal' => '12345'],
                'tomador' => ['cnpj' => '12345678000199', 'razao_social' => 'Responsavel'],
                'servico' => [
                    'valor_servicos' => '100.00',
                    'iss_retido' => false,
                    'item_lista_servico' => '0107',
                    'discriminacao' => 'Mensalidade',
                    'codigo_municipio' => '3550308',
                ],
            ],
        ];
        $repo->credenciais[] = [
            'integracao_id' => 1,
            'proposito' => 'token',
            'pacote' => $cofre->cifrar('token-master', CofreFiscal::aad('escola-a', 1, 'homologacao', 'token')),
        ];
        $repo->contextos[1] = [
            'cenario' => 'A',
            'regime' => null,
            'habilita_nfse' => true,
            'habilita_nfsen_producao' => false,
        ];
        $outbox = new ArmazenamentoIntencaoMemoria();
        $outbox->enfileirarConsulta(1, 7, 'MENSAL1', 'nfse', '2026-12-04 16:00:00');
        $id = array_key_last($outbox->outbox);
        $outbox->outbox[$id]['tipo_evento'] = 'intencao_registrada';
        $transporte = new TransporteFocusMemoria();
        $emissor = new EmissorServicoFiscal($repo, $outbox, new ClienteFocus($transporte), $cofre, 'escola-a');
        return [$cofre, $repo, $outbox, $transporte, $emissor];
    }
}
