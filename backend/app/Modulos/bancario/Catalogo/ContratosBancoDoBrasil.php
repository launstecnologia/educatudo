<?php

namespace App\Modulos\Bancario\Catalogo;

use App\Modulos\Bancario\Exceptions\BancarioException;

/**
 * Lê os JSON oficiais versionados. Não completa campo ausente.
 */
final class ContratosBancoDoBrasil
{
    public const SHA_COBRANCAS = '68b5f03853ab28c876ef2053c829620f6052666f883f86c34956dfe923b1522d';
    /**
     * Ambiente de teste do BB. O antigo *.sandbox.bb.com.br saiu do DNS; o portal
     * (API Cobranças v2, "Especificações e testes") indica api.hm / oauth.hm como "Teste".
     * O ambiente "sandbox" do sistema usa estes endereços.
     */
    public const HOST_TESTE_COBRANCAS = 'https://api.hm.bb.com.br/cobrancas/v2';
    public const TOKEN_TESTE = 'https://oauth.hm.bb.com.br/oauth/token';
    /** Produção, como declarado em servers e securitySchemes.OAuth2 do contrato. */
    public const HOST_PRODUCAO_COBRANCAS = 'https://api.bb.com.br/cobrancas/v2';
    public const TOKEN_PRODUCAO = 'https://oauth.bb.com.br/oauth/token';
    /** Só no ambiente de teste do BB: paga um BolePix pelo Pix copia e cola (simulação, sem dinheiro). */
    public const TESTE_PAGAR_BOLEPIX = 'https://api.hm.bb.com.br/testes-portal-desenvolvedor/v1/boletos-pix/pagar';

    /** Host de cobrança do ambiente. Homologação do BB é o mesmo servidor de teste (sandbox). */
    public static function hostCobrancas(\App\Modulos\Bancario\Enums\AmbienteBancario $ambiente): string
    {
        return $ambiente === \App\Modulos\Bancario\Enums\AmbienteBancario::Producao ? self::HOST_PRODUCAO_COBRANCAS : self::HOST_TESTE_COBRANCAS;
    }

    public static function urlToken(\App\Modulos\Bancario\Enums\AmbienteBancario $ambiente): string
    {
        return $ambiente === \App\Modulos\Bancario\Enums\AmbienteBancario::Producao ? self::TOKEN_PRODUCAO : self::TOKEN_TESTE;
    }

    public const SHA_PIX = '9a9eb678cffb604ff4de7e8c0512fe32dd36e955d2ee00afadab8846f285cfe1';

    /** @var array<string,array<string,mixed>> */
    private static array $cache = [];

    public static function caminho(string $produto): string
    {
        // Fica dentro de backend/: em produção o container PHP só monta essa pasta.
        $raiz = __DIR__ . '/contratos';
        if ($produto === 'cobrancas') {
            return $raiz . '/cobrancas/v2/OpenAPI_BB_Cobrancas_v2.json';
        }
        if ($produto === 'pix') {
            return $raiz . '/pix/v2/OpenAPI_BB_Pix_v2.json';
        }
        throw new BancarioException('contrato_desconhecido', 'Produto BB desconhecido.');
    }

    public static function sha256(string $produto): string
    {
        $caminho = self::caminho($produto);
        if (!is_file($caminho)) {
            throw new BancarioException('contrato_ausente', 'OpenAPI oficial não encontrada.');
        }
        return hash_file('sha256', $caminho);
    }

    /** @return array<string,mixed> */
    public static function documento(string $produto): array
    {
        if (isset(self::$cache[$produto])) {
            return self::$cache[$produto];
        }
        $esperado = $produto === 'cobrancas' ? self::SHA_COBRANCAS : self::SHA_PIX;
        if (!hash_equals($esperado, self::sha256($produto))) {
            throw new BancarioException('contrato_hash', 'OpenAPI diverge do hash oficial.');
        }
        $json = file_get_contents(self::caminho($produto));
        $doc = json_decode((string) $json, true);
        if (!is_array($doc)) {
            throw new BancarioException('contrato_json', 'OpenAPI inválida.');
        }
        self::$cache[$produto] = $doc;
        return $doc;
    }

    /** @return list<array{metodo:string,caminho:string,operation_id:string}> */
    public static function operacoes(string $produto): array
    {
        $doc = self::documento($produto);
        $lista = [];
        foreach ($doc['paths'] ?? [] as $caminho => $item) {
            if (!is_array($item)) {
                continue;
            }
            foreach ($item as $metodo => $op) {
                if (!is_array($op) || !isset($op['operationId'])) {
                    continue;
                }
                $lista[] = [
                    'metodo' => strtoupper((string) $metodo),
                    'caminho' => (string) $caminho,
                    'operation_id' => (string) $op['operationId'],
                ];
            }
        }
        return $lista;
    }

    /** @return list<string> */
    public static function servidores(string $produto): array
    {
        $doc = self::documento($produto);
        $hosts = [];
        foreach ($doc['servers'] ?? [] as $server) {
            if (is_array($server) && isset($server['url'])) {
                $hosts[] = rtrim((string) $server['url'], '/');
            }
        }
        return $hosts;
    }

    public static function hostPermitido(string $url): bool
    {
        $partes = parse_url($url);
        if (!is_array($partes) || ($partes['scheme'] ?? '') !== 'https' || isset($partes['user'])) {
            return false;
        }
        $origem = 'https://' . ($partes['host'] ?? '') . (isset($partes['path']) ? rtrim((string) $partes['path'], '/') : '');
        $origem = preg_replace('#/boletos.*$#', '', $origem) ?? $origem;
        $origem = preg_replace('#/pix/.*$#', '/pix/v2', $origem) ?? $origem;
        foreach (['cobrancas', 'pix'] as $produto) {
            foreach (self::servidores($produto) as $host) {
                if ($origem === $host || str_starts_with($url, $host . '/') || $url === $host) {
                    return true;
                }
            }
        }
        return false;
    }

    /** @return list<string> */
    public static function urlsDeToken(): array
    {
        $urls = [];
        foreach (['cobrancas', 'pix'] as $produto) {
            $schemes = self::documento($produto)['components']['securitySchemes'] ?? [];
            if (!is_array($schemes)) {
                continue;
            }
            foreach ($schemes as $scheme) {
                if (!is_array($scheme)) {
                    continue;
                }
                $token = $scheme['flows']['clientCredentials']['tokenUrl'] ?? null;
                if (is_string($token) && $token !== '') {
                    $urls[] = $token;
                }
            }
        }
        return array_values(array_unique($urls));
    }

    public static function operacaoExiste(string $produto, string $operationId): bool
    {
        foreach (self::operacoes($produto) as $op) {
            if ($op['operation_id'] === $operationId) {
                return true;
            }
        }
        return false;
    }
}
