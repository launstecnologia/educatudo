<?php
/**
 * EducaTudo - Bootstrap multi-tenant
 * Quando MULTI_TENANT=true no .env: conecta ao banco master, resolve o tenant (escola)
 * e registra a conexão do tenant como a instância atual de Database.
 * Deve ser incluído em index.php antes de new App().
 */

if (!defined('ENV_FILE_PATH')) {
    return;
}

$envPath = ENV_FILE_PATH;
$paths = [$envPath, __DIR__ . '/../../.env', __DIR__ . '/../../../.env'];
$multiTenant = 'false';
$masterDomain = '';

$educatudoParseEnvValue = static function (string $raw): string {
    $v = trim($raw);
    // Remove comentário inline fora de aspas: valor # comentário
    if ($v !== '' && ($v[0] !== '"' && $v[0] !== "'")) {
        $hashPos = strpos($v, '#');
        if ($hashPos !== false) {
            $v = trim(substr($v, 0, $hashPos));
        }
    }
    if (strlen($v) >= 2 && (($v[0] === '"' && substr($v, -1) === '"') || ($v[0] === "'" && substr($v, -1) === "'"))) {
        $v = substr($v, 1, -1);
    }
    return trim($v);
};

foreach ($paths as $p) {
    $resolved = is_file($p) ? $p : (realpath($p) ?: $p);
    if (!is_file($resolved)) {
        continue;
    }
    $lines = @file($resolved, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) {
        continue;
    }
    foreach ($lines as $idx => $line) {
        $line = trim((string) $line);
        // BOM no início do arquivo
        if ($idx === 0) {
            $line = preg_replace('/^\xEF\xBB\xBF/', '', $line) ?? $line;
        }
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        if (preg_match('/^MULTI_TENANT\s*=\s*(.+)$/i', $line, $m)) {
            $multiTenant = $educatudoParseEnvValue($m[1]);
        }
        if (preg_match('/^MASTER_DOMAIN\s*=\s*(.+)$/i', $line, $m)) {
            $parsed = $educatudoParseEnvValue($m[1]);
            if ($parsed !== '') {
                $masterDomain = $parsed;
            }
        }
    }
    // Só para de varrer quando já temos multi-tenant ativo E o domínio master
    // (evita perder MASTER_DOMAIN que está só noutro .env candidato).
    if (strtolower($multiTenant) === 'true' && $masterDomain !== '') {
        break;
    }
}

// Fallback: processo / putenv (php-fpm, Docker secrets).
$fromProcMaster = getenv('MASTER_DOMAIN');
if (is_string($fromProcMaster) && trim($fromProcMaster) !== '') {
    $masterDomain = $educatudoParseEnvValue($fromProcMaster);
} elseif (isset($_ENV['MASTER_DOMAIN']) && is_string($_ENV['MASTER_DOMAIN']) && trim($_ENV['MASTER_DOMAIN']) !== '') {
    $masterDomain = $educatudoParseEnvValue((string) $_ENV['MASTER_DOMAIN']);
}
$fromProcMulti = getenv('MULTI_TENANT');
if (is_string($fromProcMulti) && trim($fromProcMulti) !== '') {
    $multiTenant = $educatudoParseEnvValue($fromProcMulti);
} elseif (isset($_ENV['MULTI_TENANT']) && is_string($_ENV['MULTI_TENANT']) && trim($_ENV['MULTI_TENANT']) !== '') {
    $multiTenant = $educatudoParseEnvValue((string) $_ENV['MULTI_TENANT']);
}

if (strtolower($multiTenant) !== 'true') {
    return;
}

define('MULTI_TENANT_ACTIVE', true);
if ($masterDomain !== '') {
    define('MASTER_DOMAIN', strtolower(trim($masterDomain)));
}

// Se a requisição for para o painel /master, usa conexão master (não resolve tenant)
$uri = $_SERVER['REQUEST_URI'] ?? '';
$path = parse_url($uri, PHP_URL_PATH);
$path = $path === false ? '' : $path;
$folder = defined('FOLDER') ? FOLDER : '';
$pathRelative = $folder !== '' && strpos($path, $folder) === 0 ? substr($path, strlen($folder)) : $path;
$pathRelative = trim($pathRelative, '/');
$isMasterPath = ($pathRelative === 'master' || strpos($pathRelative, 'master/') === 0);
$host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
if ($host !== '' && strpos($host, ':') !== false) {
    $host = explode(':', $host, 2)[0];
}
// Host canônico: só HTTP_HOST (já sem porta). Não usar X-Forwarded-Host.
$appEnvBootstrap = defined('ENVIRONMENT') ? (string) ENVIRONMENT : 'production';
$isProducaoBootstrap = ($appEnvBootstrap === 'production');
$masterDomainConfigurado = defined('MASTER_DOMAIN') && MASTER_DOMAIN !== '';
$masterDomainNormalizado = $masterDomainConfigurado ? strtolower(trim((string) MASTER_DOMAIN)) : '';
// Host reservado administrativo: MASTER_DOMAIN exato ou label "master.*" — nunca é escola.
$hostReservadoMaster = ($masterDomainNormalizado !== '' && $host === $masterDomainNormalizado)
    || ($host !== '' && strpos($host, 'master.') === 0);
