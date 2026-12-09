<?php

namespace App\Modulos\EducaFiscal\Seguranca;

/**
 * Remove segredo e CPF completo de fila, log e auditoria.
 */
final class SanitizadorFiscal
{
    private const CAMPOS = [
        'token',
        'token_producao',
        'token_homologacao',
        'senha',
        'senha_certificado',
        'arquivo_certificado_base64',
        'csc',
        'csc_nfce_producao',
        'csc_nfce_homologacao',
        'id_token_nfce_producao',
        'id_token_nfce_homologacao',
        'authorization',
        'authorization_header',
        'cpf',
        'ciphertext',
        'nonce',
        'tag',
        'certificado',
        'password',
        'secret',
        'client_secret',
        'pfx',
    ];

    public static function limpar(array $dados): array
    {
        $limpo = [];
        foreach ($dados as $chave => $valor) {
            $nome = strtolower((string) $chave);
            if (in_array($nome, self::CAMPOS, true)
                || str_contains($nome, 'senha')
                || str_contains($nome, 'token')
                || str_contains($nome, 'cpf')
                || str_contains($nome, 'password')
                || str_contains($nome, 'secret')
                || str_contains($nome, 'pfx')) {
                $limpo[$chave] = '[redigido]';
                continue;
            }
            $limpo[$chave] = is_array($valor) ? self::limpar($valor) : $valor;
        }
        return $limpo;
    }
}
