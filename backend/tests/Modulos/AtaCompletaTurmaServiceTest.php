<?php

use App\Modulos\ModelosDocumentos\Services\AtaCompletaTurmaService;
use PHPUnit\Framework\TestCase;

final class AtaCompletaTurmaServiceTest extends TestCase
{
    /**
     * A ata completa é o modelo de ata do Colag, fora do projeto (decisão do Lucas, 10/12/2026):
     * nenhum teste de ata entra na conta da suíte. O que se testa é que ela não aparece nas
     * outras escolas (AtaCompletaSoNoColagTest).
     */
    protected function setUp(): void
    {
        $this->markTestSkipped('Ata fora do projeto (modelo do Colag).');
    }

    public function testTurmaPequenaCabeNumaFolhaSemDuplicarAluno(): void
    {
        $html = (new AtaCompletaTurmaService())->html($this->contexto($this->alunos(5), 3));

        $this->assertSame(1, substr_count($html, 'class="folha'));
        $this->assertStringNotContainsString('Página 1 de 1', $html);
        $this->assertStringContainsString('ATA CONSELHO FINAL - RENDIMENTO ESCOLAR', $html);
        $this->assertSame(1, substr_count($html, 'class="assinaturas"'));
        $this->assertSame(1, substr_count($html, '>Ana 1<'));
        $this->assertStringNotContainsString('cada aluno ocupa uma página', $html);
    }

    public function testTodosOsAlunosCabemNumaFolha(): void
    {
        $svc = new AtaCompletaTurmaService();
        foreach ([30, 50, 100] as $quantidade) {
            $html = $svc->html($this->contexto($this->alunos($quantidade), 2));
            $this->assertSame(1, substr_count($html, 'class="folha'), (string) $quantidade);
            $this->assertSame($quantidade, substr_count($html, 'td class="nome"'), (string) $quantidade);
            $this->assertSame(1, substr_count($html, 'class="assinaturas"'), (string) $quantidade);
            $this->assertStringNotContainsString('Página 1 de', $html);
        }
    }

    public function testMuitasDisciplinasQuebramNaHorizontalERepetemOAluno(): void
    {
        $linhas = [];
        for ($i = 1; $i <= 5; $i++) {
            $linhas[] = [
                'aluno' => ['id' => $i, 'nome' => 'Ana ' . $i, 'ra' => (string) $i],
                'situacao' => 'aprovado',
                'rotulo' => 'Aprovado',
                'frequencia' => ['percentual' => 90],
            ];
        }
        $html = (new AtaCompletaTurmaService())->html($this->contexto($linhas, 12));

        $this->assertSame(1, substr_count($html, 'class="folha'));
        $this->assertSame(1, substr_count($html, '>Ana 1<'));
        $this->assertStringContainsString('PORTUGUÊS', $html);
        $this->assertStringContainsString('DISCIPLINA 12', $html);
        $this->assertStringNotContainsString('Página ', $html);
        $this->assertSame(5, substr_count($html, 'td class="resultado"'));
        $this->assertStringContainsString('RESULTADO FINAL', $html);
    }

