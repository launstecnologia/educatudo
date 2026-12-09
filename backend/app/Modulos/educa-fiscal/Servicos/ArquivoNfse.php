<?php

namespace App\Modulos\EducaFiscal\Servicos;

/**
 * Guarda só caminho relativo publicado pela Focus. Não baixa o arquivo.
 */
final class ArquivoNfse
{
    public static function caminhoXml(mixed $caminho): ?string
    {
        if (!is_string($caminho) || !preg_match('#^/arquivos/[A-Za-z0-9_./-]+$#', $caminho) || str_contains($caminho, '..')) {
            return null;
        }
        return $caminho;
    }
}
