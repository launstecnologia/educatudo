<?php

namespace Tests\Modulos;

use App\Core\AdminPermissionMatrix;
use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\TransporteCurlFocus;
use App\Modulos\EducaFiscal\Infra\TransporteFocusMemoria;
use App\Modulos\EducaFiscal\Repositorios\LeituraFiscalMemoria;
use App\Modulos\EducaFiscal\Seguranca\AutorizacaoFiscal;
use App\Modulos\EducaFiscal\Servicos\CentralFiscal;
use App\Modulos\EducaFiscal\Servicos\DownloadXmlFiscal;
use PHPUnit\Framework\TestCase;

/**
 * Fase 9 sem rede. A central filtra; o responsável só baixa a nota autorizada do próprio filho.
 */
final class EducaFiscalFase09Test extends TestCase
{
    public function testCentralFiltraMascaraCpfEPagina(): void
    {
        $leitura = $this->leitura();
        $central = new CentralFiscal($leitura);
        $financeiro = AdminPermissionMatrix::defaultPermissionsByProfile('financeiro');
        $this->assertFalse(AutorizacaoFiscal::permite($financeiro, 'consultar'));
        $this->assertSame('educa_fiscal_consultar', AdminPermissionMatrix::resolveModuleAndAction('/admin/educa-fiscal', 'GET')['module_key']);
        $this->assertSame('educa_fiscal_exportar', AdminPermissionMatrix::resolveModuleAndAction('/admin/educa-fiscal/exportar/3/xml', 'GET')['module_key']);

        $lista = $central->listar([
            'tipo' => 'nfse',
            'origem' => 'fin',
            'referencia' => 'MENSAL1',
            'competencia_de' => '2026-12',
            'competencia_ate' => '2026-12',
            'empresa_id' => 1,
        ]);
        $this->assertCount(1, $lista['itens']);
        $this->assertSame('MENSAL1', $lista['itens'][0]['referencia']);
        $this->assertSame(1, $lista['totais']['autorizado']);
        $this->assertSame(0, $lista['pendencias']);

        $semDado = $central->detalhe(1, false);
        $comDado = $central->detalhe(1, true);
        $this->assertSame('***.***.***-01', $semDado['pessoas'][0]['valor']);
        $this->assertSame('12345678901', $comDado['pessoas'][0]['valor']);
        $this->assertSame('Mensalidade', $comDado['itens'][0]['descricao']);
        $this->assertSame('autorizado', $comDado['timeline'][0]['situacao']);
        $this->assertTrue($comDado['tem_xml']);

        $pagina = $central->listar(['page' => 2]);
        $this->assertSame(2, $pagina['paginacao']['page']);
        $this->assertCount(1, $pagina['itens']);
        $this->assertSame(11, $pagina['paginacao']['total']);
    }

    public function testPortalNaoEntregaNotaDeOutroFilhoNemArquivoExterno(): void
    {
        $leitura = $this->leitura();
        $central = new CentralFiscal($leitura);
        $portal = $central->listar(['aluno_id' => 7, 'somente_publicados' => true]);
        $this->assertCount(1, $portal['itens']);
        $this->assertSame('MENSAL1', $portal['itens'][0]['referencia']);
        $this->assertSame([], $central->listar(['aluno_id' => 8, 'somente_publicados' => true])['itens']);

        $transporte = new TransporteFocusMemoria();
        $download = new DownloadXmlFiscal($transporte);
        $nota = $leitura->documento(1);
        $eventos = $leitura->eventos(1);
        try {
            $download->url($nota, $eventos, 'pais', false, [8]);
            $this->fail('Outro filho.');
        } catch (FiscalException $e) {
            $this->assertSame('acesso_negado', $e->codigo);
        }
        try {
            $download->url($nota, $eventos, 'admin', false, []);
            $this->fail('Sem exportar.');
        } catch (FiscalException $e) {
            $this->assertSame('acesso_negado', $e->codigo);
        }
        $this->assertSame([], $transporte->enviados);
        $url = $download->url($nota, $eventos, 'pais', false, [7]);
        $this->assertSame('https://homologacao.focusnfe.com.br/arquivos/202612/nota.xml', $url);
        $this->assertTrue(TransporteCurlFocus::urlPermitida($url, 'GET'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://homologacao.focusnfe.com.br/arquivos/202612/nota.xml', 'POST'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://evil.example/arquivos/202612/nota.xml', 'GET'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('http://www.fazenda.pr.gov.br/nfce/qrcode', 'GET'));

        $fila = $leitura->documento(2);
        try {
            $download->url($fila, $leitura->eventos(2), 'pais', false, [7]);
            $this->fail('Nota ainda na fila.');
        } catch (FiscalException $e) {
            $this->assertSame('acesso_negado', $e->codigo);
        }
    }

    private function leitura(): LeituraFiscalMemoria
    {
        $leitura = new LeituraFiscalMemoria();
        $leitura->empresas[] = ['id' => 1, 'razao_social' => 'Escola', 'cnpj' => '12345678000199'];
        $leitura->documentos[1] = $this->nota(1, 7, 'MENSAL1', 'fin:parcela:1', 'nfse', 'autorizado', '2026-12');
        $leitura->documentos[2] = $this->nota(2, 7, 'MENSAL2', 'fin:parcela:2', 'nfse', 'na_fila', '2026-12');
        for ($i = 3; $i <= 11; $i++) {
            $leitura->documentos[$i] = $this->nota($i, 9, 'LOJA' . $i, 'shop:pedido:' . $i, 'nfe', 'autorizado', '2026-11');
        }
        $leitura->eventos[] = [
            'documento_id' => 1,
            'tipo' => 'emissao',
            'situacao' => 'autorizado',
            'protocolo' => '135',
            'ocorrido_em' => '2026-12-04 18:00:00',
            'payload' => [
                'caminho_xml' => '/arquivos/202612/nota.xml',
                'qrcode_url' => 'http://www.fazenda.pr.gov.br/nfce/qrcode',
            ],
        ];
        return $leitura;
    }

    /** @return array<string,mixed> */
    private function nota(int $id, int $aluno, string $referencia, string $chave, string $tipo, string $situacao, string $competencia): array
    {
        return [
            'id' => $id,
            'empresa_id' => 1,
            'integracao_id' => 4,
            'razao_social' => 'Escola',
            'ambiente' => 'homologacao',
            'aluno_id' => $aluno,
            'tipo' => $tipo,
            'referencia' => $referencia,
            'chave_negocio' => $chave,
            'situacao' => $situacao,
            'competencia' => $competencia,
            'total' => '50.00',
            'base_tributavel' => '50.00',
            'protocolo' => '135',
            'chave_acesso' => '41190612345678000123650010000000121743484310',
            'snapshot' => [
                'tomador' => ['cpf' => '12345678901'],
                'servico' => ['discriminacao' => 'Mensalidade', 'valor_servicos' => '50.00'],
            ],
        ];
    }
}