    public function testItinerarioNaoEntraNaAtaDoAnoRegular(): void
    {
        $linhas = [[
            'aluno' => ['id' => 1, 'nome' => 'Ana', 'ra' => '1'],
            'situacao' => 'aprovado',
            'rotulo' => 'Aprovado',
            'frequencia' => ['percentual' => 90],
            'regra' => ['media_minima' => 7],
            'componentes' => [
                ['materia_id' => 1, 'materia_nome' => 'Língua Portuguesa', 'media_final' => 8.0, 'ordem' => 1],
                ['materia_id' => 2, 'materia_nome' => 'Matemática', 'media_final' => 7.5, 'ordem' => 2],
                ['materia_id' => 3, 'materia_nome' => 'Física', 'media_final' => 8.2, 'ordem' => 3],
                ['materia_id' => 4, 'materia_nome' => 'Arte', 'media_final' => 9.0, 'ordem' => 4],
                ['materia_id' => 5, 'materia_nome' => 'Gramática', 'media_final' => 8.4, 'ordem' => 5],
                ['materia_id' => 9, 'materia_nome' => 'Atualidades e Geopolítica', 'media_final' => 9.5, 'ordem' => 6],
                ['materia_id' => 10, 'materia_nome' => 'Projeto de Vida', 'media_final' => 10, 'ordem' => 7],
            ],
        ]];
        $cadastro = [
            1 => ['tipo' => 'formacao_geral', 'pai_id' => 0, 'nome' => 'Língua Portuguesa'],
            2 => ['tipo' => 'formacao_geral', 'pai_id' => 0, 'nome' => 'Matemática'],
            3 => ['tipo' => 'formacao_geral', 'pai_id' => 0, 'nome' => 'Física'],
            4 => ['tipo' => 'formacao_geral', 'pai_id' => 0, 'nome' => 'Arte'],
            5 => ['tipo' => 'formacao_geral', 'pai_id' => 1, 'nome' => 'Gramática'],
            9 => ['tipo' => 'itinerario_formativo', 'pai_id' => 0, 'nome' => 'Atualidades e Geopolítica'],
            10 => ['tipo' => 'itinerario_formativo', 'pai_id' => 0, 'nome' => 'Projeto de Vida'],
        ];
        $filtradas = AtaCompletaTurmaService::linhasDoAnoRegular($linhas, $cadastro);
        $html = (new AtaCompletaTurmaService())->html(['linhas' => $filtradas, 'ano_letivo' => '2026', 'turma_nome' => '1ªA']);

        $this->assertStringContainsString('PORTUGUÊS', $html);
        $this->assertStringContainsString('MATEMÁTICA', $html);
        $this->assertStringContainsString('FÍSICA', $html);
        $this->assertStringContainsString('ARTE', $html);
        $this->assertStringNotContainsString('GEOPOLÍTICA', $html);
        $this->assertStringNotContainsString('PROJETO DE VIDA', $html);
        $this->assertStringNotContainsString('GRAMÁTICA', $html);
        $this->assertStringContainsString('>8,0<', $html);
        $this->assertSame(1, substr_count($html, 'class="folha'));

        $linhas[0]['componentes'][0]['media_final'] = null;
        $filtradas = AtaCompletaTurmaService::linhasDoAnoRegular($linhas, $cadastro);
        $html = (new AtaCompletaTurmaService())->html(['linhas' => $filtradas, 'ano_letivo' => '2026', 'turma_nome' => '1ªA']);
        $this->assertStringContainsString('PORTUGUÊS', $html);
        $this->assertStringContainsString('>8,4<', $html);
        $this->assertStringNotContainsString('GRAMÁTICA', $html);

        $linhas[0]['componentes'][0]['media_final'] = 5.0;
        $filtradas = AtaCompletaTurmaService::linhasDoAnoRegular($linhas, $cadastro);
        $html = (new AtaCompletaTurmaService())->html(['linhas' => $filtradas, 'ano_letivo' => '2026', 'turma_nome' => '1ªA']);
        $this->assertStringContainsString('>8,4<', $html);
        $this->assertStringNotContainsString('>5,0<', $html);
    }

    public function testQuemJaPassouDaMediaRecebeP(): void
    {
        $linha = $this->linha(1, 'Ana', 'recuperacao', 'Em recuperação', 8.2, null);
        $linha['regra'] = ['media_minima' => 6];
        $linha['componentes'][] = [
            'materia_id' => 2,
            'materia_nome' => 'Matemática',
            'media_final' => 7.1,
            'ordem' => 2,
        ];

        $this->assertTrue(AtaCompletaTurmaService::passouDaMedia($linha));
        $this->assertSame('P', AtaCompletaTurmaService::codigoResultado($linha));
        $html = (new AtaCompletaTurmaService())->html($this->contexto([$linha], 0));
        $this->assertStringContainsString('>P<', $html);
        $this->assertStringContainsString('>8,2<', $html);

        $linha['componentes'][0]['media_final'] = 5.4;
        $this->assertFalse(AtaCompletaTurmaService::passouDaMedia($linha));
        $this->assertSame('—', AtaCompletaTurmaService::codigoResultado($linha));

        $retido = $this->linha(3, 'Caio', 'reprovado_frequencia', 'Reprovado', 8.0, null);
        $retido['regra'] = ['media_minima' => 6];
        $this->assertTrue(AtaCompletaTurmaService::passouDaMedia($retido));
        $this->assertSame('R', AtaCompletaTurmaService::codigoResultado($retido));

        $semMinima = $this->linha(4, 'Davi', 'em_andamento', 'Em andamento', 8.0, null);
        $semMinima['componentes'][0]['situacao'] = 'aprovado';
        $semMinima['componentes'][] = [
            'materia_id' => 2,
            'materia_nome' => 'Matemática',
            'media_final' => 7.4,
            'situacao' => 'aprovado',
            'ordem' => 2,
        ];
        $this->assertSame('P', AtaCompletaTurmaService::codigoResultado($semMinima));
    }

