<?php
/**
 * EducaTudo — Bootstrap da aplicação (não acessível via web).
 * Carregado por public/index.php após definir BASE_PATH.
 */

if (!defined('BASE_PATH')) {
    throw new RuntimeException('BASE_PATH não definido. Use public/index.php como entrada.');
}

// Suprimir notices antes de qualquer output (polyfill-mbstring emite iconv notices em UTF-8 incompleto)
error_reporting(E_ERROR | E_WARNING | E_PARSE);
ini_set('display_errors', 0);

if (!defined('ENV_FILE_PATH')) {
    define('ENV_FILE_PATH', BASE_PATH . '/.env');
}

// Evitar Fatal "Allowed memory size exhausted" (métricas, logs, queries pesadas)
if (ini_get('memory_limit') !== '-1') {
    $current = (int) ini_get('memory_limit');
    if ($current > 0 && $current < 1024) {
        @ini_set('memory_limit', '1024M');
    }
}

/**
 * Converte shorthand do PHP (ex.: 12M, 1G) para bytes.
 */
if (!function_exists('phpIniToBytes')) {
    function phpIniToBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        $last = strtolower(substr($value, -1));
        $num = (float) $value;
        return match ($last) {
            'g' => (int) ($num * 1024 * 1024 * 1024),
            'm' => (int) ($num * 1024 * 1024),
            'k' => (int) ($num * 1024),
            default => (int) $num,
        };
    }
}

// Falha amigável para payload acima de post_max_size (evita cascata de warnings de sessão/headers).
$isPost = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
$contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
$postMaxBytes = phpIniToBytes((string) ini_get('post_max_size'));
if ($isPost && $postMaxBytes > 0 && $contentLength > $postMaxBytes) {
    if (!headers_sent()) {
        http_response_code(413);
        header('Content-Type: text/html; charset=UTF-8');
    }
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>Arquivo muito grande</title></head><body style="font-family:Arial,sans-serif;padding:24px">';
    echo '<h1 style="margin-top:0">Arquivo muito grande para o servidor</h1>';
    echo '<p>O envio excedeu o limite permitido no PHP (<strong>post_max_size</strong>).</p>';
    echo '<p>Reduza o arquivo ou aumente os limites <code>upload_max_filesize</code> e <code>post_max_size</code> no servidor.</p>';
    echo '</body></html>';
    exit;
}

// Carregar autoload do Composer
if (!file_exists(BASE_PATH . '/vendor/autoload.php')) {
    die('ERRO CRÍTICO: Diretório vendor não encontrado! Execute "composer install" no servidor.');
}

$autoloadComposer = require_once BASE_PATH . '/vendor/autoload.php';
// A pasta do módulo é minúscula. No Linux o prefixo genérico App\ procura Bancario e a classe não abre.
if ($autoloadComposer instanceof \Composer\Autoload\ClassLoader) {
    $pastaBancario = BASE_PATH . '/app/Modulos/bancario';
    if (is_dir($pastaBancario)) {
        $autoloadComposer->addPsr4('App\\Modulos\\Bancario\\', $pastaBancario . DIRECTORY_SEPARATOR);
    }
}

// Helper de sanitização de rich text (rich_text_render / rich_text) disponível em todas as views.
require_once BASE_PATH . '/app/Helpers/RichTextHelper.php';

