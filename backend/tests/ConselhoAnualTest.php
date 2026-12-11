<?php

namespace Tests;

use App\Core\Database;
use App\Models\Education\ResultadoAcademico;
use App\Modulos\ConselhoClasse\Models\ConselhoSessao;
use App\Modulos\ConselhoClasse\Services\ConselhoService;
use App\Modulos\Fechamento\Services\CalculoResultadoService;
use App\Modulos\Fechamento\Services\ResultadoAcademicoService;
use App\Modulos\Fechamento\Services\ResultadoHomologacaoService;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Item 2: o conselho do resultado anual.
 *
 * Regra geral: a fila do conselho é calculada pelo resultado do período do conselho. No conselho
 * do ano letivo (período 0), a fila é quem está reprovado ou retido no fechamento anual, depois
 * da Recuperação Final e ANTES da decisão do conselho, mais quem está abaixo da frequência mínima
 * da regra. Só a decisão do conselho do ano muda o resultado do ano.
 *
 * Cenário (a): 1ª Série A 2019 (turma 144), notas copiadas do resultado homologado, regra 18.
 * Cenário (b): organização bimestral com RF "sem baixar", e as sondas da regra A ((MA + RF) ÷ 2),
 * com frequência baixa e aluno que saiu. O esperado vem do oráculo, nunca da tela.
 */
class ConselhoAnualTest extends TestCase
{
    private string $oraculo;
    private string $fixtures;

    protected function setUp(): void
    {
        $this->fixtures = __DIR__ . '/fixtures';
        $dir = Oraculo::dir();
        if ($dir === null) {
            self::markTestSkipped('Oráculo não encontrado (defina EDUCA_ORACULO ou clone educa-especificacoes ao lado).');
        }
        $this->oraculo = $dir;
    }

    // ── (a) 1ª Série A 2019 ────────────────────────────────────────────────

    /**
     * (a) A fila do conselho do ano é Emanuel, Flávia, Kevin e Lívia, com as matérias em que
     * reprovaram no ano. Bernardo e Priscila (aprovados após a RF) ficam fora. A decisão já
     * registrada não tira ninguém da fila: a fila lê a situação antes do conselho.
     */
    public function testFilaDoAnoDa1aSerieA2019(): void
    {
        $notas = $this->fixtures . '/item2/1a-serie-a-2019.csv';
        $md = $this->rodarOraculo($this->oraculo . '/regra-2019.json', $notas, $this->semConselho());
        $esperado = $this->preliminares($md);
        self::assertSame(
            ['Emanuel (6744)', 'Flávia (6745)', 'Kevin (6750)', 'Lívia (6751)'],
            array_keys(array_filter($esperado, static fn (array $e) => $e['reprovadas'] !== [])),
            'O oráculo confirma o esperado do relatório.'
        );

        $decisoes = [
            'Emanuel (6744)' => 'aprovado_conselho',
            'Kevin (6750)' => 'aprovado_conselho',
            'Lívia (6751)' => 'retido',
            'Bernardo (6741)' => 'manter',
            'Priscila (6755)' => 'manter',
        ];
        foreach ([[], $decisoes] as $comDecisao) {
            $fila = [];
            foreach ($esperado as $aluno => $e) {
                $linha = $this->fechamento($this->regra18(), $notas, $aluno, $comDecisao[$aluno] ?? null);
                $entrada = CalculoResultadoService::entradaNoConselhoDoAno($linha);
                if ($entrada['entra']) {
                    $fila[$aluno] = $entrada['reprovadas'];
                }
                self::assertSame($e['reprovadas'], $entrada['reprovadas'], "$aluno: matérias reprovadas no ano");
            }
            self::assertSame(['Emanuel (6744)', 'Flávia (6745)', 'Kevin (6750)', 'Lívia (6751)'], array_keys($fila));
            self::assertSame(['Física'], $fila['Flávia (6745)']);
            self::assertSame(['Produção de Texto'], $fila['Kevin (6750)']);
        }
    }

    // ── (b) Outras regras e organizações ───────────────────────────────────

