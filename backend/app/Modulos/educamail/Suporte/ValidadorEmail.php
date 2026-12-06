<?php

namespace App\Modulos\EducaMail\Suporte;

/**
 * Validação de endereços, nomes e cabeçalhos. Tudo que vira cabeçalho MIME passa por aqui:
 * CR/LF, NUL e caracteres de controle são recusados (header injection).
 */
final class ValidadorEmail
{
    public static function normalizar(string $email): string
    {
        return strtolower(trim($email));
    }

    public static function endereco(string $email): bool
    {
        if ($email === '' || strlen($email) > 190 || self::temControle($email)) {
            return false;
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        $dominio = substr($email, strrpos($email, '@') + 1);
        return self::dominio($dominio);
    }

    public static function dominio(string $dominio): bool
    {
        $dominio = strtolower(trim($dominio));
        if ($dominio === '' || strlen($dominio) > 190 || self::temControle($dominio)) {
            return false;
        }
        return (bool) preg_match('/^(?=.{1,190}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D', $dominio);
    }

    /** Parte local para o domínio compartilhado: só minúsculas, dígitos, ponto e hífen. */
    public static function slug(string $slug): bool
    {
        return (bool) preg_match('/^[a-z0-9](?:[a-z0-9.-]{0,62}[a-z0-9])?$/D', $slug) && strpos($slug, '..') === false;
    }

    public static function textoCabecalho(string $valor, int $max = 255): bool
    {
        return !self::temControle($valor) && mb_strlen($valor) <= $max;
    }

    public static function pertenceAoDominio(string $email, string $dominio): bool
    {
        $email = self::normalizar($email);
        $dominio = strtolower(trim($dominio));
        return $dominio !== '' && substr($email, -strlen('@' . $dominio)) === '@' . $dominio;
    }

    public static function temControle(string $valor): bool
    {
        return (bool) preg_match('/[\x00-\x1F\x7F]/', $valor);
    }
}
