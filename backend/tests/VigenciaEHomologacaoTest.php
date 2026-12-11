<?php

use App\Core\Database;
use App\Modulos\Presenca\Services\FrequencyService;
use App\Modulos\VidaEscolar\Services\EmissaoDocumentosAlunoService;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Modulos/presenca/Services/FrequencyService.php';
require_once __DIR__ . '/../app/Modulos/vida-escolar/Services/EmissaoDocumentosAlunoService.php';

final class VigenciaEHomologacaoTest extends TestCase
{
    private function banco(PDO $pdo): Database
    {
        $db = $this->createMock(Database::class);
        $db->method('tableExists')->willReturnCallback(static function ($nome) use ($pdo) {
            $consulta = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=?");
            $consulta->execute([$nome]);
            return (bool) $consulta->fetchColumn();
        });
        $db->method('fetch')->willReturnCallback(static function ($sql, $params = []) use ($pdo) {
            if (str_contains($sql, 'information_schema.tables')) {
                return ['n' => 2];
            }
            $consulta = $pdo->prepare($sql);
            $consulta->execute($params);
            return $consulta->fetch(PDO::FETCH_ASSOC);
        });
        $db->method('fetchAll')->willReturnCallback(static function ($sql, $params = []) use ($pdo) {
            $consulta = $pdo->prepare($sql);
            $consulta->execute($params);
            return $consulta->fetchAll(PDO::FETCH_ASSOC);
        });
        return $db;
    }

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('Requer PDO SQLite para as consultas isoladas.');
        }
    }

    public function testAnoTurmaAlunoEReabertura(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec("CREATE TABLE boletim_fichas(id, aluno_id INTEGER, turma_id, ano_letivo, status);
            CREATE TABLE resultado_academico(aluno_id INTEGER, turma_id INTEGER, ano_letivo INTEGER, periodo_tipo, periodo_numero, status);
            INSERT INTO boletim_fichas VALUES (1,1,2,2026,'aberta'), (2,2,2,2026,'homologada');
            INSERT INTO resultado_academico VALUES (1,2,2025,'ano',0,'homologado'), (1,3,2026,'ano',0,'homologado'),
                (1,2,2026,'bimestre',1,'homologado'), (2,2,2026,'ano',0,'reaberto');");
        $svc = new EmissaoDocumentosAlunoService($this->banco($pdo));
        self::assertTrue($svc->paraTransferencia(1));
        self::assertTrue($svc->paraTransferencia(2));
        $pdo->exec("INSERT INTO resultado_academico VALUES (1,2,2026,'ano',0,'homologado')");
        self::assertFalse($svc->paraTransferencia(1));
        self::assertTrue($svc->paraTransferencia(3));
        $pdo->exec('DROP TABLE resultado_academico');
        self::assertFalse($svc->paraTransferencia(2));
    }

    public function testAulasForaDoVinculoNaoContam(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec("CREATE TABLE matricula(aluno_id, turma_id, data_entrada, data_saida);
            CREATE TABLE diario_aulas(id, turma_id INTEGER, data_aula, status);
            CREATE TABLE diario_frequencias(diario_aula_id, aluno_id INTEGER, situacao);
            INSERT INTO matricula VALUES (1,2,'2026-07-20','2026-10-10');
            INSERT INTO diario_aulas VALUES (1,2,'2026-03-05','finalizada'),(2,2,'2026-07-20','finalizada'),
                (3,2,'2026-10-10','finalizada'),(4,2,'2026-12-03','finalizada');
            INSERT INTO diario_frequencias VALUES (1,1,'presente'),(2,1,'presente'),(3,1,'falta'),(4,1,'presente'),(1,3,'presente');");
        $svc = new FrequencyService($this->banco($pdo));
        self::assertNull($svc->alunoPercentual(1,2,'2026-01-01','2026-07-19'));
        self::assertSame(50.0, $svc->alunoPercentual(1,2,'2026-01-01','2026-12-31'));
        self::assertSame(100.0, $svc->alunoPercentual(3,2,'2026-01-01','2026-12-31'));
    }
}
