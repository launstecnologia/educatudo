<?php

namespace App\Modulos\EducaMail\Suporte;

use RuntimeException;

/**
 * Cifra segredos do EducaMail (chave privada OCI, senha SMTP) com libsodium.
 * A chave deriva da MASTER_ENCRYPTION_KEY: nada de chave nova no .env nem no banco.
 */
final class Cofre
{
    private const CONTEXTO = 'educamail-credencial-v1';

    private static ?string $chaveTeste = null;

    public static function definirChaveParaTeste(?string $chave): void
    {
        self::$chaveTeste = $chave;
    }

    public static function cifrar(string $texto): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($texto, $nonce, self::chave()));
    }

    public static function decifrar(string $valor): string
    {
        $dados = base64_decode($valor, true);
        $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        if ($dados === false || strlen($dados) < $n + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new RuntimeException('Credencial do EducaMail ilegível.');
        }
        $texto = sodium_crypto_secretbox_open(substr($dados, $n), substr($dados, 0, $n), self::chave());
        if ($texto === false) {
            throw new RuntimeException('Credencial do EducaMail não confere com a chave atual.');
        }
        return $texto;
    }

    public static function mascarar(string $segredo): string
    {
        $len = strlen($segredo);
        if ($len === 0) {
            return '';
        }
        return '••••' . ($len > 12 ? substr($segredo, -4) : '');
    }

    /** Chave HMAC para Message-ID e tokens de descadastro, separada da chave de cifra. */
    public static function chaveHmac(string $finalidade): string
    {
        return hash_hkdf('sha256', self::mestra(), 32, 'educamail-hmac-' . $finalidade);
    }

    private static function chave(): string
    {
        $chave = hash_hkdf('sha256', self::mestra(), SODIUM_CRYPTO_SECRETBOX_KEYBYTES, self::CONTEXTO);
        if (strlen($chave) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('Não foi possível derivar a chave do EducaMail.');
        }
        return $chave;
    }

    private static function mestra(): string
    {
        if (self::$chaveTeste !== null) {
            return self::$chaveTeste;
        }
        return \App\Core\MasterSecretVault::getKey();
    }
}
