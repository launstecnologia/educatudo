<?php

namespace App\Modulos\Biblioteca\Controllers;

use App\Modulos\Biblioteca\Services\BibliotecaClassificacaoService;

require_once __DIR__ . '/BibliotecaAdminAjuda.php';

if (!class_exists(__NAMESPACE__ . '\\BibliotecaClassificacoesAdminController', false)) {
class BibliotecaClassificacoesAdminController extends \App\Painel\Admin\Controllers\AdminBaseController
{
    use BibliotecaAdminAjuda;

    public function index(): void
    {
        if (!$this->pronto('biblioteca_configuracoes')) {
            return;
        }
        $model = $this->catalogo()->model();
        $painel = $this->servico()->painel($this->auth->getUser() ?: []);
        $this->viewWithLayout('admin', 'admin/biblioteca/classificacoes', $this->dados('Classificação', 'biblioteca_classificacoes') + [
            'painel' => $painel,
            'tabela_pronta' => $model->temClassificacao(),
        ]);
    }

    public function salvar(): void
    {
        if (!$this->pronto('biblioteca_configuracoes', 'alterar') || !$this->csrfOk()) {
            if ($this->catalogo()->model()->esquemaPronto()) {
                $this->redirect('/admin/biblioteca/classificacoes');
            }
            return;
        }
        $this->concluir(
            $this->servico()->salvar($_POST, $this->auth->getUser() ?: [], $this->operadorId()),
            'Classificação salva.',
            '/admin/biblioteca/classificacoes'
        );
    }

    public function importar(): void
    {
        if (!$this->pronto('biblioteca_configuracoes', 'alterar') || !$this->csrfOk()) {
            if ($this->catalogo()->model()->esquemaPronto()) {
                $this->redirect('/admin/biblioteca/classificacoes');
            }
            return;
        }
        $this->concluir(
            $this->servico()->importar((string) ($_POST['lista'] ?? ''), $this->auth->getUser() ?: [], $this->operadorId()),
            'Lista importada.',
            '/admin/biblioteca/classificacoes'
        );
    }

    public function ordenar(): void
    {
        if (!$this->pronto('biblioteca_configuracoes', 'alterar') || !$this->csrfOk()) {
            if ($this->catalogo()->model()->esquemaPronto()) {
                $this->redirect('/admin/biblioteca/classificacoes');
            }
            return;
        }
        $mover = explode(':', (string) ($_POST['mover'] ?? ''), 2);
        $this->concluir(
            $this->servico()->mover((string) ($mover[0] ?? ''), (int) ($mover[1] ?? 0), $this->auth->getUser() ?: [], $this->operadorId()),
            'Ordem atualizada.',
            '/admin/biblioteca/classificacoes'
        );
    }

    private function servico(): BibliotecaClassificacaoService
    {
        return new BibliotecaClassificacaoService($this->catalogo()->model());
    }
}
}
