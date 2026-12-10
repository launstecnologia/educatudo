<?php

namespace Tests;

use App\Modulos\Fechamento\Services\CalculoResultadoService;
use App\Modulos\Fechamento\Services\LeituraCicloAnual;
use App\Modulos\Fechamento\Services\NotaFinalSaida;
use App\Modulos\Fechamento\Services\ResultadoHomologacaoService;
use App\Modulos\ModelosDocumentos\Services\DocumentoOficialService;
use App\Modulos\ModelosDocumentos\Services\HistoricoEscolarService;
use App\Modulos\VidaEscolar\Services\VidaEscolarService;
use PHPUnit\Framework\TestCase;

/**
 * O esperado é a saída do oráculo, não a tela.
 */
class CalculoResultadoServiceTest extends TestCase
{
    private string $oraculo;

    protected function setUp(): void
    {
        $this->oraculo = \Tests\Oraculo::dir() ?? dirname(__DIR__, 2) . '/especificacoes/oraculo';
    }

    public function testMelissa2020BateOOraculo(): void
    {
        $md = $this->rodarOraculo(
            $this->oraculo . '/regra-2020.json',
            $this->oraculo . '/melissa-2020.csv',
            null,
            $this->oraculo . '/conselho-2020.csv'
        );
        $regra = $this->regra($this->oraculo . '/regra-2020.json');
        $calc = CalculoResultadoService::calcular(
            $regra,
            $this->componentes($this->oraculo . '/melissa-2020.csv', 'Melissa (6710)'),
            ['decisao' => 'manter']
        );
        $tabela = $this->tabela($md, 'Melissa (6710)');
        $this->assertEqualsWithDelta($tabela['Física']['nf'], $calc['componentes']['Física']['nf'], 0.001);
        $this->assertSame($tabela['Física']['situacao'], $calc['componentes']['Física']['situacao']);
        $this->assertEqualsWithDelta($tabela['Matemática']['nf'], $calc['componentes']['Matemática']['nf'], 0.001);
        $this->assertFalse($calc['componentes']['Matemática']['convocado']);
        $this->assertStringContainsString('Preliminar do ano: Reprovado', $md);
        $this->assertSame('Reprovado', $calc['preliminar']);
        $this->assertSame('Reprovado', $calc['resultado']);
    }

    public function testEscolaModeloCenarioB(): void
    {
        $base = $this->oraculo . '/escola-modelo';
        $md = $this->rodarOraculo(
            $base . '/regra-escola-modelo.json',
            $base . '/notas-alunos.csv',
            $base . '/especiais.csv',
            $base . '/conselho.csv'
        );
        $regra = $this->regra($base . '/regra-escola-modelo.json');
        $especiais = $this->especiais($base . '/especiais.csv');
        $nomes = [
            '01 Ana Beatriz',
            '03 Camila',
            '07 Gabriela',
            '08 Heitor',
            '09 Isabela',
            '13 Marina',
            '10 João Pedro',
        ];
        foreach ($nomes as $aluno) {
            $calc = CalculoResultadoService::calcular(
                $regra,
                $this->componentes($base . '/notas-alunos.csv', $aluno),
                ['especiais' => $especiais[$aluno] ?? []]
            );
            if ($aluno === '10 João Pedro') {
                $this->assertStringContainsString('Resultado do ano: Transferido', $this->trecho($md, $aluno));
                $this->assertSame('Transferido', $calc['resultado']);
                continue;
            }
            $tabela = $this->tabela($md, $aluno);
            foreach ($tabela as $componente => $esperado) {
                $this->assertArrayHasKey($componente, $calc['componentes'], $aluno . ' ' . $componente);
                $this->assertEqualsWithDelta(
                    $esperado['nf'],
                    $calc['componentes'][$componente]['nf'],
                    0.001,
                    $aluno . ' ' . $componente
                );
            }
            $this->assertSame($this->preliminar($md, $aluno), $calc['preliminar'], $aluno);
        }
    }