// ─── Helpers de ambiente (antes de session_start / URL) ───
if (!function_exists('educatudoDetectHttps')) {
    /**
     * Detecta HTTPS real, inclusive atrás de proxy/CDN (X-Forwarded-Proto, Cloudflare).
     */
    function educatudoDetectHttps(): bool
    {
        $httpsOn = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $forwardedProto = '';
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
            $forwardedProto = strtolower(trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_PROTO'])[0]));
        }
        $forwardedSsl = !empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_SSL']) === 'on';
        $serverPort443 = !empty($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443;
        $cfVisitorHttps = false;
        if (!empty($_SERVER['HTTP_CF_VISITOR'])) {
            $cf = json_decode((string) $_SERVER['HTTP_CF_VISITOR'], true);
            $cfVisitorHttps = is_array($cf) && (($cf['scheme'] ?? '') === 'https');
        }
        return $httpsOn || $forwardedProto === 'https' || $forwardedSsl || $serverPort443 || $cfVisitorHttps;
    }
}

// Ler chaves do .env usadas antes do config/app.php (SESSION_*, APP_ENV)
$bootstrapEnv = [
    'SESSION_DOMAIN' => '',
    'SESSION_SECURE' => null,
    'APP_ENV' => null,
];
if (file_exists(BASE_PATH . '/.env')) {
    $envLines = @file(BASE_PATH . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($envLines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }
        [$envName, $envValue] = explode('=', $line, 2);
        $envName = trim($envName);
        $envValue = trim($envValue, " \t\"'");
        if (array_key_exists($envName, $bootstrapEnv)) {
            $bootstrapEnv[$envName] = $envValue;
        }
    }
}

// ─── Sessão compartilhada via Redis (mesmo Redis já usado no cache de tenant) ───
// Sem isto, a sessão fica em arquivo no disco local do processo/container que atendeu a
// requisição. Em produção com mais de uma instância (ou durante um deploy/restart do
// container), a próxima requisição do usuário pode cair noutro processo sem esse arquivo
// e ele é deslogado no meio de uma tarefa — visto em produção com alunos derrubados de
// provas em andamento. Ver .claude/docs/architecture.md ("Redis obrigatório em produção
// multi-instância... sessão quebra atrás de load balancer").
// Timeout de conexão bem curto e fallback silencioso pro handler padrão (arquivo) — nunca
// bloqueia login/sessão se o Redis estiver indisponível no momento do boot da sessão.
if (session_status() === PHP_SESSION_NONE && extension_loaded('redis')) {
    $sessionEnvLines = $envLines ?? [];
    $readSessionEnv = static function (string $name, string $default) use ($sessionEnvLines): string {
        $fromEnv = getenv($name);
        if ($fromEnv !== false && $fromEnv !== '') {
            return trim((string) $fromEnv);
        }
        foreach ($sessionEnvLines as $line) {
            if (stripos($line, $name . '=') === 0) {
                return trim(substr($line, strlen($name) + 1), " \t\"'");
            }
        }
        return $default;
    };
    $redisHostSess = $readSessionEnv('REDIS_HOST', '127.0.0.1');
    $redisPortRaw = $readSessionEnv('REDIS_PORT', '6379');
    $redisPortSess = ctype_digit($redisPortRaw) ? (int) $redisPortRaw : 6379;
    $redisPassSess = $readSessionEnv('REDIS_PASSWORD', '');

    try {
        $sessionRedisProbe = new Redis();
        // connect()/auth() podem devolver false silenciosamente (ex.: senha errada em auth())
        // em vez de lançar exceção — checar o retorno explicitamente é obrigatório aqui,
        // senão a sessão pode ser trocada pro handler Redis mesmo sem uma conexão válida,
        // derrubando login de toda a plataforma. Mesmo padrão de app/Core/RedisCache.php.
        $conectou = @$sessionRedisProbe->connect($redisHostSess, $redisPortSess, 0.3);
        if ($conectou !== true) {
            throw new \RuntimeException('Redis session probe: connect falhou');
        }
        if ($redisPassSess !== '' && @$sessionRedisProbe->auth($redisPassSess) !== true) {
            throw new \RuntimeException('Redis session probe: auth falhou');
        }
        $pong = @$sessionRedisProbe->ping();
        if ($pong !== true && $pong !== '+PONG' && $pong !== 'PONG') {
            throw new \RuntimeException('Redis session probe: ping falhou');
        }
        $sessionRedisProbe->close();

        $sessionSavePath = 'tcp://' . $redisHostSess . ':' . $redisPortSess . '?timeout=1.0&read_timeout=1.0';
        if ($redisPassSess !== '') {
            $sessionSavePath .= '&auth=' . rawurlencode($redisPassSess);
        }
        ini_set('session.save_handler', 'redis');
        ini_set('session.save_path', $sessionSavePath);
    } catch (\Throwable $e) {
        // Redis indisponível/credencial inválida no boot da sessão: mantém o handler padrão
        // (arquivo). Não interrompe a requisição — login/sessão continuam funcionando
        // localmente, só sem o compartilhamento entre instâncias.
    }
    unset($sessionRedisProbe, $sessionEnvLines, $readSessionEnv, $redisHostSess, $redisPortRaw, $redisPortSess, $redisPassSess);
}

// ─── Configuração segura de sessão (antes de session_start) ───
if (session_status() === PHP_SESSION_NONE) {
    $pedidoHttps = educatudoDetectHttps();
    if (!headers_sent()) {
        $sessionDomain = (string) ($bootstrapEnv['SESSION_DOMAIN'] ?? '');
        // Chrome/Chromium rejeitam cookies com Domain=localhost ou Domain=.localhost
        // (host reservado). Em local isso quebra a sessão → CSRF falha no login Master.
        // Usar cookie host-only (domain vazio) quando o domínio configurado for localhost.
        $sessionDomainNorm = strtolower(ltrim($sessionDomain, '.'));
        if ($sessionDomainNorm === 'localhost') {
            $sessionDomain = '';
        }
        // HTTPS real (inclusive atrás de proxy) sempre marca o cookie Secure.
        // SESSION_SECURE=false no .env não desliga isso; só deixa o cookie inseguro no HTTP local.
        $secureExplicito = $bootstrapEnv['SESSION_SECURE'] !== null
            && $bootstrapEnv['SESSION_SECURE'] !== ''
            && (strtolower((string) $bootstrapEnv['SESSION_SECURE']) === 'true' || $bootstrapEnv['SESSION_SECURE'] === '1');
        $isSecure = $pedidoHttps || $secureExplicito;
        session_name('EDUCATUDO_SESSION');
        if (PHP_VERSION_ID >= 70300) {
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => $sessionDomain,
                'secure' => $isSecure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        } else {
            session_set_cookie_params(0, '/; samesite=Lax', $sessionDomain, $isSecure, true);
        }
    }
    @session_start();
    // Master autenticado: TTL de 1 dia neste registro. Cookie continua de sessão
    // (lifetime 0) para não alongar o EDUCATUDO_SESSION da escola.
    if (!empty($_SESSION['master_user_id']) && \App\Core\SessaoMaster::renovar($_SESSION, time())) {
        \App\Core\SessaoMaster::prolongarArmazenamento();
    }
    // HSTS, X-Frame-Options, nosniff e Referrer-Policy ficam na borda (proxy / Nginx).
    // CSP: App\Core\CspPolitica — enforcement (baseline) + Report-Only (candidata SEC-02).
    if (!headers_sent()) {
        \App\Core\CspPolitica::emitirCabecalhos();
    }
    // Token CSRF é criado apenas em BaseController::generateCsrf() (nunca aqui, para não sobrescrever).
}

// Contabilizar erros fatais (E_ERROR/E_PARSE etc.) nas métricas.
// Importante: fatal errors podem acontecer antes do handler de exceções rodar.
register_shutdown_function(function () {
    $err = error_get_last();
    if (!$err) {
        return;
    }

    $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
    if (!in_array($err['type'], $fatalTypes, true)) {
        return;
    }

    try {
        // Autoload via Composer (não usar class_exists(..., false), senão não conta)
        \App\Services\MetricsService::recordHttp500Error();
    } catch (\Throwable $t) {
        // Nunca bloquear a finalização por falha ao registrar métrica
    }
});

// Flush métricas de DB acumuladas no request (uma única escrita ao fim)
register_shutdown_function(function () {
    if (class_exists('Database', false)) {
        Database::flushMetricsToService();
        if (!class_exists('PerfLogger', false)) {
            require_once BASE_PATH . '/app/Core/PerfLogger.php';
        }
        if (PerfLogger::isEnabled()) {
            PerfLogger::flushSlowQueries();
            PerfLogger::flushRequestSummary(Database::getMetricsBuffer());
        }
    }
});

// Performance Profiler (app/Performance/*) — diagnóstico de queries/páginas
// lentas, N+1, EXPLAIN automático e índices sugeridos. Só roda quando
// APP_DEBUG=true (ver App\Performance\Profiler::isEnabled()); em produção com
// APP_DEBUG=false (padrão) isso não gera nenhum overhead além de 1 bool check.
if (class_exists(\App\Performance\Profiler::class) && \App\Performance\Profiler::isEnabled()) {
    \App\Performance\RequestProfiler::start();
    register_shutdown_function(function () {
        try {
            \App\Performance\RequestProfiler::finish();
        } catch (\Throwable $e) {
            error_log('RequestProfiler::finish() falhou: ' . $e->getMessage());
        }
    });
}

// Configuração da pasta base dinâmica (detecta automaticamente)
$scriptPath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
$folder = ($scriptPath === '/' || $scriptPath === '') ? '' : $scriptPath;
define('FOLDER', $folder);

// Detectar URL base automaticamente (mesma lógica de educatudoDetectHttps — proxy-aware)
$protocol = educatudoDetectHttps() ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
define('URL', $protocol . '://' . $host . FOLDER);

// Ambiente: lê APP_ENV do .env; default fail-safe = production (não vaza erros se esquecer de setar)
$appEnvRaw = strtolower(trim((string) ($bootstrapEnv['APP_ENV'] ?? '')));
if ($appEnvRaw === '') {
    $appEnvRaw = 'production';
}
// Aceita aliases comuns
if (in_array($appEnvRaw, ['prod', 'production'], true)) {
    $appEnvRaw = 'production';
} elseif (in_array($appEnvRaw, ['dev', 'development', 'local'], true)) {
    $appEnvRaw = 'development';
} else {
    $appEnvRaw = 'production';
}
define('ENVIRONMENT', $appEnvRaw);
define('DEBUG', ENVIRONMENT === 'development');

// Configuração de fuso horário (Brasil - Horário de Brasília)
date_default_timezone_set('America/Sao_Paulo');

// Configuração de segurança
if (ENVIRONMENT === 'production') {
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
    ini_set('error_log', BASE_PATH . '/storage/logs/app.log');
} else {
    ini_set('display_errors', 1);
    error_reporting(E_ALL);
}

// Carregar configurações de monitoramento
$monitoringConfig = [];
try {
    $monitoringConfigFile = BASE_PATH . '/config/monitoring.php';
    if (file_exists($monitoringConfigFile)) {
        $monitoringConfig = require $monitoringConfigFile;
    }
} catch (Exception $e) {
    error_log("Erro ao carregar configuração de monitoramento: " . $e->getMessage());
}

// Autoloader simples com suporte ao DatabaseWrapper
spl_autoload_register(function ($class) use ($monitoringConfig) {
    // Interceptar classe Database e redirecionar para DatabaseWrapper se configurado
    if ($class === 'Database' && !empty($monitoringConfig['use_database_wrapper'])) {
        $wrapperPath = BASE_PATH . '/app/Services/DatabaseWrapper.php';
        if (file_exists($wrapperPath)) {
            require_once $wrapperPath;
            // Criar alias para compatibilidade
            class_alias('DatabaseWrapper', 'Database');
            return;
        }
    }

    // Remove namespace se existir
    $class = str_replace('\\', '/', $class);

    // Tenta diferentes caminhos
    $paths = [
        BASE_PATH . '/app/' . $class . '.php',
        BASE_PATH . '/app/Core/' . $class . '.php',
        BASE_PATH . '/app/Controllers/' . $class . '.php',
        BASE_PATH . '/app/Models/' . $class . '.php',
        BASE_PATH . '/app/Models/Simulados/' . $class . '.php',
        BASE_PATH . '/app/Middleware/' . $class . '.php'
    ];

    // PSR-4 App\* → app\* (ex.: App\Performance\RequestProfiler → app/Performance/RequestProfiler.php)
    if (strncmp($class, 'App/', 4) === 0) {
        array_unshift($paths, BASE_PATH . '/app/' . substr($class, 4) . '.php');
    }

    foreach ($paths as $path) {
        if (file_exists($path)) {
            require_once $path;
            return;
        }
    }
});

if (!function_exists('inferSchoolForErrorLog')) {
    function inferSchoolForErrorLog(): string
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $sessionCandidates = [
                $_SESSION['tenant_slug'] ?? null,
                $_SESSION['school_slug'] ?? null,
                $_SESSION['school_code'] ?? null,
                $_SESSION['escola_slug'] ?? null,
                $_SESSION['escola_codigo'] ?? null,
            ];
            foreach ($sessionCandidates as $candidate) {
                $candidate = trim((string) $candidate);
                if ($candidate !== '') {
                    return $candidate;
                }
            }
        }

        $envCandidates = [
            getenv('TENANT_SLUG') ?: '',
            getenv('SCHOOL_CODE') ?: '',
            getenv('APP_SCHOOL_SLUG') ?: '',
        ];
        foreach ($envCandidates as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate !== '' && strtolower($candidate) !== 'default') {
                return $candidate;
            }
        }

        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $host = strtolower(trim(preg_replace('/:\d+$/', '', $host)));
        if ($host === '') {
            return 'desconhecida';
        }
        $parts = array_values(array_filter(explode('.', $host)));
        if (count($parts) >= 3) {
            return $parts[0];
        }
        return $host;
    }
}

