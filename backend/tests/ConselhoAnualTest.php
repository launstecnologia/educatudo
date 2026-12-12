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
    protected function tearDown(): void
    {
        \App\Core\PadraoEduca::definir(null);
        parent::tearDown();
    }

    private string $oraculo;
    private string $fixtures;

    protected function setUp(): void
    {
        // Escopo do Item 2: o comportamento testado aqui é o do padrão Educa.
        \App\Core\PadraoEduca::definir(true);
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
        // Volta do Item 2 (decisão 19): o conselho de período é registro pedagógico e não muda nem o período.
        self::assertSame([], $ler->invoke($svc, 144, 2019, 'trimestre', 3)['por_aluno']);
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

    // ── Volta do Item 2 (parecer e OK do plano de 11/12/2026) ───────────────

    /**
     * Correção 1 (a): Fábio, 65,4% de frequência geral no ano. Abaixo dos 75% da LDB (art. 24, VI)
     * o conselho só mantém. Com a liberação da escola (A1), "Aprovado pelo Conselho" aparece,
     * marcado como contrário à lei e com o aviso.
     */
    public function testAbaixoDos75DaLeiSoMantem(): void
    {
        $fabio = $this->linhaDoAno(65.4, ['Física' => 'aprovado', 'Arte' => 'aprovado'], 'reprovado_frequencia');
        $d = CalculoResultadoService::decisoesDoConselhoDoAno($fabio);
        self::assertSame(['manter' => 'Manter: Reprovado por frequência'], $d['opcoes']);
        self::assertTrue($d['abaixo_da_lei']);
        self::assertSame([], $d['contraria_lei']);

        $liberada = $this->linhaDoAno(65.4, ['Física' => 'aprovado'], 'reprovado_frequencia', ['conselho_abaixo_ldb' => 1]);
        $l = CalculoResultadoService::decisoesDoConselhoDoAno($liberada);
        self::assertSame(['aprovado_conselho', 'manter'], array_keys($l['opcoes']));
        self::assertSame(['aprovado_conselho'], $l['contraria_lei']);
        self::assertStringContainsString('Contraria a LDB, art. 24, VI', $l['aviso']);

        // Pelos dois motivos (rendimento e frequência abaixo da lei), vale a regra da frequência.
        $dois = CalculoResultadoService::decisoesDoConselhoDoAno($this->linhaDoAno(70.0, ['Física' => 'reprovado_rendimento'], 'reprovado_rendimento'));
        self::assertSame(['manter'], array_keys($dois['opcoes']));
    }

    /** Correção 1: reprovado por rendimento: "Aprovado pelo Conselho" ou "Manter", que diz o resultado. Fora da fila, só manter. */
    public function testRendimentoOfereceAprovarOuManter(): void
    {
        $r = CalculoResultadoService::decisoesDoConselhoDoAno(
            $this->linhaDoAno(92.0, ['Língua Inglesa' => 'reprovado_rendimento', 'Arte' => 'aprovado'], 'reprovado_rendimento')
        );
        self::assertSame(['aprovado_conselho' => 'Aprovado pelo Conselho', 'manter' => 'Manter: Reprovado por rendimento'], $r['opcoes']);
        self::assertSame('', $r['aviso']);

        $fora = CalculoResultadoService::decisoesDoConselhoDoAno($this->linhaDoAno(92.0, ['Arte' => 'aprovado'], 'aprovado'));
        self::assertSame(['manter'], array_keys($fora['opcoes']));

        // O nome vem da regra da escola, não de texto fixo.
        $proprio = $this->linhaDoAno(92.0, ['Arte' => 'reprovado_rendimento'], 'reprovado_rendimento');
        $proprio['regra']['situacoes_json'] = json_encode(['reprovado_rendimento' => 'Retido por rendimento', 'aprovado_conselho' => 'Promovido pelo Conselho']);
        self::assertSame(
            ['aprovado_conselho' => 'Promovido pelo Conselho', 'manter' => 'Manter: Retido por rendimento'],
            CalculoResultadoService::decisoesDoConselhoDoAno($proprio)['opcoes']
        );
    }

    /**
     * Correção 1 (b) e decisão 20: entre 75% e o mínimo maior da escola, o conselho aprova sem a
     * liberação, e o fechamento aplica. Abaixo de 75%, o fechamento só aplica a aprovação marcada
     * como contrária à lei (liberação A1).
     */
    public function testEntre75EOMinimoDaEscolaOConselhoAprova(): void
    {
        $d = CalculoResultadoService::decisoesDoConselhoDoAno(
            $this->linhaDoAno(78.0, ['Física' => 'aprovado'], 'reprovado_frequencia', ['frequencia_minima' => 80])
        );
        self::assertSame(['aprovado_conselho', 'manter'], array_keys($d['opcoes']));
        self::assertSame([], $d['contraria_lei']);
        self::assertFalse($d['abaixo_da_lei']);

        [$regra, $recs] = $this->regraA();
        $regra['usar_frequencia'] = 1;
        $regra['frequencia_minima'] = 80;
        $sondas = $this->oraculo . '/sondas.csv';
        self::assertSame('reprovado_rendimento', $this->fechamento([$regra, $recs], $sondas, 'S07 Conselho aprova', null, 78.0)['situacao']);
        // Só a frequência abaixo do mínimo da escola (todas as matérias aprovadas): o conselho também aprova.
        self::assertSame('reprovado_frequencia', $this->fechamento([$regra, $recs], $sondas, 'S01 Controle', null, 78.0)['situacao']);
        self::assertSame('aprovado_conselho', $this->fechamento([$regra, $recs], $sondas, 'S01 Controle', 'aprovado_conselho', 78.0)['situacao']);
        self::assertSame('aprovado_conselho', $this->fechamento([$regra, $recs], $sondas, 'S07 Conselho aprova', 'aprovado_conselho', 78.0)['situacao']);
        self::assertNotSame('aprovado_conselho', $this->fechamento([$regra, $recs], $sondas, 'S07 Conselho aprova', 'aprovado_conselho', 70.0)['situacao']);
        self::assertSame('aprovado_conselho', $this->fechamento([$regra, $recs], $sondas, 'S07 Conselho aprova', 'aprovado_conselho', 70.0, true)['situacao']);
    }

    /**
     * Ajuste 2: o trinco dos 75% olha a frequência geral. Reprovar por falta numa matéria é regra
     * da escola: com 82% no geral e 70% na matéria, o conselho aprova sem o aviso da LDB.
     */
    public function testFaltaNumaMateriaEhRegraDaEscola(): void
    {
        $d = CalculoResultadoService::decisoesDoConselhoDoAno(
            $this->linhaDoAno(82.0, ['Física' => 'reprovado_frequencia', 'Arte' => 'aprovado'], 'reprovado_frequencia')
        );
        self::assertSame(['aprovado_conselho', 'manter'], array_keys($d['opcoes']));
        self::assertSame('', $d['aviso']);

        $e = CalculoResultadoService::aplicarDecisaoConselho(['Física' => 'reprovado_frequencia', 'Arte' => 'aprovado'], 'aprovado_conselho', true);
        self::assertSame(['Física' => 'aprovado_conselho', 'Arte' => 'aprovado'], $e['componentes']);
        self::assertSame('aprovado_conselho', $e['resultado']);
    }

    /**
     * Correção 1: o servidor recusa a decisão fora da lista, mesmo vinda de formulário forjado.
     * O conselho de período não registra decisão de resultado (decisão 19). Com a liberação, a
     * aprovação abaixo de 75% é gravada com a marca contraria_lei.
     */
    public function testServidorRecusaDecisaoForaDaLista(): void
    {
        $gravadas = [];
        $model = $this->createMock(ConselhoSessao::class);
        $model->method('findById')->willReturnCallback(static fn (int $id) => [
            'id' => $id, 'turma_id' => 145, 'ano_letivo' => 2019, 'bimestre' => $id === 647 ? 3 : 0, 'status' => 'em_andamento',
        ]);
        $model->method('alunoDaTurma')->willReturn(['id' => 6727, 'nome' => 'Fábio']);
        $model->method('colunaExiste')->willReturn(true);
        $model->method('inserirDeliberacao')->willReturnCallback(static function (array $d) use (&$gravadas): int {
            $gravadas[] = $d;

            return count($gravadas);
        });
        $linha = $this->linhaDoAno(65.4, ['Física' => 'aprovado'], 'reprovado_frequencia');
        $svc = $this->conselhoComLinha($model, $linha);

        foreach (['aprovado_conselho', 'aprovado', 'recuperacao', 'transferido', 'retido', 'qualquer'] as $forjada) {
            $r = $svc->deliberar(651, ['aluno_id' => 6727, 'resultado_decisao' => $forjada, 'justificativa' => 'x'], 1);
            self::assertFalse($r['success'], $forjada);
        }
        self::assertTrue($svc->deliberar(651, ['aluno_id' => 6727, 'resultado_decisao' => 'manter', 'justificativa' => 'x'], 1)['success']);
        self::assertSame(0, $gravadas[0]['contraria_lei']);

        $periodo = $svc->deliberar(647, ['aluno_id' => 6727, 'resultado_decisao' => 'manter', 'justificativa' => 'x'], 1);
        self::assertFalse($periodo['success']);
        self::assertStringContainsString('registro pedagógico', $periodo['error']);

        $liberada = $this->conselhoComLinha($model, $this->linhaDoAno(65.4, ['Física' => 'aprovado'], 'reprovado_frequencia', ['conselho_abaixo_ldb' => 1]));
        self::assertFalse($liberada->deliberar(651, ['aluno_id' => 6727, 'resultado_decisao' => 'aprovado_conselho', 'justificativa' => ' '], 1)['success']);
        self::assertTrue($liberada->deliberar(651, ['aluno_id' => 6727, 'resultado_decisao' => 'aprovado_conselho', 'justificativa' => 'Laudo médico'], 1)['success']);
        self::assertSame(1, $gravadas[1]['contraria_lei']);
        self::assertCount(2, $gravadas);
    }

    /**
     * Decisão 20 (A1): ligar a liberação na Regra de Aprovação exige o motivo, que fica na versão
     * da regra (o log de quem ligou, quando e por quê).
     */
    public function testLiberacaoNaRegraExigeMotivo(): void
    {
        $ref = new \ReflectionClass(\App\Modulos\RegrasAcademicas\Services\RegraAcademicaService::class);
        $validar = $ref->getMethod('validarLiberacaoDoConselho');
        self::assertNull($validar->invoke(null, ['conselho_abaixo_ldb' => 0], []));
        self::assertStringContainsString('motivo', (string) $validar->invoke(null, ['conselho_abaixo_ldb' => 1, 'conselho_abaixo_ldb_motivo' => ''], []));
        self::assertNull($validar->invoke(null, ['conselho_abaixo_ldb' => 1, 'conselho_abaixo_ldb_motivo' => 'Aluno em tratamento'], []));
        self::assertNull($validar->invoke(null, ['conselho_abaixo_ldb' => 1, 'conselho_abaixo_ldb_motivo' => ''], ['conselho_abaixo_ldb' => 1, 'conselho_abaixo_ldb_motivo' => 'já ligada']));
    }

    /**
     * Ajuste 1: no fechamento de período não existe "Reprovado". O nome é "Abaixo da média no
     * período" ou "Frequência abaixo do mínimo no período". No ano, os nomes continuam.
     */
    public function testNoPeriodoNaoHaReprovado(): void
    {
        $regra = ['situacoes_json' => null];
        self::assertSame('Abaixo da média no período', ResultadoHomologacaoService::rotuloDoResultado('reprovado_rendimento', 'Reprovado por rendimento', 'trimestre', 3, $regra));
        self::assertSame('Abaixo da média no período', ResultadoHomologacaoService::rotuloDoResultado('retido', 'Retido', 'bimestre', 2, $regra));
        self::assertSame('Frequência abaixo do mínimo no período', ResultadoHomologacaoService::rotuloDoResultado('reprovado_frequencia', 'Reprovado por frequência', 'semestre', 1, $regra));
        // Decisão 23: no período, as telas internas dizem se o aluno atingiu a média.
        self::assertSame('Atingiu a média no período', ResultadoHomologacaoService::rotuloDoResultado('aprovado', 'Aprovado', 'trimestre', 3, $regra));
        self::assertSame('Atingiu a média após recuperação', ResultadoHomologacaoService::rotuloDoResultado('aprovado_recuperacao', 'Aprovado após recuperação', 'bimestre', 1, $regra));
        self::assertSame('Aprovado', ResultadoHomologacaoService::rotuloDoResultado('aprovado', 'Aprovado', 'ano', 0, $regra));
        // Conferência na tela (11/12, Kamila, 145, 3º trimestre): a recuperação do período feita e a
        // nota ainda abaixo ("segue_periodo", "Recuperação concluída") é o mesmo "abaixo da média".
        self::assertSame('Abaixo da média no período', ResultadoHomologacaoService::rotuloDoResultado('segue_periodo', 'Recuperação concluída', 'trimestre', 3, $regra));
        self::assertSame('Recuperação encerrada', ResultadoHomologacaoService::rotuloDoResultado('segue_periodo', 'Recuperação encerrada', 'trimestre', 3, ['situacoes_json' => json_encode(['segue_periodo' => 'Recuperação encerrada'])]), 'o nome próprio da escola fica');
        self::assertSame('Reprovado por rendimento', ResultadoHomologacaoService::rotuloDoResultado('reprovado_rendimento', 'Reprovado por rendimento', 'ano', 0, $regra));
        self::assertSame('Aprovado pelo Conselho', ResultadoHomologacaoService::rotuloDoResultado('aprovado_conselho', 'Aprovado pelo Conselho', 'ano', 0, $regra));

        // A linha do fechamento do período, pelo mesmo método da tela: nota abaixo e frequência abaixo.
        // O caminho da 1ª A de 2025 (121) na produção: o período reaberto mantém a situação gravada
        // (123 matérias "reprovado_rendimento" no 2º trimestre) e hoje mostra "Reprovado por rendimento".
        [$regraA, $recs] = $this->regraA();
        $regraA['usar_frequencia'] = 1;
        $nota = $this->fechamentoDoPeriodo([$regraA, $recs], 4.0, 90.0, 'reprovado_rendimento', 'Reprovado por rendimento');
        self::assertSame('reprovado_rendimento', $nota['situacao']);
        self::assertSame('Abaixo da média no período', $nota['rotulo']);
        foreach ($nota['componentes'] as $c) {
            self::assertStringNotContainsString('Reprovado', (string) ($c['rotulo'] ?? ''));
        }
        $falta = $this->fechamentoDoPeriodo([$regraA, $recs], 8.0, 60.0, 'reprovado_frequencia', 'Reprovado por frequência');
        self::assertSame('Frequência abaixo do mínimo no período', $falta['rotulo']);
    }

    /**
     * Defeito 1 (parecer da volta, 11/12): no 3º trimestre da 145, em aberto, o cartão dizia 1 e a
     * lista tinha 4 "Abaixo da média no período" (segue_periodo e reprovado) e 1 por frequência.
     * O cartão conta pelo mesmo grupo que dá o nome da linha, no período aberto, no reaberto e no ano.
     */
    public function testCartaoContaAsMesmasLinhasDoPeriodo(): void
    {
        $linhas145 = ['segue_periodo', 'segue_periodo', 'reprovado_rendimento', 'segue_periodo', 'reprovado_frequencia', 'aprovado', 'aprovado_recuperacao'];
        foreach ([['trimestre', 3], ['bimestre', 2], ['semestre', 1]] as [$tipo, $n]) {
            $cartoes = ['aprovados' => 0, 'aprovados_recuperacao' => 0, 'reprovados' => 0, 'frequencia_periodo' => 0];
            $nomes = [];
            foreach ($linhas145 as $codigo) {
                $cartoes[ResultadoHomologacaoService::grupoDoResumo($codigo, $tipo, $n)]++;
                $nome = ResultadoHomologacaoService::rotuloDoResultado($codigo, $codigo, $tipo, $n, ['situacoes_json' => null]);
                $nomes[$nome] = ($nomes[$nome] ?? 0) + 1;
            }
            self::assertSame(4, $cartoes['reprovados'], $tipo);
            self::assertSame($nomes['Abaixo da média no período'], $cartoes['reprovados'], 'o cartão é a contagem das linhas');
            self::assertSame($nomes['Frequência abaixo do mínimo no período'], $cartoes['frequencia_periodo']);
            // Defeito 8 (volta 5): cada nome tem o seu cartão.
            self::assertSame($nomes['Atingiu a média no período'], $cartoes['aprovados']);
            self::assertSame($nomes['Atingiu a média após recuperação'], $cartoes['aprovados_recuperacao']);
        }
        // No ano, os grupos continuam como estavam.
        self::assertSame('outros', ResultadoHomologacaoService::grupoDoResumo('segue_periodo'));
        self::assertSame('reprovados', ResultadoHomologacaoService::grupoDoResumo('reprovado_frequencia', 'ano', 0));
        self::assertSame('recuperacao', ResultadoHomologacaoService::grupoDoResumo('recuperacao', 'trimestre', 3), 'recuperação pendente segue travando a homologação');
    }

    /**
     * Defeito 2: Gabriel Fernando (121, 2º trimestre de 2025, reaberto) tinha "aprovado_conselho"
     * gravado pelo conselho de período. Decisão 19: o conselho de período não muda o período; o
     * reaberto mostra o calculado, e a decisão antiga é só registro, sem efeito.
     * Cenário (b): bimestre, com a nota acima da média (o calculado é "Atingiu a média").
     */
    public function testConselhoGravadoNoPeriodoNaoDecideOPeriodo(): void
    {
        [$regraA, $recs] = $this->regraA();
        // Nota do período abaixo da média (as células do período não trazem os outros períodos).
        $calculado = $this->fechamentoDoPeriodo([$regraA, $recs], 4.0, 90.0, '', '', false);
        $gabriel = $this->fechamentoDoPeriodo([$regraA, $recs], 4.0, 90.0, 'aprovado_conselho', 'Aprovado pelo Conselho', false);
        self::assertNotSame('aprovado_conselho', $gabriel['situacao']);
        self::assertSame($calculado['situacao'], $gabriel['situacao'], 'o nome vem do cálculo, não da situação gravada');
        self::assertSame($calculado['rotulo'], $gabriel['rotulo']);
        self::assertStringNotContainsString('Conselho', $gabriel['rotulo']);
        self::assertContains('Registro anterior: sem efeito no resultado (Aprovado pelo Conselho)', $gabriel['avisos']);

        $acima = $this->fechamentoDoPeriodo([$regraA, $recs], 8.0, 90.0, 'aprovado_conselho', 'Aprovado pelo Conselho', false, ['tipo' => 'bimestre', 'numero' => 2]);
        self::assertSame('Atingiu a média no período', $acima['rotulo']);
        // A situação gravada que não é do conselho continua valendo no reaberto (caminho da 121).
        $gravada = $this->fechamentoDoPeriodo([$regraA, $recs], 4.0, 90.0, 'reprovado_rendimento', 'Reprovado por rendimento', false);
        self::assertSame('reprovado_rendimento', $gravada['situacao']);
    }

    /**
     * Defeito 5 (parecer da volta 2, 11/12): Mariana Beatriz (121, 2º trimestre de 2025, DS) tinha
     * "reprovado_rendimento" gravado no período reaberto e aparecia "Abaixo da média no período",
     * dentro do cartão. Decisão 10: a matrícula que saiu tem a situação da saída em qualquer período,
     * antes da situação gravada, e fica fora dos cartões de nota e de frequência (como fica do total).
     * Cenário (b): uma transferida (TR) num bimestre.
     */
    public function testMatriculaQueSaiuTemASituacaoDaSaidaNoPeriodo(): void
    {
        [$regraA, $recs] = $this->regraA();
        $mariana = $this->fechamentoDoPeriodo([$regraA, $recs], 4.0, 95.5, 'reprovado_rendimento', 'Reprovado por rendimento', false, ['tipo' => 'trimestre', 'numero' => 2], 'desistencia');
        self::assertSame('desistente', $mariana['situacao']);
        self::assertStringStartsWith('Desistente', $mariana['rotulo'], 'o nome da situação da regra (hoje "Desistente/Cancelado")');
        self::assertStringNotContainsString('média', $mariana['rotulo']);
        self::assertSame('outros', ResultadoHomologacaoService::grupoDoResumo($mariana['situacao'], 'trimestre', 2), 'fora dos cartões de nota e de frequência');

        $tr = $this->fechamentoDoPeriodo([$regraA, $recs], 8.0, 90.0, 'aprovado', 'Aprovado', false, ['tipo' => 'bimestre', 'numero' => 3], 'transferencia');
        self::assertSame('transferido', $tr['situacao']);
        self::assertSame('outros', ResultadoHomologacaoService::grupoDoResumo($tr['situacao'], 'bimestre', 3));
    }

    /**
     * Defeito 7 (decisão 10): na 145, 3º trimestre de 2019, o 6782 (FA) aparecia "Falecido" com
     * "Incompletas" na coluna Notas. A matrícula que saiu mostra a saída e não tem pendência de notas.
     * (b) DS num trimestre e TR num bimestre reaberto.
     */
    public function testColunaNotasDeQuemSaiuMostraASaida(): void
    {
        [$regraA, $recs] = $this->regraA();
        $fa = $this->fechamentoDoPeriodo([$regraA, $recs], 0.0, 80.0, '', '', false, ['tipo' => 'trimestre', 'numero' => 3], 'falecimento');
        self::assertSame('falecido', $fa['situacao']);
        self::assertSame('Falecido', $fa['notas_saida']);
        self::assertNotContains('notas', $fa['pendencias_criticas'] ?? []);

        $mariana = $this->fechamentoDoPeriodo([$regraA, $recs], 4.0, 95.5, 'reprovado_rendimento', 'Reprovado por rendimento', false, ['tipo' => 'trimestre', 'numero' => 2], 'desistencia');
        self::assertSame('Deixou de frequentar', $mariana['notas_saida']);
        self::assertNotContains('notas', $mariana['pendencias_criticas'] ?? []);

        $tr = $this->fechamentoDoPeriodo([$regraA, $recs], 8.0, 90.0, 'aprovado', 'Aprovado', false, ['tipo' => 'bimestre', 'numero' => 3], 'transferencia');
        self::assertSame('Transferido', $tr['notas_saida']);
        self::assertNotContains('notas', $tr['pendencias_criticas'] ?? []);

        $quemFica = $this->fechamentoDoPeriodo([$regraA, $recs], 8.0, 90.0, '', '', false, ['tipo' => 'bimestre', 'numero' => 3]);
        self::assertNull($quemFica['notas_saida']);
    }

    /**
     * Escopo do Item 2: escola sem o padrão Educa. A coluna "Notas" de quem saiu fica como era
     * (sem o nome da saída), a matéria herda a frequência da linha e "aprovado" mantém o nome.
     */
    public function testEscolaAntigaFechamentoDoPeriodoComoEra(): void
    {
        \App\Core\PadraoEduca::definir(false);
        [$regraA, $recs] = $this->regraA();
        $fa = $this->fechamentoDoPeriodo([$regraA, $recs], 0.0, 80.0, '', '', false, ['tipo' => 'trimestre', 'numero' => 3], 'falecimento');
        self::assertNull($fa['notas_saida']);

        $aprovado = $this->fechamentoDoPeriodo([$regraA, $recs], 8.0, 90.0, '', '', false, ['tipo' => 'bimestre', 'numero' => 3]);
        self::assertSame('Aprovado', $aprovado['componentes'][0]['rotulo']);

        $regraA['usar_frequencia'] = 1;
        $fabio = $this->fechamentoDoPeriodo([$regraA, $recs], 7.45, 65.4, '', '', false);
        self::assertSame('Frequência abaixo do mínimo no período', $fabio['componentes'][0]['rotulo'], 'sem o padrão: a matéria herda a frequência da linha');
    }

    /**
     * Na mesma tela (145, 3º trimestre): todas as matérias do Fábio apareciam "Frequência abaixo do
     * mínimo no período", inclusive Matemática com 7,45. A matéria mostra o status dela; a frequência
     * geral fica na linha, como no ano. Com a regra que reprova por matéria, vale a frequência da matéria.
     */
    public function testMateriaNoPeriodoNaoHerdaAFrequenciaDaLinha(): void
    {
        [$regraA, $recs] = $this->regraA();
        $regraA['usar_frequencia'] = 1;
        $fabio = $this->fechamentoDoPeriodo([$regraA, $recs], 7.45, 65.4, '', '', false);
        self::assertSame('Frequência abaixo do mínimo no período', $fabio['rotulo']);
        self::assertSame('Atingiu a média no período', $fabio['componentes'][0]['rotulo']);
    }

    /**
     * Ajuste 3: as decisões antigas fora da lista ("Transferido", "Aprovado", "Recuperação") ficam
     * gravadas, sem efeito no fechamento, e aparecem como registro anterior ao Item 2.
     */
    public function testDecisaoAntigaForaDaListaNaoTemEfeito(): void
    {
        [$regra, $recs] = $this->regraA();
        $sondas = $this->oraculo . '/sondas.csv';
        $sem = $this->fechamento([$regra, $recs], $sondas, 'S07 Conselho aprova', null);
        foreach (['transferido', 'aprovado', 'recuperacao'] as $antiga) {
            $com = $this->fechamento([$regra, $recs], $sondas, 'S07 Conselho aprova', $antiga);
            self::assertSame($sem['situacao'], $com['situacao'], $antiga);
            self::assertSame('Registro anterior ao Item 2, sem efeito', ConselhoService::rotuloDaDecisao($antiga, ConselhoService::PERIODO_ANO));
        }
        self::assertSame('Aprovado pelo Conselho', ConselhoService::rotuloDaDecisao('aprovado_conselho', ConselhoService::PERIODO_ANO));
        self::assertSame('Manter resultado preliminar', ConselhoService::rotuloDaDecisao('manter', ConselhoService::PERIODO_ANO));
        self::assertSame('Registro anterior: sem efeito no resultado', ConselhoService::rotuloDaDecisao('aprovado_conselho', 3));
    }

    /**
     * Correção 2 (decisão 22): retificar uma turma homologada antes do Item 2 traz as decisões do
     * último conselho de período para o conselho do ano, igual à migração. Emanuel e Kevin
     * continuam "Aprovado pelo Conselho", a Lívia "Retido" e a Flávia fica na fila sem decisão.
     */
    public function testRetificarTurmaHomologadaTrazOConselhoDoPeriodo(): void
    {
        $semear = static function (PDO $pdo, bool $homologada): void {
            if ($homologada) {
                $pdo->exec("INSERT INTO resultado_academico(aluno_id, turma_id, periodo_tipo, status) VALUES (6744, 144, 'ano', 'homologado')");
            }
            // Decisões do conselho #645 (1ª Série A, 3º trimestre de 2019), copiadas da produção por SELECT.
            $pdo->exec("INSERT INTO conselho_sessoes(id, turma_id, ano_letivo, bimestre, status, data_reuniao, pauta, criado_por) VALUES
                  (645, 144, 2019, 3, 'em_andamento', '2019-12-16', NULL, 1);
                INSERT INTO conselho_deliberacoes(sessao_id, aluno_id, materia_id, resultado_anterior, resultado_decisao, justificativa, registrado_por) VALUES
                  (645, 6741, NULL, 'recuperacao', 'manter', 'j1', 1),
                  (645, 6741, NULL, 'recuperacao', 'aprovado_conselho', 'j2', 1),
                  (645, 6741, NULL, 'recuperacao', 'aprovado_conselho', 'j3', 1),
                  (645, 6741, NULL, 'recuperacao', 'manter', 'j4', 1),
                  (645, 6744, NULL, 'recuperacao', 'aprovado_conselho', 'j5', 1),
                  (645, 6750, NULL, 'recuperacao', 'aprovado_conselho', 'j6', 1),
                  (645, 6751, NULL, 'recuperacao', 'retido', 'j7', 1),
                  (645, 6755, NULL, 'recuperacao', 'manter', 'j8', 1);");
        };
        $pdo = $this->bancoDoConselho();
        $semear($pdo, true);
        $db = $this->banco($pdo);
        $modelo = (new \ReflectionClass(ConselhoSessao::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(ConselhoSessao::class, 'db'))->setValue($modelo, $db);
        $svc = $this->conselho($modelo, $db);

        $r = $svc->copiarConselhoDoUltimoPeriodo(144, 2019, 1);
        self::assertTrue($r['copiou']);
        self::assertStringContainsString('foi homologada antes do conselho do ano', $r['aviso']);
        self::assertStringContainsString('Confira antes de homologar de novo', $r['aviso']);

        $ler = new \ReflectionMethod(ResultadoHomologacaoService::class, 'conselhoDaTurma');
        $ano = $ler->invoke($this->homologacao($db), 144, 2019, 'ano', 0)['por_aluno'];
        self::assertSame('aprovado_conselho', $ano[6744], 'Emanuel');
        self::assertSame('aprovado_conselho', $ano[6750], 'Kevin');
        self::assertSame('retido', $ano[6751], 'Lívia');
        self::assertArrayNotHasKey(6745, $ano, 'Flávia: na fila do ano, sem deliberação.');
        self::assertFalse($svc->copiarConselhoDoUltimoPeriodo(144, 2019, 1)['copiou'], 'Não duplica.');
        self::assertStringContainsString('foi homologada antes do conselho do ano', $svc->avisoDaCopia(['pauta' => $r['pauta']], 2019));

        // A mesma cópia que a migração faz numa turma aberta.
        $outra = $this->bancoDoConselho();
        $semear($outra, false);
        $sql = (string) file_get_contents(dirname(__DIR__) . '/database/migrations/2026_12_14_item2_conselho_anual.sql');
        foreach (array_filter(array_map('trim', explode(';', preg_replace('/^--.*$/m', '', $sql)))) as $stmt) {
            $outra->exec($stmt);
        }
        $q = "SELECT d.aluno_id, d.resultado_decisao, d.justificativa FROM conselho_deliberacoes d
              JOIN conselho_sessoes s ON s.id = d.sessao_id WHERE s.bimestre = 0 ORDER BY d.id";
        self::assertSame($outra->query($q)->fetchAll(PDO::FETCH_ASSOC), $pdo->query($q)->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Correção 2: a retificação do resultado do ano chama a cópia; a de um período, não. */
    public function testRetificacaoDoAnoChamaACopia(): void
    {
        $chamadas = [];
        $copia = static function (int $turma, int $ano) use (&$chamadas): array {
            $chamadas[] = [$turma, $ano];

            return ['copiou' => true, 'aviso' => 'Esta turma foi homologada antes do conselho do ano.', 'pauta' => 'x'];
        };
        self::assertSame('Esta turma foi homologada antes do conselho do ano.', \App\Modulos\Fechamento\Services\FechamentoService::conselhoNaRetificacao(144, 2019, 'ano', 0, $copia));
        self::assertNull(\App\Modulos\Fechamento\Services\FechamentoService::conselhoNaRetificacao(144, 2019, 'trimestre', 3, $copia));
        self::assertSame([[144, 2019]], $chamadas);
    }

    /** Correção 3: turma homologada aparece "Homologada" na lista do ano, sem pendências e sem "Iniciar". */
    public function testTurmaHomologadaApareceHomologadaNaLista(): void
    {
        $model = $this->createMock(ConselhoSessao::class);
        $model->method('listarPainel')->willReturn([
            ['turma_id' => 144, 'sessao_id' => null, 'status' => null],
            ['turma_id' => 145, 'sessao_id' => 651, 'status' => 'em_andamento'],
        ]);
        $svc = $this->getMockBuilder(ConselhoService::class)->disableOriginalConstructor()
            ->onlyMethods(['turmaHomologada', 'contarPendencias'])->getMock();
        $svc->method('turmaHomologada')->willReturnCallback(static fn (int $t): bool => $t === 144);
        $svc->method('contarPendencias')->willReturn(['total' => 1, 'diarios' => 0, 'notas' => 0, 'frequencia' => 1]);
        (new \ReflectionProperty(ConselhoService::class, 'model'))->setValue($svc, $model);

        $ano = $svc->painel(2019, ConselhoService::PERIODO_ANO);
        self::assertSame('homologada', $ano[0]['status_exibicao']);
        self::assertSame(0, $ano[0]['pendencias']['total']);
        self::assertSame('em_andamento', $ano[1]['status_exibicao']);
        self::assertSame(1, $ano[1]['pendencias']['total']);
        self::assertSame('Homologada: o resultado do ano só muda por retificação', ConselhoService::statusLabel('homologada'));
        self::assertFalse(ConselhoService::podeIniciar($ano[0]));

        $periodo = $svc->painel(2019, 3);
        self::assertSame('nao_iniciado', $periodo[0]['status_exibicao'], 'O conselho de período é registro pedagógico: a homologação não o fecha.');
    }

    // ── Apoio ──────────────────────────────────────────────────────────────

    /**
     * Linha do fechamento anual mínima para as decisões do conselho.
     *
     * @param array<string,string> $componentes matéria => situação antes do conselho
     * @param array<string,mixed> $regra
     * @return array<string,mixed>
     */
    private function linhaDoAno(float $frequencia, array $componentes, string $situacao, array $regra = []): array
    {
        $comps = [];
        foreach ($componentes as $nome => $codigo) {
            $comps[] = ['materia_nome' => $nome, 'situacao' => $codigo, 'situacao_antes_conselho' => $codigo];
        }

        return [
            'aluno' => ['id' => 6727],
            'regra' => $regra + ['frequencia_minima' => 75, 'usar_frequencia' => 1],
            'frequencia' => ['percentual' => $frequencia],
            'componentes' => $comps,
            'situacao' => $situacao,
        ];
    }

    /** ConselhoService com a linha do fechamento anual do aluno já dada (o resto é o código real). */
    private function conselhoComLinha(ConselhoSessao $model, array $linha): ConselhoService
    {
        $svc = $this->getMockBuilder(ConselhoService::class)->disableOriginalConstructor()
            ->onlyMethods(['turmaHomologada', 'linhaDoAnoDoAluno'])->getMock();
        $svc->method('turmaHomologada')->willReturn(false);
        $svc->method('linhaDoAnoDoAluno')->willReturn($linha);
        (new \ReflectionProperty(ConselhoService::class, 'model'))->setValue($svc, $model);

        return $svc;
    }

    /**
     * Linha do fechamento do 3º trimestre pelo mesmo método da tela, com uma matéria e a frequência dada.
     *
     * @param array{0:array<string,mixed>,1:list<array<string,mixed>>} $regraERecs
     * @return array<string,mixed>
     */
    private function fechamentoDoPeriodo(array $regraERecs, float $media, float $frequencia, string $gravada, string $rotuloGravado, bool $comPeriodos = true, array $periodo = [], ?string $motivoSaida = null): array
    {
        $periodo += ['tipo' => 'trimestre', 'numero' => 3];
        $cel = ['materia_id' => 1, 'media' => $media, 'recuperacao' => null];
        if ($comPeriodos) {
            $cel['periodos'] = [1 => ['mt' => $media, 'rec' => null], 2 => ['mt' => $media, 'rec' => null], 3 => ['mt' => $media, 'rec' => null]];
        }
        [$regra, $recs] = $regraERecs;
        $motor = $this->getMockBuilder(ResultadoAcademicoService::class)->disableOriginalConstructor()->onlyMethods(['resolverRegra'])->getMock();
        $motor->method('resolverRegra')->willReturn($regra);
        $ref = new \ReflectionClass(ResultadoHomologacaoService::class);
        $svc = $ref->newInstanceWithoutConstructor();
        $ref->getProperty('model')->setValue($svc, $this->createMock(ResultadoAcademico::class));
        $ref->getProperty('motor')->setValue($svc, $motor);
        $ref->getProperty('db')->setValue($svc, null);
        $ref->getProperty('snapshotPeriodoCache')->setValue($svc, ['77:2019:trimestre:3' => true]);
        $ref->getProperty('recuperacoesCache')->setValue($svc, [(int) $regra['id'] => $recs]);
        if ($motivoSaida !== null) {
            $ref->getProperty('saidasPorTurma')->setValue($svc, [77 => [9001 => ['motivo' => $motivoSaida]]]);
        }

        return $ref->getMethod('montarLinhaPreview')->invoke(
            $svc,
            ['id' => 9001, 'nome' => 'Aluno'] + ($motivoSaida !== null ? ['transferido' => 1] : []),
            ['id' => 77, 'nome' => 'Turma de teste', 'matriz_curricular_id' => 0],
            2019,
            ['tipo' => $periodo['tipo'], 'numero' => $periodo['numero'], 'label' => 'Período', 'inicio' => '2019-09-01', 'fim' => '2019-12-13'],
            ['componentes' => [['id' => 1, 'nome' => 'Física']], 'por_aluno' => [9001 => ['física' => $cel]], 'nota_minima' => 6],
            [9001 => ['percentual' => $frequencia, 'faltas' => 0, 'total_aulas' => 0]],
            ['sessao' => null, 'sessao_finalizada' => false, 'por_aluno' => []],
            $gravada === '' ? [] : [9001 => ['id' => 1, 'status' => 'reaberto', 'versao' => 1, 'situacao' => $gravada, 'rotulo' => $rotuloGravado, 'media_final' => $media]],
            [],
            ['exigir_notas' => true, 'exigir_conselho' => false, 'exigir_frequencia' => false],
            true,
            []
        );
    }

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
    private function fechamento(array $regraERecs, string $csv, string $aluno, ?string $decisao, ?float $frequencia = null, bool $contrariaLei = false): array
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
            : ['sessao' => ['id' => 1], 'sessao_finalizada' => true, 'por_aluno' => [$alunoId => $decisao],
                'contraria_lei' => $contrariaLei ? [$alunoId => true] : []];
        $freqs = $frequencia === null ? [] : [$alunoId => ['percentual' => $frequencia, 'faltas' => 0, 'total_aulas' => 0]];

        return $ref->getMethod('montarLinhaPreview')->invoke(
            $svc,
            ['id' => $alunoId, 'nome' => $aluno],
            ['id' => 77, 'nome' => 'Turma de teste', 'matriz_curricular_id' => 0],
            2019,
            ['tipo' => 'ano', 'numero' => 0, 'label' => 'Ano letivo', 'inicio' => '2019-02-04', 'fim' => '2019-12-13'],
            ['componentes' => $componentes, 'por_aluno' => [$alunoId => $porAluno], 'nota_minima' => 6],
            $freqs,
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
