<?php

namespace Tests\Modulos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\ClienteFocus;
use App\Modulos\EducaFiscal\Infra\TransporteCurlFocus;
use App\Modulos\EducaFiscal\Infra\TransporteFocusMemoria;
use App\Modulos\EducaFiscal\Repositorios\ArmazenamentoIntencaoMemoria;
use App\Modulos\EducaFiscal\Repositorios\WebhookFiscalMemoria;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Servicos\CorpoNfce;
use App\Modulos\EducaFiscal\Servicos\EmissorNfceFiscal;
use App\Modulos\EducaFiscal\Servicos\IntencaoFiscalService;
use App\Modulos\EducaFiscal\Servicos\PerfilTributarioFiscal;
use PHPUnit\Framework\TestCase;

/**
 * Fase 8 sem rede. A NFC-e do PDV não leva o CSC e não troca a referência na contingência.
 */
final class EducaFiscalFase08Test extends TestCase
{
    public function testPdvAutorizaNaMesmaReferenciaERespeitaPrazo(): void
    {
        [$repo, $intencao, $transporte, $emissor, $cofre] = $this->cenario();
        $this->guardarSegredo($repo, $cofre);
        $agora = new \DateTimeImmutable('2026-12-04 18:00:00');
        $homologacao = ['ufs' => ['SP'], 'vinculo_software_house' => false];
        $primeiro = $emissor->enfileirar($this->venda(), $homologacao, 'PDV10', 1, 1, 'homologacao', $agora);
        $segundo = $emissor->enfileirar($this->venda(), $homologacao, 'OUTRA', 1, 1, 'homologacao', $agora);
        $this->assertSame($primeiro['id'], $segundo['id']);
        $this->assertSame('PDV10', $segundo['referencia']);
        $repo->documentos[1] = $primeiro;
        $transporte->respostas[] = [
            'status' => 201,
            'bruto' => '{"status":"autorizado","chave_nfe":"NFe41190612345678000123650010000000121743484310","contingencia_offline":true,"contingencia_offline_efetivada":false,"qrcode_url":"http://www.fazenda.pr.gov.br/nfce/qrcode","caminho_xml_nota_fiscal":"/arquivos/202512/nfce.xml"}',
        ];
        $this->assertSame(1, $emissor->emitirUma('worker', $agora));
        $this->assertSame('autorizado', $repo->documentos[1]['situacao']);
        $this->assertSame('PDV10', $repo->documentos[1]['referencia']);
        $this->assertSame('https://homologacao.focusnfe.com.br/v2/nfce?ref=PDV10', $transporte->enviados[0]['url']);
        $this->assertArrayNotHasKey('cpf_destinatario', $transporte->enviados[0]['corpo']);
        $this->assertStringNotContainsString('segredo-csc', (string) json_encode($transporte->enviados));
        $this->assertStringNotContainsString('fazenda.pr.gov.br', (string) json_encode($repo->documentoEventos));
        $this->assertTrue($repo->documentoEventos[1]['payload']['contingencia_offline']);
        $this->assertCount(1, $transporte->enviados);

        try {
            $emissor->cancelar(1, 'Venda do PDV desfeita no caixa', $agora->modify('+31 minutes'));
            $this->fail('Passou de 30 minutos.');
        } catch (FiscalException $e) {
            $this->assertSame('prazo_cancelamento', $e->codigo);
        }
        $this->assertCount(1, $transporte->enviados);
        $transporte->respostas[] = ['status' => 200, 'bruto' => '{"status":"cancelado"}'];
        $emissor->cancelar(1, 'Venda do PDV desfeita no caixa', $agora->modify('+10 minutes'));
        $this->assertSame('cancelado', $repo->documentos[1]['situacao']);
        $this->assertSame('DELETE', $transporte->enviados[1]['metodo']);
        $this->assertSame('https://homologacao.focusnfe.com.br/v2/nfce/PDV10', $transporte->enviados[1]['url']);
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://homologacao.focusnfe.com.br/v2/nfce/PDV10/email', 'POST'));
    }

