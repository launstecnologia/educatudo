<?php

namespace App\Infra\Services;
/**
 * EducaTudo - Serviço JWT para API
 * Geração e validação de tokens para autenticação da API dos Pais
 */

class JWTService
{
    private $secret;
    private $ttl;
    private $algorithm = 'HS256';

    /**
     * @param array{secret?:string, ttl?:int}|null $opcoes Segredo/TTL próprios (App Educa). Sem opções: JWT_SECRET/JWT_TTL (white label, inalterado).
     */
    public function __construct(?array $opcoes = null)
    {
        if ($opcoes !== null && array_key_exists('secret', $opcoes)) {
            $secret = trim((string) $opcoes['secret']);
            $ttl = (int) ($opcoes['ttl'] ?? 900);
            if (strlen($secret) < 32) {
                throw new \RuntimeException(
                    'APP_EDUCA_JWT_SECRET não configurado ou fraco. Defina um valor aleatório com pelo menos 32 caracteres no .env (ex.: openssl rand -hex 32).'
                );
            }
            $this->secret = $secret;
            $this->ttl = $ttl > 0 ? $ttl : 900;
            return;
        }

        $secret = trim((string) env('JWT_SECRET', ''));
        if (strlen($secret) < 32) {
            throw new \RuntimeException(
                'JWT_SECRET não configurado ou fraco. Defina um valor aleatório com pelo menos 32 caracteres no .env (ex.: openssl rand -hex 32).'
            );
        }
        $this->secret = $secret;
        $this->ttl = (int) (env('JWT_TTL', 86400)); // 24h default
    }

    /**
     * JWT do App Educa: segredo (APP_EDUCA_JWT_SECRET) e TTL (APP_EDUCA_JWT_TTL, padrão 900s) separados do white label.
     * Sem fallback para JWT_SECRET: falha fechada se não configurado.
     */
    public static function paraAppEduca(): self
    {
        return new self([
            'secret' => (string) env('APP_EDUCA_JWT_SECRET', ''),
            'ttl' => (int) env('APP_EDUCA_JWT_TTL', 900),
        ]);
    }

    public function ttl(): int
    {
        return (int) $this->ttl;
    }

    /**
     * Codifica payload em Base64URL
     */
    private function base64UrlEncode($data)
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Decodifica Base64URL
     */
    private function base64UrlDecode($data)
    {
        $remainder = strlen($data) % 4;
        if ($remainder) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        return base64_decode(strtr($data, '-_', '+/'));
    }

    /**
     * Gera JWT com user_id, role e exp
     */
    public function encode(array $payload): string
    {
        $now = time();
        $payload['iat'] = $now;
        $payload['exp'] = $now + $this->ttl;

        $header = ['typ' => 'JWT', 'alg' => $this->algorithm];
        $headerEnc = $this->base64UrlEncode(json_encode($header));
        $payloadEnc = $this->base64UrlEncode(json_encode($payload));
        $signature = hash_hmac('sha256', $headerEnc . '.' . $payloadEnc, $this->secret, true);
        $signatureEnc = $this->base64UrlEncode($signature);

        return $headerEnc . '.' . $payloadEnc . '.' . $signatureEnc;
    }

    /**
     * Valida e decodifica JWT. Retorna payload ou null se inválido/expirado
     */
    public function decode(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$headerEnc, $payloadEnc, $signatureEnc] = $parts;
        $signature = hash_hmac('sha256', $headerEnc . '.' . $payloadEnc, $this->secret, true);
        $expectedEnc = $this->base64UrlEncode($signature);
        if (!hash_equals($expectedEnc, $signatureEnc)) {
            return null;
        }

        $payload = json_decode($this->base64UrlDecode($payloadEnc), true);
        if (!is_array($payload) || empty($payload['exp']) || $payload['exp'] < time()) {
            return null;
        }

        return $payload;
    }
}

if (!class_exists('JWTService', false) && class_exists(__NAMESPACE__ . '\\JWTService', false)) {
    class_alias(__NAMESPACE__ . '\\JWTService', 'JWTService');
}
