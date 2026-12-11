<?php

namespace Tests;

use App\Models\Education\ResultadoAcademico;
use App\Modulos\Fechamento\Services\CalculoResultadoService;
use App\Modulos\Fechamento\Services\ResultadoAcademicoService;
use App\Modulos\Fechamento\Services\ResultadoHomologacaoService;
use App\Modulos\ModelosDocumentos\Services\DocumentoOficialService;
use App\Modulos\ModelosDocumentos\Services\HistoricoEscolarService;
use App\Modulos\VidaEscolar\Services\GradeHistoricoOficial;
use PHPUnit\Framework\TestCase;

/**
 * Item 1: a decisão do conselho muda a situação das matérias reprovadas e o
 * resultado do ano; nunca a nota. Documento oficial e família leem "Aprovado".
 *
 * O caminho é o do fechamento (ResultadoHomologacaoService::montarLinhaPreview),
 * e o esperado é a saída do oráculo, não a tela.
 */
class ConselhoNaoMudaNotaTest extends TestCase
{
    private const CODIGO = [
        'Aprovado' => 'aprovado',
        'Aprovado após recuperação' => 'aprovado_recuperacao',
        'Aprovado pelo Conselho' => 'aprovado_conselho',
        'Reprovado' => 'reprovado_rendimento',
    ];

    private string $oraculo;
    private string $fixtures;

    protected function setUp(): void
    {
        $this->fixtures = __DIR__ . '/fixtures/item1';
        $dir = Oraculo::dir();
        if ($dir !== null) {
            $this->oraculo = $dir;
            return;
        }
        self::markTestSkipped('Oráculo não encontrado (defina EDUCA_ORACULO ou clone educa-especificacoes ao lado).');
    }

    /** (a) O caso do relatório: Emanuel, regra 18 de 2019, "Aprovado pelo conselho". */
    public function testEmanuelAprovadoPeloConselhoMantemARecuperacaoFinal(): void
    {
        $md = $this->rodarOraculo($this->oraculo . '/regra-2019.json', $this->fixtures . '/emanuel-2019.csv', $this->fixtures . '/conselho-emanuel-2019.csv');
        $esperado = $this->tabela($md, 'Emanuel (6744)');
        $linha = $this->fechamento($this->regra18(), $this->fixtures . '/emanuel-2019.csv', 'Emanuel (6744)', 'aprovado_conselho', true);

        $this->conferirComponentes($esperado, $linha, 'Emanuel');
        $this->assertSame('aprovado_conselho', $linha['situacao']);
        $this->assertStringContainsString('Depois do conselho (aprovado_conselho): Aprovado pelo Conselho', $md);
        $this->conferirDocumentosOficiais($linha);
    }

    /** (a) O mesmo Emanuel com um boletim sem as médias por período: a RF continua na nota. */
    public function testEmanuelSemMediasPorPeriodoTambemMantemARecuperacaoFinal(): void
    {
        $md = $this->rodarOraculo($this->oraculo . '/regra-2019.json', $this->fixtures . '/emanuel-2019.csv', $this->fixtures . '/conselho-emanuel-2019.csv');
        $esperado = $this->tabela($md, 'Emanuel (6744)');
        $linha = $this->fechamento($this->regra18(), $this->fixtures . '/emanuel-2019.csv', 'Emanuel (6744)', 'aprovado_conselho', false);

        $this->conferirComponentes($esperado, $linha, 'Emanuel sem períodos');
        $this->assertSame('aprovado_conselho', $linha['situacao']);
    }

    /** (a) "Manter": nada muda. */
    public function testEmanuelComManterContinuaReprovado(): void
    {
        $conselho = $this->tmp("aluno,decisao\nEmanuel (6744),manter\n");
        $md = $this->rodarOraculo($this->oraculo . '/regra-2019.json', $this->fixtures . '/emanuel-2019.csv', $conselho);
        $esperado = $this->tabela($md, 'Emanuel (6744)');
        $linha = $this->fechamento($this->regra18(), $this->fixtures . '/emanuel-2019.csv', 'Emanuel (6744)', 'manter', true);

        $this->conferirComponentes($esperado, $linha, 'Emanuel manter');
        $this->assertSame('reprovado_rendimento', $linha['situacao']);
    }