if (!function_exists('inferUserTypeForErrorLog')) {
    function inferUserTypeForErrorLog(): string
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $type = trim((string) ($_SESSION['user_type'] ?? ''));
            if ($type !== '') {
                return $type;
            }
            if (isset($_SESSION['user']) && is_array($_SESSION['user'])) {
                $type = trim((string) ($_SESSION['user']['tipo'] ?? ''));
                if ($type !== '') {
                    return $type;
                }
            }
        }
        return 'guest';
    }
}

if (!function_exists('buildStructuredErrorLog')) {
    function buildStructuredErrorLog(string $errorText): string
    {
        $baseUrl = defined('URL') ? URL : '';
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $fullUrl = $baseUrl !== '' ? rtrim($baseUrl, '/') . $uri : $uri;
        if ($fullUrl === '') {
            $fullUrl = 'N/A';
        }

        return "Escola: " . inferSchoolForErrorLog()
            . " | Tipo: " . inferUserTypeForErrorLog()
            . " | URL: " . $fullUrl
            . " | Error: " . $errorText;
    }
}

if (!function_exists('deveExibirDetalheErroNaTela')) {
    function deveExibirDetalheErroNaTela(): bool
    {
        if (defined('DEBUG') && DEBUG) {
            return true;
        }
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return false;
        }
        if (!empty($_SESSION['master_user_id'])) {
            return true;
        }
        $tipo = strtolower((string) inferUserTypeForErrorLog());
        // Stack na tela/JSON só para quem opera a escola (não professor/monitor).
        return in_array($tipo, ['admin', 'admin_escola', 'dev'], true);
    }
}

