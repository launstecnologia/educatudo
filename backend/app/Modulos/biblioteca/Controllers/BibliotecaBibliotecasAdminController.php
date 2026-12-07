<?php

namespace App\Modulos\Biblioteca\Controllers;

use App\Modulos\Biblioteca\Services\BibliotecaEscopoService;
use App\Modulos\Biblioteca\Services\BibliotecaSegmento;

require_once __DIR__ . '/BibliotecaAdminAjuda.php';

if (!class_exists(__NAMESPACE__ . '\\BibliotecaBibliotecasAdminController', false)) {
class BibliotecaBibliotecasAdminController extends \App\Painel\Admin\Controllers\AdminBaseController
{
    use BibliotecaAdminAjuda;

    public function index(): void
    {
        if (!$this->pronto('biblioteca_configuracoes')) {
            return;
        }
        $escopo = $this->escopo();
        $this->viewWithLayout('admin', 'admin/biblioteca/bibliotecas', $this->dados('Bibliotecas', 'biblioteca_configuracoes') + [
            'bibliotecas' => $escopo->bibliotecasDoAdmin($this->auth->getUser(), false),
            'pode_criar' => $escopo->veTodas($this->auth->getUser()),
            'rotulos_segmento' => BibliotecaSegmento::rotulos(),
        ]);
    }

    public function form($id = null): void
    {
        $id = (int) $id;
        if (!$this->pronto('biblioteca_configuracoes', $id > 0 ? 'alterar' : 'cadastrar')) {
            return;
        }
        $escopo = $this->escopo();
        $user = $this->auth->getUser();
        if ($id === 0 && !$escopo->veTodas($user)) {
            $this->setFlashMessage('Só a direção cadastra uma biblioteca nova.', 'error');
            $this->redirect('/admin/biblioteca/bibliotecas');
            return;
        }
        $model = $this->gestao()->model();
        $biblioteca = $id > 0 ? $model->obterBiblioteca($id) : null;
        if ($id > 0 && ($biblioteca === null || !$escopo->podeOperar($user, $id))) {
            $this->setFlashMessage('Biblioteca não encontrada.', 'error');
            $this->redirect('/admin/biblioteca/bibliotecas');
            return;
        }
        $this->viewWithLayout('admin', 'admin/biblioteca/biblioteca_form', $this->dados($biblioteca ? 'Editar biblioteca' : 'Nova biblioteca', 'biblioteca_configuracoes') + [
            'biblioteca' => $biblioteca,
            'unidades' => $model->listarUnidades(),
            'usuarios' => $model->listarUsuariosAdmin(),
            'equipe' => $biblioteca ? $model->equipeIds((int) $biblioteca['id']) : [],
            'segmentos' => BibliotecaSegmento::lista(is_array($biblioteca) ? ($biblioteca['segmentos'] ?? []) : BibliotecaSegmento::CHAVES),
            'rotulos_segmento' => BibliotecaSegmento::rotulos(),
        ]);
    }

    public function salvar($id = null): void
    {
        $id = (int) $id;
        $destino = $id > 0 ? '/admin/biblioteca/bibliotecas/' . $id . '/editar' : '/admin/biblioteca/bibliotecas/nova';
        if (!$this->pronto('biblioteca_configuracoes', $id > 0 ? 'alterar' : 'cadastrar') || !$this->csrfOk()) {
            $this->redirect($destino);
            return;
        }
        $resultado = $this->escopo()->salvar($_POST, $id > 0 ? $id : null, $this->auth->getUser());
        $this->concluir($resultado, 'Biblioteca salva.', '/admin/biblioteca/bibliotecas');
    }

    public function ativa(): void
    {
        if (!$this->pronto('biblioteca', 'visualizar') || !$this->csrfOk()) {
            $this->redirect($this->voltar());
            return;
        }
        $escopo = $this->escopo();
        $user = $this->auth->getUser();
        $ok = $escopo->trocar((int) ($_POST['biblioteca_id'] ?? 0), $escopo->bibliotecasDoAdmin($user, true));
        $this->setFlashMessage($ok ? 'Biblioteca alterada.' : 'Biblioteca indisponível.', $ok ? 'success' : 'error');
        $this->redirect($this->voltar());
    }

    private function escopo(): BibliotecaEscopoService
    {
        return new BibliotecaEscopoService($this->gestao()->model());
    }

    private function voltar(): string
    {
        $path = parse_url((string) ($_POST['voltar'] ?? ''), PHP_URL_PATH);
        if (!is_string($path) || !str_starts_with($path, '/admin/biblioteca')) {
            return '/admin/biblioteca';
        }

        return $path;
    }
}
}
