<?php

declare(strict_types=1);

namespace App\Infra\Services;

/**
 * Anexo de notificação (imagem ou vídeo), da secretaria ou do professor.
 * Fonte única: grava pelo MediaStorageService no tipo "notifications" (bucket quando ligado,
 * disco da escola quando não) e devolve a URL estável do /media/serve.
 */
final class AnexoNotificacao
{
    /**
     * @param array{tmp_name?:string,name?:string,size?:int} $arquivo
     * @return array{url:string,nome:string,tamanho:int}
     */
    public static function guardar(array $arquivo, string $prefixoNome, string $extensao, string $mime, ?MediaStorageService $media = null): array
    {
        $extensao = strtolower(preg_replace('/[^a-z0-9]/i', '', $extensao) ?? '');
        if ($extensao === '') {
            throw new \Exception('Extensão de arquivo inválida');
        }
        $nome = $prefixoNome . '_' . time() . '_' . uniqid() . '.' . $extensao;
        $media ??= new MediaStorageService(require dirname(__DIR__, 3) . '/config/app.php');
        if (!$media->put('notifications', $nome, (string) ($arquivo['tmp_name'] ?? ''), $mime)) {
            error_log('AnexoNotificacao: falha ao gravar ' . $nome . ' | ' . ($media->getLastError() ?? ''));
            throw new \Exception('Não foi possível salvar o arquivo enviado.');
        }
        return [
            'url' => self::caminhoRelativo($media->getDisplayUrl('notifications', $nome)),
            'nome' => (string) ($arquivo['name'] ?? $nome),
            'tamanho' => (int) ($arquivo['size'] ?? 0),
        ];
    }

    /** /media/serve?... sem o domínio, como as URLs já gravadas. */
    private static function caminhoRelativo(string $url): string
    {
        $p = strpos($url, '/media/serve');
        return $p === false ? $url : substr($url, $p);
    }
}
