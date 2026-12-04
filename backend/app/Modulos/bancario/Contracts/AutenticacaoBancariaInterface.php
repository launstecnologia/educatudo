<?php

namespace App\Modulos\Bancario\Contracts;

use App\Modulos\Bancario\Enums\AmbienteBancario;

interface AutenticacaoBancariaInterface
{
    public function urlDoToken(AmbienteBancario $ambiente): string;

    /** @return list<string> */
    public function escopos(AmbienteBancario $ambiente): array;
}
