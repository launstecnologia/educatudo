<?php

namespace Tests;

use App\Models\Education\ResultadoAcademico;
use App\Modulos\Fechamento\Services\ResultadoAcademicoService;
use App\Modulos\Fechamento\Services\ResultadoHomologacaoService;
use PHPUnit\Framework\TestCase;

/**
 * Item 0-C: aluno sem nota no ano.
 *
 * - Transferência recebida: as notas da escola de origem (perfil do aluno) entram no
 *   fechamento no lugar das notas internas daqueles períodos, mesmo que o aluno não tenha
 *   nenhuma linha no boletim desta escola, e tiram a pendência "Notas incompletas".
 * - Quem nunca frequentou ("Não compareceu", "Deixou de frequentar") sai das pendências e
 *   não conta como aprovado.
 * - Aproveitamento sem nota nunca conta como aprovado.
 *
 * O caminho é o do fechamento: as células do ano (notasDoAnoComOrigem, a mesma leitura do
 * boletim) e a linha da prévia (montarLinhaPreview). O esperado vem do oráculo.
 */
class TransferenciaRecebidaFechamentoTest extends TestCase
{
    private const GABRIEL = 6738;
    private const COLEGA = 1;
    private const MATERIAS = ['História' => 11, 'Matemática' => 12, 'Biologia' => 13];
    private const LP = 20;
    private const IDS_LP = ['História' => 11, 'Gramática' => 21, 'Leitura e Literatura' => 22, 'Produção de Texto' => 23];
    private const MAES = [20 => ['nome' => 'Língua Portuguesa', 'modo' => 'media', 'partes' => [21, 22, 23]]];

    private string $oraculo;
    private string $fixtures;

    protected function setUp(): void
    {
        $this->fixtures = __DIR__ . '/fixtures/item0c';
        $dir = Oraculo::dir();
        if ($dir === null) {
            self::markTestSkipped('Oráculo não encontrado (defina EDUCA_ORACULO ou clone educa-especificacoes ao lado).');
        }
        $this->oraculo = $dir;
    }

    /**
     * (a) O caso do relatório, 2020: Gabriel chegou transferido. T1 e T2 vêm da escola de origem
     * e o T3 (com a REC e a RF) foi lançado aqui.
     */
    public function testGabrielComOrigemNoT1ET2ENotasInternasNoT3(): void
    {
        $csv = $this->fixtures . '/gabriel-2020.csv';
        $esperado = $this->tabela($this->rodarOraculo($this->oraculo . '/regra-2020.json', $csv), 'Gabriel (6738)');
        $notas = $this->notasDoCsv($csv, 'Gabriel (6738)');

        $snapshots = $this->colegaComLayout();
        $externas = [];
        foreach ($notas as $nome => $comp) {
            $mid = self::MATERIAS[$nome];
            $interno = ['mt3' => $comp[3]['mt']];
            if ($comp[3]['rec'] !== null) {
                $interno['rec3'] = $comp[3]['rec'];
            }
            if ($comp['rf'] !== null) {
                $interno['pf'] = $comp['rf'];
            }
            $snapshots[self::GABRIEL . '|' . mb_strtolower($nome)] = $this->snapshot(self::GABRIEL, $nome, $interno);
            $externas[self::GABRIEL][$mid] = [1 => $comp[1]['mt'], 2 => $comp[2]['mt']];
        }

        $linha = $this->linha($snapshots, $externas, $this->regra2020());
        $this->conferirComponentes($esperado, $linha, 'Gabriel');
        $this->assertNotContains('Notas incompletas', $linha['pendencias']);
        $this->assertSame('reprovado_rendimento', $linha['situacao'], 'oráculo: reprovado em Biologia');
    }

