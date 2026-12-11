<?php

namespace App\Infra\Services;
/**
 * EducaTudo - Armazenamento unificado de mídia (local ou AWS S3)
 * Pastas por tipo: layout/, provas/questoes/, chat/, jornadas/exercicios/, redacoes/, essays/proposals/
 */
require_once __DIR__ . '/../../../vendor/autoload.php';

class MediaStorageService
{
    private $config;
    private $s3Client = null;
    private $bucket = null;
    private $useS3 = false;
    /** @var string|null última falha de put/get para o caller exibir/diagnóstico */
    private $lastError = null;

    /** Tipos que sempre usam storage local (storage/files/{slug}/), mesmo com S3 configurado */
    private static $localFilesTypes = ['layout', 'avatars', 'professores', 'notifications'];

    /** Tipos que usam S3 quando disponível, mas mantêm isolamento por tenant no fallback local */
    private static $tenantIsolatedLocalTypes = ['dashboard_sliders', 'educa_site', 'educaclub', 'educashop', 'biblioteca'];

    /** Mapeamento tipo interno -> prefixo S3 (e subpasta local) */
    private static $typePrefixes = [
        'layout' => 'layout',
        'dashboard_sliders' => 'dashboard/sliders',
        'professores' => 'professores',
        'avatars' => 'avatars',
        'fale_com_escola' => 'fale-com-escola',
        'provas_questoes' => 'provas/questoes',
        'chat' => 'chat',
        'jornadas_exercicios' => 'jornadas/exercicios',
        'jornadas_documentos' => 'documentos',
        'jornadas_videos' => 'videos',
        'redacoes' => 'redacoes',
        'essays_proposals' => 'essays/proposals',
        'essays_submissions' => 'essays/submissions',
        'essays_feedback_audio' => 'essays/feedback_audio',
        'arquivos' => 'arquivos',
        'apostilas' => 'apostilas',
        'provas_marcacao_final' => 'provas/marcacao_final',
        'documentos_emissoes' => 'documentos/emissoes',
        'pdfs_aluno' => 'pdfs/aluno',
        'fechamento_impressao' => 'fechamento/impressao',
        'tickets' => 'tickets',
        'notifications' => 'notifications',
        'simulados_questoes' => 'simulados/questoes',
        'simulados_alternativas' => 'simulados/alternativas',
        'educa_site' => 'educa-site',
        'educaclub' => 'educaclub',
        'educashop' => 'educashop',
        'biblioteca' => 'biblioteca',
    ];

    public function __construct(array $config)
    {
        $this->config = $config;
        $media = $config['media'] ?? [];
        $aws = $config['aws'] ?? [];

        $storage = $media['storage'] ?? 'local';
        $bucket = trim($aws['bucket'] ?? '');
        $key = trim($aws['key'] ?? '');
        $secret = trim($aws['secret'] ?? '');

        if ($storage === 's3' && $bucket !== '' && $key !== '' && $secret !== '') {
            $this->prepareAwsRuntimeEnv();
            $this->bucket = $bucket;
            $this->useS3 = true;
            $this->s3Client = ClienteS3::criar($aws);
        }
    }

    public function isS3(): bool
    {
        return $this->useS3;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    /**
     * Tipo guardado por escola (logo, avatares, fotos de professores, anexos de notificação).
     * No disco: storage/files/{escola}/{tipo}/{arquivo}. No bucket: {escola}/{tipo}/{arquivo}, a mesma chave.
     */
    public function tipoPorEscola(string $type): bool
    {
        return in_array($type, self::$localFilesTypes, true);
    }

    /**
     * Indica se o tipo grava no disco da escola (storage/files/{slug}/): só quando não há bucket.
     * Com bucket, vai para o bucket e o arquivo antigo do disco continua sendo lido (caminhoAntigoNoDisco).
     */
    public function useLocalFilesForType(string $type): bool
    {
        return $this->tipoPorEscola($type) && !$this->useS3;
    }

    /**
     * Arquivo de tipo por escola gravado no disco antes do bucket, se ainda existir.
     */
    private function caminhoAntigoNoDisco(string $type, string $key): ?string
    {
        if (!$this->useS3 || !$this->tipoPorEscola($type)) {
            return null;
        }
        $key = $this->normalizeKey($key);
        if ($key === '') {
            return null;
        }
        $path = $this->localBasePath($type) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $key);
        return is_file($path) && is_readable($path) ? $path : null;
    }