    public function testNomesDasDisciplinasSaemNoMesmoTamanho(): void
    {
        $linhas = [[
            'aluno' => ['id' => 1, 'nome' => 'Ana', 'ra' => '1'],
            'situacao' => 'aprovado',
            'rotulo' => 'Aprovado',
            'frequencia' => ['percentual' => 90],
            'componentes' => [],
        ]];
        $html = (new AtaCompletaTurmaService())->html($this->contexto($linhas, 4));
        preg_match_all('/<th class="(?:disc|resultado)"[^>]*>\s*<img[^>]*width="(\d+)" height="(\d+)"/', $html, $imagens);
        $this->assertCount(5, $imagens[0]);
        $this->assertCount(1, array_unique($imagens[1]));
        $this->assertCount(1, array_unique($imagens[2]));
        $this->assertStringContainsString('margin-top: 46px', $html);
        $this->assertStringNotContainsString('PRELIMINAR', $html);
    }

    public function testLinhaUnicaDePortuguesDoBoletimEntraNaAta(): void
    {
        $linhas = [[
            'aluno' => ['id' => 1, 'nome' => 'Ana', 'ra' => '1'],
            'situacao' => 'aprovado',
            'rotulo' => 'Aprovado',
            'regra' => ['media_minima' => 6],
            'componentes' => [
                ['materia_id' => null, 'materia_nome' => 'Língua Portuguesa', 'media_final' => 8.6, 'ordem' => 1],
                ['materia_id' => 5, 'materia_nome' => 'Gramática', 'media_final' => 7.2, 'ordem' => 2],
                ['materia_id' => 2, 'materia_nome' => 'Matemática', 'media_final' => 7.5, 'ordem' => 3],
                ['materia_id' => 10, 'materia_nome' => 'Projeto de Vida', 'media_final' => 9, 'ordem' => 4],
            ],
        ]];
        $cadastro = [
            1 => ['tipo' => 'formacao_geral', 'pai_id' => 0, 'nome' => 'Língua Portuguesa'],
            2 => ['tipo' => 'formacao_geral', 'pai_id' => 0, 'nome' => 'Matemática'],
            5 => ['tipo' => 'formacao_geral', 'pai_id' => 1, 'nome' => 'Gramática'],
            10 => ['tipo' => 'itinerario_formativo', 'pai_id' => 0, 'nome' => 'Projeto de Vida'],
        ];
        $filtradas = AtaCompletaTurmaService::linhasDoAnoRegular($linhas, $cadastro);
        $filtradas = AtaCompletaTurmaService::linhasSomenteMaterias($filtradas, [5, 2], [10], $cadastro);
        $html = (new AtaCompletaTurmaService())->html(['linhas' => $filtradas, 'ano_letivo' => '2026', 'turma_nome' => '1ªA']);

        $this->assertStringContainsString('PORTUGUÊS', $html);
        $this->assertStringContainsString('>8,6<', $html);
        $this->assertStringContainsString('>7,5<', $html);
        $this->assertStringNotContainsString('GRAMÁTICA', $html);
        $this->assertStringNotContainsString('>7,2<', $html);
        $this->assertStringNotContainsString('PROJETO DE VIDA', $html);

        $linhas[0]['situacao'] = 'recuperacao';
        $linhas[0]['componentes'][0]['media_final'] = 5.4;
        $filtradas = AtaCompletaTurmaService::linhasDoAnoRegular($linhas, $cadastro);
        $filtradas = AtaCompletaTurmaService::linhasSomenteMaterias($filtradas, [5, 2], [10], $cadastro);
        $html = (new AtaCompletaTurmaService())->html(['linhas' => $filtradas, 'ano_letivo' => '2026', 'turma_nome' => '1ªA']);
        $this->assertStringContainsString('PORTUGUÊS', $html);
        $this->assertStringNotContainsString('>5,4<', $html);
        $this->assertStringNotContainsString('>7,2<', $html);
        $this->assertSame('—', AtaCompletaTurmaService::codigoResultado($filtradas[0]));
    }

