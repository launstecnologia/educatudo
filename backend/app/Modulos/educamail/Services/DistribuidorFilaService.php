<?php

namespace App\Modulos\EducaMail\Services;

/**
 * Justiça entre escolas no worker: rodadas round-robin em ordem aleatória; em cada rodada a escola
 * processa até peso × LOTE_POR_PESO mensagens. Escola sem trabalho sai das rodadas seguintes.
 */
final class DistribuidorFilaService
{
    public const LOTE_POR_PESO = 5;

    /** @var array<int,FilaService> */
    private array $filas = [];

    /**
     * @param list<array{escola_id:int,peso:int}> $escolas
     * @param callable(int):Contexto $contexto
     * @param callable(int,\Throwable):void|null $aoFalhar
     * @return array{processadas:int,aceitas:int,adiadas:int,falhas:int,incertas:int,rodadas:int}
     */
    public function executar(array $escolas, callable $contexto, float $orcamentoSegundos, ?callable $aoFalhar = null, bool $embaralhar = true): array
    {
        $inicio = microtime(true);
        $totais = ['processadas' => 0, 'aceitas' => 0, 'adiadas' => 0, 'falhas' => 0, 'incertas' => 0, 'rodadas' => 0];
        $ativas = $escolas;
        while ($ativas && (microtime(true) - $inicio) < $orcamentoSegundos) {
            if ($embaralhar) {
                shuffle($ativas);
            }
            $totais['rodadas']++;
            $proximas = [];
            foreach ($ativas as $e) {
                if ((microtime(true) - $inicio) >= $orcamentoSegundos) {
                    break;
                }
                try {
                    $this->filas[$e['escola_id']] ??= new FilaService($contexto($e['escola_id']));
                    $r = $this->filas[$e['escola_id']]->processar(max(1, min(10, $e['peso'])) * self::LOTE_POR_PESO);
                } catch (\Throwable $ex) {
                    if ($aoFalhar) {
                        $aoFalhar($e['escola_id'], $ex);
                    }
                    continue;
                }
                foreach ($r as $k => $v) {
                    $totais[$k] += $v;
                }
                if ($r['processadas'] > 0) {
                    $proximas[] = $e;
                }
            }
            $ativas = $proximas;
        }
        return $totais;
    }
}
