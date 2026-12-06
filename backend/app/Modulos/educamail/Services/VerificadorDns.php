<?php

namespace App\Modulos\EducaMail\Services;

use App\Modulos\EducaMail\Suporte\ResolvedorDns;

/** Leitura e sugestão de SPF/DKIM/DMARC sem jamais propor dois registros SPF. */
final class VerificadorDns
{
    public function __construct(private ResolvedorDns $dns)
    {
    }

    /** @return list<string> registros SPF publicados no nome */
    public function spfs(string $dominio): array
    {
        return array_values(array_filter($this->dns->txt($dominio), static fn($t) => stripos(ltrim($t), 'v=spf1') === 0));
    }

    /**
     * Sugere o SPF final: mescla os includes da OCI no registro existente, ou cria um novo.
     * @param list<string> $includes
     */
    public static function spfSugerido(?string $atual, array $includes): string
    {
        if ($atual === null || trim($atual) === '') {
            return 'v=spf1 ' . implode(' ', array_map(static fn($i) => 'include:' . $i, $includes)) . ' ~all';
        }
        $termos = preg_split('/\s+/', trim($atual)) ?: [];
        $faltantes = [];
        foreach ($includes as $i) {
            if (!in_array('include:' . strtolower($i), array_map('strtolower', $termos), true)) {
                $faltantes[] = 'include:' . $i;
            }
        }
        if ($faltantes === []) {
            return trim($atual);
        }
        $saida = [];
        $inserido = false;
        foreach ($termos as $t) {
            if (!$inserido && preg_match('/^[~?+-]?all$/i', $t)) {
                array_push($saida, ...$faltantes);
                $inserido = true;
            }
            if (preg_match('/^redirect=/i', $t) && !$inserido) {
                array_push($saida, ...$faltantes);
                $inserido = true;
            }
            $saida[] = $t;
        }
        if (!$inserido) {
            array_push($saida, ...$faltantes);
        }
        return implode(' ', $saida);
    }

    /** @param list<string> $includes */
    public function spfOk(string $dominio, array $includes): array
    {
        $spfs = $this->spfs($dominio);
        if (count($spfs) > 1) {
            return ['ok' => false, 'atual' => implode(' | ', $spfs), 'mensagem' => 'Há mais de um registro SPF; mantenha só um.'];
        }
        $atual = $spfs[0] ?? null;
        $ok = $atual !== null && self::spfSugerido($atual, $includes) === trim($atual);
        return ['ok' => $ok, 'atual' => $atual, 'mensagem' => $ok ? 'SPF inclui a OCI.' : 'SPF sem o include da OCI.'];
    }

    public function cnameOk(string $nome, string $esperado): array
    {
        $alvos = $this->dns->cname($nome);
        $esperado = rtrim(strtolower($esperado), '.');
        return ['ok' => in_array($esperado, $alvos, true), 'atual' => implode(', ', $alvos)];
    }

    public function dmarc(string $dominio): array
    {
        foreach ($this->dns->txt('_dmarc.' . $dominio) as $t) {
            if (stripos(ltrim($t), 'v=DMARC1') === 0) {
                return ['ok' => true, 'atual' => $t];
            }
        }
        return ['ok' => false, 'atual' => null];
    }
}
