<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\Contracts\ProvedorBancarioInterface;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Providers\Simulado\ProvedorSimulado;

final class RegistroProvedores
{
    /** @var array<string,ProvedorBancarioInterface> */
    private array $provedores = [];

    public function registrar(ProvedorBancarioInterface $provedor): void
    {
        $this->provedores[$provedor->codigo()] = $provedor;
    }

    public function obter(string $codigo, AmbienteBancario $ambiente): ProvedorBancarioInterface
    {
        $provedor = $this->provedores[$codigo] ?? null;
        if ($provedor === null) {
            throw new BancarioException('provedor_ausente', 'Provedor não registrado.');
        }
        if ($ambiente === AmbienteBancario::Producao && ($codigo === 'simulado' || $provedor instanceof ProvedorSimulado)) {
            throw new BancarioException('simulado_proibido_em_producao', 'Provedor simulado não opera em produção.');
        }
        return $provedor;
    }
}