    /** (b) Sondas da regra A (RF = (Média + RF) ÷ 2): S07 aprovado pelo conselho, S08 retido. */
    public function testSondasDaRegraA(): void
    {
        $md = $this->rodarOraculo($this->oraculo . '/regra-A.json', $this->oraculo . '/sondas.csv', $this->oraculo . '/sondas-conselho.csv');
        $regra = $this->regraA();

        $s07 = $this->fechamento($regra, $this->oraculo . '/sondas.csv', 'S07 Conselho aprova', 'aprovado_conselho', true);
        $this->conferirComponentes($this->tabela($md, 'S07 Conselho aprova'), $s07, 'S07');
        $this->assertSame('aprovado_conselho', $s07['situacao']);
        $this->conferirDocumentosOficiais($s07);

        $s08 = $this->fechamento($regra, $this->oraculo . '/sondas.csv', 'S08 Retido', 'retido', true);
        $this->conferirComponentes($this->tabela($md, 'S08 Retido'), $s08, 'S08');
        $this->assertStringContainsString('Depois do conselho (retido): Retido', $md);
        $this->assertSame('reprovado_rendimento', $s08['situacao']);
        $this->assertSame('Retido', $s08['rotulo']);
    }

    /** (b) Organização bimestral, RF "sem baixar": aprova, retido e manter. */
    public function testBimestralComRecuperacaoFinalSemBaixar(): void
    {
        $notas = $this->fixtures . '/bimestral.csv';
        $md = $this->rodarOraculo($this->fixtures . '/regra-bimestral-sem-baixar.json', $notas, $this->fixtures . '/conselho-bimestral.csv');
        $regra = [
            'id' => 9101,
            'nome' => 'Bimestral sem baixar',
            'media_minima' => 6,
            'frequencia_minima' => 75,
            'usar_frequencia' => 0,
            'decimal_places' => 1,
            'round_mode' => 'none',
            'recuperacao_composicao' => 'maior_nota',
            'recuperacao_tipo' => 'final',
            'periodos' => 4,
        ];
        $recs = [
            ['quando' => 'periodo', 'efeito' => 'maior_nota', 'nota_minima' => 6],
            ['quando' => 'final', 'efeito' => 'media_sem_baixar', 'nota_minima' => 6],
        ];

        $b1 = $this->fechamento([$regra, $recs], $notas, 'B1 Conselho aprova', 'aprovado_conselho', true);
        $this->conferirComponentes($this->tabela($md, 'B1 Conselho aprova'), $b1, 'B1');
        $this->assertSame('aprovado_conselho', $b1['situacao']);

        $b2 = $this->fechamento([$regra, $recs], $notas, 'B2 Retido', 'retido', true);
        $this->conferirComponentes($this->tabela($md, 'B2 Retido'), $b2, 'B2');
        $this->assertSame('Retido', $b2['rotulo']);

        $b3 = $this->fechamento([$regra, $recs], $notas, 'B3 Manter', 'manter', true);
        $this->conferirComponentes($this->tabela($md, 'B3 Manter'), $b3, 'B3');
        $this->assertSame('reprovado_rendimento', $b3['situacao']);
    }

