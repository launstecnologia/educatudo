<?php

namespace App\Modulos\EducaFiscal\Repositorios;

/**
 * Leitura da central. O filtro já vem normalizado pela CentralFiscal.
 */
interface LeituraFiscal
{
    /** @return list<array{id:int,razao_social:string,cnpj:string}> */
    public function empresas(): array;

    /**
     * @param array<string,mixed> $filtro
     * @return list<array<string,mixed>>
     */
    public function documentos(array $filtro, int $limite, int $offset): array;

    /** @param array<string,mixed> $filtro @return array<string,int> */
    public function totais(array $filtro): array;

    /** @return array<string,mixed>|null */
    public function documento(int $id): ?array;

    /** @return list<array<string,mixed>> */
    public function eventos(int $id): array;
}
