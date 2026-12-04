<?php

namespace App\Modulos\Bancario\Repositorios;

interface FilaArmazenamentoInterface
{
    /** @param array<string,mixed> $job */
    public function inserir(array $job): int;

    /** @return array<string,mixed>|null */
    public function buscar(int $id): ?array;

    /** @return array<string,mixed>|null */
    public function reivindicar(string $trabalhador, string $agora, string $leaseAte): ?array;

    /** @param array<string,mixed> $job */
    public function salvar(array $job): void;

    /** @return list<array<string,mixed>> */
    public function listarExpirados(string $agora): array;
}