    /** A fonte única do efeito do conselho: só código de situação entra e sai, nunca nota. */
    public function testEfeitoDoConselhoEmCodigos(): void
    {
        $r = CalculoResultadoService::aplicarDecisaoConselho([
            'História' => 'reprovado_rendimento',
            'Geografia' => 'aprovado_recuperacao',
            'Arte' => 'aprovado',
        ], 'aprovado_conselho', true);
        $this->assertSame(['História' => 'aprovado_conselho', 'Geografia' => 'aprovado_recuperacao', 'Arte' => 'aprovado'], $r['componentes']);
        $this->assertSame('aprovado_conselho', $r['resultado']);

        $freq = CalculoResultadoService::aplicarDecisaoConselho([
            'História' => 'reprovado_rendimento',
            'Educação Física' => 'reprovado_frequencia',
        ], 'aprovado_conselho', true);
        // Ajuste 2 da volta do Item 2: a falta numa matéria é regra da escola, e o conselho aprova
        // quando a frequência geral passa dos 75% da LDB (o trinco é o terceiro argumento).
        $this->assertSame('aprovado_conselho', $freq['componentes']['Educação Física']);
        $this->assertSame('aprovado_conselho', $freq['resultado']);

        $semFreq = CalculoResultadoService::aplicarDecisaoConselho(['História' => 'reprovado_rendimento'], 'aprovado_conselho', false);
        $this->assertNull($semFreq['resultado']);

        $retido = CalculoResultadoService::aplicarDecisaoConselho(['Física' => 'reprovado_rendimento'], 'retido', true);
        $this->assertSame(['Física' => 'reprovado_rendimento'], $retido['componentes']);
        $this->assertSame('retido', $retido['resultado']);

        $manter = CalculoResultadoService::aplicarDecisaoConselho(['Física' => 'reprovado_rendimento'], 'manter', true);
        $this->assertNull($manter['resultado']);
    }

    /** O nome oficial sai do código, inclusive quando a escola deu outro nome interno. */
    public function testRotuloOficialPeloCodigo(): void
    {
        $this->assertSame('Aprovado', CalculoResultadoService::rotuloOficialDoCodigo('aprovado_conselho', 'Aprovado pelo Conselho de Classe'));
        $this->assertSame('Aprovado', CalculoResultadoService::rotuloOficialDoCodigo('Aprovado_Conselho', 'Aprovado pelo Conselho de Classe'));
        $this->assertSame(
            'Promovido',
            CalculoResultadoService::rotuloOficialDoCodigo('aprovado_conselho', 'Aprovado pelo Conselho', ['rotulos_oficiais' => ['aprovado_conselho' => 'Promovido']])
        );
        $this->assertSame('Aprovado após recuperação', CalculoResultadoService::rotuloOficialDoCodigo('aprovado_recuperacao', 'Aprovado após recuperação'));
        $this->assertSame('Retido', CalculoResultadoService::rotuloOficialDoCodigo('reprovado_rendimento', 'Retido'));
        $this->assertSame(
            'Aprovado',
            CalculoResultadoService::rotuloOficialDoCodigo('', 'Aprovado pelo Conselho de Classe', ['situacoes_json' => ['aprovado_conselho' => 'Aprovado pelo Conselho de Classe']])
        );
    }

    /** Histórico oficial (tela, PDF e grade): o resultado gravado como Aprovado_Conselho sai "Aprovado". */
    public function testHistoricoOficialImprimeAprovado(): void
    {
        $this->assertSame('Aprovado', HistoricoEscolarService::rotuloResultadoOficial('Aprovado_Conselho'));
        $this->assertSame('Retido', HistoricoEscolarService::rotuloResultadoOficial('Retido'));
        $labels = HistoricoEscolarService::rotulosResultadoOficiais();
        $this->assertSame('Aprovado', $labels['Aprovado_Conselho']);

        $m = new \ReflectionMethod(GradeHistoricoOficial::class, 'rotuloResultado');
        $this->assertSame('Aprovado', $m->invoke(null, 'Aprovado_Conselho'));
    }

    /**
     * Histórico emitido pela tela do aluno (EmissaoDocumentosAlunoService), que não
     * passa resultado_labels: o resultado do ano sai com o nome oficial, nunca o código.
     */
    public function testHistoricoEmitidoPeloAlunoNaoImprimeOCodigoDoConselho(): void
    {
        $pdf = (new \ReflectionClass(\App\Modulos\VidaEscolar\Services\VidaEscolarPdfService::class))->newInstanceWithoutConstructor();
        $m = new \ReflectionMethod($pdf, 'historicoOficialHtml');
        $dados = [
            'itens' => [
                ['ano_letivo' => '2019', 'serie_ano' => '1ª Série', 'componente' => 'História', 'resultado_valor' => '5,5'],
                ['ano_letivo' => '2020', 'serie_ano' => '2ª Série', 'componente' => 'História', 'resultado_valor' => '4,0'],
            ],
            'resultados' => [
                ['ano_letivo' => '2019', 'serie_ano' => '1ª Série', 'resultado' => 'Aprovado_Conselho'],
                ['ano_letivo' => '2020', 'serie_ano' => '2ª Série', 'resultado' => 'Retido'],
            ],
        ];
        $html = $m->invoke($pdf, $dados);
        $this->assertStringNotContainsStringIgnoringCase('conselho', $html);
        $this->assertStringContainsString('<td class="num">Aprovado</td>', $html);
        $this->assertStringContainsString('<td class="num">Retido</td>', $html);
    }

