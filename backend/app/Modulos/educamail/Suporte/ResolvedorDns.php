<?php

namespace App\Modulos\EducaMail\Suporte;

interface ResolvedorDns
{
    /** @return list<string> IPs v4 e v6 do host */
    public function enderecos(string $host): array;

    /** @return list<string> valores TXT concatenados (um por registro) */
    public function txt(string $nome): array;

    /** @return list<string> alvos CNAME, sem ponto final */
    public function cname(string $nome): array;
}
