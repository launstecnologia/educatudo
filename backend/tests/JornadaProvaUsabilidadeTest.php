<?php

namespace Tests;

use PHPUnit\Framework\TestCase;

/**
 * Teste de usabilidade da jornada da prova (11/12/2026, Colégio Educa, evento REF #221).
 *
 * Cada teste trava um ajuste da lista: o que a tela manda ao servidor, o que ela mostra e o
 * diálogo único da plataforma (EducaDialogo) no lugar de confirm/alert/prompt nativos.
 */
class JornadaProvaUsabilidadeTest extends TestCase
{
    private function arquivo(string $relativo): string
    {
        $caminho = dirname(__DIR__) . '/' . $relativo;
        $this->assertFileExists($caminho);

        return (string) file_get_contents($caminho);
    }

    /** Corpo JS de uma função nomeada de uma view (do "function nome(" até a chave que fecha). */
    private function funcaoJs(string $codigo, string $nome): string
    {
        $ini = strpos($codigo, 'function ' . $nome . '(');
        $this->assertNotFalse($ini, "função {$nome} não encontrada");
        $abre = strpos($codigo, '{', $ini);
        $nivel = 0;
        for ($i = $abre, $n = strlen($codigo); $i < $n; $i++) {
            if ($codigo[$i] === '{') {
                $nivel++;
            } elseif ($codigo[$i] === '}') {
                $nivel--;
                if ($nivel === 0) {
                    return substr($codigo, $ini, $i - $ini + 1);
                }
            }
        }
        $this->fail("função {$nome} sem fim");
    }

    // ── Reprovar prova ──────────────────────────────────────────────────────

    public function testReprovarNaTelaDoBlocoPedeEEnviaOMotivo(): void
    {
        $view = $this->arquivo('app/Modulos/provas/Views/admin/blocks/manage.php');
        $js = $this->funcaoJs($view, 'reprovarProva');

        $this->assertStringContainsString('EducaDialogo.pedirTexto', $js, 'a tela tem que pedir o motivo');
        $this->assertStringContainsString('obrigatorio: true', $js);
        $this->assertStringContainsString('motivo_reprovacao: motivo', $js, 'o motivo tem que ir no corpo do POST');
    }

    public function testControllerContinuaExigindoMotivoNoMesmoCampo(): void
    {
        $controller = $this->arquivo('app/Modulos/provas/Controllers/ExamController.php');

        $this->assertStringContainsString("\$input['motivo_reprovacao']", $controller);
        $this->assertStringContainsString('O motivo da reprovação é obrigatório.', $controller);
    }

    public function testEditorDoProfessorMostraOMotivoDaReprovacao(): void
    {
        $view = $this->arquivo('app/Modulos/provas/Views/professor/edit.php');

        $this->assertMatchesRegularExpression("/status'\\] \\?\\? ''\\) === 'reprovada' && !empty\\(\\\$prova\\['motivo_reprovacao'\\]\\)/", $view);
        $this->assertStringContainsString("htmlspecialchars(\$prova['motivo_reprovacao'])", $view);
    }

    // ── Imagem embutida na questão do banco ─────────────────────────────────

    private const PNG_1PX = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    public function testFiguraEmbutidaDaQuestaoDoBancoApareceNaProva(): void
    {
        // (a) Questão 95108 (FUVEST 2018, heredogramas): figuras em data URI no meio do texto.
        $enunciado = '<p>Os heredogramas representam quatro famílias, em que ocorrem pessoas com surdez '
            . '<img src="' . self::PNG_1PX . '" width="58" height="19"></p>'
            . '<p style="text-align:center;"><img src="' . self::PNG_1PX . '" width="171" height="192"></p>'
            . '<p>A(s) família(s) em que o padrão de herança permite afastar a possibilidade...</p>';

        $importado = \App\Utils\HtmlSanitizer::cleanEnunciadoWithImages($enunciado);
        $exibido = \App\Core\LayoutHelper::renderEnunciadoProva($importado);

        $this->assertSame(2, substr_count($exibido, '<img src="data:image/png;base64,'), $exibido);
    }

