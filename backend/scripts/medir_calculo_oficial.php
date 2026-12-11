<?php
/**
 * Medição do cálculo oficial do resultado do ano (ResultadoHomologacaoService::previewTurma) e do
 * aviso de risco (RiscoAcademicoService::daTurma), turma por turma, com a contagem de consultas.
 *
 * Para quê: o "Alunos em risco" do painel leva ~16 s em 2025 na Escola Educa (12 turmas). Antes de
 * mexer no cálculo, saber onde o tempo vai: quantas consultas, quais se repetem (N+1) e quanto é PHP.
 *
 * Só leitura: tudo roda dentro de uma transação desfeita no fim, sem cache (nem lê nem grava Redis
 * do risco). Faz o mesmo trabalho que abrir o painel no ano pedido.
 *
 * Uso (na VM worker, dentro do container PHP, pasta backend):
 *   php scripts/medir_calculo_oficial.php --escola=7 --ano=2025
 *   php scripts/medir_calculo_oficial.php --escola=7 --ano=2025 --turma=12 --top=30
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

date_default_timezone_set('America/Sao_Paulo');
require_once __DIR__ . '/../app/Core/cron_multi_tenant_helper.php';
// Liga o coletor de consultas só neste processo (depois do .env, para não ser sobrescrito).
$_ENV['APP_DEBUG'] = 'true';
$_ENV['PERF_PROFILER'] = '1';
\App\Performance\Profiler::resetCache();

use App\Core\Database;
use App\Modulos\Fechamento\Services\ResultadoHomologacaoService;
use App\Modulos\Fechamento\Services\RiscoAcademicoService;
use App\Modulos\Presenca\Services\FrequenciaOficialService;
use App\Performance\QueryCollector;

$op = getopt('', ['escola:', 'ano:', 'turma::', 'top::']);
$escolaId = (int) ($op['escola'] ?? 0);
$ano = (int) ($op['ano'] ?? 0);
$turmaFiltro = (int) ($op['turma'] ?? 0);
$top = max(5, (int) ($op['top'] ?? 20));
if ($escolaId <= 0 || $ano <= 0) {
    fwrite(STDERR, "Uso: php scripts/medir_calculo_oficial.php --escola=ID --ano=AAAA [--turma=ID] [--top=N]\n");
    exit(1);
}

$c = Database::getConfigFromEnv();
$master = new PDO(
    'mysql:host=' . ($c['host'] ?? 'localhost') . ';port=' . (int) ($c['port'] ?? 3306) . ';dbname=' . ($c['name'] ?? '') . ';charset=utf8mb4',
    (string) ($c['user'] ?? ''),
    (string) ($c['pass'] ?? ''),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
$master->exec("SET time_zone = '-03:00'");
$st = $master->prepare('SELECT id, nome, slug, dominio FROM escolas WHERE id = :id LIMIT 1');
$st->execute(['id' => $escolaId]);
$escola = $st->fetch();
if (!$escola) {
    fwrite(STDERR, "Escola {$escolaId} não encontrada.\n");
    exit(1);
}
define('TENANT_ID', (int) $escola['id']);
define('TENANT_NOME', (string) $escola['nome']);
define('TENANT_SLUG', (string) $escola['slug']);
define('TENANT_DOMAIN', (string) ($escola['dominio'] ?? ''));
$db = (new \App\Core\DatabaseManager($master))->getConnectionForTenant($escolaId);
Database::setCurrentInstance($db);
$pdo = $db->getPdo();
$pdo->beginTransaction();
if (!\App\Performance\Profiler::isEnabled()) {
    fwrite(STDERR, "Coletor de consultas desligado (pausado em Master > Performance?). Os tempos saem, a contagem não.\n");
}

$hom = new ResultadoHomologacaoService();
$turmas = [];
foreach ($hom->model()->turmasAtivas($ano) as $t) {
    if ($turmaFiltro === 0 || (int) $t['id'] === $turmaFiltro) {
        $turmas[(int) $t['id']] = (string) ($t['nome'] ?? '');
    }
}
printf("Escola %d (%s), ano %d, %d turmas\n\n", $escolaId, $escola['slug'], $ano, count($turmas));
printf("%-28s %6s | %9s %6s %8s | %9s %6s | %9s %6s\n", 'turma', 'alunos', 'preview', 'cons.', 'banco', 'frequênc.', 'cons.', 'risco tot', 'cons.');

$porFingerprint = [];
$somar = static function (array $consultas) use (&$porFingerprint): void {
    foreach ($consultas as $q) {
        $fp = (string) $q['fingerprint'];
        $porFingerprint[$fp] ??= ['n' => 0, 'ms' => 0.0, 'sql' => (string) $q['sql']];
        $porFingerprint[$fp]['n']++;
        $porFingerprint[$fp]['ms'] += (float) $q['duration_ms'];
    }
};
$medir = static function (callable $fn) use ($somar): array {
    QueryCollector::reset();
    $t = microtime(true);
    $r = $fn();
    $ms = (microtime(true) - $t) * 1000;
    $consultas = QueryCollector::all();
    $somar($consultas);

    return [$r, $ms, count($consultas), QueryCollector::totalDurationMs()];
};

$intervalo = $hom->intervaloAnual($ano);
$data = max((string) $intervalo['inicio'], min((string) $intervalo['fim'], date('Y-m-d')));
$total = ['preview' => 0.0, 'freq' => 0.0, 'risco' => 0.0, 'cons' => 0, 'banco' => 0.0];
foreach ($turmas as $turmaId => $nome) {
    [$preview, $msPrev, $nPrev, $dbPrev] = $medir(fn () => (new ResultadoHomologacaoService())->previewTurma($turmaId, $ano, 'ano', 0, false));
    [, $msFreq, $nFreq, $dbFreq] = $medir(fn () => (new FrequenciaOficialService())->oficialPorAlunoEComponente($turmaId, (string) $intervalo['inicio'], $data));
    [, $msRisco, $nRisco, $dbRisco] = $medir(fn () => (new RiscoAcademicoService(new ResultadoHomologacaoService()))->daTurma($turmaId, $ano));
    printf(
        "%-28s %6d | %7.0f ms %6d %6.0f ms | %7.0f ms %6d | %7.0f ms %6d\n",
        mb_substr($nome, 0, 28),
        count((array) ($preview['linhas'] ?? [])),
        $msPrev, $nPrev, $dbPrev, $msFreq, $nFreq, $msRisco, $nRisco
    );
    $total['preview'] += $msPrev;
    $total['freq'] += $msFreq;
    $total['risco'] += $msRisco;
    $total['cons'] += $nRisco;
    $total['banco'] += $dbRisco;
}
printf(
    "\nRisco do ano inteiro (o que o painel faz): %.1f s, %d consultas, %.1f s no banco, %.1f s fora do banco (PHP)\n",
    $total['risco'] / 1000,
    $total['cons'],
    $total['banco'] / 1000,
    ($total['risco'] - $total['banco']) / 1000
);

uasort($porFingerprint, static fn (array $a, array $b): int => $b['ms'] <=> $a['ms']);
printf("\nConsultas que mais somam tempo (todas as medições acima, %d tipos):\n", count($porFingerprint));
printf("%7s %9s %8s  %s\n", 'vezes', 'total', 'média', 'consulta');
foreach (array_slice($porFingerprint, 0, $top, true) as $q) {
    printf("%7d %7.0f ms %6.2f ms  %s\n", $q['n'], $q['ms'], $q['ms'] / max(1, $q['n']), mb_substr(preg_replace('/\s+/', ' ', $q['sql']) ?? '', 0, 160));
}

$pdo->rollBack();
echo "\nNada gravado (transação desfeita).\n";