    public function testBimestralSubstituiAMenorNotaVemDoOraculo(): void
    {
        $dir = sys_get_temp_dir() . '/calculo-bimestral-' . getmypid();
        mkdir($dir);
        $regraArq = $dir . '/regra.json';
        $notasArq = $dir . '/notas.csv';
        file_put_contents($regraArq, json_encode([
            'nome' => 'Bimestral substitui a menor nota',
            'periodos' => 4,
            'media_minima' => 6.0,
            'casas' => 1,
            'arredondamento' => 'half_up',
            'arredondamento_escopo' => 'cada_media',
            'frequencia_minima' => 75,
            'frequencia_modo' => 'total',
            'rec_periodo' => ['efeito' => 'menor_nota', 'abaixo_de' => 6.0],
            'rec_final' => ['efeito' => 'maior', 'abaixo_de' => 6.0],
            'nota_maxima' => 10,
        ], JSON_UNESCAPED_UNICODE));
        file_put_contents($notasArq, implode("\n", [
            'aluno,componente,area,periodo,AP,PT,TA,REC,faltas,aulas',
            'Aluno Bimestral,Matemática,,1,"4,00","8,00","4,00","7,00",0,4',
            'Aluno Bimestral,Matemática,,2,"7,00","7,00","7,00",,0,4',
            'Aluno Bimestral,Matemática,,3,"7,00","7,00","7,00",,0,4',
            'Aluno Bimestral,Matemática,,4,"7,00","7,00","7,00",,0,4',
        ]));
        $md = $this->rodarOraculo($regraArq, $notasArq);
        $tabela = $this->tabela($md, 'Aluno Bimestral');
        $calc = CalculoResultadoService::calcular(
            $this->regra($regraArq),
            $this->componentes($notasArq, 'Aluno Bimestral')
        );
        $this->assertEqualsWithDelta($tabela['Matemática']['nf'], $calc['componentes']['Matemática']['nf'], 0.001);
        $this->assertSame($tabela['Matemática']['situacao'], $calc['componentes']['Matemática']['situacao']);
        $this->assertSame($this->preliminar($md, 'Aluno Bimestral'), $calc['preliminar']);
    }

    public function testFrequenciaDaColunaEDaDecisaoSaoDoMesmoServico(): void
    {
        $sep = CalculoResultadoService::separarFrequencias([
            ['chave' => 'Gramática', 'aulas' => 6, 'faltas' => 0],
            ['chave' => 'Produção de Texto', 'aulas' => 6, 'faltas' => 0],
            ['chave' => 'Matemática', 'aulas' => 12, 'faltas' => 0],
            ['chave' => 'História', 'aulas' => 6, 'faltas' => 0],
            ['chave' => 'Biologia', 'aulas' => 6, 'faltas' => 0],
            ['chave' => 'Língua Inglesa', 'aulas' => 6, 'faltas' => 0],
            ['chave' => 'Educação Física', 'aulas' => 6, 'faltas' => 6],
        ], 'total');
        $this->assertEqualsWithDelta(0.0, $sep['por_chave']['Educação Física'], 0.001);
        $this->assertEqualsWithDelta(87.5, $sep['decisao'], 0.001);
    }

    public function testIntervaloDaFrequenciaAnualUsaOAnoLetivo(): void
    {
        $intervalo = CalculoResultadoService::intervaloDoAnoLetivo('2019-02-04', '2019-12-13', 2019);
        $this->assertSame('ano_letivo', $intervalo['origem']);
        $this->assertSame('2019-02-04', $intervalo['inicio']);
        $this->assertSame('2019-12-13', $intervalo['fim']);
        $this->assertNotSame('2019-01-01', $intervalo['inicio']);
    }

