<?php

namespace App\Modulos\Biblioteca\Services;

use App\Core\RedisCache;

final class CapturaBiblioteca
{
    public const MODOS = [
        'retirada' => ['Liberar retirada', '/retirada', 'biblioteca_circulacao'],
        'obra' => ['Cadastrar por foto ou ISBN', '/acervo/nova', 'biblioteca_acervo'],
        'exemplar' => ['Cadastrar exemplar', '/exemplares/novo', 'biblioteca_exemplares'],
        'emprestimo' => ['Novo empréstimo', '/emprestimos?novo=1', 'biblioteca_circulacao'],
    ];

    private static function chave(int $usuario, string $canal): string
    {
        $escola = defined('TENANT_SLUG') ? TENANT_SLUG : URL;
        return 'biblioteca:captura:' . hash('sha256', $escola . ':' . $usuario . ':' . $canal);
    }

    public static function abrir(int $usuario, string $modo = 'todos'): ?string
    {
        $canal = bin2hex(random_bytes(20));
        return RedisCache::set(self::chave($usuario, $canal), $modo, 600) ? $canal : null;
    }

    public static function autorizado(int $usuario, string $canal, string $modo): bool
    {
        if ($usuario < 1 || !preg_match('/^[a-f0-9]{40}$/D', $canal) || !isset(self::MODOS[$modo])) {
            return false;
        }
        return in_array(RedisCache::get(self::chave($usuario, $canal)), ['todos', $modo], true);
    }

    public static function enviar(int $usuario, string $canal, string $modo, string $codigo, ?array $foto): bool
    {
        if (!self::autorizado($usuario, $canal, $modo)) {
            return false;
        }
        $dados = ['modo' => $modo];
        if ($modo === 'obra' && $foto) {
            $tmp = $foto['tmp_name'] ?? '';
            if (!is_uploaded_file($tmp) || filesize($tmp) > 2097152 || (getimagesize($tmp)[2] ?? 0) !== IMAGETYPE_JPEG) {
                return false;
            }
            $dados['foto'] = base64_encode(file_get_contents($tmp));
        } else {
            if ($codigo === '' || strlen($codigo) > 128 || preg_match('/[[:cntrl:]]/', $codigo)
                || ($modo === 'obra' && !BibliotecaRegras::normalizarIsbn($codigo)['isbn'])) {
                return false;
            }
            $dados['codigo'] = $codigo;
        }
        $chave = self::chave($usuario, $canal);
        return RedisCache::gravarSeAusente($chave . ':leitura', json_encode($dados, JSON_THROW_ON_ERROR), 120);
    }

    public static function consultar(int $usuario, string $canal, string $modo): array
    {
        $chave = self::chave($usuario, $canal);
        if (!RedisCache::get($chave)) {
            return ['erro' => 'Conexão expirada. Atualize a página para gerar outro QR Code.'];
        }
        $item = RedisCache::get($chave . ':leitura');
        if (!$item) {
            return [];
        }
        $dados = json_decode($item, true);
        if ($modo === 'todos') {
            return ['destino' => self::MODOS[$dados['modo']][1]];
        }
        if ($modo !== $dados['modo']) {
            return ['erro' => 'O código pertence a outro formulário. Escaneie o QR Code desta tela.'];
        }
        if (!RedisCache::delete($chave . ':leitura')) {
            return [];
        }
        RedisCache::delete($chave);
        return $dados;
    }
}
