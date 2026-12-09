<?php
/**
 * Cron: vigia da infraestrutura. Lê o mesmo retrato do mapa /master/infraestrutura, detecta o que
 * saiu do normal e avisa pelo Telegram (com análise curta da IA quando há problema novo).
 *
 * Frequência: a cada minuto (cadastre em /master/crons com "* * * * *").
 *
 * Os coletores do mapa só funcionam dentro do container do PHP (nomes nginx_educatudo, redis…).
 * Rodando no host (como faz o executar_agendados.php), o script se reexecuta no container
 * via "docker exec". Se o container não responder em 2 rodadas seguidas (fora de deploy), o host avisa no Telegram.
 *
 * Uso manual:
 *   php cron/vigia_infraestrutura.php            uma rodada normal
 *   php cron/vigia_infraestrutura.php --teste    manda uma mensagem de teste no Telegram
 *   php cron/vigia_infraestrutura.php --chats    lista os chats que falaram com o bot (para achar o CHAT_ID)
 *
 * .env: INFRA_TELEGRAM_BOT_TOKEN, INFRA_TELEGRAM_CHAT_ID, INFRA_VIGIA_RESUMO_HORA (padrão 8; "off" desliga),
 *       INFRA_VIGIA_CONTAINER (padrão php_app_educatudo), INFRA_VIGIA_IA, INFRA_VIGIA_MODELO, INFRA_VIGIA_LINK.
 */

use App\Painel\Master\Services\Infraestrutura\AnaliseIaInfraestrutura;
use App\Painel\Master\Services\Infraestrutura\MapaInfraestruturaService;
use App\Painel\Master\Services\Infraestrutura\SuporteInfraestrutura;
use App\Painel\Master\Services\Infraestrutura\TelegramInfraestrutura;
use App\Painel\Master\Services\Infraestrutura\VigiaConsultasLentas;
use App\Painel\Master\Services\Infraestrutura\VigiaContainer;
use App\Painel\Master\Services\Infraestrutura\VigiaInfraestrutura;
use App\Painel\Master\Services\Infraestrutura\VigiaLogs;

$basePath = dirname(__DIR__);
date_default_timezone_set('America/Sao_Paulo');

require_once $basePath . '/vendor/autoload.php';
$config = require $basePath . '/config/app.php';
if (!is_array($config)) {
    $config = $GLOBALS['config'] ?? [];
}

$args = array_slice($argv ?? [], 1);
$estadoArquivo = $basePath . '/storage/cache/infra_vigia.json';

function logVigia(string $msg): void
{
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
}

// ---------------------------------------------------------------- host → container
$container = SuporteInfraestrutura::env('INFRA_VIGIA_CONTAINER', 'php_app_educatudo');
if (!is_file('/.dockerenv') && $container !== 'off') {
    $cmd = 'docker exec ' . escapeshellarg($container) . ' php /var/www/html/cron/vigia_infraestrutura.php';
    foreach ($args as $a) {
        $cmd .= ' ' . escapeshellarg($a);
    }
    passthru($cmd . ' 2>&1', $codigo);
    if ($args) {
        exit($codigo);
    }

    // Falha do exec: só avisa se repetir (um deploy recria o container e derruba uma rodada).
    $hostArquivo = $basePath . '/storage/cache/infra_vigia_host.json';
    $hostEstado = is_file($hostArquivo) ? (json_decode((string) file_get_contents($hostArquivo), true) ?: []) : [];
    $iniciadoHa = null;
    if ($codigo !== 0) {
        $inspect = (string) @shell_exec('docker inspect -f ' . escapeshellarg('{{.State.Running}} {{.State.StartedAt}}') . ' ' . escapeshellarg($container) . ' 2>/dev/null');
        $iniciadoHa = VigiaContainer::iniciadoHa($inspect, time());
    }
    $d = VigiaContainer::decidir($hostEstado, $codigo === 0, (int) $codigo, $iniciadoHa, $container, time());
    if ($d['mensagem'] !== null) {
        $r = TelegramInfraestrutura::enviar($d['mensagem']);
        $d['log'] .= '; aviso ' . ($r['ok'] ? 'enviado' : 'falhou: ' . implode(' | ', $r['erros']));
    }
    if ($d['estado'] !== $hostEstado) {
        @file_put_contents($hostArquivo, json_encode($d['estado']));
    }
    if ($d['log'] !== null) {
        logVigia($d['log']);
    }
    exit($codigo);
}

// ---------------------------------------------------------------- comandos manuais
if (in_array('--chats', $args, true)) {
    $chats = TelegramInfraestrutura::chatsRecentes();
    if (!$chats) {
        logVigia('Nenhum chat encontrado. Mande uma mensagem para o bot (ou adicione-o ao grupo) e rode de novo.');
    }
    foreach ($chats as $c) {
        logVigia('chat_id=' . $c['id'] . ' · ' . $c['tipo'] . ' · ' . $c['nome']);
    }
    exit(0);
}
if (in_array('--teste', $args, true)) {
    $r = TelegramInfraestrutura::enviar("✅ EducaTudo · infraestrutura\n\nTeste do vigia: o Telegram está ligado. Daqui em diante os avisos chegam aqui.");
    logVigia($r['ok'] ? 'teste enviado' : 'teste falhou: ' . implode(' | ', $r['erros']));
    exit($r['ok'] ? 0 : 1);
}