    public function testConvocacaoForaDaRegraGeraAvisoComMotivo(): void
    {
        $avisos = CalculoResultadoService::cruzarConvocacao(
            ['Física' => true],
            [
                'Matemática' => 'Lançada no boletim embora a média do ano já aprovasse',
                'Física' => 'Convocada pela regra',
            ]
        );
        $this->assertCount(1, $avisos);
        $this->assertSame('Matemática', $avisos[0]['componente']);
        $this->assertSame('fora_da_regra', $avisos[0]['tipo']);
        $this->assertStringContainsString('já aprovasse', $avisos[0]['motivo']);
    }

    public function testConselhoMantemANotaFinalESoMudaQuemReprovouPorRendimento(): void
    {
        $regra = [
            'periodos' => 3,
            'media_minima' => 6,
            'casas' => 1,
            'arredondamento' => 'half_up',
            'arredondamento_escopo' => 'cada_media',
            'frequencia_minima' => 75,
            'frequencia_modo' => 'total',
            'rec_periodo' => ['efeito' => 'maior', 'abaixo_de' => 6],
            'rec_final' => ['efeito' => 'media', 'abaixo_de' => 6],
        ];
        $calc = CalculoResultadoService::calcular($regra, [
            'Arte' => [
                'periodos' => [1 => ['mt' => 7], 2 => ['mt' => 7], 3 => ['mt' => 7]],
                'rf' => null,
                'aulas' => 10,
                'faltas' => 0,
            ],
            'História' => [
                'periodos' => [1 => ['mt' => 5.8], 2 => ['mt' => 5.8], 3 => ['mt' => 5.8]],
                'rf' => 5.5,
                'aulas' => 10,
                'faltas' => 0,
            ],
        ], ['decisao' => 'aprovado_conselho']);

        $this->assertSame('Aprovado', $calc['componentes']['Arte']['situacao']);
        $this->assertEqualsWithDelta(7.0, (float) $calc['componentes']['Arte']['nf'], 0.001);
        $this->assertEqualsWithDelta(5.7, (float) $calc['componentes']['História']['nf'], 0.001);
        $this->assertLessThan((float) $calc['componentes']['História']['ma'], (float) $calc['componentes']['História']['nf']);
        $this->assertSame('Aprovado pelo Conselho', $calc['componentes']['História']['situacao']);
        $this->assertSame('aprovado_conselho', $calc['componentes']['História']['codigo']);
        $this->assertSame('Aprovado pelo Conselho', $calc['resultado']);
        $this->assertSame('Aprovado', $calc['resultado_oficial']);
    }

    public function testConselhoNoSemestreNaoMarcaQuemJaPassouNemQuemReprovouPorFrequencia(): void
    {
        $regra = [
            'periodos' => 2,
            'media_minima' => 6,
            'casas' => 1,
            'arredondamento' => 'half_up',
            'arredondamento_escopo' => 'cada_media',
            'frequencia_minima' => 75,
            'frequencia_modo' => 'componente',
            'rec_periodo' => ['efeito' => 'maior', 'abaixo_de' => 6],
            'rec_final' => ['efeito' => 'maior', 'abaixo_de' => 6],
        ];
        $calc = CalculoResultadoService::calcular($regra, [
            'Gramática' => [
                'periodos' => [1 => ['mt' => 4, 'rec' => 7], 2 => ['mt' => 4]],
                'rf' => 8,
                'aulas' => 10,
                'faltas' => 0,
            ],
            'Educação Física' => [
                'periodos' => [1 => ['mt' => 8], 2 => ['mt' => 8]],
                'rf' => null,
                'aulas' => 10,
                'faltas' => 10,
            ],
        ], ['decisao' => 'aprovado_conselho']);

        $this->assertSame('Aprovado após recuperação', $calc['componentes']['Gramática']['situacao']);
        $this->assertEqualsWithDelta(8.0, (float) $calc['componentes']['Gramática']['nf'], 0.001);
        $this->assertSame('Reprovado por frequência', $calc['componentes']['Educação Física']['situacao']);
        $this->assertEqualsWithDelta(8.0, (float) $calc['componentes']['Educação Física']['nf'], 0.001);
        $this->assertNotSame('Aprovado pelo Conselho', $calc['resultado']);
        $this->assertSame('Aprovado', CalculoResultadoService::textoOficial('Aprovado pelo Conselho'));
        $this->assertSame('Aprovado', CalculoResultadoService::textoOficial('aprovado_conselho'));
    }

