<?php

namespace App\Modulos\Cnab\Bb\Util;

final class CnabArmazenamento
{
    public static function diretorioBase(): string
    {
        $slug = defined('TENANT_SLUG') ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string) TENANT_SLUG) : 'tenant';
        $base = dirname(__DIR__, 5) . '/storage/cnab/' . $slug;
        if (!is_dir($base) && !mkdir($base, 0750, true) && !is_dir($base)) {
            throw new \RuntimeException('Não foi possível criar diretório privado CNAB.');
        }
        return $base;
    }

    /** @return array{caminho_absoluto:string,caminho_relativo:string,hash_sha256:string,bytes:int} */
    public static function gravar(string $subpasta, string $nomeArquivo, string $conteudo): array
    {
        $sub = preg_replace('/[^a-zA-Z0-9_-]/', '', $subpasta) ?: 'geral';
        $nome = preg_replace('/[^a-zA-Z0-9._-]/', '_', $nomeArquivo) ?: 'arquivo.txt';
        $dir = self::diretorioBase() . '/' . $sub;
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Não foi possível criar subpasta CNAB.');
        }
        $abs = $dir . '/' . $nome;
        if (file_put_contents($abs, $conteudo) === false) {
            throw new \RuntimeException('Falha ao gravar arquivo CNAB.');
        }
        @chmod($abs, 0640);
        $rel = $sub . '/' . $nome;
        return [
            'caminho_absoluto' => $abs,
            'caminho_relativo' => $rel,
            'hash_sha256' => hash('sha256', $conteudo),
            'bytes' => strlen($conteudo),
        ];
    }

    public static function ler(string $caminhoRelativo): string
    {
        $rel = str_replace(['..', '\\'], '', $caminhoRelativo);
        $abs = self::diretorioBase() . '/' . ltrim($rel, '/');
        if (!is_file($abs)) {
            throw new \RuntimeException('Arquivo CNAB não encontrado.');
        }
        $bin = file_get_contents($abs);
        if ($bin === false) {
            throw new \RuntimeException('Falha ao ler arquivo CNAB.');
        }
        return $bin;
    }
}
