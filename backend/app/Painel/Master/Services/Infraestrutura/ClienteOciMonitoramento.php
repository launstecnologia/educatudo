<?php

namespace App\Painel\Master\Services\Infraestrutura;

use App\Modulos\EducaMail\Oci\ClienteOci;

/**
 * OCI Monitoring (SummarizeMetricsData), reaproveitando a assinatura de requisição do EducaMail.
 * https://docs.oracle.com/en-us/iaas/api/#/en/monitoring/20180401/MetricData/SummarizeMetricsData
 */
final class ClienteOciMonitoramento extends ClienteOci
{
    /**
     * Último valor de cada recurso para uma consulta MQL.
     *
     * @return array<string,float> nome do recurso => último valor
     */
    public function ultimoValorPorRecurso(string $namespace, string $consulta, string $compartimento, int $minutos = 10): array
    {
        $fim = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $corpo = json_encode([
            'namespace' => $namespace,
            'query' => $consulta,
            'startTime' => $fim->modify("-{$minutos} minutes")->format('Y-m-d\TH:i:s.v\Z'),
            'endTime' => $fim->format('Y-m-d\TH:i:s.v\Z'),
            'resolution' => '1m',
        ]);
        $query = ['compartmentId' => $compartimento];
        if (str_starts_with($compartimento, 'ocid1.tenancy.')) {
            $query['compartmentIdInSubtree'] = 'true';
        }

        $base = 'https://telemetry.' . $this->credencial->regiao . '.oraclecloud.com/20180401';
        $resposta = $this->requisitar('POST', $base, '/metrics/actions/summarizeMetricsData', $query, (string) $corpo);

        $saida = [];
        foreach ($resposta->json() as $serie) {
            $pontos = $serie['aggregatedDatapoints'] ?? [];
            if (!$pontos) {
                continue;
            }
            $nome = (string) ($serie['dimensions']['resourceDisplayName'] ?? $serie['dimensions']['resourceName'] ?? 'recurso');
            $saida[$nome] = (float) end($pontos)['value'];
        }
        return $saida;
    }
}