    /**
     * Só o bucket (sem olhar o disco antigo). Usado pela cópia dos arquivos antigos.
     */
    public function existeNoBucket(string $type, string $key): bool
    {
        if (!$this->useS3) {
            return false;
        }
        try {
            $this->s3Client->headObject(['Bucket' => $this->bucket, 'Key' => $this->buildS3ObjectKey($type, $this->normalizeKey($key))]);
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Imagem como data URI (logo em PDF etc.): lê do bucket ou do disco antigo; só PNG, JPEG, GIF ou WebP até $maxBytes.
     */
    public function dataUriImagem(string $type, string $key, int $maxBytes = 2097152, array $tipos = ['image/png', 'image/jpeg', 'image/gif', 'image/webp']): string
    {
        $bin = $this->getContents($type, $key);
        if (!is_string($bin) || $bin === '' || strlen($bin) > $maxBytes) {
            return '';
        }
        $mime = '';
        if (class_exists('finfo')) {
            $mime = (string) ((new \finfo(FILEINFO_MIME_TYPE))->buffer($bin) ?: '');
        }
        if (!in_array($mime, $tipos, true)) {
            return '';
        }
        return 'data:' . $mime . ';base64,' . base64_encode($bin);
    }

    /**
     * Slug do tenant para path local (storage/files/{slug}/). Retorna 'default' se vazio.
     */
    private function getTenantSlug(): string
    {
        $slug = trim((string) ($this->config['tenant']['slug'] ?? ''));
        if ($slug === '' && defined('TENANT_SLUG')) {
            $slug = trim((string) TENANT_SLUG);
        }
        if ($slug === '') {
            $slug = trim((string) ($this->config['school']['code'] ?? ''));
        }
        return $slug !== '' ? $slug : 'default';
    }

    /**
     * Prefixo S3 e subpasta local para um tipo. Opcional: prefixo escola (multi-tenant).
     * Estrutura: {slug-escola}/{tipo}
     */
    private function fullPrefix(string $type, ?string $key = null): string
    {
        $prefix = self::$typePrefixes[$type] ?? $type;
        if ($this->tipoPorEscola($type)) {
            return $this->getTenantSlug() . '/' . $prefix;
        }
        if (empty($this->config['media']['tenant_prefix'])) {
            return $prefix;
        }

        $key = $key !== null ? $this->normalizeKey($key) : null;
        $tenantSlug = trim((string) ($this->config['tenant']['slug'] ?? ''));
        if ($tenantSlug === '') {
            $tenantSlug = trim((string) ($this->config['school']['code'] ?? ''));
        }

        // Compatibilidade legada: layout "escola_*" sem tenant informado continua no prefixo antigo.
        if ($type === 'layout' && $key !== null && strpos($key, 'escola_') === 0 && $tenantSlug === '') {
            return $prefix;
        }
        if ($tenantSlug === '') {
            return $prefix;
        }

        return trim($tenantSlug, '/') . '/' . $prefix;
    }

    /**
     * Monta key com prefixo de role/userId.
     * Ex: userKey('student', 42, 'foto.jpg') => 'student/42/foto.jpg'
     */
    public static function userKey(string $role, $userId, string $filename): string
    {
        $role = trim($role);
        $userId = (int) $userId;
        $filename = trim($filename, '/');
        return "{$role}/{$userId}/{$filename}";
    }

    /**
     * Caminho local base para um tipo (usa paths do config ou padrão).
     * Para layout/avatars/professores usa storage/files/{slug}/{tipo}.
     */
    private function localBasePath(string $type): string
    {
        if (in_array($type, self::$tenantIsolatedLocalTypes, true)) {
            $base = rtrim($this->config['media']['local_base'] ?? __DIR__ . '/../../', DIRECTORY_SEPARATOR);
            $filesBase = trim((string) ($this->config['media']['files_base'] ?? 'storage/files'), '/');
            $slug = $this->getTenantSlug();
            $sub = self::$typePrefixes[$type] ?? $type;
            return $base . DIRECTORY_SEPARATOR
                . str_replace('/', DIRECTORY_SEPARATOR, $filesBase) . DIRECTORY_SEPARATOR
                . $slug . DIRECTORY_SEPARATOR
                . str_replace('/', DIRECTORY_SEPARATOR, $sub);
        }

        if ($this->tipoPorEscola($type)) {
            $base = rtrim($this->config['media']['local_base'] ?? __DIR__ . '/../../', DIRECTORY_SEPARATOR);
            $filesBase = trim((string) ($this->config['media']['files_base'] ?? 'storage/files'), '/');
            $slug = $this->getTenantSlug();
            $sub = self::$typePrefixes[$type] ?? $type;
            return $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $filesBase) . DIRECTORY_SEPARATOR . $slug . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $sub);
        }

        $media = $this->config['media'] ?? [];
        $paths = $media['local_paths'] ?? [];
        if (isset($paths[$type]) && $paths[$type] !== '') {
            $p = $paths[$type];
            return strpos($p, '/') === 0 ? $p : (rtrim($media['local_base'] ?? __DIR__ . '/../../', DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $p);
        }
        $base = rtrim($media['local_base'] ?? __DIR__ . '/../../', DIRECTORY_SEPARATOR);
        $sub = self::$typePrefixes[$type] ?? $type;
        return $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $sub);
    }

