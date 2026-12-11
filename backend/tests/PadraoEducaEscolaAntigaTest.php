<?php

namespace Tests;

use App\Core\AdminPermissionMatrix;
use App\Core\PadraoEduca;
use App\Modulos\Boletins\Services\StatusPeriodoBoletim;
use App\Modulos\Fechamento\Services\CalculoResultadoService;
use App\Modulos\Fechamento\Services\PrazoLancamentoService;
use App\Modulos\Fechamento\Services\RiscoAcademicoService;
use App\Modulos\VidaEscolar\Models\SchoolAbsence;
use PHPUnit\Framework\TestCase;

/**
 * Escopo do Item 2 (Matheus, 11/12/2026): as escolas que já usavam a Educa (006, 008, 009 e as
 * outras) não mudam. Sem a chave "padrao_educa", cada mudança das decisões 23 a 29 dá o resultado de
 * antes; com a chave (Escola Educa e escolas novas), dá o resultado novo. Os dois lados no mesmo teste.
 */
class PadraoEducaEscolaAntigaTest extends TestCase
{
    protected function tearDown(): void
    {
        PadraoEduca::definir(null);
        parent::tearDown();
    }

    public function testSemAChaveNaEscolaOPadraoFicaDesligado(): void
    {
        PadraoEduca::definir(null);
        // Banco de teste sem a linha em config_layout: é a escola antiga.
        self::assertFalse(PadraoEduca::ativo());
    }

    /** Decisão 23: portal, app e ficha (situação da nota no período). */
    public function testSituacaoDaNotaNoPeriodo(): void
    {
        PadraoEduca::definir(false);
        self::assertSame('Aprovado', CalculoResultadoService::situacaoDaNota(7.0, 6.0, 2)['texto']);
        PadraoEduca::definir(true);
        self::assertSame('Atingiu a média no período', CalculoResultadoService::situacaoDaNota(7.0, 6.0, 2)['texto']);
    }

    /** Decisões 24, 25 e 28: as permissões novas só existem com o padrão Educa. */
    public function testPermissoesNovasSoComOPadrao(): void
    {
        PadraoEduca::definir(false);
        $catalogo = AdminPermissionMatrix::moduleCatalog();
        self::assertArrayNotHasKey('alunos_em_risco', $catalogo);
        self::assertArrayNotHasKey('liberar_lancamento', $catalogo);
        self::assertSame(
            ['configuracao_boletim', 'grupos_regras_notas', 'regras_academicas', 'resultados_finais', 'conselho_classe', 'vida_escolar'],
            AdminPermissionMatrix::permissionSections()['fechamento']['items']
        );
        self::assertSame('resultados_finais', RiscoAcademicoService::permissao(), 'o aviso segue Resultados Finais, como era');
        self::assertArrayNotHasKey('alunos_em_risco', AdminPermissionMatrix::defaultPermissionsByProfile('coordenador'));
        self::assertTrue(AdminPermissionMatrix::defaultPermissionsByProfile('secretaria')['resultados_finais']['visualizar'] ?? true);

        PadraoEduca::definir(true);
        self::assertArrayHasKey('alunos_em_risco', AdminPermissionMatrix::moduleCatalog());
        self::assertArrayHasKey('liberar_lancamento', AdminPermissionMatrix::moduleCatalog());
        self::assertSame(RiscoAcademicoService::PERMISSAO, RiscoAcademicoService::permissao());
    }

    /** Decisão 25: o aviso ao professor não existe sem o padrão, mesmo com a chave dele gravada. */
    public function testProfessorNaoVeOAvisoSemOPadrao(): void
    {
        PadraoEduca::definir(false);
        self::assertFalse(RiscoAcademicoService::professorLiberado());
    }

    /** Defeito 4: o texto do aviso fica com 1 casa, como era; com o padrão, as casas da regra. */
    public function testCasasDoAvisoDeRisco(): void
    {
        $aluno = ['medias' => ['Física' => 5.25], 'nota_minima' => 6.0, 'casas' => 2];
        PadraoEduca::definir(false);
        $antigo = RiscoAcademicoService::classificar($aluno, RiscoAcademicoService::limites([]));
        self::assertStringContainsString('Média parcial 5,3 em Física (mínima 6,0)', $antigo['motivos'][0]['texto']);
        PadraoEduca::definir(true);
        $novo = RiscoAcademicoService::classificar($aluno, RiscoAcademicoService::limites([]));
        self::assertStringContainsString('Média parcial 5,25 em Física (mínima 6,00)', $novo['motivos'][0]['texto']);
    }

    /** Decisões 24 e 28: sem a faixa do prazo nas telas de lançamento. */
    public function testSemFaixaDoPrazo(): void
    {
        PadraoEduca::definir(false);
        self::assertNull(PrazoLancamentoService::avisoDoPrazo(2026, 3));
    }

    /** Decisão 24: faltas por evento gravam como antes, sem a trava nova de homologação. */
    public function testFaltasPorEventoSemTravaNova(): void
    {
        $evento = ['ano_letivo' => 2026, 'bimestre' => 3, 'turmas_ids' => [145]];
        $homologado = static fn (): ?string => 'Período homologado.';
        PadraoEduca::definir(false);
        self::assertNull(SchoolAbsence::bloqueioDoLancamento($evento, [10], $homologado));
        PadraoEduca::definir(true);
        $aberto = new PrazoLancamentoService(null, static fn (): array => ['data' => null, 'origem' => 'sem_corte', 'padrao' => '', 'fim' => ''], static fn () => null);
        self::assertSame('Período homologado.', SchoolAbsence::bloqueioDoLancamento($evento, [10], $homologado, $aberto));
    }

    /** Decisão 26: o status do período no boletim fica em coluna, como era. */
    public function testStatusDoPeriodoNoBoletimEmColuna(): void
    {
        PadraoEduca::definir(false);
        self::assertSame('coluna', StatusPeriodoBoletim::modo(2026));
        self::assertSame('coluna', StatusPeriodoBoletim::modo(2027));
    }

    /**
     * A chave não entra em escola antiga por migração: o script fica fora de database/migrations
     * ("Executar todas" do Master não o vê) e a escola nova recebe a chave só no banco criado do zero.
     */
    public function testChaveNaoEntraPorMigracao(): void
    {
        $base = __DIR__ . '/../database';
        foreach (scandir($base . '/migrations') ?: [] as $arquivo) {
            $sql = (string) @file_get_contents($base . '/migrations/' . $arquivo);
            self::assertStringNotContainsString(PadraoEduca::CHAVE, $sql, $arquivo);
        }
        self::assertFileExists($base . '/padrao_educa/2026_12_18_ligar_escola_educa.sql');

        $prov = (string) file_get_contents(__DIR__ . '/../app/Core/MysqlProvisioningService.php');
        self::assertMatchesRegularExpression('/\$bancoNovo = self::aplicarSchemaBaseTenant\(\$tenantPdo\);.*?if \(\$bancoNovo\) \{\s*self::ligarPadraoEduca\(\$tenantPdo\);/s', $prov);
    }
}