    public function testMediaAnualAbreviaComoAColunaDoBoletim(): void
    {
        $svc = \App\Modulos\Fechamento\Services\ResultadoHomologacaoService::class;
        $this->assertSame(6.0, $svc::abreviarParaMeioPonto(6.125));
        $this->assertSame(6.0, $svc::abreviarParaMeioPonto(5.75));
        $this->assertSame(6.0, $svc::abreviarParaMeioPonto(5.875));
        $this->assertSame(6.5, $svc::abreviarParaMeioPonto(6.625));
        $this->assertSame(8.0, $svc::abreviarParaMeioPonto(8.125));
        $this->assertSame(8.0, $svc::abreviarParaMeioPonto(7.75));
        $this->assertSame(7.0, $svc::abreviarParaMeioPonto(6.875));
        $this->assertSame(6.5, $svc::abreviarParaMeioPonto(6.5));
        $this->assertSame(6.0, $svc::mediaAnualDoBoletim([7.0, 7.5, 4.0, 6.0]));
        $this->assertSame(6.5, $svc::mediaAnualDoBoletim([7.5, 6.0, 5.0, 7.5]));
        $this->assertSame(6.0, $svc::mediaAnualDoBoletim([7.5, 6.5, 3.5, 5.5]));
        $this->assertSame(7.0, $svc::mediaAnualDoBoletim([7.5, 7.0, 4.5, 8.5]));
        $this->assertSame(8.0, $svc::mediaAnualDoBoletim([8.5, 9.5, 7.0, 7.5]));
        $this->assertSame(6.5, $svc::mediaAnualDoBoletim([7.0, 7.5, 5.5, 6.5]));
    }

    public function testAlunoSemBoletimGeradoEntraNaAtaComAMediaDoBoletim(): void
    {
        $svc = \App\Modulos\Fechamento\Services\ResultadoHomologacaoService::class;
        $componentes = [
            ['id' => 2, 'nome' => 'Matemática'],
            ['id' => 1, 'nome' => 'Língua Portuguesa'],
        ];
        $porAluno = [
            46 => [
                'matemática' => ['nome' => 'Matemática', 'materia_id' => 2, 'media' => 10.0],
            ],
        ];
        $completo = $svc::incluirAlunosSemBoletimGerado($porAluno, [46, 50], $componentes);

        $this->assertSame(10.0, $completo[46]['matemática']['media']);
        $this->assertNull($completo[50]['matemática']['media']);
        $this->assertSame('Língua Portuguesa', $completo[50]['língua portuguesa']['nome']);
        $this->assertSame(2, $completo[50]['matemática']['materia_id']);

        $comps = [
            ['materia_id' => 2, 'materia_nome' => 'Matemática', 'media' => null, 'media_final' => null, 'ordem' => 1],
            ['materia_id' => 1, 'materia_nome' => 'Língua Portuguesa', 'media_final' => 9.5, 'ordem' => 2],
        ];
        $this->assertTrue($svc::componentesTemMediaVazia($comps));
        $preenchidos = $svc::preencherMediasVazias($comps, [
            'matemática' => 7.5,
            'língua portuguesa' => 1.0,
        ]);
        $this->assertSame(7.5, $preenchidos[0]['media']);
        $this->assertSame(7.5, $preenchidos[0]['media_final']);
        $this->assertSame(9.5, $preenchidos[1]['media_final']);
        $this->assertFalse($svc::componentesTemMediaVazia($preenchidos));

        $linha = $this->linha(50, 'Maria Eduarda Fracarolli', 'aprovado', 'Aprovado', null, null);
        $linha['componentes'] = $preenchidos;
        $linha['regra'] = ['media_minima' => 6];
        $html = (new AtaCompletaTurmaService())->html($this->contexto([$linha], 0));

        $this->assertStringContainsString('Maria Eduarda Fracarolli', $html);
        $this->assertStringContainsString('>7,5<', $html);
        $this->assertStringContainsString('>9,5<', $html);
        $this->assertStringContainsString('>P<', $html);
    }

