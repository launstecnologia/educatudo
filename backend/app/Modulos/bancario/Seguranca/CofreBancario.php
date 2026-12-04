<?php

namespace App\Modulos\Bancario\Seguranca;

use App\Modulos\Bancario\Exceptions\BancarioException;

/**
 * AES-256-GCM com nonce único, tag e AAD.
 * A chave fica fora do banco. Não usa o MasterSecretVault.
 */
final class CofreBancario
{
    /** @param array<string,string> $chaves key_id => segredo cru */
    public function __construct(
        private readonly array $chaves,
        private readonly string $keyIdAtual
    ) {
        if ($this->chaves === [] || !isset($this->chaves[$this->keyIdAtual])) {
            throw new BancarioException('cofre_sem_chave', 'Cofre bancário sem chave atual.');
        }
    }

    public static function doAmbiente(): self
    {
        $bruta = isset($_ENV['BANCARIO_ENCRYPTION_KEY']) ? trim((string) $_ENV['BANCARIO_ENCRYPTION_KEY']) : '';
        if ($bruta === '') {
            $lida = getenv('BANCARIO_ENCRYPTION_KEY');
            $bruta = is_string($lida) ? trim($lida) : '';
        }
        if ($bruta === '') {
            throw new BancarioException(
                'cofre_sem_chave',
                'Defina BANCARIO_ENCRYPTION_KEY no ambiente. A chave não fica no código nem no banco.'
            );
        }
        return new self(['v1' => $bruta], 'v1');
    }

    public static function referenciaTenant(): string
    {
        if (defined('TENANT_SLUG')) {
            $slug = trim((string) TENANT_SLUG);
            if ($slug !== '') {
                return $slug;
            }
        }
        if (defined('TENANT_ID') && (int) TENANT_ID > 0) {
            return 't' . (int) TENANT_ID;
        }
        return 'local';
    }

    public static function aad(string $tenantRef, int $integracaoId, string $ambiente, string $proposito): string
    {
        $tenantRef = trim($tenantRef);
        if ($tenantRef === '' || $integracaoId <= 0 || $ambiente === '' || $proposito === '') {
            throw new BancarioException('aad_invalido', 'AAD do cofre está incompleto.');
        }
        return $tenantRef . '|' . $integracaoId . '|' . $ambiente . '|' . $proposito;
    }

    /**
     * @return array{key_id:string,nonce:string,tag:string,ciphertext:string,aad:string}
     */
    public function cifrar(string $segredo, string $aad): array
    {
        if ($segredo === '') {
            throw new BancarioException('segredo_vazio', 'Segredo vazio não é cifrado.');
        }
        $nonce = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $segredo,
            'aes-256-gcm',
            $this->material($this->keyIdAtual),
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            $aad,
            16
        );
        if ($ciphertext === false || strlen($tag) !== 16) {
            throw new BancarioException('cofre_cifra', 'Falha ao cifrar segredo bancário.');
        }
        return [
            'key_id' => $this->keyIdAtual,
            'nonce' => $nonce,
            'tag' => $tag,
            'ciphertext' => $ciphertext,
            'aad' => $aad,
        ];
    }

    /** @param array{key_id:string,nonce:string,tag:string,ciphertext:string,aad:string} $pacote */
    public function decifrar(array $pacote, string $aad): string
    {
        if (!hash_equals((string) ($pacote['aad'] ?? ''), $aad)) {
            throw new BancarioException('cofre_aad', 'AAD não confere. Segredo de outro tenant, integração ou ambiente.');
        }
        $keyId = (string) ($pacote['key_id'] ?? '');
        if (!isset($this->chaves[$keyId])) {
            throw new BancarioException('cofre_key_id', 'Versão de chave desconhecida.');
        }
        $plain = openssl_decrypt(
            (string) $pacote['ciphertext'],
            'aes-256-gcm',
            $this->material($keyId),
            OPENSSL_RAW_DATA,
            (string) $pacote['nonce'],
            (string) $pacote['tag'],
            $aad
        );
        if ($plain === false) {
            throw new BancarioException('cofre_adulterado', 'Segredo adulterado ou tag inválida.');
        }
        return $plain;
    }

    /**
     * Visão write-only: nunca devolve o segredo nem o material cifrado.
     *
     * @param array{key_id?:string,versao?:int} $pacote
     * @return array{possui_segredo:bool,key_id:string}
     */
    public function paraResposta(array $pacote): array
    {
        return [
            'possui_segredo' => true,
            'key_id' => (string) ($pacote['key_id'] ?? ''),
        ];
    }

    private function material(string $keyId): string
    {
        return hash('sha256', $this->chaves[$keyId], true);
    }
}
