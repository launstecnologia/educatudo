<?php

namespace App\Modulos\EducaFiscal\Seguranca;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * AES-256-GCM com nonce único, tag e AAD.
 * A chave fica fora do banco. Não grava token, senha de certificado nem CSC em claro.
 */
final class CofreFiscal
{
    /** @param array<string,string> $chaves key_id => segredo cru */
    public function __construct(
        private readonly array $chaves,
        private readonly string $keyIdAtual
    ) {
        if ($this->chaves === [] || !isset($this->chaves[$this->keyIdAtual])) {
            throw new FiscalException('cofre_sem_chave', 'Cofre fiscal sem chave atual.');
        }
    }

    public static function doAmbiente(): self
    {
        $bruta = isset($_ENV['FISCAL_ENCRYPTION_KEY']) ? trim((string) $_ENV['FISCAL_ENCRYPTION_KEY']) : '';
        if ($bruta === '') {
            $lida = getenv('FISCAL_ENCRYPTION_KEY');
            $bruta = is_string($lida) ? trim($lida) : '';
        }
        if ($bruta === '') {
            throw new FiscalException('cofre_sem_chave', 'Defina FISCAL_ENCRYPTION_KEY no ambiente. A chave não fica no código nem no banco.');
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
            throw new FiscalException('aad_invalido', 'AAD do cofre fiscal está incompleto.');
        }
        return $tenantRef . '|' . $integracaoId . '|' . $ambiente . '|' . $proposito;
    }

    /**
     * @return array{key_id:string,nonce:string,tag:string,ciphertext:string,aad:string}
     */
    public function cifrar(string $segredo, string $aad): array
    {
        if ($segredo === '') {
            throw new FiscalException('segredo_vazio', 'Segredo vazio não é cifrado.');
        }
        if ($aad === '') {
            throw new FiscalException('aad_invalido', 'AAD do cofre fiscal está incompleto.');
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
            throw new FiscalException('cofre_cifra', 'Falha ao cifrar segredo fiscal.');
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
        if ($aad === '') {
            throw new FiscalException('aad_invalido', 'AAD do cofre fiscal está incompleto.');
        }
        if (!hash_equals((string) ($pacote['aad'] ?? ''), $aad)) {
            throw new FiscalException('cofre_aad', 'AAD não confere. Segredo de outro tenant, integração ou ambiente.');
        }
        $keyId = (string) ($pacote['key_id'] ?? '');
        if (!isset($this->chaves[$keyId])) {
            throw new FiscalException('cofre_key_id', 'Versão de chave desconhecida.');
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
            throw new FiscalException('cofre_adulterado', 'Segredo adulterado ou tag inválida.');
        }
        return $plain;
    }

    /**
     * @param array{key_id?:string} $pacote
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