    /**
     * (a) Gabriel sem nenhuma linha no boletim desta escola: só as notas da escola de origem.
     * Antes da correção, o fechamento nem lia essas notas e o aluno ficava em "Notas incompletas".
     */
    public function testGabrielSoComNotasDeOrigemSaiDaPendencia(): void
    {
        $csv = $this->fixtures . '/gabriel-origem-2020.csv';
        $esperado = $this->tabela($this->rodarOraculo($this->oraculo . '/regra-2020.json', $csv), 'Gabriel (6738)');
        $externas = [];
        foreach ($this->notasDoCsv($csv, 'Gabriel (6738)') as $nome => $comp) {
            $externas[self::GABRIEL][self::MATERIAS[$nome]] = [1 => $comp[1]['mt'], 2 => $comp[2]['mt'], 3 => $comp[3]['mt']];
        }

        $linha = $this->linha($this->colegaComLayout(), $externas, $this->regra2020());
        $this->conferirComponentes($esperado, $linha, 'Gabriel só com origem');
        $this->assertSame([], $linha['pendencias']);
        $this->assertSame('aprovado', $linha['situacao']);
        $this->assertSame('aprovados', ResultadoHomologacaoService::grupoDoResumo($linha['situacao']));
    }

    /** (a) Luana, que nunca veio: "Não compareceu", fora das pendências e dos aprovados. */
    public function testLuanaNaoCompareceuSaiDasPendenciasEDosAprovados(): void
    {
        $linha = $this->linha($this->colegaComLayout(), [], $this->regra2020(), [['materia_id' => null, 'tipo' => 'nao_compareceu']]);

        $this->assertSame('nao_compareceu', $linha['situacao']);
        $this->assertSame('Não compareceu', $linha['rotulo']);
        $this->assertSame([], $linha['pendencias']);
        $this->assertSame('outros', ResultadoHomologacaoService::grupoDoResumo($linha['situacao']));
        $this->assertArrayHasKey('nao_compareceu', ResultadoAcademico::ESPECIAIS);
    }

    /** (a) Aproveitamento sem nota não é aprovado, e a pendência diz o caminho. Com nota, calcula. */
    public function testAproveitamentoSemNotaNuncaContaComoAprovado(): void
    {
        $especial = [['materia_id' => null, 'tipo' => 'aproveitamento']];
        $sem = $this->linha($this->colegaComLayout(), [], $this->regra2020(), $especial);
        $this->assertNotSame('aprovados', ResultadoHomologacaoService::grupoDoResumo($sem['situacao']));
        $this->assertNotEmpty($sem['pendencias']);
        $this->assertStringContainsString('Notas incompletas', $sem['pendencias'][0]);
        $this->assertStringContainsString('escola de origem', $sem['pendencias'][0]);

        $externas = [self::GABRIEL => [11 => [1 => 7.0, 2 => 7.0, 3 => 7.0], 12 => [1 => 7.0, 2 => 7.0, 3 => 7.0], 13 => [1 => 7.0, 2 => 7.0, 3 => 7.0]]];
        $com = $this->linha($this->colegaComLayout(), $externas, $this->regra2020(), $especial);
        $this->assertSame('aprovado', $com['situacao'], 'com as notas de origem, o resultado é calculado');
        $this->assertSame([], $com['pendencias']);
    }

    /**
     * (b) Escola Modelo (pesos 3/3/4 por trimestre): Isabela chegou no T2 com o T1 da escola de
     * origem (8,0) e T2 e T3 daqui (6,5). Leonardo nunca veio: "Deixou de frequentar".
     */
    public function testEscolaModeloIsabelaELeonardo(): void
    {
        $dir = $this->oraculo . '/escola-modelo';
        $md = $this->rodarOraculo($dir . '/regra-escola-modelo.json', $dir . '/notas-alunos.csv', $dir . '/especiais.csv');
        $esperado = $this->tabela($md, '09 Isabela');
        $materias = array_keys($esperado);
        $ids = [];
        foreach ($materias as $i => $nome) {
            $ids[$nome] = 101 + $i;
        }

        $snapshots = $this->colegaComLayout($ids);
        $externas = [];
        foreach ($this->notasDoCsv($dir . '/notas-alunos.csv', '09 Isabela') as $nome => $comp) {
            $snapshots[self::GABRIEL . '|' . mb_strtolower($nome)] = $this->snapshot(self::GABRIEL, $nome, ['mt2' => $comp[2]['mt'], 'mt3' => $comp[3]['mt']], $ids);
            $externas[self::GABRIEL][$ids[$nome]] = [1 => $comp[1]['mt']];
        }
        $isabela = $this->linha($snapshots, $externas, $this->regraEscolaModelo(), [], $ids);
        $this->conferirComponentes($esperado, $isabela, 'Isabela');
        $this->assertSame([], $isabela['pendencias']);

        $this->assertStringContainsString("## 12 Leonardo\n\n**Resultado do ano: Deixou de frequentar**", $md);
        $leonardo = $this->linha($this->colegaComLayout($ids), [], $this->regraEscolaModelo(), [['materia_id' => null, 'tipo' => 'deixou_de_frequentar']], $ids);
        $this->assertSame('deixou_de_frequentar', $leonardo['situacao']);
        $this->assertSame('Deixou de frequentar', $leonardo['rotulo']);
        $this->assertSame([], $leonardo['pendencias']);
        $this->assertSame('outros', ResultadoHomologacaoService::grupoDoResumo($leonardo['situacao']));
    }

