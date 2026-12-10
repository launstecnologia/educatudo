<?php

use App\Modulos\Biblioteca\Services\BibliotecaCapaOnline;
use PHPUnit\Framework\TestCase;

/**
 * Capa da obra buscada na internet pelo ISBN.
 * Regra: Open Library primeiro, Google Livros depois; o servidor só baixa de URLs que ele
 * mesmo monta a partir da fonte e do ISBN (nunca de uma URL vinda do navegador);
 * a imagem segue o limite do envio manual (JPG, PNG ou WebP, até 2 MB).
 */
final class BibliotecaCapaOnlineTest extends TestCase
{
    /** @var string[] */
    private array $urls = [];

    /** PNG válido de 40×60 sem depender do GD. */
    private static function imagem(int $largura = 40, int $altura = 60): string
    {
        $bloco = static fn (string $tipo, string $dados): string
            => pack('N', strlen($dados)) . $tipo . $dados . pack('N', crc32($tipo . $dados));
        $linhas = str_repeat("\0" . str_repeat("\xCC\x88\x44", $largura), $altura);

        return "\x89PNG\r\n\x1a\n"
            . $bloco('IHDR', pack('NNCCCCC', $largura, $altura, 8, 2, 0, 0, 0))
            . $bloco('IDAT', gzcompress($linhas))
            . $bloco('IEND', '');
    }

    private function buscar(array $respostas): \Closure
    {
        return function (string $url) use ($respostas): array {
            $this->urls[] = $url;
            foreach ($respostas as $prefixo => $resposta) {
                if (str_starts_with($url, $prefixo)) {
                    return $resposta;
                }
            }
            return ['status' => 404, 'corpo' => ''];
        };
    }

    private static function google(string $isbn, string $id, bool $comCapa = true): array
    {
        $info = ['title' => 'Livro', 'industryIdentifiers' => [['identifier' => $isbn]]];
        if ($comCapa) {
            $info['imageLinks'] = ['thumbnail' => 'http://books.google.com/books/content?id=' . $id . '&img=1&zoom=1'];
        }
        return ['status' => 200, 'corpo' => json_encode(['items' => [['id' => $id, 'volumeInfo' => $info]]])];
    }

    /** (a) Caso do relatório: a Open Library tem a capa do ISBN 9788595083271. */
    public function testOpenLibraryEhAPrimeiraFonte(): void
    {
        $isbn = '9788595083271';
        $servico = new BibliotecaCapaOnline($this->buscar([
            'https://covers.openlibrary.org/b/isbn/' . $isbn . '-L.jpg' => ['status' => 200, 'corpo' => self::imagem()],
        ]), '');

        $capa = $servico->procurar($isbn);

        self::assertSame('openlibrary', $capa['fonte']);
        self::assertSame('https://covers.openlibrary.org/b/isbn/' . $isbn . '-L.jpg?default=false', $capa['url']);
        self::assertCount(1, $this->urls, 'Com a capa na Open Library, o Google não é consultado.');
    }

    /** (b) Sem capa na Open Library, usa o Google Livros do mesmo ISBN (ISBN-10). */
    public function testSemOpenLibraryUsaOGoogle(): void
    {
        $isbn = '8535914846';
        $servico = new BibliotecaCapaOnline($this->buscar([
            'https://www.googleapis.com/books/v1/volumes' => self::google($isbn, 'AbC_12-xyz'),
        ]), 'CHAVE');

        $capa = $servico->procurar($isbn);

        self::assertSame('google:AbC_12-xyz', $capa['fonte']);
        self::assertSame('https://books.google.com/books/content?id=AbC_12-xyz&printsec=frontcover&img=1&zoom=1', $capa['url']);
        self::assertStringContainsString('key=CHAVE', $this->urls[1]);
    }

    public function testSemCapaEmNenhumaFonteDevolveNull(): void
    {
        $servico = new BibliotecaCapaOnline($this->buscar([
            'https://www.googleapis.com/books/v1/volumes' => self::google('9788535914849', 'semcapa123', false),
        ]), '');
        self::assertNull($servico->procurar('9788535914849'));
        self::assertNull($servico->procurar(''));
        self::assertNull($servico->procurar('123'));
    }

    public function testOpenLibraryComImagemInvalidaNaoConta(): void
    {
        $isbn = '9788595083271';
        $servico = new BibliotecaCapaOnline($this->buscar([
            'https://covers.openlibrary.org/' => ['status' => 200, 'corpo' => '<html>erro</html>'],
        ]), '');
        self::assertNull($servico->procurar($isbn));
    }

    public function testBaixarMontaAUrlPelaFonteENaoAceitaUrlDeFora(): void
    {
        $isbn = '9788595083271';
        $servico = new BibliotecaCapaOnline($this->buscar([
            'https://covers.openlibrary.org/b/isbn/' . $isbn . '-L.jpg' => ['status' => 200, 'corpo' => self::imagem()],
            'https://books.google.com/books/content?id=AbC_12-xyz' => ['status' => 200, 'corpo' => self::imagem()],
        ]), '');

        $ok = $servico->baixar('openlibrary', $isbn);
        self::assertTrue($ok['ok']);
        self::assertSame('image/png', $ok['mime']);
        self::assertFileExists($ok['arquivo']);
        @unlink($ok['arquivo']);

        $google = $servico->baixar('google:AbC_12-xyz', $isbn);
        self::assertTrue($google['ok']);
        @unlink($google['arquivo']);

        $this->urls = [];
        foreach (['https://evil.example/capa.jpg', 'google:../../x', 'google:a&b=c', 'outra'] as $fonte) {
            self::assertFalse($servico->baixar($fonte, $isbn)['ok'], $fonte);
        }
        self::assertSame([], $this->urls, 'Fonte inválida não gera nenhuma requisição.');
        self::assertFalse($servico->baixar('openlibrary', '')['ok']);
    }

    public function testBaixarRecusaImagemGrandeOuQueNaoEhImagem(): void
    {
        $isbn = '9788595083271';
        $grande = new BibliotecaCapaOnline($this->buscar([
            'https://covers.openlibrary.org/' => ['status' => 200, 'corpo' => self::imagem() . str_repeat('x', 2 * 1024 * 1024)],
        ]), '');
        self::assertFalse($grande->baixar('openlibrary', $isbn)['ok']);

        $texto = new BibliotecaCapaOnline($this->buscar([
            'https://covers.openlibrary.org/' => ['status' => 200, 'corpo' => 'GIF89a nada'],
        ]), '');
        self::assertFalse($texto->baixar('openlibrary', $isbn)['ok']);
    }

    /** Ao salvar: arquivo enviado > capa da internet > remover > manter a atual. */
    public function testDecisaoDaCapaAoSalvar(): void
    {
        $upload = ['error' => UPLOAD_ERR_OK, 'tmp_name' => '/tmp/x'];
        $vazio = ['error' => UPLOAD_ERR_NO_FILE];
        self::assertSame('upload', BibliotecaCapaOnline::decidir($upload, 'openlibrary', true));
        self::assertSame('online', BibliotecaCapaOnline::decidir($vazio, 'openlibrary', true));
        self::assertSame('online', BibliotecaCapaOnline::decidir(null, 'google:abc', false));
        self::assertSame('remover', BibliotecaCapaOnline::decidir($vazio, '', true));
        self::assertSame('manter', BibliotecaCapaOnline::decidir($vazio, '', false));
        self::assertSame('manter', BibliotecaCapaOnline::decidir(null, '  ', false));
    }
}
