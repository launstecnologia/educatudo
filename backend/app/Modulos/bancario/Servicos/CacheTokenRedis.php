<?php

namespace App\Modulos\Bancario\Servicos;

use App\Core\RedisCache;
use App\Modulos\Bancario\Contracts\CacheTokenBancario;

/**
 * Token no Redis, com TTL menor que a expiração do banco. A chave não leva o segredo.
 */
final class CacheTokenRedis implements CacheTokenBancario
{
    public function ler(string $chave): ?string
    {
        return RedisCache::get($chave);
    }

    public function gravar(string $chave, string $valor, int $ttl): void
    {
        RedisCache::set($chave, $valor, $ttl);
    }

    public function travar(string $chave, int $ttl): bool
    {
        return RedisCache::gravarSeAusente($chave, '1', $ttl);
    }

    public function soltar(string $chave): void
    {
        RedisCache::delete($chave);
    }

    public function disponivel(): bool
    {
        return RedisCache::set('bancario:oauth:vivo', '1', 30);
    }
}
