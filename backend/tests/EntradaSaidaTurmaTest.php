<?php

namespace Tests;

use App\Core\Database;
use App\Dominio\Pessoas\Services\ListaChamadaService;
use App\Dominio\Pessoas\Services\SituacaoNaTurma;
use App\Dominio\Pessoas\Services\StudentStatusService;
use App\Modulos\Conformidade\Services\PendencyService;
use App\Modulos\Fechamento\Services\ResultadoAcademicoService;
use App\Modulos\Fechamento\Services\ResultadoHomologacaoService;
use App\Modulos\Presenca\Services\FaltasLancadasFonte;
use App\Modulos\Presenca\Services\FrequenciaDeOrigem;
use App\Modulos\Presenca\Services\FrequenciaOficialService;
use App\Modulos\VidaEscolar\Controllers\SchoolAbsenceController;
use App\Modulos\VidaEscolar\Models\SchoolAbsence;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Item 7 (decisões 11 a 17): entrada e saída da turma no meio do ano.
 *
 * - Quem chegou: as aulas de antes da entrada não contam como presença. Sem dado da origem,
 *   ficam fora e a frequência é "apurada a partir de dd/mm"; com a origem informada, soma.
 * - Quem saiu: fica na lista com a sigla e a data; nota e falta editáveis até a saída e
 *   travadas depois; a situação do ano vem do motivo; FA sem comunicação à família.
 * - Quem saiu antes do Item 7 volta à lista sem número, no fim.
 *
 * O esperado sai da conta da decisão 15 (aulas daqui + aulas da origem − faltas das duas) ÷
 * (aulas daqui + aulas da origem) e, na Escola Modelo, do oráculo (02-alunos.md: Isabela chegou
 * no T2 com o T1 na origem; João Pedro saiu transferido em 20/08; 16 aulas por trimestre).
 */
class EntradaSaidaTurmaTest extends TestCase
{
    private const MAT = 10;
    private const T1 = ['inicio' => '2019-02-04', 'fim' => '2019-05-10'];
    private const T2 = ['inicio' => '2019-05-13', 'fim' => '2019-08-30'];
    private const T3 = ['inicio' => '2019-09-02', 'fim' => '2019-12-13'];
    private const ANO = ['inicio' => '2019-02-04', 'fim' => '2019-12-13'];

    // ── Frequência de quem chegou (decisões 11 e 15) ────────────────────────

    /**
     * @param list<array<string,mixed>> $periodos
     */
    private function frequencia(array $periodos, FrequenciaDeOrigem $origem, bool $escolaContaPresenca = false): FrequenciaOficialService
    {
        $fonte = new class ($periodos) extends FaltasLancadasFonte {
            /** @param list<array<string,mixed>> $p */
            public function __construct(private array $p)
            {
                parent::__construct();
            }

            public function periodos(int $turmaId, string $inicio, string $fim): array
            {
                return array_values(array_filter($this->p, static fn ($x) => $x['inicio'] >= $inicio && $x['fim'] <= $fim));
            }

            public function aulasPrevistas(int $turmaId, string $inicio, string $fim): array
            {
                // Grade desta escola: 40 aulas de Matemática por trimestre de 2019.
                $n = 0;
                foreach ([EntradaSaidaTurmaTest::periodosDe2019()[1], EntradaSaidaTurmaTest::periodosDe2019()[2], EntradaSaidaTurmaTest::periodosDe2019()[3]] as $p) {
                    if ($inicio <= $p['inicio'] && $fim >= $p['fim']) {
                        $n += 40;
                    }
                }

                return $n > 0 ? [10 => $n] : [];
            }
        };

        return new class ($this->createMock(Database::class), $fonte, $origem, $escolaContaPresenca) extends FrequenciaOficialService {
            public function __construct(Database $db, FaltasLancadasFonte $f, FrequenciaDeOrigem $o, private bool $presenca)
            {
                parent::__construct($db, $f, $o);
            }

            protected function contagemDoDiario(int $turmaId, string $inicio, string $fim): array
            {
                return [];
            }

            protected function nomesDoDiario(int $turmaId, string $inicio, string $fim): array
            {
                return [];
            }

            protected function escolaContaPresencaAntesDaEntrada(): bool
            {
                return $this->presenca;
            }
        };
    }

