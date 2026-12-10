<?php

namespace App\Infra\Services;

/**
 * Fonte única das consultas à API do Google Livros (books/v1).
 *
 * Sem chave, a cota é anônima e dividida pelo IP do servidor; como todas as escolas
 * saem do mesmo IP, a API passa a responder 429. Com a chave do projeto
 * (GOOGLE_BOOKS_API_KEY no .env), a cota é do projeto.
 */
final class GoogleLivros
{
    private const BASE = 'https://www.googleapis.com/books/v1';

    public static function chave(): string
    {
        $chave = '';
        try {
            $arquivo = dirname(__DIR__, 3) . '/config/app.php';
            $config = is_file($arquivo) ? require $arquivo : [];
            $chave = (string) ($config['ai']['google_books_api_key'] ?? '');
        } catch (\Throwable $e) {
            $chave = '';
        }
        if ($chave === '') {
            $chave = (string) (getenv('GOOGLE_BOOKS_API_KEY') ?: ($_ENV['GOOGLE_BOOKS_API_KEY'] ?? ''));
        }

        return trim($chave);
    }

    /** URL de /volumes (busca) ou /volumes/{id}, com a chave quando houver. */
    public static function url(string $caminho, array $parametros, string $chave): string
    {
        if ($chave !== '') {
            $parametros['key'] = $chave;
        }
        $consulta = http_build_query($parametros, '', '&', PHP_QUERY_RFC3986);

        return self::BASE . '/' . ltrim($caminho, '/') . ($consulta !== '' ? '?' . $consulta : '');
    }

    /** Esconde a chave em URLs que vão para log. */
    public static function semChave(string $url): string
    {
        return preg_replace('/([?&]key=)[^&]+/', '$1***', $url) ?? $url;
    }
}
