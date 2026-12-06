<?php

namespace App\Modulos\EducaMail\Suporte;

final class ResolvedorDnsSistema implements ResolvedorDns
{
    public function enderecos(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }
        $ips = [];
        foreach ([DNS_A => 'ip', DNS_AAAA => 'ipv6'] as $tipo => $campo) {
            $registros = @dns_get_record($host, $tipo);
            foreach (is_array($registros) ? $registros : [] as $r) {
                if (!empty($r[$campo])) {
                    $ips[] = (string) $r[$campo];
                }
            }
        }
        return array_values(array_unique($ips));
    }

    public function txt(string $nome): array
    {
        $registros = @dns_get_record($nome, DNS_TXT);
        $valores = [];
        foreach (is_array($registros) ? $registros : [] as $r) {
            if (isset($r['entries']) && is_array($r['entries'])) {
                $valores[] = implode('', $r['entries']);
            } elseif (isset($r['txt'])) {
                $valores[] = (string) $r['txt'];
            }
        }
        return $valores;
    }

    public function cname(string $nome): array
    {
        $registros = @dns_get_record($nome, DNS_CNAME);
        $alvos = [];
        foreach (is_array($registros) ? $registros : [] as $r) {
            if (!empty($r['target'])) {
                $alvos[] = rtrim(strtolower((string) $r['target']), '.');
            }
        }
        return $alvos;
    }
}