$isMasterDomain = false;
if ($masterDomainConfigurado) {
    $isMasterDomain = ($host === $masterDomainNormalizado);
} elseif (!$isProducaoBootstrap) {
    // Dev/local sem MASTER_DOMAIN: convenção master.*
    $isMasterDomain = (strpos($host, 'master.') === 0);
}

// Redirecionar raiz do domínio master para /master (ex.: master.educatudo.com -> master.educatudo.com/master)
if (!$isMasterPath && $pathRelative === '') {
    if ($isMasterDomain) {
        $redirectUrl = ($folder !== '' ? $folder : '') . '/master';
        if (!headers_sent()) {
            header('Location: ' . $redirectUrl, true, 302);
            exit;
        }
    }
}

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/TenantResolver.php';
require_once __DIR__ . '/DatabaseManager.php';
require_once __DIR__ . '/RedisCache.php';

if (!function_exists('educatudo_definir_constantes_tenant')) {
    function educatudo_definir_constantes_tenant(array $tenant): void
    {
        if (!defined('TENANT_ID')) {
            define('TENANT_ID', (int) $tenant['id']);
        }
        if (!defined('TENANT_NOME')) {
            define('TENANT_NOME', trim((string) ($tenant['nome'] ?? '')));
        }
        if (!defined('TENANT_SLUG')) {
            define('TENANT_SLUG', (string) ($tenant['slug'] ?? ''));
        }
        if (!defined('TENANT_DOMAIN')) {
            define('TENANT_DOMAIN', (string) ($tenant['dominio'] ?? ''));
        }
    }
}

if (!function_exists('educatudo_responder_escola_inativa')) {
    function educatudo_responder_escola_inativa(array $tenant): void
    {
        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: text/html; charset=utf-8');
            header('X-Robots-Tag: noindex, nofollow', true);
        }

        $nome = trim((string) ($tenant['nome'] ?? ''));
        $titulo = $nome !== '' ? $nome : 'Escola indisponivel';
        $tituloHtml = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
        echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">';
        echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<title>Escola indisponivel - EducaTudo</title>';
        echo '<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f8fafc;color:#0f172a;font-family:Inter,Arial,sans-serif}.box{max-width:520px;padding:40px 28px;text-align:center}.badge{display:inline-flex;align-items:center;border-radius:999px;background:#fee2e2;color:#991b1b;padding:6px 12px;font-size:13px;font-weight:700}h1{margin:18px 0 10px;font-size:28px;line-height:1.2}p{margin:0;color:#475569;font-size:16px;line-height:1.6}</style>';
        echo '</head><body><main class="box">';
        echo '<span class="badge">Acesso indisponivel</span>';
        echo '<h1>' . $tituloHtml . '</h1>';
        echo '<p>Esta escola esta temporariamente indisponivel no EducaTudo. Entre em contato com a instituicao para mais informacoes.</p>';
        echo '</main></body></html>';
        exit;
    }
}

if (!function_exists('educatudo_responder_host_desconhecido')) {
    function educatudo_responder_host_desconhecido(string $host): void
    {
        $host = strtolower(trim($host));
        $host = preg_replace('/[\r\n\t]/', '', $host) ?? '';
        if ($host === '') {
            $host = 'desconhecido';
        }
        if (strlen($host) > 253) {
            $host = substr($host, 0, 253);
        }
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';
        $path = preg_replace('/[\r\n\t]/', '', $path) ?? '/';
        if (strlen($path) > 200) {
            $path = substr($path, 0, 200);
        }
        error_log('[bootstrap_multi_tenant] host sem escola: ' . $host . ' path=' . $path);

        if (!headers_sent()) {
            http_response_code(404);
            header('Content-Type: text/html; charset=utf-8');
            header('X-Robots-Tag: noindex, nofollow', true);
        }

        echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">';
        echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<title>Página não encontrada - EducaTudo</title>';
        echo '<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f8fafc;color:#0f172a;font-family:Inter,Arial,sans-serif}.box{max-width:520px;padding:40px 28px;text-align:center}h1{margin:0 0 10px;font-size:28px;line-height:1.2}p{margin:0;color:#475569;font-size:16px;line-height:1.6}</style>';
        echo '</head><body><main class="box">';
        echo '<h1>Página não encontrada</h1>';
        echo '<p>Não há uma escola do EducaTudo neste endereço.</p>';
        echo '</main></body></html>';
        exit;
    }
}

