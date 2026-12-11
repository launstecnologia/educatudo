<?php

namespace App\Infra\Media\Controllers;
/**
 * Serve mídia (layout, essays, etc.) por type + key.
 * S3/local: streaming pelo backend com fallback de keys legadas.
 *
 * Tipos públicos (logo/capa/avatar): acessíveis sem login.
 * Override anônimo de ?tenant= só para type=layout (URLs legadas gravadas no domínio Master).
 * Tipos privados (chat, redações, tickets…): exigem sessão autenticada.
 * Em tipos privados, ?tenant= só com sessão Master ou tenant do Host.
 */

use App\Core\BaseController;
use App\Infra\Services\AcessoArquivoPrivado;
use App\Infra\Services\MediaStorageService;

class MediaServeController extends BaseController
{
    private const TYPE_PREFIXES = [
        'layout' => 'layout',
        'dashboard_sliders' => 'dashboard/sliders',
        'professores' => 'professores',
        'avatars' => 'avatars',
        'fale_com_escola' => 'fale-com-escola',
        'essays_proposals' => 'redacoes_propostas',
        'redacoes' => 'redacoes',
        'provas_questoes' => 'provas/questoes',
        'chat' => 'chat',
        'jornadas_exercicios' => 'jornadas/exercicios',
        'jornadas_documentos' => 'documentos',
        'jornadas_videos' => 'videos',
        'arquivos' => 'arquivos',
        'apostilas' => 'apostilas',
        'tickets' => 'tickets',
        'notifications' => 'notifications',
        'simulados_questoes' => 'simulados/questoes',
        'simulados_alternativas' => 'simulados/alternativas',
        'educashop' => 'educashop',
        'biblioteca' => 'biblioteca',
    ];

    /** Tipos que podem aparecer em páginas públicas (login, branding). */
    private const PUBLIC_TYPES = [
        'layout',
        'dashboard_sliders',
        'professores',
        'avatars',
        'essays_proposals',
        'educashop',
    ];

