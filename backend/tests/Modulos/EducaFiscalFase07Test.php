<?php

namespace Tests\Modulos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\ClienteFocus;
use App\Modulos\EducaFiscal\Infra\TransporteCurlFocus;
use App\Modulos\EducaFiscal\Infra\TransporteFocusMemoria;
use App\Modulos\EducaFiscal\Repositorios\ArmazenamentoIntencaoMemoria;
use App\Modulos\EducaFiscal\Repositorios\WebhookFiscalMemoria;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Servicos\CorpoNfe;
use App\Modulos\EducaFiscal\Servicos\EmissorNfeFiscal;
use App\Modulos\EducaFiscal\Servicos\IntencaoFiscalService;
use App\Modulos\EducaFiscal\Servicos\PerfilTributarioFiscal;
use PHPUnit\Framework\TestCase;

/**
 * Fase 7 sem rede. A NF-e do pedido não vira NFC-e e a devolução não cancela a venda.
 */
final class EducaFiscalFase07Test extends TestCase
{
    private const CHAVE = '41190612345678000123550010000000221923094166';

    public function testPedidoDevolucaoCartaEInutilizacao(): void
    {
        [$repo, $intencao, $transporte, $emissor] = $this->cenario();
        $agora = new \DateTimeImmutable('2026-12-04 12:00:00');
        $primeiro = $emissor->enfileirar($this->pedido(), 'PEDIDO10', 1, 1, 'homologacao', $agora);
        $segundo = $emissor->enfileirar($this->pedido(), 'OUTRAREF', 1, 1, 'homologacao', $agora);
        $this->assertSame($primeiro['id'], $segundo['id']);
        $this->assertSame('PEDIDO10', $segundo['referencia']);
        $this->assertSame('shop:pedido:10', $segundo['chave_negocio']);
        $this->assertCount(1, $intencao->outbox);
        $this->assertSame([], $transporte->enviados);

        $repo->documentos[(int) $primeiro['id']] = $primeiro;
        $transporte->respostas[] = [
            'status' => 201,
            'bruto' => '{"status":"autorizado","chave_nfe":"NFe' . self::CHAVE . '","caminho_xml_nota_fiscal":"/arquivos/202512/pedido.xml"}',
        ];
        $this->assertSame(1, $emissor->emitirUma('worker', $agora));
        $this->assertSame('autorizado', $repo->documentos[1]['situacao']);
        $this->assertSame(self::CHAVE, $repo->documentos[1]['chave_acesso']);
        $this->assertSame('POST', $transporte->enviados[0]['metodo']);
        $this->assertSame('https://homologacao.focusnfe.com.br/v2/nfe?ref=PEDIDO10', $transporte->enviados[0]['url']);
        $this->assertSame('50.00', $transporte->enviados[0]['corpo']['items'][0]['valor_bruto']);
        $this->assertSame(CorpoNfe::NOME_HOMOLOGACAO, $transporte->enviados[0]['corpo']['nome_destinatario']);
        $this->assertSame(1, $transporte->enviados[0]['corpo']['finalidade_emissao']);

        $devolucao = $emissor->devolver($repo->documentos[1], $this->pedido(), 'DEV10', $agora);
        $this->assertSame('autorizado', $repo->documentos[1]['situacao']);
        $this->assertSame('shop:devolucao:10', $devolucao['chave_negocio']);
        $this->assertSame(4, $devolucao['snapshot']['finalidade_emissao']);
        $this->assertSame(self::CHAVE, $devolucao['snapshot']['notas_referenciadas'][0]['chave_nfe']);
        $this->assertCount(1, $transporte->enviados);

        $transporte->respostas[] = ['status' => 200, 'bruto' => '{"status":"autorizado","caminho_xml_carta_correcao":"/arquivos/202512/carta.xml"}'];
        $emissor->corrigir(1, 'Correcao do endereco de entrega do pedido', $agora);
        $this->assertSame('autorizado', $repo->documentos[1]['situacao']);
        $this->assertSame('POST', $transporte->enviados[1]['metodo']);
        $this->assertSame('https://homologacao.focusnfe.com.br/v2/nfe/PEDIDO10/carta_correcao', $transporte->enviados[1]['url']);
        $this->assertSame(1, $repo->contarEventos(1, 'carta_correcao'));
        try {
            $emissor->corrigir(1, 'curta', $agora);
            $this->fail('Carta curta não segue.');
        } catch (FiscalException $e) {
            $this->assertSame('correcao_invalida', $e->codigo);
        }

        $transporte->respostas[] = ['status' => 200, 'bruto' => '{"status":"cancelado"}'];
        $emissor->cancelar(1, 'Pedido do EducaShop cancelado pela escola', $agora);
        $this->assertSame('cancelado', $repo->documentos[1]['situacao']);
        $this->assertSame('DELETE', $transporte->enviados[2]['metodo']);
        $this->assertSame('https://homologacao.focusnfe.com.br/v2/nfe/PEDIDO10', $transporte->enviados[2]['url']);

        $antes = count($intencao->documentos);
        $transporte->respostas[] = ['status' => 200, 'bruto' => '{"status":"autorizado","caminho_xml":"/arquivos/202512/inu.xml"}'];
        $emissor->inutilizar([
            'cnpj' => '12345678000199',
            'serie' => '1',
            'numero_inicial' => 7,
            'numero_final' => 9,
            'justificativa' => 'Faixa nao utilizada na serie',
        ], 'homologacao', 'token-master');
        $this->assertCount($antes, $intencao->documentos);
        $this->assertSame('https://homologacao.focusnfe.com.br/v2/nfe/inutilizacao', $transporte->enviados[3]['url']);
        $this->assertTrue(TransporteCurlFocus::urlPermitida('https://homologacao.focusnfe.com.br/v2/nfce?ref=PEDIDO10', 'POST'));
        $this->assertTrue(TransporteCurlFocus::urlPermitida('https://homologacao.focusnfe.com.br/v2/nfce/inutilizacao', 'POST'));
    }

