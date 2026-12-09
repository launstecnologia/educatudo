<?php

namespace App\Modulos\EducaFiscal\Seguranca;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * Lê o certificado A1 (.pfx/.p12) só em memória para conferir senha, CNPJ e validade
 * antes de mandar à Focus. Nada do arquivo nem da senha é gravado.
 *
 * Certificados antigos usam cifra legada (RC2) que o OpenSSL 3 não abre sem o provider
 * "legacy". Nesse caso a conferência local fica como não verificada e a Focus valida no envio.
 */
final class CertificadoA1
{
    public const TAMANHO_MAXIMO = 102400;

    /** ICP-Brasil: OID 2.16.76.1.3.3 (CNPJ do titular) em DER. */
    private const OID_CNPJ_DER = "\x06\x05\x60\x4c\x01\x03\x03";

    private function __construct(
        public readonly bool $verificado,
        public readonly string $fingerprint,
        public readonly ?string $cnpj,
        public readonly ?string $titular,
        public readonly ?\DateTimeImmutable $validoDe,
        public readonly ?\DateTimeImmutable $validoAte
    ) {
    }

    public static function ler(string $pfx, string $senha): self
    {
        if ($pfx === '') {
            throw new FiscalException('certificado_vazio', 'Envie o arquivo do certificado A1 (.pfx ou .p12).');
        }
        if (strlen($pfx) > self::TAMANHO_MAXIMO) {
            throw new FiscalException('certificado_grande', 'O arquivo passou de 100 KB. Um certificado A1 costuma ter menos de 10 KB.');
        }
        if ($senha === '') {
            throw new FiscalException('senha_certificado', 'Informe a senha do certificado.');
        }
        if (ord($pfx[0]) !== 0x30) {
            throw new FiscalException('certificado_invalido', 'O arquivo não parece um certificado .pfx/.p12.');
        }
        while (openssl_error_string() !== false) {
        }
        $partes = [];
        if (!@openssl_pkcs12_read($pfx, $partes, $senha)) {
            $erros = '';
            while (($e = openssl_error_string()) !== false) {
                $erros .= ' ' . strtolower($e);
            }
            if (str_contains($erros, 'mac verify') || str_contains($erros, 'bad decrypt')) {
                throw new FiscalException('senha_incorreta', 'A senha não abre este certificado.');
            }
            if (str_contains($erros, 'unsupported') || str_contains($erros, 'legacy') || str_contains($erros, 'rc2')) {
                return new self(false, hash('sha256', $pfx), null, null, null, null);
            }
            throw new FiscalException('certificado_invalido', 'Não foi possível abrir o certificado. Confira o arquivo e a senha.');
        }
        $cert = (string) ($partes['cert'] ?? '');
        $info = $cert !== '' ? openssl_x509_parse($cert) : false;
        if (!is_array($info)) {
            throw new FiscalException('certificado_invalido', 'O arquivo não traz o certificado do titular.');
        }
        $cn = (string) ($info['subject']['CN'] ?? '');
        $fingerprint = (string) (openssl_x509_fingerprint($cert, 'sha256') ?: hash('sha256', $pfx));
        $de = isset($info['validFrom_time_t']) ? (new \DateTimeImmutable('@' . (int) $info['validFrom_time_t']))->setTimezone(new \DateTimeZone('America/Sao_Paulo')) : null;
        $ate = isset($info['validTo_time_t']) ? (new \DateTimeImmutable('@' . (int) $info['validTo_time_t']))->setTimezone(new \DateTimeZone('America/Sao_Paulo')) : null;
        return new self(true, $fingerprint, self::cnpj($cert, $cn), $cn !== '' ? $cn : null, $de, $ate);
    }

    /**
     * Recusa certificado vencido ou de outro CNPJ. Devolve avisos que não bloqueiam.
     *
     * @return list<string>
     */
    public function conferir(string $cnpjEmpresa, \DateTimeImmutable $agora): array
    {
        if (!$this->verificado) {
            return ['O certificado usa um formato antigo que o servidor não abre. A Focus confere a senha e a validade no envio.'];
        }
        if ($this->validoAte !== null && $this->validoAte <= $agora) {
            throw new FiscalException('certificado_vencido', 'O certificado venceu em ' . $this->validoAte->format('d/m/Y') . '.');
        }
        if ($this->validoDe !== null && $this->validoDe > $agora) {
            throw new FiscalException('certificado_futuro', 'O certificado só vale a partir de ' . $this->validoDe->format('d/m/Y') . '.');
        }
        $avisos = [];
        if ($this->cnpj === null) {
            $avisos[] = 'Não achei o CNPJ dentro do certificado. Confira se ele é do tipo e-CNPJ.';
        } elseif (substr($this->cnpj, 0, 8) !== substr($cnpjEmpresa, 0, 8)) {
            throw new FiscalException('certificado_outro_cnpj', 'O certificado é do CNPJ ' . $this->cnpj . ', não da empresa ' . $cnpjEmpresa . '.');
        } elseif ($this->cnpj !== $cnpjEmpresa) {
            $avisos[] = 'O certificado é da matriz (' . $this->cnpj . '). A Focus aceita para a filial do mesmo grupo.';
        }
        if ($this->validoAte !== null && $this->validoAte <= $agora->modify('+30 days')) {
            $avisos[] = 'O certificado vence em ' . $this->validoAte->format('d/m/Y') . '. Providencie a renovação.';
        }
        return $avisos;
    }

    private static function cnpj(string $certPem, string $cn): ?string
    {
        if (preg_match('/:(\d{14})\s*$/', $cn, $m)) {
            return $m[1];
        }
        $der = self::der($certPem);
        $pos = $der === null ? false : strpos($der, self::OID_CNPJ_DER);
        if ($pos !== false && preg_match('/(\d{14})/', substr($der, $pos + strlen(self::OID_CNPJ_DER), 40), $m)) {
            return $m[1];
        }
        return null;
    }

    private static function der(string $pem): ?string
    {
        if (!preg_match('/-----BEGIN CERTIFICATE-----(.+?)-----END CERTIFICATE-----/s', $pem, $m)) {
            return null;
        }
        $der = base64_decode(preg_replace('/\s+/', '', $m[1]) ?? '', true);
        return $der === false ? null : $der;
    }
}
