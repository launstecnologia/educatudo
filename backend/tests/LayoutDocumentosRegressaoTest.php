<?php

use App\Modulos\ModelosDocumentos\Services\LayoutsHistoricoEscolar;
use App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService;
use PHPUnit\Framework\TestCase;

final class LayoutDocumentosRegressaoTest extends TestCase
{
    private function servico(): ModeloDocumentoService
    {
        return new class extends ModeloDocumentoService {
            public function __construct() {}
            public function aplicarLayoutPadraoNoModelo(array $modelo): array
            {
                return $modelo;
            }
        };
    }

    public function testFundoNaoCriaFolhaAdicional(): void
    {
        $servico = $this->servico();
        $estrutura = ModeloDocumentoService::estruturaVazia();
        $estrutura['page']['margin'] = ['top' => 40, 'right' => 20, 'bottom' => 20, 'left' => 20];
        $estrutura['page']['imprimirFundo'] = true;
        $estrutura['page']['fundo'] = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aF9sAAAAASUVORK5CYII=';
        $secao = ModeloDocumentoService::secaoPadrao([100]);
        $secao['columns'][0]['elements'][] = ModeloDocumentoService::elementoEstrutura('html', ['html' => '<p>Declaração de matrícula</p>']);
        $estrutura['body']['sections'] = [$secao];
        $modelo = ['codigo' => 'declaracao_teste', 'estrutura_json' => json_encode($estrutura)];
        $html = $servico->renderHtml($modelo, ['assinante_nome' => 'Teste', 'assinante_cargo' => 'Teste', 'logo_html' => '<span></span>'], 'simples');
        self::assertStringContainsString('class="folha-fundo"', $html);
        self::assertStringContainsString('Declaração de matrícula', $html);
        self::assertStringContainsString('top: -40mm; left: -20mm', $html);
        $pdf = new Dompdf\Dompdf();
        $pdf->loadHtml($html, 'UTF-8');
        $servico->aplicarPapelDompdf($pdf, $modelo);
        $pdf->render();
        self::assertSame(1, $pdf->getCanvas()->get_page_count());
    }

    public function testHistoricoNaoPresumeConclusao(): void
    {
        foreach (['historico_espirito_santo', 'historico_sao_paulo'] as $chave) {
            $layout = LayoutsHistoricoEscolar::paraChave($chave);
            $html = json_encode($layout['estrutura'], JSON_UNESCAPED_UNICODE);
            self::assertStringNotContainsStringIgnoringCase('concluiu', $html);
            self::assertStringContainsString('{{situacao_matricula}}', $html);
            self::assertSame($layout['estrutura'], LayoutsHistoricoEscolar::revisarTextos($layout['estrutura'], $layout['codigo']));
        }
    }

    public function testFrequenciaAusenteEDadoZeroSaoDistintos(): void
    {
        foreach ([[null, '—'], [0, '0,0%'], [87.5, '87,5%']] as [$percentual, $esperado]) {
            $vars = $this->servico()->varsFromDeclaracao(['dados' => ['frequencia' => [
                'percentual' => $percentual, 'sem_registros' => $percentual === null,
            ]]]);
            self::assertSame($esperado, $vars['frequencia_percentual']);
            self::assertStringNotContainsString('Exemplo', $vars['secretario_nome']);
        }
    }
}
