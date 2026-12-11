<?php

use App\Core\Database;
use App\Modulos\Jornadas\Services\CorrecoesProfessorService;
use PHPUnit\Framework\TestCase;

/**
 * Painel inicial do professor: "para corrigir" e "corrigidos hoje" (exercícios).
 *
 * Diagnóstico 2026-12-11: as duas contagens partiam do progresso com
 * `JOIN jornadas ON (jm.jornada_id = j.id OR je.jornada_id = j.id)` e
 * `DATE(updated_at) = CURDATE()` → leitura da tabela inteira (~800 mil linhas no
 * Colag) a cada abertura. O serviço novo parte das jornadas do professor.
 * Estes testes provam que o resultado é o mesmo da consulta antiga.
 */
final class CorrecoesProfessorPainelTest extends TestCase
{
    private const PROF = 10;
    private const OUTRO_PROF = 20;

    /** Consulta antiga do painel (TeacherController::dashboard até 2026-12-11), parte "exercícios". */
    private const SQL_ANTIGO_PARA_CORRIGIR = "SELECT COUNT(DISTINCT jpa.id) AS total
        FROM jornadas_progresso_alunos jpa
        LEFT JOIN jornadas_modulos_exercicios jme ON jpa.exercicio_modulo_id = jme.id
        LEFT JOIN jornadas_modulos jm ON jme.modulo_id = jm.id
        LEFT JOIN jornadas_exercicios je ON jpa.exercicio_id = je.id
        LEFT JOIN jornadas j ON (jm.jornada_id = j.id OR je.jornada_id = j.id)
        WHERE j.professor_id = :prof
        AND jpa.resposta IS NOT NULL
        AND jpa.resposta != ''
        AND jpa.pontuacao IS NULL";

    /** Idem, "corrigidos hoje"; CURDATE() trocado por :dia para rodar no SQLite. */
    private const SQL_ANTIGO_CORRIGIDOS_NO_DIA = "SELECT COUNT(DISTINCT jpa.id) AS total
        FROM jornadas_progresso_alunos jpa
        LEFT JOIN jornadas_modulos_exercicios jme ON jpa.exercicio_modulo_id = jme.id
        LEFT JOIN jornadas_modulos jm ON jme.modulo_id = jm.id
        LEFT JOIN jornadas_exercicios je ON jpa.exercicio_id = je.id
        LEFT JOIN jornadas j ON (jm.jornada_id = j.id OR je.jornada_id = j.id)
        WHERE j.professor_id = :prof
        AND jpa.pontuacao IS NOT NULL
        AND DATE(jpa.updated_at) = :dia";

