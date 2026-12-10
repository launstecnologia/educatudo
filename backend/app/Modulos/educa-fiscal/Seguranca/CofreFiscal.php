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

    /**
     * Cofre da escola. A chave é derivada da MASTER_ENCRYPTION_KEY (já exigida em produção)
     * com HKDF e a referência da escola: cada escola tem a sua, sem variável nova no .env.
     *
     * Se FISCAL_ENCRYPTION_KEY existir (instalações antigas), ela continua abrindo o que já
     * foi gravado com key_id v1; o que for gravado daqui em diante usa a chave v2 da escola.
     */
    public static function doAmbiente(?string $tenantRef = null): self
    {
        $tenantRef = trim($tenantRef ?? self::referenciaTenant());
        $chaves = ['v2' => self::chaveDaEscola($tenantRef)];
        $legada = isset($_ENV['FISCAL_ENCRYPTION_KEY']) ? trim((string) $_ENV['FISCAL_ENCRYPTION_KEY']) : '';
        if ($legada === '') {
            $lida = getenv('FISCAL_ENCRYPTION_KEY');
            $legada = is_string($lida) ? trim($lida) : '';
        }
        if ($legada !== '') {
            $chaves['v1'] = $legada;
        }
        return new self($chaves, 'v2');
    }

    /** HKDF-SHA256(MASTER_ENCRYPTION_KEY, info = educa-fiscal|escola). Chave crua de 32 bytes. */
    public static function chaveDaEscola(string $tenantRef, ?string $mestra = null): string
    {
        if ($tenantRef === '') {
            throw new FiscalException('cofre_sem_escola', 'O cofre fiscal precisa saber de qual escola é a chave.');
        }
        if ($mestra === null) {
            try {
                $mestra = \App\Core\MasterSecretVault::getKey();
            } catch (\Throwable) {
                throw new FiscalException('cofre_sem_chave', 'Defina MASTER_ENCRYPTION_KEY no ambiente do servidor.');
            }
        }
        return hash_hkdf('sha256', $mestra, 32, 'educa-fiscal|' . $tenantRef, 'educatudo-fiscal-v2');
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