// ---------------------------------------------------------------- rodada normal
$trava = fopen($estadoArquivo . '.lock', 'c');
if ($trava === false || !flock($trava, LOCK_EX | LOCK_NB)) {
    logVigia('outra rodada do vigia ainda está em andamento');
    exit(0);
}

$estado = is_file($estadoArquivo) ? (json_decode((string) file_get_contents($estadoArquivo), true) ?: []) : [];
$snap = MapaInfraestruturaService::padrao($config)->snapshot();

$horaResumo = SuporteInfraestrutura::env('INFRA_VIGIA_RESUMO_HORA', '8');
$res = VigiaInfraestrutura::avaliar($snap, $estado, time(), [
    'resumo_hora' => strtolower($horaResumo) === 'off' ? null : max(0, min(23, (int) $horaResumo)),
]);
$estado = $res['estado'];
$eventos = $res['eventos'];
$agora = time();

// Nome das escolas (para dizer "COLAG" em vez de "educa_002_colag"). Só leitura no master.
$master = null;
$escolas = [];
try {
    $master = \App\Core\Database::createMasterPdo();
    $escolas = VigiaConsultasLentas::escolas($master);
} catch (\Throwable $e) {
    logVigia('master indisponível para nomes de escola: ' . mb_substr($e->getMessage(), 0, 120));
}

// Logs anormais (app.log e php-error.log): só o trecho novo desde a última rodada.
try {
    $lidos = VigiaLogs::lerNovos([
        'app' => $basePath . '/storage/logs/app.log',
        'php' => $basePath . '/storage/logs/php-error.log',
    ], $estado['logs']['pos'] ?? []);
    $r = VigiaLogs::avaliar($lidos['entradas'], $estado['logs'] ?? [], $agora, $escolas, $lidos['inicio']);
    $r2 = VigiaLogs::avaliar5xx($snap['cards']['erros_5xx_10min'] ?? [], $r['estado'], $agora);
    $estado['logs'] = $r2['estado'];
    $estado['logs']['pos'] = $lidos['posicoes'];
    $eventos = array_merge($eventos, $r2['eventos'], $r['eventos']);
    if ($lidos['inicio']) {
        logVigia('logs: primeira leitura, aprendi ' . count($estado['logs']['sig'] ?? []) . ' tipos de erro (sem avisar)');
    }
} catch (\Throwable $e) {
    logVigia('logs: falhou: ' . mb_substr($e->getMessage(), 0, 160));
}

// Consultas lentas por escola, de 10 em 10 min. Lê o MySQL do master (hoje todas as escolas estão nele).
if ($master && $agora - (int) ($estado['lentas']['lido_em'] ?? 0) >= VigiaConsultasLentas::INTERVALO_SEGUNDOS - 30) {
    try {
        $r = VigiaConsultasLentas::avaliar(VigiaConsultasLentas::ler($master), $estado['lentas'] ?? [], $agora, $escolas);
        $estado['lentas'] = $r['estado'];
        $eventos = array_merge($eventos, $r['eventos']);
    } catch (\Throwable $e) {
        logVigia('consultas lentas: falhou: ' . mb_substr($e->getMessage(), 0, 160));
    }
}

// Resumo diário ganha a linha dos erros de ontem.
foreach ($eventos as $i => $e) {
    if ($e['tipo'] === 'resumo' && ($linha = VigiaLogs::resumo($estado['logs'] ?? [], $agora, $escolas))) {
        $eventos[$i]['texto'] = trim($e['texto'] . "\n" . $linha);
    }
}

if ($eventos) {
    $analise = VigiaInfraestrutura::pedeAnalise($eventos) ? AnaliseIaInfraestrutura::analisar($eventos, $snap) : null;
    $link = SuporteInfraestrutura::env('INFRA_VIGIA_LINK', (defined('URL') ? rtrim(URL, '/') : 'https://master.educatudo.com') . '/master/infraestrutura');
    $texto = VigiaInfraestrutura::mensagem($eventos, $analise, $link);
    $envio = TelegramInfraestrutura::enviar($texto);

    foreach ($eventos as $e) {
        $estado['avisos'][] = [
            't' => time(), 'tipo' => $e['tipo'], 'id' => $e['id'], 'titulo' => $e['titulo'], 'status' => $e['status'],
            'texto' => mb_substr((string) ($e['texto'] ?? ''), 0, 200), 'enviado' => $envio['ok'],
        ];
    }
    $estado['avisos'] = array_slice($estado['avisos'] ?? [], -VigiaInfraestrutura::MAX_AVISOS_GUARDADOS);
    if ($analise) {
        $estado['ultima_analise'] = ['t' => time(), 'texto' => $analise];
    }
    logVigia(count($eventos) . ' evento(s): ' . implode(', ', array_map(static fn ($e) => $e['tipo'] . ':' . $e['id'], $eventos))
        . ' · telegram ' . ($envio['ok'] ? 'ok' : 'falhou: ' . implode(' | ', $envio['erros'])));
} else {
    logVigia('tudo como antes (' . count($snap['nos'] ?? []) . ' componentes lidos)');
}

$estado['rodou_em'] = time();
file_put_contents($estadoArquivo . '.tmp', json_encode($estado, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
rename($estadoArquivo . '.tmp', $estadoArquivo);
flock($trava, LOCK_UN);
exit(0);
