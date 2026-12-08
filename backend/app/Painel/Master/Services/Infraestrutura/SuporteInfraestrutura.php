<?php

namespace App\Painel\Master\Services\Infraestrutura;

/**
 * Leitura de variável de ambiente e HTTP curto (cURL) para os coletores.
 * Timeouts sempre baixos: o coletor roda dentro de uma requisição do PHP-FPM.
 */
final class SuporteInfraestrutura
{
    public static function env(string $nome, string $padrao = ''): string
    {
        $valor = getenv($nome);
        if ($valor !== false && $valor !== '') {
            return trim((string) $valor);
        }
        if (isset($_ENV[$nome]) && $_ENV[$nome] !== '') {
            return trim((string) $_ENV[$nome]);
        }
        if (function_exists('env')) {
            $v = env($nome, null);
            if ($v !== null && $v !== '') {
                return trim((string) $v);
            }
        }
        return $padrao;
    }

    /** Base do servidor interno de status do Nginx (docker/nginx/status-interno.conf). */
    public static function urlStatusInterno(): string
    {
        return rtrim(self::env('INFRA_STATUS_URL', 'http://nginx:8088'), '/');
    }

    /**
     * @param array<int,string> $headers
     * @return array{status:int,corpo:string,ms:float,erro:?string}
     */
    public static function http(string $metodo, string $url, array $headers = [], ?string $corpo = null, int $timeout = 3): array
    {
        $inicio = microtime(true);
        $ch = curl_init($url);
        $opcoes = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($metodo),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => min(2, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ];
        if ($corpo !== null) {
            $opcoes[CURLOPT_POSTFIELDS] = $corpo;
        }
        curl_setopt_array($ch, $opcoes);
        $resposta = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $erro = $resposta === false ? curl_error($ch) : null;
        curl_close($ch);

        return [
            'status' => $status,
            'corpo' => is_string($resposta) ? $resposta : '',
            'ms' => (microtime(true) - $inicio) * 1000,
            'erro' => $erro,
        ];
    }
}
