<?php

namespace Tests;

use App\Modulos\Boletins\Services\BoletimAssistenteWizard;
use App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService;
use App\Modulos\ModelosDocumentos\Services\QuadroBoletimSantaMariaService;
use PHPUnit\Framework\TestCase;

/**
 * Item 2, volta 6, ajuste 6: os seis acertos rápidos do parecer da volta 5.
 */
class Volta6AjustesRapidosTest extends TestCase
{
    private const BACKEND = __DIR__ . '/..';

    protected function tearDown(): void
    {
        QuadroBoletimSantaMariaService::$ativo = null;
    }

    /** 6.1 Boletim sem colunas: a prévia avisa e não inventa colunas calculadas (média final, MA, MF). */
    public function testPreviaSemColunasNaoInventaColunas(): void
    {
        $ref = new \ReflectionClass(BoletimAssistenteWizard::class);
        $wizard = $ref->newInstanceWithoutConstructor();
        $m = $ref->getMethod('montarPreviewFicticioBoletim');
        $m->setAccessible(true);
        foreach ([['fontes_bimestres' => [1 => 3, 2 => 4]], []] as $estado) {
            $previa = $m->invoke($wizard, ['componentes' => []], $estado);
            $this->assertSame([], $previa['colunas'], 'nenhuma coluna inventada');
            $this->assertSame([], $previa['tabelas']);
            $this->assertStringContainsString('ainda não tem colunas', $previa['aviso']);
        }
        $this->assertFalse($ref->hasMethod('componentesSinteticosPreviewBoletim'));
    }

    /** 6.2 Visão de impressão: o passo "Agrupar" (id publico) aparece; o filtro procurava "agrupar". */
    public function testPassoAgruparApareceNaVisaoDeImpressao(): void
    {
        $js = (string) file_get_contents(self::BACKEND . '/app/Modulos/boletins/Views/admin/boletim/_assistente_wizard.php');
        $this->assertStringContainsString("{ id: 'publico', label: '4. Agrupar'", $js);
        $this->assertStringContainsString("return ['identidade', 'pecas', 'publico', 'formula', 'revisar'].indexOf(p.id) >= 0;", $js);
        $this->assertStringNotContainsString("'agrupar'", $js, 'nenhum passo tem o id agrupar');
    }

    /** 6.3 Variável com nome errado: o editor avisa ao salvar (antes saía vazia sem aviso). */
    public function testVariavelDesconhecidaEhAvisadaAoSalvar(): void
    {
        $estrutura = ['body' => ['sections' => [['type' => 'texto', 'html' => '{{aluno_nome}} {{ aluno_nme }} {{cv_rg}} {{boletim_celula_t1_x}} {{nota_matematica_1}} {{escola_nome}} {{Turma_Nomee}}']]]];
        $this->assertSame(['aluno_nme', 'turma_nomee'], ModeloDocumentoService::variaveisDesconhecidas($estrutura));
        $this->assertSame([], ModeloDocumentoService::variaveisDesconhecidas(['body' => ['html' => '{{aluno_nome}} @aluno']]));

        $ctl = (string) file_get_contents(self::BACKEND . '/app/Modulos/modelos-documentos/Controllers/ModeloDocumentoAdminController.php');
        $this->assertStringContainsString("'variaveis_desconhecidas' => ", $ctl);
        $js = (string) file_get_contents(self::BACKEND . '/public/static/js/editor-documento.js');
        $this->assertStringContainsString('j.variaveis_desconhecidas', $js);
    }

    /** 6.4 A prévia do documento só lê: não cria o Evento de Notas (regra de impressão) do layout. */
    public function testPreviaNaoCriaEventoDeNotas(): void
    {
        $src = (string) file_get_contents(self::BACKEND . '/app/Modulos/modelos-documentos/Services/DemonstracaoDocumentoService.php');
        $ini = strpos($src, 'function htmlQuadroDoLayoutBoletim(');
        $fim = strpos($src, "\n    /**", $ini);
        $this->assertNotFalse($ini);
        $trecho = substr($src, $ini, $fim - $ini);
        $this->assertStringNotContainsString('garantirRegraDoLayout', $trecho);
        $this->assertStringContainsString('data-boletim-sem-visao', $trecho);
    }

    /** 6.5 Santa Maria: chave da escola, desligada por padrão; o código do modelo sozinho não liga. */
    public function testQuadroSantaMariaEhChaveDaEscola(): void
    {
        QuadroBoletimSantaMariaService::$ativo = false;
        $this->assertFalse(QuadroBoletimSantaMariaService::usarNoModelo(QuadroBoletimSantaMariaService::CODIGO_MODELO));
        $this->assertFalse(QuadroBoletimSantaMariaService::usarNoModelo('boletim_santa_maria_2025'));
        QuadroBoletimSantaMariaService::$ativo = true;
        $this->assertTrue(QuadroBoletimSantaMariaService::usarNoModelo(QuadroBoletimSantaMariaService::CODIGO_MODELO));
        $this->assertFalse(QuadroBoletimSantaMariaService::usarNoModelo('vida_escolar_boletim'), 'chave ligada, modelo de outro formato');

        foreach ([
            'app/Modulos/modelos-documentos/Services/DocumentoOficialService.php',
            'app/Modulos/vida-escolar/Services/VidaEscolarPdfService.php',
            'app/Painel/Admin/Controllers/ReportAdminController.php',
        ] as $arq) {
            $src = (string) file_get_contents(self::BACKEND . '/' . $arq);
            $this->assertStringNotContainsString('codigoEhSantaMaria(', $src, $arq);
            $this->assertStringContainsString('usarNoModelo(', $src, $arq);
        }
        $ctl = (string) file_get_contents(self::BACKEND . '/app/Modulos/boletins/Controllers/BoletimConfigController.php');
        $this->assertStringContainsString("=== 'santa-maria'\n            && \\App\\Modulos\\ModelosDocumentos\\Services\\QuadroBoletimSantaMariaService::ativo()", $ctl);
    }

    /** 6.6 Sobras: dbg_redacao, o protótipo assistente2 e o menu "Demonstrativo de notas". */
    public function testSobrasRemovidas(): void
    {
        $ctl = (string) file_get_contents(self::BACKEND . '/app/Modulos/boletins/Controllers/BoletimConfigController.php');
        $this->assertStringNotContainsString('dbg_redacao', $ctl);
        $this->assertStringNotContainsString('function assistente2', $ctl);
        $rotas = (string) file_get_contents(self::BACKEND . '/app/Modulos/boletins/routes.php');
        $this->assertStringNotContainsString('assistente2', $rotas);
        $this->assertFileDoesNotExist(self::BACKEND . '/app/Modulos/boletins/Views/admin/boletim/assistente2.php');
        foreach (['principal', 'secretaria'] as $menu) {
            $src = (string) file_get_contents(self::BACKEND . '/app/Views/layouts/components/admin_sidebar_menu_' . $menu . '.php');
            $this->assertStringNotContainsString('>Demonstrativo de notas<', $src, $menu);
            $this->assertStringContainsString('/admin/eventos-avaliativos/boletim', $src, $menu . ': o Boletim continua');
        }
    }
}
