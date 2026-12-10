<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Modulos\Biblioteca\Models\BibliotecaModel;
use App\Modulos\Biblioteca\Services\BibliotecaSugestaoService;
use PHPUnit\Framework\TestCase;

/**
 * Botão "Sugerir Cutter e classificação".
 * Regra: CDD vem do catálogo pelo ISBN; se o catálogo não tiver, a IA sugere a partir dos dados
 * da obra (origem "ia", para conferir). Com o CDD, a classificação local sai pela mesma regra de sempre.
 * Campo já preenchido nunca é trocado.
 */
final class BibliotecaSugestaoTest extends TestCase
{
    private const CLASSIFICACOES = [
        ['id' => 10, 'codigo' => '330', 'descricao' => 'Economia', 'faixas_cdd' => null, 'ativo' => 1],
        ['id' => 11, 'codigo' => '869.93', 'descricao' => 'Romance', 'faixas_cdd' => null, 'ativo' => 1],
    ];

    private function modelo(array $cutter = []): BibliotecaModel
    {
        return new class ($cutter, self::CLASSIFICACOES) extends BibliotecaModel {
            public function __construct(private array $cutter, private array $itens) {}
            public function temFicha(): bool { return true; }
            public function temClassificacao(): bool { return true; }
            public function listarClassificacoes(int $bibliotecaId, bool $somenteAtivas): array { return $this->itens; }
            public function tabelaCutter(): array { return $this->cutter; }
        };
    }

    /** (a) Caso da tela: Do Mil ao Milhão, catálogo sem CDD; a IA sugere e a classificação vem junto. */
    public function testSemCddNoCatalogoAIaSugereEAClassificacaoVemJunto(): void
    {
        $pedidos = [];
        $servico = new BibliotecaSugestaoService($this->modelo(), static fn (): ?string => null,
            function (array $obra, array $classificacoes) use (&$pedidos): string {
                $pedidos[] = [$obra, $classificacoes];
                return '{"cdd": "332.024"}';
            });
        $resposta = $servico->montar(['titulo' => 'Do Mil Ao Milhão', 'autores' => 'Thiago Nigro', 'isbn' => '9788595083271', 'autor_entrada' => 'Nigro, Thiago']);

        $this->assertSame('332.024', $resposta['cdd']);
        $this->assertSame('ia', $resposta['origem_classificacao']);
        $this->assertSame(10, $resposta['classificacao_id']);
        $this->assertStringContainsString('IA', $resposta['aviso']);
        $this->assertSame('Do Mil Ao Milhão', $pedidos[0][0]['titulo']);
        $this->assertSame(['330 Economia', '869.93 Romance'], $pedidos[0][1]);
    }

    /** (b) Catálogo com CDD não chama a IA; CDD digitado não é trocado; resposta inválida da IA é descartada. */
    public function testCatalogoVemAntesCampoPreenchidoFicaERespostaInvalidaEhDescartada(): void
    {
        $chamou = false;
        $ia = function () use (&$chamou): string { $chamou = true; return '{"cdd":"100"}'; };
        $r = (new BibliotecaSugestaoService($this->modelo(), static fn (): ?string => '869.93', $ia))->montar(['titulo' => 'Dom Casmurro', 'isbn' => '9788535910663']);
        $this->assertSame(['869.93', 'catalogo', 11], [$r['cdd'], $r['origem_classificacao'], $r['classificacao_id']]);
        $this->assertFalse($chamou);

        $r = (new BibliotecaSugestaoService($this->modelo(), static fn (): ?string => null, $ia))->montar(['titulo' => 'X', 'cdd' => '869.93']);
        $this->assertArrayNotHasKey('cdd', $r);
        $this->assertFalse($chamou);
        $this->assertSame(11, $r['classificacao_id']);

        foreach (['não sei', '{"cdd":"abc"}', '{"cdd":"33"}', ''] as $ruim) {
            $r = (new BibliotecaSugestaoService($this->modelo(), static fn (): ?string => null, static fn (): string => $ruim))->montar(['titulo' => 'Livro']);
            $this->assertArrayNotHasKey('cdd', $r, $ruim);
        }
        // A IA fora do ar não derruba a sugestão.
        $r = (new BibliotecaSugestaoService($this->modelo(), static fn (): ?string => null, static function (): string { throw new \RuntimeException('fora'); }))->montar(['titulo' => 'Livro']);
        $this->assertArrayNotHasKey('cdd', $r);
    }

    /** Sem a tabela Cutter-Sanborn, o aviso diz o motivo em vez de "nada novo". */
    public function testCutterSemTabelaAvisaOMotivo(): void
    {
        $servico = new BibliotecaSugestaoService($this->modelo(['onei' => '58']), static fn (): ?string => null, static fn (): string => '{"cdd":"332.024"}');
        $r = $servico->montar(['titulo' => 'Do Mil Ao Milhão', 'autor_entrada' => 'Nigro, Thiago']);
        $this->assertArrayNotHasKey('cutter', $r);
        $this->assertStringContainsString('Cutter', $r['aviso']);

        $r = (new BibliotecaSugestaoService($this->modelo(['nig' => '685', 'n' => '1']), static fn (): ?string => null, static fn (): string => ''))->montar(['titulo' => 'Do Mil Ao Milhão', 'autor_entrada' => 'Nigro, Thiago']);
        $this->assertSame('N685d', $r['cutter']);
    }
}
