<?php

namespace App\Modulos\EducaConnect\Services;

use App\Infra\Services\MediaStorageService;
use RuntimeException;

final class MidiaService
{
    public const LIMITE = 5242880;
    public const LIMITE_RECEBIDA = 16777216;
    private const TIPOS = [
        'image/png' => 'image',
        'image/jpeg' => 'image',
        'application/pdf' => 'document',
        'audio/mpeg' => 'audio',
        'audio/ogg' => 'audio',
        'audio/webm' => 'audio',
        'audio/mp4' => 'audio',
        'audio/aac' => 'audio',
        'audio/x-m4a' => 'audio',
        // Chrome costuma classificar gravação só de áudio como video/webm
        'video/webm' => 'audio',
        'video/mp4' => 'video',
    ];

    public static function tipo(string $arquivo, int $limite = self::LIMITE, bool $recebida = false): array
    {
        $tamanho = is_file($arquivo) ? filesize($arquivo) : 0;
        if (!$tamanho || $tamanho > $limite) {
            throw new RuntimeException($limite > self::LIMITE ? 'A mídia recebida é grande demais.' : 'O anexo deve ter até 5 MiB.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($arquivo);
        if ($mime === 'audio/x-m4a') {
            $mime = 'audio/mp4';
        }
        $tipos = self::TIPOS;
        if ($recebida) {
            $tipos['image/webp'] = 'image';
            $tipos['image/gif'] = 'image';
        }
        if (!isset($tipos[$mime])) throw new RuntimeException('Formato do anexo não permitido.');
        return [$mime,$tipos[$mime]];
    }

    public static function armazenar(array $config, string $arquivo, int $limite = self::LIMITE, bool $recebida = false): array
    {
        [$mime,$tipo] = self::tipo($arquivo, $limite, $recebida);
        $tamanho = is_file($arquivo) ? (int) filesize($arquivo) : 0;
        if ($tipo !== 'image' && $tamanho > self::LIMITE) {
            throw new RuntimeException('O anexo deve ter até 5 MiB.');
        }
        $slug = defined('TENANT_SLUG') ? (string) TENANT_SLUG : '';
        if (!preg_match('/^[a-zA-Z0-9_-]+$/D',$slug)) throw new RuntimeException('Escola indisponível.');
        $config['tenant']['slug'] = $slug;
        $config['media']['tenant_prefix'] = true;
        $config['media']['local_paths']['ec_privado'] = dirname(__DIR__,4).'/storage/educaconnect/'.$slug;
        $storage = new MediaStorageService($config);
        $chave = bin2hex(random_bytes(24));
        $temporario = tempnam(sys_get_temp_dir(),'ec_');
        try {
            $conteudo = file_get_contents($arquivo);
            if ($conteudo === false || file_put_contents($temporario,IntegracaoMetaService::cifrar($conteudo)) === false ||
                !$storage->put('ec_privado',$chave,$temporario,'application/octet-stream')) throw new RuntimeException('Falha no armazenamento privado.');
        } finally {
            if (is_file($temporario)) unlink($temporario);
        }
        return ['chave'=>$chave,'mime'=>$mime,'tipo'=>$tipo];
    }

    public static function urlAnexo(string $tipo, int $id, string $mime = ''): string
    {
        if ($tipo !== 'audio') {
            return URL . '/admin/educaconnect/anexo?id=' . $id;
        }
        $extensao = 'm4a';
        if ($mime === 'audio/mpeg') {
            $extensao = 'mp3';
        } elseif ($mime === 'audio/aac') {
            $extensao = 'aac';
        }
        return URL . '/admin/educaconnect/anexo/' . $id . '.' . $extensao;
    }

    public static function ler(array $config, string $chave): string
    {
        $slug = (defined('TENANT_SLUG') && TENANT_SLUG !== '' && TENANT_SLUG !== null)
            ? (string) TENANT_SLUG
            : (string) ($config['tenant']['slug'] ?? '');
        if (!preg_match('/^[a-f0-9]{48}$/D', $chave) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $slug)) {
            throw new RuntimeException('Anexo indisponível.');
        }
        $config['tenant']['slug'] = $slug;
        $config['media']['tenant_prefix'] = true;
        $config['media']['local_paths']['ec_privado'] = dirname(__DIR__, 4) . '/storage/educaconnect/' . $slug;
        $valor = (new MediaStorageService($config))->getContents('ec_privado', $chave);
        if (!is_string($valor)) {
            throw new RuntimeException('Anexo indisponível.');
        }
        return IntegracaoMetaService::decifrar($valor);
    }
}
