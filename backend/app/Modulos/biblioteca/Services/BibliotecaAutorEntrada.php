<?php

namespace App\Modulos\Biblioteca\Services;

class BibliotecaAutorEntrada
{
    /** @var list<string> */
    private const SUFIXOS = ['filho', 'neto', 'junior', 'jr', 'sobrinho'];

    public static function deNome(string $nome): string
    {
        $nome = trim((string) preg_replace('/\s+/u', ' ', $nome));
        if ($nome === '') {
            return '';
        }
        if (str_contains($nome, ',')) {
            return $nome;
        }
        $partes = explode(' ', $nome);
        if (count($partes) === 1) {
            return $partes[0];
        }
        $ultimo = count($partes) - 1;
        if (self::ehSufixo($partes[$ultimo]) && $ultimo >= 1) {
            $sobrenome = $partes[$ultimo - 1] . ' ' . $partes[$ultimo];
            $prenome = array_slice($partes, 0, $ultimo - 1);
        } else {
            $sobrenome = $partes[$ultimo];
            $prenome = array_slice($partes, 0, $ultimo);
        }
        if ($prenome === []) {
            return $sobrenome;
        }

        return $sobrenome . ', ' . implode(' ', $prenome);
    }

    public static function primeiroAutor(string $autores): string
    {
        $linha = trim(strtok(str_replace("\r", "\n", $autores), "\n") ?: '');

        return self::deNome($linha);
    }

    private static function ehSufixo(string $termo): bool
    {
        $termo = mb_strtolower(str_replace('.', '', $termo));
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $termo);

        return in_array($ascii !== false && $ascii !== '' ? $ascii : $termo, self::SUFIXOS, true);
    }
}