    public function testFiguraEmbutidaEmOutroFormatoEFiltrosDeSeguranca(): void
    {
        // (b) JPEG numa alternativa; SVG e javascript: continuam fora.
        $jpeg = 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBD';
        $html = '<p>Alternativa <img src="' . $jpeg . '"></p>'
            . '<p><img src="data:image/svg+xml;base64,PHN2Zy8+"></p>'
            . '<p><img src="javascript:alert(1)"></p>';

        $exibido = \App\Core\LayoutHelper::renderEnunciadoProva($html);

        $this->assertStringContainsString('<img src="' . $jpeg . '"', $exibido);
        $this->assertStringNotContainsString('svg+xml', $exibido);
        $this->assertStringNotContainsString('javascript:', $exibido);
        $this->assertTrue(\App\Utils\HtmlSanitizer::dataUriImagemRaster('data:image/webp;base64,UklGR'));
        $this->assertFalse(\App\Utils\HtmlSanitizer::dataUriImagemRaster('data:text/html;base64,PGI+'));
    }

    // ── Gabarito na transcrição ─────────────────────────────────────────────

    private function transcricao(): \App\Modulos\provas\Services\TranscricaoQuestaoArquivoService
    {
        return (new \ReflectionClass(\App\Modulos\provas\Services\TranscricaoQuestaoArquivoService::class))
            ->newInstanceWithoutConstructor();
    }

    private function questao(int $numero, int $alternativas = 5): array
    {
        $alts = [];
        for ($i = 0; $i < $alternativas; $i++) {
            $alts[] = ['texto' => 'opção ' . chr(65 + $i), 'correta' => 0, 'ordem' => $i];
        }

        return ['numero' => $numero, 'enunciado' => 'Questão ' . $numero, 'tipo' => 'multipla_escolha', 'alternativas' => $alts];
    }

    private function letraMarcada(array $questao): string
    {
        foreach ($questao['alternativas'] as $i => $a) {
            if (!empty($a['correta'])) {
                return chr(65 + $i);
            }
        }

        return '';
    }

    public function testTranscricaoCasaOGabaritoPeloNumeroImpressoDaQuestao(): void
    {
        // (a) A imagem do teste: questões 4 e 5 da prova original e "Gabarito: 4-B, 5-C".
        $texto = "4. Qual organela realiza a fotossíntese?\nA) ...\n5. Qual é a função da mitocôndria?\nA) ...\nGabarito: 4-B, 5-C";
        $saida = $this->transcricao()->aplicarGabaritoCompacto($texto, [$this->questao(4), $this->questao(5)]);

        $this->assertSame(['B', 'C'], array_map([$this, 'letraMarcada'], $saida));
    }

    public function testTranscricaoSemNumeracaoLidaUsaAOrdemDaChaveENaoConfundeArtigo(): void
    {
        $servico = $this->transcricao();
        // (b) Numeração não lida (0) e chave da 11 à 13 numa folha à parte, com formatos variados.
        $texto = "GABARITO\n11. C\n12) a\n13 – E\n";
        $saida = $servico->aplicarGabaritoCompacto($texto, [$this->questao(0), $this->questao(0), $this->questao(0)]);
        $this->assertSame(['C', 'A', 'E'], array_map([$this, 'letraMarcada'], $saida));

        // "A" artigo no começo do enunciado não é resposta.
        $this->assertSame([], $servico->gabaritoCompacto("Marque no gabarito.\n1. A fotossíntese ocorre\n2. A respiração"));
        // Questão dissertativa ou letra que não existe fica sem marcação.
        $saida = $servico->aplicarGabaritoCompacto('Gabarito: 1-E', [$this->questao(1, 4)]);
        $this->assertSame('', $this->letraMarcada($saida[0]));
    }

