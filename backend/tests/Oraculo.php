<?php

namespace Tests;

/**
 * Onde está o oráculo de notas. A fonte é o repositório de especificações,
 * clonado ao lado deste (../educa-especificacoes/oraculo), ou EDUCA_ORACULO.
 * A cópia antiga dentro do projeto (especificacoes/oraculo) só é usada se
 * nenhuma das duas existir.
 */
final class Oraculo
{
    public static function dir(): ?string
    {
        $raiz = dirname(__DIR__, 2);
        $candidatos = array_filter([
            getenv('EDUCA_ORACULO') ?: null,
            dirname($raiz) . '/educa-especificacoes/oraculo',
            $raiz . '/especificacoes/oraculo',
        ]);
        foreach ($candidatos as $dir) {
            if (is_file($dir . '/oraculo.py')) {
                return $dir;
            }
        }

        return null;
    }
}
