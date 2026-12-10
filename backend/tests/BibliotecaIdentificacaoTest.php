<?php

use App\Modulos\Biblioteca\Services\IdentificacaoLivro;
use PHPUnit\Framework\TestCase;

/**
 * Identificação de obra no cadastro do acervo (ISBN, foto da capa, ficha catalográfica).
 * Regra: o ISBN digitado vale mais que o lido na foto; a foto só preenche o ISBN quando
 * o campo está vazio. A consulta ao Google Livros leva a chave do projeto quando configurada.
 */
final class BibliotecaIdentificacaoTest extends TestCase
{
    /** @var string[] */
    private array $urls = [];

    private function buscar(array $respostas): \Closure
    {
        return function (string $url) use ($respostas): array {
            $this->urls[] = $url;
            foreach ($respostas as $prefixo => $resposta) {
                if (str_starts_with($url, $prefixo)) {
                    return $resposta;
                }
            }
            return ['falha' => 404];
        };
    }

    private function urlsGoogle(): array
    {
        return array_values(array_filter($this->urls, fn ($u) => str_contains($u, 'googleapis.com/books')));
    }

    private static function volume(string $isbn, string $titulo, string $autor): array
    {
        return ['items' => [['volumeInfo' => [
            'title' => $titulo, 'authors' => [$autor], 'publisher' => 'Editora Teste', 'publishedDate' => '2018',
            'pageCount' => 176, 'industryIdentifiers' => [['type' => 'ISBN_13', 'identifier' => $isbn]],
        ]]]];
    }

    /** (a) Caso da tela: ISBN digitado, foto da capa sem ISBN, Google com limite estourado. */
    public function testFotoDaCapaUsaOIsbnDigitado(): void
    {
        $isbn = '9788595083271';
        $servico = new IdentificacaoLivro($this->buscar([
            'https://www.googleapis.com/books/v1/volumes' => ['falha' => 429],
            'https://openlibrary.org/search.json' => ['docs' => [[
                'title' => 'Do mil ao milhão', 'author_name' => ['Thiago Nigro'], 'edition_key' => ['OL1M'], 'isbn' => [$isbn],
            ]]],
            'https://openlibrary.org/isbn/' . $isbn . '.json' => [
                'title' => 'Do mil ao milhão', 'isbn_13' => [$isbn], 'publishers' => ['HarperCollins'],
                'publish_date' => '2018', 'number_of_pages' => 176,
            ],
        ]), fn () => ['titulo' => 'Do mil ao milhão', 'autores' => 'Thiago Nigro'], '');

        $resultado = $servico->identificar($isbn, ['tmp_name' => 'capa.jpg'], 'capa');

        self::assertStringContainsString('isbn%3A' . $isbn, $this->urlsGoogle()[0]);
        self::assertSame($isbn, $resultado['dados']['isbn']);
        self::assertSame('Open Library · ISBN confirmado', $resultado['fonte']);
        self::assertSame(176, $resultado['dados']['paginas']);
    }

    /** (b) Ficha catalográfica com ISBN diferente do digitado: vale o digitado, com aviso. */
    public function testFichaComIsbnDiferenteMantemODigitadoEAvisa(): void
    {
        $digitado = '9788535914849';
        $servico = new IdentificacaoLivro($this->buscar([
            'https://www.googleapis.com/books/v1/volumes' => self::volume($digitado, 'Ensaio sobre a cegueira', 'José Saramago'),
        ]), fn () => ['titulo' => 'Odisseia', 'autores' => 'Homero', 'isbn' => '9780140449136', 'cdd' => '883'], '');

        $resultado = $servico->identificar($digitado, ['tmp_name' => 'ficha.jpg'], 'ficha');

        self::assertStringContainsString('isbn%3A' . $digitado, $this->urlsGoogle()[0]);
        self::assertSame($digitado, $resultado['dados']['isbn']);
        self::assertSame('Google Livros · ISBN confirmado', $resultado['fonte']);
        self::assertStringContainsString('9780140449136', $resultado['aviso']);
        self::assertStringContainsString('diferente', $resultado['aviso']);
    }

    /** (b) Campo vazio: a foto preenche o ISBN (aqui um ISBN-10). */
    public function testFotoComCampoVazioUsaOIsbnLido(): void
    {
        $lido = '8535914846';
        $servico = new IdentificacaoLivro($this->buscar([
            'https://www.googleapis.com/books/v1/volumes' => self::volume($lido, 'Ensaio sobre a cegueira', 'José Saramago'),
        ]), fn () => ['titulo' => 'Ensaio sobre a cegueira', 'isbn' => $lido], '');

        $resultado = $servico->identificar('', ['tmp_name' => 'capa.jpg'], 'capa');

        self::assertStringContainsString('isbn%3A' . $lido, $this->urlsGoogle()[0]);
        self::assertSame($lido, $resultado['dados']['isbn']);
        self::assertSame('', $resultado['aviso']);
    }

    public function testConsultaAoGoogleLevaAChaveQuandoConfigurada(): void
    {
        $volume = self::volume('9788595083271', 'Do mil ao milhão', 'Thiago Nigro');
        (new IdentificacaoLivro($this->buscar(['https://www.googleapis.com/' => $volume]), null, 'CHAVE-TESTE'))
            ->identificar('9788595083271', null);
        self::assertStringContainsString('key=CHAVE-TESTE', $this->urlsGoogle()[0]);

        $this->urls = [];
        (new IdentificacaoLivro($this->buscar(['https://www.googleapis.com/' => $volume]), null, ''))
            ->identificar('9788595083271', null);
        self::assertStringNotContainsString('key=', $this->urlsGoogle()[0]);
    }

    public function testUrlDoGoogleLivrosComESemChave(): void
    {
        $com = \App\Infra\Services\GoogleLivros::url('volumes', ['q' => 'isbn:9788595083271'], 'ABC');
        self::assertSame('https://www.googleapis.com/books/v1/volumes?q=isbn%3A9788595083271&key=ABC', $com);
        self::assertSame('https://www.googleapis.com/books/v1/volumes?q=isbn%3A9788595083271&key=***', \App\Infra\Services\GoogleLivros::semChave($com));
        self::assertSame('https://www.googleapis.com/books/v1/volumes/abc%20d', \App\Infra\Services\GoogleLivros::url('volumes/abc%20d', [], ''));
    }
}
