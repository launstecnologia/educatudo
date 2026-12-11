<?php

use App\Core\Database;
use App\Modulos\DashboardGestao\Services\DashboardGestaoService;
use PHPUnit\Framework\TestCase;

/**
 * Pré-cálculo do painel de gestão (cron/painel_gestao_precalculo.php): escolhe o último ano letivo
 * encerrado e monta os blocos do ano em todos os períodos, no mesmo recorte que o painel abre.
 */
final class PainelGestaoPrecalculoTest extends TestCase
{
    private Database $db;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('CREATE TABLE ano_letivo (id INTEGER PRIMARY KEY, ano INTEGER, data_inicio TEXT, data_fim TEXT, ativo INTEGER)');
        $pdo->exec("INSERT INTO ano_letivo VALUES
            (10, 2024, '2024-02-01', '2024-12-13', 1),
            (12, 2025, '2025-02-03', '2025-12-12', 1),
            (14, 2026, '2026-02-02', '2026-12-18', 1),
            (15, 2027, '2027-02-01', NULL, 1)");
        $this->db = Database::createFromPdo($pdo);
        Database::setCurrentInstance($this->db);
    }

    protected function tearDown(): void
    {
        Database::setCurrentInstance(null);
    }

    /** (a) Escola Educa em 2026-12-11: o último encerrado é 2025 (2026 ainda vai até 18/12). */
    public function testUltimoAnoEncerrado(): void
    {
        $servico = new DashboardGestaoService($this->db);
        $this->assertSame([['id' => 12, 'ano' => 2025]], $servico->anosEncerrados('2026-12-11'));
        $this->assertSame([['id' => 12, 'ano' => 2025], ['id' => 10, 'ano' => 2024]], $servico->anosEncerrados('2026-12-11', 2));
    }

    /** (b) Em janeiro de 2027 o último encerrado passa a ser 2026; ano sem data de fim nunca entra. */
    public function testViradaDoAnoEAnoSemFim(): void
    {
        $servico = new DashboardGestaoService($this->db);
        $this->assertSame([['id' => 14, 'ano' => 2026]], $servico->anosEncerrados('2027-01-10'));
        $this->assertSame([], $servico->anosEncerrados('2024-06-01'));
    }

    /** Todos os blocos do ano, em cada período (trimestre: 3; bimestre: 4), sem parar quando um falha. */
    public function testPrecalculaCadaBlocoEmCadaPeriodo(): void
    {
        $servico = new DashboardGestaoService($this->db);
        $tri = $servico->precalcularAno(12, 3);
        $this->assertCount(count(DashboardGestaoService::BLOCOS_DO_ANO) * 3, $tri);
        $this->assertArrayHasKey('alunos_em_risco@3', $tri);
        $this->assertCount(count(DashboardGestaoService::BLOCOS_DO_ANO) * 4, $servico->precalcularAno(12, 4));
    }

    public function testScriptDoCronExisteENaoRodaPelaWeb(): void
    {
        $codigo = (string) file_get_contents(__DIR__ . '/../../cron/painel_gestao_precalculo.php');
        $this->assertStringContainsString("PHP_SAPI !== 'cli'", $codigo);
        $this->assertStringContainsString('precalcularAno', $codigo);
    }
}
