<?php

declare(strict_types=1);

/**
 * Copia para o bucket os arquivos antigos de logo, avatares, fotos de professores e anexos
 * de notificação que ainda estão no disco (storage/files/{escola}/{tipo}/...).
 * Usa o mesmo serviço de mídia da tela (mesma chave: {escola}/{tipo}/{arquivo}).
 * Não apaga nada do disco e pode rodar quantas vezes quiser: pula o que já está no bucket.
 *
 * Uso: php scripts/copiar_midia_por_escola_para_bucket.php [--aplicar]
 *      sem --aplicar só mostra o que faria.
 */

define('BASE_PATH', dirname(__DIR__));
define('ENV_FILE_PATH', BASE_PATH . '/.env');
require BASE_PATH . '/vendor/autoload.php';

use App\Infra\Services\MediaStorageService;

$aplicar = in_array('--aplicar', $argv, true);
$config = require BASE_PATH . '/config/app.php';
$raiz = BASE_PATH . '/storage/files';
$tipos = ['layout' => 'layout', 'avatars' => 'avatars', 'professores' => 'professores', 'notifications' => 'notifications'];

if (!is_dir($raiz)) {
    fwrite(STDOUT, "Sem pasta storage/files: nada a copiar.\n");
    exit(0);
}
if (!(new MediaStorageService($config))->isS3()) {
    fwrite(STDERR, "O bucket não está ligado (MEDIA_STORAGE=s3 e credenciais): parei.\n");
    exit(1);
}

$tot = ['ja_no_bucket' => 0, 'copiados' => 0, 'a_copiar' => 0, 'falhas' => 0];
foreach (scandir($raiz) ?: [] as $escola) {
    if ($escola === '.' || $escola === '..' || !is_dir($raiz . '/' . $escola) || preg_match('/^[a-z0-9_-]+$/i', $escola) !== 1) {
        continue;
    }
    $cfg = $config;
    $cfg['tenant'] = array_merge($cfg['tenant'] ?? [], ['slug' => $escola]);
    $media = new MediaStorageService($cfg);
    foreach ($tipos as $tipo => $pasta) {
        $dir = $raiz . '/' . $escola . '/' . $pasta;
        if (!is_dir($dir)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (!$f->isFile()) {
                continue;
            }
            $chave = substr(str_replace('\\', '/', $f->getPathname()), strlen($dir) + 1);
            if ($media->existeNoBucket($tipo, $chave)) {
                $tot['ja_no_bucket']++;
                continue;
            }
            if (!$aplicar) {
                $tot['a_copiar']++;
                continue;
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f->getPathname()) ?: 'application/octet-stream';
            if ($media->put($tipo, $chave, $f->getPathname(), $mime)) {
                $tot['copiados']++;
            } else {
                $tot['falhas']++;
                fwrite(STDERR, "falhou: {$escola}/{$pasta}/{$chave} | " . ($media->getLastError() ?? '') . "\n");
            }
        }
    }
}
foreach ($tot as $k => $v) {
    fwrite(STDOUT, str_pad($k, 14) . $v . "\n");
}
exit($tot['falhas'] > 0 ? 1 : 0);
