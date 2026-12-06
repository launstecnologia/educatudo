<?php

namespace App\Modulos\EducaMail\Suporte;

/**
 * Limpa mensagens de erro antes de gravar no banco ou mostrar na tela:
 * remove chaves PEM, cabeçalhos Authorization, senhas em URLs e tokens longos.
 */
final class Sanitizador
{
    public static function erro(string $mensagem, int $max = 500): string
    {
        $limpo = preg_replace('/-----BEGIN [A-Z ]+-----.*?(-----END [A-Z ]+-----|$)/s', '[chave removida]', $mensagem) ?? '';
        $limpo = preg_replace('/(authorization|signature|password|senha|pass|token|secret)\s*[:=]\s*("[^"]*"|\S+)/i', '$1=[removido]', $limpo) ?? '';
        $limpo = preg_replace('#//[^/\s:@]+:[^/\s@]+@#', '//[removido]@', $limpo) ?? '';
        $limpo = preg_replace('/[A-Za-z0-9+\/=_-]{64,}/', '[removido]', $limpo) ?? '';
        $limpo = trim(preg_replace('/\s+/', ' ', $limpo) ?? '');
        return mb_substr($limpo, 0, $max);
    }

    /** E-mail mascarado para listagens com perfil sem acesso ao endereço completo. */
    public static function mascararEmail(string $email): string
    {
        $pos = strrpos($email, '@');
        if ($pos === false) {
            return '***';
        }
        $local = substr($email, 0, $pos);
        return mb_substr($local, 0, 2) . '***' . substr($email, $pos);
    }

    public static function hashEmail(string $email): string
    {
        return hash('sha256', ValidadorEmail::normalizar($email));
    }
}