    /**
     * Salva arquivo. $key = nome do arquivo ou path relativo (ex: logo_123.jpg).
     * $sourcePath = caminho do arquivo temporário (upload).
     */
    public function put(string $type, string $key, string $sourcePath, ?string $contentType = null): bool
    {
        $this->lastError = null;
        $key = $this->normalizeKey($key);
        if ($key === '') {
            $this->lastError = 'Chave de arquivo inválida.';
            return false;
        }
        if ($sourcePath === '' || !is_file($sourcePath)) {
            $this->lastError = 'Arquivo temporário ausente ou ilegível.';
            error_log('MediaStorageService put: source missing type=' . $type . ' key=' . $key . ' path=' . $sourcePath);
            return false;
        }

        if ($this->useLocalFilesForType($type)) {
            $basePath = $this->localBasePath($type);
            $fullPath = $basePath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $key);
            $dir = dirname($fullPath);
            if (!is_dir($dir)) {
                if (!@mkdir($dir, 0775, true) && !@mkdir($dir, 0777, true)) {
                    $this->lastError = 'Não foi possível criar diretório local de mídia.';
                    error_log('MediaStorageService put (local): não foi possível criar diretório: ' . $dir . ' | ' . ((error_get_last() ?? [])['message'] ?? ''));
                    return false;
                }
                @chmod($dir, 0775);
            }
            $ok = @copy($sourcePath, $fullPath) || @move_uploaded_file($sourcePath, $fullPath);
            if (!$ok) {
                $this->lastError = 'Falha ao gravar arquivo no disco local.';
                error_log('MediaStorageService put (local): falha ao gravar em ' . $fullPath . ' | ' . ((error_get_last() ?? [])['message'] ?? '') . ' | source: ' . (is_file($sourcePath) ? 'ok' : 'missing'));
            }
            return $ok;
        }

        if ($this->useS3) {
            $s3Key = $this->buildS3ObjectKey($type, $key);
            $params = [
                'Bucket' => $this->bucket,
                'Key' => $s3Key,
                'SourceFile' => $sourcePath,
                'ContentType' => $contentType ?: 'application/octet-stream',
            ];
            try {
                $this->s3Client->putObject($params);
                return true;
            } catch (\Throwable $e) {
                // Fallback: Body em memória (alguns hosts/open_basedir falham no SourceFile)
                try {
                    $body = @file_get_contents($sourcePath);
                    if ($body === false) {
                        throw $e;
                    }
                    $this->s3Client->putObject([
                        'Bucket' => $this->bucket,
                        'Key' => $s3Key,
                        'Body' => $body,
                        'ContentType' => $contentType ?: 'application/octet-stream',
                    ]);
                    return true;
                } catch (\Throwable $e2) {
                    $msg = $e2->getMessage() ?: $e->getMessage();
                    $this->lastError = 'S3 putObject falhou: ' . $msg;
                    error_log('MediaStorageService S3 putObject: ' . $msg . ' | type=' . $type . ' key=' . $key . ' s3Key=' . $s3Key);
                    return false;
                }
            }
        }