    /** (c) Regressão: Karina dispensada de Educação Física fica sem média nela e aprovada no resto. */
    public function testDispensaDeUmComponenteContinuaSemMedia(): void
    {
        $dir = $this->oraculo . '/escola-modelo';
        $md = $this->rodarOraculo($dir . '/regra-escola-modelo.json', $dir . '/notas-alunos.csv', $dir . '/especiais.csv');
        $esperado = $this->tabela($md, '11 Karina');
        $ids = [];
        foreach (array_keys($esperado) as $i => $nome) {
            $ids[$nome] = 101 + $i;
        }
        $snapshots = $this->colegaComLayout($ids);
        foreach ($this->notasDoCsv($dir . '/notas-alunos.csv', '11 Karina') as $nome => $comp) {
            $snapshots[self::GABRIEL . '|' . mb_strtolower($nome)] = $this->snapshot(self::GABRIEL, $nome, ['mt1' => $comp[1]['mt'], 'mt2' => $comp[2]['mt'], 'mt3' => $comp[3]['mt']], $ids);
        }
        $karina = $this->linha($snapshots, [], $this->regraEscolaModelo(), [['materia_id' => $ids['Educação Física'], 'tipo' => 'dispensado']], $ids);

        $porNome = array_column($karina['componentes'], null, 'materia_nome');
        $this->assertSame('dispensado', $porNome['Educação Física']['situacao']);
        $this->assertNull($porNome['Educação Física']['media_final']);
        $this->assertSame('Dispensado', $esperado['Educação Física']['situacao']);
        $this->assertSame('aprovado', $karina['situacao']);
        $this->assertSame([], $karina['pendencias']);
    }

    /**
     * (a) Decisão 8, o caso da 145: o 6781 só com notas de origem, e a de Língua Portuguesa só na
     * matéria-mãe. A mãe decide o ano (7,0, oráculo com a mãe como componente); as partes
     * ficam "—" e não geram pendência. Antes: a nota da mãe sumia e o aluno saía "Aprovado" com
     * três partes "Não avaliado".
     */
    public function testDecisao8NotaDeOrigemSoNaMateriaMae(): void
    {
        $csv = $this->fixtures . '/mae-6781-2019.csv';
        $esperado = $this->tabela($this->rodarOraculo($this->oraculo . '/regra-2019.json', $csv), 'Teste 0-C (6781)');
        $ids = self::IDS_LP;
        $externas = [self::GABRIEL => [
            $ids['História'] => [1 => 6.0, 2 => 7.0, 3 => 8.0],
            self::LP => [1 => 7.0, 2 => 7.0, 3 => 7.0],
        ]];

        $linha = $this->linha($this->colegaComLayout($ids), $externas, $this->regra2019(), [], $ids, self::MAES);
        $this->conferirComponentes($esperado, $linha, '6781');
        $porNome = array_column($linha['componentes'], null, 'materia_nome');
        foreach (['Gramática', 'Leitura e Literatura', 'Produção de Texto'] as $parte) {
            $this->assertNull($porNome[$parte]['media_final'], "$parte: \"—\" (a nota está na mãe)");
            $this->assertSame('Língua Portuguesa', $porNome[$parte]['coberta_pela_mae'] ?? null, $parte);
        }
        $this->assertSame([], ResultadoHomologacaoService::componentesSemNota($linha));
        $this->assertSame([], $linha['pendencias']);
        $this->assertSame('aprovado', $linha['situacao']);
        $this->assertContains(ResultadoHomologacaoService::avisoDaMae(self::MAES[self::LP]), $linha['avisos']);
        $this->assertStringContainsString('média das partes', ResultadoHomologacaoService::avisoDaMae(self::MAES[self::LP]));
        $this->assertStringContainsString('SOMA', ResultadoHomologacaoService::avisoDaMae(['modo' => 'soma'] + self::MAES[self::LP]));
    }

