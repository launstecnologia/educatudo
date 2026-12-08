<?php

namespace App\Painel\Master\Services\Infraestrutura;

/**
 * Nginx da VM via stub_status no servidor interno (porta 8088, só na rede do Docker).
 * Pedidos/min = diferença do contador "requests" entre duas leituras.
 */
final class ColetorNginx implements ColetorInfraestrutura
{
    public function chave(): string
    {
        return 'nginx';
    }

    public function intervaloSegundos(): int
    {
        return 3;
    }

    public function coletar(?array $anterior): array
    {
        $agora = microtime(true);
        $r = SuporteInfraestrutura::http('GET', SuporteInfraestrutura::urlStatusInterno() . '/nginx_status');
        if ($r['status'] !== 200 || !preg_match('/Active connections:\s*(\d+).*?\n\s*(\d+)\s+(\d+)\s+(\d+).*?Reading:\s*(\d+)\s+Writing:\s*(\d+)\s+Waiting:\s*(\d+)/s', $r['corpo'], $m)) {
            // Se esta página abriu, o Nginx está de pé: falta só o status interno.
            return ResultadoColeta::semDados(
                'O status interno do Nginx não respondeu em ' . SuporteInfraestrutura::urlStatusInterno()
                . '/nginx_status. Monte docker/nginx/status-interno.conf no container nginx e recarregue.',
                'no ar · sem métricas'
            );
        }

        [$ativas, $aceitas, $tratadas, $pedidos, $lendo, $escrevendo, $esperando] = array_map('intval', array_slice($m, 1));
        $porSeg = ResultadoColeta::taxaPorSegundo($anterior, 'pedidos', $pedidos, $agora);
        $porMin = $porSeg === null ? null : $porSeg * 60;
        $recusadas = $aceitas - $tratadas;

        return ResultadoColeta::montar(
            $recusadas > 0 ? ResultadoColeta::ALERTA : ResultadoColeta::OK,
            ($porMin === null ? '…' : ResultadoColeta::numero($porMin)) . ' pedidos/min · ' . $ativas . ' conexões',
            [
                'linhas' => [
                    ['Pedidos/min', $porMin === null ? 'calculando…' : ResultadoColeta::numero($porMin)],
                    ['Conexões ativas', (string) $ativas],
                    ['Lendo · escrevendo · aguardando', "$lendo · $escrevendo · $esperando"],
                    ['Conexões recusadas desde o início', (string) $recusadas],
                    ['Pedidos desde o início', ResultadoColeta::numero($pedidos)],
                ],
                'metricas' => ['pedidos_min' => $porMin, 'conexoes' => $ativas],
                'bruto' => ['_t' => $agora, 'pedidos' => $pedidos],
            ]
        );
    }
}