// Isolamento do painel Master por domínio.
// Produção: fail-closed — sem MASTER_DOMAIN ou host ≠ MASTER_DOMAIN → /master negado.
// Dev/local: se MASTER_DOMAIN estiver definido, também exige o host; senão permite /master
// em qualquer host (fluxo local legado).
if ($isMasterPath && !$isMasterDomain) {
    if ($isProducaoBootstrap || $masterDomainConfigurado) {
        educatudo_responder_host_desconhecido($host !== '' ? $host : 'desconhecido');
    }
}

// Rotas /master autorizadas e domínio MASTER abrem o banco MASTER.
// Selecionar a conexão master não concede privilégios — auth continua em master_user_id.
if ($isMasterPath || $isMasterDomain) {
    $masterPdo = Database::createMasterPdo();
    $GLOBALS['_educatudo_master_pdo'] = $masterPdo;
    Database::setCurrentInstance(Database::createFromPdo($masterPdo));
    return;
}

// Host administrativo reservado (master.*) nunca resolve como escola — evita Portal do Aluno
// em master.educatudo.com quando MASTER_DOMAIN ainda não casou ou há dominio legado no MASTER.
if ($hostReservadoMaster) {
    educatudo_responder_host_desconhecido($host !== '' ? $host : 'desconhecido');
}

// Fast-path: Redis HIT em tenant + config → abre só o TENANT, sem handshake no MASTER.
$fastPathAplicado = false;
try {
    $tenantCache = TenantResolver::cachedTenantFromRequest();
    // cachedTenantFromRequest já exige ativo=1 e identidade coerente com o Host.
    if (is_array($tenantCache) && isset($tenantCache['id'], $tenantCache['slug']) && (int) ($tenantCache['ativo'] ?? 0) === 1) {
        $escolaId = (int) $tenantCache['id'];
        $configCache = $escolaId > 0 ? DatabaseManager::cachedConfig($escolaId) : null;
        if (is_array($configCache) && DatabaseManager::configTenantValida($configCache)) {
            $manager = new DatabaseManager(null);
            $tenantDb = $manager->createConnectionFromConfig($configCache, $escolaId);
            Database::setCurrentInstance($tenantDb);
            $GLOBALS['_educatudo_db_manager'] = $manager;
            educatudo_definir_constantes_tenant($tenantCache);
            $fastPathAplicado = true;
        }
    }
} catch (Throwable $e) {
    Database::setCurrentInstance(null);
    unset($GLOBALS['_educatudo_db_manager']);
    $escolaId = isset($escolaId) ? (int) $escolaId : 0;
    if ($escolaId > 0) {
        RedisCache::delete('tenant_config_' . $escolaId);
        RedisCache::delete(TenantResolver::cacheKeyFromRequest());
    }
    error_log('[bootstrap_multi_tenant] fast-path falhou, fallback MASTER: ' . $e->getMessage());
}

if ($fastPathAplicado) {
    return;
}

// Fallback (cache miss / inválido / falha de conexão): MASTER → resolve/cacheia → TENANT
$masterPdo = Database::createMasterPdo();
$GLOBALS['_educatudo_master_pdo'] = $masterPdo;

$resolver = new TenantResolver($masterPdo);
$tenant = $resolver->resolveTenant();
if ($tenant === null) {
    $knownTenant = $resolver->resolveTenantIncludingInactive();
    if ($knownTenant !== null && (int) ($knownTenant['ativo'] ?? 0) !== 1) {
        educatudo_responder_escola_inativa($knownTenant);
    }

    $errorHost = $_SERVER['HTTP_HOST'] ?? 'N/A';
    if (defined('MASTER_DOMAIN') && MASTER_DOMAIN !== '' && strtolower(trim((string) MASTER_DOMAIN)) === strtolower(trim((string) $errorHost))) {
        Database::setCurrentInstance(Database::createFromPdo($masterPdo));
        return;
    }
    $errorHost = $errorHost !== '' ? $errorHost : 'N/A';
    if ($errorHost !== 'N/A' && strpos($errorHost, ':') !== false) {
        $errorHost = explode(':', $errorHost, 2)[0];
    }
    $errorHost = strtolower($errorHost);
    educatudo_responder_host_desconhecido($errorHost);
}

if (!isset($GLOBALS['_educatudo_db_manager'])) {
    $GLOBALS['_educatudo_db_manager'] = new DatabaseManager($masterPdo);
}
$manager = $GLOBALS['_educatudo_db_manager'];
$tenantDb = $manager->getConnectionForTenant((int) $tenant['id']);
Database::setCurrentInstance($tenantDb);
educatudo_definir_constantes_tenant($tenant);