    /**
     * (b) Decisão 9, caso misto (2020): T1 e T2 da origem só na mãe; T3 lançado aqui por parte
     * (8,0 · 6,0 · 7,0). A mãe no T3 é a média das partes (modo "media" da linha de grupo) e a
     * média do ano é a da mãe: 6,0 · 7,0 · 7,0 → 6,7 (oráculo).
     */
    public function testDecisao9CasoMistoMaeDecideOAno(): void
    {
        $csv = $this->fixtures . '/mae-misto-2020.csv';
        $esperado = $this->tabela($this->rodarOraculo($this->oraculo . '/regra-2020.json', $csv), 'Misto (6738)');
        $ids = self::IDS_LP;
        $snapshots = $this->colegaComLayout($ids);
        foreach (['Gramática' => 8.0, 'Leitura e Literatura' => 6.0, 'Produção de Texto' => 7.0] as $parte => $mt3) {
            $snapshots[self::GABRIEL . '|' . mb_strtolower($parte)] = $this->snapshot(self::GABRIEL, $parte, ['mt3' => $mt3], $ids);
        }
        $snapshots[self::GABRIEL . '|história'] = $this->snapshot(self::GABRIEL, 'História', ['mt1' => 7.0, 'mt2' => 7.0, 'mt3' => 7.0], $ids);
        $externas = [self::GABRIEL => [self::LP => [1 => 6.0, 2 => 7.0]]];

        $linha = $this->linha($snapshots, $externas, $this->regra2020(), [], $ids, self::MAES);
        $this->conferirComponentes($esperado, $linha, 'misto');
        $porNome = array_column($linha['componentes'], null, 'materia_nome');
        $this->assertEqualsWithDelta(7.0, (float) ($porNome['Língua Portuguesa']['medias_periodo'][3] ?? 0), 0.001, 'T3 da mãe = média das partes');
        $this->assertNull($porNome['Gramática']['media_final'], 'parte sem T1 e T2: sem média anual própria');
        $this->assertSame([], $linha['pendencias']);
        $this->assertSame('aprovado', $linha['situacao']);
    }

    /**
     * (b) Escola Modelo (pesos 3/3/4): T1 da origem só na mãe (8,0); T2 e T3 daqui por parte.
     * Mãe: 8,0 · 7,0 · 6,0 → 6,9 (oráculo).
     */
    public function testDecisao9EscolaModeloComPesos(): void
    {
        $dir = $this->oraculo . '/escola-modelo';
        $esperado = $this->tabela($this->rodarOraculo($dir . '/regra-escola-modelo.json', $this->fixtures . '/mae-escola-modelo.csv'), 'Misto EM');
        $ids = self::IDS_LP;
        $snapshots = $this->colegaComLayout($ids);
        foreach (['Gramática' => [6.5, 6.0], 'Leitura e Literatura' => [7.5, 6.0], 'Produção de Texto' => [7.0, 6.0]] as $parte => [$t2, $t3]) {
            $snapshots[self::GABRIEL . '|' . mb_strtolower($parte)] = $this->snapshot(self::GABRIEL, $parte, ['mt2' => $t2, 'mt3' => $t3], $ids);
        }
        $snapshots[self::GABRIEL . '|história'] = $this->snapshot(self::GABRIEL, 'História', ['mt1' => 7.0, 'mt2' => 7.0, 'mt3' => 7.0], $ids);
        $externas = [self::GABRIEL => [self::LP => [1 => 8.0]]];

        $linha = $this->linha($snapshots, $externas, $this->regraEscolaModelo(), [], $ids, self::MAES);
        $this->conferirComponentes($esperado, $linha, 'Escola Modelo misto');
        $this->assertSame([], $linha['pendencias']);
    }

