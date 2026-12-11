<?php

use App\Core\Database;
use App\Modulos\Jornadas\Services\JornadasDaTurmaService;
use PHPUnit\Framework\TestCase;

/**
 * Jornadas do aluno: o LIMIT vinha antes do filtro de turma.
 *
 * StudentController::getActiveJourneys (LIMIT 30), ::getJornadasPeriodoResumo (LIMIT 200) e
 * DashboardAlunoService::contarJornadasAbertas (LIMIT 50) pegavam as N jornadas mais recentes
 * DA ESCOLA e só depois filtravam a turma em PHP. Com mais de N jornadas ativas e liberadas de
 * outras turmas, as da turma do aluno sumiam. Agora a turma é filtrada antes do LIMIT.
 */
final class JornadasAlunoLimiteTurmaTest extends TestCase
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
        $this->pdo->exec('CREATE TABLE jornadas_modulos (id INTEGER PRIMARY KEY, jornada_id INTEGER, status TEXT, tipo_modulo TEXT)');
        $this->pdo->exec('CREATE TABLE jornadas_modulos_exercicios (id INTEGER PRIMARY KEY, modulo_id INTEGER, status TEXT)');
        $this->pdo->exec('CREATE TABLE jornadas_progresso_alunos (id INTEGER PRIMARY KEY, jornada_id INTEGER, aluno_id INTEGER,
            atividade_tipo TEXT, status TEXT)');
        $this->db = Database::createFromPdo($this->pdo);
    }

    private function jornada(int $id, int $turmaId, array $selecionadas, string $criada, bool $liberada = true): void
    {
        $st = $this->pdo->prepare("INSERT INTO jornadas VALUES (?, ?, ?, 'ativa', 1, ?)");
        $st->execute([$id, $turmaId, json_encode(['turmas_selecionadas' => $selecionadas, 'data_inicio' => '2026-01-01']), $criada]);
        if ($liberada) {
            $this->pdo->exec("INSERT INTO jornadas_modulos (jornada_id, status, tipo_modulo) VALUES ({$id}, 'ativo', 'conteudo')");
        }
    }

    /** Cenário: 1 jornada antiga da turma 7 e $outras mais novas de outras turmas. */
    private function escolaCheia(int $outras): void
    {
        $this->jornada(1, 7, [], '2026-02-01 08:00:00');                       // turma principal 7
        $this->jornada(2, 5, [5, 7], '2026-02-02 08:00:00');                   // 7 em turmas_selecionadas
        $this->jornada(3, 5, ['7'], '2026-02-03 08:00:00', false);             // não liberada (sem módulo)
        for ($i = 0; $i < $outras; $i++) {
            $this->jornada(100 + $i, 9, [9], sprintf('2026-03-%02d 08:00:00', 1 + ($i % 28)));
        }
    }

    private function contarJornadasAbertas(int $alunoId, int $turmaId): int
    {
        $svc = new \App\Dominio\Pessoas\Services\DashboardAlunoService($this->db);
        $m = new ReflectionMethod($svc, 'contarJornadasAbertas');
        return $m->invoke($svc, $alunoId, $turmaId);
    }

    /** (a) Caso do relatório: escola com 60 jornadas mais novas de outra turma; o aluno da turma 7 vê as dele. */
    public function testPainelDoAlunoContaJornadasDaTurmaMesmoComEscolaCheia(): void
    {
        $this->escolaCheia(60);
        $this->assertSame(2, $this->contarJornadasAbertas(50, 7));
        $this->assertSame(50, $this->contarJornadasAbertas(51, 9));   // o painel conta até 50 (limite mantido)
    }

    /** (b) Regra geral: escola pequena (abaixo de qualquer LIMIT) dá o mesmo resultado. */
    public function testEscolaPequenaMesmoResultado(): void
    {
        $this->escolaCheia(3);
        $this->assertSame(2, $this->contarJornadasAbertas(50, 7));
        $this->assertSame(3, $this->contarJornadasAbertas(51, 9));
        $this->assertSame(0, $this->contarJornadasAbertas(52, 4));
    }

    public function testIdsQueCobremTurmaOrdemEFiltroAntesDoLimite(): void
    {
        $this->escolaCheia(40);
        $svc = new JornadasDaTurmaService($this->db);
        $this->assertSame([3, 2, 1], $svc->idsQueCobremTurma(7, "j.ativo = 1"));
        $this->assertSame([], $svc->idsQueCobremTurma(0, "j.ativo = 1"));
        $this->assertSame(['1 = 0', []], JornadasDaTurmaService::sqlIdIn([]));
        $this->assertSame(['j.id IN (:jt0, :jt1)', ['jt0' => 5, 'jt1' => 9]], JornadasDaTurmaService::sqlIdIn([5, 9]));
    }

    /** Varredura: nenhum dos três lugares volta a limitar antes de filtrar a turma. */
    public function testVarreduraSemLimitAntesDaTurma(): void
    {
        $arquivos = [
            'app/Painel/User/Controllers/StudentController.php' => ['getActiveJourneys', 'getJornadasPeriodoResumo'],
            'app/Dominio/Pessoas/Services/DashboardAlunoService.php' => ['contarJornadasAbertas'],
        ];
        foreach ($arquivos as $arq => $funcoes) {
            $src = file_get_contents(__DIR__ . '/../../' . $arq);
            foreach ($funcoes as $fn) {
                $ini = strpos($src, 'function ' . $fn . '(');
                $this->assertNotFalse($ini, $fn);
                $fim = strpos($src, "\n    }\n", $ini);
                $corpo = substr($src, $ini, $fim - $ini);
                $this->assertStringContainsString('idsQueCobremTurma', $corpo, $fn);
                $this->assertStringNotContainsString("j.estrutura != ''", $corpo, $fn);
            }
        }
    }
}
