<?php

namespace App\Painel\Master\Services\Infraestrutura;

use App\Infra\Services\CronJobService;

/**
 * Crons da plataforma (tabela cron_jobs no master, mesma fonte de /master/crons).
 * "Executar agora" parado há mais de 3 min indica que o disparador de minuto não está rodando.
 */
final class ColetorCrons implements ColetorInfraestrutura
{
    public function chave(): string
    {
        return 'crons';
    }

    public function intervaloSegundos(): int
    {
        return 15;
    }

    public function coletar(?array $anterior): array
    {
        if (!CronJobService::disponivel()) {
            return ResultadoColeta::semDados('A tabela cron_jobs ainda não existe no master.');
        }

        $jobs = CronJobService::listar();
        $ligados = array_filter($jobs, static fn ($j) => !empty($j['ativo']));
        $comErro = array_filter($ligados, static fn ($j) => in_array($j['ultimo_status'] ?? '', ['erro', 'timeout'], true));
        $rodando = array_filter($jobs, static fn ($j) => ($j['ultimo_status'] ?? '') === 'rodando');
        $presos = array_filter($jobs, static fn ($j) => !empty($j['rodando_ha_muito']));
        $pedidosParados = array_filter($jobs, static fn ($j) => ($j['pedido_pendente_min'] ?? 0) >= 3);

        $ultimoFim = null;
        foreach ($jobs as $j) {
            if (!empty($j['ultimo_fim']) && ($ultimoFim === null || $j['ultimo_fim'] > $ultimoFim)) {
                $ultimoFim = (string) $j['ultimo_fim'];
            }
        }

        $status = ResultadoColeta::OK;
        if ($comErro || $presos) {
            $status = ResultadoColeta::ALERTA;
        }
        if ($pedidosParados) {
            $status = ResultadoColeta::CRITICO;
        }

        $linhas = [
            ['Ligados', count($ligados) . ' de ' . count($jobs)],
            ['Rodando agora', implode(', ', array_map(static fn ($j) => (string) $j['nome'], $rodando)) ?: 'nenhum'],
            ['Último término', $ultimoFim ?? '—'],
        ];
        foreach ($comErro as $j) {
            $linhas[] = ['Falhou: ' . $j['nome'], (string) ($j['ultimo_status'] ?? '') . ' em ' . ($j['ultimo_fim'] ?? '—')];
        }
        foreach ($presos as $j) {
            $linhas[] = ['Passou do tempo: ' . $j['nome'], 'desde ' . ($j['ultimo_inicio'] ?? '—')];
        }
        if ($pedidosParados) {
            $linhas[] = ['Disparador', '"Executar agora" sem atender há 3+ min — o cron de minuto da VM parou?'];
        }

        return ResultadoColeta::montar($status, sprintf(
            '%d ligados · %d rodando · %d com erro',
            count($ligados),
            count($rodando),
            count($comErro)
        ), [
            'linhas' => $linhas,
            'metricas' => ['ligados' => count($ligados), 'rodando' => count($rodando), 'erros' => count($comErro)],
        ]);
    }
}
