<?php

namespace Tests;

use App\Modulos\EventosAvaliativos\Services\BoletimDoAluno;
use App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService;
use PHPUnit\Framework\TestCase;

/**
 * Item 2, volta 6, decisão 33: o boletim de um aluno é o ligado à turma e ao ano dele, nunca pelo
 * nome nem por um id fixo no modelo de documento.
 *
 * Cenário (a): a 007 em 2019. O boletim 16 ("Regra Ensino Médio 2019 — trimestral", sem turma nem
 * série: vale para todas) e o cadastro da ficha "Boletim oficial EM 2019" (nome diferente). A ficha
 * da Kamila (145, 2ª série) mostrava a grade antiga porque o boletim era procurado pelo nome.
 * Os modelos 38 e 42 estão presos ao boletim 12 (Santa Maria, 2024).
 * Cenário (b): ano bimestral com boletim por série e por turma, e dois boletins para a mesma turma.
 */
class BoletimPeloVinculoTest extends TestCase
{
    private static function b(int $id, array $turmas = [], array $series = [], string $nome = ''): array
    {
        return ['id' => $id, 'nome' => $nome, 'turmas_ids' => json_encode($turmas), 'series_ids' => json_encode($series)];
    }

    /** (a) Kamila, 145 (série 2), 2019: o boletim 16, mesmo com o nome do cadastro diferente. */
    public function testKamila2019ComOBoletim16(): void
    {
        $de2019 = [self::b(16, [], [], 'Regra Ensino Médio 2019 — trimestral')];
        $escolha = BoletimDoAluno::escolher($de2019, 145, 2);
        self::assertSame(16, (int) $escolha['boletim']['id']);
        self::assertSame([], $escolha['ambiguos']);
    }

    /** A ficha não procura mais pelo nome nem pela regra do cadastro. */
    public function testAFichaNaoUsaONome(): void
    {
        $raiz = dirname(__DIR__) . '/app/Modulos/';
        $ve = (string) file_get_contents($raiz . 'vida-escolar/Services/VidaEscolarService.php');
        self::assertStringNotContainsString('$preferNome', $ve);
        $layout = (string) file_get_contents($raiz . 'eventos-avaliativos/Models/BoletimLayout.php');
        self::assertStringNotContainsString('strcasecmp($nomeLayout, $preferNome)', $layout);
        $pront = (string) file_get_contents($raiz . 'vida-escolar/Services/ProntuarioVidaEscolarService.php');
        self::assertStringNotContainsString('nomesBoletimParecidos(', $pront);
        self::assertStringNotContainsString('resolverRegraImpressaoFolgaDoAno(', $pront);
        self::assertStringContainsString('BoletimDoAluno', $pront);
    }

    /** Um modelo preso ao boletim 12 (Santa Maria, 2024) imprime o boletim do aluno (16, 2019). */
    public function testModeloPresoAOutroBoletimImprimeODoAluno(): void
    {
        $estrutura = ['fonte_boletim_id' => 12, 'fonte_regra_academica_id' => 15, 'body' => ['sections' => [['type' => 'boletim']]]];
        self::assertSame(['tipo' => 'layout', 'id' => 16, 'regra' => 0], ModeloDocumentoService::fonteDoBoletimNaEmissao($estrutura, 16));
        // Sem boletim ligado à turma, o documento não pega o fixo: avisa.
        self::assertNull(ModeloDocumentoService::fonteDoBoletimNaEmissao($estrutura, 0));
        // Modelo sem bloco de boletim e sem fonte (ex.: "Boletim (Vida Escolar)"): nada a resolver.
        self::assertSame(['tipo' => 'nenhum', 'id' => 0, 'regra' => 0], ModeloDocumentoService::fonteDoBoletimNaEmissao(['body' => ['sections' => [['type' => 'tabela_notas']]]], 16));
    }

    /** (b) Ano bimestral: a turma vence a série, a série vence "todas". */
    public function testVinculoMaisEspecificoVence(): void
    {
        $doAno = [self::b(30), self::b(31, [], [1]), self::b(32, [200])];
        self::assertSame(32, (int) BoletimDoAluno::escolher($doAno, 200, 1)['boletim']['id'], 'turma');
        self::assertSame(31, (int) BoletimDoAluno::escolher($doAno, 201, 1)['boletim']['id'], 'série');
        self::assertSame(30, (int) BoletimDoAluno::escolher($doAno, 300, 3)['boletim']['id'], 'todas');
        // Boletim de outra turma ou série não vale.
        self::assertNull(BoletimDoAluno::escolher([self::b(32, [200]), self::b(31, [], [1])], 300, 3)['boletim']);
    }

    /** Dois boletins para a mesma turma e ano: nenhum é escolhido e a tela avisa. */
    public function testDoisBoletinsParaAMesmaTurmaGeramAviso(): void
    {
        $doAno = [self::b(40), self::b(41)];
        $escolha = BoletimDoAluno::escolher($doAno, 145, 2);
        self::assertNull($escolha['boletim']);
        self::assertSame([40, 41], $escolha['ambiguos']);
        $avisos = BoletimDoAluno::ambiguidades($doAno, [['id' => 145, 'nome' => '2ª Série A', 'serie_id' => 2]]);
        self::assertSame([['turma_id' => 145, 'turma' => '2ª Série A', 'boletins' => [40, 41]]], $avisos);
        // Um por turma não é ambiguidade.
        self::assertSame([], BoletimDoAluno::ambiguidades([self::b(42, [145]), self::b(43, [144])], [['id' => 145, 'nome' => 'A', 'serie_id' => 2], ['id' => 144, 'nome' => 'B', 'serie_id' => 1]]));
        // O aviso está na tela do Boletim.
        $tela = (string) file_get_contents(dirname(__DIR__) . '/app/Modulos/eventos-avaliativos/Views/admin/boletim_lista.php');
        self::assertStringContainsString('ambiguidadesDaEscola', $tela);
    }

    /** A regra de impressão de um boletim é a única que aponta para ele. */
    public function testRegraDeImpressaoUnica(): void
    {
        $regras = [
            ['id' => 454, 'extras_json' => '{"layout_boletim_id":16}'],
            ['id' => 452, 'extras_json' => '{"layout_boletim_id":14}'],
        ];
        self::assertSame(454, BoletimDoAluno::regraDeImpressaoDe(16, $regras));
        self::assertSame(0, BoletimDoAluno::regraDeImpressaoDe(16, array_merge($regras, [['id' => 460, 'extras_json' => '{"layout_boletim_id":16}']])), 'duas: não escolhe');
        self::assertSame(0, BoletimDoAluno::regraDeImpressaoDe(99, $regras));
    }
}
