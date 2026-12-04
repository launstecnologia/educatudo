<?php

namespace App\Modulos\Bancario\Enums;

enum AmbienteBancario: string
{
    case Sandbox = 'sandbox';
    case Homologacao = 'homologacao';
    case Producao = 'producao';

    public function quitaRecebivelReal(): bool
    {
        return $this === self::Producao;
    }

    public static function deTexto(string $valor): self
    {
        $ambiente = self::tryFrom($valor);
        if ($ambiente === null) {
            throw new \InvalidArgumentException('Ambiente bancário desconhecido.');
        }
        return $ambiente;
    }
}