    // ── Questão sem gabarito ────────────────────────────────────────────────

    private function provaComQuestoes(array $questoes): \App\Modulos\Provas\Models\Exam
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE provas_questoes (id INTEGER PRIMARY KEY, prova_id INT, tipo TEXT, invalidada INT DEFAULT 0, ordem INT)');
        $pdo->exec('CREATE TABLE provas_alternativas (id INTEGER PRIMARY KEY AUTOINCREMENT, questao_id INT, correta INT, ordem INT)');
        foreach ($questoes as $i => [$id, $tipo, $correta, $invalidada]) {
            $pdo->exec("INSERT INTO provas_questoes VALUES ($id, 9, '$tipo', $invalidada, $i)");
            for ($a = 0; $a < 4; $a++) {
                $c = $correta === $a ? 1 : 0;
                $pdo->exec("INSERT INTO provas_alternativas (questao_id, correta, ordem) VALUES ($id, $c, $a)");
            }
        }
        $db = $this->createMock(\App\Core\Database::class);
        $db->method('fetchAll')->willReturnCallback(static function (string $sql, array $p = []) use ($pdo) {
            $st = $pdo->prepare($sql);
            $st->execute($p);

            return $st->fetchAll(\PDO::FETCH_ASSOC);
        });
        $model = (new \ReflectionClass(\App\Modulos\Provas\Models\Exam::class))->newInstanceWithoutConstructor();
        $prop = new \ReflectionProperty($model, 'db');
        $prop->setValue($model, $db);