    public function testSemCscOuUfNaoChamaAFocus(): void
    {
        [$repo, $intencao, $transporte, $emissor] = $this->cenario();
        $agora = new \DateTimeImmutable('2026-12-04 18:00:00');
        $doc = $emissor->enfileirar($this->venda(), ['ufs' => ['SP'], 'vinculo_software_house' => false], 'PDV11', 1, 1, 'homologacao', $agora);
        $repo->documentos[(int) $doc['id']] = $doc;
        $repo->credenciais[] = [
            'integracao_id' => 1,
            'proposito' => 'token',
            'pacote' => (new CofreFiscal(['v1' => 'chave-fiscal'], 'v1'))->cifrar('token-master', CofreFiscal::aad('escola-a', 1, 'homologacao', 'token')),
        ];
        $this->assertSame(1, $emissor->emitirUma('worker', $agora));
        $this->assertSame([], $transporte->enviados);
        $this->assertSame('na_fila', $repo->documentos[(int) $doc['id']]['situacao']);
        $this->assertSame('PDV11', $repo->documentos[(int) $doc['id']]['referencia']);

        try {
            $emissor->enfileirar($this->venda(), ['ufs' => ['RJ'], 'vinculo_software_house' => false], 'PDV12', 1, 1, 'homologacao', $agora);
            $this->fail('UF fora da homologação.');
        } catch (FiscalException $e) {
            $this->assertSame('uf_nao_homologada', $e->codigo);
        }
        $parana = $this->venda();
        $parana['uf_emitente'] = 'PR';
        try {
            $emissor->enfileirar($parana, ['ufs' => ['PR'], 'vinculo_software_house' => false], 'PDV13', 1, 1, 'homologacao', $agora);
            $this->fail('PR sem vínculo.');
        } catch (FiscalException $e) {
            $this->assertSame('vinculo_ausente', $e->codigo);
        }
        $comNumero = $this->venda();
        $comNumero['numero'] = '12';
        try {
            $emissor->enfileirar($comNumero, ['ufs' => ['SP'], 'vinculo_software_house' => false], 'PDV14', 1, 1, 'homologacao', $agora);
            $this->fail('Número manual na emissão comum.');
        } catch (FiscalException $e) {
            $this->assertSame('numeracao_manual', $e->codigo);
        }
        $this->assertSame([], $transporte->enviados);
    }

    public function testRejeicaoContingenciaManualEInutilizacao(): void
    {
        [$repo, $intencao, $transporte, $emissor, $cofre] = $this->cenario();
        $this->guardarSegredo($repo, $cofre);
        $agora = new \DateTimeImmutable('2026-12-04 18:00:00');
        $homologacao = ['ufs' => ['SP'], 'vinculo_software_house' => false];
        $doc = $emissor->enfileirar($this->venda(), $homologacao, 'PDV20', 1, 1, 'homologacao', $agora);
        $repo->documentos[(int) $doc['id']] = $doc;
        $transporte->respostas[] = ['status' => 201, 'bruto' => '{"status":"erro_autorizacao","mensagem":"rejeitada"}'];
        $this->assertSame(1, $emissor->emitirUma('worker', $agora));
        $this->assertSame('rejeitado', $repo->documentos[(int) $doc['id']]['situacao']);
        $this->assertSame('PDV20', $repo->documentos[(int) $doc['id']]['referencia']);
        $this->assertCount(1, $transporte->enviados);

        $manual = $this->venda();
        $manual['venda_id'] = 21;
        $manual['contingencia_manual'] = true;
        $manual['numero'] = '12';
        $manual['serie'] = '1';
        $manual['codigo_unico'] = '12345678';
        $corpo = CorpoNfce::montar($manual, $homologacao);
        $this->assertSame('12', $corpo['numero']);
        $offline = $emissor->enfileirar($manual, $homologacao, 'PDV21', 1, 1, 'homologacao', $agora);
        $repo->documentos[(int) $offline['id']] = $offline;
        $transporte->respostas[] = ['status' => 201, 'bruto' => '{"status":"autorizado","chave_nfe":"41190612345678000123650010000000121743484310"}'];
        $this->assertSame(1, $emissor->emitirUma('worker', $agora));
        $this->assertStringContainsString('forma_emissao=offline', $transporte->enviados[1]['url']);
        $this->assertSame('12', $transporte->enviados[1]['corpo']['numero']);

        $antes = count($repo->documentos);
        $transporte->respostas[] = ['status' => 200, 'bruto' => '{"status":"autorizado"}'];
        $emissor->inutilizar([
            'cnpj' => '12345678000199',
            'serie' => '1',
            'numero_inicial' => 12,
            'numero_final' => 12,
            'justificativa' => 'Faixa pulada na contingência',
        ], 'homologacao', 'token-master');
        $this->assertSame($antes, count($repo->documentos));
        $this->assertSame('https://homologacao.focusnfe.com.br/v2/nfce/inutilizacao', $transporte->enviados[2]['url']);
        $transporte->respostas[] = ['status' => 200, 'bruto' => '{"status":"erro_cancelamento"}'];
        $emissor->cancelar((int) $offline['id'], 'Venda do PDV desfeita no caixa', $agora->modify('+10 minutes'));
        $this->assertSame('autorizado', $repo->documentos[(int) $offline['id']]['situacao']);
        $this->assertSame('2026-12-04 18:00:00', $repo->ocorridoEm((int) $offline['id'], 'emissao', 'autorizado'));
        $chamadas = count($transporte->enviados);
        try {
            $emissor->cancelar((int) $offline['id'], 'Venda do PDV desfeita no caixa', $agora->modify('+31 minutes'));
            $this->fail('O prazo de 30 minutos recomeçou.');
        } catch (FiscalException $e) {
            $this->assertSame('prazo_cancelamento', $e->codigo);
        }
        $this->assertCount($chamadas, $transporte->enviados);
        $this->assertSame(0, $emissor->emitirUma('worker', $agora));
    }

