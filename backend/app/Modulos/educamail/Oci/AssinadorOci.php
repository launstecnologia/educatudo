<?php

namespace App\Modulos\EducaMail\Oci;

use RuntimeException;

/**
 * Assinatura de requisições OCI (HTTP Signatures draft-cavage-08, rsa-sha256), conforme
 * https://docs.oracle.com/en-us/iaas/Content/API/Concepts/signingrequests.htm
 * Ordem de headers igual à do SDK oficial: date (request-target) host [content-length content-type x-content-sha256].
 */
final class AssinadorOci
{
    public function __construct(private CredencialOci $credencial)
    {
    }

    /**
     * @param array<string,string> $headers nomes em minúsculas
     * @return array<string,string> headers completos, incluindo authorization
     */
    public function assinar(string $metodo, string $url, array $headers, string $corpo = '', ?int $agora = null): array
    {
        $metodo = strtolower($metodo);
        $partes = parse_url($url);
        if (!is_array($partes) || ($partes['scheme'] ?? '') !== 'https' || empty($partes['host'])) {
            throw new RuntimeException('Endpoint OCI precisa ser HTTPS.');
        }
        $alvo = ($partes['path'] ?? '/') . (isset($partes['query']) ? '?' . $partes['query'] : '');
        $headers = array_change_key_case($headers, CASE_LOWER);
        $headers['date'] = $headers['date'] ?? gmdate('D, d M Y H:i:s', $agora ?? time()) . ' GMT';
        $headers['host'] = $partes['host'] . (isset($partes['port']) ? ':' . $partes['port'] : '');

        $assinados = ['date', '(request-target)', 'host'];
        if (in_array($metodo, ['post', 'put', 'patch'], true)) {
            $headers['content-length'] = (string) strlen($corpo);
            $headers['content-type'] = $headers['content-type'] ?? 'application/json';
            $headers['x-content-sha256'] = base64_encode(hash('sha256', $corpo, true));
            array_push($assinados, 'content-length', 'content-type', 'x-content-sha256');
        }

        $texto = self::stringAssinatura($metodo, $alvo, $headers, $assinados);
        $chave = openssl_pkey_get_private($this->credencial->chavePrivadaPem, $this->credencial->senhaChave);
        if ($chave === false) {
            throw new RuntimeException('Chave privada OCI inválida ou senha incorreta.');
        }
        $assinatura = '';
        if (!openssl_sign($texto, $assinatura, $chave, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Falha ao assinar a requisição OCI.');
        }
        $headers['authorization'] = sprintf(
            'Signature version="1",keyId="%s",algorithm="rsa-sha256",headers="%s",signature="%s"',
            $this->credencial->keyId(),
            implode(' ', $assinados),
            base64_encode($assinatura)
        );
        return $headers;
    }

    /**
     * @param array<string,string> $headers
     * @param list<string> $assinados
     */
    public static function stringAssinatura(string $metodo, string $alvo, array $headers, array $assinados): string
    {
        $linhas = [];
        foreach ($assinados as $nome) {
            if ($nome === '(request-target)') {
                $linhas[] = '(request-target): ' . strtolower($metodo) . ' ' . $alvo;
                continue;
            }
            if (!array_key_exists($nome, $headers)) {
                throw new RuntimeException('Header obrigatório ausente na assinatura: ' . $nome);
            }
            $linhas[] = $nome . ': ' . $headers[$nome];
        }
        return implode("\n", $linhas);
    }

    /** Fingerprint MD5 da chave pública (formato mostrado no console OCI), para conferir no cadastro. */
    public static function fingerprint(string $pem, string $senha = ''): ?string
    {
        $chave = openssl_pkey_get_private($pem, $senha);
        if ($chave === false) {
            return null;
        }
        $publica = openssl_pkey_get_details($chave)['key'] ?? '';
        $der = base64_decode(preg_replace('/-----[^-]+-----|\s/', '', $publica) ?? '', true);
        if ($der === false || $der === '') {
            return null;
        }
        return implode(':', str_split(md5($der), 2));
    }
}