        return $model;
    }

    public function testQuestoesSemGabaritoBloqueiamEnvioEAprovacao(): void
    {
        // (a) Prova 9: as duas transcritas (posições 4 e 5) entraram sem alternativa correta.
        $model = $this->provaComQuestoes([
            [88, 'multipla_escolha', 1, 0], [89, 'multipla_escolha', 3, 0], [91, 'multipla_escolha', 2, 0],
            [92, 'multipla_escolha', null, 0], [93, 'multipla_escolha', null, 0],
        ]);
        $sem = $model->questoesSemGabarito(9);
        $this->assertSame([['id' => 92, 'numero' => 4], ['id' => 93, 'numero' => 5]], $sem);
        $this->assertSame('As questões 4 e 5 estão sem gabarito.', \App\Modulos\Provas\Models\Exam::fraseSemGabarito($sem));

        $controller = $this->arquivo('app/Modulos/provas/Controllers/ExamController.php');
        $this->assertSame(2, substr_count($controller, '$semGabarito = $this->provaModel->questoesSemGabarito($id);'), 'envio e aprovação');
    }

    public function testDissertativaEInvalidadaNaoContamComoSemGabarito(): void
    {
        // (b) Dissertativa não tem alternativa; questão invalidada não entra na nota.
        $model = $this->provaComQuestoes([
            [1, 'dissertativa', null, 0], [2, 'verdadeiro_falso', null, 0], [3, 'multipla_escolha', null, 1],
        ]);
        $sem = $model->questoesSemGabarito(9);
        $this->assertSame([['id' => 2, 'numero' => 2]], $sem);
        $this->assertSame('A questão 2 está sem gabarito.', \App\Modulos\Provas\Models\Exam::fraseSemGabarito($sem));
    }

    // ── Rótulo do período ───────────────────────────────────────────────────

    /**
     * @dataProvider telasComPeriodo
     */
    public function testRotuloDoPeriodoVemDaOrganizacaoDoAnoNaoDeTextoFixo(string $relativo): void
    {
        // (a) Leitor do bloco 1321 (regra trimestral) mostrava "3º bimestre". (b) Resultados e assistente do aluno.
        $codigo = $this->arquivo($relativo);

        $this->assertDoesNotMatchRegularExpression("/\\. 'º bimestre'/u", $codigo, $relativo);
        $this->assertStringContainsString('rotuloVisivel(', $codigo, $relativo);
    }

    public static function telasComPeriodo(): array
    {
        return [
            'leitor do bloco' => ['app/Modulos/leitor-gabarito/Views/_paginas/bloco.php'],
            'resultados do bloco' => ['app/Modulos/provas/Views/admin/blocks/results_dashboard.php'],
            'assistente do aluno' => ['app/Modulos/provas/Services/ProvasAlunoAssistenteService.php'],
        ];
    }

    // ── Status e contadores ─────────────────────────────────────────────────

    public function testProvaEnviadaContaComoEnviadaNoBloco(): void
    {
        // (a) Prova 9 enviada (status 'enviada'): o bloco mostrava "Enviadas 0".
        $this->assertSame(['enviada', 'aguardando_aprovacao'], \App\Modulos\Provas\Models\Exam::STATUS_ENVIADA);
        $controller = $this->arquivo('app/Modulos/provas/Controllers/TeacherExamController.php');
        $this->assertDoesNotMatchRegularExpression("/=== 'aguardando_aprovacao'/", $controller);
        $this->assertGreaterThanOrEqual(4, substr_count($controller, 'Exam::STATUS_ENVIADA'));
    }

    public function testRotulosDoBlocoEDoProfessor(): void
    {
        $bloco = $this->arquivo('app/Modulos/provas/Views/admin/blocks/manage.php');
        $this->assertStringContainsString("'Aguardando professor'", $bloco, 'antes do prazo não é "Não enviada"');
        $this->assertStringNotContainsString("'reprovada' => 'Prova excluída'", $bloco);

        // (b) Card do professor: data da prova e prazo separados; cards contam os eventos listados.
        $professor = $this->arquivo('app/Modulos/provas/Views/professor/index.php');
        $this->assertStringContainsString('Data e horário da prova', $professor);
        $this->assertStringContainsString('Enviar à coordenação até', $professor);
        $controller = $this->arquivo('app/Modulos/provas/Controllers/ExamController.php');
        $this->assertStringContainsString("'total' => \$totalEventos,", $controller);
    }

    // ── Layout da prova ─────────────────────────────────────────────────────

    public function testLayoutRenumeraNaHoraEMantemARolagemAoMover(): void
    {
        $folha = $this->arquivo('app/Modulos/provas/Views/admin/blocks/_folha_layout.php');
        $this->assertStringContainsString("data-objetiva=\"1\"", $folha);
        $this->assertStringContainsString("'Questão ' + (++numero)", $folha, 'a prévia renumera sem salvar');

        $layout = $this->arquivo('app/Modulos/provas/Views/admin/blocks/layout.php');
        $this->assertStringContainsString('js-rotulo', $layout);
        $this->assertStringContainsString('papel.scrollTop += depois - antes', $layout, 'mover não pula para o topo');
        $this->assertStringNotContainsString('.barra-questao { opacity: 0; pointer-events: none; }', $layout, 'algo visível sem hover');
        $this->assertStringContainsString('content: "⇅ mover"', $layout, 'sem hover: etiqueta pequena que não cobre o enunciado');
    }

    // ── Coordenação: chave de correção, novo evento ─────────────────────────

    /** Serviço do leitor com o banco trocado por SQLite só com as alternativas. */
    private function leitorComAlternativas(array $corretas): \App\Modulos\LeitorGabarito\Services\LeitorGabaritoService
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE provas_alternativas (id INTEGER PRIMARY KEY AUTOINCREMENT, questao_id INT, correta INT, ordem INT)');
        foreach ($corretas as $questaoId => [$total, $correta]) {
            for ($a = 0; $a < $total; $a++) {
                $c = $correta === $a ? 1 : 0;
                $pdo->exec("INSERT INTO provas_alternativas (questao_id, correta, ordem) VALUES ($questaoId, $c, $a)");
            }
        }
        $db = $this->createMock(\App\Core\Database::class);
        $db->method('fetchAll')->willReturnCallback(static function (string $sql, array $p = []) use ($pdo) {
            $st = $pdo->prepare($sql);
            $st->execute($p);

            return $st->fetchAll(\PDO::FETCH_ASSOC);
        });
        $servico = (new \ReflectionClass(\App\Modulos\LeitorGabarito\Services\LeitorGabaritoService::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty($servico, 'db'))->setValue($servico, $db);

        return $servico;
    }

    private function item(int $id, ?int $numero, bool $objetiva = true, bool $incluida = true, int $alternativas = 4): array
    {
        $alts = [];
        for ($i = 0; $i < $alternativas; $i++) {
            $alts[] = ['id' => $id * 10 + $i, 'letra' => chr(65 + $i), 'html' => ''];
        }

        return ['id' => $id, 'numero' => $numero, 'objetiva' => $objetiva, 'incluida' => $incluida, 'valor' => 1.0, 'alternativas' => $objetiva ? $alts : []];
    }

    public function testChaveDeCorrecaoTemOsMesmosNumerosDoCartaoEAsLetrasCertas(): void
    {
        // Layout reordenado: a questão 30 vem antes da 10; discursiva e questão tirada não contam.
        $pacote = ['bloco' => ['id' => 1, 'titulo' => 'Simulado'], 'materias' => [
            ['prova_id' => 9, 'materia_nome' => 'Biologia', 'questoes' => [
                $this->item(30, 1), $this->item(20, null, false), $this->item(10, 2), $this->item(40, null, true, false),
            ]],
            ['prova_id' => 8, 'materia_nome' => 'Química', 'questoes' => [$this->item(50, 1, true, true, 5), $this->item(60, 2)]],
        ]];
        $servico = $this->leitorComAlternativas([30 => [4, 2], 10 => [4, 0], 40 => [4, 1], 50 => [5, 4], 60 => [4, null]]);
        $chave = (new \ReflectionMethod($servico, 'montarChave'))->invoke($servico, $pacote);

        $this->assertSame([
            ['nome' => 'Biologia', 'itens' => [['numero' => 1, 'letra' => 'C'], ['numero' => 2, 'letra' => 'A']]],
            ['nome' => 'Química', 'itens' => [['numero' => 1, 'letra' => 'E'], ['numero' => 2, 'letra' => '']]],
        ], $chave['materias']);
        $this->assertSame(1, $chave['sem_gabarito']);
        $this->assertSame(4, $chave['total']);

        // Mesma numeração que vai impressa no cartão-resposta.
        $cartao = (new \ReflectionMethod($servico, 'questoesDoBloco'))->invoke($servico, $pacote['materias']);
        $doCartao = array_map(static fn($q) => $q['numero'], $cartao);
        $daChave = [];
        foreach ($chave['materias'] as $m) {
            foreach ($m['itens'] as $i) {
                $daChave[] = $i['numero'];
            }
        }
        $this->assertSame($doCartao, $daChave);
    }

    public function testChaveDeCorrecaoTemRotaEBotaoNoLeitor(): void
    {
        $this->assertStringContainsString("/admin/leitor-gabarito/blocos/{id}/chave'", $this->arquivo('app/Modulos/leitor-gabarito/routes.php'));
        $this->assertStringContainsString("'/chave'", $this->arquivo('app/Modulos/leitor-gabarito/Views/_paginas/bloco.php'));
        $this->assertFileExists(dirname(__DIR__) . '/app/Modulos/leitor-gabarito/Views/admin/chave.php');
    }

    public function testPaginaAvulsaComBotaoRecebeADelegacaoUmaVez(): void
    {
        $csp = \App\Core\CspPolitica::class;
        $avulsa = '<html><body><button data-csp-click="print">Imprimir</button></body></html>';
        $saida = $csp::garantirDelegacaoEventos($avulsa);
        $this->assertSame(1, substr_count($saida, 'csp-event-delegation.js'), 'o botão Imprimir precisa do script');
        $this->assertLessThan(strpos($saida, '</body>'), strpos($saida, 'csp-event-delegation.js'));
        $this->assertSame($saida, $csp::garantirDelegacaoEventos($saida), 'não duplica');
        $semBotao = '<html><body><p>texto</p></body></html>';
        $this->assertSame($semBotao, $csp::garantirDelegacaoEventos($semBotao));
        $parcial = '<div><button data-csp-click="x">x</button></div>';
        $this->assertSame($parcial, $csp::garantirDelegacaoEventos($parcial), 'trecho sem </body> é do layout');
    }

    public function testNovoEventoPermiteLimparDisciplinasEMostraQuestoesNaRevisao(): void
    {
        $form = $this->arquivo('app/Modulos/eventos-avaliativos/Views/admin/form.php');
        $this->assertStringContainsString('id="btn-limpar-pares-padrao"', $form);
        $this->assertStringContainsString('if (!box || disciplinasEscolhaManual) return;', $form, 'a matriz não preenche de novo');
        $this->assertStringContainsString('function escolherSeUnica(', $form);
        $this->assertStringContainsString('<optgroup label="Outros professores">', $form, 'trocar professor sem limpar a disciplina');
        $this->assertStringContainsString("Questões</th>", $form);
        $this->assertStringContainsString("tituloPainel.textContent = titulo.textContent", $form);
    }

    public function testChaveamentoMostraNomeInteiroETemAtalhoDeNovoEvento(): void
    {
        $tela = $this->arquivo('app/Modulos/eventos-avaliativos/Views/admin/periodos.php');
        $this->assertStringNotContainsString('whitespace-nowrap text-base font-semibold', $tela, 'nome da recuperação não pode ser cortado');
        $this->assertStringContainsString("/admin/eventos-avaliativos/criar", $tela);
        $this->assertStringContainsString('name="periodo"', $tela);
        $this->assertStringContainsString("'pode_cadastrar' => \$this->permitido('cadastrar', true),\n                'flash_status' => \$flashStatus,", $this->arquivo('app/Modulos/eventos-avaliativos/Controllers/EventoAvaliativoAdminController.php'));
    }

    // ── Professor: planos de aula, banco e IA ───────────────────────────────

    public function testPlanosDeAulaSaoOsDaDisciplinaEDasTurmasDaProva(): void
    {
        $planos = [
            ['id' => 1, 'materia_id' => 5, 'turma_id' => 10],   // Biologia, turma da prova
            ['id' => 2, 'materia_id' => 5, 'turma_id' => 99],   // Biologia, turma de 2025
            ['id' => 3, 'materia_id' => 7, 'turma_id' => 10],   // outra disciplina
            ['id' => 4, 'materia_id' => 5, 'turma_id' => null], // plano geral da disciplina
            ['id' => 5, 'materia_id' => null, 'turma_id' => 11],// sem disciplina, outra turma da prova
        ];
        $ids = static fn(array $l): array => array_column($l, 'id');
        $this->assertSame([1, 4, 5], $ids(\App\Models\Education\LessonPlan::daProva($planos, 5, [10, '11'])));
        // Prova sem turma ainda: vale só a disciplina.
        $this->assertSame([1, 2, 4, 5], $ids(\App\Models\Education\LessonPlan::daProva($planos, 5, [])));
        $this->assertStringContainsString('LessonPlan::daProva(', $this->arquivo('app/Modulos/provas/Controllers/ExamController.php'));
    }

    public function testPromptsDeIaExigemUmaSoAlternativaCorreta(): void
    {
        $servico = (new \ReflectionClass(\App\Services\OpenAIService::class))->newInstanceWithoutConstructor();
        $secao = (new \ReflectionMethod($servico, 'getSecaoTiposQuestao'))->invoke($servico);
        $this->assertStringContainsString(\App\Services\OpenAIService::REGRA_UMA_CORRETA, $secao);
        $this->assertSame(3, substr_count($this->arquivo('app/Infra/Services/OpenAIService.php'), 'self::REGRA_UMA_CORRETA'), 'prova, ENEM e exercícios');
    }

    public function testBancoDeQuestoesAbreNaDisciplinaDaProva(): void
    {
        $edit = $this->arquivo('app/Modulos/provas/Views/professor/edit.php');
        $this->assertStringContainsString('const bqMateriaDaProva =', $edit);
        $corpo = $this->funcaoJs($edit, 'inicializarBancoQuestoes');
        $this->assertStringContainsString('bqAplicarMateriaDaProva()', $corpo);
    }

    /** O menu do manifest não é lido por ninguém (ModuloRegistry::menuItems sem uso): o item vai na barra. */
    public function testLeitorDeGabaritoApareceNosMenus(): void
    {
        foreach (['admin_sidebar_menu_principal.php', 'admin_sidebar_menu_secretaria.php'] as $menu) {
            $html = $this->arquivo('app/Views/layouts/components/' . $menu);
            $this->assertStringContainsString("/admin/leitor-gabarito\"", $html, $menu);
            $this->assertStringContainsString("isModuleEnabled('leitor_gabarito')", $html, $menu);
        }
        $prof = $this->arquivo('app/Views/layouts/components/professor_sidebar.php');
        $this->assertSame(2, substr_count($prof, '/professor/leitor-gabarito"'));
        $this->assertStringContainsString("isModuleEnabled('professor_leitor_gabarito')", $prof);
    }

    public function testBarraDasAlternativasFuncionaSemOnmousedownEmString(): void
    {
        $delegacao = $this->arquivo('public/static/js/csp-event-delegation.js');
        $this->assertStringContainsString("closest('[data-csp-mousedown]')", $delegacao);
        $this->assertStringContainsString('EducaTudoCspActions.formatar', $delegacao);
        foreach (['app/Modulos/provas/Views/professor/edit.php', 'app/Modulos/jornadas/Views/professor/modulos-exercicios.php'] as $tela) {
            $codigo = $this->arquivo($tela);
            $this->assertStringNotContainsString("onmousedown=\"event.preventDefault();document.execCommand(", $codigo, $tela);
            $this->assertStringContainsString('data-csp-mousedown="formatar" data-csp-arg="bold"', $codigo, $tela);
        }
    }

    /** @dataProvider situacoesDaProvaNoBloco */
    public function testAguardandoProfessorContaTudoQueEstaComEle(string $status, bool $comProfessor): void
    {
        require_once dirname(__DIR__) . '/app/Modulos/provas/Controllers/TeacherExamController.php';
        $this->assertSame($comProfessor, \App\Modulos\Provas\Controllers\TeacherExamController::provaEstaComProfessor(['status_original' => $status]), $status);
        $manage = $this->arquivo('app/Modulos/provas/Views/admin/blocks/manage.php');
        $this->assertStringContainsString("\$contagem['com_professor']", $manage);
        $controller = $this->arquivo('app/Modulos/provas/Controllers/TeacherExamController.php');
        $this->assertStringContainsString("\$todasProvasEnviadas = (\$contagem['com_professor'] === 0);", $controller);
    }

    public function situacoesDaProvaNoBloco(): array
    {
        return [
            'criada e não enviada' => ['rascunho', true],
            'pendente' => ['pendente', true],
            'agendada' => ['agendada', true],
            'reprovada' => ['reprovada', true],
            'enviada' => ['enviada', false],
            'aguardando aprovação' => ['aguardando_aprovacao', false],
            'aprovada' => ['aprovada', false],
        ];
    }

    public function testFontesDosCssEstaticosExistem(): void
    {
        $base = dirname(__DIR__) . '/public/static/css/';
        $faltando = [];
        foreach (glob($base . '*.css') as $css) {
            preg_match_all('/url\\(\\s*[\'"]?(fonts\/[^)\'"?#]+)/', (string) file_get_contents($css), $m);
            foreach (array_unique($m[1]) as $fonte) {
                if (!is_file($base . $fonte)) {
                    $faltando[] = basename($css) . ' → ' . $fonte;
                }
            }
        }
        $this->assertSame([], $faltando, 'Fonte referenciada no CSS e ausente (404 na tela)');
    }

    // ── Erros de console ────────────────────────────────────────────────────

    public function testBarraDoProfessorDeclaraIsCollapsedNoEscopoEmQueUsa(): void
    {
        $barra = $this->arquivo('app/Views/layouts/components/professor_sidebar.php');
        $usos = strpos($barra, 'updateMainContentMargin(isCollapsed)');
        $decl = strpos($barra, 'const isCollapsed');
        $this->assertNotFalse($decl);
        // A declaração não pode estar dentro de um bloco que fecha antes do uso.
        $saldo = 0;
        $menor = 0;
        foreach (str_split(substr($barra, $decl, $usos - $decl)) as $c) {
            $saldo += $c === '{' ? 1 : ($c === '}' ? -1 : 0);
            $menor = min($menor, $saldo);
        }
        $this->assertSame(0, $menor, 'o bloco de isCollapsed fecha antes do uso');
    }

    public function testBotaoVincularProvaNaoMontaOnclickEmString(): void
    {
        $manage = $this->arquivo('app/Modulos/provas/Views/admin/blocks/manage.php');
        $this->assertStringNotContainsString('onclick="\' + btnOnclick', $manage);
        $this->assertStringContainsString('function vincularProvaDoBotao(el)', $manage);
        $this->assertStringContainsString('function trocarProvaDoBotao(el)', $manage);
    }

    // ── Diálogo único ───────────────────────────────────────────────────────

    public function testDialogoUnicoOfereceConfirmarAvisarEPedirTextoComEsc(): void
    {
        $js = $this->arquivo('public/static/js/csp-event-delegation.js');

        $this->assertStringContainsString('window.EducaDialogo = {', $js);
        foreach (['confirmar:', 'avisar:', 'pedirTexto:'] as $metodo) {
            $this->assertStringContainsString($metodo, $js);
        }
        $this->assertStringContainsString("ev.key === 'Escape'", $js);
        $this->assertStringContainsString('educaAvisoPendente', $js, 'aviso seguido de reload não pode sumir');
    }

    /**
     * @dataProvider telasDaJornada
     */
    public function testTelasDaJornadaNaoUsamDialogoNativo(string $relativo): void
    {
        $codigo = $this->arquivo($relativo);
        preg_match_all('/<script\b(?![^>]*\bsrc=)[^>]*>(.*?)<\/script>/si', $codigo, $m);
        $js = implode("\n", $m[1]);
        $js = preg_replace('#//[^\n]*#', '', $js);

        $this->assertDoesNotMatchRegularExpression('/(?<![.\w$])(confirm|alert|prompt)\s*\(/', (string) $js, $relativo);
        $this->assertDoesNotMatchRegularExpression('/\son\w+="[^"]*(confirm|alert|prompt)\(/', $codigo, $relativo . ': atributo on* com diálogo nativo');
    }

    public static function telasDaJornada(): array
    {
        return [
            'bloco da coordenação' => ['app/Modulos/provas/Views/admin/blocks/manage.php'],
            'editor do professor' => ['app/Modulos/provas/Views/professor/edit.php'],
            'provas do professor' => ['app/Modulos/provas/Views/professor/index.php'],
            'ver prova (coordenação)' => ['app/Modulos/provas/Views/admin/view.php'],
            'eventos do período' => ['app/Modulos/eventos-avaliativos/Views/admin/index.php'],
            'novo evento' => ['app/Modulos/eventos-avaliativos/Views/admin/form.php'],
            'layout da prova' => ['app/Modulos/provas/Views/admin/blocks/layout.php'],
        ];
    }
}
