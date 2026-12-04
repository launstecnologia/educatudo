<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\Contracts\CacheTokenBancario;

/**
 * Cache em memória para teste. Não fala com Redis.
 */
final class CacheTokenMemoria implements CacheTokenBancario
{
    /** @var array<string,string> */
    public array $valores = [];

    /** @var array<string,int> */
    public array $ttls = [];

    /** @var array<string,bool> */
    private array $travas = [];

    public bool $ligado = true;

    public function ler(string $chave): ?string
    {
        return $this->valores[$chave] ?? null;
    }

    public function gravar(string $chave, string $valor, int $ttl): void
    {
        if (!$this->ligado) {
            return;
        }
        $this->valores[$chave] = $valor;
        $this->ttls[$chave] = $ttl;
    }

    public function travar(string $chave, int $ttl): bool
    {
        if (!$this->ligado || isset($this->travas[$chave])) {
            return false;
        }
        $this->travas[$chave] = true;
        return true;
    }

    public function soltar(string $chave): void
    {
        unset($this->travas[$chave]);
    }

    public function disponivel(): bool
    {
        return $this->ligado;
    }
}
