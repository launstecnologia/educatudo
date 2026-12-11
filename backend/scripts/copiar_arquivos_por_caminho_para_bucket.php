<?php

declare(strict_types=1);

/**
 * Copia para o bucket os arquivos antigos guardados por caminho que ainda estão no disco:
 * matrícula, documentos da família, vida escolar, imagens de modelos de documento, Censo,
 * ZIPs de boletins em lote, apoio à digitação do fechamento e comunicação (mural,
 * ocorrências, reuniões, comunicados, Fique sabendo e Fale com a escola).
 * Usa o mesmo serviço da tela (MediaStorageService::putCaminho), na pasta da escola.
 * Não apaga nada do disco e pode rodar quantas vezes quiser: pula o que já está no bucket.
 *
 * Uso: php scripts/copiar_arquivos_por_caminho_para_bucket.php [--aplicar]
 */

define('BASE_PATH', dirname(__DIR__));
define('ENV_FILE_PATH', BASE_PATH . '/.env');
require BASE_PATH . '/vendor/autoload.php';

use App\Infra\Services\MediaStorageService;

$aplicar = in_array('--aplicar', $argv, true);
$media = MediaStorageService::doApp();
if (!$media->isS3()) {
    fwrite(STDERR, "O bucket não está ligado (MEDIA_STORAGE=s3 e credenciais): parei.\n");
    exit(1);
}

/** Pastas (glob a partir de backend/) que guardam arquivos por caminho. */
$raizes = [
    'storage/enrollments/*',
    'storage/uploads/documentos-familia/*',
    'storage/uploads/*/vida-escolar',
    'storage/modelos_documentos/*',
    'storage/files/*/censo',
    'storage/exports/*',
    'storage/fechamento-apoio/*',
    // Comunicação (grupo 3). Reuniões antigas (storage/uploads/reunioes/{id}) não têm escola
    // no caminho: continuam lidas do disco e não entram aqui.
    'storage/uploads/*/mural',
    'storage/uploads/*/ocorrencias',
    'storage/uploads/*/reunioes',
    'storage/uploads/school-communications/*',
    'storage/uploads/fique-sabendo/*',
    'storage/uploads/fale-com-a-escola/*',
    // Pedagógico (grupo 4): uploads servidos por /uploads (jornadas, minicursos, caderno...),
    // leitor de gabarito e documentos de aula online.
    'public/uploads/*',
    'storage/uploads/leitor-gabarito/*',
    'storage/aulas_online/*',
];

$tot = ['ja_no_bucket' => 0, 'copiados' => 0, 'a_copiar' => 0, 'falhas' => 0];
$porArea = [];
foreach ($raizes as $padrao) {
    foreach (glob(BASE_PATH . '/' . $padrao, GLOB_ONLYDIR) ?: [] as $dir) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (!$f->isFile()) {
                continue;
            }
            $caminho = substr(str_replace('\\', '/', $f->getPathname()), strlen(BASE_PATH) + 1);
            $partes = explode('/', $caminho);
            $area = $partes[0] === 'public' ? 'public/' . ($partes[2] ?? '?')
                : (($partes[1] ?? '?') === 'uploads' ? 'uploads/' . ($partes[2] ?? '?') : ($partes[1] ?? '?'));
            $porArea[$area] = ($porArea[$area] ?? 0) + 1;
            if ($media->existeCaminhoNoBucket($caminho)) {
                $tot['ja_no_bucket']++;
                continue;
            }
            if (!$aplicar) {
                $tot['a_copiar']++;
                continue;
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f->getPathname()) ?: 'application/octet-stream';
            if ($media->putCaminho($caminho, $f->getPathname(), $mime)) {
                $tot['copiados']++;
            } else {
                $tot['falhas']++;
                fwrite(STDERR, "falhou: {$caminho} | " . ($media->getLastError() ?? '') . "\n");
            }
        }
    }
}
foreach ($porArea as $a => $n) {
    fwrite(STDOUT, 'arquivos em ' . str_pad($a, 20) . $n . "\n");
}
foreach ($tot as $k => $v) {
    fwrite(STDOUT, str_pad($k, 14) . $v . "\n");
}
exit($tot['falhas'] > 0 ? 1 : 0);
