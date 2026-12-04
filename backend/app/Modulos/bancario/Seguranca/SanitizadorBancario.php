<?php

namespace App\Modulos\Bancario\Seguranca;

/**
 * Remove segredos de logs e respostas. A comparação é pelo nome do campo.
 */
final class SanitizadorBancario
{
    private const CAMPOS = [
        'client_secret',
        'client_id',
        'access_token',
        'refresh_token',
        'ciphertext',
        'senha',
        'senha_ciphertext',
        'password',
        'authorization',
        'token',
        'gw-dev-app-key',
        'developer_application_key',
        'api_key',
        'nonce',
        'tag',
        'pix_copia_cola',
        'identidadeportador',
        'nomeportador',
        'numeroinscricao',
    ];

    public static function limpar(array $dados): array
    {
        $limpo = [];
        foreach ($dados as $chave => $valor) {
            $nome = strtolower((string) $chave);
            if (in_array($nome, self::CAMPOS, true)) {
                $limpo[$chave] = '[redigido]';
                continue;
            }
            $limpo[$chave] = is_array($valor) ? self::limpar($valor) : $valor;
        }
        return $limpo;
    }

    public static function limparTexto(string $texto): string
    {
        $limpo = preg_replace(
            '/(client_secret|access_token|authorization|password|senha|token|gw-dev-app-key|api_key)\s*[:=]\s*\S+/i',
            '$1=[redigido]',
            $texto
        );
        return substr($limpo ?? $texto, 0, 255);
    }
}