    /** (b) Organização bimestral com Recuperação Final "sem baixar": a fila do ano também aparece. */
    public function testFilaDoAnoNaRegraBimestral(): void
    {
        $notas = $this->fixtures . '/item1/bimestral.csv';
        $md = $this->rodarOraculo($this->fixtures . '/item1/regra-bimestral-sem-baixar.json', $notas, $this->semConselho());
        $esperado = $this->preliminares($md);
        $regra = [[
            'id' => 9101, 'nome' => 'Bimestral sem baixar', 'media_minima' => 6, 'frequencia_minima' => 75,
            'usar_frequencia' => 0, 'decimal_places' => 1, 'round_mode' => 'none',
            'recuperacao_composicao' => 'maior_nota', 'recuperacao_tipo' => 'final', 'periodos' => 4,
        ], [
            ['quando' => 'periodo', 'efeito' => 'maior_nota', 'nota_minima' => 6],
            ['quando' => 'final', 'efeito' => 'media_sem_baixar', 'nota_minima' => 6],
        ]];
        self::assertNotEmpty(array_filter($esperado, static fn (array $e) => $e['reprovadas'] !== []));
        foreach ($esperado as $aluno => $e) {
            $entrada = CalculoResultadoService::entradaNoConselhoDoAno($this->fechamento($regra, $notas, $aluno, 'aprovado_conselho'));
            self::assertSame($e['reprovadas'], $entrada['reprovadas'], $aluno);
            self::assertSame($e['reprovadas'] !== [], $entrada['entra'], $aluno);
        }
    }

    /**
     * (b) Regra A, RF = (MA + RF) ÷ 2: a fila segue o oráculo. Quem passou em tudo mas ficou abaixo
     * da frequência mínima da regra entra; quem saiu da turma não entra.
     */
    public function testFilaDoAnoNaRegraAComFrequenciaESaida(): void
    {
        $notas = $this->oraculo . '/sondas.csv';
        $md = $this->rodarOraculo($this->oraculo . '/regra-A.json', $notas, $this->semConselho());
        $esperado = $this->preliminares($md);
        $regraA = $this->regraA();
        $comFila = 0;
        foreach ($esperado as $aluno => $e) {
            if (preg_match('/^## ' . preg_quote($aluno, '/') . '\n(?:(?!^## ).)*Reprovado por frequência/ms', $md)) {
                // Reprovação por falta numa matéria vem do serviço de frequência (Item 6), que este
                // teste não monta. A entrada por frequência está coberta logo abaixo (65,4%).
                continue;
            }
            if (!$this->temOsPeriodos($notas, $aluno, 3)) {
                // Sondas de saída e de chegada no meio do ano (Itens 7 e 0-C). A saída fica fora da
                // fila pela situação própria, testada no fim deste método.
                continue;
            }
            $linha = $this->fechamento($regraA, $notas, $aluno, null);
            $entrada = CalculoResultadoService::entradaNoConselhoDoAno($linha);
            self::assertSame($e['reprovadas'], $entrada['reprovadas'], $aluno);
            $comFila += $entrada['entra'] ? 1 : 0;
        }
        self::assertGreaterThan(0, $comFila);

        $controle = $this->fechamento($regraA, $notas, 'S01 Controle', null);
        self::assertFalse(CalculoResultadoService::entradaNoConselhoDoAno($controle)['entra']);

        $baixa = $controle;
        $baixa['frequencia'] = ['percentual' => 65.4, 'faltas' => 430, 'total_aulas' => 1242];
        $baixa['regra']['frequencia_minima'] = 75;
        $entrada = CalculoResultadoService::entradaNoConselhoDoAno($baixa);
        self::assertTrue($entrada['entra'], 'Frequência anual abaixo do mínimo da regra entra na fila.');
        self::assertTrue($entrada['frequencia_baixa']);
        self::assertSame([], $entrada['reprovadas']);

        $baixa['regra']['frequencia_minima'] = 60;
        self::assertFalse(CalculoResultadoService::entradaNoConselhoDoAno($baixa)['entra'], 'O mínimo é o da regra, não um número fixo.');

        $saiu = $this->fechamento($regraA, $notas, 'S08 Retido', null);
        $saiu['situacao'] = 'deixou_de_frequentar';
        self::assertFalse(CalculoResultadoService::entradaNoConselhoDoAno($saiu)['entra'], 'Quem saiu tem situação própria e fica fora.');
    }

    // ── O período do conselho ───────────────────────────────────────────────

