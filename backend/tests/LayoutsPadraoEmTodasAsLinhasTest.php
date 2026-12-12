<?php

namespace Tests;

use App\Models\Education\ResultadoAcademico;
use App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService;
use PHPUnit\Framework\TestCase;

/**
 * Item 2, volta 6, defeito 9: em Z-Configuração → Layouts, toda linha sem escolha válida mostra
 * "Padrão: …" (o que vale de fato), nunca um código "(atual)" que a escola não tem.
 * Regra do bcd1ef78 (que só valia para o Boletim) aplicada a todas as linhas.
 *
 * Cenário (a): os modelos reais da Escola Educa (007): só os vida_escolar_*, a Ata completa, a
 * declaração, a autorização e os dois boletins da POC. Nenhum resultado_ficha_individual,
 * resultado_ata_finais, resultado_historico nem resultado_relatorio_padrao.
 * Cenário (b): uma escola que montou os modelos resultado_* (eles aparecem selecionados).
 */
class LayoutsPadraoEmTodasAsLinhasTest extends TestCase
{
    /** @return list<array<string,mixed>> */
    private function modelos007(): array
    {
        return [
            ['codigo' => 'vida_escolar_boletim', 'nome' => 'Boletim (Vida Escolar)', 'estrutura_json' => ''],
            ['codigo' => 'vida_escolar_historico', 'nome' => 'Histórico escolar oficial', 'estrutura_json' => ''],
            ['codigo' => 'vida_escolar_pacote', 'nome' => 'Pacote de transferência', 'estrutura_json' => ''],
            ['codigo' => 'resultado_ata_completa', 'nome' => 'Ata completa da turma', 'estrutura_json' => ''],
            ['codigo' => 'modelo_20261111100742', 'nome' => 'DECLARAÇÃO DE MATRÍCULA', 'estrutura_json' => ''],
            ['codigo' => 'modelo_20261111102617', 'nome' => 'BOLETIM EXEMPLO', 'estrutura_json' => json_encode(['emissao' => ['tipo' => 'boletim', 'curso_id' => 0, 'serie_id' => 0]])],
            ['codigo' => 'modelo_20261111131546', 'nome' => 'BOLETIM ESCOLAR', 'estrutura_json' => json_encode(['body' => ['sections' => [['type' => 'boletim']]]])],
        ];
    }

    /** @return list<array{valor:string,rotulo:string,selecionado:bool}> */
    private static function opcoes(string $tipo, string $atual, array $modelos): array
    {
        return ModeloDocumentoService::opcoesDaLinhaDeLayouts($tipo, $atual, $modelos);
    }

    private static function selecionada(array $opcoes): array
    {
        $sel = array_values(array_filter($opcoes, static fn ($o) => $o['selecionado']));
        self::assertCount(1, $sel, 'uma opção selecionada só');

        return $sel[0];
    }

    /** (a) 007, nada gravado: cada linha mostra "Padrão" e nenhuma tem "(atual)". */
    public function testSemEscolhaTodaLinhaMostraPadrao(): void
    {
        $m = $this->modelos007();
        foreach (ResultadoAcademico::DOCUMENTO_TIPOS as $tipo => $rotulo) {
            // O que a tela recebia: a escolha mesclada com o padrão antigo (listarLayoutsEscola).
            $atual = (string) (ResultadoAcademico::LAYOUT_PADRAO[$tipo] ?? '');
            $opcoes = self::opcoes((string) $tipo, $atual, $m);
            foreach ($opcoes as $o) {
                self::assertStringNotContainsString('(atual)', $o['rotulo'], $rotulo);
            }
            $sel = self::selecionada($opcoes);
            if ($tipo === 'ata_completa') {
                // A 007 tem o modelo da Ata completa: ele aparece escolhido.
                self::assertSame('resultado_ata_completa', $sel['valor']);
                continue;
            }
            self::assertSame('', $sel['valor'], $rotulo);
            self::assertStringStartsWith('Padrão: ', $sel['rotulo'], $rotulo);
        }
    }

    /** Uma escolha gravada aparece selecionada; uma escolha apagada volta a "Padrão". */
    public function testEscolhaGravadaEEscolhaApagada(): void
    {
        $m = $this->modelos007();
        self::assertSame('vida_escolar_historico', self::selecionada(self::opcoes('historico', 'vida_escolar_historico', $m))['valor']);
        self::assertSame('', self::selecionada(self::opcoes('historico', 'modelo_apagado', $m))['valor']);
        // "Padrão" fica na lista para a escola poder voltar a ele.
        self::assertSame('', self::opcoes('historico', 'vida_escolar_historico', $m)[0]['valor']);
    }

    /** (b) Escola que montou os modelos resultado_*: eles aparecem selecionados, sem "(atual)". */
    public function testEscolaComModelosProprios(): void
    {
        $m = array_merge($this->modelos007(), [
            ['codigo' => 'resultado_ficha_individual', 'nome' => 'Ficha Individual', 'estrutura_json' => ''],
            ['codigo' => 'resultado_relatorio_padrao', 'nome' => 'Relatório', 'estrutura_json' => ''],
        ]);
        self::assertSame('resultado_ficha_individual', self::selecionada(self::opcoes('ficha_individual', 'resultado_ficha_individual', $m))['valor']);
        self::assertSame('resultado_relatorio_padrao', self::selecionada(self::opcoes('relatorio_fechamento', 'resultado_relatorio_padrao', $m))['valor']);
    }

    /** Uma função só escolhe o modelo de qualquer documento, como a do boletim. */
    public function testUmaFuncaoParaTodosOsDocumentos(): void
    {
        self::assertSame('etapa', ModeloDocumentoService::escolherCodigoDoDocumento('etapa', 'layouts', true));
        self::assertSame('layouts', ModeloDocumentoService::escolherCodigoDoDocumento(null, 'layouts', true));
        self::assertNull(ModeloDocumentoService::escolherCodigoDoDocumento(null, 'apagado', false));
        $raiz = dirname(__DIR__) . '/app/';
        // A emissão dos Resultados finais, o Histórico da Vida escolar e o relatório da coordenação
        // escolhem pela mesma função (nada de getLayoutCodigo direto).
        self::assertStringContainsString('codigoDoDocumento(', (string) file_get_contents($raiz . 'Modulos/modelos-documentos/Services/DocumentoOficialService.php'));
        $pdf = (string) file_get_contents($raiz . 'Modulos/vida-escolar/Services/VidaEscolarPdfService.php');
        self::assertStringNotContainsString("getLayoutCodigo('historico')", $pdf);
        self::assertStringNotContainsString("getLayoutCodigo('boletim')", $pdf);
        self::assertStringNotContainsString("getLayoutCodigo('boletim')", (string) file_get_contents($raiz . 'Painel/Admin/Controllers/ReportAdminController.php'));
    }

    /** Gravar: "Padrão" (vazio) apaga a escolha; um modelo de outro tipo não é gravado. */
    public function testGravacaoDaLinha(): void
    {
        $m = $this->modelos007();
        self::assertSame('', ModeloDocumentoService::codigoParaGravarEmLayouts('historico', '', $m), 'Padrão apaga a escolha');
        self::assertSame('vida_escolar_historico', ModeloDocumentoService::codigoParaGravarEmLayouts('historico', 'vida_escolar_historico', $m));
        self::assertNull(ModeloDocumentoService::codigoParaGravarEmLayouts('historico', 'modelo_20261111100742', $m), 'a declaração não é histórico');
    }
}
