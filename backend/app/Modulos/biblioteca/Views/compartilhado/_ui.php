<?php

require_once dirname(__DIR__, 2) . '/Services/BibliotecaRegras.php';

use App\Modulos\Biblioteca\Services\BibliotecaRegras;

if (!function_exists('biblioteca_h')) {
    function biblioteca_h($valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }

    /** URL pública da capa salva da obra ('' quando não há capa). */
    function biblioteca_capa_url(array $obra): string
    {
        $capa = (string) ($obra['capa'] ?? '');
        if ($capa === '') {
            return '';
        }

        return (defined('URL') ? URL : '') . (str_starts_with($capa, '/uploads/')
            ? $capa : '/media/serve?type=biblioteca&key=' . rawurlencode($capa));
    }

    function biblioteca_miniatura(array $obra): string
    {
        $url = biblioteca_capa_url($obra);
        if ($url === '') {
            return '<span aria-hidden="true" class="inline-flex items-center justify-center rounded bg-blue-50 text-blue-900" style="width:42px;height:60px">📘</span>';
        }
        return '<img src="' . biblioteca_h($url) . '" alt="" loading="lazy" width="42" height="60" class="rounded object-cover" style="width:42px;height:60px">';
    }

    function biblioteca_cor_bolinha(string $hex, string $nome = ''): string
    {
        $hex = strtoupper(trim($hex));
        if (!preg_match('/^#[0-9A-F]{6}$/', $hex)) {
            return '';
        }

        return '<span class="inline-block h-3 w-3 shrink-0 rounded-full border border-black/10 align-middle" style="background-color:' . biblioteca_h($hex) . '" title="' . biblioteca_h($nome) . '" aria-hidden="true"></span>';
    }

    function biblioteca_data($valor): string
    {
        $texto = trim((string) $valor);
        if ($texto === '') {
            return '—';
        }
        $ts = strtotime($texto);

        return $ts ? date('d/m/Y', $ts) : biblioteca_h($texto);
    }

    function biblioteca_badge(string $status, string $hoje = '', string $previsto = ''): string
    {
        $atrasado = $status === 'ativo' && $previsto !== '' && $hoje !== '' && $previsto < $hoje;
        $rotulo = $atrasado ? 'Atrasado' : BibliotecaRegras::rotulo($status);
        $cores = [
            'disponivel' => 'bg-green-100 text-green-800',
            'emprestado' => 'bg-blue-100 text-blue-800',
            'reservado' => 'bg-amber-100 text-amber-800',
            'ativo' => 'bg-blue-100 text-blue-800',
            'devolvido' => 'bg-gray-100 text-gray-700',
            'aguardando' => 'bg-amber-100 text-amber-800',
            'disponibilizada' => 'bg-green-100 text-green-800',
            'aberta' => 'bg-red-100 text-red-800',
        ];
        $classe = $atrasado ? 'bg-red-100 text-red-800' : ($cores[$status] ?? 'bg-gray-100 text-gray-700');

        return '<span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium ' . $classe . '">' . biblioteca_h($rotulo) . '</span>';
    }

    function biblioteca_paginas(array $pagination, array $filtros = []): void
    {
        $total = (int) ($pagination['total_pages'] ?? 1);
        $page = (int) ($pagination['page'] ?? 1);
        if ($total <= 1) {
            return;
        }
        $path = strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?') ?: '';
        echo '<div class="mt-4 flex items-center justify-between text-sm text-gray-600">';
        echo '<span>' . (int) ($pagination['total'] ?? 0) . ' registro(s)</span><div class="flex gap-2">';
        if ($page > 1) {
            $filtros['page'] = $page - 1;
            echo '<a class="px-3 py-1 rounded border" href="' . biblioteca_h($path . '?' . http_build_query($filtros)) . '">Anterior</a>';
        }
        if ($page < $total) {
            $filtros['page'] = $page + 1;
            echo '<a class="px-3 py-1 rounded border" href="' . biblioteca_h($path . '?' . http_build_query($filtros)) . '">Próxima</a>';
        }
        echo '</div></div>';
    }

    /**
     * Trilha da biblioteca. "Início" é acrescentado pelo helper do admin.
     *
     * @return list<array{rotulo: string, url?: string|null}>
     */
    function biblioteca_trilha(string $tituloPagina = ''): array
    {
        $titulo = trim($tituloPagina);
        $caminho = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $caminho = is_string($caminho) ? '/' . trim($caminho, '/') : '';
        $base = '';
        if (defined('URL')) {
            $basePath = parse_url((string) URL, PHP_URL_PATH);
            $base = is_string($basePath) ? rtrim($basePath, '/') : '';
        }
        if ($base !== '' && str_starts_with($caminho, $base)) {
            $caminho = '/' . trim(substr($caminho, strlen($base)), '/');
        }

        $secoes = [
            '/admin/biblioteca/acervo' => 'Acervo',
            '/admin/biblioteca/exemplares' => 'Exemplares',
            '/admin/biblioteca/etiquetas' => 'Etiquetas',
            '/admin/biblioteca/leitores' => 'Leitores',
            '/admin/biblioteca/emprestimos' => 'Empréstimos',
            '/admin/biblioteca/balcao' => 'Balcão',
            '/admin/biblioteca/devolucoes' => 'Devoluções',
            '/admin/biblioteca/reservas' => 'Reservas',
            '/admin/biblioteca/pendencias' => 'Pendências',
            '/admin/biblioteca/inventario' => 'Inventário',
            '/admin/biblioteca/relatorios' => 'Relatórios',
            '/admin/biblioteca/configuracoes' => 'Configurações',
            '/admin/biblioteca/bibliotecas' => 'Bibliotecas',
            '/admin/biblioteca/classificacoes' => 'Classificação',
        ];
        $itens = [
            ['rotulo' => 'Biblioteca', 'url' => '/admin/biblioteca'],
        ];
        $secao = null;
        $prefixo = '';
        foreach ($secoes as $caminhoSecao => $rotulo) {
            if ($caminho === $caminhoSecao || str_starts_with($caminho, $caminhoSecao . '/')) {
                if (strlen($caminhoSecao) > strlen($prefixo)) {
                    $prefixo = $caminhoSecao;
                    $secao = $rotulo;
                }
            }
        }
        if ($secao === null) {
            return $itens;
        }

        $naRaiz = $caminho === $prefixo;
        $itens[] = [
            'rotulo' => $secao,
            'url' => $naRaiz ? null : $prefixo,
        ];
        if (!$naRaiz && $titulo !== '' && strcasecmp($titulo, $secao) !== 0 && strcasecmp($titulo, 'Biblioteca') !== 0) {
            $itens[] = ['rotulo' => $titulo];
        }

        return $itens;
    }
}