    /**
     * GET /media/serve?type=layout&key=teacher/45/logo_123.jpg
     */
    public function serve()
    {
        if (ob_get_level()) {
            ob_end_clean();
        }
        $type = isset($_GET['type']) ? trim((string) $_GET['type']) : '';
        $key = isset($_GET['key']) ? trim((string) $_GET['key']) : '';
        $tenantSlug = isset($_GET['tenant']) ? strtolower(trim((string) $_GET['tenant'])) : '';
        $allowedTypes = [
            'layout', 'dashboard_sliders', 'professores', 'avatars', 'essays_proposals',
            'redacoes', 'provas_questoes', 'chat', 'jornadas_exercicios', 'jornadas_documentos',
            'jornadas_videos', 'arquivos', 'apostilas', 'tickets', 'notifications', 'fale_com_escola',
            'educashop', 'biblioteca',
        ];
        if ($type === '' || $key === '' || !in_array($type, $allowedTypes, true)) {
            http_response_code(400);
            exit;
        }
        if (strpos($key, '..') !== false || preg_match('/[^a-zA-Z0-9_\-\.\/]/', $key)) {
            http_response_code(400);
            exit;
        }
        if ($tenantSlug !== '' && preg_match('/^[a-z0-9\-]+$/', $tenantSlug) !== 1) {
            http_response_code(400);
            exit;
        }

        $isMaster = !empty($_SESSION['master_user_id']);
        $isLoggedIn = $isMaster
            || (!empty($_SESSION['user_id']) && !empty($_SESSION['user_type']))
            || !empty($_SESSION['parent_id']);

        // Tipos privados: exige sessão autenticada (cookie enviado pelo <img>/<a>).
        if (!in_array($type, self::PUBLIC_TYPES, true) && !$isLoggedIn) {
            http_response_code(401);
            exit;
        }
        if (!in_array($type, self::PUBLIC_TYPES, true) && !AcessoArquivoPrivado::podeLer($type, $key)) {
            http_response_code(403);
            exit;
        }

        $config = $this->config;
        if (in_array($type, ['fale_com_escola', 'biblioteca'], true)) {
            $config['media'] = array_merge($config['media'] ?? [], ['tenant_prefix' => true]);
        }
        $resolvedTenant = strtolower(trim((string) (
            (defined('TENANT_SLUG') ? TENANT_SLUG : '')
            ?: ($config['tenant']['slug'] ?? '')
            ?: ($config['school']['code'] ?? '')
        )));

        // Impede troca de tenant via query em tipos privados e na maioria dos públicos.
        // Exceção anônima: type=layout (URLs legadas absolutas no domínio Master).
        // Avatars/professores/propostas continuam restritos ao Host ou sessão Master.
        $allowTenantOverride = $isMaster || $type === 'layout';
        if ($tenantSlug !== '') {
            $sameTenant = $resolvedTenant !== '' && hash_equals($resolvedTenant, $tenantSlug);
            if (!$sameTenant && !$allowTenantOverride) {
                http_response_code(403);
                exit;
            }
            if (!$sameTenant && $allowTenantOverride) {
                $config['tenant'] = array_merge($config['tenant'] ?? [], ['slug' => $tenantSlug]);
                $config['school'] = array_merge($config['school'] ?? [], ['code' => $tenantSlug]);
                $config['media'] = array_merge($config['media'] ?? [], ['tenant_prefix' => true]);
                $resolvedTenant = $tenantSlug;
            }
        }

        // Compatibilidade legada: arquivos antigos de layout sem prefixo tenant.
        // Só limpa o tenant quando não há Host nem query (evita 404 em escola_*/layout
        // quando o arquivo está em storage/files/{slug}/layout).
        if ($type === 'layout' && strpos($key, 'escola_') === 0 && $tenantSlug === '' && $resolvedTenant === '') {
            $config['school'] = array_merge($config['school'] ?? [], ['code' => '']);
            $config['tenant'] = array_merge($config['tenant'] ?? [], ['slug' => '']);
            $config['media'] = array_merge($config['media'] ?? [], ['tenant_prefix' => false]);
        }

        $media = new MediaStorageService($config);
        // Logo, avatares, fotos de professores e anexos de notificação: do disco só quando não há bucket.
        $serveFromLocal = $media->useLocalFilesForType($type);
        $candidateKeys = $this->buildCandidateKeys($type, $key, $resolvedTenant);

        if (!$serveFromLocal && $media->isS3()) {
            $ext = strtolower(pathinfo($key, PATHINFO_EXTENSION));
            $contentType = $this->mimeForExtension($ext);
            if ($type === 'fale_com_escola' && in_array($ext, ['webm', 'weba'], true)) {
                $contentType = 'audio/webm';
            }
            $inline = $this->shouldServeInline($ext);

            foreach ($candidateKeys as $candidateKey) {
                $ok = $inline
                    ? $media->streamInline($type, $candidateKey, basename($candidateKey), $contentType)
                    : $media->streamAttachment($type, $candidateKey, basename($candidateKey), $contentType);
                if ($ok) {
                    exit;
                }
            }

            // Compatibilidade: alguns registros antigos podem ter sido salvos sem prefixo de tenant.
            $legacyConfig = $config;
            $legacyConfig['media'] = array_merge($legacyConfig['media'] ?? [], ['tenant_prefix' => false]);
            $legacyConfig['tenant'] = array_merge($legacyConfig['tenant'] ?? [], ['slug' => '']);
            $legacyConfig['school'] = array_merge($legacyConfig['school'] ?? [], ['code' => '']);
            $legacyMedia = new MediaStorageService($legacyConfig);
            foreach ($candidateKeys as $candidateKey) {
                $ok = $inline
                    ? $legacyMedia->streamInline($type, $candidateKey, basename($candidateKey), $contentType)
                    : $legacyMedia->streamAttachment($type, $candidateKey, basename($candidateKey), $contentType);
                if ($ok) {
                    exit;
                }
            }

            // Arquivo gravado no disco antes do S3: getLocalPath devolve null enquanto o storage é S3.
            $disco = $config;
            $disco['media'] = array_merge($disco['media'] ?? [], ['storage' => 'local', 'tenant_prefix' => false]);
            $mediaDisco = new MediaStorageService($disco);
            foreach ($candidateKeys as $candidateKey) {
                $caminhoDisco = $mediaDisco->getLocalPath($type, $candidateKey);
                if ($caminhoDisco !== null && is_file($caminhoDisco)) {
                    $this->entregarArquivoLocal($type, $caminhoDisco);
                }
            }
        }

        $path = null;
        foreach ($candidateKeys as $candidateKey) {
            $candidatePath = $media->getLocalPath($type, $candidateKey);
            if ($candidatePath !== null && is_file($candidatePath)) {
                $path = $candidatePath;
                break;
            }
        }
        // Legado local: layout antigo em storage/files/layout (sem slug de tenant).
        if (($path === null || !is_file($path)) && $type === 'layout') {
            $legacyConfig = $config;
            $legacyConfig['media'] = array_merge($legacyConfig['media'] ?? [], ['tenant_prefix' => false]);
            $legacyConfig['tenant'] = array_merge($legacyConfig['tenant'] ?? [], ['slug' => '']);
            $legacyConfig['school'] = array_merge($legacyConfig['school'] ?? [], ['code' => '']);
            $legacyMedia = new MediaStorageService($legacyConfig);
            foreach ($candidateKeys as $candidateKey) {
                $candidatePath = $legacyMedia->getLocalPath($type, $candidateKey);
                if ($candidatePath !== null && is_file($candidatePath)) {
                    $path = $candidatePath;
                    break;
                }
            }
        }
        if ($path === null || !is_file($path)) {
            http_response_code(404);
            exit;
        }
        $this->entregarArquivoLocal($type, $path);
    }

