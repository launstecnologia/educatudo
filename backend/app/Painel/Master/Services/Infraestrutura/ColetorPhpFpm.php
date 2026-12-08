<?php

namespace App\Painel\Master\Services\Infraestrutura;

/**
 * Pool do PHP-FPM via pm.status_path (/fpm-status?json), lido pelo servidor interno do Nginx.
 * O próprio fluxo do mapa ocupa 1 worker enquanto está aberto.
 */
final class ColetorPhpFpm implements ColetorInfraestrutura
{
    public function chave(): string
    {
        return 'php';
    }

    public function intervaloSegundos(): int
    {
        return 3;
    }

    public function coletar(?array $anterior): array
    {
        $agora = microtime(true);
        $r = SuporteInfraestrutura::http('GET', SuporteInfraestrutura::urlStatusInterno() . '/fpm-status?json');
        $d = json_decode($r['corpo'], true);
        if ($r['status'] !== 200 || !is_array($d) || !isset($d['active processes'])) {
            return ResultadoColeta::semDados(
                'O status do PHP-FPM não respondeu. Confira pm.status_path = /fpm-status no www.conf e o docker/nginx/status-interno.conf.',
                'no ar · sem métricas'
            );
        }

        $maxFilhos = $this->maxFilhos();
        $ocupados = (int) $d['active processes'];
        $ociosos = (int) ($d['idle processes'] ?? 0);
        $fila = (int) ($d['listen queue'] ?? 0);
        $limiteAtingido = (int) ($d['max children reached'] ?? 0);
        $aceitas = (float) ($d['accepted conn'] ?? 0);
        $lentas = (int) ($d['slow requests'] ?? 0);

        $porSeg = ResultadoColeta::taxaPorSegundo($anterior, 'aceitas', $aceitas, $agora);
        $porMin = $porSeg === null ? null : $porSeg * 60;
        $uso = $maxFilhos > 0 ? 100 * $ocupados / $maxFilhos : null;
        $limiteAnterior = (int) ($anterior['bruto']['limite_atingido'] ?? $limiteAtingido);

        $status = ResultadoColeta::pior(
            ResultadoColeta::OK,
            ResultadoColeta::nivel($uso, 70, 90),
            $fila > 0 ? ResultadoColeta::ALERTA : ResultadoColeta::OK,
            $limiteAtingido > $limiteAnterior ? ResultadoColeta::ALERTA : ResultadoColeta::OK
        );

        return ResultadoColeta::montar($status, sprintf('%d ocupados de %d · fila %d', $ocupados, $maxFilhos, $fila), [
            'barras' => [
                ['Workers', $ocupados, max(1, $maxFilhos), ''],
            ],
            'linhas' => [
                ['Workers ocupados', "$ocupados de $maxFilhos (ociosos: $ociosos)"],
                ['Pico de ocupados', (string) ($d['max active processes'] ?? '—')],
                ['Pedidos/min no PHP', $porMin === null ? 'calculando…' : ResultadoColeta::numero($porMin)],
                ['Fila de espera', (string) $fila],
                ['Vezes que bateu no limite', (string) $limiteAtingido],
                ['Pedidos lentos', (string) $lentas],
                ['Pool ligado há', ResultadoColeta::duracao((int) ($d['start since'] ?? 0))],
            ],
            'metricas' => ['ocupados' => $ocupados, 'max' => $maxFilhos, 'pedidos_min' => $porMin, 'fila' => $fila],
            'bruto' => ['_t' => $agora, 'aceitas' => $aceitas, 'limite_atingido' => $limiteAtingido],
        ]);
    }

    /** pm.max_children do pool: lido do conf montado no container, com fallback em env. */
    private function maxFilhos(): int
    {
        $env = (int) SuporteInfraestrutura::env('INFRA_FPM_MAX_FILHOS', '0');
        if ($env > 0) {
            return $env;
        }
        foreach (glob('/usr/local/etc/php-fpm.d/*.conf') ?: [] as $arquivo) {
            $conteudo = (string) @file_get_contents($arquivo);
            if (preg_match_all('/^\s*pm\.max_children\s*=\s*(\d+)/m', $conteudo, $m)) {
                $valor = (int) end($m[1]);
            }
        }
        return $valor ?? 50;
    }
}