    /**
     * (c) Componente sem nota nenhuma: o 6781 sem a nota da mãe. As três partes entram em
     * "Notas incompletas", o aluno não conta como aprovado (oráculo: teste-0c-2019.csv).
     */
    public function testComponenteSemNotaGeraPendenciaENaoAprova(): void
    {
        $ids = self::IDS_LP;
        $externas = [self::GABRIEL => [$ids['História'] => [1 => 6.0, 2 => 7.0, 3 => 8.0]]];
        $linha = $this->linha($this->colegaComLayout($ids), $externas, $this->regra2019(), [], $ids, self::MAES);

        $this->assertSame('notas_incompletas', $linha['situacao']);
        $this->assertSame('Notas incompletas', $linha['rotulo']);
        $this->assertContains('Notas incompletas: Gramática, Leitura e Literatura, Produção de Texto', $linha['pendencias']);
        $this->assertContains('notas', $linha['pendencias_criticas']);
        $this->assertSame('outros', ResultadoHomologacaoService::grupoDoResumo($linha['situacao']));
    }

    // ------------------------------------------------------------------

    /**
     * @param array<string,array<string,mixed>> $snapshots
     * @param array<int,array<int,array<int,float>>> $externas
     * @param array{0:array<string,mixed>,1:list<array<string,mixed>>} $regraERecs
     * @param list<array<string,mixed>> $especiais
     * @param array<string,int>|null $ids
     * @return array<string,mixed>
     */
    private function linha(array $snapshots, array $externas, array $regraERecs, array $especiais = [], ?array $ids = null, array $maes = []): array
    {
        $ids ??= self::MATERIAS;
        [$regra, $recs] = $regraERecs;
        $porAluno = ResultadoHomologacaoService::notasDoAnoComOrigem([], $snapshots, [self::COLEGA, self::GABRIEL], $externas);

        $componentes = [];
        foreach ($ids as $nome => $id) {
            $componentes[] = ['id' => $id, 'nome' => $nome];
        }

        $motor = $this->getMockBuilder(ResultadoAcademicoService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['resolverRegra'])
            ->getMock();
        $motor->method('resolverRegra')->willReturn($regra);

        $ref = new \ReflectionClass(ResultadoHomologacaoService::class);
        $svc = $ref->newInstanceWithoutConstructor();
        foreach ([
            'model' => $this->createMock(ResultadoAcademico::class),
            'motor' => $motor,
            'db' => null,
            'snapshotPeriodoCache' => ['77:2020:ano:0' => true],
            'recuperacoesCache' => [(int) $regra['id'] => $recs],
        ] as $prop => $valor) {
            $ref->getProperty($prop)->setValue($svc, $valor);
        }

        return $ref->getMethod('montarLinhaPreview')->invoke(
            $svc,
            ['id' => self::GABRIEL, 'nome' => 'Aluno de teste'],
            ['id' => 77, 'nome' => 'Turma de teste', 'matriz_curricular_id' => 0],
            2020,
            ['tipo' => 'ano', 'numero' => 0, 'label' => 'Ano letivo', 'inicio' => '2020-02-03', 'fim' => '2020-12-11'],
            ['componentes' => $componentes, 'por_aluno' => $porAluno, 'nota_minima' => 6, 'maes' => $maes, 'externas' => $externas],
            [],
            ['sessao' => null, 'sessao_finalizada' => false, 'por_aluno' => []],
            [],
            $especiais,
            ['exigir_notas' => true, 'exigir_conselho' => false, 'exigir_frequencia' => false],
            true,
            []
        );
    }

    /**
     * Um colega da turma com o boletim gerado: é dele o layout das colunas do componente.
     *
     * @param array<string,int>|null $ids
     * @return array<string,array<string,mixed>>
     */
    private function colegaComLayout(?array $ids = null): array
    {
        $ids ??= self::MATERIAS;
        $out = [];
        foreach ($ids as $nome => $id) {
            $out[self::COLEGA . '|' . mb_strtolower($nome)] = $this->snapshot(self::COLEGA, $nome, ['mt1' => 7.0, 'mt2' => 7.0, 'mt3' => 7.0], $ids);
        }

        return $out;
    }

