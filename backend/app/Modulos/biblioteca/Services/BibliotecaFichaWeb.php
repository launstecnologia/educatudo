<?php

namespace App\Modulos\Biblioteca\Services;

/**
 * CDD e Cutter achados na internet: a ficha catalográfica publicada (busca no Google) e as
 * outras edições da mesma obra no Open Library. Tudo best-effort: falha vira resultado vazio.
 */
class BibliotecaFichaWeb
{
    private const CDD = '/\bCDD\b\s*(?:\(?\s*\d{1,2}\s*\.?\s*ed\.?\s*\)?)?\s*[:\-–—]?\s*(\d{3}(?:\.\d+)?)/iu';

    /**
     * @param list<array{link?: string, titulo?: string, snippet?: string}> $resultados
     * @return array{cdd: string, cutter: string, fonte: string}
     */
    public static function extrair(array $resultados, string $autorEntrada): array
    {
        $saida = ['cdd' => '', 'cutter' => '', 'fonte' => ''];
        $sobrenome = BibliotecaCutter::normalizar(trim(explode(',', $autorEntrada, 2)[0]));
        foreach ($resultados as $resultado) {
            $texto = trim(($resultado['titulo'] ?? '') . ' ' . ($resultado['snippet'] ?? ''));
            if ($saida['cdd'] === '' && preg_match(self::CDD, $texto, $m) === 1) {
                $saida['cdd'] = $m[1];
                $saida['fonte'] = (string) (parse_url((string) ($resultado['link'] ?? ''), PHP_URL_HOST) ?: ($resultado['link'] ?? ''));
            }
            if ($saida['cutter'] === '' && $sobrenome !== '') {
                $saida['cutter'] = self::cutterPertoDoAutor($texto, $sobrenome);
            }
        }
        if ($saida['cdd'] === '') {
            return ['cdd' => '', 'cutter' => '', 'fonte' => ''];
        }

        return $saida;
    }

    /** Cutter (ex.: N691d) com a inicial do sobrenome e o sobrenome logo depois, como na ficha. */
    private static function cutterPertoDoAutor(string $texto, string $sobrenome): string
    {
        if (preg_match_all('/\b([A-Z])(\d{2,3})([a-z]{1,2})\b/u', $texto, $todos, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === 0) {
            return '';
        }
        foreach ($todos as $m) {
            if (strtolower($m[1][0]) !== $sobrenome[0]) {
                continue;
            }
            $depois = BibliotecaCutter::normalizar(substr($texto, $m[0][1] + strlen($m[0][0]), 60));
            if (str_contains($depois, $sobrenome)) {
                return $m[0][0];
            }
        }

        return '';
    }

    /**
     * CDD mais frequente entre as edições devolvidas pela busca do Open Library.
     *
     * @param list<array<string, mixed>> $docs
     */
    public static function cddDasEdicoes(array $docs): string
    {
        $contagem = [];
        foreach ($docs as $doc) {
            foreach ((array) ($doc['ddc'] ?? []) as $ddc) {
                if (preg_match('/^(\d{3}(?:\.\d+)?)/', trim((string) $ddc), $m) === 1) {
                    $contagem[$m[1]] = ($contagem[$m[1]] ?? 0) + 1;
                }
            }
        }
        if ($contagem === []) {
            return '';
        }
        arsort($contagem);

        return (string) array_key_first($contagem);
    }

    public static function buscarEdicoes(string $titulo, string $autor): string
    {
        $titulo = trim($titulo);
        if ($titulo === '') {
            return '';
        }
        $parametros = ['title' => mb_substr($titulo, 0, 120), 'fields' => 'ddc', 'limit' => 20];
        if (trim($autor) !== '') {
            $parametros['author'] = mb_substr(trim($autor), 0, 80);
        }
        $ch = curl_init('https://openlibrary.org/search.json?' . http_build_query($parametros));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 6,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'EducaTudo/1.0 (https://educatudo.com)',
        ]);
        $json = json_decode((string) curl_exec($ch), true);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $status === 200 && is_array($json['docs'] ?? null) ? self::cddDasEdicoes($json['docs']) : '';
    }

    /** @return list<array{titulo: string, link: string, snippet: string}> */
    public static function buscarNaWeb(string $consulta): array
    {
        return (new \App\Infra\Services\SerpApiService())->buscarWeb($consulta, 8);
    }
}
