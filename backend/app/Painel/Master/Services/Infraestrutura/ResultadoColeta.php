<?php

namespace App\Painel\Master\Services\Infraestrutura;

/**
 * Formato único que todo coletor devolve.
 *
 * - status: ok | alerta | critico | sem_dados
 * - resumo: uma linha curta exibida dentro da caixa do mapa
 * - linhas: lista de [rotulo, valor] para o painel de detalhe
 * - barras: lista de [rotulo, atual, maximo, sufixo] (barras de uso dentro da caixa)
 * - metricas: números soltos que o montador do mapa usa (cards, arestas, histórico)
 * - bruto: contadores para cálculo de taxa na próxima coleta (não vai para o navegador)
 * - mensagem: explicação quando status = sem_dados / erro de leitura
 */
final class ResultadoColeta
{
    public const OK = 'ok';
    public const ALERTA = 'alerta';
    public const CRITICO = 'critico';
    public const SEM_DADOS = 'sem_dados';

    private const PESO = [self::SEM_DADOS => 0, self::OK => 1, self::ALERTA => 2, self::CRITICO => 3];

    /**
     * @param array<string,mixed> $extra
     * @return array<string,mixed>
     */
    public static function montar(string $status, string $resumo, array $extra = []): array
    {
        return array_merge([
            'status' => $status,
            'resumo' => $resumo,
            'linhas' => [],
            'barras' => [],
            'metricas' => [],
            'bruto' => [],
            'mensagem' => null,
        ], $extra);
    }

    /** @return array<string,mixed> */
    public static function semDados(string $mensagem, string $resumo = 'sem leitura'): array
    {
        return self::montar(self::SEM_DADOS, $resumo, ['mensagem' => $mensagem]);
    }

    /** Nível pelo valor: >= critico → critico; >= alerta → alerta; senão ok. */
    public static function nivel(?float $valor, float $alerta, float $critico): string
    {
        if ($valor === null) {
            return self::OK;
        }
        if ($valor >= $critico) {
            return self::CRITICO;
        }
        return $valor >= $alerta ? self::ALERTA : self::OK;
    }

    /** O pior entre os status informados (sem_dados só vence se todos forem sem_dados). */
    public static function pior(string ...$status): string
    {
        $pior = self::SEM_DADOS;
        foreach ($status as $s) {
            if ((self::PESO[$s] ?? 0) > (self::PESO[$pior] ?? 0)) {
                $pior = $s;
            }
        }
        return $pior;
    }

    /**
     * Taxa por segundo entre duas leituras de um contador crescente.
     * Devolve null na primeira leitura ou quando o contador zerou (restart do serviço).
     *
     * @param array<string,mixed>|null $anterior
     */
    public static function taxaPorSegundo(?array $anterior, string $campo, float $atual, float $agora): ?float
    {
        if (!$anterior || !isset($anterior['bruto'][$campo], $anterior['bruto']['_t'])) {
            return null;
        }
        $dt = $agora - (float) $anterior['bruto']['_t'];
        $dv = $atual - (float) $anterior['bruto'][$campo];
        if ($dt <= 0.5 || $dv < 0) {
            return null;
        }
        return $dv / $dt;
    }

    public static function bytes(float $bytes): string
    {
        $unidades = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($unidades) - 1) {
            $bytes /= 1024;
            $i++;
        }
        return number_format($bytes, $i === 0 ? 0 : 1, ',', '.') . ' ' . $unidades[$i];
    }

    public static function numero(float $valor, int $casas = 0): string
    {
        return number_format($valor, $casas, ',', '.');
    }

    public static function duracao(int $segundos): string
    {
        if ($segundos < 3600) {
            return intdiv($segundos, 60) . ' min';
        }
        if ($segundos < 86400) {
            return intdiv($segundos, 3600) . ' h';
        }
        return intdiv($segundos, 86400) . ' d';
    }
}