if (!function_exists('ehErroDeBancoNaMensagem')) {
    function ehErroDeBancoNaMensagem(string $msg): bool
    {
        return (bool) preg_match(
            '/ERRO NO BANCO|banco de dados|SQLSTATE|Erro na execução da (consulta|query)|Base table or view not found/i',
            $msg
        );
    }
}

// Configurar handler de erros fatais do PHP
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error !== null && in_array($error['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE, E_RECOVERABLE_ERROR])) {
        try {
            if (file_exists(BASE_PATH . '/app/Core/Logger.php')) {
                require_once BASE_PATH . '/app/Core/Logger.php';
                
                $context = [
                    'type' => $error['type'],
                    'message' => $error['message'],
                    'file' => $error['file'],
                    'line' => $error['line'],
                    'request_uri' => $_SERVER['REQUEST_URI'] ?? 'N/A',
                    'request_method' => $_SERVER['REQUEST_METHOD'] ?? 'N/A',
                    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'N/A',
                    'folder' => defined('FOLDER') ? FOLDER : 'N/A',
                    'url' => defined('URL') ? URL : 'N/A',
                    'school' => inferSchoolForErrorLog(),
                    'user_type' => inferUserTypeForErrorLog(),
                    'structured_log' => buildStructuredErrorLog($error['message'] . ' em ' . $error['file'] . ' linha ' . $error['line']),
                ];
                
                if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION)) {
                    $context['session'] = [
                        'user_id' => $_SESSION['user_id'] ?? null,
                        'user_type' => $_SESSION['user_type'] ?? null,
                    ];
                }
                
                Logger::error(
                    "Erro fatal do PHP: " . $error['message'],
                    $context,
                    'general'
                );
            }
        } catch (Exception $e) {
            error_log("Erro ao usar Logger: " . $e->getMessage());
        } catch (Throwable $e) {
            error_log("Erro fatal ao usar Logger: " . $e->getMessage());
        }
    }
});

