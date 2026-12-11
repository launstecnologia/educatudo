<?php

namespace Tests;

use App\Core\PeriodoLetivo;
use App\Modulos\Fechamento\Services\LembretePrazoService;
use App\Modulos\Fechamento\Services\PrazoLancamentoService;
use App\Modulos\Fechamento\Services\RiscoAcademicoService;
use App\Modulos\VidaEscolar\Models\SchoolAbsence;
use PHPUnit\Framework\TestCase;

/**
 * Data de corte do lançamento (decisões 24, 28 e 29 do Item 2; parecer da volta 2, 11/12/2026).
 * Datas reais do ano letivo da produção (2026 trimestral; 2027 bimestral), deploy em 11/12/2026.
 */
class DataDeCorteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Escopo do Item 2: o comportamento testado aqui é o do padrão Educa.
        \App\Core\PadraoEduca::definir(true);
    }

    protected function tearDown(): void
    {
        \App\Core\PadraoEduca::definir(null);
        parent::tearDown();
    }

    private const DEPLOY = '2026-12-11';

    /** Decisão 28: o período em curso no deploy (3º tri de 2026, fim 18/12) ganha o corte em 25/12. */
    public function testPeriodoEmCursoNoDeployGanhaOCorte(): void
    {
        $p = PeriodoLetivo::prazoPelasDatas(null, '2026-12-18', self::DEPLOY);
        self::assertSame('2026-12-25', $p['data']);
        self::assertSame('padrao', $p['origem']);
    }

    /** Decisão 28: o período cujo fim + 7 caiu antes do deploy fica "sem corte" e aceita lançamento. */
    public function testPeriodoAnteriorAoDeployFicaSemCorteEAceitaLancamento(): void
    {
        $p = PeriodoLetivo::prazoPelasDatas(null, '2026-08-28', self::DEPLOY);
        self::assertNull($p['data']);
        self::assertSame('sem_corte', $p['origem']);
        self::assertSame('2026-09-04', $p['padrao'], 'o corte que teria, para mostrar na tela');
        self::assertTrue(PrazoLancamentoService::aberto($p, null, '2026-12-11'));
        self::assertTrue(PrazoLancamentoService::aberto($p, null, '2027-06-30'));

        $svc = new PrazoLancamentoService(null, static fn (): array => $p, static fn () => null);
        $svc->assertDentroDoPrazo(145, 10, 2026, 2, null, '2027-01-10');
        self::addToAssertionCount(1);
    }

    /** O prazo gravado pela escola vale sobre o padrão, mesmo nos períodos anteriores ao deploy. */
    public function testPrazoDaEscolaValeSobreOPadrao(): void
    {
        self::assertSame(['data' => '2026-09-30', 'origem' => 'escola', 'padrao' => '2026-09-04', 'fim' => '2026-08-28'], PeriodoLetivo::prazoPelasDatas('2026-09-30', '2026-08-28', self::DEPLOY));
        self::assertSame('sem_corte', PeriodoLetivo::prazoPelasDatas(null, '2026-12-18', '')['origem'], 'sem a migração, nada tem corte');
    }

    /**
     * Depois do corte o lançamento é recusado (o dia do corte ainda aceita); a exceção da turma e
     * matéria libera até a data dela. O "Desbloquear edição" (sessão) não fura o corte.
     */
    public function testDepoisDoCorteSoComExcecao(): void
    {
        $prazo = ['data' => '2026-12-25', 'origem' => 'padrao', 'padrao' => '2026-12-25', 'fim' => '2026-12-18'];
        $_SESSION['lancamento_notas_desbloqueado'] = [77 => time() + 1800];
        $semExcecao = new PrazoLancamentoService(null, static fn (): array => $prazo, static fn () => null);
        $semExcecao->assertDentroDoPrazo(145, 10, 2026, 3, null, '2026-12-25');
        try {
            $semExcecao->assertDentroDoPrazo(145, 10, 2026, 3, null, '2026-12-26');
            self::fail('lançamento depois do corte deveria ser recusado');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('25/12/2026', $e->getMessage());
            self::assertStringContainsString('exceção', $e->getMessage());
        }

        $excecoes = [];
        $comExcecao = new PrazoLancamentoService(null, static fn (): array => $prazo, static function (int $t, int $m) use (&$excecoes): ?array {
            $excecoes[] = [$t, $m];
            return $t === 145 && $m === 10 ? ['ate' => '2027-01-05', 'motivo' => 'professor afastado'] : null;
        });
        self::assertTrue($comExcecao->situacao(145, 10, 2026, 3, '2027-01-05')['aberto']);
        self::assertFalse($comExcecao->situacao(145, 11, 2026, 3, '2027-01-05')['aberto'], 'a exceção é da matéria');
        self::assertFalse(PrazoLancamentoService::aberto($prazo, '2027-01-05', '2027-01-06'), 'a exceção vence');
        unset($_SESSION['lancamento_notas_desbloqueado']);
    }

    /** A exceção exige motivo e data de hoje em diante. */
    public function testExcecaoPedeMotivo(): void
    {
        $base = ['turma_id' => 145, 'materia_id' => 10, 'ano_letivo' => 2026, 'periodo_numero' => 3, 'ate' => '2027-01-05'];
        self::assertSame('O motivo é obrigatório.', PrazoLancamentoService::validarExcecao($base + ['motivo' => '  '], self::DEPLOY));
        self::assertSame('A exceção precisa valer de hoje em diante.', PrazoLancamentoService::validarExcecao(['ate' => '2026-12-01'] + $base + ['motivo' => 'x'], self::DEPLOY));
        self::assertNull(PrazoLancamentoService::validarExcecao($base + ['motivo' => 'professor afastado'], self::DEPLOY));
    }

    /** Cenário (b): bimestral (2027), o 1º bimestre termina em 16/04 e o corte é 23/04. */
    public function testBimestralCorteSeteDiasDepoisDoFim(): void
    {
        $p = PeriodoLetivo::prazoPelasDatas(null, '2027-04-16', self::DEPLOY);
        self::assertSame('2027-04-23', $p['data']);
        self::assertTrue(PrazoLancamentoService::aberto($p, null, '2027-04-23'));
        self::assertFalse(PrazoLancamentoService::aberto($p, null, '2027-04-24'));
    }

    /** Faltas por evento ganham a homologação e o corte (antes gravavam sem trava). */
    public function testFaltasPorEventoRespeitamHomologacaoECorte(): void
    {
        $evento = ['ano_letivo' => 2026, 'bimestre' => 3, 'turmas_ids' => [145]];
        $aberto = new PrazoLancamentoService(null, static fn (): array => ['data' => null, 'origem' => 'sem_corte', 'padrao' => '', 'fim' => ''], static fn () => null);
        self::assertSame('Período homologado.', SchoolAbsence::bloqueioDoLancamento($evento, [10], static fn (): ?string => 'Período homologado.', $aberto));
        self::assertNull(SchoolAbsence::bloqueioDoLancamento($evento, [10], static fn (): ?string => null, $aberto));

        $vencido = new PrazoLancamentoService(null, static fn (): array => ['data' => '2020-01-01', 'origem' => 'escola', 'padrao' => '', 'fim' => ''], static fn () => null);
        self::assertStringContainsString('prazo de lançamento', (string) SchoolAbsence::bloqueioDoLancamento($evento, [10], static fn (): ?string => null, $vencido));
    }

    /**
     * Decisão 29 com o corte: no aviso de risco o período conta como encerrado pelo corte (não
     * pelo fim) ou pela homologação, o que vier primeiro.
     */
    public function testAvisoEncerraPeloCorteOuPelaHomologacao(): void
    {
        $limites = [1 => '2026-05-15', 2 => '2026-08-28', 3 => '2026-12-25'];
        self::assertSame([1, 2], RiscoAcademicoService::encerradosPeloCorte($limites, [], '2026-12-20'), 'fim 18/12, corte 25/12: ainda aberto');
        self::assertSame([1, 2, 3], RiscoAcademicoService::encerradosPeloCorte($limites, [], '2026-12-25'));
        self::assertSame([1, 2, 3], RiscoAcademicoService::encerradosPeloCorte($limites, [3], '2026-12-20'), 'homologado antes do corte');
    }

    /** Lembrete 2 dias antes do corte, só para quem tem pendência; a lista diz o que falta. */
    public function testLembreteDoisDiasAntesSoComPendencia(): void
    {
        $prazos = [1 => ['data' => '2026-05-22'], 2 => ['data' => null], 3 => ['data' => '2026-12-25']];
        self::assertSame([3], LembretePrazoService::periodosParaLembrar($prazos, '2026-12-23'));
        self::assertSame([], LembretePrazoService::periodosParaLembrar($prazos, '2026-12-24'));
        self::assertSame([], LembretePrazoService::periodosParaLembrar($prazos, '2026-09-02'), 'período sem corte não tem lembrete');
    }

    /** Ajuste 2: na exceção, só as matérias da matriz da turma escolhida, sem repetidas. */
    public function testMateriasDaExcecaoSaoDaTurmaSemRepetir(): void
    {
        $matriz = [
            121 => [
                ['materia_id' => 20, 'componente_nome' => 'Biologia'],
                ['materia_id' => 10, 'componente_nome' => 'Arte'],
                ['materia_id' => 10, 'componente_nome' => 'Arte'],
            ],
            145 => [['materia_id' => 31, 'componente_nome' => 'Física']],
        ];
        $porTurma = PrazoLancamentoService::materiasPorTurma(
            [['id' => 121], ['id' => 145], ['id' => 999]],
            static fn (int $t): array => $matriz[$t] ?? []
        );
        self::assertSame([['id' => 10, 'nome' => 'Arte'], ['id' => 20, 'nome' => 'Biologia']], $porTurma[121]);
        self::assertSame([['id' => 31, 'nome' => 'Física']], $porTurma[145]);
        self::assertSame([], $porTurma[999]);
        self::assertTrue(PrazoLancamentoService::materiaDaTurma($porTurma, 121, 20));
        self::assertFalse(PrazoLancamentoService::materiaDaTurma($porTurma, 121, 31), 'Física é de outra turma');
    }
}
