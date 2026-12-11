<?php

namespace Tests;

use App\Core\Database;
use App\Dominio\Pessoas\Services\SituacaoNaTurma;
use App\Modulos\ConselhoClasse\Models\ConselhoSessao;
use App\Modulos\Conformidade\Services\PendencyService;
use App\Modulos\Presenca\Services\FrequenciaDeOrigem;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Item 7, volta do parecer de 11/12 (decisão 18 e correções 1 a 4).
 *
 * (1) Saída antiga sem motivo não vira TR: o motivo vem do gravado, depois da situação já
 *     registrada (resultado do ano, histórico do aluno, status), e sem nada é "—" com pendência.
 * (2) A pendência da origem fecha só com a origem completa e diz quantas matérias faltam.
 * (3) Um campo só de motivo no Inativar; o reason antigo é derivado dele.
 * (4) No fechamento e no conselho, a saída vale pela data só em turma não homologada; a tela
 *     não grava saída sem motivo.
 *
 * Cenário (a): o 1º A 2025 do Colégio Educa (turma 121, reaberta; 122 homologada), com a Mariana
 * (6048: saída 15/09, matrícula ainda "ativa", resultado do ano "desistente") e o aluno 6781 de
 * 2019 (16 matérias, origem em Arte e Matemática). Cenário (b): Escola Modelo (trimestral,
 * 16 aulas por trimestre), outros anos e outros motivos.
 */
