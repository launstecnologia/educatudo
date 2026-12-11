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

    // ------------------------------------------------------------------
    // Arquivos guardados por caminho (matrícula, documentos, vida escolar, Censo, exportações...).
    // O banco guarda o caminho relativo de sempre ("storage/enrollments/colag/docs/x.pdf").
    // Com bucket: vai para o bucket na pasta da escola ("colag/enrollments/docs/x.pdf") e o
    // arquivo antigo que ainda está no disco continua sendo lido. Sem bucket: disco, como hoje.
    // ------------------------------------------------------------------

    /** @var array<string,mixed>|null */
    private static ?array $configApp = null;

    /** Serviço com a configuração da aplicação (config/app.php), para quem não recebe $config. */
    public static function doApp(): self
    {
        if (self::$configApp === null) {
            self::$configApp = require dirname(__DIR__, 3) . '/config/app.php';
        }
        return new self(self::$configApp);
    }

    /** Regras caminho → chave no bucket, sempre começando pela escola. */
    private const REGRAS_CAMINHO = [
        '#^enrollments/([a-z0-9_-]+)/(.+)$#i' => '$1/enrollments/$2',
        '#^uploads/documentos-familia/([a-z0-9_-]+)/(.+)$#i' => '$1/documentos-familia/$2',
        '#^uploads/([a-z0-9_-]+)/(vida-escolar|mural|ocorrencias|reunioes)/(.+)$#i' => '$1/$2/$3',
        '#^uploads/leitor-gabarito/([a-z0-9_-]+)/(.+)$#i' => '$1/leitor-gabarito/$2',
        '#^uploads/(school-communications|fique-sabendo|fale-com-a-escola)/([a-z0-9_-]+)/(.+)$#i' => '$2/$1/$3',
        '#^modelos_documentos/([a-z0-9_-]+)/(.+)$#i' => '$1/modelos_documentos/$2',
        '#^files/([a-z0-9_-]+)/(.+)$#i' => '$1/$2',
        '#^exports/([a-z0-9_-]+)/(.+)$#i' => '$1/exports/$2',
        '#^fechamento-apoio/([a-z0-9_-]+)/(.+)$#i' => '$1/fechamento-apoio/$2',
        // Documentos da aula online (a gravação, em jaas_recordings/{aula}, cai na pasta da escola do pedido).
        '#^aulas_online/((?!jaas_recordings/)[a-z0-9_-]+)/(.+)$#i' => '$1/aulas_online/$2',
        '#^tmp/([a-z0-9_-]+)/([a-z0-9_-]+)/(.+)$#i' => '$2/tmp/$1/$3',
    ];

    /**
     * Caminho relativo válido, sem "..", barras normalizadas; '' se inválido.
     * Aceita "storage/..." e os uploads servidos por /uploads ("public/uploads/..."; "uploads/..."
     * vira "public/uploads/..."), que é onde o pedagógico sempre gravou.
     */
    private function normalizarCaminho(string $caminho): string
    {
        $c = ltrim(str_replace('\\', '/', trim($caminho)), '/');
        $c = (string) preg_replace('#/+#', '/', $c);
        $c = (string) preg_replace('#^(\./)+#', '', $c);
        if (str_starts_with($c, 'uploads/')) {
            $c = 'public/' . $c;
        }
        if ($c === '' || str_contains($c, '..') || str_contains($c, "\0")
            || (!str_starts_with($c, 'storage/') && !str_starts_with($c, 'public/uploads/'))) {
            return '';
        }
        return $c;
    }

    /** Chave do bucket para um caminho relativo (pública para o script de cópia e testes). */
    public function chaveDoCaminho(string $caminho): string
    {
        $c = $this->normalizarCaminho($caminho);
        if ($c === '') {
            return '';
        }
        if (str_starts_with($c, 'public/uploads/')) {
            // Uploads antigos do pedagógico não têm a escola no caminho (o disco já era comum a
            // todas): espelho em public-uploads/, para o mesmo arquivo achar a mesma chave em qualquer
            // pedido e no script de cópia. Quem pode ver continua sendo decidido por AcessoArquivoPrivado.
            return 'public-uploads/' . substr($c, strlen('public/uploads/'));
        }
        $resto = substr($c, strlen('storage/'));
        foreach (self::REGRAS_CAMINHO as $re => $troca) {
            if (preg_match($re, $resto) === 1) {
                return (string) preg_replace($re, $troca, $resto);
            }
        }
        return $this->getTenantSlug() . '/disco/' . $resto;
    }

    /** Caminho absoluto no disco (onde o arquivo fica sem bucket, ou ficava antes dele). */
    public function caminhoNoDisco(string $caminho): string
    {
        $c = $this->normalizarCaminho($caminho);
        if ($c === '') {
            return '';
        }
        $base = defined('BASE_PATH') ? rtrim((string) BASE_PATH, '/') : rtrim((string) realpath(__DIR__ . '/../../..'), '/');
        if (!empty($this->config['media']['base_caminhos'])) {
            $base = rtrim((string) $this->config['media']['base_caminhos'], '/');
        }
        return $base . '/' . $c;
    }

    private function discoSeExistir(string $caminho): ?string
    {
        $abs = $this->caminhoNoDisco($caminho);
        return $abs !== '' && is_file($abs) && is_readable($abs) ? $abs : null;
    }

    public function putCaminho(string $caminho, string $origem, ?string $mime = null): bool
    {
        $this->lastError = null;
        $abs = $this->caminhoNoDisco($caminho);
        if ($abs === '' || $origem === '' || !is_file($origem)) {
            $this->lastError = 'Caminho ou arquivo de origem inválido.';
            return false;
        }
        if ($this->useS3) {
            try {
                $this->s3Client->putObject([
                    'Bucket' => $this->bucket,
                    'Key' => $this->chaveDoCaminho($caminho),
                    // Em fluxo: vídeo grande não vai inteiro para a memória.
                    'Body' => fopen($origem, 'rb'),
                    'ContentType' => $mime ?: $this->guessMimeByFilename($caminho),
                ]);
                return true;
            } catch (\Throwable $e) {
                $this->lastError = 'Falha ao gravar no bucket: ' . $e->getMessage();
                error_log('MediaStorageService putCaminho: ' . $e->getMessage() . ' | ' . $caminho);
                return false;
            }
        }
        $dir = dirname($abs);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            $this->lastError = 'Não foi possível criar a pasta no disco.';
            return false;
        }
        $ok = (is_uploaded_file($origem) && @move_uploaded_file($origem, $abs)) || @copy($origem, $abs);
        if (!$ok) {
            $this->lastError = 'Falha ao gravar no disco.';
        }
        return $ok;
    }

    public function putConteudoCaminho(string $caminho, string $conteudo, ?string $mime = null): bool
    {
        $tmp = tempnam(sys_get_temp_dir(), 'cam');
        if ($tmp === false || file_put_contents($tmp, $conteudo) === false) {
            $this->lastError = 'Falha ao preparar o arquivo.';
            return false;
        }
        try {
            return $this->putCaminho($caminho, $tmp, $mime);
        } finally {
            @unlink($tmp);
        }
    }

    public function getContentsCaminho(string $caminho): ?string
    {
        if ($this->normalizarCaminho($caminho) === '') {
            return null;
        }
        if ($this->useS3) {
            try {
                $r = $this->s3Client->getObject(['Bucket' => $this->bucket, 'Key' => $this->chaveDoCaminho($caminho)]);
                $body = $r['Body'] ?? null;
                return $body instanceof \Psr\Http\Message\StreamInterface ? $body->getContents() : (string) $body;
            } catch (\Throwable $e) {
                // Arquivo antigo, ainda só no disco.
            }
        }
        $abs = $this->discoSeExistir($caminho);
        if ($abs === null) {
            return null;
        }
        $c = @file_get_contents($abs);
        return $c === false ? null : $c;
    }

    /**
     * Abre o arquivo para entregar em pedaços (vídeos e PDFs grandes não vão inteiros para a memória).
     *
     * @return array{stream:\Psr\Http\Message\StreamInterface,tamanho:?int}|null
     */
    public function abrirCaminho(string $caminho): ?array
    {
        if ($this->normalizarCaminho($caminho) === '') {
            return null;
        }
        if ($this->useS3) {
            try {
                $r = $this->s3Client->getObject([
                    'Bucket' => $this->bucket,
                    'Key' => $this->chaveDoCaminho($caminho),
                    '@http' => ['stream' => true],
                ]);
                $body = $r['Body'] ?? null;
                if ($body instanceof \Psr\Http\Message\StreamInterface) {
                    $tam = $r['ContentLength'] ?? $body->getSize();
                    return ['stream' => $body, 'tamanho' => $tam !== null ? (int) $tam : null];
                }
            } catch (\Throwable $e) {
                // Arquivo antigo, ainda só no disco.
            }
        }
        $abs = $this->discoSeExistir($caminho);
        $h = $abs !== null ? @fopen($abs, 'rb') : false;
        if ($h === false) {
            return null;
        }
        return ['stream' => \GuzzleHttp\Psr7\Utils::streamFor($h), 'tamanho' => (int) filesize((string) $abs)];
    }

    /** Caminho relativo ("storage/..." ou "public/uploads/...") de um caminho absoluto desta instalação; '' se não for. */
    public function relativoDoAbsoluto(string $absoluto): string
    {
        $abs = $this->resolverPontos(str_replace('\\', '/', $absoluto));
        $base = rtrim($this->resolverPontos(str_replace('\\', '/', dirname($this->caminhoNoDisco('storage/x'), 2))), '/') . '/';
        if (!str_starts_with($abs, $base)) {
            return $this->normalizarCaminho($abs);
        }
        return $this->normalizarCaminho(substr($abs, strlen($base)));
    }

    /** Resolve "." e ".." de um caminho absoluto sem depender de o arquivo existir. */
    private function resolverPontos(string $caminho): string
    {
        $partes = [];
        foreach (explode('/', $caminho) as $p) {
            if ($p === '' || $p === '.') {
                continue;
            }
            if ($p === '..') {
                array_pop($partes);
                continue;
            }
            $partes[] = $p;
        }
        return '/' . implode('/', $partes);
    }

    /**
     * Arquivos de trabalho da fila (IA): quem envia grava no disco e guarda uma cópia no bucket;
     * a fila, em qualquer VM, chama garantirLocalCaminho e recebe o mesmo caminho absoluto.
     */
    public function guardarCopiaDoLocal(string $absoluto, ?string $mime = null): bool
    {
        if (!$this->useS3) {
            return true;
        }
        $rel = $this->relativoDoAbsoluto($absoluto);
        return $rel !== '' && is_file($absoluto) && $this->putCaminho($rel, $absoluto, $mime);
    }

    /** Caminho absoluto no disco, baixando do bucket se este disco ainda não tem o arquivo. */
    public function garantirLocalCaminho(string $caminho): ?string
    {
        $rel = $this->normalizarCaminho($caminho);
        if ($rel === '') {
            $rel = $this->relativoDoAbsoluto($caminho);
        }
        if ($rel === '') {
            return null;
        }
        $abs = $this->caminhoNoDisco($rel);
        if (is_file($abs)) {
            return $abs;
        }
        $conteudo = $this->getContentsCaminho($rel);
        if ($conteudo === null) {
            return null;
        }
        $dir = dirname($abs);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            return null;
        }
        if (@file_put_contents($abs, $conteudo) === false) {
            return null;
        }
        @chmod($abs, 0600);
        return $abs;
    }

    public function existsCaminho(string $caminho): bool
    {
        if ($this->normalizarCaminho($caminho) === '') {
            return false;
        }
        if ($this->useS3 && $this->existeChaveNoBucket($this->chaveDoCaminho($caminho))) {
            return true;
        }
        return $this->discoSeExistir($caminho) !== null;
    }

    /** Só o bucket (para o script de cópia dos antigos). */
    public function existeCaminhoNoBucket(string $caminho): bool
    {
        return $this->useS3 && $this->normalizarCaminho($caminho) !== '' && $this->existeChaveNoBucket($this->chaveDoCaminho($caminho));
    }

    private function existeChaveNoBucket(string $chave): bool
    {
        try {
            $this->s3Client->headObject(['Bucket' => $this->bucket, 'Key' => $chave]);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Apaga do bucket e do disco antigo. */
    public function deleteCaminho(string $caminho): bool
    {
        if ($this->normalizarCaminho($caminho) === '') {
            return false;
        }
        $ok = false;
        if ($this->useS3) {
            try {
                $this->s3Client->deleteObject(['Bucket' => $this->bucket, 'Key' => $this->chaveDoCaminho($caminho)]);
                $ok = true;
            } catch (\Throwable $e) {
                error_log('MediaStorageService deleteCaminho: ' . $e->getMessage());
            }
        }
        $abs = $this->discoSeExistir($caminho);
        if ($abs !== null) {
            $ok = @unlink($abs) || $ok;
        }
        return $ok;
    }

    /**
     * Arquivo local para quem precisa de caminho (hash, dompdf, OCR, zip): o do disco antigo,
     * ou uma cópia temporária baixada do bucket (apagada no fim do request).
     */
    public function arquivoLocalCaminho(string $caminho): ?string
    {
        $abs = $this->discoSeExistir($caminho);
        if ($abs !== null) {
            return $abs;
        }
        if (!$this->useS3) {
            return null;
        }
        $conteudo = $this->getContentsCaminho($caminho);
        if ($conteudo === null) {
            return null;
        }
        $ext = strtolower(pathinfo($caminho, PATHINFO_EXTENSION));
        $tmp = tempnam(sys_get_temp_dir(), 'bkt');
        if ($tmp === false) {
            return null;
        }
        $final = $ext !== '' ? $tmp . '.' . $ext : $tmp;
        if ($final !== $tmp) {
            @rename($tmp, $final);
        }
        if (file_put_contents($final, $conteudo) === false) {
            return null;
        }
        register_shutdown_function(static function () use ($final): void {
            @unlink($final);
        });
        return $final;
    }

    /** Entrega ao navegador (inline ou download). false se não existir. */
    public function streamCaminho(string $caminho, string $nome, ?string $mime = null, bool $inline = true): bool
    {
        $conteudo = $this->getContentsCaminho($caminho);
        if ($conteudo === null) {
            return false;
        }
        if (!headers_sent()) {
            $nomeSeguro = str_replace(['"', "\r", "\n"], '', $nome !== '' ? $nome : basename($caminho));
            header('Content-Type: ' . ($mime ?: $this->guessMimeByFilename($caminho)));
            header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $nomeSeguro . '"');
            header('Content-Length: ' . strlen($conteudo));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, max-age=0, no-store');
        }
        echo $conteudo;
        return true;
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