    public function testHomologadoNaoRecalcula(): void
    {
        $calc = CalculoResultadoService::calcular(
            ['media_minima' => 6, 'casas' => 1],
            ['Física' => ['periodos' => [1 => ['instrumentos' => ['AP' => 9]]], 'rf' => null]],
            [
                'homologado' => true,
                'resultado' => 'Reprovado',
                'snapshot' => ['Física' => ['nf' => 5.5]],
            ]
        );
        $this->assertTrue($calc['congelado']);
        $this->assertSame(5.5, $calc['componentes']['Física']['nf']);
        $this->assertSame('Reprovado', $calc['resultado']);
    }

    public function testFonteDaFrequenciaSegueAPrecedencia(): void
    {
        $soDiario = CalculoResultadoService::escolherFonteFrequencia(
            null,
            ['aulas' => 48, 'faltas' => 6],
            false,
            ['aulas' => 10, 'faltas' => 0]
        );
        $this->assertSame('diario', $soDiario['origem']);
        $consolidado = CalculoResultadoService::escolherFonteFrequencia(
            ['aulas' => 40, 'faltas' => 4],
            ['aulas' => 48, 'faltas' => 6],
            false,
            null
        );
        $this->assertSame('lancamento', $consolidado['origem']);
        $this->assertEqualsWithDelta(4.0, $consolidado['faltas'], 0.001);
    }

    public function testMediaPosRecuperacaoVemDaConfiguracaoDaColuna(): void
    {
        $notas = ['b1_mt' => 4, 'b1_rec' => 6, 'b1_mf' => 9];
        $antes = [
            ['codigo' => 'b1_mt', 'layout_group' => 'b1', 'layout_type' => 'media', 'media_pos_recuperacao' => false],
            ['codigo' => 'b1_rec', 'layout_group' => 'b1', 'layout_type' => 'rec'],
            ['codigo' => 'b1_mf', 'layout_group' => 'b1', 'layout_type' => 'media', 'media_pos_recuperacao' => true],
        ];
        $periodos = LeituraCicloAnual::periodosParaCalculo($notas, $antes);
        $this->assertSame(4.0, $periodos[1]['mt']);
        $this->assertSame(6.0, $periodos[1]['rec']);

        $soDepois = LeituraCicloAnual::periodosParaCalculo(
            ['b1_mf' => 5, 'b1_rec' => 6],
            [
                ['codigo' => 'b1_rec', 'layout_group' => 'b1', 'layout_type' => 'rec'],
                ['codigo' => 'b1_mf', 'layout_group' => 'b1', 'layout_type' => 'media', 'config' => ['media_pos_recuperacao' => true]],
            ]
        );
        $this->assertSame(5.0, $soDepois[1]['mt']);
        $this->assertNull($soDepois[1]['rec']);
    }

