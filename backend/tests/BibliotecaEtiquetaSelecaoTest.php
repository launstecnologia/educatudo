<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Modulos\Biblioteca\Services\BibliotecaEtiquetaFolha;
use App\Modulos\Biblioteca\Services\BibliotecaEtiquetaService;
use PHPUnit\Framework\TestCase;

/**
 * Seleção dos exemplares na tela de etiquetas e cor da faixa.
 * Regra: a lista e o PDF usam o mesmo escopo (obra da biblioteca OU exemplar da biblioteca),
 * então toda cópia que imprime também aparece para marcar; e a obra sem classificação escolhida
 * recebe a cor da classificação da biblioteca que cobre o seu CDD.
 */
final class BibliotecaEtiquetaSelecaoTest extends TestCase
{
    private const CLASSIFICACOES = [
        ['id' => 1, 'codigo' => 'LIT', 'cor_nome' => 'Roxo', 'cor_hex' => '#C96DD8', 'faixas_cdd' => '[["800","899.999"]]', 'ativo' => 1],
        ['id' => 2, 'codigo' => 'MAT', 'cor_nome' => 'Azul', 'cor_hex' => '#4A90E2', 'faixas_cdd' => '[["510","519.999"]]', 'ativo' => 1],
    ];

    /** (a) Caso do relatório: Dom Casmurro (869.93) sem classificação escolhida ganha a cor de Literatura. */
    public function testObraSemClassificacaoGanhaACorPeloCdd(): void
    {
        $exemplar = BibliotecaEtiquetaFolha::completarCor(['cdd' => '869.93', 'classificacao_cor_hex' => null], self::CLASSIFICACOES);
        $this->assertSame('#C96DD8', $exemplar['classificacao_cor_hex']);
        $this->assertSame('Roxo', $exemplar['classificacao_cor_nome']);
        $item = BibliotecaEtiquetaFolha::conteudo($exemplar + ['tombo' => '1'], ['mostrar_faixa_cor' => 1, 'imprimir_nome_cor' => 1]);
        $this->assertSame('#C96DD8', $item['faixa']);
        $this->assertContains('ROXO', $item['lombada']);
        // A lombada continua com o CDD da obra, não com o código da classificação deduzida.
        $this->assertSame('869.93', $item['lombada'][0]);
    }

    /** (b) Classificação escolhida vale mais que a deduzida; sem CDD nem classificação, fica sem cor. */
    public function testClassificacaoEscolhidaValeEObraSemCddFicaSemCor(): void
    {
        $escolhida = ['cdd' => '510', 'classificacao_cor_hex' => '#E53935', 'classificacao_cor_nome' => 'Vermelho'];
        $this->assertSame($escolhida, BibliotecaEtiquetaFolha::completarCor($escolhida, self::CLASSIFICACOES));
        $semNada = ['cdd' => '', 'classificacao_cor_hex' => null];
        $this->assertNull(BibliotecaEtiquetaFolha::completarCor($semNada, self::CLASSIFICACOES)['classificacao_cor_hex']);
        $foraDasFaixas = BibliotecaEtiquetaFolha::completarCor(['cdd' => '981'], self::CLASSIFICACOES);
        $this->assertEmpty($foraDasFaixas['classificacao_cor_hex'] ?? null);
    }

    public function testListaEPdfUsamOMesmoEscopoComAsCopias(): void
    {
        [$sql, $params] = BibliotecaEtiquetaService::escopo(7, true, true);
        $this->assertStringContainsString('ex.biblioteca_id', $sql);
        $this->assertStringContainsString('o.biblioteca_id', $sql);
        $this->assertSame([7, 7], array_values($params));

        [$sql] = BibliotecaEtiquetaService::escopo(7, true, false);
        $this->assertSame('o.biblioteca_id = :biblioteca_obra', $sql);
        [$sql, $params] = BibliotecaEtiquetaService::escopo(7, false, true);
        $this->assertSame(['1 = 1', []], [$sql, $params]);
    }