    private function entregarArquivoLocal(string $type, string $path): void
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $disposition = $this->shouldServeInline($ext) ? 'inline' : 'attachment';
        $contentType = $this->mimeForExtension($ext);
        // Áudio do Fale com a Escola: se finfo disser audio/*, usa o detectado
        if ($type === 'fale_com_escola' && class_exists('finfo')) {
            $detectado = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';
            if (str_starts_with($detectado, 'audio/')) {
                $contentType = $detectado;
            } elseif ($ext === 'webm' || $ext === 'weba') {
                $contentType = 'audio/webm';
            } elseif ($ext === 'ogg' || $ext === 'oga') {
                $contentType = 'audio/ogg';
            }
        }
        $cache = self::cabecalhosDeCache($type, (int) @filemtime($path), (int) @filesize($path), $_SERVER);
        // A sessão do PHP manda "Expires: 1981" e "Pragma: no-cache" em toda resposta: sem isso o navegador
        // baixava de novo o logo e o avatar (2,6 MB) a cada página.
        foreach ($cache['remover'] as $nome) {
            header_remove($nome);
        }
        foreach ($cache['headers'] as $nome => $valor) {
            header($nome . ': ' . $valor);
        }
        if ($cache['status'] === 304) {
            http_response_code(304);
            exit;
        }
        header('Content-Type: ' . $contentType);
        header('Accept-Ranges: bytes');
        header('Content-Disposition: ' . $disposition . '; filename="' . addslashes(basename($path)) . '"');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    /**
     * Cache de arquivo servido do disco: Cache-Control pelo tipo, ETag e Last-Modified pelo arquivo, e 304
     * quando o navegador já tem a mesma versão (If-None-Match ou If-Modified-Since).
     *
     * @param array<string,mixed> $server
     * @return array{status:int,headers:array<string,string>,remover:list<string>}
     */
    public static function cabecalhosDeCache(string $type, int $mtime, int $tamanho, array $server): array
    {
        $etag = '"' . dechex(max(0, $mtime)) . '-' . dechex(max(0, $tamanho)) . '"';
        $headers = [
            'Cache-Control' => in_array($type, self::PUBLIC_TYPES, true) ? 'public, max-age=86400' : 'private, max-age=3600',
            'ETag' => $etag,
        ];
        if ($mtime > 0) {
            $headers['Last-Modified'] = gmdate('D, d M Y H:i:s', $mtime) . ' GMT';
        }

        $naoMudou = false;
        $ifNoneMatch = trim((string) ($server['HTTP_IF_NONE_MATCH'] ?? ''));
        if ($ifNoneMatch !== '') {
            foreach (explode(',', $ifNoneMatch) as $candidato) {
                $candidato = trim($candidato);
                if ($candidato === '*' || $candidato === $etag || $candidato === 'W/' . $etag) {
                    $naoMudou = true;
                    break;
                }
            }
        } elseif ($mtime > 0 && ($ifModifiedSince = trim((string) ($server['HTTP_IF_MODIFIED_SINCE'] ?? ''))) !== '') {
            $desde = strtotime($ifModifiedSince);
            $naoMudou = $desde !== false && $desde >= $mtime;
        }

        return ['status' => $naoMudou ? 304 : 200, 'headers' => $headers, 'remover' => ['Pragma', 'Expires']];
    }

