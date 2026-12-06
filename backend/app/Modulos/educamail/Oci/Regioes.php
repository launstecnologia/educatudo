<?php

namespace App\Modulos\EducaMail\Oci;

/** Endpoints regionais e include de SPF, conforme a documentação do Email Delivery. */
final class Regioes
{
    public static function valida(string $regiao): bool
    {
        return (bool) preg_match('/^[a-z]{2}-[a-z]+-[1-9]$/D', $regiao);
    }

    public static function controle(string $regiao): string
    {
        return 'https://ctrl.email.' . self::exigir($regiao) . '.oci.oraclecloud.com/20170907';
    }

    public static function envio(string $regiao, ?string $endpointConfigurado = null): string
    {
        if ($endpointConfigurado) {
            return rtrim(self::comEsquema($endpointConfigurado), '/') . '/20220926';
        }
        return 'https://cell0.submit.email.' . self::exigir($regiao) . '.oci.oraclecloud.com/20220926';
    }

    public static function logs(string $regiao): string
    {
        return 'https://logging.' . self::exigir($regiao) . '.oci.oraclecloud.com/20190909';
    }

    /** @return list<string> includes SPF para a região (página "Configure SPF"). */
    public static function includesSpf(string $regiao): array
    {
        $prefixo = substr($regiao, 0, 3);
        return match ($prefixo) {
            'us-', 'ca-', 'sa-', 'mx-' => ['rp.oracleemaildelivery.com'],
            'ap-' => ['ap.rp.oracleemaildelivery.com'],
            'eu-', 'uk-' => ['eu.rp.oracleemaildelivery.com'],
            default => ['rp.oracleemaildelivery.com', 'ap.rp.oracleemaildelivery.com', 'eu.rp.oracleemaildelivery.com'],
        };
    }

    private static function exigir(string $regiao): string
    {
        if (!self::valida($regiao)) {
            throw new \InvalidArgumentException('Região OCI inválida.');
        }
        return $regiao;
    }

    private static function comEsquema(string $endpoint): string
    {
        $endpoint = trim($endpoint);
        if (str_starts_with($endpoint, 'http://')) {
            throw new \InvalidArgumentException('Endpoint OCI precisa ser HTTPS.');
        }
        $url = str_starts_with($endpoint, 'https://') ? $endpoint : 'https://' . $endpoint;
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (!preg_match('/\.(oraclecloud|oci\.oraclecloud)\.com$/', $host)) {
            throw new \InvalidArgumentException('Endpoint fora do domínio oraclecloud.com.');
        }
        return 'https://' . $host;
    }
}