// Monitoramento (métricas): desativado no bootstrap para evitar Fatal memory exhausted.
// Defina DISABLE_BOOTSTRAP_METRICS=0 no .env para reativar (pode causar estouro em ambientes com pouca memória).
$envPath = BASE_PATH . '/.env';
$disableBootstrapMetrics = true;
if (file_exists($envPath)) {
    $envLines = @file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($envLines as $line) {
        $line = trim($line);
        if (strpos($line, 'DISABLE_BOOTSTRAP_METRICS=') === 0) {
            $val = trim(substr($line, 24), " \t\"'");
            $disableBootstrapMetrics = ($val !== '0' && $val !== 'false');
            break;
        }
    }
}
if (!$disableBootstrapMetrics) {
    try {
        $cachePath = BASE_PATH . '/storage/metrics_cache.json';
        if (file_exists($cachePath) && @filesize($cachePath) > 100 * 1024) {
            @rename($cachePath, $cachePath . '.bak.' . date('Y-m-d_His'));
        }
        if (function_exists('memory_get_usage') && memory_get_usage(true) < 150 * 1024 * 1024) {
            App\Services\MetricsService::recordMemoryUsage();
            $userType = session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['user_type']) ? ($_SESSION['user_type'] ?: 'guest') : 'guest';
            App\Services\MetricsService::recordPlatformAccess($userType, $_SERVER['REQUEST_URI'] ?? 'unknown', [
                'user_id' => $_SESSION['user_id'] ?? null,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
                'method' => $_SERVER['REQUEST_METHOD'] ?? null,
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
                'referer' => $_SERVER['HTTP_REFERER'] ?? null
            ]);
        }
    } catch (Throwable $e) {
        error_log("Monitoramento (métricas): " . $e->getMessage());
    }
}

// Configurar handler de exceções não capturadas
set_exception_handler(function($e) {
    try {
        if (file_exists(BASE_PATH . '/app/Core/Logger.php')) {
            require_once BASE_PATH . '/app/Core/Logger.php';
            
            $context = [
                'exception' => $e,
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
                'request_uri' => $_SERVER['REQUEST_URI'] ?? 'N/A',
                'request_method' => $_SERVER['REQUEST_METHOD'] ?? 'N/A',
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'N/A',
                'folder' => defined('FOLDER') ? FOLDER : 'N/A',
                'url' => defined('URL') ? URL : 'N/A',
                'school' => inferSchoolForErrorLog(),
                'user_type' => inferUserTypeForErrorLog(),
                'structured_log' => buildStructuredErrorLog($e->getMessage() . ' em ' . $e->getFile() . ' linha ' . $e->getLine()),
            ];
            
            if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION)) {
                $context['session'] = [
                    'user_id' => $_SESSION['user_id'] ?? null,
                    'user_type' => $_SESSION['user_type'] ?? null,
                ];
            }
            
                Logger::error(
                    "Exceção não capturada: " . $e->getMessage(),
                    $context,
                    'general'
                );
            }
        } catch (Exception $logError) {
            error_log("Erro ao usar Logger: " . $logError->getMessage());
        } catch (Throwable $logError) {
            error_log("Erro fatal ao usar Logger: " . $logError->getMessage());
        }

        // Registrar erro 500 no sistema de métricas
        try {
            // Autoload via Composer (não depender de include manual/ordem de carregamento)
            \App\Services\MetricsService::recordHttp500Error();
        } catch (Throwable $metricsError) {
            error_log("Erro ao registrar métrica 500: " . $metricsError->getMessage());
        }
    
    $debug = defined('DEBUG') && DEBUG;
    $mostrarDetalhe = $e && deveExibirDetalheErroNaTela();
    $errorMessage = 'Ocorreu um erro inesperado. Tente novamente mais tarde.';
    $errorDetails = '';
    $isDatabaseError = $e && ehErroDeBancoNaMensagem($e->getMessage());

    if ($mostrarDetalhe && $e) {
        $uriAtual = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $errorMessage = htmlspecialchars($e->getMessage());
        $errorDetails = '<div class="mt-4 text-left bg-gray-50 p-4 rounded border border-gray-200">
            <p class="font-semibold text-sm text-gray-700 mb-2">Detalhes do Erro:</p>
            <p class="text-xs text-gray-600 mb-1"><strong>URL:</strong> ' . htmlspecialchars($uriAtual !== '' ? $uriAtual : 'N/A') . '</p>
            <p class="text-xs text-gray-600 mb-1"><strong>Arquivo:</strong> ' . htmlspecialchars($e->getFile()) . '</p>
            <p class="text-xs text-gray-600 mb-1"><strong>Linha:</strong> ' . $e->getLine() . '</p>
            <details class="mt-2">
                <summary class="cursor-pointer text-xs text-blue-600 hover:text-blue-800">Ver Stack Trace</summary>
                <pre class="mt-2 text-xs bg-gray-800 text-green-400 p-3 rounded overflow-auto max-h-96">' . htmlspecialchars($e->getTraceAsString()) . '</pre>
            </details>
        </div>';
    }
    
    // Verifica se é uma requisição AJAX/JSON
    $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    $acceptsJson = isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false;
    $isPostJson = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false;
    
    if ($isAjax || $acceptsJson || $isPostJson) {
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'error' => $mostrarDetalhe && $e ? $e->getMessage() : 'Ocorreu um erro inesperado. Tente novamente mais tarde.',
            'debug' => $debug && $e ? [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ] : null
        ]);
        return;
    }
    
    http_response_code(500);
    $pageTitle = ($mostrarDetalhe && $isDatabaseError) ? 'Erro no banco de dados - EducaTudo' : 'Erro - EducaTudo';
    $heading = ($mostrarDetalhe && $isDatabaseError) ? 'Erro no banco de dados' : 'Erro Interno';
    $boxClass = ($mostrarDetalhe && $isDatabaseError) ? 'border-l-4 border-red-500' : '';
    if (!class_exists('EstilosPlataforma', false)) {
        require_once __DIR__ . '/../app/Helpers/EstilosPlataforma.php';
    }
    echo '<!DOCTYPE html>
    <html lang="pt-BR">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>' . htmlspecialchars($pageTitle) . '</title>
        ' . EstilosPlataforma::tagLink() . '
    </head>
    <body class="bg-gray-100 flex items-center justify-center min-h-screen p-4">
        <div class="bg-white p-8 rounded-lg shadow-lg max-w-4xl w-full ' . $boxClass . '">
            <h1 class="text-2xl font-bold text-red-600 mb-4">' . htmlspecialchars($heading) . '</h1>
            <p class="text-gray-700 mb-4">' . $errorMessage . '</p>
            ' . ($mostrarDetalhe && $e && stripos($e->getMessage(), 'ERRO NO BANCO') !== false ? '<p class="text-sm text-gray-500 mt-2">Corrija o arquivo <strong>.env</strong> no servidor (DB_HOST, DB_NAME, DB_USER, DB_PASS) e tente novamente.</p>' : '') . '
            ' . $errorDetails . '
        </div>
    </body>
    </html>';
});

