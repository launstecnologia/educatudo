<?php

namespace App\Modulos\EducaMail\Oci;

/** Logging Search (API 20190909) para eventos outboundaccepted/outboundrelayed. */
class ClienteOciLogs extends ClienteOci
{
    /** @return list<array> registros "data" de cada resultado */
    public function buscar(string $consulta, \DateTimeInterface $inicio, \DateTimeInterface $fim, int $limitePaginas = 20): array
    {
        $corpo = json_encode([
            'timeStart' => $inicio->format('Y-m-d\TH:i:s.v\Z'),
            'timeEnd' => $fim->format('Y-m-d\TH:i:s.v\Z'),
            'searchQuery' => $consulta,
            'isReturnFieldInfo' => false,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $registros = [];
        $pagina = null;
        for ($i = 0; $i < $limitePaginas; $i++) {
            $r = $this->requisitar('POST', Regioes::logs($this->credencial->regiao), '/search', ['limit' => 500, 'page' => $pagina], $corpo);
            foreach ($r->json()['results'] ?? [] as $resultado) {
                if (isset($resultado['data']) && is_array($resultado['data'])) {
                    $registros[] = $resultado['data'];
                }
            }
            $pagina = $r->header('opc-next-page');
            if (!$pagina) {
                break;
            }
        }
        return $registros;
    }

    public static function consultaEmailDelivery(string $compartimento): string
    {
        if (!preg_match('/^ocid1\.[a-z0-9.]+\.[a-z0-9._-]+$/i', $compartimento)) {
            throw new \InvalidArgumentException('Compartimento OCI inválido.');
        }
        return 'search "' . $compartimento . '" | type=\'com.oraclecloud.emaildelivery.emaildomain.outbound*\' | sort by datetime asc';
    }
}
