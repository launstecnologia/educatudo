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
        'devolucao' => ['Devolução', '/devolucoes', 'biblioteca_devolucoes'],
        'balcao' => ['Balcão', '/balcao', 'biblioteca_balcao'],
        'inventario' => ['Inventário', '/inventario', 'biblioteca_inventario'],
    ];

    public const CONTINUOS = ['exemplar', 'devolucao', 'balcao', 'inventario'];

    public static function continuo(string $modo): bool
    {
        return in_array($modo, self::CONTINUOS, true);
    }

    private static function chave(int $usuario, string $canal): string
    {
        $escola = defined('TENANT_SLUG') ? TENANT_SLUG : URL;
        return 'biblioteca:captura:' . hash('sha256', $escola . ':' . $usuario . ':' . $canal);
    }

    public static function abrir(int $usuario, string $modo = 'todos'): ?string
    {
        $canal = bin2hex(random_bytes(20));
        $ttl = self::continuo($modo) ? 1800 : 600;

        return RedisCache::set(self::chave($usuario, $canal), $modo, $ttl) ? $canal : null;
    }

    public static function encerrar(int $usuario, string $canal): void
    {
        if (!preg_match('/^[a-f0-9]{40}$/D', $canal)) {
            return;
        }
        $chave = self::chave($usuario, $canal);
        foreach (['', ':modo', ':fila', ':codigo', ':foto', ':ficha', ':codigo:entregue', ':foto:entregue', ':ficha:entregue'] as $sufixo) {
            RedisCache::delete($chave . $sufixo);
        }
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

    public static function enviar(int $usuario, string $canal, string $modo, string $codigo, ?array $foto, string $tipo = ''): bool
    {
        if (!self::autorizado($usuario, $canal, $modo)) {
            return false;
        }
        if ($foto && $modo !== 'obra') {
            return false;
        }
        $ficha = $tipo === 'ficha';
        $dados = ['modo' => $modo];
        if ($ficha) {
            $dados['tipo'] = 'ficha';
        }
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
        if (self::continuo($modo) && isset($dados['codigo'])) {
            $fila = json_decode((string) (RedisCache::get($chave . ':fila') ?: '[]'), true);
            if (!is_array($fila)) {
                $fila = [];
            }
            if (count($fila) >= 40) {
                return false;
            }
            $fila[] = $dados['codigo'];
            RedisCache::set($chave . ':fila', json_encode(array_values($fila), JSON_THROW_ON_ERROR), 1800);
            RedisCache::set($chave, $modo, 1800);
            RedisCache::set($chave . ':modo', $modo, 1800);

            return true;
        }
        RedisCache::gravarSeAusente($chave . ':modo', $modo, 600);
        if (RedisCache::get($chave . ':modo') !== $modo) {
            return false;
        }
        $slot = $foto ? ($ficha ? ':ficha' : ':foto') : ':codigo';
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
        if (self::continuo($modo)) {
            $fila = json_decode((string) (RedisCache::get($chave . ':fila') ?: '[]'), true);
            if (!is_array($fila) || $fila === []) {
                return [];
            }
            $codigo = (string) array_shift($fila);
            RedisCache::set($chave . ':fila', json_encode(array_values($fila), JSON_THROW_ON_ERROR), 1800);

            return ['modo' => $modo, 'codigo' => $codigo, 'fim' => false];
        }
        foreach ([':codigo', ':foto', ':ficha'] as $slot) {
            $item = RedisCache::get($chave . $slot);
            if (!$item || $item === 'recebido' || !RedisCache::gravarSeAusente($chave . $slot . ':entregue', '1', 600)) {
                continue;
            }
            RedisCache::set($chave . $slot, 'recebido', 600);
            $dados = json_decode($item, true);
            if (!is_array($dados)) {
                continue;
            }
            if ($slot === ':ficha') {
                $dados['fim'] = false;
                $dados['tipo'] = 'ficha';
            } else {
                $dados['fim'] = $modo !== 'obra' || RedisCache::get($chave . ($slot === ':foto' ? ':codigo' : ':foto')) === 'recebido';
            }
            if ($dados['fim']) {
                RedisCache::delete($chave);
            }
            return $dados;
        }
        return [];
    }
}