// Servir arquivos estáticos comuns (evita "rota não encontrada" no log)
$requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$requestUri = $requestUri === '' ? '/' : $requestUri;
$path = $requestUri;
if (defined('FOLDER') && FOLDER !== '' && strpos($path, FOLDER) === 0) {
    $path = substr($path, strlen(FOLDER)) ?: '/';
}
$path = trim($path, '/');
if ($path === 'service-worker.js') {
    $file = BASE_PATH . '/public/service-worker.js';
    if (file_exists($file)) {
        header('Content-Type: application/javascript; charset=utf-8');
        // SW não pode ficar 30d no CDN: senão o portal continua com versão antiga (v6).
        header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
        readfile($file);
        exit;
    }
}
if ($path === 'favicon.ico') {
    http_response_code(204);
    header('Content-Length: 0');
    exit;
}
// Safari/iOS pede ícones ao adicionar à tela inicial (evita "rota não encontrada" no log)
if (strpos($path, 'apple-touch-icon') === 0 && substr($path, -4) === '.png') {
    http_response_code(204);
    header('Content-Length: 0');
    exit;
}
// favicon em PNG (ex.: okhttp/Android)
if ($path === 'favicon.png') {
    http_response_code(204);
    header('Content-Length: 0');
    exit;
}
// robots.txt (Bing, Google, OpenAI SearchBot etc.) — arquivo em public/ ou padrão mínimo
if ($path === 'robots.txt') {
    $robotsFile = BASE_PATH . '/public/robots.txt';
    if (file_exists($robotsFile) && is_file($robotsFile)) {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=86400');
        readfile($robotsFile);
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: public, max-age=86400');
    echo "User-agent: *\nAllow: /\n";
    exit;
}
// Google/Android pede assetlinks.json para App Links (evita "rota não encontrada" no log)
// REQUEST_URI pode vir como /.well-known/... então $path fica ".well-known/assetlinks.json"
$pathWellKnown = ltrim($path, '.');
if ($pathWellKnown === 'well-known/assetlinks.json') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo '[]';
    exit;
}
// .well-known/security.txt (scanners/Censys) — responde 404 sem passar pelo router
if ($pathWellKnown === 'well-known/security.txt') {
    http_response_code(404);
    header('Content-Length: 0');
    exit;
}
// Bloqueio explícito a .git (varredura de segurança; nunca expor o repositório)
if ($path === 'git/config' || strpos($path, 'git/') === 0) {
    http_response_code(404);
    header('Content-Length: 0');
    exit;
}
// Servir /static/* (dashboard de monitoramento)
if (strpos($path, 'static/') === 0) {
    $staticFile = BASE_PATH . '/public/' . $path;
    if (file_exists($staticFile) && is_file($staticFile)) {
        $ext = pathinfo($staticFile, PATHINFO_EXTENSION);
        $types = ['css' => 'text/css', 'js' => 'application/javascript', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'woff2' => 'font/woff2', 'json' => 'application/json'];
        if (isset($types[$ext])) {
            header('Content-Type: ' . $types[$ext] . '; charset=' . ($ext === 'js' || $ext === 'css' ? 'utf-8' : ''));
        }
        header('Cache-Control: public, max-age=3600');
        readfile($staticFile);
        exit;
    }
}
// Servir /storage/images/* (imagens geradas pela API de geração educacional)
$pathForStorage = ltrim($path, '/');
if (strpos($pathForStorage, 'storage/images/') === 0) {
    $filename = substr($pathForStorage, strlen('storage/images/'));
    $baseDirs = [
        BASE_PATH . '/storage/images',
        BASE_PATH . '/storage/images'
    ];
    foreach ($baseDirs as $storageImagesDir) {
        $storageImagesFile = $storageImagesDir . '/' . $filename;
        if (is_file($storageImagesFile)) {
            $realPath = realpath($storageImagesFile);
            $realDir = realpath($storageImagesDir);
            if ($realDir !== false && $realPath !== false && strpos($realPath, $realDir) === 0) {
                $ext = strtolower(pathinfo($storageImagesFile, PATHINFO_EXTENSION));
                $mimes = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];
                if (isset($mimes[$ext])) {
                    header('Content-Type: ' . $mimes[$ext]);
                }
                header('Cache-Control: public, max-age=86400');
                readfile($storageImagesFile);
                exit;
            }
        }
    }
}

