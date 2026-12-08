<?php

namespace App\Painel\Master\Services\Infraestrutura;

/**
 * A VM da OCI vista de dentro do container PHP.
 *
 * Sem lxcfs, /proc/stat, /proc/meminfo e /proc/loadavg do container mostram o host,
 * que é exatamente a VM. O disco é o do bind mount de backend/ (mesmo disco da VM).
 * O limite de memória do container PHP vem do cgroup (mem_limit do compose).
 */
final class ColetorServidor implements ColetorInfraestrutura
{
    public function __construct(private string $raizBackend)
    {
    }

    public function chave(): string
    {
        return 'vm';
    }

    public function intervaloSegundos(): int
    {
        return 3;
    }

    public function coletar(?array $anterior): array
    {
        $agora = microtime(true);
        $stat = @file_get_contents('/proc/stat');
        if (!is_string($stat) || !preg_match('/^cpu\s+(.+)$/m', $stat, $m)) {
            return ResultadoColeta::semDados('Este servidor não expõe /proc (ambiente fora de Linux/Docker).');
        }

        $campos = array_map('floatval', preg_split('/\s+/', trim($m[1])));
        $ocioso = ($campos[3] ?? 0) + ($campos[4] ?? 0);
        $total = array_sum(array_slice($campos, 0, 8));

        $cpu = null;
        if ($anterior && isset($anterior['bruto']['cpu_total'], $anterior['bruto']['cpu_ocioso'])) {
            $dTotal = $total - (float) $anterior['bruto']['cpu_total'];
            $dOcioso = $ocioso - (float) $anterior['bruto']['cpu_ocioso'];
            if ($dTotal > 0) {
                $cpu = max(0.0, min(100.0, 100 * (1 - $dOcioso / $dTotal)));
            }
        }

        $memInfo = $this->lerMeminfo();
        $memTotal = $memInfo['MemTotal'] ?? 0;
        $memDisponivel = $memInfo['MemAvailable'] ?? 0;
        $memUsada = max(0, $memTotal - $memDisponivel);
        $memPct = $memTotal > 0 ? 100 * $memUsada / $memTotal : null;

        $nucleos = max(1, (int) preg_match_all('/^processor\s*:/m', (string) @file_get_contents('/proc/cpuinfo')));
        $load = array_map('floatval', array_slice(explode(' ', trim((string) @file_get_contents('/proc/loadavg'))), 0, 3));
        $loadPorNucleo = isset($load[0]) ? $load[0] / $nucleos : null;

        $discoTotal = @disk_total_space($this->raizBackend) ?: 0;
        $discoLivre = @disk_free_space($this->raizBackend) ?: 0;
        $discoPct = $discoTotal > 0 ? 100 * ($discoTotal - $discoLivre) / $discoTotal : null;

        $uptime = (int) (float) explode(' ', (string) @file_get_contents('/proc/uptime'))[0];
        [$contUsada, $contLimite] = $this->memoriaContainer();

        $status = ResultadoColeta::pior(
            ResultadoColeta::OK,
            ResultadoColeta::nivel($cpu, 75, 90),
            ResultadoColeta::nivel($memPct, 85, 93),
            ResultadoColeta::nivel($discoPct, 80, 90),
            ResultadoColeta::nivel($loadPorNucleo, 1.5, 2.5)
        );

        $nome = SuporteInfraestrutura::env('INFRA_NOME_VM', 'VM principal');
        $barras = [
            ['CPU', $cpu ?? 0, 100, '%'],
            ['Memória', $memPct ?? 0, 100, '%'],
            ['Disco', $discoPct ?? 0, 100, '%'],
        ];
        if ($contLimite > 0) {
            $barras[] = ['Container PHP', 100 * $contUsada / $contLimite, 100, '%'];
        }

        return ResultadoColeta::montar($status, sprintf(
            '%d vCPU · CPU %s · mem %s',
            $nucleos,
            $cpu === null ? '…' : ResultadoColeta::numero($cpu) . '%',
            $memPct === null ? '—' : ResultadoColeta::numero($memPct) . '%'
        ), [
            'titulo' => $nome,
            'barras' => $barras,
            'linhas' => [
                ['vCPUs', (string) $nucleos],
                ['Carga (1/5/15 min)', implode(' · ', array_map(static fn ($v) => ResultadoColeta::numero($v, 2), $load))],
                ['Memória', ResultadoColeta::bytes($memUsada * 1024) . ' de ' . ResultadoColeta::bytes($memTotal * 1024)],
                ['Disco', ResultadoColeta::bytes($discoTotal - $discoLivre) . ' de ' . ResultadoColeta::bytes($discoTotal)],
                ['Container PHP', $contLimite > 0 ? ResultadoColeta::bytes($contUsada) . ' de ' . ResultadoColeta::bytes($contLimite) : 'sem limite lido'],
                ['Ligada há', ResultadoColeta::duracao($uptime)],
            ],
            'metricas' => ['cpu' => $cpu, 'memoria' => $memPct, 'disco' => $discoPct, 'load' => $load[0] ?? null],
            'bruto' => ['_t' => $agora, 'cpu_total' => $total, 'cpu_ocioso' => $ocioso],
        ]);
    }

    /** @return array<string,int> valores em kB */
    private function lerMeminfo(): array
    {
        $saida = [];
        foreach (explode("\n", (string) @file_get_contents('/proc/meminfo')) as $linha) {
            if (preg_match('/^(\w+):\s+(\d+)/', $linha, $m)) {
                $saida[$m[1]] = (int) $m[2];
            }
        }
        return $saida;
    }

    /** @return array{0:int,1:int} bytes usados e limite do cgroup (v2 ou v1); 0 quando não há limite */
    private function memoriaContainer(): array
    {
        $usada = @file_get_contents('/sys/fs/cgroup/memory.current');
        $limite = @file_get_contents('/sys/fs/cgroup/memory.max');
        if ($usada === false) {
            $usada = @file_get_contents('/sys/fs/cgroup/memory/memory.usage_in_bytes');
            $limite = @file_get_contents('/sys/fs/cgroup/memory/memory.limit_in_bytes');
        }
        $limiteInt = ctype_digit(trim((string) $limite)) ? (int) trim((string) $limite) : 0;
        // cgroup v1 usa um número gigante para "sem limite".
        if ($limiteInt > 1 << 50) {
            $limiteInt = 0;
        }
        return [(int) trim((string) $usada), $limiteInt];
    }
}
