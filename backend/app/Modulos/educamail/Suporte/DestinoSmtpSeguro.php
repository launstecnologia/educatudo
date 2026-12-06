<?php

namespace App\Modulos\EducaMail\Suporte;

use InvalidArgumentException;

/**
 * Protege o SMTP próprio da escola contra SSRF: resolve o host uma vez, recusa se QUALQUER
 * IP resolvido for interno/reservado e devolve o IP fixado para a conexão (sem nova resolução,
 * o que impede DNS rebinding). O nome original segue para SNI e validação do certificado.
 */
final class DestinoSmtpSeguro
{
    public const PORTAS = [465, 587, 2525];

    public function __construct(private ResolvedorDns $dns)
    {
    }

    /**
     * @return array{host:string, ip:string, porta:int}
     */
    public function validar(string $host, int $porta): array
    {
        $host = strtolower(trim($host));
        if (!in_array($porta, self::PORTAS, true)) {
            throw new InvalidArgumentException('Porta SMTP não permitida. Use 465, 587 ou 2525.');
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            throw new InvalidArgumentException('Informe o nome do servidor SMTP, não um IP: o certificado TLS é validado pelo nome.');
        }
        if (!ValidadorEmail::dominio($host)) {
            throw new InvalidArgumentException('Servidor SMTP inválido.');
        }
        $ips = $this->dns->enderecos($host);
        if ($ips === []) {
            throw new InvalidArgumentException('O servidor SMTP não resolve no DNS.');
        }
        foreach ($ips as $ip) {
            if (!self::ipPublico($ip)) {
                throw new InvalidArgumentException('O servidor SMTP aponta para um endereço interno ou reservado.');
            }
        }
        return ['host' => $host, 'ip' => $ips[0], 'porta' => $porta];
    }

    public static function ipPublico(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        // IPv6 com IPv4 embutido (::ffff:a.b.c.d, ::a.b.c.d, 64:ff9b::a.b.c.d) é avaliado pelo IPv4.
        if (str_contains($ip, ':')) {
            $bin = inet_pton($ip);
            if ($bin === false) {
                return false;
            }
            $prefixo10 = substr($bin, 0, 10);
            $mapeado = $prefixo10 === str_repeat("\0", 10) && in_array(substr($bin, 10, 2), ["\xff\xff", "\0\0"], true);
            $nat64 = substr($bin, 0, 12) === "\x00\x64\xff\x9b" . str_repeat("\0", 8);
            if ($mapeado || $nat64) {
                $v4 = inet_ntop(substr($bin, 12, 4));
                return $v4 !== false && $v4 !== '0.0.0.0' && self::ipPublico($v4);
            }
            $primeiro = ord($bin[0]);
            if (($primeiro & 0xfe) === 0xfc /* fc00::/7 ULA */ || $primeiro === 0xff /* multicast */) {
                return false;
            }
            if ($primeiro === 0xfe && (ord($bin[1]) & 0xc0) === 0x80 /* fe80::/10 */) {
                return false;
            }
            if (substr($bin, 0, 4) === "\x20\x01\x0d\xb8" /* documentação */) {
                return false;
            }
        }
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            && !self::ipv4Especial($ip);
    }

    private static function ipv4Especial(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }
        $n = ip2long($ip);
        $faixas = [
            ['100.64.0.0', 10],   // CGNAT
            ['192.0.0.0', 24],
            ['192.0.2.0', 24],
            ['198.18.0.0', 15],
            ['198.51.100.0', 24],
            ['203.0.113.0', 24],
            ['224.0.0.0', 4],
            ['169.254.0.0', 16],  // inclui metadados 169.254.169.254
            ['127.0.0.0', 8],
            ['0.0.0.0', 8],
        ];
        foreach ($faixas as [$rede, $bits]) {
            $mascara = -1 << (32 - $bits);
            if (($n & $mascara) === (ip2long($rede) & $mascara)) {
                return true;
            }
        }
        return false;
    }
}
