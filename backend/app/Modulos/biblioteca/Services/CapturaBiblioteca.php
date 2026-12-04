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

    public static function emitir(int $usuario, string $canal, string $modo): ?string
    {
        if (!self::autorizado($usuario, $canal, $modo)) {
            return null;
        }
        $token = bin2hex(random_bytes(24));
        $valor = json_encode(compact('usuario', 'canal', 'modo'), JSON_THROW_ON_ERROR);
        return RedisCache::set(self::chave(0, $token), $valor, 600) ? $token : null;
    }

    public static function acesso(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{48}$/D', $token)) {
            return null;
        }
        $dados = json_decode(RedisCache::get(self::chave(0, $token)) ?? '', true);
        return $dados && self::autorizado($dados['usuario'], $dados['canal'], $dados['modo']) ? $dados : null;
    }

    public static function enviar(int $usuario, string $canal, string $modo, string $codigo, ?array $foto): bool
    {
        if (!self::autorizado($usuario, $canal, $modo)) {
            return false;
        }
        if ($foto && $modo !== 'obra') {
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
        RedisCache::gravarSeAusente($chave . ':modo', $modo, 600);
        if (RedisCache::get($chave . ':modo') !== $modo) {
            return false;
        }
        $slot = $foto ? ':foto' : ':codigo';
        return RedisCache::gravarSeAusente($chave . $slot, json_encode($dados, JSON_THROW_ON_ERROR), 600);
    }

    public static function consultar(int $usuario, string $canal, string $modo): array
    {
        $chave = self::chave($usuario, $canal);
        if (!RedisCache::get($chave)) {
            return ['erro' => 'Conexão expirada. Atualize a página para gerar outro QR Code.'];
        }
        $origem = RedisCache::get($chave . ':modo');
        if (!$origem) {
            return [];
        }
        if ($modo === 'todos') {
            return ['destino' => self::MODOS[$origem][1]];
        }
        if ($modo !== $origem) {
            return ['erro' => 'Leitura destinada a outro formulário.'];
        }
        foreach ([':codigo', ':foto'] as $slot) {
            $item = RedisCache::get($chave . $slot);
            if (!$item || $item === 'recebido' || !RedisCache::gravarSeAusente($chave . $slot . ':entregue', '1', 600)) {
                continue;
            }
            RedisCache::set($chave . $slot, 'recebido', 600);
            $dados = json_decode($item, true);
            $dados['fim'] = $modo !== 'obra' || RedisCache::get($chave . ($slot === ':foto' ? ':codigo' : ':foto')) === 'recebido';
            if ($dados['fim']) {
                RedisCache::delete($chave);
            }
            return $dados;
        }
        return [];
    }
}
