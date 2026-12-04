<?php

namespace App\Modulos\Bancario\Providers\BancoDoBrasil;

use App\Modulos\Bancario\Catalogo\ContratosBancoDoBrasil;
use App\Modulos\Bancario\Contracts\CacheTokenBancario;
use App\Modulos\Bancario\Contracts\TransporteHttpBancario;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Servicos\CacheTokenRedis;

/**
 * Troca client credentials pelo token de sandbox do contrato de cobrança.
 * Não chama a API de boleto e não devolve o access token a quem chamou.
 */
final class ClienteOAuthBancoDoBrasil
{
    private ?string $ultimoToken = null;

    public function __construct(
        private readonly TransporteHttpBancario $transporte,
        private readonly CacheTokenBancario $cache
    ) {
    }

    public static function padrao(): self
    {
        return new self(new TransporteCurlBancoDoBrasil(), new CacheTokenRedis());
    }

    public static function urlPermitidaNestaFase(string $url): bool
    {
        $partes = parse_url($url);
        if (!is_array($partes) || ($partes['scheme'] ?? '') !== 'https' || isset($partes['user']) || isset($partes['query']) || isset($partes['port'])) {
            return false;
        }
        if (($partes['host'] ?? '') !== 'oauth.sandbox.bb.com.br' || ($partes['path'] ?? '') !== '/oauth/token') {
            return false;
        }
        return in_array($url, ContratosBancoDoBrasil::urlsDeToken(), true);
    }

    public static function ttl(int $expiresIn): int
    {
        if ($expiresIn < 2) {
            throw new BancarioException('token_expiracao', 'O banco devolveu uma expiração inválida. Nenhuma cobrança foi emitida.');
        }
        $margem = $expiresIn > 120 ? 60 : 1;
        return $expiresIn - $margem;
    }

    /** @return array{em_cache:bool} */
    public function obterToken(
        AmbienteBancario $ambiente,
        string $tenantRef,
        int $integracaoId,
        int $versaoCredencial,
        string $clientId,
        string $clientSecret
    ): array {
        if ($ambiente !== AmbienteBancario::Sandbox) {
            throw new BancarioException('oauth_apenas_sandbox', 'OAuth do Banco do Brasil nesta fase só roda em sandbox. Nenhuma cobrança foi emitida.');
        }
        if (trim($clientId) === '' || trim($clientSecret) === '') {
            throw new BancarioException('configuracao_incompleta', 'Client id e client secret são obrigatórios. Nenhuma cobrança foi emitida.');
        }

        $descritor = new DescritorBancoDoBrasil();
        $url = $descritor->urlDoToken($ambiente);
        if (!self::urlPermitidaNestaFase($url)) {
            throw new BancarioException('host_recusado', 'A URL de token não é a de sandbox do contrato.');
        }
        $escopos = $descritor->escopos($ambiente);
        sort($escopos);
        $chave = self::chave($tenantRef, $integracaoId, $versaoCredencial, $escopos);
        $emCache = $this->cache->ler($chave);
        if (is_string($emCache) && $emCache !== '') {
            $this->ultimoToken = $emCache;
            return ['em_cache' => true];
        }

        $travou = $this->cache->travar($chave . ':lock', 15);
        if (!$travou) {
            $depois = $this->cache->ler($chave);
            if (is_string($depois) && $depois !== '') {
                $this->ultimoToken = $depois;
                return ['em_cache' => true];
            }
            if ($this->cache->disponivel()) {
                throw new BancarioException('renovacao_em_andamento', 'Outra requisição está renovando o token. Tente de novo. Nenhuma cobrança foi emitida.');
            }
        }

        try {
            $dentro = $this->cache->ler($chave);
            if (is_string($dentro) && $dentro !== '') {
                $this->ultimoToken = $dentro;
                return ['em_cache' => true];
            }
            $resposta = $this->transporte->postFormulario($url, [
                'grant_type' => 'client_credentials',
                'scope' => implode(' ', $escopos),
            ], [
                'Authorization' => 'Basic ' . base64_encode(rawurlencode($clientId) . ':' . rawurlencode($clientSecret)),
            ]);
            $extraido = self::extrair($resposta);
            $this->ultimoToken = $extraido['token'];
            $this->cache->gravar($chave, $extraido['token'], $extraido['ttl']);
            return ['em_cache' => false];
        } finally {
            if ($travou) {
                $this->cache->soltar($chave . ':lock');
            }
        }
    }

    /**
     * Cabeçalho para a API de sandbox. O token não entra em log nem em resposta de tela.
     */
    public function cabecalhoAutorizacao(
        AmbienteBancario $ambiente,
        string $tenantRef,
        int $integracaoId,
        int $versaoCredencial,
        string $clientId,
        string $clientSecret
    ): string {
        $this->obterToken($ambiente, $tenantRef, $integracaoId, $versaoCredencial, $clientId, $clientSecret);
        $token = $this->ultimoToken;
        if (!is_string($token) || $token === '') {
            throw new BancarioException('token_ausente', 'Token de sandbox indisponível. Nenhuma cobrança foi emitida.');
        }
        return 'Bearer ' . $token;
    }

    /** @param list<string> $escopos */
    public static function chave(string $tenantRef, int $integracaoId, int $versaoCredencial, array $escopos): string
    {
        $material = $tenantRef . '|' . $integracaoId . '|' . $versaoCredencial . '|' . implode(' ', $escopos);
        return 'bancario:oauth:' . hash('sha256', $material);
    }

    /**
     * @param array{status:int,corpo:string} $resposta
     * @return array{token:string,ttl:int}
     */
    private static function extrair(array $resposta): array
    {
        if ((int) $resposta['status'] !== 200) {
            throw new BancarioException('falha_credencial', 'O Banco do Brasil recusou o token de sandbox. Nenhuma cobrança foi emitida.');
        }
        $json = json_decode($resposta['corpo'], true);
        if (!is_array($json)) {
            throw new BancarioException('token_invalido', 'A resposta de token do sandbox não é JSON. Nenhuma cobrança foi emitida.');
        }
        $token = $json['access_token'] ?? null;
        $expires = $json['expires_in'] ?? null;
        if (!is_string($token) || $token === '' || !is_numeric($expires)) {
            throw new BancarioException('token_invalido', 'A resposta de token do sandbox está incompleta. Nenhuma cobrança foi emitida.');
        }
        return ['token' => $token, 'ttl' => self::ttl((int) $expires)];
    }
}
