<?php
/**
 * Worker da fila do EducaMail: campanhas (lotes) + envio das mensagens de todas as escolas habilitadas.
 *
 * Justiça entre escolas: DistribuidorFilaService (round-robin ponderado por peso_prioridade), então uma escola
 * com fila grande não impede as outras. Quotas e limites por minuto ficam no FilaService/QuotaService.
 * Vários workers podem rodar em paralelo com slots diferentes (FOR UPDATE SKIP LOCKED na reivindicação).
 *
 * Cron (a cada minuto; cada execução trabalha ~50s):
 *   * * * * * /usr/bin/php /caminho/backend/cron/educamail_worker.php 1 50 >> /caminho/backend/storage/logs/cron_educamail_saida.log 2>&1
 */

use App\Modulos\EducaMail\Services\CampanhaService;
use App\Modulos\EducaMail\Services\DistribuidorFilaService;

require __DIR__ . '/educamail_comum.php';

$slot = isset($argv[1]) && ctype_digit($argv[1]) ? (int) $argv[1] : 1;
$orcamentoSegundos = isset($argv[2]) && ctype_digit($argv[2]) ? max(5, min(290, (int) $argv[2])) : 50;
$inicio = microtime(true);

try {
    if (!educamail_instalado() || !educamail_lock('worker_' . $slot)) {
        exit(0);
    }
    $escolas = educamail_escolas_habilitadas();
    if (!$escolas) {
        exit(0);
    }

    $campanhas = ['iniciadas' => 0, 'enfileiradas' => 0, 'concluidas' => 0];
    if ($slot === 1) {
        foreach ($escolas as $e) {
            try {
                $ctx = educamail_contexto($e['escola_id']);
                $nomeLock = 'educamail_campanhas_' . $e['escola_id'];
                $st = $ctx->tenant->prepare('SELECT GET_LOCK(:n, 0)');
                $st->execute([':n' => $nomeLock]);
                if ((int) $st->fetchColumn() !== 1) {
                    continue;
                }
                try {
                    foreach ((new CampanhaService($ctx))->processar() as $k => $v) {
                        $campanhas[$k] += $v;
                    }
                } finally {
                    $ctx->tenant->prepare('SELECT RELEASE_LOCK(:n)')->execute([':n' => $nomeLock]);
                }
            } catch (\Throwable $ex) {
                educamail_log('worker', 'campanhas escola ' . $e['escola_id'] . ': ' . get_class($ex));
            }
        }
    }

    $totais = (new DistribuidorFilaService())->executar(
        $escolas,
        'educamail_contexto',
        $orcamentoSegundos - (microtime(true) - $inicio),
        static fn(int $escola, \Throwable $ex) => educamail_log('worker', 'fila escola ' . $escola . ': ' . get_class($ex))
    );

    if ($totais['processadas'] > 0 || array_sum($campanhas) > 0) {
        educamail_log('worker', sprintf(
            'slot=%d escolas=%d processadas=%d aceitas=%d adiadas=%d falhas=%d incertas=%d campanhas(iniciadas=%d lotes=%d concluidas=%d) %.1fs',
            $slot, count($escolas), $totais['processadas'], $totais['aceitas'], $totais['adiadas'], $totais['falhas'], $totais['incertas'],
            $campanhas['iniciadas'], $campanhas['enfileiradas'], $campanhas['concluidas'], microtime(true) - $inicio
        ));
    }
} catch (\Throwable $e) {
    educamail_log('worker', 'FATAL: ' . get_class($e) . ' ' . \App\Modulos\EducaMail\Suporte\Sanitizador::erro($e->getMessage(), 200));
    exit(1);
}
exit(0);
