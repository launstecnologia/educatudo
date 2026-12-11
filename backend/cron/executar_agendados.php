<?php
/**
 * Dispatcher dos crons gerenciados pelo Master (Master > Crons).
 *
 * Crontab do servidor: UMA linha só, a cada minuto (substitui as linhas dos outros scripts):
 *   * * * * * /usr/bin/php /caminho/projeto/backend/cron/executar_agendados.php >> /caminho/projeto/backend/storage/logs/executar_agendados.log 2>&1
 *
 * Modos:
 *   php executar_agendados.php                      dispara os jobs ligados que casam com o minuto atual
 *                                                   ou que foram pedidos em "Executar agora"
 *   php executar_agendados.php --job=ID [--motivo=agendado|manual]
 *                                                   roda um job (processo separado, iniciado pelo dispatcher)
 *
 * Cada job roda em processo próprio, com trava por job (não sobrepõe), timeout e status gravado
 * em cron_jobs. Cada disparo também gera uma linha em cron_jobs_execucoes (histórico, em Master > Crons > Logs).
 * O dispatcher não espera os jobs terminarem, então um job longo não atrasa os outros.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "ERRO: vendor/autoload.php não encontrado. Rode composer install.\n");
    exit(1);
}
require_once $autoload;

// VM do site (PAPEL_VM=site) não roda crons: eles rodam na VM worker.
if (!\App\Core\PapelDaVm::rodaCronsEFila()) {
    fwrite(STDOUT, date('Y-m-d H:i:s') . " VM do site (PAPEL_VM=site): crons rodam na VM worker; nada feito.\n");
    exit(0);
}

use App\Infra\Services\CronExpressao;
use App\Infra\Services\CronJobService;

date_default_timezone_set(CronExpressao::FUSO);

function cronAgendadosLog(string $mensagem): void
{
    echo date('Y-m-d H:i:s') . ' ' . $mensagem . "\n";
}

/**
 * Roda um job e grava o resultado (cron_jobs e cron_jobs_execucoes). Retorna código de saída do dispatcher.
 */
