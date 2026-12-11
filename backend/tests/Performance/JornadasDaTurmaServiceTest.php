<?php

use App\Core\Database;
use App\Modulos\Jornadas\Services\JornadasDaTurmaService;
use PHPUnit\Framework\TestCase;

/**
 * Rota antiga do app dos pais (GET /api/parents/child/{id}/journeys).
 *
 * Diagnóstico 2026-12-11: o filtro `turma_id = X OR (estrutura != '')` não filtra nada,
 * porque toda jornada tem estrutura; a rota devolvia as jornadas ativas de TODAS as
 * turmas da escola. O serviço filtra a turma (principal ou turmas_selecionadas) antes.
 */
final class JornadasDaTurmaServiceTest extends TestCase
{
    private PDO $pdo;
    private Database $db;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec('CREATE TABLE jornadas (id INTEGER PRIMARY KEY, turma_id INTEGER, estrutura TEXT,
            status TEXT, ativo INTEGER, created_at TEXT)');
        $this->db = Database::createFromPdo($this->pdo);
    }

    private function jornada(int $id, int $turmaId, ?array $selecionadas, ?string $status = 'ativa', ?int $ativo = 1, string $criada = '2026-03-01 10:00:00'): void
    {
        $estrutura = $selecionadas === null ? json_encode(['modulos' => []]) : json_encode(['turmas_selecionadas' => $selecionadas]);
        $st = $this->pdo->prepare('INSERT INTO jornadas (id, turma_id, estrutura, status, ativo, created_at) VALUES (?,?,?,?,?,?)');
        $st->execute([$id, $turmaId, $estrutura, $status, $ativo, $criada]);
    }

    /** (a) Caso do diagnóstico: jornada de outra turma, com estrutura preenchida, não aparece. */
    public function testNaoDevolveJornadaDeOutraTurma(): void
    {
        $this->jornada(1, 7, null);                 // da turma 7
        $this->jornada(2, 8, null);                 // de outra turma, estrutura preenchida
        $this->jornada(3, 8, [8, 9]);               // outra turma, selecionadas sem a 7

        $ids = (new JornadasDaTurmaService($this->db))->idsAtivasDaTurma(7);

        $this->assertSame([1], $ids);
    }

    /** (b) Regra geral: turma principal OU turmas_selecionadas (int ou texto), só ativas, mais recente primeiro. */
    public function testTurmaPrincipalOuSelecionadasSoAtivasEOrdem(): void
    {
        $this->jornada(10, 7, null, 'ativa', 1, '2026-02-10 08:00:00');
        $this->jornada(11, 5, [5, 7], 'em_andamento', null, '2026-05-10 08:00:00');
        $this->jornada(12, 5, ['7'], null, 1, '2026-04-10 08:00:00');          // turma como texto
        $this->jornada(13, 7, null, 'finalizada', 1, '2026-06-10 08:00:00');   // não ativa
        $this->jornada(14, 7, null, 'ativa', 0, '2026-06-11 08:00:00');        // excluída
        $this->jornada(15, 5, [5], 'ativa', 1, '2026-06-12 08:00:00');         // outra turma

        $ids = (new JornadasDaTurmaService($this->db))->idsAtivasDaTurma(7);

        $this->assertSame([11, 12, 10], $ids);
        $this->assertSame([], (new JornadasDaTurmaService($this->db))->idsAtivasDaTurma(0));
    }

    /** A rota antiga usa o serviço e não tem mais o filtro que não filtra. */
    public function testRotaAntigaDosPaisUsaOFiltroDaTurma(): void
    {
        $src = file_get_contents(__DIR__ . '/../../app/API/Controllers/ParentController.php');
        $inicio = strpos($src, 'public function journeys(');
        $this->assertNotFalse($inicio);
        $fim = strpos($src, 'public function ', $inicio + 10);
        $corpo = substr($src, $inicio, $fim === false ? null : $fim - $inicio);

        $this->assertStringContainsString('JornadasDaTurmaService', $corpo);
        $this->assertStringNotContainsString("j.estrutura != ''", $corpo);
    }
}