    /** @return array<int,array{inicio:string,fim:string}> */
    public static function periodosDe2019(): array
    {
        return [1 => self::T1, 2 => self::T2, 3 => self::T3];
    }

    /**
     * @param array<int,string> $chegadas
     * @param array<int,array<int,array{faltas:?float,aulas:?int}>> $dadosOrigem
     */
    private function origem(array $chegadas, array $dadosOrigem = [], ?string $registrado = null): FrequenciaDeOrigem
    {
        return new class ($chegadas, $dadosOrigem, $registrado) extends FrequenciaDeOrigem {
            public function __construct(private array $c, private array $d, private ?string $r)
            {
                parent::__construct(null, fn () => $this->d);
            }

            public function chegadas(int $turmaId, int $ano): array
            {
                return $this->c;
            }

            public function registrado(int $alunoId, int $turmaId, int $ano): ?string
            {
                return $this->r;
            }

            public function periodosDoAno(int $ano): array
            {
                return EntradaSaidaTurmaTest::periodosDe2019();
            }
        };
    }

    /**
     * Lançamento por trimestre com o aluno 7 entrando no T3 (FaltasLancadasFonte dá 0 aula a
     * ele em T1 e T2, porque a vigência dele não cobre esses períodos).
     *
     * @return list<array<string,mixed>>
     */
    private function lancamentosComChegadaNoT3(): array
    {
        $alunos = [1 => 'Ana', 7 => 'Gael'];
        $p = static fn (array $t, int $n, array $faltas, array $porAluno) => $t + [
            'periodo' => $n, 'evento_id' => 60 + $n, 'materias' => [self::MAT], 'faltas' => $faltas,
            'aulas' => [self::MAT => 40], 'alunos' => $alunos, 'aulas_por_aluno' => $porAluno,
        ];

        return [
            // Faltas digitadas para o aluno 7 antes da entrada (muitas): não contam (decisão 11).
            $p(self::T1, 1, [1 => [self::MAT => 10.0], 7 => [self::MAT => 30.0]], [7 => []]),
            $p(self::T2, 2, [1 => [self::MAT => 12.0], 7 => [self::MAT => 25.0]], [7 => []]),
            $p(self::T3, 3, [1 => [self::MAT => 8.0], 7 => [self::MAT => 4.0]], []),
        ];
    }

    /** (a) Matheus, teste 1: entra no T3 com muitas faltas e sem origem → só o T3, com o aviso. */
    public function testChegouNoT3SemOrigemApuraSoOT3ComAviso(): void
    {
        $svc = $this->frequencia($this->lancamentosComChegadaNoT3(), $this->origem([7 => '2019-09-02']));
        $por = array_column($svc->alunosPercentual(145, self::ANO['inicio'], self::ANO['fim']), null, 'aluno_id');

        self::assertSame(40, $por[7]['total_aulas']);
        self::assertSame(4, $por[7]['faltas']);
        self::assertSame(90.0, $por[7]['percentual']);
        self::assertSame('2019-09-02', $por[7]['apurada_a_partir']);
        self::assertSame('apurada a partir de 02/09 (entrada)', FrequenciaDeOrigem::aviso($por[7]['apurada_a_partir']));
        // Quem está desde o início não muda (Item 6: 75%).
        self::assertSame(75.0, $por[1]['percentual']);
        self::assertNull($por[1]['apurada_a_partir']);
        // Mesmo número para fechamento, conselho e ficha (todos leem alunosPercentual / alunoPercentual).
        self::assertSame(90.0, $svc->alunoPercentual(7, 145, self::ANO['inicio'], self::ANO['fim']));
    }