    private PDO $pdo;
    private Database $db;
    private int $proxId = 1000;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec('CREATE TABLE jornadas (id INTEGER PRIMARY KEY, professor_id INTEGER)');
        $this->pdo->exec('CREATE TABLE jornadas_modulos (id INTEGER PRIMARY KEY, jornada_id INTEGER)');
        $this->pdo->exec('CREATE TABLE jornadas_modulos_exercicios (id INTEGER PRIMARY KEY, modulo_id INTEGER)');
        $this->pdo->exec('CREATE TABLE jornadas_exercicios (id INTEGER PRIMARY KEY, jornada_id INTEGER)');
        $this->pdo->exec('CREATE TABLE jornadas_progresso_alunos (id INTEGER PRIMARY KEY, aluno_id INTEGER,
            exercicio_modulo_id INTEGER, exercicio_id INTEGER, resposta TEXT, pontuacao REAL, updated_at TEXT)');
        $this->db = Database::createFromPdo($this->pdo);
    }

    private function jornada(int $professorId): int
    {
        $id = $this->proxId++;
        $this->pdo->exec("INSERT INTO jornadas (id, professor_id) VALUES ({$id}, {$professorId})");
        return $id;
    }

    /** Cria módulo + exercício de módulo na jornada; devolve o id do exercício de módulo. */
    private function exercicioDeModulo(int $jornadaId): int
    {
        $modulo = $this->proxId++;
        $exercicio = $this->proxId++;
        $this->pdo->exec("INSERT INTO jornadas_modulos (id, jornada_id) VALUES ({$modulo}, {$jornadaId})");
        $this->pdo->exec("INSERT INTO jornadas_modulos_exercicios (id, modulo_id) VALUES ({$exercicio}, {$modulo})");
        return $exercicio;
    }

    private function exercicioDaJornada(int $jornadaId): int
    {
        $id = $this->proxId++;
        $this->pdo->exec("INSERT INTO jornadas_exercicios (id, jornada_id) VALUES ({$id}, {$jornadaId})");
        return $id;
    }

    private function resposta(?int $exercicioModulo, ?int $exercicio, ?string $resposta, ?float $pontuacao, string $updatedAt = '2026-12-11 09:30:00'): void
    {
        $st = $this->pdo->prepare('INSERT INTO jornadas_progresso_alunos (aluno_id, exercicio_modulo_id, exercicio_id, resposta, pontuacao, updated_at)
            VALUES (1, ?, ?, ?, ?, ?)');
        $st->execute([$exercicioModulo, $exercicio, $resposta, $pontuacao, $updatedAt]);
    }

    private function antigo(string $sql, array $params): int
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return (int) $st->fetch()['total'];
    }

    /** Cenário com os dois caminhos, resposta pelos dois ao mesmo tempo, outro professor e casos de borda. */
    private function montarCenario(): void
    {
        $j1 = $this->jornada(self::PROF);
        $j2 = $this->jornada(self::PROF);
        $jOutro = $this->jornada(self::OUTRO_PROF);

        $em1 = $this->exercicioDeModulo($j1);
        $em2 = $this->exercicioDeModulo($j2);
        $emOutro = $this->exercicioDeModulo($jOutro);
        $ex1 = $this->exercicioDaJornada($j1);
        $exOutro = $this->exercicioDaJornada($jOutro);

        // Pendentes do professor
        $this->resposta($em1, null, 'resposta A', null);            // caminho módulo
        $this->resposta($em2, null, 'resposta B', null);            // outra jornada dele
        $this->resposta(null, $ex1, 'resposta C', null);            // caminho exercício
        $this->resposta($em1, $ex1, 'resposta D', null);            // os dois caminhos: conta 1 vez
        $this->resposta($emOutro, $ex1, 'resposta E', null);        // módulo de outro prof, exercício dele: conta
        // Não pendentes
        $this->resposta($em1, null, '', null);                      // resposta vazia
        $this->resposta($em1, null, null, null);                    // sem resposta
        $this->resposta($emOutro, null, 'resposta F', null);        // outro professor
        $this->resposta(null, $exOutro, 'resposta G', null);        // outro professor
        // Corrigidos
        $this->resposta($em1, null, 'r', 8.0, '2026-12-11 00:00:00');  // hoje, primeiro segundo
        $this->resposta(null, $ex1, 'r', 0.0, '2026-12-11 23:59:59');  // hoje, último segundo, nota zero
        $this->resposta($em1, $ex1, 'r', 5.0, '2026-12-11 12:00:00');  // hoje, dois caminhos
        $this->resposta($em2, null, 'r', 7.0, '2026-12-10 23:59:59');  // ontem
        $this->resposta($em2, null, 'r', 7.0, '2026-12-12 00:00:00');  // amanhã
        $this->resposta($emOutro, null, 'r', 9.0, '2026-12-11 10:00:00'); // outro professor
    }

    public function testParaCorrigirIgualAConsultaAntiga(): void
    {
        $this->montarCenario();
        $servico = new CorrecoesProfessorService($this->db);

        $this->assertSame(5, $servico->contarExerciciosParaCorrigir(self::PROF));
        foreach ([self::PROF, self::OUTRO_PROF, 999] as $prof) {
            $this->assertSame(
                $this->antigo(self::SQL_ANTIGO_PARA_CORRIGIR, ['prof' => $prof]),
                $servico->contarExerciciosParaCorrigir($prof),
                "professor {$prof}"
            );
        }
    }

    public function testCorrigidosNoDiaIgualAConsultaAntiga(): void
    {
        $this->montarCenario();
        $servico = new CorrecoesProfessorService($this->db);

        $this->assertSame(3, $servico->contarExerciciosCorrigidosNoDia(self::PROF, '2026-12-11'));
        foreach ([self::PROF, self::OUTRO_PROF] as $prof) {
            foreach (['2026-12-10', '2026-12-11', '2026-12-12', '2026-12-13'] as $dia) {
                $this->assertSame(
                    $this->antigo(self::SQL_ANTIGO_CORRIGIDOS_NO_DIA, ['prof' => $prof, 'dia' => $dia]),
                    $servico->contarExerciciosCorrigidosNoDia($prof, $dia),
                    "professor {$prof}, dia {$dia}"
                );
            }
        }
    }

    public function testFaixaDoDiaCobreODiaInteiroEViraOMesEOAno(): void
    {
        $this->assertSame(['2026-12-11 00:00:00', '2026-12-12 00:00:00'], CorrecoesProfessorService::faixaDoDia('2026-12-11'));
        $this->assertSame(['2026-12-31 00:00:00', '2027-01-01 00:00:00'], CorrecoesProfessorService::faixaDoDia('2026-12-31'));
        $this->assertSame(['2028-02-29 00:00:00', '2028-03-01 00:00:00'], CorrecoesProfessorService::faixaDoDia('2028-02-29'));
    }

    public function testDiaInvalidoNaoViraConsulta(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CorrecoesProfessorService::faixaDoDia('11/12/2026');
    }

    public function testPainelNaoUsaMaisJoinComOuNemDateNaColuna(): void
    {
        $fonte = file_get_contents(dirname(__DIR__, 2) . '/app/Painel/User/Controllers/TeacherController.php');
        $this->assertStringNotContainsString('jm.jornada_id = j.id OR je.jornada_id = j.id', $fonte);
        $this->assertStringNotContainsString('DATE(jpa.updated_at) = CURDATE()', $fonte);
        $this->assertStringNotContainsString('DATE(jra.updated_at) = CURDATE()', $fonte);
        $this->assertStringContainsString('CorrecoesProfessorService', $fonte);
    }
}