    public function testEfeitoDaRecuperacaoFinalVemDaLinhaCadastrada(): void
    {
        $regra = CalculoResultadoService::regraDoCadastro(
            [
                'recuperacao_composicao' => 'maior_nota',
                'media_minima' => 6,
                'decimal_places' => 1,
                'round_mode' => 'places',
                'periodos' => 3,
            ],
            [
                ['quando' => 'bimestre', 'efeito' => 'maior_nota', 'nota_minima' => 6],
                ['quando' => 'final', 'efeito' => 'composicao', 'nota_minima' => 6],
            ]
        );
        $this->assertSame('maior', $regra['rec_efeito']);
        $this->assertSame('media', $regra['rf_efeito']);
        $periodos = [
            1 => ['mt' => 5.8, 'rec' => null],
            2 => ['mt' => 5.8, 'rec' => null],
            3 => ['mt' => 5.8, 'rec' => null],
        ];
        $sobe = NotaFinalSaida::doFechamento($regra, $periodos, 7.0);
        $desce = NotaFinalSaida::doFechamento($regra, $periodos, 5.5);
        $this->assertEqualsWithDelta(6.4, $sobe['nf'], 0.001);
        $this->assertSame('Aprovado após recuperação', $sobe['rotulo']);
        $this->assertEqualsWithDelta(5.7, $desce['nf'], 0.001);
        $this->assertSame('Reprovado', $desce['rotulo']);
    }

    public function testFechamentoDoAnoNaoPedeRegraBimestral(): void
    {
        $ctx = ResultadoHomologacaoService::contextoDaRegra(
            ['id' => 142, 'curso_novo_id' => 1, 'serie_id' => 1],
            2020,
            ['tipo' => 'ano', 'numero' => 0],
            6710
        );
        $this->assertSame('ano', $ctx['periodo_tipo']);
        $this->assertNull($ctx['periodo_numero']);
        $this->assertSame(1, $ctx['curso_id']);
        $this->assertSame(1, $ctx['serie_id']);
        $trimestre = ResultadoHomologacaoService::contextoDaRegra(
            ['id' => 142, 'curso_novo_id' => 1, 'serie_id' => 1],
            2020,
            ['tipo' => 'trimestre', 'numero' => 2]
        );
        $this->assertSame('trimestre', $trimestre['periodo_tipo']);
        $this->assertSame(2, $trimestre['periodo_numero']);
    }

    public function testConsistenciaPeloCaminhoDeCadaSaida(): void
    {
        $regra = $this->regra($this->oraculo . '/regra-2020.json');
        $md = $this->rodarOraculo(
            $this->oraculo . '/regra-2020.json',
            $this->oraculo . '/melissa-2020.csv',
            null,
            $this->oraculo . '/conselho-2020.csv'
        );
        $esperado = $this->tabela($md, 'Melissa (6710)')['Física']['nf'];
        $ata = DocumentoOficialService::aplicarNotaDaAta([[
            'status' => 'em_andamento',
            'regra' => $regra,
            'componentes' => [[
                'nome' => 'Física',
                'media_final' => 1,
                'recuperacao' => 5.5,
                'periodos' => [
                    1 => ['mt' => 6.0, 'rec' => null],
                    2 => ['mt' => 5.5, 'rec' => 4.5],
                    3 => ['mt' => 5.0, 'rec' => 6.0],
                ],
            ]],
        ]]);
        $geracao = NotaFinalSaida::daGeracao($regra, [
            't1_mt' => 6.0,
            't2_mt' => 5.5,
            't2_rec' => 4.5,
            't3_mt' => 5.0,
            't3_rec' => 6.0,
            'rf' => 5.5,
        ], [
            ['codigo' => 't1_mt', 'layout_group' => 't1', 'layout_type' => 'media', 'media_pos_recuperacao' => false],
            ['codigo' => 't2_mt', 'layout_group' => 't2', 'layout_type' => 'media', 'media_pos_recuperacao' => false],
            ['codigo' => 't2_rec', 'layout_group' => 't2', 'layout_type' => 'rec'],
            ['codigo' => 't3_mt', 'layout_group' => 't3', 'layout_type' => 'media', 'media_pos_recuperacao' => false],
            ['codigo' => 't3_rec', 'layout_group' => 't3', 'layout_type' => 'rec'],
            ['codigo' => 'rf', 'layout_group' => 'final', 'layout_type' => 'rec'],
        ]);
        $daFicha = NotaFinalSaida::daFicha($regra, [
            1 => ['media' => 6.0],
            2 => ['media' => 5.5, 'recuperacao' => 4.5],
            3 => ['media' => 5.0, 'recuperacao' => 6.0],
        ], 5.5);
        $doPortal = VidaEscolarService::notaFinalDoPortal($regra, [
            1 => ['nota' => 6.0],
            2 => ['nota' => 5.5, 'recuperacao' => 4.5],
            3 => ['nota' => 5.0, 'recuperacao' => 6.0],
        ], 5.5, false);
        $doHistorico = HistoricoEscolarService::notaFinalHistorico($regra, [
            1 => 6.0,
            2 => ['mt' => 5.5, 'rec' => 4.5],
            3 => ['mt' => 5.0, 'rec' => 6.0],
        ], 5.5);
        $doFechamento = NotaFinalSaida::doFechamento($regra, [
            1 => ['mt' => 6.0, 'rec' => null],
            2 => ['mt' => 5.5, 'rec' => 4.5],
            3 => ['mt' => 5.0, 'rec' => 6.0],
        ], 5.5);

        $this->assertEqualsWithDelta($esperado, $geracao['nf'], 0.001);
        $this->assertEqualsWithDelta($esperado, $daFicha['nf'], 0.001);
        $this->assertEqualsWithDelta($esperado, $doPortal, 0.001);
        $this->assertEqualsWithDelta($esperado, $doHistorico['nf'], 0.001);
        $this->assertEqualsWithDelta($esperado, $doFechamento['nf'], 0.001);
        $this->assertEqualsWithDelta($esperado, $ata[0]['componentes'][0]['media_final'], 0.001);
        $this->assertNotSame(1.0, $ata[0]['componentes'][0]['media_final']);
    }