    // ------------------------------------------------------------------

    /**
     * @param array<string,array{nf:float,situacao:string}> $esperado
     * @param array<string,mixed> $linha
     */
    private function conferirComponentes(array $esperado, array $linha, string $quem): void
    {
        $porNome = [];
        foreach ($linha['componentes'] as $c) {
            $porNome[$c['materia_nome']] = $c;
        }
        $this->assertSame(array_keys($esperado), array_keys($porNome), $quem);
        foreach ($esperado as $nome => $e) {
            $c = $porNome[$nome];
            $this->assertEqualsWithDelta($e['nf'], (float) $c['media_final'], 0.001, "$quem · $nome: nota final");
            $this->assertSame(self::CODIGO[$e['situacao']] ?? $e['situacao'], $c['situacao'], "$quem · $nome: situação");
        }
    }

    /** @param array<string,mixed> $linha */
    private function conferirDocumentosOficiais(array $linha): void
    {
        $doc = (new \ReflectionClass(DocumentoOficialService::class))->newInstanceWithoutConstructor();
        $homologada = $linha + ['_homologado' => true];
        $comps = $linha['componentes'];

        $html = $doc->quadroNotasHtml($comps) . $doc->quadroBoletimFinalHtml($comps);
        $ficha = new \ReflectionMethod(DocumentoOficialService::class, 'quadroFichaHtml');
        $html .= $ficha->invoke($doc, $comps, $homologada);
        $this->assertStringNotContainsStringIgnoringCase('conselho', $html);

        $rotulo = new \ReflectionMethod(DocumentoOficialService::class, 'rotuloDocumento');
        $this->assertSame('Aprovado', $rotulo->invoke($doc, $linha['avaliado'], $homologada, true));
        $this->assertSame('Aprovado pelo Conselho', $rotulo->invoke($doc, $linha['avaliado'], $homologada, false));
    }

    /** @return array<string,mixed> */
    private function regra18(): array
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

    /** @return array<string,mixed> */
    private function regraA(): array
    {
        return [[
            'id' => 9017,
            'nome' => 'Regra A',
            'media_minima' => 6,
            'frequencia_minima' => 75,
            'usar_frequencia' => 0,
            'decimal_places' => 1,
            'round_mode' => 'none',
            'recuperacao_composicao' => 'composicao',
            'recuperacao_tipo' => 'final',
            'periodos' => 3,
        ], [
            ['quando' => 'periodo', 'efeito' => 'maior_nota', 'nota_minima' => 6],
            ['quando' => 'final', 'efeito' => 'composicao', 'nota_minima' => 6],
        ]];
    }

