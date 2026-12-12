<?php

namespace Tests;

use App\Modulos\ModelosDocumentos\Services\DocumentoOficialService;
use App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService;
use PHPUnit\Framework\TestCase;

/**
 * Item 2, volta 6, decisão 31: um modelo de boletim, o "Boletim (Vida Escolar)". Sem modelo marcado
 * e sem escolha em Layouts, o "Próximo passo", o PDF da Vida escolar e o PDF dos Resultados finais
 * chegam todos a ele (antes os Resultados finais caíam em "resultado_boletim_padrao", que a escola
 * não tem).
 *
 * Cenário (a): a 007 depois da limpeza (BOLETIM EXEMPLO e BOLETIM ESCOLAR desativados).
 * Cenário (b): uma escola com um modelo de boletim marcado para a série: ele vale nos três.
 */
class BoletimVidaEscolarPadraoTest extends TestCase
{
    /**
     * @param array<string,array<string,mixed>> $ativos código → modelo ativo
     */
    private function servico(array $ativos, ?string $daEtapa, string $emLayouts = ''): ModeloDocumentoService
    {
        return new class ($ativos, $daEtapa, $emLayouts) extends ModeloDocumentoService {
            public function __construct(private array $ativos, private ?string $daEtapa, private string $emLayouts)
            {
            }

            public function codigoParaEmissao(string $tipo, int $cursoId, int $serieId): ?string
            {
                return $tipo === 'boletim' ? $this->daEtapa : null;
            }

            protected function escolhaGravadaEmLayouts(string $tipo): string
            {
                return $tipo === 'boletim' ? $this->emLayouts : '';
            }

            public function findByCodigo(string $codigo): ?array
            {
                return $this->ativos[$codigo] ?? null;
            }
        };
    }

    private static function codigoDosResultadosFinais(ModeloDocumentoService $svc, array $turma): string
    {
        $doc = (new \ReflectionClass(DocumentoOficialService::class))->newInstanceWithoutConstructor();
        $prop = new \ReflectionProperty(DocumentoOficialService::class, 'modelosDocumento');
        $prop->setAccessible(true);
        $prop->setValue($doc, $svc);
        $m = new \ReflectionMethod(DocumentoOficialService::class, 'codigoDoModelo');
        $m->setAccessible(true);

        return (string) $m->invoke($doc, 'boletim', $turma);
    }

    /** (a) 007 sem os modelos da POC: os três caminhos chegam ao "Boletim (Vida Escolar)". */
    public function testSemEscolhaOsTresCaminhosChegamAoBoletimVidaEscolar(): void
    {
        $svc = $this->servico(['vida_escolar_boletim' => ['id' => 7, 'codigo' => 'vida_escolar_boletim', 'ativo' => 1]], null);
        self::assertSame('vida_escolar_boletim', $svc->codigoDoBoletimQueVale(0, 2), 'PDF da Vida escolar');
        self::assertSame('vida_escolar_boletim', self::codigoDosResultadosFinais($svc, ['curso_novo_id' => 0, 'serie_id' => 2]), 'PDF dos Resultados finais');
        self::assertStringEndsWith('/admin/modelos-documentos/7/editor', $svc->urlEditorDoModeloDoBoletim(), 'Próximo passo');
    }

    /** Uma escolha antiga em Layouts que aponta para um modelo desativado não vale. */
    public function testEscolhaDeModeloDesativadoVoltaAoPadrao(): void
    {
        $svc = $this->servico(['vida_escolar_boletim' => ['id' => 7, 'codigo' => 'vida_escolar_boletim', 'ativo' => 1]], null, 'modelo_20261111131546');
        self::assertSame('vida_escolar_boletim', self::codigoDosResultadosFinais($svc, ['serie_id' => 1]));
    }

    /** (b) Um modelo marcado para a série vale nos três caminhos. */
    public function testModeloMarcadoParaASerieValeNosTres(): void
    {
        $marcado = ['id' => 60, 'codigo' => 'boletim_serie', 'ativo' => 1, 'estrutura_json' => json_encode(['emissao' => ['tipo' => 'boletim', 'curso_id' => 0, 'serie_id' => 2]])];
        $svc = $this->servico(['vida_escolar_boletim' => ['id' => 7, 'codigo' => 'vida_escolar_boletim', 'ativo' => 1], 'boletim_serie' => $marcado], 'boletim_serie');
        self::assertSame('boletim_serie', $svc->codigoDoBoletimQueVale(0, 2));
        self::assertSame('boletim_serie', self::codigoDosResultadosFinais($svc, ['serie_id' => 2]));
        self::assertStringEndsWith('/admin/modelos-documentos/60/editor', $svc->urlEditorDoModeloDoBoletim());
    }
}