    private function mimeForExtension(string $ext): string
    {
        $mimes = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif',
            'webp' => 'image/webp', 'svg' => 'image/svg+xml',
            'pdf' => 'application/pdf', 'txt' => 'text/plain', 'csv' => 'text/csv',
            // Voz do chat (MediaRecorder) é webm/ogg/m4a — video/* deixa o <audio> mudo/"indisponível"
            'mp4' => 'video/mp4',
            'webm' => 'audio/webm',
            'weba' => 'audio/webm',
            'ogg' => 'audio/ogg',
            'oga' => 'audio/ogg',
            'mp3' => 'audio/mpeg',
            'mpeg' => 'audio/mpeg',
            'm4a' => 'audio/mp4',
            'aac' => 'audio/aac',
            'wav' => 'audio/wav',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        ];
        return $mimes[$ext] ?? 'application/octet-stream';
    }

    /** SVG nunca é inline (mitiga stored XSS de arquivos legados). */
    private function shouldServeInline(string $ext): bool
    {
        return $ext !== 'svg';
    }

    private function buildCandidateKeys(string $type, string $key, string $tenantSlug): array
    {
        $normalized = trim(str_replace('\\', '/', $key), '/');
        $tenantSlug = trim(strtolower($tenantSlug), '/');
        $typePrefix = trim((string)(self::TYPE_PREFIXES[$type] ?? $type), '/');
        $candidates = [];

        if ($normalized !== '') {
            $candidates[] = $normalized;
        }

        if ($tenantSlug !== '' && $normalized !== '' && strpos($normalized, $tenantSlug . '/') === 0) {
            $candidates[] = substr($normalized, strlen($tenantSlug . '/'));
        }

        if ($typePrefix !== '' && $normalized !== '' && strpos($normalized, $typePrefix . '/') === 0) {
            $candidates[] = substr($normalized, strlen($typePrefix . '/'));
        }

        if ($tenantSlug !== '' && $typePrefix !== '' && $normalized !== '' && strpos($normalized, $tenantSlug . '/' . $typePrefix . '/') === 0) {
            $candidates[] = substr($normalized, strlen($tenantSlug . '/' . $typePrefix . '/'));
        }

        if ($normalized !== '' && strpos($normalized, '/documentos/') !== false) {
            $parts = explode('/documentos/', $normalized, 2);
            if (isset($parts[1]) && $parts[1] !== '') {
                $candidates[] = $parts[1];
            }
        }

        return array_values(array_unique(array_filter($candidates, static function ($value) {
            return is_string($value) && trim($value) !== '';
        })));
    }
}

if (!class_exists('MediaServeController', false) && class_exists(__NAMESPACE__ . '\\MediaServeController', false)) {
    class_alias(__NAMESPACE__ . '\\MediaServeController', 'MediaServeController');
}