    /** Matheus, teste 2: com aulas e faltas da origem, a frequência é a soma das duas escolas. */
    public function testComOrigemInformadaSomaAsDuasEscolas(): void
    {
        $origem = [self::MAT => [1 => ['faltas' => 4.0, 'aulas' => 40], 2 => ['faltas' => 6.0, 'aulas' => 40]]];
        $svc = $this->frequencia($this->lancamentosComChegadaNoT3(), $this->origem([7 => '2019-09-02'], $origem));
        $a = array_column($svc->alunosPercentual(145, self::ANO['inicio'], self::ANO['fim']), null, 'aluno_id')[7];

        // (40 + 80 − (4 + 4 + 6)) ÷ 120 = 106 ÷ 120 = 88,3%
        self::assertSame(120, $a['total_aulas']);
        self::assertSame(14, $a['faltas']);
        self::assertSame(88.3, $a['percentual']);
        self::assertNull($a['apurada_a_partir']);
        self::assertTrue($a['com_escola_de_origem']);

        // "Aulas da origem" vazia no T2: esse período fica fora da conta, com o aviso.
        $semT2 = [self::MAT => [1 => ['faltas' => 4.0, 'aulas' => 40], 2 => ['faltas' => 6.0, 'aulas' => null]]];
        $b = array_column($this->frequencia($this->lancamentosComChegadaNoT3(), $this->origem([7 => '2019-09-02'], $semT2))
            ->alunosPercentual(145, self::ANO['inicio'], self::ANO['fim']), null, 'aluno_id')[7];
        self::assertSame(80, $b['total_aulas']);
        self::assertSame(90.0, $b['percentual']);
        self::assertSame('2019-09-02', $b['apurada_a_partir']);
    }

    /** Matheus, teste 3: validado "sem dado" → pendência fecha e a frequência fica só daqui. */
    public function testSemDadoFicaSoDaquiComAviso(): void
    {
        $svc = $this->frequencia($this->lancamentosComChegadaNoT3(), $this->origem([7 => '2019-09-02'], [], FrequenciaDeOrigem::SEM_DADO));
        $a = array_column($svc->alunosPercentual(145, self::ANO['inicio'], self::ANO['fim']), null, 'aluno_id')[7];
        self::assertSame(90.0, $a['percentual']);
        self::assertSame('2019-09-02', $a['apurada_a_partir']);
        // A escolha da escola vale para o que falta; sem ela, fecha só com a origem completa.
        self::assertSame(FrequenciaDeOrigem::SEM_DADO, FrequenciaDeOrigem::modo(FrequenciaDeOrigem::SEM_DADO, 14));
        self::assertSame(FrequenciaDeOrigem::ABERTA, FrequenciaDeOrigem::modo(null, 14));
        self::assertSame(FrequenciaDeOrigem::INFORMADO, FrequenciaDeOrigem::modo(null, 0));
    }

    /** "Usar a grade desta escola" (botão registrado) e o padrão "contar como presença" da escola. */
    public function testGradeDestaEscolaEPadraoPresenca(): void
    {
        $origemFaltas = [self::MAT => [1 => ['faltas' => 5.0, 'aulas' => null]]];
        $grade = $this->frequencia($this->lancamentosComChegadaNoT3(), $this->origem([7 => '2019-09-02'], $origemFaltas, FrequenciaDeOrigem::GRADE));
        $a = array_column($grade->alunosPercentual(145, self::ANO['inicio'], self::ANO['fim']), null, 'aluno_id')[7];
        // Grade daqui antes da entrada (80 aulas) com as faltas da origem (5): (120 − 9) ÷ 120.
        self::assertSame(120, $a['total_aulas']);
        self::assertSame(92.5, $a['percentual']);
        self::assertNull($a['apurada_a_partir']);

        $presenca = $this->frequencia($this->lancamentosComChegadaNoT3(), $this->origem([7 => '2019-09-02']), true);
        $b = array_column($presenca->alunosPercentual(145, self::ANO['inicio'], self::ANO['fim']), null, 'aluno_id')[7];
        // Padrão da escola trocado para "contar como presença": (120 − 4) ÷ 120.
        self::assertSame(96.7, $b['percentual']);
    }

