<?php

namespace App\Painel\Master\Services\Infraestrutura;

use App\Infra\Services\CronExecucaoService;
use App\Modulos\EducaMail\Oci\ClienteHttpCurl;
use App\Modulos\EducaMail\Oci\ErroOci;
use App\Modulos\EducaMail\Services\ConfiguracaoMasterService;

/**
 * Métricas da própria OCI (o que a Oracle vê de fora): VM e MySQL gerenciado.
 *
 * Credencial: a API signing key já cadastrada no EducaMail (Master → Integrações → EducaMail).
 * O usuário dessa chave precisa de: allow group <grupo> to read metrics in compartment <compartimento>.
 * OCI_MONITORAMENTO_COMPARTIMENTO troca o compartimento, se a VM e o MySQL estiverem em outro.
 */
final class ColetorOci implements ColetorInfraestrutura
{
    private const VM = [
        'cpu' => ['oci_computeagent', 'CpuUtilization[1m].mean()'],
        'memoria' => ['oci_computeagent', 'MemoryUtilization[1m].mean()'],
        'rede_entrada' => ['oci_computeagent', 'NetworksBytesIn[1m].rate()'],
        'rede_saida' => ['oci_computeagent', 'NetworksBytesOut[1m].rate()'],
    ];

    private const MYSQL = [
        'cpu' => ['oci_mysql_database', 'CPUUtilization[1m].mean()'],
        'memoria' => ['oci_mysql_database', 'MemoryUtilization[1m].mean()'],
        'conexoes' => ['oci_mysql_database', 'CurrentConnections[1m].max()'],
        'conexoes_ativas' => ['oci_mysql_database', 'ActiveConnections[1m].max()'],
        'statements' => ['oci_mysql_database', 'Statements[1m].sum()'],
        'disco' => ['oci_mysql_database', 'DbVolumeUtilization[1m].max()'],
    ];

    public function chave(): string
    {
        return 'oci';
    }

    public function intervaloSegundos(): int
    {
        return 60;
    }

    public function coletar(?array $anterior): array
    {
        $master = CronExecucaoService::masterPdo();
        if (!$master || !class_exists(ConfiguracaoMasterService::class)) {
            return ResultadoColeta::semDados('Módulo EducaMail indisponível para ler a chave da OCI.');
        }
        try {
            $credencial = (new ConfiguracaoMasterService($master))->credencialOci();
        } catch (\Throwable $e) {
            $credencial = null;
        }
        if ($credencial === null) {
            return ResultadoColeta::semDados(
                'Cadastre a chave de API da OCI em Master → Integrações → EducaMail. A mesma chave serve para o monitoramento, com a política "read metrics".',
                'não configurada'
            );
        }

        $compartimento = SuporteInfraestrutura::env('OCI_MONITORAMENTO_COMPARTIMENTO', $credencial->compartimento);
        $cliente = new ClienteOciMonitoramento($credencial, new ClienteHttpCurl(), 6, 1);

        $erros = [];
        $vm = $this->ler($cliente, self::VM, $compartimento, $erros);
        if ($erros && str_contains(implode(' ', $erros), 'NotAuthorized')) {
            return ResultadoColeta::semDados(
                'A chave da OCI não tem permissão de leitura de métricas. Peça ao admin da OCI: allow group <grupo do usuário> to read metrics in compartment <compartimento>.',
                'sem permissão'
            );
        }
        $mysql = $this->ler($cliente, self::MYSQL, $compartimento, $erros);

        $status = ResultadoColeta::OK;
        foreach ($vm as $m) {
            $status = ResultadoColeta::pior($status, ResultadoColeta::nivel($m['cpu'] ?? null, 75, 90), ResultadoColeta::nivel($m['memoria'] ?? null, 85, 93));
        }
        foreach ($mysql as $m) {
            $status = ResultadoColeta::pior($status, ResultadoColeta::nivel($m['cpu'] ?? null, 75, 90), ResultadoColeta::nivel($m['disco'] ?? null, 80, 90));
        }
        if ($erros && !$vm && !$mysql) {
            $status = ResultadoColeta::ALERTA;
        }

        $linhas = [];
        foreach ($vm as $nome => $m) {
            $linhas[] = ['VM ' . $nome, sprintf(
                'CPU %s · mem %s · rede ↓%s/s ↑%s/s',
                $this->pct($m['cpu'] ?? null),
                $this->pct($m['memoria'] ?? null),
                ResultadoColeta::bytes((float) ($m['rede_entrada'] ?? 0)),
                ResultadoColeta::bytes((float) ($m['rede_saida'] ?? 0))
            )];
        }
        foreach ($mysql as $nome => $m) {
            $linhas[] = ['MySQL ' . $nome, sprintf(
                'CPU %s · mem %s · disco %s · %s conexões · %s statements/min',
                $this->pct($m['cpu'] ?? null),
                $this->pct($m['memoria'] ?? null),
                $this->pct($m['disco'] ?? null),
                isset($m['conexoes']) ? ResultadoColeta::numero($m['conexoes']) : '—',
                isset($m['statements']) ? ResultadoColeta::numero($m['statements']) : '—'
            )];
        }
        if ($erros) {
            $linhas[] = ['Avisos da OCI', implode(' | ', array_unique($erros))];
        }

        return ResultadoColeta::montar($status, sprintf('%d VM · %d MySQL', count($vm), count($mysql)), [
            'linhas' => $linhas,
            'metricas' => ['vm' => $vm, 'mysql' => $mysql],
            'mensagem' => (!$vm && !$mysql) ? 'A OCI não devolveu métricas no compartimento configurado.' : null,
        ]);
    }

    /**
     * @param array<string,array{0:string,1:string}> $consultas
     * @param list<string> $erros
     * @return array<string,array<string,float>> recurso => métrica => valor
     */
    private function ler(ClienteOciMonitoramento $cliente, array $consultas, string $compartimento, array &$erros): array
    {
        $saida = [];
        foreach ($consultas as $metrica => [$namespace, $mql]) {
            try {
                foreach ($cliente->ultimoValorPorRecurso($namespace, $mql, $compartimento) as $recurso => $valor) {
                    $saida[$recurso][$metrica] = $valor;
                }
            } catch (ErroOci $e) {
                $erros[] = $e->codigoOci;
                if ($e->status === 401 || $e->status === 404) {
                    break;
                }
            } catch (\Throwable $e) {
                $erros[] = mb_substr($e->getMessage(), 0, 120);
                break;
            }
        }
        return $saida;
    }

    private function pct(?float $v): string
    {
        return $v === null ? '—' : ResultadoColeta::numero($v) . '%';
    }
}
