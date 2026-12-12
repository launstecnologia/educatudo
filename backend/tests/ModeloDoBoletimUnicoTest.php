<?php

namespace Tests;

use App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService;
use PHPUnit\Framework\TestCase;

/**
 * Item 2, volta 5, decisão 30 (itens 4 e 5):
 * - em Z-Configuração → Layouts, cada documento oferece só os modelos do próprio tipo (hoje todos
 *   oferecem a lista inteira, e "Ata completa da turma" aparece primeiro em todos);
 * - um modelo de boletim só: o PDF da Vida escolar (o que a família recebe) e o PDF dos Resultados
 *   finais escolhem o modelo pela mesma função: o marcado para o curso/série, depois o escolhido em
 *   Layouts → Boletim, e só sem nenhum dos dois o padrão de cada caminho.
 *
 * Cenário (a): os modelos da Escola Educa (007): "Boletim (Vida Escolar)", "BOLETIM EXEMPLO" (com
 * emissão de boletim) e "BOLETIM ESCOLAR", mais as atas e a ficha.
 * Cenário (b): escola sem modelo por etapa, com a escolha feita só em Layouts.
 */
class ModeloDoBoletimUnicoTest extends TestCase
{
    /** @return list<array<string,mixed>> */
    private function modelos007(): array
    {
        return [
            ['codigo' => 'resultado_ata_completa', 'nome' => 'Ata completa da turma', 'estrutura_json' => ''],
            ['codigo' => 'resultado_ata_finais', 'nome' => 'Ata de Resultados Finais', 'estrutura_json' => ''],
            ['codigo' => 'resultado_ficha_individual', 'nome' => 'Ficha Individual', 'estrutura_json' => ''],
            ['codigo' => 'resultado_historico', 'nome' => 'Histórico Escolar', 'estrutura_json' => ''],
            ['codigo' => 'resultado_relatorio_padrao', 'nome' => 'Relatório', 'estrutura_json' => ''],
            ['codigo' => 'vida_escolar_boletim', 'nome' => 'Boletim (Vida Escolar)', 'estrutura_json' => ''],
            ['codigo' => 'modelo_20261111102617', 'nome' => 'BOLETIM EXEMPLO', 'estrutura_json' => json_encode(['emissao' => ['tipo' => 'boletim', 'curso_id' => 0, 'serie_id' => 0]])],
            ['codigo' => 'modelo_20261111131546', 'nome' => 'BOLETIM ESCOLAR', 'estrutura_json' => json_encode(['body' => ['sections' => [['type' => 'boletim']]]])],
            ['codigo' => 'declaracao_matricula', 'nome' => 'Declaração de matrícula', 'estrutura_json' => ''],
        ];
    }

    private static function nomes(array $lista): array
    {
        return array_column($lista, 'nome');
    }

    public function testCadaDocumentoSoComModelosDoProprioTipo(): void
    {
        $m = $this->modelos007();
        self::assertSame(['Boletim (Vida Escolar)', 'BOLETIM EXEMPLO', 'BOLETIM ESCOLAR'], self::nomes(ModeloDocumentoService::modelosDoTipo($m, 'boletim')));
        self::assertSame(['Ata completa da turma'], self::nomes(ModeloDocumentoService::modelosDoTipo($m, 'ata_completa')));
        self::assertSame(['Ata de Resultados Finais'], self::nomes(ModeloDocumentoService::modelosDoTipo($m, 'ata_resultados')));
        self::assertSame(['Ficha Individual'], self::nomes(ModeloDocumentoService::modelosDoTipo($m, 'ficha_individual')));
        self::assertSame(['Relatório'], self::nomes(ModeloDocumentoService::modelosDoTipo($m, 'relatorio_aprovados')));
        self::assertNotContains('Declaração de matrícula', self::nomes(ModeloDocumentoService::modelosDoTipo($m, 'historico')));
    }

    public function testUmaFuncaoSoEscolheOModeloDoBoletim(): void
    {
        // O modelo marcado para o curso/série vence a escolha de Layouts.
        self::assertSame('modelo_20261111102617', ModeloDocumentoService::escolherCodigoDoBoletim('modelo_20261111102617', 'vida_escolar_boletim', true));
        // Sem modelo por etapa, vale a escolha de Layouts → Boletim.
        self::assertSame('modelo_20261111131546', ModeloDocumentoService::escolherCodigoDoBoletim(null, 'modelo_20261111131546', true));
        // Escolha de Layouts que não existe mais (ou inativa): o padrão do caminho (null).
        self::assertNull(ModeloDocumentoService::escolherCodigoDoBoletim(null, 'modelo_apagado', false));
        self::assertNull(ModeloDocumentoService::escolherCodigoDoBoletim(null, '', false));
    }

    /** Os dois PDFs chamam a mesma função (nada de escolha própria em cada um). */
    public function testOsDoisPdfsUsamAMesmaFuncao(): void
    {
        $raiz = dirname(__DIR__) . '/app/Modulos/';
        // Volta 6: a função passou a valer para todos os documentos (codigoDoDocumento).
        self::assertStringContainsString('codigoDoBoletimQueVale(', (string) file_get_contents($raiz . 'vida-escolar/Services/VidaEscolarPdfService.php'));
        self::assertStringContainsString('codigoDoDocumento(', (string) file_get_contents($raiz . 'modelos-documentos/Services/DocumentoOficialService.php'));
    }

    /** O caminho Boletim → Layout → Boletim: o aviso com link no Boletim e o link de volta no editor. */
    public function testCaminhoBoletimLayoutBoletim(): void
    {
        // Volta 6, decisão 33: o boletim vem da turma do aluno, então o link vai à lista (nunca a um id fixo).
        self::assertStringEndsWith('/admin/eventos-avaliativos/boletim', ModeloDocumentoService::urlDoBoletimDaFonte(['fonte_boletim_id' => 16]));
        self::assertStringEndsWith('/admin/eventos-avaliativos/boletim', ModeloDocumentoService::urlDoBoletimDaFonte([]), 'sem fonte, a lista do Boletim');
        $raiz = dirname(__DIR__) . '/app/';
        $nav = (string) file_get_contents($raiz . 'Views/admin/_partials/boletim_area_nav.php');
        self::assertStringContainsString('Próximo passo', $nav);
        self::assertStringContainsString('urlEditorDoModeloDoBoletim()', $nav);
        $editor = (string) file_get_contents($raiz . 'Modulos/modelos-documentos/Views/admin/editor.php');
        self::assertStringContainsString('O quadro de notas vem de Acadêmico → Boletim', $editor);
        self::assertStringContainsString('urlDoBoletimDaFonte(', $editor);
        self::assertSame('boletim', ModeloDocumentoService::tipoDoModelo(['codigo' => 'vida_escolar_boletim']));
    }

    /**
     * Na conferência na tela: sem escolha gravada, Layouts mostrava "resultado_boletim_padrao (atual)",
     * um código que na 007 não existe. O boletim sem escolha real aparece como "Padrão".
     */
    public function testBoletimSemEscolhaRealApareceComoPadrao(): void
    {
        $doTipo = ModeloDocumentoService::modelosDoTipo($this->modelos007(), 'boletim');
        self::assertSame('', ModeloDocumentoService::boletimEscolhidoNaTela('resultado_boletim_padrao', $doTipo));
        self::assertSame('modelo_20261111131546', ModeloDocumentoService::boletimEscolhidoNaTela('modelo_20261111131546', $doTipo));
        self::assertSame('', ModeloDocumentoService::boletimEscolhidoNaTela('', $doTipo));
    }
}