    /**
     * Monta a linha do fechamento anual pelo mesmo método que a tela usa.
     * O boletim entrega, por componente, a MA, a RF e (com $comPeriodos) a média de cada período.
     *
     * @param array{0:array<string,mixed>,1:list<array<string,mixed>>} $regraERecs
     * @return array<string,mixed>
     */
    private function fechamento(array $regraERecs, string $csv, string $aluno, string $decisao, bool $comPeriodos): array
    {
        [$regra, $recs] = $regraERecs;
        $notasAluno = $this->notasDoCsv($csv, $aluno, (int) $regra['periodos']);

        $motor = $this->getMockBuilder(ResultadoAcademicoService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['resolverRegra'])
            ->getMock();
        $motor->method('resolverRegra')->willReturn($regra);

        $ref = new \ReflectionClass(ResultadoHomologacaoService::class);
        $svc = $ref->newInstanceWithoutConstructor();
        $set = static function (string $prop, $valor) use ($ref, $svc): void {
            $p = $ref->getProperty($prop);
            $p->setValue($svc, $valor);
        };
        $set('model', $this->createMock(ResultadoAcademico::class));
        $set('motor', $motor);
        $set('db', null);
        $set('snapshotPeriodoCache', ['77:2019:ano:0' => true]);
        $set('recuperacoesCache', [(int) $regra['id'] => $recs]);

        $componentes = [];
        $porAluno = [];
        $id = 1;
        foreach ($notasAluno as $nome => $comp) {
            $componentes[] = ['id' => $id, 'nome' => $nome];
            $cel = [
                'materia_id' => $id,
                'media' => $comp['ma'],
                'recuperacao' => $comp['rf'],
            ];
            if ($comPeriodos) {
                $cel['periodos'] = $comp['periodos'];
            }
            $porAluno[mb_strtolower($nome)] = $cel;
            $id++;
        }
        $notas = ['componentes' => $componentes, 'por_aluno' => [6744 => $porAluno], 'nota_minima' => 6];

        $m = $ref->getMethod('montarLinhaPreview');

        return $m->invoke(
            $svc,
            ['id' => 6744, 'nome' => $aluno],
            ['id' => 77, 'nome' => 'Turma de teste', 'matriz_curricular_id' => 0],
            2019,
            ['tipo' => 'ano', 'numero' => 0, 'label' => 'Ano letivo', 'inicio' => '2019-02-04', 'fim' => '2019-12-13'],
            $notas,
            [],
            ['sessao' => ['id' => 1], 'sessao_finalizada' => true, 'por_aluno' => [6744 => $decisao]],
            [],
            [],
            ['exigir_notas' => true, 'exigir_conselho' => false, 'exigir_frequencia' => false],
            true,
            []
        );
    }

    /**
     * MT de cada período = média dos instrumentos (iguais na fixture), MA = média das MT
     * como o boletim grava (sem arredondar), RF = a nota da linha RF.
     *
     * @return array<string,array{ma:float,rf:?float,periodos:array<int,array{mt:float}>}>
     */
    private function notasDoCsv(string $csv, string $aluno, int $periodos): array
    {
        $h = fopen($csv, 'r');
        $cab = fgetcsv($h, null, ",", "\"", "");
        $out = [];
        while (($row = fgetcsv($h, null, ",", "\"", "")) !== false) {
            $r = array_combine($cab, $row);
            if ($r['aluno'] !== $aluno) {
                continue;
            }
            $comp = $r['componente'];
            $out[$comp] ??= ['ma' => null, 'rf' => null, 'periodos' => []];
            $num = static fn ($v) => $v === '' ? null : (float) str_replace(',', '.', $v);
            if ($r['periodo'] === 'RF') {
                $out[$comp]['rf'] = $num($r['REC']);
                continue;
            }
            $inst = array_filter([$num($r['AP']), $num($r['PT']), $num($r['TA'])], static fn ($v) => $v !== null);
            $this->assertSame(1, count(array_unique($inst)), "$aluno · $comp: a fixture usa instrumentos iguais");
            $rec = $num($r['REC']);
            $out[$comp]['periodos'][(int) $r['periodo']] = ['mt' => reset($inst), 'rec' => $rec];
        }
        fclose($h);
        foreach ($out as $comp => $c) {
            $this->assertCount($periodos, $c['periodos'], $comp);
            $out[$comp]['ma'] = array_sum(array_column($c['periodos'], 'mt')) / count($c['periodos']);
        }

        return $out;
    }

    private function tmp(string $conteudo): string
    {
        $arq = tempnam(sys_get_temp_dir(), 'item1') . '.csv';
        file_put_contents($arq, $conteudo);

        return $arq;
    }

    private function rodarOraculo(string $regra, string $notas, string $conselho): string
    {
        $cmd = ['python3', '-I', $this->oraculo . '/oraculo.py', '--regra', $regra, '--notas', $notas, '--conselho', $conselho];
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
            preg_match('/\*\*([0-9]+,[0-9]+)\*\*/', $m['NF'], $nf);
            $out[$m['Componente']] = [
                'nf' => (float) str_replace(',', '.', $nf[1]),
                'situacao' => trim(explode('(', $m['Situação'])[0]),
            ];
        }
        $this->assertNotEmpty($out, $aluno);

        return $out;
    }
}
