<?php

namespace App\Modulos\EducaFiscal\Repositorios;

interface ArmazenamentoIntencaoInterface
{
    /** @param array<string,mixed> $pedido @return array<string,mixed> */
    public function registrar(array $pedido): array;

    /** @return array<string,mixed>|null */
    public function buscar(int $id): ?array;

    /** @return array<string,mixed>|null */
    public function buscarPorChave(int $integracaoId, string $tipo, string $chave): ?array;
}