class EntradaSaidaVoltaTest extends TestCase
{
    // ── Banco de teste ──────────────────────────────────────────────────────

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
                return false;
            }

            return $run($sql, $params)->fetch(PDO::FETCH_ASSOC);
        });
        $db->method('fetchAll')->willReturnCallback(static function ($sql, $params = []) use ($run) {
            if (str_starts_with(trim($sql), 'SHOW')) {
                return [];
            }

            return $run($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
        });
        $db->method('query')->willReturnCallback(static fn ($sql, $params = []) => $run($sql, $params));

        return $db;
    }

    /** 1º A 2025 (121, reaberta) e 1º B 2025 (122, homologada), como em produção. */
    private function turmasDe2025(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec("CREATE TABLE turmas(id INTEGER, nome TEXT, ano_letivo INTEGER);
            CREATE TABLE alunos(id INTEGER, nome TEXT, ra TEXT, ativo INTEGER, foto_url TEXT, turma_id INTEGER);
            CREATE TABLE matricula(id INTEGER, aluno_id INTEGER, turma_id INTEGER, ano_letivo_id INTEGER, data_entrada TEXT, data_saida TEXT, status TEXT, motivo_saida TEXT);
            CREATE TABLE resultado_academico(id INTEGER, aluno_id INTEGER, turma_id INTEGER, periodo_tipo TEXT, situacao TEXT, status TEXT);
            CREATE TABLE alunos_historico_status(id INTEGER, student_id INTEGER, old_status TEXT, new_status TEXT, reason TEXT);
            INSERT INTO turmas VALUES (121, '1º A', 2025), (122, '1º B', 2025);
            INSERT INTO alunos VALUES
              (6001, 'André Miguel', '1', 1, NULL, 121),
              (6047, 'Lucas', '47', 0, NULL, NULL),
              (6048, 'Mariana', '48', 0, NULL, NULL),
              (6050, 'Sem Registro', '50', 0, NULL, NULL),
              (6098, 'Saída na homologada', '98', 0, NULL, NULL);
            INSERT INTO matricula VALUES
              (1, 6001, 121, 12, '2025-02-03', NULL, 'ativa', NULL),
              (2, 6047, 121, 12, '2025-02-03', '2025-08-20', 'ativa', NULL),
              (3, 6048, 121, 12, '2025-02-03', '2025-09-15', 'ativa', NULL),
              (4, 6050, 121, 12, '2025-02-03', '2025-10-01', 'ativa', NULL),
              (5, 6098, 122, 12, '2025-02-03', '2025-09-15', 'ativa', NULL);
            INSERT INTO resultado_academico VALUES
              (1, 6001, 121, 'ano', 'aprovado', 'reaberto'),
              (2, 6048, 121, 'ano', 'desistente', 'reaberto'),
              (3, 6098, 122, 'ano', 'desistente', 'homologado');
            INSERT INTO alunos_historico_status VALUES
              (1, 6047, 'ACTIVE', 'INACTIVE', 'transferencia'),
              (2, 6048, 'ACTIVE', 'INACTIVE', 'evasao');");

        return $pdo;
    }

    // ── (1) Saída antiga sem motivo não vira TR ─────────────────────────────

    /** (a) Mariana: a lista e o fechamento leem o mesmo motivo (DS), nunca TR. */
    public function testSaidaAntigaUsaASituacaoRegistradaENuncaTR(): void
    {
        $situacao = new SituacaoNaTurma($this->banco($this->turmasDe2025()));
        $turma = $situacao->daTurma(121, '2025-10-15');

        // Mariana: resultado do ano "desistente" → DS (o fechamento mostra "Desistente").
        self::assertSame('desistencia', $turma[6048]['motivo']);
        self::assertSame('DS 15/09', $turma[6048]['rotulo']);
        self::assertSame('desistente', SituacaoNaTurma::situacaoDoResultado($turma[6048]['motivo']));
        // Lucas: sem resultado; o histórico diz "transferencia" → TR.
        self::assertSame('TR 20/08', $turma[6047]['rotulo']);
        self::assertSame(SituacaoNaTurma::CENSO_TRANSFERIDO, $turma[6047]['censo']);
        // Sem nada registrado: "—", sem destino no Censo e fora dos aprovados.
        self::assertSame('— 01/10', $turma[6050]['rotulo']);
        self::assertNull($turma[6050]['censo']);
        self::assertSame('saida_sem_motivo', SituacaoNaTurma::situacaoDoResultado($turma[6050]['motivo']));
        // Quem não saiu continua sem sigla.
        self::assertFalse($turma[6001]['saiu']);
    }

    /** (b) Outros registros: cancelada → CA, falecido → FA, evasão no histórico → AB. */
    public function testOrdemDoMotivoDaSaidaAntiga(): void
    {
        self::assertSame('cancelamento', SituacaoNaTurma::motivoDaMatricula(['status' => 'cancelada', 'data_saida' => '2026-04-01']));
        self::assertSame('falecimento', SituacaoNaTurma::motivoDaMatricula(['status' => 'ativa', 'data_saida' => '2026-06-01', 'situacao_registrada' => 'falecido']));
        self::assertSame('abandono', SituacaoNaTurma::motivoDaMatricula(['status' => 'ativa', 'data_saida' => '2026-06-01', 'motivo_inativacao' => 'evasao']));
        // O gravado vence o registrado; o registrado no resultado vence o histórico.
        self::assertSame('remanejamento', SituacaoNaTurma::motivoDaMatricula(['status' => 'transferido', 'data_saida' => '2026-06-01', 'motivo_saida' => 'remanejamento', 'situacao_registrada' => 'desistente']));
        self::assertSame('desistencia', SituacaoNaTurma::motivoDaMatricula(['status' => 'ativa', 'data_saida' => '2026-06-01', 'situacao_registrada' => 'desistente', 'motivo_inativacao' => 'TRANSFERENCIA']));
        // Matrícula ativa, sem saída: não saiu. Concluída: não é saída.
        self::assertNull(SituacaoNaTurma::motivoDaMatricula(['status' => 'ativa']));
        self::assertNull(SituacaoNaTurma::motivoDaMatricula(['status' => 'concluido', 'data_saida' => '2026-12-11']));
        // Sem nada: "motivo não informado".
        self::assertSame(SituacaoNaTurma::NAO_INFORMADO, SituacaoNaTurma::motivoDaMatricula(['status' => 'ativa', 'data_saida' => '2026-06-01']));
    }

    /** Pendência "saída sem motivo" no Censo; a escola escolhe o motivo e ela fecha. */
    public function testSaidaSemMotivoAbrePendenciaEFechaComAEscolha(): void
    {
        $pdo = $this->turmasDe2025();
        $db = $this->banco($pdo);
        $situacao = new SituacaoNaTurma($db);
        $pend = new PendencyService($db);

        $sem = $situacao->saidasSemMotivo(2025);
        self::assertSame([6050], array_column($sem, 'aluno_id'));
        $p = $pend->pendenciasSaidaSemMotivo(2025);
        self::assertCount(1, $p);
        self::assertSame('censo', $p[0]['area']);
        self::assertStringContainsString('sem motivo informado', $p[0]['descricao']);
        self::assertStringContainsString('/admin/turmas/121/lista-chamada', $p[0]['link']);

        // Motivo fora da tabela e matrícula de outra turma: recusa.
        try {
            $situacao->escolherMotivoDaSaida(121, 4, 'inventado');
            self::fail('Motivo fora da tabela foi aceito');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('tabela de siglas', $e->getMessage());
        }
        try {
            $situacao->escolherMotivoDaSaida(122, 4, 'abandono');
            self::fail('Matrícula de outra turma foi aceita');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('nesta turma', $e->getMessage());
        }

        $situacao->escolherMotivoDaSaida(121, 4, 'abandono');
        self::assertSame([], $situacao->saidasSemMotivo(2025));
        self::assertSame('AB 01/10', (new SituacaoNaTurma($db))->daTurma(121, '2025-10-15')[6050]['rotulo']);
        // Saída com motivo não muda pela lista.
        $this->expectException(\InvalidArgumentException::class);
        $situacao->escolherMotivoDaSaida(121, 4, 'transferencia');
    }

    // ── (2) Pendência da origem: completa, com quantas faltam ───────────────

    /** 2019 trimestral, entrada em 04/11 (T3): 16 matérias de 40 aulas por trimestre. */
    private function origem6781(array $dados, ?string $registrado = null): FrequenciaDeOrigem
    {
        return new class ($dados, $registrado) extends FrequenciaDeOrigem {
            public function __construct(private array $d, private ?string $r)
            {
                parent::__construct(null, fn () => $this->d);
            }

            public function chegadas(int $turmaId, int $ano): array
            {
                return [6781 => '2019-11-04'];
            }

            public function registrado(int $alunoId, int $turmaId, int $ano): ?string
            {
                return $this->r;
            }

            public function periodosDoAno(int $ano): array
            {
                return [
                    1 => ['inicio' => '2019-02-04', 'fim' => '2019-05-10'],
                    2 => ['inicio' => '2019-05-13', 'fim' => '2019-08-30'],
                    3 => ['inicio' => '2019-09-02', 'fim' => '2019-12-13'],
                ];
            }

            protected function aulasDaqui(int $turmaId): callable
            {
                return static fn (string $i, string $f): array => array_fill_keys(range(1, 16), 40);
            }
        };
    }

    /** (a) 6781: origem só em Arte (1) e Matemática (2) → "2 de 16", aberta. */
    public function testPendenciaDaOrigemDizQuantasMateriasFaltam(): void
    {
        $arteEMat = [
            1 => [1 => ['faltas' => 2.0, 'aulas' => 14], 2 => ['faltas' => 0.0, 'aulas' => 14]],
            2 => [1 => ['faltas' => 10.0, 'aulas' => 40], 2 => ['faltas' => 5.0, 'aulas' => 40]],
        ];
        $s = $this->origem6781($arteEMat)->situacaoDaTurma(145, 2019)[6781];
        self::assertSame(FrequenciaDeOrigem::ABERTA, $s['modo']);
        self::assertSame(16, $s['materias']);
        self::assertSame(2, $s['informadas']);
        self::assertCount(14, $s['faltando']);
        self::assertSame('Faltas da origem informadas em 2 de 16 matérias. Faltam 14.', FrequenciaDeOrigem::textoDoProgresso($s['informadas'], $s['materias']));

        // Só faltas, sem aulas, não fecha a matéria.
        $soFaltas = [1 => [1 => ['faltas' => 2.0, 'aulas' => null], 2 => ['faltas' => 0.0, 'aulas' => 14]]];
        self::assertSame(0, $this->origem6781($soFaltas)->situacaoDaTurma(145, 2019)[6781]['informadas']);

        // "Validar que não há esse dado" vale para o resto: fecha.
        self::assertSame(FrequenciaDeOrigem::SEM_DADO, $this->origem6781($arteEMat, FrequenciaDeOrigem::SEM_DADO)->situacaoDaTurma(145, 2019)[6781]['modo']);

        // Origem completa nas 16: fecha sozinha.
        $todas = [];
        foreach (range(1, 16) as $mid) {
            $todas[$mid] = [1 => ['faltas' => 0.0, 'aulas' => 40], 2 => ['faltas' => 0.0, 'aulas' => 40]];
        }
        $completa = $this->origem6781($todas)->situacaoDaTurma(145, 2019)[6781];
        self::assertSame(FrequenciaDeOrigem::INFORMADO, $completa['modo']);
        self::assertSame('Faltas da origem informadas em 16 de 16 matérias.', FrequenciaDeOrigem::textoDoProgresso($completa['informadas'], $completa['materias']));
    }

    /** (b) Escola Modelo: o aviso "apurada a partir de" sai da matéria resolvida e fica nas outras. */
    public function testAvisoSaiDaMateriaResolvida(): void
    {
        $origem = new class extends FrequenciaDeOrigem {
            public function __construct()
            {
                parent::__construct(null, fn () => [10 => [1 => ['faltas' => 1.0, 'aulas' => 16]]]);
            }

            public function chegadas(int $turmaId, int $ano): array
            {
                return [9 => '2026-05-11'];
            }

            public function registrado(int $alunoId, int $turmaId, int $ano): ?string
            {
                return null;
            }

            public function periodosDoAno(int $ano): array
            {
                return [1 => ['inicio' => '2026-02-02', 'fim' => '2026-05-08'], 2 => ['inicio' => '2026-05-11', 'fim' => '2026-08-28'], 3 => ['inicio' => '2026-08-31', 'fim' => '2026-12-11']];
            }
        };
        $oficial = [9 => [
            10 => ['aulas' => 32, 'faltas' => 2, 'origem' => 'diario'],
            11 => ['aulas' => 32, 'faltas' => 0, 'origem' => 'diario'],
        ]];
        [$out, $avisos] = $origem->aplicar(5, '2026-02-02', '2026-12-11', $oficial, static fn (string $i, string $f): array => [10 => 16, 11 => 16], false);

        // Matemática (10) com a origem: soma, sem aviso. Português (11) sem: fica só daqui, com aviso.
        self::assertSame(48, $out[9][10]['aulas']);
        self::assertSame(3.0, (float) $out[9][10]['faltas']);
        self::assertArrayNotHasKey('apurada_a_partir', $out[9][10]);
        self::assertSame(32, $out[9][11]['aulas']);
        self::assertSame('2026-05-11', $out[9][11]['apurada_a_partir']);
        // O ano leva o aviso enquanto faltar alguma.
        self::assertSame('2026-05-11', $avisos[9]);
    }

    /**
     * A pendência vale para todo ano não homologado (2019 aberto sim; 2025 homologado não).
     * Matrícula com entrada depois do fim do ano (rematrícula do ano seguinte) não é chegada.
     */
    public function testPendenciaDaOrigemEmTodoAnoNaoHomologado(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec("CREATE TABLE ano_letivo(id INTEGER, ano INTEGER, data_inicio TEXT, data_fim TEXT);
            CREATE TABLE turmas(id INTEGER, nome TEXT, ano_letivo INTEGER);
            CREATE TABLE alunos(id INTEGER, nome TEXT);
            CREATE TABLE matricula(id INTEGER, aluno_id INTEGER, turma_id INTEGER, ano_letivo_id INTEGER, data_entrada TEXT, data_saida TEXT, status TEXT, motivo_saida TEXT);
            CREATE TABLE resultado_academico(id INTEGER, aluno_id INTEGER, turma_id INTEGER, periodo_tipo TEXT, situacao TEXT, status TEXT);
            CREATE TABLE frequencia_origem_resolucao(id INTEGER PRIMARY KEY, aluno_id INTEGER, turma_id INTEGER, ano_letivo INTEGER, modo TEXT, usuario_id INTEGER);
            INSERT INTO ano_letivo VALUES (1, 2019, '2019-02-04', '2019-12-13'), (2, 2025, '2025-02-03', '2025-12-12'), (3, 2020, '2020-02-03', '2020-12-11');
            INSERT INTO turmas VALUES (145, '9º A', 2019), (122, '1º B', 2025);
            INSERT INTO alunos VALUES (6781, 'Aluno 6781'), (6099, 'Chegou na homologada'), (7000, 'Rematriculado para 2020');
            INSERT INTO matricula VALUES
              (1, 6781, 145, 1, '2019-11-04', NULL, 'ativa', NULL),
              (2, 6099, 122, 2, '2025-06-02', NULL, 'ativa', NULL),
              (3, 7000, 145, 3, '2020-02-03', NULL, 'concluido', NULL);
            INSERT INTO resultado_academico VALUES (1, 6099, 122, 'ano', 'aprovado', 'homologado');");
        $db = $this->banco($pdo);
        $pend = (new PendencyService($db))->pendenciasFaltasDeOrigem(null, new FrequenciaDeOrigem($db, static fn () => []));

        self::assertCount(1, $pend);
        self::assertStringContainsString('Aluno 6781', $pend[0]['titulo']);
        self::assertStringContainsString('2019', $pend[0]['titulo']);
    }

    // ── (3) Um campo só de motivo no Inativar ───────────────────────────────

    public function testInativarTemUmCampoSoDeMotivo(): void
    {
        $modal = (string) file_get_contents(__DIR__ . '/../app/Dominio/Pessoas/Views/admin/students/_show_modais_scripts.php');
        $inicio = strpos($modal, 'id="formInativarAluno"');
        $fim = strpos($modal, '</form>', (int) $inicio);
        $form = substr($modal, (int) $inicio, (int) $fim - (int) $inicio);

        self::assertStringNotContainsString('name="reason"', $form);
        self::assertStringNotContainsString('CONCLUSAO', $form);
        self::assertMatchesRegularExpression('/<select name="motivo_saida" required/', $form);
        self::assertStringContainsString('Motivo da saída', $form);

        // O reason antigo é derivado do motivo e volta ao mesmo motivo; Administrativo → CA.
        foreach (array_keys(SituacaoNaTurma::MOTIVOS) as $motivo) {
            self::assertSame($motivo, SituacaoNaTurma::MOTIVO_DA_INATIVACAO[SituacaoNaTurma::reasonDoMotivo($motivo)] ?? null, $motivo);
        }
        self::assertSame('CA', SituacaoNaTurma::MOTIVOS[SituacaoNaTurma::MOTIVO_DA_INATIVACAO['ADMINISTRATIVO']]['sigla']);
    }

    // ── (4) Decisão 18: saída pela data só em turma não homologada ──────────

    private function conselho(Database $db): ConselhoSessao
    {
        $c = (new \ReflectionClass(ConselhoSessao::class))->newInstanceWithoutConstructor();
        $p = new \ReflectionProperty(ConselhoSessao::class, 'db');
        $p->setValue($c, $db);

        return $c;
    }

    /** (a) Mariana (121, reaberta) sai pela data; a 122 homologada não muda. */
    public function testConselhoTrataSaidaPelaDataSoNaTurmaNaoHomologada(): void
    {
        $db = $this->banco($this->turmasDe2025());
        $conselho = $this->conselho($db);

        $aberta = array_column($conselho->alunosDaTurma(121), 'transferido', 'id');
        self::assertSame(1, (int) $aberta[6048], 'Saída em 15/09 com matrícula "ativa": saiu (turma reaberta).');
        self::assertSame(0, (int) $aberta[6001]);

        $homologada = array_column($conselho->alunosDaTurma(122), 'transferido', 'id');
        self::assertSame(0, (int) ($homologada[6098] ?? 0), 'Turma homologada: nada muda sem retificação.');

        $situacao = new SituacaoNaTurma($db);
        self::assertTrue($situacao->turmaHomologada(122));
        self::assertFalse($situacao->turmaHomologada(121));
        self::assertSame('0', $situacao->sqlSaiuPelaData(122));
    }

    /** (b) A tela não grava saída sem motivo: encerra com motivo e data, ou como conclusão. */
    public function testEncerrarMatriculaExigeMotivo(): void
    {
        $motivos = SituacaoNaTurma::MOTIVOS;
        self::assertSame(['status' => 'transferido', 'motivo' => 'desistencia'], SituacaoNaTurma::encerramentoDaMatricula('desistencia', $motivos, 'concluido'));
        self::assertSame(['status' => 'concluido', 'motivo' => null], SituacaoNaTurma::encerramentoDaMatricula('conclusao', $motivos, 'concluido'));
        $this->expectException(\InvalidArgumentException::class);
        SituacaoNaTurma::encerramentoDaMatricula('', $motivos, 'concluido');
    }
}