    /**
     * (b) Escola Modelo (trimestral, 16 aulas por trimestre). Isabela chegou no T2 com o T1
     * cursado na origem. Sem a origem: 32 aulas, 100%, apurada a partir da entrada. Com a
     * origem (16 aulas, 0 falta no T1): 48 aulas, 100%, sem aviso. Período semestral ou
     * bimestral segue o mesmo caminho (os períodos vêm de PeriodoLetivo).
     */
    public function testEscolaModeloIsabelaChegouNoT2(): void
    {
        $periodos = [1 => ['inicio' => '2026-02-02', 'fim' => '2026-05-08'], 2 => ['inicio' => '2026-05-11', 'fim' => '2026-08-28'], 3 => ['inicio' => '2026-08-31', 'fim' => '2026-12-11']];
        $aulasDaqui = static fn (string $i, string $f): array => [self::MAT => 16];

        $sem = FrequenciaDeOrigem::apurar('2026-05-11', FrequenciaDeOrigem::ABERTA, false, [], $periodos, '2026-02-02', '2026-12-11', $aulasDaqui);
        self::assertSame([], $sem['componentes']);
        self::assertSame('2026-05-11', $sem['apurada_a_partir']);

        $com = FrequenciaDeOrigem::apurar('2026-05-11', FrequenciaDeOrigem::INFORMADO, false, [self::MAT => [1 => ['faltas' => 0.0, 'aulas' => 16]]], $periodos, '2026-02-02', '2026-12-11', $aulasDaqui);
        self::assertSame([self::MAT => ['aulas' => 16, 'faltas' => 0.0]], $com['componentes']);
        self::assertNull($com['apurada_a_partir']);
        // Fechamento só do T3: nada de antes da entrada entra.
        self::assertSame([], FrequenciaDeOrigem::apurar('2026-05-11', FrequenciaDeOrigem::INFORMADO, false, [self::MAT => [1 => ['faltas' => 0.0, 'aulas' => 16]]], $periodos, '2026-08-31', '2026-12-11', $aulasDaqui)['componentes']);
    }