    /**
     * @param array<string,float> $notas
     * @param array<string,int>|null $ids
     * @return array<string,mixed>
     */
    private function snapshot(int $alunoId, string $nome, array $notas, ?array $ids = null): array
    {
        $ids ??= self::MATERIAS;

        return [
            'cel' => ['aluno_id' => $alunoId, 'chave' => mb_strtolower($nome), 'nome' => $nome, 'materia_id' => $ids[$nome]],
            'notas' => $notas,
            'colunas' => $this->layoutTrimestral(),
            'peso' => count($notas),
        ];
    }

    /** @return list<array<string,mixed>> */
    private function layoutTrimestral(): array
    {
        $colunas = [];
        foreach ([1, 2, 3] as $n) {
            $colunas[] = ['codigo' => "ap$n", 'layout_group' => "t$n", 'layout_type' => 'nota'];
            $colunas[] = ['codigo' => "mt$n", 'layout_group' => "t$n", 'layout_type' => 'media', 'source_type' => 'calculado'];
            $colunas[] = ['codigo' => "rec$n", 'layout_group' => "t$n", 'layout_type' => 'rec'];
        }
        $colunas[] = ['codigo' => 'ma', 'layout_group' => 'final', 'layout_type' => 'media', 'source_type' => 'calculado'];
        $colunas[] = ['codigo' => 'pf', 'layout_group' => 'final', 'layout_type' => 'rec'];

        return $colunas;
    }

    /** @return array{0:array<string,mixed>,1:list<array<string,mixed>>} */
    private function regra2020(): array
    {
        return [[
            'id' => 17,
            'nome' => 'Regra 17',
            'media_minima' => 6,
            'frequencia_minima' => 75,
            'usar_frequencia' => 0,
            'decimal_places' => 1,
            'round_mode' => 'none',
            'recuperacao_composicao' => 'maior_nota',
            'recuperacao_tipo' => 'final',
            // Como no cadastro de produção: a regra guarda o tipo do período, não a quantidade.
            'periodo_tipo' => 'trimestre',
        ], [
            ['quando' => 'periodo', 'efeito' => 'maior_nota', 'nota_minima' => 6],
            ['quando' => 'final', 'efeito' => 'media', 'nota_minima' => 6],
        ]];
    }

    /** @return array{0:array<string,mixed>,1:list<array<string,mixed>>} */
    private function regra2019(): array
    {
        return [[
            'id' => 18,
            'nome' => 'Regra 18',
            'media_minima' => 6,
            'frequencia_minima' => 75,
            'usar_frequencia' => 0,
            'decimal_places' => 1,
            'round_mode' => 'none',
            'recuperacao_composicao' => 'maior_nota',
            'recuperacao_tipo' => 'final',
            'periodos' => 3,
        ], [
            ['quando' => 'periodo', 'efeito' => 'maior_nota', 'nota_minima' => 6],
            ['quando' => 'final', 'efeito' => 'maior_nota', 'nota_minima' => 6],
        ]];
    }

    /** @return array{0:array<string,mixed>,1:list<array<string,mixed>>} */
    private function regraEscolaModelo(): array
    {
        return [[
            'id' => 21,
            'nome' => 'Escola Modelo',
            'media_minima' => 6,
            'frequencia_minima' => 75,
            'usar_frequencia' => 0,
            'decimal_places' => 1,
            'round_mode' => 'none',
            'recuperacao_composicao' => 'maior_nota',
            'recuperacao_tipo' => 'final',
            'periodos' => 3,
            'pesos_periodos' => [3, 3, 4],
        ], [
            ['quando' => 'periodo', 'efeito' => 'maior_nota', 'nota_minima' => 6, 'nota_maxima' => 6],
            ['quando' => 'final', 'efeito' => 'media', 'nota_minima' => 6],
        ]];
    }