// Bootstrap multi-tenant (se MULTI_TENANT=true no .env): resolve escola e registra conexão do tenant
$caminhoPedido = $path;
require_once BASE_PATH . '/app/Core/bootstrap_multi_tenant.php';

// /uploads/ só depois da escola resolvida, para a permissão ler o banco certo.
// Logo, tema de redação e proposta continuam públicos. O restante precisa de sessão e vínculo.
$uploadRel = null;
if (strpos($caminhoPedido, 'public/uploads/') === 0) {
    $uploadRel = substr($caminhoPedido, strlen('public/'));
} elseif (strpos($caminhoPedido, 'uploads/') === 0) {
    $uploadRel = $caminhoPedido;
}
if ($uploadRel !== null && strpos($uploadRel, '..') === false) {
    $decisaoUpload = \App\Infra\Services\AcessoArquivoPrivado::pastaDireta($uploadRel);
    if ($decisaoUpload === 'sem_sessao') {
        http_response_code(401);
        header('X-Content-Type-Options: nosniff');
        exit;
    }
    if ($decisaoUpload === 'negado') {
        http_response_code(403);
        header('X-Content-Type-Options: nosniff');
        exit;
    }
    if ($decisaoUpload !== 'rota') {
        $ext = strtolower(pathinfo($uploadRel, PATHINFO_EXTENSION));
        $extBloqueada = in_array($ext, ['php', 'phtml', 'phar', 'html', 'htm', 'xhtml', 'js', 'shtml', 'svg'], true);
        // Bucket (pasta da escola do pedido) ou disco antigo em public/uploads.
        $arquivoUpload = $extBloqueada ? null : \App\Infra\Services\MediaStorageService::doApp()->abrirCaminho('public/' . $uploadRel);
        if ($arquivoUpload !== null) {
            {
                $mimes = [
                    'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
                    'gif' => 'image/gif', 'webp' => 'image/webp', 'ico' => 'image/x-icon',
                    'pdf' => 'application/pdf', 'mp4' => 'video/mp4', 'webm' => 'video/webm',
                    'mp3' => 'audio/mpeg', 'wav' => 'audio/wav',
                ];
                header('Content-Type: ' . ($mimes[$ext] ?? 'application/octet-stream'));
                header('X-Content-Type-Options: nosniff');
                header('Cache-Control: ' . ($decisaoUpload === 'privado' ? 'private, max-age=3600' : 'public, max-age=86400'));
                if ($arquivoUpload['tamanho'] !== null) {
                    header('Content-Length: ' . $arquivoUpload['tamanho']);
                }
                while (!$arquivoUpload['stream']->eof()) {
                    echo $arquivoUpload['stream']->read(1048576);
                    flush();
                }
                exit;
            }
        }
    }
}
$caminhoStorage = ltrim($caminhoPedido, '/');
if (strpos($caminhoStorage, 'storage/chat/') === 0) {
    $filename = substr($caminhoStorage, strlen('storage/chat/'));
    $podeChat = $filename !== '' && strpos($filename, '..') === false && \App\Infra\Services\AcessoArquivoPrivado::podeLer('chat', $filename);
    if (!$podeChat) {
        http_response_code(!empty($_SESSION['user_id']) ? 403 : 401);
        header('X-Content-Type-Options: nosniff');
        exit;
    }
    $storageChatDir = BASE_PATH . '/storage/chat';
    $storageChatFile = $storageChatDir . '/' . $filename;
    if (is_file($storageChatFile)) {
        $realPath = realpath($storageChatFile);
        $realDir = realpath($storageChatDir);
        if ($realDir !== false && $realPath !== false && strpos($realPath, $realDir) === 0) {
            $ext = strtolower(pathinfo($storageChatFile, PATHINFO_EXTENSION));
            $mimes = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];
            header('Content-Type: ' . ($mimes[$ext] ?? 'application/octet-stream'));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, max-age=3600');
            readfile($storageChatFile);
            exit;
        }
    }
    http_response_code(404);
    exit;
}