    /**
     * @return array<string,mixed>
     */
    private function regra(string $arquivo): array
    {
        $dados = json_decode((string) file_get_contents($arquivo), true);
        $this->assertIsArray($dados);

        return $dados;
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    private function componentes(string $arquivo, string $aluno): array
    {
        $handle = fopen($arquivo, 'rb');
        $this->assertNotFalse($handle);
        $cabecalho = fgetcsv($handle, null, ',', '"', '\\');
        $this->assertIsArray($cabecalho);
        $comps = [];
        while (($row = fgetcsv($handle, null, ',', '"', '\\')) !== false) {
            $item = [];
            foreach ($cabecalho as $i => $coluna) {
                $item[$coluna] = $row[$i] ?? '';
            }
            if (trim((string) $item['aluno']) !== $aluno) {
                continue;
            }
            $nome = trim((string) $item['componente']);
            if (!isset($comps[$nome])) {
                $comps[$nome] = [
                    'area' => trim((string) ($item['area'] ?? '')),
                    'periodos' => [],
                    'rf' => null,
                    'faltas' => 0.0,
                    'aulas' => 0.0,
                    'tem_freq' => false,
                ];
            }
            if (trim((string) ($item['aulas'] ?? '')) !== '') {
                $comps[$nome]['faltas'] += (float) str_replace(',', '.', (string) ($item['faltas'] ?? '0'));
                $comps[$nome]['aulas'] += (float) str_replace(',', '.', (string) $item['aulas']);
                $comps[$nome]['tem_freq'] = true;
            }
            $periodo = strtoupper(trim((string) $item['periodo']));
            if ($periodo === 'RF') {
                $comps[$nome]['rf'] = $this->decimal($item['REC'] ?? '');
                continue;
            }
            $comps[$nome]['periodos'][(int) $periodo] = [
                'instrumentos' => [
                    'AP' => $this->decimal($item['AP'] ?? ''),
                    'PT' => $this->decimal($item['PT'] ?? ''),
                    'TA' => $this->decimal($item['TA'] ?? ''),
                ],
                'rec' => $this->decimal($item['REC'] ?? ''),
            ];
        }
        fclose($handle);

        return $comps;
    }

    /**
     * @return array<string,array<string,string>>
     */
    private function especiais(string $arquivo): array
    {
        $handle = fopen($arquivo, 'rb');
        $this->assertNotFalse($handle);
        fgetcsv($handle, null, ',', '"', '\\');
        $out = [];
        while (($row = fgetcsv($handle, null, ',', '"', '\\')) !== false) {
            $aluno = trim((string) ($row[0] ?? ''));
            $comp = trim((string) ($row[1] ?? ''));
            $tipo = trim((string) ($row[2] ?? ''));
            $out[$aluno][$comp] = $tipo;
        }
        fclose($handle);

        return $out;
    }

    private function rodarOraculo(string $regra, string $notas, ?string $especiais = null, ?string $conselho = null): string
    {
        $cmd = ['python3', $this->oraculo . '/oraculo.py', '--regra', $regra, '--notas', $notas];
        if ($especiais !== null) {
            $cmd[] = '--especiais';
            $cmd[] = $especiais;
        }
        if ($conselho !== null) {
            $cmd[] = '--conselho';
            $cmd[] = $conselho;
        }
        $spec = [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = proc_open($cmd, $spec, $pipes, $this->oraculo);
        $this->assertIsResource($proc);
        $saida = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $codigo = proc_close($proc);
        $this->assertSame(0, $codigo, $saida);

        return (string) $saida;
    }

    /**
     * @return array<string,array{nf:float,situacao:string}>
     */
    private function tabela(string $md, string $aluno): array
    {
        $trecho = $this->trecho($md, $aluno);
        $linhas = preg_split('/\R/', $trecho) ?: [];
        $cabecalho = [];
        $out = [];
        foreach ($linhas as $linha) {
            if (!str_starts_with(trim($linha), '|')) {
                continue;
            }
            $celulas = array_map('trim', explode('|', trim($linha, '|')));
            if ($cabecalho === []) {
                if (($celulas[0] ?? '') === 'Componente') {
                    $cabecalho = $celulas;
                }
                continue;
            }
            if (str_contains($celulas[0] ?? '', '---')) {
                continue;
            }
            $map = [];
            foreach ($cabecalho as $i => $nome) {
                $map[$nome] = $celulas[$i] ?? '';
            }
            if (($map['Componente'] ?? '') === '' || str_contains($map['Componente'], '---')) {
                continue;
            }
            $out[$map['Componente']] = [
                'nf' => $this->negrito($map['NF'] ?? ''),
                'situacao' => trim(explode('(', $map['Situação'] ?? '')[0]),
            ];
        }
        $this->assertNotEmpty($out, $aluno);

        return $out;
    }

    private function trecho(string $md, string $aluno): string
    {
        $ini = strpos($md, '## ' . $aluno);
        $this->assertNotFalse($ini, $aluno);
        $resto = substr($md, $ini + 3);
        $fim = strpos($resto, "\n## ");
        if ($fim === false) {
            return $resto;
        }

        return substr($resto, 0, $fim);
    }

    private function preliminar(string $md, string $aluno): string
    {
        $trecho = $this->trecho($md, $aluno);
        $this->assertMatchesRegularExpression('/Preliminar do ano: ([^*]+)/', $trecho, $aluno);
        preg_match('/Preliminar do ano: ([^*]+)/', $trecho, $m);

        return trim($m[1]);
    }

    private function negrito(string $celula): float
    {
        $this->assertMatchesRegularExpression('/\*\*([0-9]+,[0-9]+)\*\*/', $celula, $celula);
        preg_match('/\*\*([0-9]+,[0-9]+)\*\*/', $celula, $m);

        return (float) str_replace(',', '.', $m[1]);
    }

    private function decimal(string $valor): ?float
    {
        $valor = trim(str_replace(',', '.', $valor));
        if ($valor === '') {
            return null;
        }

        return (float) $valor;
    }
}
