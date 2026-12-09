<?php

namespace App\Modulos\EducaFiscal\Contratos;

interface ProvedorFiscalInterface
{
    /** @param array<string,mixed> $snapshot @return array<string,mixed> */
    public function transmitir(string $referencia, array $snapshot): array;

    /** @return array<string,mixed> */
    public function consultar(string $referencia, string $tipo): array;

    /** @return array<string,mixed> */
    public function cancelar(string $referencia, string $justificativa): array;

    /** @return array<string,bool> */
    public function capacidades(): array;
}
