<?php

namespace App\Modulos\Biblioteca\Controllers;

use App\Modulos\Biblioteca\Services\BibliotecaCatalogoService;
use App\Modulos\Biblioteca\Services\BibliotecaCirculacaoService;
use App\Modulos\Biblioteca\Services\BibliotecaGestaoService;

trait BibliotecaAdminAjuda
{
    private ?BibliotecaCatalogoService $catalogoServico = null;
    private ?BibliotecaCirculacaoService $circulacaoServico = null;
    private ?BibliotecaGestaoService $gestaoServico = null;

    protected function catalogo(): BibliotecaCatalogoService
    {
        return $this->catalogoServico ??= new BibliotecaCatalogoService();
    }

    protected function circulacao(): BibliotecaCirculacaoService
    {
        return $this->circulacaoServico ??= new BibliotecaCirculacaoService();
    }

    protected function gestao(): BibliotecaGestaoService
    {
        return $this->gestaoServico ??= new BibliotecaGestaoService();
    }

    protected function pronto(string $permissao, string $acao = 'visualizar'): bool
    {
        if (!$this->enforceAdminPermissionKey($permissao, $acao, false)) {
            return false;
        }
        if (!$this->catalogo()->model()->esquemaPronto()) {
            $this->viewWithLayout('admin', 'admin/biblioteca/pendente', $this->dados('Biblioteca', 'biblioteca'));

            return false;
        }

        return true;
    }

    protected function dados(string $titulo, string $pagina): array
    {
        $flash = $this->getFlashMessage();

        return [
            'title' => $titulo . ' - EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => $pagina,
            'csrf_token' => $this->generateCsrfToken(),
            'flash_message' => $flash['message'] ?? '',
            'flash_type' => $flash['type'] ?? 'info',
            'biblioteca_nav' => $pagina,
        ];
    }

    protected function csrfOk(): bool
    {
        if ($this->verifyCsrfToken($_POST['_token'] ?? '')) {
            return true;
        }
        $this->setFlashMessage('Token inválido. Atualize a página e tente de novo.', 'error');

        return false;
    }

    protected function operadorId(): int
    {
        $user = $this->auth->getUser();

        return (int) ($user['id'] ?? 0);
    }

    protected function concluir(array $resultado, string $sucesso, string $destino): void
    {
        if (empty($resultado['ok'])) {
            $this->setFlashMessage((string) ($resultado['erro'] ?? 'Não foi possível concluir.'), 'error');
        } else {
            $this->setFlashMessage($sucesso, 'success');
        }
        $this->redirect($destino);
    }

    protected function paginaDe(int $total, int $porPagina = 20): array
    {
        $totalPages = max(1, (int) ceil($total / $porPagina));
        $page = max(1, min((int) ($_GET['page'] ?? 1), $totalPages));

        return [
            'total' => $total,
            'per_page' => $porPagina,
            'page' => $page,
            'total_pages' => $totalPages,
            'offset' => ($page - 1) * $porPagina,
        ];
    }

    protected function termo(string $chave): string
    {
        return str_replace(['%', '_'], '', trim((string) ($_GET[$chave] ?? $_POST[$chave] ?? '')));
    }
}