    public function testAbaTodosEObraPorTitulo(): void
    {
        [$todos, $p] = BibliotecaEtiquetaService::criterio('todos', [], 7, true, true);
        $this->assertStringContainsString('ex.biblioteca_id', $todos);
        $this->assertArrayNotHasKey('obra', $p);

        [$obra, $p] = BibliotecaEtiquetaService::criterio('obra', ['obra' => '  dom casmurro '], 7, true, true);
        $this->assertStringContainsString('o.titulo LIKE :obra', $obra);
        $this->assertSame('%dom casmurro%', $p['obra']);

        [$tombo, $p] = BibliotecaEtiquetaService::criterio('tombo', ['de' => 'a1', 'ate' => 'a9'], 7, true, true);
        $this->assertStringContainsString('ex.tombo >= :de', $tombo);
        $this->assertSame(['A1', 'A9'], [$p['de'], $p['ate']]);
    }

    /** Motivo mostrado na tela quando o exemplar vai sair sem faixa de cor. */
    public function testMotivoDeSairSemCor(): void
    {
        $comCor = BibliotecaEtiquetaFolha::completarCor(['cdd' => '869.93'], self::CLASSIFICACOES);
        $this->assertSame('', BibliotecaEtiquetaFolha::motivoSemCor($comCor));
        $this->assertSame('', BibliotecaEtiquetaFolha::motivoSemCor(['classificacao_cor_hex' => '#e53935']));
        // Caso da tela: obra sem classificação e sem CDD (só ano e EX na lombada).
        $this->assertSame('Obra sem classificação nem CDD', BibliotecaEtiquetaFolha::motivoSemCor(['cdd' => '', 'classificacao_cor_hex' => null]));
        $this->assertSame('Nenhuma classificação com cor cobre o CDD 981',
            BibliotecaEtiquetaFolha::motivoSemCor(BibliotecaEtiquetaFolha::completarCor(['cdd' => '981'], self::CLASSIFICACOES)));
        $this->assertSame('Classificação da obra sem cor',
            BibliotecaEtiquetaFolha::motivoSemCor(['classificacao_codigo' => 'REF', 'classificacao_cor_hex' => '', 'cdd' => '']));
        $this->assertSame('Cor inválida na classificação', BibliotecaEtiquetaFolha::motivoSemCor(['classificacao_cor_hex' => 'azul']));
    }

    /** (a) Caso da tela: tombo 1 com Qtd 2 sai duas vezes, em sequência, na ordem da seleção. */
    public function testQuantidadeRepeteAEtiquetaDoExemplar(): void
    {
        $this->assertSame([5, 5, 9], BibliotecaEtiquetaFolha::repetir([5, 9], [5 => '2']));
        // (b) sem quantidade vale 1; valores fora da faixa ficam entre 1 e o máximo por exemplar.
        $this->assertSame([3, 4], BibliotecaEtiquetaFolha::repetir([3, 4], []));
        $this->assertSame([3], BibliotecaEtiquetaFolha::repetir([3], [3 => '0']));
        $this->assertCount(BibliotecaEtiquetaFolha::MAX_COPIAS, BibliotecaEtiquetaFolha::repetir([3], [3 => '999']));
        // Quantidade de exemplar não marcado não imprime nada.
        $this->assertSame([3], BibliotecaEtiquetaFolha::repetir([3], [3 => 1, 8 => 4]));
        // Cópias seguidas ocupam posições seguidas da folha, a partir da posição inicial.
        $paginas = BibliotecaEtiquetaFolha::paginas(BibliotecaEtiquetaFolha::repetir([5, 9], [5 => 2]), 13, 14);
        $this->assertSame([5, 5], array_slice($paginas[0], 12));
        $this->assertSame(9, $paginas[1][0]);
    }
}
