<?php

namespace App\Painel\Master\Services\Infraestrutura;

use App\Core\RedisCache;

/**
 * Redis da VM (cache de tenant, sessões, travas). INFO pela mesma conexão do RedisCache.
 */
final class ColetorRedis implements ColetorInfraestrutura
{
    public function chave(): string
    {
        return 'redis';
    }

    public function intervaloSegundos(): int
    {
        return 3;
    }

    public function coletar(?array $anterior): array
    {
        $info = RedisCache::info();
        if ($info === null) {
            // Em produção o Redis é obrigatório (cache de tenant e sessão): fora do ar é crítico.
            return ResultadoColeta::montar(ResultadoColeta::CRITICO, 'sem resposta', [
                'mensagem' => 'O PHP não conseguiu falar com o Redis (REDIS_HOST/REDIS_PORT). As escolas caem no caminho lento do banco master.',
            ]);
        }

        $usada = (float) ($info['used_memory'] ?? 0);
        $maxima = (float) ($info['maxmemory'] ?? 0);
        $uso = $maxima > 0 ? 100 * $usada / $maxima : null;
        $chaves = 0;
        foreach ($info as $nome => $valor) {
            if (preg_match('/^db\d+$/', (string) $nome)) {
                if (is_array($valor)) {
                    $chaves += (int) ($valor['keys'] ?? 0);
                } elseif (preg_match('/keys=(\d+)/', (string) $valor, $m)) {
                    $chaves += (int) $m[1];
                }
            }
        }
        $hits = (float) ($info['keyspace_hits'] ?? 0);
        $misses = (float) ($info['keyspace_misses'] ?? 0);
        $acerto = ($hits + $misses) > 0 ? 100 * $hits / ($hits + $misses) : null;
        $ops = (int) ($info['instantaneous_ops_per_sec'] ?? 0);

        return ResultadoColeta::montar(ResultadoColeta::nivel($uso, 85, 95), sprintf(
            '%s chaves · %s ops/s · %s',
            ResultadoColeta::numero($chaves),
            ResultadoColeta::numero($ops),
            ResultadoColeta::bytes($usada)
        ), [
            'barras' => $maxima > 0 ? [['Memória', $uso, 100, '%']] : [],
            'linhas' => [
                ['Versão', (string) ($info['redis_version'] ?? '—')],
                ['Memória', ResultadoColeta::bytes($usada) . ($maxima > 0 ? ' de ' . ResultadoColeta::bytes($maxima) : ' (sem limite)')],
                ['Chaves', ResultadoColeta::numero($chaves)],
                ['Operações/s', ResultadoColeta::numero($ops)],
                ['Acerto de cache', $acerto === null ? '—' : ResultadoColeta::numero($acerto, 1) . '%'],
                ['Clientes conectados', (string) ($info['connected_clients'] ?? '—')],
                ['Chaves expulsas por memória', ResultadoColeta::numero((float) ($info['evicted_keys'] ?? 0))],
                ['Ligado há', ResultadoColeta::duracao((int) ($info['uptime_in_seconds'] ?? 0))],
            ],
            'metricas' => ['ops' => $ops, 'chaves' => $chaves, 'memoria' => $uso],
        ]);
    }
}
