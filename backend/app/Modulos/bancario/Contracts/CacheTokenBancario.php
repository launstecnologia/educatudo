<?php

namespace App\Modulos\Bancario\Contracts;

interface CacheTokenBancario
{
    public function ler(string $chave): ?string;

    public function gravar(string $chave, string $valor, int $ttl): void;

    public function travar(string $chave, int $ttl): bool;

    public function soltar(string $chave): void;

    public function disponivel(): bool;
}
