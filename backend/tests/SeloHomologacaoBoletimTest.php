<?php

namespace Tests;

use App\Core\Database;
use App\Modulos\VidaEscolar\Models\VidaEscolar;
use App\Modulos\VidaEscolar\Services\VidaEscolarService;
use PHPUnit\Framework\TestCase;

/**
 * Item 0, ajuste 1: o selo "Boletim homologado." vem do estado do fechamento do aluno
 * (resultado do ano homologado), nunca da ficha travada ou do boletim gerado.
 */
class SeloHomologacaoBoletimTest extends TestCase
{
    /** O caso do retorno: ficha travada na vida escolar, fechamento do ano aberto (turma 143). */
    public function testFichaTravadaComFechamentoAbertoNaoMostraHomologado(): void
    {
        $quadro = $this->quadro(['status' => 'homologada'], false);
        $this->assertFalse($quadro['resultado_homologado']);
        $this->assertSame('Resultado parcial: ainda não homologado.', VidaEscolarService::seloResultadoDoAno($quadro, true));
        $this->assertStringNotContainsString('Boletim homologado', (string) VidaEscolarService::seloResultadoDoAno($quadro, false));
    }

    /** Outro cenário: fechamento homologado (turma homologada), com a ficha travada ou não. */
    public function testFechamentoHomologadoMostraOSelo(): void
    {
        $travada = $this->quadro(['status' => 'homologada'], true);
        $this->assertTrue($travada['resultado_homologado']);
        $this->assertSame('Boletim homologado.', VidaEscolarService::seloResultadoDoAno($travada, true));

        $aberta = $this->quadro(['status' => 'em_curso'], true);
        $this->assertSame('Boletim homologado.', VidaEscolarService::seloResultadoDoAno($aberta, true));
    }

    /** Ano aberto e ficha aberta: no admin não há selo; na família, o aviso de parcial. */
    public function testAnoAbertoSemTrava(): void
    {
        $quadro = $this->quadro(['status' => 'em_curso'], false);
        $this->assertNull(VidaEscolarService::seloResultadoDoAno($quadro, false));
        $this->assertSame('Resultado parcial: ainda não homologado.', VidaEscolarService::seloResultadoDoAno($quadro, true));
    }

    /**
     * O quadro da tela: a ficha e o estado do fechamento do ano do aluno.
     *
     * @param array<string,mixed> $ficha
     * @return array<string,mixed>
     */
    private function quadro(array $ficha, bool $fechamentoHomologado): array
    {
        $ficha += ['id' => 9, 'aluno_id' => 6723, 'turma_id' => 143, 'ano_letivo' => 2020];
        $model = $this->createMock(VidaEscolar::class);

        $db = $this->createMock(Database::class);
        $db->method('fetch')->willReturnCallback(static function (string $sql, array $params = []) use ($fechamentoHomologado) {
            if (str_starts_with($sql, 'SHOW TABLES')) {
                return ['t' => 'resultado_academico'];
            }
            if (str_contains($sql, 'FROM resultado_academico')) {
                return $fechamentoHomologado && (int) ($params['aid'] ?? 0) === 6723 && (int) ($params['tid'] ?? 0) === 143
                    && (int) ($params['ano'] ?? 0) === 2020 ? ['id' => 1] : false;
            }
            return false;
        });
        $db->method('fetchAll')->willReturn([]);

        $ref = new \ReflectionClass(VidaEscolarService::class);
        $svc = $ref->newInstanceWithoutConstructor();
        $ref->getProperty('model')->setValue($svc, $model);
        $ref->getProperty('db')->setValue($svc, $db);

        // Os dois pedaços que VidaEscolarService::quadro() junta para a tela.
        return ['ficha' => $ficha, 'resultado_homologado' => $svc->resultadoDoAnoHomologado($ficha)];
    }
}
