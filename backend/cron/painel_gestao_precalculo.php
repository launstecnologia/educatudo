<?php
/**
 * Cron: pré-cálculo do painel de gestão (/admin/dashboard) para o último ano letivo encerrado.
 *
 * Por quê: no ano encerrado, os blocos do ano (risco, conselho, atenção, indicadores...) refazem o
 * cálculo oficial turma por turma. Na Escola Educa (2025) a primeira abertura levava ~20 s. O painel
 * guarda esses blocos por 6 h (DashboardGestaoService::CACHE_TTL_ANO_ENCERRADO); este cron calcula
 * antes de alguém abrir, para a primeira abertura do dia também ser rápida.
 *
 * Agenda sugerida (Master > Crons), logo após a virada do dia e a cada 6 h:
 *   5 0,6,12,18 * * *
 * Roda na VM worker. Fica DESLIGADO até ser cadastrado no Master.
 *
 * Modos:
 *   php painel_gestao_precalculo.php              uma escola por vez, cada uma em processo próprio
 *   php painel_gestao_precalculo.php --escola=7   só a escola 7 (usado pelo modo acima)
 *
 * Processo por escola porque as chaves de cache usam TENANT_ID/TENANT_SLUG, que são constantes.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

date_default_timezone_set('America/Sao_Paulo');
require_once __DIR__ . '/../app/Core/cron_multi_tenant_helper.php';

function painelPrecalculoLog(string $mensagem): void
{
    echo date('Y-m-d H:i:s') . ' ' . $mensagem . PHP_EOL;
}

function painelPrecalculoMasterPdo(): PDO
{
    $c = \App\Core\Database::getConfigFromEnv();
    $pdo = new PDO(
        'mysql:host=' . ($c['host'] ?? 'localhost') . ';port=' . (int) ($c['port'] ?? 3306) . ';dbname=' . ($c['name'] ?? '') . ';charset=utf8mb4',
        (string) ($c['user'] ?? ''),
        (string) ($c['pass'] ?? ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $pdo->exec("SET time_zone = '-03:00'");

    return $pdo;
}

/** Uma escola: define as constantes da escola, conecta no banco dela e calcula o último ano encerrado. */
function painelPrecalculoEscola(int $escolaId): int
{
    $master = painelPrecalculoMasterPdo();
    $st = $master->prepare('SELECT id, nome, slug, dominio FROM escolas WHERE id = :id AND ativo = 1 LIMIT 1');
    $st->execute(['id' => $escolaId]);
    $escola = $st->fetch();
    if (!$escola) {
        painelPrecalculoLog("escola {$escolaId}: inativa ou inexistente.");
        return 0;
    }
    define('TENANT_ID', (int) $escola['id']);
    define('TENANT_NOME', (string) $escola['nome']);
    define('TENANT_SLUG', (string) $escola['slug']);
    define('TENANT_DOMAIN', (string) ($escola['dominio'] ?? ''));

    $db = (new \App\Core\DatabaseManager($master))->getConnectionForTenant($escolaId);
    \App\Core\Database::setCurrentInstance($db);

    $servico = new \App\Modulos\DashboardGestao\Services\DashboardGestaoService($db);
    $anos = $servico->anosEncerrados(date('Y-m-d'), 1);
    if ($anos === []) {
        painelPrecalculoLog("escola {$escolaId} ({$escola['slug']}): sem ano letivo encerrado.");
        return 0;
    }
    foreach ($anos as $ano) {
        $tipo = (string) (\App\Core\PeriodoLetivo::doAno($ano['ano'])['tipo'] ?? \App\Core\PeriodoLetivo::tipoPadrao());
        $inicio = microtime(true);
        $blocos = $servico->precalcularAno($ano['id'], \App\Core\PeriodoLetivo::quantidade($tipo));
        $falhas = array_keys(array_filter($blocos, static fn (string $r): bool => $r === 'falhou'));
        painelPrecalculoLog(sprintf(
            'escola %d (%s): ano %d, %d blocos em %.1f s%s',
            $escolaId,
            $escola['slug'],
            $ano['ano'],
            count($blocos),
            microtime(true) - $inicio,
            $falhas === [] ? '' : ', falharam: ' . implode(', ', $falhas)
        ));
    }

    return 0;
}

$opcoes = getopt('', ['escola:']);
if (isset($opcoes['escola'])) {
    exit(painelPrecalculoEscola((int) $opcoes['escola']));
}

$ids = [];
try {
    $ids = (new \App\Core\TenantResolver(painelPrecalculoMasterPdo()))->listarEscolasAtivas();
} catch (\Throwable $e) {
    painelPrecalculoLog('erro ao listar escolas: ' . $e->getMessage());
    exit(1);
}
$erros = 0;
foreach ($ids as $id) {
    $saida = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --escola=' . (int) $id . ' 2>&1', $saida, $codigo);
    foreach ($saida as $linha) {
        echo $linha . PHP_EOL;
    }
    if ($codigo !== 0) {
        $erros++;
        painelPrecalculoLog("escola {$id}: terminou com código {$codigo}.");
    }
}
painelPrecalculoLog(count($ids) . ' escolas, ' . $erros . ' com erro.');
exit($erros > 0 ? 1 : 0);