function cronAgendadosExecutarJob(int $id, string $motivo = 'agendado'): int
{
    $job = CronJobService::buscar($id);
    if ($job === null) {
        cronAgendadosLog("job #{$id} não encontrado.");
        return 1;
    }
    $script = (string) $job['script'];
    if ((int) $job['ativo'] !== 1) {
        cronAgendadosLog("{$script} está desligado; não executado.");
        return 0;
    }
    if (!preg_match('/^[a-z0-9_]+\.php$/', $script) || !is_file(__DIR__ . '/' . $script)) {
        cronAgendadosLog("{$script}: arquivo inválido ou inexistente.");
        return 1;
    }
    if (!CronJobService::tentarTrava($id)) {
        cronAgendadosLog("{$script} ainda está rodando; disparo ignorado.");
        return 0;
    }

    $timeoutSeg = max(60, (int) $job['timeout_min'] * 60);
    $nomeLog = basename($script, '.php');
    $logScript = dirname(__DIR__) . '/storage/logs/cron_' . $nomeLog . '.log';

    $execucaoId = null;
    $statusFinal = 'erro';
    $codigoFinal = null;

    try {
        CronJobService::marcarInicio($id);
        $execucaoId = CronJobService::iniciarExecucao($id, $motivo);
        cronAgendadosLog("{$script} iniciado ({$motivo}).");

        $descritores = [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', $logScript, 'a'],
            2 => ['file', $logScript, 'a'],
        ];
        $processo = proc_open([PHP_BINARY, __DIR__ . '/' . $script], $descritores, $pipes, dirname(__DIR__));
        if (!is_resource($processo)) {
            CronJobService::marcarFim($id, 'erro', null);
            $statusFinal = 'erro';
            cronAgendadosLog("{$script}: não foi possível iniciar o processo.");
            return 1;
        }

        // Uma única leitura de proc_get_status por volta. O exitcode só vem na leitura que vê o
        // processo encerrado (depois disso o PHP já o recolheu), então capturamos ali mesmo.
        $limite = time() + $timeoutSeg;
        $proximoPing = time() + 60;
        $proximaRenovacao = time() + CronJobService::TRAVA_RENOVAR_SEG;
        $morteEnviadaEm = null;
        $estourou = false;
        $codigo = null;

        while (true) {
            $st = proc_get_status($processo);
            if (!$st['running']) {
                $codigo = (int) $st['exitcode'];
                break;
            }
            // Mantém a trava compartilhada (Redis) enquanto o job roda, para outra VM não disparar o mesmo cron.
            if (time() >= $proximaRenovacao) {
                if (!CronJobService::renovarTrava($id)) {
                    cronAgendadosLog("{$script}: não consegui renovar a trava compartilhada (Redis).");
                }
                $proximaRenovacao = time() + CronJobService::TRAVA_RENOVAR_SEG;
            }
            // Mantém a conexão com o master viva durante jobs longos.
            if (time() >= $proximoPing) {
                CronJobService::manterConexao();
                $proximoPing = time() + 60;
            }
            if (!$estourou && time() >= $limite) {
                $estourou = true;
                $morteEnviadaEm = time();
                proc_terminate($processo, 15);
            } elseif ($estourou && $morteEnviadaEm !== null && time() - $morteEnviadaEm >= 10) {
                proc_terminate($processo, 9);
                $morteEnviadaEm = null;
            }
            sleep(1);
        }
        proc_close($processo);

        if ($estourou) {
            CronJobService::marcarFim($id, 'timeout', null);
            $statusFinal = 'timeout';
            cronAgendadosLog("{$script} passou de {$job['timeout_min']} min e foi encerrado.");
            return 1;
        }
        if ($codigo === 0) {
            CronJobService::marcarFim($id, 'ok', 0);
            $statusFinal = 'ok';
            $codigoFinal = 0;
            cronAgendadosLog("{$script} terminou com sucesso.");
            return 0;
        }
        $codigoGravado = $codigo >= 0 ? $codigo : null;
        CronJobService::marcarFim($id, 'erro', $codigoGravado);
        $statusFinal = 'erro';
        $codigoFinal = $codigoGravado;
        cronAgendadosLog("{$script} terminou com erro (código " . ($codigoGravado ?? 'desconhecido') . "). Veja storage/logs/cron_{$nomeLog}.log");
        return 1;
    } catch (\Throwable $e) {
        CronJobService::marcarFim($id, 'erro', null);
        $statusFinal = 'erro';
        cronAgendadosLog("{$script}: falha inesperada: " . $e->getMessage());
        return 1;
    } finally {
        // Fecha o histórico com o status real, mesmo em falha. Se o histórico não existir, não faz nada.
        CronJobService::finalizarExecucao($execucaoId, $statusFinal, $codigoFinal);
        CronJobService::liberarTrava($id);
    }
}

$opcoes = getopt('', ['job:', 'motivo::']);

if (isset($opcoes['job'])) {
    $motivo = (string) ($opcoes['motivo'] ?? 'agendado');
    exit(cronAgendadosExecutarJob((int) $opcoes['job'], $motivo === 'manual' ? 'manual' : 'agendado'));
}

if (!CronJobService::disponivel()) {
    cronAgendadosLog('tabela cron_jobs indisponível no master. Rode a migration 2026_12_06_cron_jobs_master.sql.');
    exit(1);
}

CronJobService::descartarSolicitacoesDesligadas();

$agora = new \DateTimeImmutable('now', new \DateTimeZone(CronExpressao::FUSO));
$fila = CronJobService::paraDisparar($agora);

if ($fila === []) {
    exit(0);
}

$logDispatcher = dirname(__DIR__) . '/storage/logs/executar_agendados.log';
foreach ($fila as $job) {
    // O pedido manual é consumido aqui: um clique nunca vira mais de um disparo.
    if ($job['motivo'] === 'manual') {
        CronJobService::consumirSolicitacao((int) $job['id']);
    }
    // Processo separado e em segundo plano: o dispatcher volta logo e os jobs rodam em paralelo.
    $comando = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__)
        . ' --job=' . (int) $job['id']
        . ' --motivo=' . ($job['motivo'] === 'manual' ? 'manual' : 'agendado')
        . ' >> ' . escapeshellarg($logDispatcher) . ' 2>&1 &';
    exec($comando);
    cronAgendadosLog("disparado {$job['script']} ({$job['motivo']}).");
}
exit(0);