    public function testPlanilhaRepeteAGradeDaAta(): void
    {
        $linha = $this->linha(1, 'Ana Silva', 'aprovado', 'Aprovado', 8.4, null);
        $linha['regra'] = ['media_minima' => 6];
        $linha['componentes'][] = [
            'materia_id' => 2,
            'materia_nome' => 'Matemática',
            'media_final' => 4.0,
            'ordem' => 2,
        ];
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $ctx = $this->contexto([$linha], 0);
        $ctx['logo_html'] = '<img src="data:image/png;base64,' . base64_encode((string) $png) . '" alt="Logo">';
        $bin = (new AtaCompletaTurmaService())->xlsx($ctx);
        $this->assertStringStartsWith('PK', $bin);
        $tmp = tempnam(sys_get_temp_dir(), 'ataxlsx');
        $this->assertNotFalse($tmp);
        file_put_contents($tmp, $bin);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tmp) === true);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $estilos = $zip->getFromName('xl/styles.xml');
        $logo = $zip->getFromName('xl/media/logo.png');
        $zip->close();
        unlink($tmp);
        $this->assertIsString($xml);
        $this->assertIsString($estilos);
        $this->assertStringContainsString('ATA CONSELHO FINAL - RENDIMENTO ESCOLAR', $xml);
        $this->assertStringContainsString('PORTUGUÊS', $xml);
        $this->assertStringContainsString('MATEMÁTICA', $xml);
        $this->assertStringContainsString('Ana Silva', $xml);
        $this->assertStringContainsString('8,4', $xml);
        $this->assertStringNotContainsString('4,0', $xml);
        $this->assertStringContainsString('>P</t>', $xml);
        $this->assertStringContainsString('DIRETOR DE ENSINO', $xml);
        $this->assertStringContainsString('SECRETÁRIA', $xml);
        $this->assertStringContainsString('width="38"', $xml);
        $this->assertStringContainsString('textRotation="90"', $estilos);
        $this->assertStringContainsString('mergeCell ref="C1:', $xml);
        $this->assertStringContainsString('NOME DO ALUNO', $xml);
        $this->assertSame($png, $logo);
        $this->assertStringContainsString('<drawing r:id="rId1"/>', $xml);
    }

    public function testAtaFicaNasMateriasDoBoletimOficial(): void
    {
        $linhas = [[
            'aluno' => ['id' => 1, 'nome' => 'Ana', 'ra' => '1'],
            'situacao' => 'aprovado',
            'rotulo' => 'Aprovado',
            'componentes' => [
                ['materia_id' => 1, 'materia_nome' => 'Língua Portuguesa', 'media_final' => 8.0, 'ordem' => 1],
                ['materia_id' => 2, 'materia_nome' => 'Matemática', 'media_final' => 7.5, 'ordem' => 2],
                ['materia_id' => 3, 'materia_nome' => 'Física', 'media_final' => 8.2, 'ordem' => 3],
                ['materia_id' => 9, 'materia_nome' => 'Projeto de Vida', 'media_final' => 10, 'ordem' => 4],
                ['materia_id' => 10, 'materia_nome' => 'Atualidades e Geopolítica', 'media_final' => 9, 'ordem' => 5],
            ],
        ]];
        $filtradas = AtaCompletaTurmaService::linhasSomenteMaterias($linhas, [1, 2, 3, 9], [9, 10]);
        $html = (new AtaCompletaTurmaService())->html(['linhas' => $filtradas, 'ano_letivo' => '2026', 'turma_nome' => '1ªA']);

        $this->assertStringContainsString('PORTUGUÊS', $html);
        $this->assertStringContainsString('MATEMÁTICA', $html);
        $this->assertStringContainsString('FÍSICA', $html);
        $this->assertStringNotContainsString('PROJETO DE VIDA', $html);
        $this->assertStringNotContainsString('GEOPOLÍTICA', $html);
        $this->assertStringContainsString('DIRETOR DE ENSINO', $html);
        $this->assertSame(1, substr_count($html, 'class="folha'));
    }

    public function testNotaConceitualNumericaETotaisSemContarDuasVezes(): void
    {
        $linhas = [
            $this->linha(1, 'Bia', 'aprovado', 'Aprovado', 9.5, null),
            $this->linha(2, 'Caio', 'aprovado_conselho', 'Aprovado pelo Conselho', null, 'B'),
            $this->linha(3, 'Davi', 'reprovado_rendimento', 'Reprovado por rendimento', 4.0, null),
            $this->linha(4, 'Eva', 'aprovado', 'Aprovado', 8.0, null, true),
            $this->linha(5, 'Ana', 'progressao_parcial', 'Progressão parcial/Dependência', 6.0, null),
            $this->linha(5, 'Ana duplicada', 'aprovado', 'Aprovado', 10, null),
            $this->linha(6, 'Fabio', 'desistente', 'Desistente/Cancelado', null, null),
        ];
        $svc = new AtaCompletaTurmaService();
        $html = $svc->html($this->contexto($linhas, 1));
        $totais = $svc->totais($linhas);

        $this->assertSame(6, $totais['total']);
        $this->assertSame(2, $totais['aprovados']);
        $this->assertSame(1, $totais['retidos']);
        $this->assertSame(1, $totais['transferidos']);
        $this->assertSame(1, $totais['progressao']);
        $this->assertSame(1, $totais['cancelados']);
        $this->assertStringContainsString('>9,5<', $html);
        $this->assertStringContainsString('>B<', $html);
        $this->assertStringContainsString('>P<', $html);
        $this->assertStringContainsString('>PC<', $html);
        $this->assertStringContainsString('>R<', $html);
        $this->assertStringContainsString('>TR<', $html);
        $this->assertStringContainsString('>D<', $html);
        $this->assertStringContainsString('(P) PROMOVIDO', $html);
        $this->assertStringContainsString('DIRETOR DE ENSINO', $html);
        $this->assertStringContainsString('>SECRETÁRIA<', $html);
        $this->assertStringNotContainsString('Ana duplicada', $html);
        $this->assertSame(1, substr_count($html, 'class="assinaturas"'));
    }

    public function testSiglaDoCadastroDoGlossarioEDoNome(): void
    {
        $linhas = [[
            'aluno' => ['id' => 1, 'nome' => 'Ana', 'ra' => '1'],
            'situacao' => 'aprovado',
            'rotulo' => 'Aprovado',
            'frequencia' => ['percentual' => 90],
            'componentes' => [
                ['materia_id' => 10, 'materia_nome' => 'Língua Portuguesa', 'media_final' => 8, 'ordem' => 1],
                ['materia_id' => 11, 'materia_nome' => 'Geografia', 'media_final' => 7, 'ordem' => 2],
                ['materia_id' => 12, 'materia_nome' => 'Educação Física', 'media_final' => 10, 'ordem' => 3],
            ],
        ]];
        $html = (new AtaCompletaTurmaService())->html([
            'linhas' => $linhas,
            'ano_letivo' => '2025',
            'escola_nome' => 'Escola Teste',
            'turma_nome' => '1º A',
            'siglas_cadastro' => [10 => 'PORT'],
            'glossario' => [['slug' => 'geografia', 'nome' => 'Geografia', 'sigla' => 'GEO']],
        ]);

        $this->assertStringContainsString('PORTUGUÊS', $html);
        $this->assertStringContainsString('GEOGRAFIA', $html);
        $this->assertStringContainsString('ED. FÍSICA', $html);
        $this->assertStringContainsString('(PC) PROMOVIDO PELO CONSELHO', $html);
    }

    public function testNotaAbaixoDaMediaFicaEmBranco(): void
    {
        $linha = $this->linha(1, 'Ana', 'reprovado_rendimento', 'Reprovado', 4.5, null);
        $linha['regra'] = ['media_minima' => 7];
        $linha['componentes'][] = [
            'materia_id' => 2,
            'materia_nome' => 'Matemática',
            'media_final' => 8.5,
            'ordem' => 2,
        ];
        $html = (new AtaCompletaTurmaService())->html($this->contexto([$linha], 0));

        $this->assertTrue(AtaCompletaTurmaService::notaAbaixoDaMedia(['media_final' => 4.5], 7));
        $this->assertFalse(AtaCompletaTurmaService::notaAbaixoDaMedia(['media_final' => 7.0], 7));
        $this->assertStringNotContainsString('>4,5<', $html);
        $this->assertStringContainsString('>8,5<', $html);
        $this->assertStringContainsString('>R<', $html);
    }

    public function testEmbutidoNoLayoutSoEntregaAGrade(): void
    {
        $html = (new AtaCompletaTurmaService())->html($this->contexto($this->alunos(20), 3) + ['embutido' => true]);

        $this->assertStringNotContainsString('Página ', $html);
        $this->assertStringNotContainsString('class="folha', $html);
        $this->assertStringNotContainsString('class="assinaturas"', $html);
        $this->assertStringNotContainsString('@page', $html);
        $this->assertStringNotContainsString('<style', $html);
        $this->assertSame(20, substr_count($html, 'td class="nome"'));
        $this->assertStringContainsString('class="ata"', $html);
    }

    public function testJanelasCobremTodosOsAlunosSemSobrepor(): void
    {
        foreach ([5, 9, 30, 50, 100] as $total) {
            $visto = [];
            foreach (AtaCompletaTurmaService::janelas($total) as $janela) {
                for ($i = $janela[0]; $i < $janela[0] + $janela[1]; $i++) {
                    $this->assertArrayNotHasKey($i, $visto, (string) $total);
                    $visto[$i] = true;
                }
            }
            $this->assertCount($total, $visto, (string) $total);
        }
    }

    /**
     * @param list<array<string,mixed>> $linhas
     * @return array<string,mixed>
     */
    private function contexto(array $linhas, int $disciplinas): array
    {
        if ($disciplinas > 0) {
            foreach ($linhas as $i => $linha) {
                if (!empty($linha['componentes'])) {
                    continue;
                }
                $comps = [];
                for ($d = 1; $d <= $disciplinas; $d++) {
                    $comps[] = [
                        'materia_id' => $d,
                        'materia_nome' => $d === 1 ? 'Língua Portuguesa' : 'Disciplina ' . $d,
                        'media_final' => 7.5,
                        'ordem' => $d,
                    ];
                }
                $linhas[$i]['componentes'] = $comps;
            }
        }

        return [
            'linhas' => $linhas,
            'ano_letivo' => '2025',
            'escola_nome' => 'Escola Teste',
            'escola_endereco' => 'Rua A, 10',
            'escola_docs' => 'CNPJ 00.000.000/0001-00 | Código INEP 12345678',
            'etapa' => 'Ensino Fundamental',
            'serie' => '5º ano',
            'turma_nome' => '5º A',
            'turno' => 'Manhã',
            'organizacao' => 'Ano letivo',
            'cidade_data' => 'Ribeirão Preto, 16 de novembro de 2026',
            'diretor_nome' => 'Diretora Ana',
            'secretario_nome' => 'Secretário João',
            'siglas_cadastro' => [1 => 'PORT'],
        ];
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function alunos(int $quantidade): array
    {
        $linhas = [];
        for ($i = 1; $i <= $quantidade; $i++) {
            $linhas[] = $this->linha($i, 'Ana ' . $i, 'aprovado', 'Aprovado', 8, null);
        }

        return $linhas;
    }

    /**
     * @return array<string,mixed>
     */
    private function linha(
        int $id,
        string $nome,
        string $situacao,
        string $rotulo,
        ?float $media,
        ?string $conceito,
        bool $transferido = false
    ): array {
        $comp = [
            'materia_id' => 1,
            'materia_nome' => 'Língua Portuguesa',
            'media_final' => $media,
            'ordem' => 1,
        ];
        if ($conceito !== null) {
            $comp['conceito'] = $conceito;
        }

        return [
            'aluno' => ['id' => $id, 'nome' => $nome, 'ra' => (string) $id, 'transferido' => $transferido ? 1 : 0],
            'situacao' => $transferido ? 'transferido' : $situacao,
            'rotulo' => $transferido ? 'Transferido' : $rotulo,
            'frequencia' => ['percentual' => 92.5],
            'componentes' => [$comp],
        ];
    }
}