    /**
     * @param array<string,array{nf:float,situacao:string}> $esperado
     * @param array<string,mixed> $linha
     */
    private function conferirComponentes(array $esperado, array $linha, string $quem): void
    {
        $porNome = array_column($linha['componentes'], null, 'materia_nome');
        foreach ($esperado as $nome => $e) {
            $this->assertArrayHasKey($nome, $porNome, "$quem · $nome");
            $c = $porNome[$nome];
            $this->assertNotNull($c['media_final'], "$quem · $nome: nota final");
            $this->assertEqualsWithDelta($e['nf'], (float) $c['media_final'], 0.001, "$quem · $nome: nota final");
            $codigo = ['Aprovado' => 'aprovado', 'Reprovado' => 'reprovado_rendimento', 'Aprovado após recuperação' => 'aprovado_recuperacao'][$e['situacao']] ?? $e['situacao'];
            $this->assertSame($codigo, $c['situacao'], "$quem · $nome: situação");
        }
    }

    /**
     * MT de cada período (instrumentos iguais na fixture), REC do período e RF.
     *
     * @return array<string,array<int|string,mixed>>
     */
    private function notasDoCsv(string $csv, string $aluno): array
    {
        $h = fopen($csv, 'r');
        $cab = fgetcsv($h, null, ',', '"', '');
        $out = [];
        $num = static fn ($v) => $v === null || $v === '' ? null : (float) str_replace(',', '.', $v);
        while (($row = fgetcsv($h, null, ',', '"', '')) !== false) {
            $r = array_combine($cab, $row);
            if ($r['aluno'] !== $aluno) {
                continue;
            }
            $comp = $r['componente'];
            $out[$comp] ??= ['rf' => null];
            if ($r['periodo'] === 'RF') {
                $out[$comp]['rf'] = $num($r['REC']);
                continue;
            }
            $inst = array_values(array_filter([$num($r['AP'] ?? null), $num($r['PT'] ?? null), $num($r['TA'] ?? null)], static fn ($v) => $v !== null));
            $this->assertSame(1, count(array_unique($inst)), "$aluno · $comp: a fixture usa instrumentos iguais");
            $out[$comp][(int) $r['periodo']] = ['mt' => $inst[0], 'rec' => $num($r['REC'])];
        }
        fclose($h);

        return $out;
    }

    private function rodarOraculo(string $regra, string $notas, ?string $especiais = null): string
    {
        $cmd = ['python3', '-I', $this->oraculo . '/oraculo.py', '--regra', $regra, '--notas', $notas];
        if ($especiais !== null) {
            array_push($cmd, '--especiais', $especiais);
        }
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->oraculo);
        $this->assertIsResource($proc);
        $saida = (string) stream_get_contents($pipes[1]);
        $erro = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($proc), $saida . $erro);

        return $saida;
    }

    /** @return array<string,array{nf:float,situacao:string}> */
    private function tabela(string $md, string $aluno): array
    {
        $ini = strpos($md, '## ' . $aluno);
        $this->assertNotFalse($ini, $aluno);
        $resto = substr($md, $ini + 3);
        $fim = strpos($resto, "\n## ");
        $trecho = $fim === false ? $resto : substr($resto, 0, $fim);
        $cab = [];
        $out = [];
        foreach (preg_split('/\R/', $trecho) ?: [] as $l) {
            if (!str_starts_with(trim($l), '|')) {
                continue;
            }
            $cel = array_map('trim', explode('|', trim(trim($l), '|')));
            if ($cab === []) {
                $cab = $cel;
                continue;
            }
            if (str_contains($cel[0], '---')) {
                continue;
            }
            $m = array_combine($cab, $cel);
            $situacao = trim(explode('(', $m['Situação'])[0]);
            if (!preg_match('/\*\*([0-9]+,[0-9]+)\*\*/', $m['NF'], $nf)) {
                $out[$m['Componente']] = ['nf' => 0.0, 'situacao' => $situacao];
                continue;
            }
            $out[$m['Componente']] = ['nf' => (float) str_replace(',', '.', $nf[1]), 'situacao' => $situacao];
        }
        $this->assertNotEmpty($out, $aluno);

        return $out;
    }
}
