<?php

declare(strict_types=1);

namespace App\Infra\Services;

/**
 * Imagem (logo da escola etc.) como data URI para PDF — fonte única.
 * Aceita a URL guardada no banco: /media/serve?type=...&key=... (bucket ou disco antigo, pelo
 * serviço de mídia), caminho público legado (/uploads/..., /storage/files/...) ou data URI.
 * Nunca faz requisição HTTP (evita SSRF) e só devolve imagem de até 2 MB.
 */
final class ImagemParaPdf
{
    private const TIPOS = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/svg+xml'];
    private const MAX = 2097152;

    /** @param array<string,mixed> $config */
    public static function dataUri(string $url, array $config): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (str_starts_with($url, 'data:')) {
            return preg_match('#^data:image/(png|jpe?g|gif|webp|svg\+xml);base64,#i', $url) === 1 ? $url : '';
        }
        $parts = parse_url($url) ?: [];
        $query = [];
        if (!empty($parts['query'])) {
            parse_str((string) $parts['query'], $query);
        }
        $key = (string) ($query['key'] ?? '');
        if ($key !== '' && !str_contains($key, '..')) {
            $tipo = (string) ($query['type'] ?? 'layout');
            $tenant = preg_replace('/[^a-z0-9_-]/i', '', (string) ($query['tenant'] ?? '')) ?? '';
            if ($tenant !== '' && trim((string) ($config['tenant']['slug'] ?? '')) === '') {
                $config['tenant'] = array_merge($config['tenant'] ?? [], ['slug' => $tenant]);
            }
            $uri = (new MediaStorageService($config))->dataUriImagem($tipo, $key, self::MAX, self::TIPOS);
            if ($uri !== '') {
                return $uri;
            }
        }
        $relativo = ltrim((string) ($parts['path'] ?? ''), '/');
        if ($relativo === '' || str_contains($relativo, '..') || str_contains($url, '://') && !isset($parts['path'])) {
            return '';
        }
        $base = realpath(defined('BASE_PATH') ? (string) BASE_PATH : dirname(__DIR__, 3));
        if ($base === false) {
            return '';
        }
        foreach ([$base . '/public/' . $relativo, $base . '/' . $relativo] as $cand) {
            $real = realpath($cand);
            if ($real === false || !str_starts_with($real, $base . DIRECTORY_SEPARATOR) || !is_file($real)) {
                continue;
            }
            if (filesize($real) > self::MAX) {
                return '';
            }
            $bin = (string) @file_get_contents($real);
            $mime = class_exists('finfo') ? (string) ((new \finfo(FILEINFO_MIME_TYPE))->buffer($bin) ?: '') : '';
            return $bin !== '' && in_array($mime, self::TIPOS, true) ? 'data:' . $mime . ';base64,' . base64_encode($bin) : '';
        }
        return '';
    }
}