// Anexos do Fale com a Escola / comunicação escolar / Fique sabendo (storage/uploads/…)
if (
    strpos($caminhoStorage, 'storage/uploads/fale-com-a-escola/') === 0
    || strpos($caminhoStorage, 'storage/uploads/school-communications/') === 0
    || strpos($caminhoStorage, 'storage/uploads/fique-sabendo/') === 0
) {
    $logado = !empty($_SESSION['user_id']) || !empty($_SESSION['parent_id']) || !empty($_SESSION['aluno_id']) || !empty($_SESSION['master_user_id']);
    if (!$logado) {
        http_response_code(401);
        header('X-Content-Type-Options: nosniff');
        exit;
    }
    if (strpos($caminhoStorage, '..') !== false) {
        http_response_code(403);
        header('X-Content-Type-Options: nosniff');
        exit;
    }
    if (empty($_SESSION['master_user_id']) && class_exists(\App\Core\AuthManager::class) && !\App\Core\AuthManager::sessaoConfereComEscolaAtual()) {
        http_response_code(403);
        header('X-Content-Type-Options: nosniff');
        exit;
    }
    // Isolamento: só serve arquivos do tenant da request atual
    $tenantSlug = defined('TENANT_SLUG') ? preg_replace('/[^a-z0-9_-]/i', '', (string) TENANT_SLUG) : '';
    if ($tenantSlug === '') {
        $tenantSlug = 'default';
    }
    if (!preg_match('#^storage/uploads/(?:fale-com-a-escola|school-communications|fique-sabendo)/' . preg_quote($tenantSlug, '#') . '(?:/|$)#', $caminhoStorage)) {
        http_response_code(403);
        header('X-Content-Type-Options: nosniff');
        exit;
    }
    // Legado fale-com-a-escola: admin da escola OU responsável dono da conversa
    $tipoSessao = (string) ($_SESSION['user_type'] ?? '');
    $ehAdmin = !empty($_SESSION['master_user_id']) || in_array($tipoSessao, ['admin', 'admin_escola'], true);
    if (!$ehAdmin && strpos($caminhoStorage, 'storage/uploads/fale-com-a-escola/') === 0) {
        $responsavelId = (int) ($_SESSION['parent_id'] ?? 0);
        if ($responsavelId <= 0 && in_array($tipoSessao, ['pai', 'responsavel'], true)) {
            $responsavelId = (int) ($_SESSION['user_id'] ?? 0);
        }
        $arquivo = basename($caminhoStorage);
        $okDono = false;
        if ($responsavelId > 0 && $arquivo !== '' && $arquivo !== '.' && $arquivo !== '..') {
            try {
                $db = \App\Core\Database::getInstance();
                $row = $db->fetch(
                    "SELECT m.id
                     FROM familia_mensagens m
                     INNER JOIN familia_conversas c ON c.id = m.conversa_id
                     WHERE c.responsavel_id = :responsavel
                       AND LOCATE(:arquivo, COALESCE(m.imagem, '')) > 0
                     LIMIT 1",
                    ['responsavel' => $responsavelId, 'arquivo' => $arquivo]
                );
                $okDono = is_array($row) && !empty($row);
            } catch (\Throwable $e) {
                $okDono = false;
            }
        }
        if (!$okDono) {
            http_response_code(403);
            header('X-Content-Type-Options: nosniff');
            exit;
        }
    }
    // Bucket (pasta da escola) ou disco antigo.
    $conteudoCom = \App\Infra\Services\MediaStorageService::doApp()->getContentsCaminho($caminhoStorage);
    if ($conteudoCom !== null) {
        {
            $ext = strtolower(pathinfo($caminhoStorage, PATHINFO_EXTENSION));
            $mimes = [
                'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
                'gif' => 'image/gif', 'webp' => 'image/webp',
                'pdf' => 'application/pdf', 'mp4' => 'video/mp4',
                // .webm do MediaRecorder (voz) precisa de audio/webm — video/webm deixa o <audio> mudo/quebrado
                'webm' => 'audio/webm',
                'ogg' => 'audio/ogg', 'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'aac' => 'audio/aac',
                'wav' => 'audio/wav', 'weba' => 'audio/webm',
            ];
            if (!isset($mimes[$ext])) {
                http_response_code(403);
                header('X-Content-Type-Options: nosniff');
                exit;
            }
            $contentType = $mimes[$ext];
            // Se for vídeo webm de verdade, respeita o finfo
            if ($ext === 'webm' && class_exists('finfo')) {
                $detectado = (new \finfo(FILEINFO_MIME_TYPE))->buffer($conteudoCom) ?: '';
                if ($detectado === 'video/webm') {
                    // Heurística: vídeos do chat tendem a ser bem maiores; voz fica como audio/webm
                    if (strlen($conteudoCom) > 3 * 1024 * 1024) {
                        $contentType = 'video/webm';
                    }
                }
            }
            header('Content-Type: ' . $contentType);
            header('Accept-Ranges: bytes');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, max-age=3600');
            header('Content-Length: ' . strlen($conteudoCom));
            echo $conteudoCom;
            exit;
        }
    }
    http_response_code(404);
    exit;
}

// Inicializar aplicação
try {
    require_once BASE_PATH . '/app/Core/App.php';
    $app = new App();
    $app->run();
} catch (Exception $e) {
    // O exception handler acima já vai capturar e logar
    throw $e;
}