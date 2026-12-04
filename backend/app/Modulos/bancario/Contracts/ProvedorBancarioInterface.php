<?php

namespace App\Modulos\Bancario\Contracts;

use App\Modulos\Bancario\DTO\CapacidadesProvedor;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\ResultadoProvedor;
use App\Modulos\Bancario\Enums\AmbienteBancario;

interface ProvedorBancarioInterface
{
    public function codigo(): string;

    public function capacidades(AmbienteBancario $ambiente): CapacidadesProvedor;

    /** @return list<array<string,mixed>> */
    public function esquemaConfiguracao(): array;

    /** @return list<string> erros; lista vazia quando a configuração fecha */
    public function validarConfiguracao(array $configuracao): array;

    public function testarConexao(ContextoIntegracao $contexto, array $configuracao): ResultadoProvedor;
}
