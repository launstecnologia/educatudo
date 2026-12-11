<?php

use App\Core\Database;
use App\Infra\Services\CronExecucaoService;
use PHPUnit\Framework\TestCase;

/** PDO SQLite que conta as idas ao banco (prepare/exec). */
final class PdoContadorDeIdas extends PDO
{
    public int $prepares = 0;
    /** @var list<string> */
    public array $execs = [];

    #[\ReturnTypeWillChange]
    public function prepare($query, $options = [])
    {
        $this->prepares++;
        return parent::prepare($query, $options);
    }

    #[\ReturnTypeWillChange]
    public function exec($statement)
    {
        $this->execs[] = (string) $statement;
        return parent::exec($statement);
    }
}

/**
 * Diagnóstico de consultas lentas (2026-12-11):
 * - P1: a limpeza de cron_execucoes rodava a cada minuto (51 ms, 43 mil linhas lidas);
 * - P2: o cron de IA gravava uma linha por escola a cada minuto, mesmo sem job;
 * - P3: tableExists() ia ao information_schema toda vez, sem lembrar a resposta.
 */
final class ConsultasRepetidasCronEEsquemaTest extends TestCase
{
    private function novoPdo(): PdoContadorDeIdas
    {
        $pdo = new PdoContadorDeIdas('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        return $pdo;
    }

    private function prepararCronMaster(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE cron_execucoes (id INTEGER PRIMARY KEY, iniciado_em TEXT)');
        $pdo->exec('CREATE TABLE cron_execucoes_escolas (id INTEGER PRIMARY KEY, cron_execucao_id INTEGER, escola_id INTEGER,
            escola_nome TEXT, status TEXT, jobs_processados INTEGER, mensagem_erro TEXT, iniciado_em TEXT, finalizado_em TEXT)');
        $ref = new ReflectionClass(CronExecucaoService::class);
        $ref->getProperty('masterPdo')->setValue(null, $pdo);
        $ref->getProperty('tabelaDisponivel')->setValue(null, true);
    }

    protected function tearDown(): void
    {
        $ref = new ReflectionClass(CronExecucaoService::class);
        $ref->getProperty('masterPdo')->setValue(null, null);
        $ref->getProperty('tabelaDisponivel')->setValue(null, null);
    }

    // ---------- P3: tableExists ----------

    public function testTabelaExistenteSoEConsultadaUmaVezPorConexao(): void
    {
        $pdo = $this->novoPdo();
        $pdo->exec('CREATE TABLE ai_jobs (id INTEGER PRIMARY KEY)');
        $db = Database::createFromPdo($pdo);

        $this->assertTrue($db->tableExists('ai_jobs'));
        $idasNaPrimeira = $pdo->prepares;
        $this->assertGreaterThan(0, $idasNaPrimeira);

        // O cron de IA perguntava 4 vezes por escola a cada minuto.
        $this->assertTrue($db->tableExists('ai_jobs'));
        $this->assertTrue($db->tableExists('AI_JOBS'));
        $this->assertTrue($db->tableExists('ai_jobs'));
        $this->assertSame($idasNaPrimeira, $pdo->prepares, 'repetir a pergunta não pode ir ao banco de novo');
    }

    public function testTabelaInexistenteNaoFicaGuardadaEPodeSerCriadaDepois(): void
    {
        $pdo = $this->novoPdo();
        $db = Database::createFromPdo($pdo);

        $this->assertFalse($db->tableExists('listas_personalizadas_exercicios'));
        $pdo->exec('CREATE TABLE listas_personalizadas_exercicios (id INTEGER PRIMARY KEY)');
        $this->assertTrue($db->tableExists('listas_personalizadas_exercicios'));
    }

    public function testDropTableFazEsquecerOQueFoiConfirmado(): void
    {
        $pdo = $this->novoPdo();
        $pdo->exec('CREATE TABLE temporaria (id INTEGER PRIMARY KEY)');
        $db = Database::createFromPdo($pdo);

        $this->assertTrue($db->tableExists('temporaria'));
        $db->query('DROP TABLE temporaria');
        $this->assertFalse($db->tableExists('temporaria'));
    }

    public function testCadaConexaoTemSuaPropriaMemoria(): void
    {
        // Escolas diferentes = bancos diferentes: o que vale para uma não vale para a outra.
        $pdoA = $this->novoPdo();
        $pdoA->exec('CREATE TABLE ai_jobs (id INTEGER PRIMARY KEY)');
        $pdoB = $this->novoPdo();

        $this->assertTrue(Database::createFromPdo($pdoA)->tableExists('ai_jobs'));
        $this->assertFalse(Database::createFromPdo($pdoB)->tableExists('ai_jobs'));
    }

    // ---------- P1: limpeza do histórico do cron ----------

    public function testManutencaoSoNoMinutoZero(): void
    {
        $this->assertTrue(CronExecucaoService::ehMinutoDeManutencao(0));
        foreach ([1, 15, 30, 59] as $minuto) {
            $this->assertFalse(CronExecucaoService::ehMinutoDeManutencao($minuto), "minuto {$minuto}");
        }
    }

    public function testFinalizarForaDoMinutoDeManutencaoNaoApagaHistorico(): void
    {
        $pdo = $this->novoPdo();
        $this->prepararCronMaster($pdo);
        $pdo->execs = [];

        CronExecucaoService::finalizar(1, ['escolas_ok' => 7], 37);

        $deletes = array_filter($pdo->execs, static fn ($sql) => stripos($sql, 'DELETE FROM cron_execucoes') !== false);
        $this->assertSame([], array_values($deletes), 'no minuto 37 não deve limpar o histórico');
    }

    public function testFinalizarNoMinutoDeManutencaoApagaEmLotes(): void
    {
        $pdo = $this->novoPdo();
        $this->prepararCronMaster($pdo);
        $pdo->execs = [];

        CronExecucaoService::finalizar(1, ['escolas_ok' => 7], 0);

        $deletes = array_values(array_filter($pdo->execs, static fn ($sql) => stripos($sql, 'DELETE FROM cron_execucoes') !== false));
        $this->assertCount(1, $deletes);
        $this->assertMatchesRegularExpression('/iniciado_em\s*</i', $deletes[0]);
        $this->assertMatchesRegularExpression('/LIMIT\s+\d+/i', $deletes[0]);
    }

    // ---------- P2: detalhe por escola só quando aconteceu algo ----------

    /** @return array<string,array{0:array<string,mixed>,1:bool}> */
    public static function detalhesDeEscola(): array
    {
        return [
            'ok sem job (o caso de todo minuto)' => [['status' => 'ok', 'jobs_processados' => 0], false],
            'ok com job' => [['status' => 'ok', 'jobs_processados' => 3], true],
            'erro sem job' => [['status' => 'erro', 'jobs_processados' => 0, 'mensagem_erro' => 'timeout'], true],
            'pulada' => [['status' => 'pulada', 'jobs_processados' => 0], true],
            'ok com aviso' => [['status' => 'ok', 'jobs_processados' => 0, 'mensagem_erro' => 'aviso'], true],
        ];
    }

    /** @dataProvider detalhesDeEscola */
    public function testDeveRegistrarEscola(array $detalhe, bool $esperado): void
    {
        $this->assertSame($esperado, CronExecucaoService::deveRegistrarEscola($detalhe));
    }

    public function testRegistrarEscolaGravaSoAsEscolasComAlgoAcontecido(): void
    {
        $pdo = $this->novoPdo();
        $this->prepararCronMaster($pdo);

        $execucaoId = 10;
        CronExecucaoService::registrarEscola($execucaoId, ['escola_id' => 2, 'escola_nome' => 'Colag', 'status' => 'ok', 'jobs_processados' => 0]);
        CronExecucaoService::registrarEscola($execucaoId, ['escola_id' => 3, 'escola_nome' => 'XDQ', 'status' => 'ok', 'jobs_processados' => 2]);
        CronExecucaoService::registrarEscola($execucaoId, ['escola_id' => 7, 'escola_nome' => 'Escola Educa', 'status' => 'erro', 'mensagem_erro' => 'falhou']);

        $linhas = $pdo->query('SELECT escola_id, status, jobs_processados FROM cron_execucoes_escolas ORDER BY escola_id')->fetchAll();
        $this->assertSame([3, 7], array_map('intval', array_column($linhas, 'escola_id')));
    }
}