    public function testFalhaConsultaAMesmaReferencia(): void
    {
        [$repo, $intencao, $transporte, $emissor] = $this->cenario();
        $agora = new \DateTimeImmutable('2026-12-04 12:00:00');
        $doc = $emissor->enfileirar($this->pedido(), 'PEDIDO11', 1, 1, 'homologacao', $agora);
        $repo->documentos[(int) $doc['id']] = $doc;
        $transporte->respostas[] = ['status' => 500, 'bruto' => '{"mensagem":"indisponivel"}'];
        $this->assertSame(1, $emissor->emitirUma('worker', $agora));
        $this->assertSame('desconhecido', $repo->documentos[(int) $doc['id']]['situacao']);
        $this->assertSame('PEDIDO11', $repo->documentos[(int) $doc['id']]['referencia']);
        $consultas = array_values(array_filter($intencao->outbox, static fn (array $job): bool => $job['tipo_evento'] === 'consulta'));
        $this->assertCount(1, $consultas);
        $this->assertSame('PEDIDO11', $consultas[0]['payload']['referencia']);
    }

    /** @return array{0:WebhookFiscalMemoria,1:ArmazenamentoIntencaoMemoria,2:TransporteFocusMemoria,3:EmissorNfeFiscal} */
    private function cenario(): array
    {
        $cofre = new CofreFiscal(['v1' => 'chave-fiscal'], 'v1');
        $repo = new WebhookFiscalMemoria();
        $repo->credenciais[] = [
            'integracao_id' => 1,
            'proposito' => 'token',
            'pacote' => $cofre->cifrar('token-master', CofreFiscal::aad('escola-a', 1, 'homologacao', 'token')),
        ];
        $intencao = new ArmazenamentoIntencaoMemoria();
        $transporte = new TransporteFocusMemoria();
        $emissor = new EmissorNfeFiscal($repo, $intencao, new IntencaoFiscalService($intencao), new ClienteFocus($transporte), $cofre, 'escola-a');
        return [$repo, $intencao, $transporte, $emissor];
    }

    /** @return array<string,mixed> */
    private function pedido(): array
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
            'item' => ['codigo_ncm' => '49111090', 'cfop' => '5102', 'icms_origem' => 0],
        ], 15, new \DateTimeImmutable('2026-12-04 10:00:00'));
        return [
            'pedido_id' => 10,
            'finalidade_emissao' => 1,
            'tipo_documento' => 1,
            'natureza_operacao' => 'Venda',
            'data_emissao' => '2026-12-04T12:00:00-03:00',
            'cnpj_emitente' => '12345678000199',
            'nome_destinatario' => CorpoNfe::NOME_HOMOLOGACAO,
            'cpf_destinatario' => '52998224725',
            'uf_emitente' => 'SP',
            'uf_destinatario' => 'SP',
            'itens' => [[
                'produto_id' => 7,
                'descricao' => 'Apostila',
                'quantidade_comercial' => 1,
                'valor_unitario_comercial' => '50.00',
                'valor_bruto' => '50.00',
                'perfil' => $perfil,
            ]],
        ];
    }
}
