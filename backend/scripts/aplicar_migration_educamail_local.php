<?php
/**
 * Aplica as migrations do EducaMail (master + escolas ativas) no ambiente LOCAL, pelo mesmo
 * MysqlProvisioningService do painel Master. Recusa rodar com APP_ENV=production.
 * Em homologação/produção use /master/migrations.
 *
 * Uso: docker exec php_app_educatudo php /var/www/html/scripts/aplicar_migration_educamail_local.php
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';

use App\Core\MasterSecretVault;
use App\Core\MysqlProvisioningService;

$env = [];
foreach (file(BASE_PATH . '/.env') as $linha) {
    $linha = trim($linha);
    if ($linha === '' || $linha[0] === '#' || !str_contains($linha, '=')) {
        continue;
    }
    [$k, $v] = explode('=', $linha, 2);
    $env[trim($k)] = trim($v, " \t\"'");
}
if (!in_array(strtolower($env['APP_ENV'] ?? ''), ['local', 'development', 'dev'], true)) {
    fwrite(STDERR, "Só roda com APP_ENV=local ou development. Em outros ambientes use /master/migrations.\n");
    exit(2);
}
foreach (['MASTER_ENCRYPTION_KEY', 'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $k) {
    if (!empty($env[$k]) && getenv($k) === false) {
        putenv($k . '=' . $env[$k]);
        $_ENV[$k] = $env[$k];
    }
}

$opcoes = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
$master = new PDO(
    sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $env['DB_HOST'] ?? 'mysql', $env['DB_PORT'] ?? '3306', $env['DB_NAME'] ?? 'educatudo_master'),
    $env['DB_USER'] ?? 'root',
    $env['DB_PASS'] ?? '',
    $opcoes
);

$saida = ['master' => MysqlProvisioningService::runMasterMigrationsSelected($master, ['2026_12_06_educamail_master.sql']), 'escolas' => []];
$escolas = $master->query('SELECT e.id, e.slug, b.host, b.porta, b.nome_banco, b.usuario, b.senha_criptografada
    FROM escolas e JOIN config_escolas_banco b ON b.escola_id = e.id WHERE e.ativo = 1 ORDER BY e.id')->fetchAll();
foreach ($escolas as $e) {
    try {
        $tenant = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $e['host'] ?: 'localhost', (int) ($e['porta'] ?: 3306), $e['nome_banco']),
            (string) $e['usuario'],
            MasterSecretVault::decryptDbPassword((string) $e['senha_criptografada']),
            $opcoes + [PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true]
        );
        MysqlProvisioningService::runTenantMigrationsSelected($master, $tenant, (int) $e['id'], ['2026_12_06_educamail.sql']);
        $pronta = (bool) $tenant->query("SHOW TABLES LIKE 'educamail_mensagens'")->fetchColumn();
        $saida['escolas'][] = ['escola_id' => (int) $e['id'], 'slug' => $e['slug'], 'status' => $pronta ? 'ok' : 'tabelas ausentes'];
    } catch (Throwable $ex) {
        $saida['escolas'][] = ['escola_id' => (int) $e['id'], 'slug' => $e['slug'], 'status' => 'erro', 'erro' => get_class($ex)];
    }
}
echo json_encode($saida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
exit(in_array(false, array_map(static fn($r) => $r['status'] === 'ok', $saida['escolas']), true) ? 1 : 0);