        $basePath = $this->localBasePath($type);
        $fullPath = $basePath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $key);
        $dir = dirname($fullPath);
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0755, true) && !@mkdir($dir, 0777, true)) {
                $this->lastError = 'Não foi possível criar diretório local (MEDIA_STORAGE!=s3).';
                return false;
            }
        }
        $ok = @copy($sourcePath, $fullPath) || @move_uploaded_file($sourcePath, $fullPath);
        if (!$ok) {
            $this->lastError = 'Falha ao gravar no disco local. Confira MEDIA_STORAGE=s3 e credenciais AWS no .env, ou permissão em ' . $dir;
            error_log('MediaStorageService put (local fallback): ' . $fullPath . ' | ' . ((error_get_last() ?? [])['message'] ?? ''));
        }
        return $ok;
    }

    /**
     * Retorna URL assinada para exibição inline (S3) ou null (servir localmente).
     */
    public function getViewUrl(string $type, string $key, string $filename, int $expiresIn = 900): ?string
    {
        $key = $this->normalizeKey($key);
        if (!$this->useS3) {
            return null;
        }
        $s3Key = $this->buildS3ObjectKey($type, $key);
        try {
            $contentType = $this->guessMimeByFilename($filename);
            $cmd = $this->s3Client->getCommand('GetObject', [
                'Bucket' => $this->bucket,
                'Key' => $s3Key,
                // Evita erro InvalidArgument no S3 com nomes UTF-8/acentuados.
                'ResponseContentDisposition' => 'inline',
                'ResponseContentType' => $contentType,
            ]);
            $request = $this->s3Client->createPresignedRequest($cmd, "+{$expiresIn} seconds");
            return (string) $request->getUri();
        } catch (\Exception $e) {
            error_log('MediaStorageService S3 getViewUrl: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * URL para exibição: \S3 = URL assinada; local = URL pública relativa ao app.
     * Para layout/avatars/professores retorna /media/serve?type=...&key=...&tenant=slug.
     */
    public function getDisplayUrl(string $type, string $key): string
    {
        $key = $this->normalizeKey($key);
        if ($key === '') {
            return '';
        }
        if ($this->tipoPorEscola($type)) {
            // Disco ou bucket: a URL é a mesma (guardada no banco), servida por /media/serve.
            $baseUrl = rtrim($this->config['app']['url'] ?? '', '/');
            $url = $baseUrl . '/media/serve?type=' . rawurlencode($type) . '&key=' . rawurlencode($key);
            $slug = $this->getTenantSlug();
            if ($slug !== 'default') {
                $url .= '&tenant=' . rawurlencode($slug);
            }
            return $url;
        }
        if ($this->useS3) {
            $url = $this->getViewUrl($type, $key, basename($key));
            return $url ?? '';
        }
        $media = $this->config['media'] ?? [];
        $paths = $media['local_paths'] ?? [];
        $relative = $paths[$type] ?? (self::$typePrefixes[$type] ?? $type);
        $baseUrl = rtrim($this->config['app']['url'] ?? '', '/');
        return $baseUrl . '/' . trim($relative, '/') . '/' . $key;
    }

    /**
     * Caminho absoluto no disco. Para layout/avatars/professores sempre retorna path local.
     * Para outros tipos retorna null se S3.
     */
    public function getLocalPath(string $type, string $key): ?string
    {
        $key = $this->normalizeKey($key);
        if ($key === '') {
            return null;
        }
        if ($this->useLocalFilesForType($type)) {
            $basePath = $this->localBasePath($type);
            return $basePath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $key);
        }
        if ($this->useS3) {
            return null;
        }
        $basePath = $this->localBasePath($type);
        $path = $basePath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $key);
        return $path;
    }

    /**
     * Chaves relativas já gravadas sob um prefixo, numa única ida ao storage.
     * null quando a listagem falha — o chamador decide se consulta arquivo a arquivo.
     *
     * @return list<string>|null
     */
    public function listarChaves(string $type, string $prefixo): ?array
    {
        $prefixo = $this->normalizeKey($prefixo);
        if ($prefixo === '') {
            return [];
        }
        try {
            if ($this->useS3 && !$this->useLocalFilesForType($type)) {
                $chaves = $this->listarChavesS3($type, $prefixo);
                if ($this->tipoPorEscola($type)) {
                    // Arquivos antigos que ainda só estão no disco também aparecem.
                    $dir = $this->localBasePath($type) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $prefixo);
                    $chaves = array_values(array_unique(array_merge($chaves, $this->listarChavesNaPasta($dir, $prefixo))));
                }
                return $chaves;
            }

            return $this->listarChavesLocal($type, $prefixo);
        } catch (\Throwable $e) {
            error_log('MediaStorageService listarChaves: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * @return list<string>
     */
    private function listarChavesLocal(string $type, string $prefixo): array
    {
        $dir = $this->getLocalPath($type, $prefixo);
        return $dir === null ? [] : $this->listarChavesNaPasta($dir, $prefixo);
    }

    /**
     * @return list<string>
     */
    private function listarChavesNaPasta(string $dir, string $prefixo): array
    {
        if (!is_dir($dir)) {
            return [];
        }
        $base = rtrim(str_replace('\\', '/', $dir), '/');
        $chaves = [];
        $itens = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($itens as $arquivo) {
            if (!$arquivo->isFile()) {
                continue;
            }
            $full = str_replace('\\', '/', $arquivo->getPathname());
            if (!str_starts_with($full, $base . '/')) {
                continue;
            }
            $rel = substr($full, strlen($base) + 1);
            if ($rel !== '') {
                $chaves[] = $prefixo . '/' . $rel;
            }
        }

        return $chaves;
    }

    /**
     * @return list<string>
     */
    private function listarChavesS3(string $type, string $prefixo): array
    {
        if ($this->s3Client === null) {
            return [];
        }
        $s3Prefix = rtrim($this->buildS3ObjectKey($type, $prefixo), '/') . '/';
        $fullPrefix = trim($this->fullPrefix($type, $prefixo), '/');
        $corte = $fullPrefix !== '' ? strlen($fullPrefix) + 1 : 0;
        $chaves = [];
        $token = null;
        do {
            $params = [
                'Bucket' => $this->bucket,
                'Prefix' => $s3Prefix,
                'MaxKeys' => 1000,
            ];
            if ($token !== null) {
                $params['ContinuationToken'] = $token;
            }
            $res = $this->s3Client->listObjectsV2($params);
            foreach ($res['Contents'] ?? [] as $obj) {
                $s3Key = (string) ($obj['Key'] ?? '');
                $rel = $corte > 0 && str_starts_with($s3Key, $fullPrefix . '/')
                    ? substr($s3Key, $corte)
                    : '';
                if ($rel !== '' && str_starts_with($rel, $prefixo . '/')) {
                    $chaves[] = $rel;
                }
            }
            $token = !empty($res['IsTruncated']) ? (string) ($res['NextContinuationToken'] ?? '') : null;
            if ($token === '') {
                $token = null;
            }
        } while ($token !== null && count($chaves) < 5000);

        return $chaves;
    }

    /**
     * Verifica se o arquivo existe.
     */
    public function exists(string $type, string $key): bool
    {
        $key = $this->normalizeKey($key);
        if ($this->useLocalFilesForType($type)) {
            $path = $this->getLocalPath($type, $key);
            return $path !== null && file_exists($path) && is_readable($path);
        }
        if ($this->useS3) {
            $s3Key = $this->buildS3ObjectKey($type, $key);
            try {
                $this->s3Client->headObject([
                    'Bucket' => $this->bucket,
                    'Key' => $s3Key,
                ]);
                return true;
            } catch (\Exception $e) {
                return $this->caminhoAntigoNoDisco($type, $key) !== null;
            }
        }
        $path = $this->getLocalPath($type, $key);
        return $path && file_exists($path) && is_readable($path);
    }

    /**
     * Remove arquivo no storage atual.
     */
    public function delete(string $type, string $key): bool
    {
        $key = $this->normalizeKey($key);
        if ($key === '') {
            return false;
        }

        if ($this->useLocalFilesForType($type)) {
            $path = $this->getLocalPath($type, $key);
            if ($path === null || !file_exists($path)) {
                return false;
            }
            return @unlink($path);
        }

        if ($this->useS3) {
            $s3Key = $this->buildS3ObjectKey($type, $key);
            $antigo = $this->caminhoAntigoNoDisco($type, $key);
            if ($antigo !== null) {
                @unlink($antigo);
            }
            try {
                $this->s3Client->deleteObject([
                    'Bucket' => $this->bucket,
                    'Key' => $s3Key,
                ]);
                return true;
            } catch (\Exception $e) {
                error_log('MediaStorageService S3 deleteObject: ' . $e->getMessage());
                return false;
            }
        }

        $path = $this->getLocalPath($type, $key);
        if (!$path || !file_exists($path)) {
            return false;
        }
        return @unlink($path);
    }

    /**
     * Retorna o conteúdo do arquivo (para uso em OCR, etc.). Local: lê do disco; S3: baixa do bucket.
     * @return string|null Conteúdo binário do arquivo ou null se não existir/erro
     */
    public function getContents(string $type, string $key): ?string
    {
        $key = $this->normalizeKey($key);
        if ($key === '') {
            return null;
        }
        if ($this->useLocalFilesForType($type)) {
            $path = $this->getLocalPath($type, $key);
            if ($path === null || !is_file($path) || !is_readable($path)) {
                return null;
            }
            $content = @file_get_contents($path);
            return $content !== false ? $content : null;
        }
        if ($this->useS3) {
            $s3Key = $this->buildS3ObjectKey($type, $key);
            try {
                $result = $this->s3Client->getObject([
                    'Bucket' => $this->bucket,
                    'Key' => $s3Key,
                ]);
                $body = $result['Body'] ?? null;
                if ($body instanceof \Psr\Http\Message\StreamInterface) {
                    return $body->getContents();
                }
                return $body !== null ? (string) $body : null;
            } catch (\Exception $e) {
                $antigo = $this->caminhoAntigoNoDisco($type, $key);
                if ($antigo !== null) {
                    $content = @file_get_contents($antigo);
                    return $content !== false ? $content : null;
                }
                error_log('MediaStorageService S3 getContents: ' . $e->getMessage());
                return null;
            }
        }
        $path = $this->getLocalPath($type, $key);
        if (!$path || !is_file($path) || !is_readable($path)) {
            return null;
        }
        $content = @file_get_contents($path);
        return $content !== false ? $content : null;
    }

    /**
     * Faz stream inline do arquivo S3 para manter acesso pela URL da aplicação.
     */
    public function streamInline(string $type, string $key, string $filename, string $contentType = 'application/octet-stream'): bool
    {
        return $this->streamWithDisposition($type, $key, $filename, $contentType, 'inline');
    }

    /**
     * Stream como attachment (ex.: \SVG legado — evita execução como stored XSS no browser).
     */
    public function streamAttachment(string $type, string $key, string $filename, string $contentType = 'application/octet-stream'): bool
    {
        return $this->streamWithDisposition($type, $key, $filename, $contentType, 'attachment');
    }

    private function streamWithDisposition(
        string $type,
        string $key,
        string $filename,
        string $contentType,
        string $disposition
    ): bool {
        $key = $this->normalizeKey($key);
        if ($key === '') {
            return false;
        }
        $disposition = $disposition === 'attachment' ? 'attachment' : 'inline';
        $safeName = str_replace('"', '\\"', $filename);

        if ($this->useS3 && !$this->useLocalFilesForType($type)) {
            $s3Key = $this->buildS3ObjectKey($type, $key);
            try {
                $result = $this->s3Client->getObject([
                    'Bucket' => $this->bucket,
                    'Key' => $s3Key,
                    'ResponseContentDisposition' => $disposition . '; filename="' . $safeName . '"',
                    'ResponseContentType' => $contentType,
                ]);

                if (!headers_sent()) {
                    header('Content-Type: ' . $contentType);
                    header('Content-Disposition: ' . $disposition . '; filename="' . $safeName . '"');
                    header('X-Content-Type-Options: nosniff');
                    if (isset($result['ContentLength'])) {
                        header('Content-Length: ' . (int) $result['ContentLength']);
                    }
                    header('Cache-Control: private, max-age=3600');
                }

                $body = $result['Body'] ?? null;
                if ($body instanceof \Psr\Http\Message\StreamInterface) {
                    while (!$body->eof()) {
                        echo $body->read(8192);
                    }
                } else {
                    echo (string) $body;
                }

                return true;
            } catch (\Exception $e) {
                error_log('MediaStorageService S3 streamWithDisposition: ' . $e->getMessage());
                // Continua para tentar disco local (arquivos antigos ou fallback).
            }
        }

        // Força leitura local mesmo quando o storage ativo é S3 (arquivo legado).
        $basePath = $this->localBasePath($type);
        $path = $basePath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $key);
        if (!is_file($path) || !is_readable($path)) {
            return false;
        }

        if (!headers_sent()) {
            header('Content-Type: ' . $contentType);
            header('Content-Disposition: ' . $disposition . '; filename="' . $safeName . '"');
            header('X-Content-Type-Options: nosniff');
            header('Content-Length: ' . (string) filesize($path));
            header('Cache-Control: private, max-age=3600');
        }
        $fp = @fopen($path, 'rb');
        if ($fp === false) {
            return false;
        }
        fpassthru($fp);
        fclose($fp);
        return true;
    }

    /**
     * Monta a key final no S3 sem duplicar prefixos.
     */
    private function buildS3ObjectKey(string $type, string $key): string
    {
        $key = $this->normalizeKey($key);
        if ($this->tipoPorEscola($type)) {
            $pasta = trim($this->fullPrefix($type, $key), '/');
            if ($key === '' || $key === $pasta || str_starts_with($key, $pasta . '/')) {
                return $key === '' ? $pasta : $key;
            }
            return $pasta . '/' . $key;
        }
        $typePrefix = trim((string)(self::$typePrefixes[$type] ?? $type), '/');
        $fullPrefix = trim($this->fullPrefix($type, $key), '/');
        $tenantSlug = trim((string)($this->config['tenant']['slug'] ?? ''));

        if ($key === '') {
            return $fullPrefix;
        }

        // Já veio como key completa no padrão final.
        if ($fullPrefix !== '' && ($key === $fullPrefix || strpos($key, $fullPrefix . '/') === 0)) {
            return $key;
        }

        // Quando já vem com "<tipo>/arquivo" e há tenant, prefixa apenas o tenant.
        if ($tenantSlug !== '' && $typePrefix !== '' && strpos($key, $typePrefix . '/') === 0) {
            return $tenantSlug . '/' . $key;
        }

        // Já veio com "<tenant>/<tipo>/arquivo".
        if ($tenantSlug !== '' && strpos($key, $tenantSlug . '/') === 0) {
            return $key;
        }

        // Sem tenant: se já vem com "<tipo>/arquivo", usa direto.
        if ($tenantSlug === '' && $typePrefix !== '' && strpos($key, $typePrefix . '/') === 0) {
            return $key;
        }

        return $fullPrefix . '/' . $key;
    }

    /**
     * Retorna tipos suportados (para validação).
     */
    public static function getSupportedTypes(): array
    {
        return array_keys(self::$typePrefixes);
    }

    private function normalizeKey(string $key): string
    {
        $key = str_replace('\\', '/', trim($key));
        $key = trim($key, '/');
        if ($key === '' || str_contains($key, "\0") || preg_match('#(^|/)\.\.(/|$)#', $key) === 1) {
            return '';
        }
        return $key;
    }

    private function guessMimeByFilename(string $filename): string
    {
        $ext = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
        $map = [
            'pdf' => 'application/pdf',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'bmp' => 'image/bmp',
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            'ogg' => 'video/ogg',
            'mp3' => 'audio/mpeg',
            'm4a' => 'audio/mp4',
            'opus' => 'audio/opus',
            'wav' => 'audio/wav',
            'html' => 'text/html',
            'txt' => 'text/plain',
            'csv' => 'text/csv',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        ];

        return $map[$ext] ?? 'application/octet-stream';
    }

    /**
     * Evita warnings do AWS SDK em ambientes com open_basedir restrito
     * (ex.: tentativa de ler ~/.aws/config fora das pastas permitidas).
     */
    private function prepareAwsRuntimeEnv(): void
    {
        $tmp = rtrim((string) sys_get_temp_dir(), DIRECTORY_SEPARATOR);
        if ($tmp === '') {
            $tmp = '/tmp';
        }
        $this->setEnvIfEmpty('HOME', $tmp);
        $this->setEnvIfEmpty('AWS_CONFIG_FILE', $tmp . '/aws-config');
        $this->setEnvIfEmpty('AWS_SHARED_CREDENTIALS_FILE', $tmp . '/aws-credentials');
        $this->setEnvIfEmpty('AWS_EC2_METADATA_DISABLED', 'true');
    }

    private function setEnvIfEmpty(string $name, string $value): void
    {
        $current = getenv($name);
        if ($current !== false && $current !== '') {
            return;
        }
        if (function_exists('putenv')) {
            @putenv($name . '=' . $value);
        }
        if (!isset($_ENV[$name]) || $_ENV[$name] === '') {
            $_ENV[$name] = $value;
        }
        if (!isset($_SERVER[$name]) || $_SERVER[$name] === '') {
            $_SERVER[$name] = $value;
        }
    }
}

if (!class_exists('MediaStorageService', false) && class_exists(__NAMESPACE__ . '\\MediaStorageService', false)) {
    class_alias(__NAMESPACE__ . '\\MediaStorageService', 'MediaStorageService');
}
