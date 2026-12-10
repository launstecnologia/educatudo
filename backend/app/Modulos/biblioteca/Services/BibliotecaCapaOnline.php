<?php

namespace App\Modulos\Biblioteca\Services;

use App\Infra\Services\GoogleLivros;

/**
 * Capa da obra buscada na internet pelo ISBN.
 *
 * - Ordem: Open Library (sem cota) e depois Google Livros.
 * - A "fonte" que vai para o navegador é só um rótulo ("openlibrary" ou "google:<id>").
 *   Ao salvar, a URL é montada de novo aqui a partir da fonte e do ISBN: o servidor
 *   nunca baixa uma URL vinda do navegador.
 * - A imagem segue o limite do envio manual: JPG, PNG ou WebP, até 2 MB.
 */
final class BibliotecaCapaOnline
{
    public const LIMITE_BYTES = 2097152;
    private const MIMES = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];

    /** @var \Closure(string, int): array{status:int, corpo:string} */
    private \Closure $buscar;
    /** null = ler da configuração na primeira consulta; '' = sem chave. */
    private ?string $chaveGoogle;

    public function __construct(?\Closure $buscar = null, ?string $chaveGoogle = null)
    {
        $this->buscar = $buscar ?? fn (string $url, int $timeout = 8): array => self::buscarHttp($url, $timeout);
        $this->chaveGoogle = $chaveGoogle;
    }

    /** @return array{fonte:string, url:string}|null */
    public function procurar(string $isbn): ?array
    {
        $isbn = self::isbn($isbn);
        if ($isbn === '') {
            return null;
        }
        $openLibrary = self::url('openlibrary', $isbn);
        if (self::imagem(($this->buscar)($openLibrary, 6)) !== null) {
            return ['fonte' => 'openlibrary', 'url' => $openLibrary];
        }
        $this->chaveGoogle ??= GoogleLivros::chave();
        $resposta = ($this->buscar)(GoogleLivros::url('volumes', ['q' => 'isbn:' . $isbn, 'maxResults' => 5], $this->chaveGoogle), 6);
        $json = ($resposta['status'] ?? 0) === 200 ? json_decode((string) ($resposta['corpo'] ?? ''), true) : null;
        foreach (is_array($json) ? ($json['items'] ?? []) : [] as $item) {
            $info = $item['volumeInfo'] ?? [];
            $ids = array_column($info['industryIdentifiers'] ?? [], 'identifier');
            $fonte = 'google:' . (string) ($item['id'] ?? '');
            if (in_array($isbn, $ids, true) && !empty($info['imageLinks']) && ($url = self::url($fonte, $isbn)) !== null) {
                return ['fonte' => $fonte, 'url' => $url];
            }
        }

        return null;
    }

    /** @return array{ok:true, arquivo:string, mime:string}|array{ok:false, erro:string} */
    public function baixar(string $fonte, string $isbn): array
    {
        $url = self::url(trim($fonte), self::isbn($isbn));
        if ($url === null) {
            return ['ok' => false, 'erro' => 'Capa da internet inválida. Busque a capa de novo.'];
        }
        $resposta = ($this->buscar)($url, 10);
        $mime = self::imagem($resposta);
        if ($mime === null) {
            return ['ok' => false, 'erro' => 'Não foi possível baixar a capa da internet. Tire uma foto da capa.'];
        }
        $arquivo = tempnam(sys_get_temp_dir(), 'capa');
        if ($arquivo === false || file_put_contents($arquivo, (string) $resposta['corpo']) === false) {
            return ['ok' => false, 'erro' => 'Não foi possível guardar a capa.'];
        }

        return ['ok' => true, 'arquivo' => $arquivo, 'mime' => $mime];
    }

    /** O que fazer com a capa ao salvar: arquivo enviado > capa da internet > remover > manter. */
    public static function decidir(?array $upload, string $fonteOnline, bool $remover): string
    {
        if ($upload !== null && (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            return 'upload';
        }
        if (trim($fonteOnline) !== '') {
            return 'online';
        }

        return $remover ? 'remover' : 'manter';
    }

    /** A única forma de chegar a uma URL de download: fonte conhecida + ISBN válido. */
    private static function url(string $fonte, string $isbn): ?string
    {
        if ($isbn === '') {
            return null;
        }
        if ($fonte === 'openlibrary') {
            return 'https://covers.openlibrary.org/b/isbn/' . $isbn . '-L.jpg?default=false';
        }
        if (preg_match('/^google:([A-Za-z0-9_-]{4,40})$/', $fonte, $m) === 1) {
            return 'https://books.google.com/books/content?id=' . $m[1] . '&printsec=frontcover&img=1&zoom=1';
        }

        return null;
    }

    private static function isbn(string $isbn): string
    {
        return BibliotecaRegras::normalizarIsbn(strtoupper($isbn))['isbn'];
    }

    /** Mime da imagem se a resposta for uma capa aceitável; null caso contrário. */
    private static function imagem(array $resposta): ?string
    {
        $corpo = (string) ($resposta['corpo'] ?? '');
        if (($resposta['status'] ?? 0) !== 200 || $corpo === '' || strlen($corpo) > self::LIMITE_BYTES) {
            return null;
        }
        $info = @getimagesizefromstring($corpo);
        if (!is_array($info) || !isset(self::MIMES[$info[2]]) || $info[0] < 30 || $info[1] < 30) {
            return null;
        }

        return self::MIMES[$info[2]];
    }

    private static function buscarHttp(string $url, int $timeout): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_MAXFILESIZE => self::LIMITE_BYTES + 1,
            CURLOPT_USERAGENT => 'EducaTudo/1.0 (https://educatudo.com)',
        ]);
        $corpo = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        return ['status' => $status, 'corpo' => is_string($corpo) ? $corpo : ''];
    }
}