    /** Pendência "faltas da escola de origem não informadas": abre na chegada e fecha com "sem dado". */
    public function testPendenciaAbreNaChegadaEFechaComSemDado(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec("CREATE TABLE ano_letivo(id INTEGER, ano INTEGER, data_inicio TEXT);
            CREATE TABLE turmas(id INTEGER, nome TEXT, ano_letivo INTEGER);
            CREATE TABLE alunos(id INTEGER, nome TEXT);
            CREATE TABLE matricula(id INTEGER, aluno_id INTEGER, turma_id INTEGER, ano_letivo_id INTEGER, data_entrada TEXT, data_saida TEXT, status TEXT, motivo_saida TEXT);
            CREATE TABLE frequencia_origem_resolucao(id INTEGER PRIMARY KEY, aluno_id INTEGER, turma_id INTEGER, ano_letivo INTEGER, modo TEXT, usuario_id INTEGER);
            INSERT INTO ano_letivo VALUES (1, 2026, '2026-02-02');
            INSERT INTO turmas VALUES (5, '7º A', 2026), (6, '7º B', 2026);
            INSERT INTO alunos VALUES (1,'Ana'),(9,'Isabela'),(20,'Remanejado');
            INSERT INTO matricula VALUES
              (1,1,5,1,'2026-02-02',NULL,'ativa',NULL),
              (2,9,5,1,'2026-05-11',NULL,'ativa',NULL),
              (3,20,6,1,'2026-02-02','2026-06-01','transferido','remanejamento'),
              (4,20,5,1,'2026-06-02',NULL,'ativa',NULL);");
        $db = $this->banco($pdo);
        $origem = new FrequenciaDeOrigem($db, static fn () => []);
        $pend = new PendencyService($db);

        $abertas = $pend->pendenciasFaltasDeOrigem(2026, $origem);
        self::assertCount(1, $abertas, 'Só a Isabela: quem está desde o início e o remanejado da própria escola não abrem pendência.');
        self::assertStringContainsString('Isabela', $abertas[0]['titulo']);
        self::assertStringContainsString('Faltas da escola de origem não informadas', $abertas[0]['descricao']);
        self::assertStringContainsString('2026', $abertas[0]['titulo']);

        $origem->registrar(9, 5, 2026, FrequenciaDeOrigem::SEM_DADO, 1);
        self::assertSame([], $pend->pendenciasFaltasDeOrigem(2026, $origem));
        self::assertSame(FrequenciaDeOrigem::SEM_DADO, $origem->situacaoDaTurma(5, 2026)[9]['modo']);

        // Com faltas da origem lançadas, também fecha (informado).
        $pdo->exec('DELETE FROM frequencia_origem_resolucao');
        $comDado = new FrequenciaDeOrigem($db, static fn () => [self::MAT => [1 => ['faltas' => 2.0, 'aulas' => 16]]]);
        self::assertSame([], $pend->pendenciasFaltasDeOrigem(2026, $comDado));
        $this->expectException(\InvalidArgumentException::class);
        $origem->registrar(9, 5, 2026, 'aberta', 1);
    }

    /** Vigência: o lançamento por período dá a cada aluno só as aulas da sua permanência. */
    public function testJanelaNaVigencia(): void
    {
        // Escola Modelo, João Pedro: saiu em 20/08 (T2 vai até 28/08; T3 começa em 31/08).
        self::assertSame(['2026-05-11', '2026-08-20'], FaltasLancadasFonte::janelaNaVigencia('2026-05-11', '2026-08-28', '2026-02-02', '2026-08-20'));
        self::assertNull(FaltasLancadasFonte::janelaNaVigencia('2026-08-31', '2026-12-11', '2026-02-02', '2026-08-20'));
        self::assertSame(['2019-09-02', '2019-12-13'], FaltasLancadasFonte::janelaNaVigencia(self::T3['inicio'], self::T3['fim'], '2019-09-02', null));
        self::assertNull(FaltasLancadasFonte::janelaNaVigencia(self::T1['inicio'], self::T1['fim'], '2019-09-02', null));
    }

    // ── Quem saiu: sigla, data, trava e situação (decisões 12, 13, 14 e 16) ──

    /** (a) Desistente do 1º A 2025: fica na lista com a sigla e a data; nada some. */
    public function testDesistenteFicaComSiglaEData(): void
    {
        $l = SituacaoNaTurma::linha(['data_entrada' => '2025-02-03', 'data_saida' => '2025-05-15', 'status' => 'transferido', 'motivo_saida' => 'desistencia'], '2025-06-01');
        self::assertTrue($l['saiu']);
        self::assertSame('DS', $l['sigla']);
        self::assertSame('DS 15/05', $l['rotulo']);
        self::assertSame(SituacaoNaTurma::CENSO_DEIXOU, $l['censo']);
        self::assertTrue($l['travado']);
        self::assertSame('DS 15/05 · Helena', SituacaoNaTurma::nomeComSigla('Helena', $l['rotulo']));
        // Antes da saída: editável.
        self::assertFalse(SituacaoNaTurma::linha(['data_entrada' => '2025-02-03', 'data_saida' => '2025-05-15', 'status' => 'transferido', 'motivo_saida' => 'desistencia'], '2025-05-15')['travado']);
        // A data de saída é o fato, mesmo com o status ainda "ativa". Sem motivo em lugar nenhum:
        // "motivo não informado" (—), sem destino no Censo. Nunca TR por padrão (correção 1).
        $semMotivo = SituacaoNaTurma::linha(['data_entrada' => '2025-02-03', 'data_saida' => '2025-09-15', 'status' => 'ativa'], '2025-10-01');
        self::assertSame('— 15/09', $semMotivo['rotulo']);
        self::assertNull($semMotivo['censo']);
        self::assertSame('saida_sem_motivo', SituacaoNaTurma::situacaoDoResultado($semMotivo['motivo']));
        // Status "transferido" já registrado: TR.
        self::assertSame('TR', SituacaoNaTurma::linha(['data_saida' => '2024-04-10', 'status' => 'transferido'], '2024-05-01')['sigla']);
    }

    /** (b) Escola Modelo, João Pedro (TR 20/08): nota e falta até a data, travadas depois; o servidor recusa. */
    public function testTransferidoEditavelAteASaidaETravadoDepois(): void
    {
        $m = ['data_entrada' => '2026-02-02', 'data_saida' => '2026-08-20', 'status' => 'transferido', 'motivo_saida' => 'transferencia'];
        $alunos = [['id' => 10, 'turma_id' => 5, 'nome' => 'João Pedro'], ['id' => 1, 'turma_id' => 5, 'nome' => 'Ana']];

        $antes = \App\Modulos\Provas\Controllers\TeacherExamController::travarPorData($alunos, [5 => [10 => SituacaoNaTurma::linha($m, '2026-08-15')]], '2026-08-15');
        self::assertSame(0, $antes[0]['transferido']);
        self::assertSame('TR 20/08', $antes[0]['rotulo_saida']);
        $depois = \App\Modulos\Provas\Controllers\TeacherExamController::travarPorData($alunos, [5 => [10 => SituacaoNaTurma::linha($m, '2026-09-10')]], '2026-09-10');
        self::assertSame(1, $depois[0]['transferido']);
        self::assertArrayNotHasKey('transferido', $depois[1]);

        // Faltas: a linha travada não é gravada, mesmo vinda no POST.
        $editaveis = SchoolAbsence::idsEditaveis([['id' => 1], ['id' => 10, 'bloqueado' => true]]);
        [$f, $o] = SchoolAbsenceController::somenteEditaveis([1 => 2, 10 => 5, 99 => 1], [10 => 'x'], $editaveis);
        self::assertSame([1 => 2], $f);
        self::assertSame([], $o);
        self::assertTrue(SituacaoNaTurma::travadoNoPeriodo('2026-08-20', '2026-08-31'));
        self::assertFalse(SituacaoNaTurma::travadoNoPeriodo('2026-08-20', '2026-05-11'));
    }

    /**
     * Situação do ano pelo motivo: TR/RM transferido; AB/DS/CA desistente; FA falecido; NC não
     * compareceu; sem motivo, "Saída sem motivo informado" (nunca transferido por padrão).
     */
    public function testSituacaoDoAnoPeloMotivo(): void
    {
        $esperado = ['transferencia' => 'transferido', 'remanejamento' => 'transferido', 'abandono' => 'desistente', 'desistencia' => 'desistente', 'cancelamento' => 'desistente', 'falecimento' => 'falecido', 'nao_compareceu' => 'nao_compareceu', '' => 'saida_sem_motivo', 'nao_informado' => 'saida_sem_motivo'];
        foreach ($esperado as $motivo => $situacao) {
            self::assertSame($situacao, SituacaoNaTurma::situacaoDoResultado($motivo === '' ? null : $motivo), $motivo);
        }
        $motor = new ResultadoAcademicoService($this->createMock(\App\Modulos\RegrasAcademicas\Models\RegraAcademica::class), $this->createMock(\App\Modulos\Presenca\Services\FrequencyService::class));
        $fa = $motor->avaliar(['media' => 9.0, 'tem_nota' => true, 'frequencia_percentual' => 100.0, 'situacao_matricula' => 'falecido'], ['media_minima' => 6]);
        self::assertSame('falecido', $fa['situacao']);
        self::assertSame('Falecido', $fa['rotulo']);
        self::assertSame('outros', ResultadoHomologacaoService::grupoDoResumo('falecido'), 'FA não conta como aprovado.');
        self::assertSame('desistente', $motor->avaliar(['media' => 9.0, 'situacao_matricula' => 'desistente'], [])['situacao']);
        $sem = $motor->avaliar(['media' => 9.0, 'tem_nota' => true, 'frequencia_percentual' => 100.0, 'situacao_matricula' => 'saida_sem_motivo'], ['media_minima' => 6]);
        self::assertSame('saida_sem_motivo', $sem['situacao']);
        self::assertSame('Saída sem motivo informado', $sem['rotulo']);
        self::assertSame('outros', ResultadoHomologacaoService::grupoDoResumo('saida_sem_motivo'), 'Saída sem motivo não conta como aprovado.');
    }

    /** Siglas configuráveis; destino no Censo fixo; sigla nova escolhe o destino da lista. */
    public function testSiglasConfiguraveisComCensoFixo(): void
    {
        $m = SituacaoNaTurma::mesclarMotivos([
            'transferencia' => ['sigla' => 'TRF', 'nome' => 'Transferência', 'censo' => SituacaoNaTurma::CENSO_DEIXOU],
            'mudanca_pais' => ['sigla' => 'MP', 'nome' => 'Mudou de país', 'censo' => SituacaoNaTurma::CENSO_TRANSFERIDO],
            'sem_destino' => ['sigla' => 'SD', 'nome' => 'Sem destino'],
        ]);
        self::assertSame('TRF', $m['transferencia']['sigla']);
        self::assertSame(SituacaoNaTurma::CENSO_TRANSFERIDO, $m['transferencia']['censo'], 'Destino no Censo do padrão não muda.');
        self::assertSame(SituacaoNaTurma::CENSO_TRANSFERIDO, $m['mudanca_pais']['censo']);
        self::assertArrayNotHasKey('sem_destino', $m, 'Sigla nova sem destino no Censo não entra.');
        self::assertSame('FA', $m['falecimento']['sigla']);
        self::assertSame(SituacaoNaTurma::CENSO_FALECIDO, $m['falecimento']['censo']);
        self::assertSame(SituacaoNaTurma::CENSO_NAO_MOVIMENTO, $m['remanejamento']['censo']);
        self::assertSame(SituacaoNaTurma::CENSO_NAO_MOVIMENTO, $m['nao_compareceu']['censo']);
    }

    /** Inativação: motivo e data real da saída; data futura recusada. */
    public function testSaidaDoPayload(): void
    {
        self::assertSame(['motivo' => 'falecimento', 'data' => '2026-10-02'], StudentStatusService::saidaDoPayload(['motivo_saida' => 'falecimento', 'data_saida' => '2026-10-02'], 'ADMINISTRATIVO', '2026-12-11'));
        self::assertSame(['motivo' => 'abandono', 'data' => '2026-12-11'], StudentStatusService::saidaDoPayload([], 'EVASAO', '2026-12-11'));
        self::assertSame(['motivo' => null, 'data' => '2026-12-11'], StudentStatusService::saidaDoPayload([], 'CONCLUSAO', '2026-12-11'));
        $this->expectExceptionMessage('depois de hoje');
        StudentStatusService::saidaDoPayload(['data_saida' => '2026-12-20'], 'TRANSFERENCIA', '2026-12-11');
    }

    /** FA: nenhum aviso de turma nem lembrete de cobrança chega à família (o filtro SQL roda de verdade). */
    public function testFalecidoSemComunicacaoAFamilia(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec("CREATE TABLE alunos(id INTEGER, nome TEXT, turma_id INTEGER);
            CREATE TABLE matricula(id INTEGER, aluno_id INTEGER, turma_id INTEGER, data_saida TEXT, status TEXT, motivo_saida TEXT);
            CREATE TABLE escola_motivos_saida(motivo TEXT, sigla TEXT, nome TEXT, censo TEXT);
            INSERT INTO escola_motivos_saida VALUES ('obito_extra','OB','Óbito','falecido');
            INSERT INTO alunos VALUES (1,'Ana',5),(2,'Bruno',5),(3,'Caio',5),(4,'Duda',5);
            INSERT INTO matricula VALUES (1,1,5,NULL,'ativa',NULL),(2,2,5,'2026-10-02','transferido','falecimento'),
              (3,3,5,'2026-10-02','transferido','transferencia'),(4,4,5,'2026-11-01','transferido','obito_extra');");
        $filtro = (new SituacaoNaTurma($this->banco($pdo)))->sqlSemComunicacaoAFamilia('a.id');
        self::assertNotSame('', $filtro);
        $ids = array_map('intval', $pdo->query('SELECT a.id FROM alunos a WHERE a.turma_id = 5' . $filtro . ' ORDER BY a.id')->fetchAll(PDO::FETCH_COLUMN));
        self::assertSame([1, 3], $ids, 'FA (e sigla da escola com destino Falecido) fora; TR continua recebendo.');
        self::assertTrue(SituacaoNaTurma::semComunicacaoAFamilia('falecimento'));
        self::assertFalse(SituacaoNaTurma::semComunicacaoAFamilia('transferencia'));

        // Antes da migração (sem a coluna), nada muda.
        $velho = new PDO('sqlite::memory:');
        $velho->exec('CREATE TABLE matricula(id INTEGER, aluno_id INTEGER)');
        self::assertSame('', (new SituacaoNaTurma($this->banco($velho)))->sqlSemComunicacaoAFamilia('a.id'));
    }

    // ── Lista de chamada (decisões 14 e 17) ──────────────────────────────────

    /** Quem saiu guarda o número; mover um aluno só desloca quem continua. */
    public function testNumeroDeQuemSaiuNaoMuda(): void
    {
        // Números 1..5; o aluno 30 (número 3) saiu e não entra na conta.
        $continuam = [10 => 1, 20 => 2, 40 => 4, 50 => 5];
        self::assertSame([10 => 1, 50 => 2, 20 => 4, 40 => 5], ListaChamadaService::reposicionar($continuam, 50, 2));
        // Recalcular a ordem pula os números de quem saiu.
        self::assertSame([11 => 1, 12 => 2, 13 => 4, 14 => 6], ListaChamadaService::numerarPulando([11, 12, 13, 14], [3, 5]));
    }

    /** Matheus, teste 5: quem saiu antes do Item 7 volta sem número, no fim, com o aviso. Ano homologado não muda. */
    public function testQuemSaiuAntesVoltaSemNumeroNoFim(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec("CREATE TABLE alunos(id INTEGER, nome TEXT);
            CREATE TABLE matricula(id INTEGER, aluno_id INTEGER, turma_id INTEGER, ano_letivo_id INTEGER, data_entrada TEXT, data_saida TEXT, status TEXT, motivo_saida TEXT);
            CREATE TABLE alunos_turma_chamada(id INTEGER PRIMARY KEY, aluno_id INTEGER, turma_id INTEGER, ano_letivo_id INTEGER, numero_chamada INTEGER NULL, entrada_tardia INTEGER, data_entrada_turma TEXT, restaurado_em TEXT, marcado_tr INTEGER DEFAULT 0);
            INSERT INTO alunos VALUES (1,'Ana'),(47,'Saiu A'),(48,'Saiu B'),(49,'Saiu depois'),(50,'Saiu com status ativa');
            INSERT INTO matricula VALUES (1,1,121,3,'2025-02-03',NULL,'ativa',NULL),
              (2,47,121,3,'2025-02-03','2025-04-10','transferido',NULL),
              (3,48,121,3,'2025-02-03','2025-06-20','transferido',NULL),
              (4,49,121,3,'2025-02-03','2026-12-12','transferido','transferencia'),
              -- Visto em produção (escolaeduca, turma 121): saída gravada e status ainda ativa.
              (6,50,121,3,'2025-02-03','2025-09-15','ativa',NULL);
            INSERT INTO alunos_turma_chamada (aluno_id, turma_id, ano_letivo_id, numero_chamada, entrada_tardia) VALUES (1,121,3,1,0),(49,121,3,2,0);");
        $svc = new ListaChamadaService($this->banco($pdo));

        self::assertSame(3, $svc->restaurarQuemSaiu(121, 3, '2026-12-13'));
        $linhas = $pdo->query('SELECT aluno_id, numero_chamada, restaurado_em FROM alunos_turma_chamada WHERE turma_id = 121 ORDER BY numero_chamada IS NULL, numero_chamada, aluno_id')->fetchAll(PDO::FETCH_ASSOC);
        self::assertSame([1, 49, 47, 48, 50], array_map('intval', array_column($linhas, 'aluno_id')), 'Quem saiu depois do Item 7 mantém o número; os restaurados vão para o fim.');
        self::assertNull($linhas[2]['numero_chamada']);
        self::assertSame('2026-12-13', $linhas[3]['restaurado_em']);
        self::assertSame(0, $svc->restaurarQuemSaiu(121, 3, '2026-12-14'), 'Só uma vez.');
        self::assertSame('2 alunos que saíram antes de 13/12 voltaram à lista sem o número original.', ListaChamadaService::avisoRestaurados(2, '2026-12-13'));

        // Turma com o ano homologado (142, 143, 144) não muda.
        $pdo->exec("CREATE TABLE resultado_academico(turma_id INTEGER, periodo_tipo TEXT, status TEXT);
            INSERT INTO resultado_academico VALUES (142,'ano','homologado');
            INSERT INTO matricula VALUES (5,47,142,3,'2025-02-03','2025-04-10','transferido',NULL);");
        self::assertSame(0, (new ListaChamadaService($this->banco($pdo)))->restaurarQuemSaiu(142, 3, '2026-12-13'));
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
            // Parâmetro repetido não existe no PDO SQLite com nomes: o SQL do projeto usa nomes únicos.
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
                return $tabela((string) ($params[0] ?? '')) ? ['ok' => 1] : false;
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
        $db->method('insert')->willReturnCallback(static function ($sql, $params = []) use ($run, $pdo) {
            $run($sql, $params);

            return (int) $pdo->lastInsertId();
        });

        return $db;
    }
}
