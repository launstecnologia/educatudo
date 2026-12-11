<?php

use App\Core\Database;
use App\Modulos\Presenca\Services\FrequencyService;
use PHPUnit\Framework\TestCase;

/**
 * Vigência da matrícula na frequência (FrequencyService). Medição 2026-12-11 (Escola Educa, 2025): a contagem
 * do diário de uma turma levava 160 ms, 120 ms deles nas duas subconsultas de vigência rodando para cada uma
 * das 32 mil presenças. Agora só o aluno que entrou ou saiu no meio do intervalo é conferido aula por aula.
 * O resultado tem de ser idêntico ao da regra antiga em todos os casos.
 */
final class VigenciaMatriculaFrequenciaTest extends TestCase
{
    private PDO $pdo;
    private Database $db;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec('CREATE TABLE diario_aulas (id INTEGER PRIMARY KEY, turma_id INTEGER, materia_id INTEGER, professor_id INTEGER, data_aula TEXT, status TEXT, grade_horaria_id INTEGER)');
        $this->pdo->exec('CREATE TABLE diario_frequencias (id INTEGER PRIMARY KEY AUTOINCREMENT, diario_aula_id INTEGER, aluno_id INTEGER, situacao TEXT)');
        $this->pdo->exec('CREATE TABLE matricula (id INTEGER PRIMARY KEY AUTOINCREMENT, aluno_id INTEGER, turma_id INTEGER, ano_letivo_id INTEGER, status TEXT, data_entrada TEXT, data_saida TEXT)');
        $this->pdo->exec('CREATE TABLE alunos (id INTEGER PRIMARY KEY, nome TEXT, ativo INTEGER)');
        $this->db = $this->banco($this->pdo);
    }

    /** SQLite por trás de um Database (o information_schema do MySQL respondido como pronto). */
    private function banco(PDO $pdo): Database
    {
        $db = $this->createMock(Database::class);
        $db->method('tableExists')->willReturnCallback(static function ($nome) use ($pdo) {
            $c = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=?");
            $c->execute([$nome]);
            return (bool) $c->fetchColumn();
        });
        $db->method('fetch')->willReturnCallback(static function ($sql, $params = []) use ($pdo) {
            if (str_contains($sql, 'information_schema.tables')) {
                return ['n' => 2];
            }
            $c = $pdo->prepare($sql);
            $c->execute($params);
            return $c->fetch(PDO::FETCH_ASSOC);
        });
        $db->method('fetchAll')->willReturnCallback(static function ($sql, $params = []) use ($pdo) {
            $c = $pdo->prepare($sql);
            $c->execute($params);
            return $c->fetchAll(PDO::FETCH_ASSOC);
        });
        return $db;
    }

    /** (a) Caso da medição: todos matriculados o ano inteiro → ninguém precisa da conferência. */
    public function testMatriculadoOAnoTodoNaoPrecisaConferir(): void
    {
        $m = [
            ['aluno_id' => 1, 'turma_id' => 122, 'data_entrada' => '2025-02-03', 'data_saida' => null],
            ['aluno_id' => 2, 'turma_id' => 122, 'data_entrada' => '2024-12-01', 'data_saida' => '2025-12-31'],
        ];
        $this->assertSame([], FrequencyService::alunosAConferir($m, '2025-02-03', '2025-12-12'));
    }

    /** (b) Entrou depois do início, saiu antes do fim, ou só tem matrícula parcial: conferência aula por aula. */
    public function testEntradaOuSaidaNoMeioPrecisaConferir(): void
    {
        $m = [
            ['aluno_id' => 3, 'turma_id' => 122, 'data_entrada' => '2025-05-10', 'data_saida' => null],
            ['aluno_id' => 4, 'turma_id' => 122, 'data_entrada' => '2025-02-03', 'data_saida' => '2025-08-01'],
            ['aluno_id' => 5, 'turma_id' => 122, 'data_entrada' => '2025-02-03', 'data_saida' => '2025-04-01'],
            ['aluno_id' => 5, 'turma_id' => 122, 'data_entrada' => '2025-02-03', 'data_saida' => null],   // outra matrícula cobre tudo
            ['aluno_id' => 6, 'turma_id' => 122, 'data_entrada' => '0000-00-00', 'data_saida' => '0000-00-00'], // data zerada
            ['aluno_id' => 7, 'turma_id' => 122, 'data_entrada' => 'xx', 'data_saida' => null],                 // formato estranho: confere
        ];
        $this->assertSame([3, 4, 6, 7], FrequencyService::alunosAConferir($m, '2025-02-03', '2025-12-12'));
        // num trimestre que cabe dentro das matrículas dos alunos 3 e 4, eles deixam de precisar
        $this->assertSame([6, 7], FrequencyService::alunosAConferir($m, '2025-05-12', '2025-07-31'));
    }

    /**
     * Equivalência: em cenários variados (sem matrícula, matrícula parcial, duas matrículas, transferido, várias
     * turmas e intervalos), a contagem com a cláusula nova é idêntica à da cláusula antiga.
     */
    public function testMesmoResultadoQueARegraAntiga(): void
    {
        mt_srand(20261211);
        $id = 0;
        foreach ([122, 123] as $turma) {
            for ($d = 0; $d < 60; $d++) {
                $data = date('Y-m-d', strtotime('2025-02-03 +' . ($d * 5) . ' days'));
                foreach ([10, 11] as $materia) {
                    $id++;
                    $this->pdo->exec("INSERT INTO diario_aulas VALUES ({$id}, {$turma}, {$materia}, 1, '{$data}', 'finalizada', {$id})");
                    for ($aluno = 1; $aluno <= 12; $aluno++) {
                        $sit = ['presente', 'falta', 'atraso', 'falta_justificada'][mt_rand(0, 3)];
                        $this->pdo->exec("INSERT INTO diario_frequencias (diario_aula_id, aluno_id, situacao) VALUES ({$id}, {$aluno}, '{$sit}')");
                    }
                }
            }
        }
        $matriculas = [
            [1, 122, '2025-02-03', null], [2, 122, '2025-05-10', null], [3, 122, '2025-02-03', '2025-07-01'],
            [4, 122, '2025-03-01', '2025-04-01'], [4, 122, '2025-09-01', null], [5, 123, '2025-02-03', null],
            [6, 122, '2026-01-01', null], [7, 123, '2025-06-15', '2025-06-20'], [8, 122, '2024-01-01', '2025-12-31'],
            // 9 a 12 sem matrícula: contam sempre
        ];
        foreach ($matriculas as [$a, $t, $e, $s]) {
            $st = $this->pdo->prepare('INSERT INTO matricula (aluno_id, turma_id, ano_letivo_id, status, data_entrada, data_saida) VALUES (?,?,12,?,?,?)');
            $st->execute([$a, $t, $s === null ? 'ativa' : 'transferido', $e, $s]);
        }
        for ($aluno = 1; $aluno <= 12; $aluno++) {
            $this->pdo->exec("INSERT INTO alunos VALUES ({$aluno}, 'Aluno {$aluno}', 1)");
        }

        $novo = new FrequencyService($this->db);
        $intervalos = [['2025-02-03', '2025-12-12'], ['2025-02-03', '2025-05-09'], ['2025-05-12', '2025-08-29'], ['2025-06-16', '2025-06-16']];
        foreach ($intervalos as [$ini, $fim]) {
            foreach ([122, 123] as $turma) {
                $esperado = $this->contagemComRegraAntiga($turma, $ini, $fim);
                $this->assertSame($esperado, $novo->contagemPorAlunoEComponente($turma, $ini, $fim), "contagem turma {$turma} {$ini}..{$fim}");
                $this->assertSame(
                    $this->percentualComRegraAntiga($turma, $ini, $fim),
                    $novo->turmaPercentual($turma, $ini, $fim),
                    "percentual turma {$turma} {$ini}..{$fim}"
                );
            }
            $this->assertSame($this->percentualGeralComRegraAntiga($ini, $fim), $novo->percentualGeral($ini, $fim, []), "geral {$ini}..{$fim}");
        }
    }

    /** Todos matriculados o intervalo inteiro: a contagem sai sem nenhuma subconsulta por presença. */
    public function testSemSubconsultaQuandoTodosCobrem(): void
    {
        $sqls = [];
        $pdo = $this->pdo;
        $db = $this->createMock(Database::class);
        $db->method('tableExists')->willReturn(true);
        $db->method('fetch')->willReturn(['n' => 2]);
        $db->method('fetchAll')->willReturnCallback(static function ($sql, $params = []) use ($pdo, &$sqls) {
            $sqls[] = $sql;
            $c = $pdo->prepare($sql);
            $c->execute($params);
            return $c->fetchAll(PDO::FETCH_ASSOC);
        });
        $this->pdo->exec("INSERT INTO matricula (aluno_id, turma_id, ano_letivo_id, status, data_entrada, data_saida) VALUES (1, 122, 12, 'ativa', '2025-02-03', NULL), (2, 122, 12, 'ativa', '2025-01-01', '2025-12-31')");
        $f = new FrequencyService($db);
        $f->contagemPorAlunoEComponente(122, '2025-02-03', '2025-12-12');
        $f->contagemPorAlunoEComponente(122, '2025-02-03', '2025-12-12');
        $contagens = array_values(array_filter($sqls, static fn ($q) => str_contains($q, 'diario_frequencias')));
        $this->assertCount(2, $contagens);
        $this->assertStringNotContainsString('EXISTS', $contagens[0]);
        $matriculas = array_filter($sqls, static fn ($q) => str_contains($q, 'FROM matricula'));
        $this->assertCount(1, $matriculas, 'as matrículas da turma são lidas uma vez por intervalo');
    }

    private const REGRA_ANTIGA = " AND (
        NOT EXISTS (SELECT 1 FROM matricula m WHERE m.aluno_id=df.aluno_id AND m.turma_id=da.turma_id)
        OR EXISTS (SELECT 1 FROM matricula m WHERE m.aluno_id=df.aluno_id AND m.turma_id=da.turma_id
            AND (m.data_entrada IS NULL OR m.data_entrada <= da.data_aula)
            AND (m.data_saida IS NULL OR m.data_saida >= da.data_aula)))";

    /** @return array<int,array<int,array{aulas:int,faltas:int}>> */
    private function contagemComRegraAntiga(int $turma, string $ini, string $fim): array
    {
        $rows = $this->db->fetchAll(
            "SELECT df.aluno_id, da.materia_id, COUNT(df.id) AS total_aulas,
                    SUM(CASE WHEN df.situacao IN ('presente','atraso') THEN 1 ELSE 0 END) AS presencas
             FROM diario_frequencias df INNER JOIN diario_aulas da ON da.id = df.diario_aula_id
             WHERE da.turma_id = :t AND da.status = 'finalizada'" . self::REGRA_ANTIGA . "
               AND da.data_aula BETWEEN :i AND :f
             GROUP BY df.aluno_id, da.materia_id",
            ['t' => $turma, 'i' => $ini, 'f' => $fim]
        ) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $total = (int) $r['total_aulas'];
            if ((int) $r['aluno_id'] <= 0 || (int) $r['materia_id'] <= 0 || $total <= 0) {
                continue;
            }
            $out[(int) $r['aluno_id']][(int) $r['materia_id']] = ['aulas' => $total, 'faltas' => max(0, $total - (int) $r['presencas'])];
        }

        return $out;
    }

    private function percentualComRegraAntiga(int $turma, string $ini, string $fim): ?float
    {
        $r = $this->db->fetch(
            "SELECT COUNT(*) AS total, SUM(CASE WHEN df.situacao IN ('presente','atraso') THEN 1 ELSE 0 END) AS presencas
             FROM diario_frequencias df INNER JOIN diario_aulas da ON da.id = df.diario_aula_id
             WHERE da.turma_id = :t AND da.status = 'finalizada'" . self::REGRA_ANTIGA . " AND da.data_aula BETWEEN :i AND :f",
            ['t' => $turma, 'i' => $ini, 'f' => $fim]
        );
        $total = (int) ($r['total'] ?? 0);

        return $total > 0 ? round(((int) $r['presencas'] / $total) * 100, 1) : null;
    }

    private function percentualGeralComRegraAntiga(string $ini, string $fim): ?float
    {
        $r = $this->db->fetch(
            "SELECT COUNT(*) AS total, SUM(CASE WHEN df.situacao IN ('presente','atraso') THEN 1 ELSE 0 END) AS presencas
             FROM diario_frequencias df INNER JOIN diario_aulas da ON da.id = df.diario_aula_id
             WHERE da.status = 'finalizada'" . self::REGRA_ANTIGA . " AND da.data_aula BETWEEN :i AND :f",
            ['i' => $ini, 'f' => $fim]
        );
        $total = (int) ($r['total'] ?? 0);

        return $total > 0 ? round(((int) $r['presencas'] / $total) * 100, 1) : null;
    }
}