    /** @return array{0:WebhookFiscalMemoria,1:ArmazenamentoIntencaoMemoria,2:TransporteFocusMemoria,3:EmissorNfceFiscal,4:CofreFiscal} */
    private function cenario(): array
    {
        $cofre = new CofreFiscal(['v1' => 'chave-fiscal'], 'v1');
        $repo = new WebhookFiscalMemoria();
        $intencao = new ArmazenamentoIntencaoMemoria();
        $transporte = new TransporteFocusMemoria();
        $emissor = new EmissorNfceFiscal($repo, $intencao, new IntencaoFiscalService($intencao), new ClienteFocus($transporte), $cofre, 'escola-a');
        return [$repo, $intencao, $transporte, $emissor, $cofre];
    }

    private function guardarSegredo(WebhookFiscalMemoria $repo, CofreFiscal $cofre): void
    {
        foreach (['token' => 'token-master', 'csc' => 'segredo-csc', 'csc_id' => '000001'] as $proposito => $valor) {
            $repo->credenciais[] = [
                'integracao_id' => 1,
                'proposito' => $proposito,
                'pacote' => $cofre->cifrar($valor, CofreFiscal::aad('escola-a', 1, 'homologacao', $proposito)),
            ];
        }
    }

    /** @return array<string,mixed> */
    private function venda(): array
    {
        $perfil = PerfilTributarioFiscal::aprovar([
            'produto_id' => 7,
            'versao' => 1,
            'vigente_de' => '2026-01-01',
            'contexto' => [
                'uf_origem' => 'SP',
                'uf_destino' => 'SP',
                'consumidor' => true,
                'regime' => 'simples_nacional',
                'operacao' => 'venda',
            ],
            'item' => [
                'codigo_ncm' => '49111090',
                'cfop' => '5102',
                'icms_origem' => 0,
                'icms_situacao_tributaria' => '102',
            ],
        ], 15, new \DateTimeImmutable('2026-12-04 10:00:00'));
        return [
            'venda_id' => 10,
            'uf_emitente' => 'SP',
            'cnpj_emitente' => '12345678000199',
            'data_emissao' => '2026-12-04T18:00:00-03:00',
            'presenca_comprador' => '1',
            'modalidade_frete' => '9',
            'local_destino' => '1',
            'natureza_operacao' => 'VENDA AO CONSUMIDOR',
            'formas_pagamento' => [['forma_pagamento' => '01', 'valor_pagamento' => '50.00']],
            'itens' => [[
                'produto_id' => 7,
                'descricao' => 'Apostila',
                'quantidade_comercial' => 1,
                'unidade_comercial' => 'un',
                'valor_unitario_comercial' => '50.00',
                'valor_bruto' => '50.00',
                'perfil' => $perfil,
            ]],
        ];
    }
}