    /**
     * (c) O conselho do período continua com a fila do período e não decide mais o ano.
     * O fechamento anual lê só o conselho do ano; o de um período, só o daquele período.
     */
    public function testCadaFechamentoLeOConselhoDoProprioPeriodo(): void
    {
        $pdo = $this->bancoDoConselho();
        $pdo->exec("INSERT INTO conselho_sessoes(id, turma_id, ano_letivo, bimestre, status) VALUES (645, 144, 2019, 3, 'em_andamento');
            INSERT INTO conselho_deliberacoes(sessao_id, aluno_id, materia_id, resultado_decisao) VALUES (645, 6744, NULL, 'aprovado_conselho');");
        $svc = $this->homologacao($this->banco($pdo));
        $ler = new \ReflectionMethod(ResultadoHomologacaoService::class, 'conselhoDaTurma');

        self::assertSame([], $ler->invoke($svc, 144, 2019, 'ano', 0)['por_aluno'], 'Sem conselho do ano, o do 3º trimestre não decide o ano.');
        self::assertSame([6744 => 'aprovado_conselho'], $ler->invoke($svc, 144, 2019, 'trimestre', 3)['por_aluno']);
        self::assertSame([], $ler->invoke($svc, 144, 2019, 'trimestre', 2)['por_aluno']);

        $pdo->exec("INSERT INTO conselho_sessoes(id, turma_id, ano_letivo, bimestre, status) VALUES (700, 144, 2019, 0, 'finalizado');
            INSERT INTO conselho_deliberacoes(sessao_id, aluno_id, materia_id, resultado_decisao) VALUES (700, 6744, NULL, 'manter');");
        $ano = $ler->invoke($svc, 144, 2019, 'ano', 0);
        self::assertSame(700, (int) $ano['sessao']['id']);
        self::assertSame([6744 => 'manter'], $ano['por_aluno']);
        self::assertTrue($ano['sessao_finalizada']);
    }

    /** O período 0 é o "Ano letivo": o conselho aceita e dá nome a ele. */
    public function testConselhoAceitaOPeriodoDoAno(): void
    {
        self::assertSame('Ano letivo', ConselhoService::rotuloPeriodo(2019, ConselhoService::PERIODO_ANO));
        self::assertTrue(ConselhoService::periodoValido(2019, 0));
        self::assertFalse(ConselhoService::periodoValido(2019, -1));

        $criado = [];
        $model = $this->createMock(ConselhoSessao::class);
        $model->method('schemaPronto')->willReturn(true);
        $model->method('turmaPorId')->willReturn(['id' => 145, 'ativo' => 1, 'ano_letivo' => 2019]);
        $model->method('findByTurmaPeriodo')->willReturn(null);
        $model->method('professoresDaTurma')->willReturn([]);
        $model->method('criar')->willReturnCallback(static function (array $d) use (&$criado): int {
            $criado = $d;

            return 801;
        });
        $pdo = $this->bancoDoConselho();
        $svc = $this->conselho($model, $this->banco($pdo));
        $r = $svc->criar(['turma_id' => 145, 'ano_letivo' => 2019, 'bimestre' => 0], 1);
        self::assertTrue($r['success'], (string) ($r['error'] ?? ''));
        self::assertSame(0, $criado['bimestre']);
    }

    /** Turma homologada: o conselho do ano não nasce nem delibera (só por retificação). */
    public function testTurmaHomologadaNaoAbreNemDeliberaConselhoDoAno(): void
    {
        $pdo = $this->bancoDoConselho();
        $pdo->exec("INSERT INTO resultado_academico(aluno_id, turma_id, periodo_tipo, status) VALUES (6744, 144, 'ano', 'homologado')");
        $model = $this->createMock(ConselhoSessao::class);
        $model->method('schemaPronto')->willReturn(true);
        $model->method('turmaPorId')->willReturn(['id' => 144, 'ativo' => 1, 'ano_letivo' => 2019]);
        $model->method('findByTurmaPeriodo')->willReturn(null);
        $model->method('findById')->willReturn(['id' => 700, 'turma_id' => 144, 'ano_letivo' => 2019, 'bimestre' => 0, 'status' => 'em_andamento']);
        $model->expects(self::never())->method('criar');
        $model->expects(self::never())->method('inserirDeliberacao');
        $svc = $this->conselho($model, $this->banco($pdo));

        $r = $svc->criar(['turma_id' => 144, 'ano_letivo' => 2019, 'bimestre' => 0], 1);
        self::assertFalse($r['success']);
        self::assertStringContainsString('homologad', $r['error']);

        $d = $svc->deliberar(700, ['aluno_id' => 6744, 'resultado_decisao' => 'retido', 'justificativa' => 'x'], 1);
        self::assertFalse($d['success']);
        self::assertStringContainsString('homologad', $d['error']);
    }

    // ── Dados existentes (opção A) e dado novo ─────────────────────────────

    /**
     * A migração copia as decisões do último conselho de período para um conselho do ano novo,
     * só em turma não homologada e só onde ainda não há conselho do ano. Rodar duas vezes não duplica.
     */
    public function testMigracaoCopiaAsDecisoesSoEmTurmaAberta(): void
    {
        $pdo = $this->bancoDoConselho();
        $pdo->exec("INSERT INTO resultado_academico(aluno_id, turma_id, periodo_tipo, status) VALUES (6744, 144, 'ano', 'homologado');
            INSERT INTO conselho_sessoes(id, turma_id, ano_letivo, bimestre, status, data_reuniao, pauta, criado_por) VALUES
              (645, 144, 2019, 3, 'em_andamento', '2019-12-13', 'Conselho final de 2019', 1),
              (647, 145, 2019, 3, 'em_andamento', '2019-12-13', 'Conselho de teste', 1),
              (615, 121, 2025, 1, 'reaberto', NULL, NULL, 1),
              (639, 121, 2025, 3, 'reaberto', NULL, NULL, 1),
              (641, 139, 2026, 2, 'em_andamento', NULL, NULL, 1);
            INSERT INTO conselho_deliberacoes(sessao_id, aluno_id, materia_id, resultado_anterior, resultado_decisao, justificativa, texto_documento, registrado_por) VALUES
              (645, 6744, NULL, 'recuperacao', 'aprovado_conselho', 'j', NULL, 1),
              (647, 6770, NULL, 'recuperacao', 'manter', 'j1', NULL, 1),
              (647, 6770, NULL, 'recuperacao', 'retido', 'j2', NULL, 1),
              (647, 6770, NULL, 'recuperacao', 'aprovado_conselho', 'j3', 'Aprovado pelo conselho de classe.', 1),
              (615, 6001, NULL, 'recuperacao', 'retido', 'tri 1', NULL, 1),
              (639, 6001, NULL, 'recuperacao', 'manter', 'tri 3', NULL, 1);");

        $sql = (string) file_get_contents(dirname(__DIR__) . '/database/migrations/2026_12_14_item2_conselho_anual.sql');
        for ($vez = 0; $vez < 2; $vez++) {
            foreach (array_filter(array_map('trim', explode(';', preg_replace('/^--.*$/m', '', $sql)))) as $stmt) {
                $pdo->exec($stmt);
            }
        }

        $anuais = $pdo->query('SELECT turma_id, ano_letivo, status, data_reuniao FROM conselho_sessoes WHERE bimestre = 0 ORDER BY turma_id')->fetchAll(PDO::FETCH_ASSOC);
        self::assertSame([121, 145], array_map('intval', array_column($anuais, 'turma_id')), 'Só turmas abertas; a homologada 144 e a 139 (ano sem decisão de último período) ficam de fora.');
        self::assertSame('2019-12-13', $anuais[1]['data_reuniao']);

        $copiadas = $pdo->query("SELECT d.aluno_id, d.resultado_decisao, d.justificativa, d.texto_documento FROM conselho_deliberacoes d
            JOIN conselho_sessoes s ON s.id = d.sessao_id WHERE s.bimestre = 0 AND s.turma_id = 145 ORDER BY d.id")->fetchAll(PDO::FETCH_ASSOC);
        self::assertSame(['manter', 'retido', 'aprovado_conselho'], array_column($copiadas, 'resultado_decisao'), 'A sequência inteira, na mesma ordem.');
        self::assertSame('Aprovado pelo conselho de classe.', $copiadas[2]['texto_documento']);

        $da121 = $pdo->query("SELECT d.justificativa FROM conselho_deliberacoes d JOIN conselho_sessoes s ON s.id = d.sessao_id
            WHERE s.bimestre = 0 AND s.turma_id = 121")->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['tri 3'], $da121, 'Copia do último período com decisão, não dos anteriores.');

        self::assertSame(6, (int) $pdo->query('SELECT COUNT(*) FROM conselho_deliberacoes d JOIN conselho_sessoes s ON s.id = d.sessao_id WHERE s.bimestre > 0')->fetchColumn(), 'Os conselhos de período ficam intactos.');

        // A Kamila continua "Aprovado pelo Conselho" no fechamento do ano, agora pelo conselho do ano.
        $ler = new \ReflectionMethod(ResultadoHomologacaoService::class, 'conselhoDaTurma');
        self::assertSame([6770 => 'aprovado_conselho'], $ler->invoke($this->homologacao($this->banco($pdo)), 145, 2019, 'ano', 0)['por_aluno']);

        // A volta apaga só as cópias; os conselhos de período e as decisões deles ficam.
        $volta = (string) file_get_contents(dirname(__DIR__) . '/database/migrations/2026_12_14_item2_conselho_anual_rollback.sql');
        foreach (array_filter(array_map('trim', explode(';', preg_replace('/^--.*$/m', '', $volta)))) as $stmt) {
            $pdo->exec($stmt);
        }
        self::assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM conselho_sessoes WHERE bimestre = 0')->fetchColumn());
        self::assertSame(6, (int) $pdo->query('SELECT COUNT(*) FROM conselho_deliberacoes')->fetchColumn());
    }

    /** Dado novo pelo caminho da tela: o conselho do ano criado agora decide o fechamento do ano. */
    public function testConselhoDoAnoNovoDecideOFechamento(): void
    {
        $pdo = $this->bancoDoConselho();
        $db = $this->banco($pdo);
        $modelo = (new \ReflectionClass(ConselhoSessao::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(ConselhoSessao::class, 'db'))->setValue($modelo, $db);

        $sid = $modelo->criar(['turma_id' => 146, 'ano_letivo' => 2021, 'bimestre' => ConselhoService::PERIODO_ANO]);
        $modelo->inserirDeliberacao([
            'sessao_id' => $sid, 'aluno_id' => 9005, 'materia_id' => 0, 'resultado_anterior' => 'reprovado',
            'resultado_decisao' => 'aprovado_conselho', 'justificativa' => 'Escola Modelo: Eduarda', 'registrado_por' => 1,
        ]);
        self::assertSame(0, (int) $modelo->findByTurmaPeriodo(146, 2021, 0)['bimestre']);

        $ler = new \ReflectionMethod(ResultadoHomologacaoService::class, 'conselhoDaTurma');
        self::assertSame([9005 => 'aprovado_conselho'], $ler->invoke($this->homologacao($db), 146, 2021, 'ano', 0)['por_aluno']);

        $eduarda = $this->fechamento($this->regraA(), $this->oraculo . '/sondas.csv', 'S07 Conselho aprova', 'aprovado_conselho');
        self::assertSame('aprovado_conselho', $eduarda['situacao']);
        self::assertTrue(CalculoResultadoService::entradaNoConselhoDoAno($eduarda)['entra'], 'Depois da decisão, continua na fila com a decisão registrada.');
    }

    /** O texto do conselho nos documentos do ano vem do conselho do ano, quando há um. */
    public function testDocumentoDoAnoPrefereOConselhoDoAno(): void
    {
        $sql = ConselhoService::ordemDaSessaoDoAno('s');
        $pdo = $this->bancoDoConselho();
        $pdo->exec("INSERT INTO conselho_sessoes(id, turma_id, ano_letivo, bimestre, status) VALUES (900, 145, 2019, 0, 'em_andamento'), (901, 145, 2019, 3, 'em_andamento');
            INSERT INTO conselho_deliberacoes(id, sessao_id, aluno_id, materia_id, resultado_decisao, justificativa) VALUES (1, 900, 6770, NULL, 'aprovado_conselho', 'do ano'), (2, 901, 6770, NULL, 'manter', 'do trimestre');");
        $j = $pdo->query("SELECT d.justificativa FROM conselho_deliberacoes d JOIN conselho_sessoes s ON s.id = d.sessao_id
            WHERE s.turma_id = 145 AND s.ano_letivo = 2019 AND d.aluno_id = 6770 ORDER BY $sql, d.id DESC LIMIT 1")->fetchColumn();
        self::assertSame('do ano', $j);
    }

    // ── Apoio ──────────────────────────────────────────────────────────────

    private function bancoDoConselho(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec("CREATE TABLE conselho_sessoes(id INTEGER PRIMARY KEY AUTOINCREMENT, turma_id INTEGER, ano_letivo INTEGER, bimestre INTEGER,
                status TEXT DEFAULT 'em_preparacao', data_reuniao TEXT, pauta TEXT, criado_por INTEGER, aberto_por INTEGER, aberto_em TEXT,
                finalizado_por INTEGER, finalizado_em TEXT, reaberto_por INTEGER, reaberto_em TEXT,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(turma_id, ano_letivo, bimestre));
            CREATE TABLE conselho_deliberacoes(id INTEGER PRIMARY KEY AUTOINCREMENT, sessao_id INTEGER, aluno_id INTEGER, materia_id INTEGER,
                resultado_anterior TEXT, resultado_decisao TEXT, justificativa TEXT, texto_documento TEXT, registrado_por INTEGER,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP);
            CREATE TABLE resultado_academico(id INTEGER PRIMARY KEY AUTOINCREMENT, aluno_id INTEGER, turma_id INTEGER, periodo_tipo TEXT, situacao TEXT, status TEXT);");

        return $pdo;
    }

    private function banco(PDO $pdo): Database
    {
        $db = $this->createMock(Database::class);
        $tabela = static function (string $nome) use ($pdo): bool {
            $c = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=?");
            $c->execute([$nome]);

            return (bool) $c->fetchColumn();
        };
        $run = static function (string $sql, array $params) use ($pdo) {
            $c = $pdo->prepare($sql);
            $c->execute($params);

            return $c;
        };
        $db->method('tableExists')->willReturnCallback(static fn ($n) => $tabela((string) $n));
        $db->method('fetch')->willReturnCallback(static function ($sql, $params = []) use ($run, $tabela) {
            if (preg_match("/SHOW TABLES LIKE '([a-z_]+)'/", $sql, $m)) {
                return $tabela($m[1]) ? ['t' => $m[1]] : false;
            }
            if (str_contains($sql, 'information_schema.tables')) {
                return $tabela((string) ($params[0] ?? $params['t'] ?? $params['tabela'] ?? '')) ? ['ok' => 1] : false;
            }
            if (str_starts_with(trim($sql), 'SHOW')) {
                return str_contains($sql, 'texto_documento') ? ['Field' => 'texto_documento'] : false;
            }

            return $run($sql, $params)->fetch(PDO::FETCH_ASSOC);
        });
        $db->method('fetchAll')->willReturnCallback(static fn ($sql, $params = []) => $run($sql, $params)->fetchAll(PDO::FETCH_ASSOC));
        $db->method('query')->willReturnCallback(static fn ($sql, $params = []) => $run($sql, $params));
        $db->method('insert')->willReturnCallback(static function ($sql, $params = []) use ($run, $pdo) {
            $run($sql, $params);

            return (int) $pdo->lastInsertId();
        });

        return $db;
    }

    private function homologacao(Database $db): ResultadoHomologacaoService
    {
        $ref = new \ReflectionClass(ResultadoHomologacaoService::class);
        $svc = $ref->newInstanceWithoutConstructor();
        $model = $this->createMock(ResultadoAcademico::class);
        $model->method('tabelaExiste')->willReturn(true);
        $ref->getProperty('model')->setValue($svc, $model);
        $ref->getProperty('db')->setValue($svc, $db);

        return $svc;
    }

    private function conselho(ConselhoSessao $model, Database $db): ConselhoService
    {
        $ref = new \ReflectionClass(ConselhoService::class);
        $svc = $ref->newInstanceWithoutConstructor();
        $ref->getProperty('model')->setValue($svc, $model);
        $ref->getProperty('db')->setValue($svc, $db);

        return $svc;
    }

    private function semConselho(): string
    {
        $arq = tempnam(sys_get_temp_dir(), 'item2') . '.csv';
        file_put_contents($arq, "aluno,decisao\n");

        return $arq;
    }

    /**
     * Preliminar do ano de cada aluno, pelo oráculo: as matérias em que reprovou (vazio = aprovado).
     *
     * @return array<string,array{reprovadas:list<string>}>
     */
    private function preliminares(string $md): array
    {
        preg_match_all('/^## ([^\n]+)\n(?:(?!^## ).)*?\*\*Preliminar do ano: [^*]+\*\* \(reprovado em: ([^)]*)\)/ms', $md, $m, PREG_SET_ORDER);
        self::assertNotEmpty($m);
        $out = [];
        foreach ($m as $x) {
            $lista = trim($x[2]) === 'nenhuma' ? [] : array_map('trim', explode(',', $x[2]));
            $out[trim($x[1])] = ['reprovadas' => $lista];
        }

        return $out;
    }

    private function rodarOraculo(string $regra, string $notas, string $conselho): string
    {
        $cmd = ['python3', '-I', $this->oraculo . '/oraculo.py', '--regra', $regra, '--notas', $notas, '--conselho', $conselho];
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->oraculo);
        self::assertIsResource($proc);
        $saida = (string) stream_get_contents($pipes[1]);
        $erro = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($proc), $saida . $erro);

        return $saida;
    }

    /** @return array{0:array<string,mixed>,1:list<array<string,mixed>>} */
    private function regra18(): array
    {
        return [[
            'id' => 18, 'nome' => 'Regra 18', 'media_minima' => 6, 'frequencia_minima' => 75, 'usar_frequencia' => 0,
            'decimal_places' => 1, 'round_mode' => 'none', 'recuperacao_composicao' => 'maior_nota',
            'recuperacao_tipo' => 'final', 'periodos' => 3,
        ], [
            ['quando' => 'periodo', 'efeito' => 'maior_nota', 'nota_minima' => 6],
            ['quando' => 'final', 'efeito' => 'maior_nota', 'nota_minima' => 6],
        ]];
    }

    /** @return array{0:array<string,mixed>,1:list<array<string,mixed>>} */
    private function regraA(): array
    {
        return [[
            'id' => 9017, 'nome' => 'Regra A', 'media_minima' => 6, 'frequencia_minima' => 75, 'usar_frequencia' => 0,
            'decimal_places' => 1, 'round_mode' => 'none', 'recuperacao_composicao' => 'composicao',
            'recuperacao_tipo' => 'final', 'periodos' => 3,
        ], [
            ['quando' => 'periodo', 'efeito' => 'maior_nota', 'nota_minima' => 6],
            ['quando' => 'final', 'efeito' => 'composicao', 'nota_minima' => 6],
        ]];
    }

    /**
     * Linha do fechamento anual pelo mesmo método que a tela usa (montarLinhaPreview).
     *
     * @param array{0:array<string,mixed>,1:list<array<string,mixed>>} $regraERecs
     * @return array<string,mixed>
     */
    private function fechamento(array $regraERecs, string $csv, string $aluno, ?string $decisao): array
    {
        [$regra, $recs] = $regraERecs;
        $alunoId = preg_match('/\((\d+)\)/', $aluno, $mm) ? (int) $mm[1] : 9001;
        $motor = $this->getMockBuilder(ResultadoAcademicoService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['resolverRegra'])
            ->getMock();
        $motor->method('resolverRegra')->willReturn($regra);

        $ref = new \ReflectionClass(ResultadoHomologacaoService::class);
        $svc = $ref->newInstanceWithoutConstructor();
        $ref->getProperty('model')->setValue($svc, $this->createMock(ResultadoAcademico::class));
        $ref->getProperty('motor')->setValue($svc, $motor);
        $ref->getProperty('db')->setValue($svc, null);
        $ref->getProperty('snapshotPeriodoCache')->setValue($svc, ['77:2019:ano:0' => true]);
        $ref->getProperty('recuperacoesCache')->setValue($svc, [(int) $regra['id'] => $recs]);

        $componentes = [];
        $porAluno = [];
        $freqComp = [];
        $id = 1;
        foreach ($this->notasDoCsv($csv, $aluno, (int) $regra['periodos']) as $nome => $comp) {
            $componentes[] = ['id' => $id, 'nome' => $nome];
            if ($comp['aulas'] > 0) {
                $freqComp[$id] = ['aulas' => $comp['aulas'], 'faltas' => $comp['faltas']];
            }
            $porAluno[mb_strtolower($nome)] = [
                'materia_id' => $id,
                'media' => $comp['ma'],
                'recuperacao' => $comp['rf'],
                'periodos' => $comp['periodos'],
            ];
            $id++;
        }
        $conselho = $decisao === null
            ? ['sessao' => null, 'sessao_finalizada' => false, 'por_aluno' => []]
            : ['sessao' => ['id' => 1], 'sessao_finalizada' => true, 'por_aluno' => [$alunoId => $decisao]];

        return $ref->getMethod('montarLinhaPreview')->invoke(
            $svc,
            ['id' => $alunoId, 'nome' => $aluno],
            ['id' => 77, 'nome' => 'Turma de teste', 'matriz_curricular_id' => 0],
            2019,
            ['tipo' => 'ano', 'numero' => 0, 'label' => 'Ano letivo', 'inicio' => '2019-02-04', 'fim' => '2019-12-13'],
            ['componentes' => $componentes, 'por_aluno' => [$alunoId => $porAluno], 'nota_minima' => 6],
            [],
            $conselho,
            [],
            [],
            ['exigir_notas' => true, 'exigir_conselho' => false, 'exigir_frequencia' => false],
            true,
            $freqComp
        );
    }

    /** O aluno tem nota em todos os períodos de todas as matérias (não chegou nem saiu no meio do ano). */
    private function temOsPeriodos(string $csv, string $aluno, int $periodos): bool
    {
        $h = fopen($csv, 'r');
        $cab = fgetcsv($h, null, ',', '"', '');
        $porMateria = [];
        while (($row = fgetcsv($h, null, ',', '"', '')) !== false) {
            $r = array_combine($cab, $row);
            if ($r['aluno'] === $aluno && $r['periodo'] !== 'RF' && trim($r['AP'] . $r['PT'] . $r['TA']) !== '') {
                $porMateria[$r['componente']][$r['periodo']] = true;
            }
        }
        fclose($h);
        foreach ($porMateria as $p) {
            if (count($p) !== $periodos) {
                return false;
            }
        }

        return $porMateria !== [];
    }

    /**
     * MT de cada período = média ponderada dos instrumentos, com 1 casa (D1); MA = média das MT, como o boletim grava.
     *
     * @return array<string,array{ma:float,rf:?float,periodos:array<int,array{mt:float,rec:?float}>}>
     */
    private function notasDoCsv(string $csv, string $aluno, int $periodos): array
    {
        $h = fopen($csv, 'r');
        $cab = fgetcsv($h, null, ',', '"', '');
        $out = [];
        $num = static fn ($v) => $v === '' ? null : (float) str_replace(',', '.', $v);
        while (($row = fgetcsv($h, null, ',', '"', '')) !== false) {
            $r = array_combine($cab, $row);
            if ($r['aluno'] !== $aluno) {
                continue;
            }
            $comp = $r['componente'];
            $out[$comp] ??= ['ma' => null, 'rf' => null, 'periodos' => [], 'aulas' => 0, 'faltas' => 0];
            $out[$comp]['aulas'] += (int) ($num($r['aulas'] ?? '') ?? 0);
            $out[$comp]['faltas'] += (int) ($num($r['faltas'] ?? '') ?? 0);
            if ($r['periodo'] === 'RF') {
                $out[$comp]['rf'] = $num($r['REC']);
                continue;
            }
            // Composição do boletim de 2019 e da regra A: AP peso 3, PT peso 5, TA peso 2.
            $pesos = ['AP' => 3, 'PT' => 5, 'TA' => 2];
            $soma = 0.0;
            $peso = 0;
            foreach ($pesos as $inst => $pp) {
                if ($num($r[$inst]) !== null) {
                    $soma += $num($r[$inst]) * $pp;
                    $peso += $pp;
                }
            }
            self::assertGreaterThan(0, $peso, "$aluno · $comp");
            $out[$comp]['periodos'][(int) $r['periodo']] = ['mt' => round($soma / $peso, 1), 'rec' => $num($r['REC'])];
        }
        fclose($h);
        foreach ($out as $comp => $c) {
            self::assertCount($periodos, $c['periodos'], $comp);
            $out[$comp]['ma'] = array_sum(array_column($c['periodos'], 'mt')) / count($c['periodos']);
        }

        return $out;
    }
}
