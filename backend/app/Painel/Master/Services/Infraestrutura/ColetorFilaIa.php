<?php

namespace App\Painel\Master\Services\Infraestrutura;

use App\Painel\Master\Services\MasterFilaIaService;

/**
 * Fila de IA (ai_jobs) somada em todas as escolas ativas — mesma fonte de /master/fila-ia.
 * Abre uma conexão por escola, por isso roda de 30 em 30 segundos.
 */
final class ColetorFilaIa implements ColetorInfraestrutura
{
    public function chave(): string
    {
        return 'fila_ia';
    }

    public function intervaloSegundos(): int
    {
        return 30;
    }

    public function coletar(?array $anterior): array
    {
        $escolas = count(MasterFilaIaService::listarEscolasAtivas());
        $k = MasterFilaIaService::agregarKpis();

        $status = ResultadoColeta::pior(
            ResultadoColeta::OK,
            $k['travados'] > 0 ? ResultadoColeta::ALERTA : ResultadoColeta::OK,
            ResultadoColeta::nivel((float) $k['pending'], 50, 300),
            $k['erros'] ? ResultadoColeta::ALERTA : ResultadoColeta::OK
        );

        $linhas = [
            ['Escolas ativas', (string) $escolas],
            ['Na fila', ResultadoColeta::numero($k['pending'])],
            ['Processando', ResultadoColeta::numero($k['processing'])],
            ['Travados', ResultadoColeta::numero($k['travados'])],
            ['Com falha (total)', ResultadoColeta::numero($k['failed'])],
            ['Escolas com fila', (string) $k['escolas_com_fila']],
        ];
        foreach (array_slice($k['erros'], 0, 5) as $erro) {
            $linhas[] = ['Aviso', $erro];
        }

        return ResultadoColeta::montar($status, sprintf(
            '%s na fila · %s processando · %s travados',
            ResultadoColeta::numero($k['pending']),
            ResultadoColeta::numero($k['processing']),
            ResultadoColeta::numero($k['travados'])
        ), [
            'linhas' => $linhas,
            'metricas' => ['escolas' => $escolas, 'fila' => $k['pending'], 'processando' => $k['processing'], 'travados' => $k['travados']],
        ]);
    }
}
