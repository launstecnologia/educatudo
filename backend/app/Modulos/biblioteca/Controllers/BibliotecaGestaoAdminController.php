<?php

namespace App\Modulos\Biblioteca\Controllers;

require_once __DIR__ . '/BibliotecaAdminAjuda.php';

if (!class_exists(__NAMESPACE__ . '\\BibliotecaGestaoAdminController', false)) {
class BibliotecaGestaoAdminController extends \App\Painel\Admin\Controllers\AdminBaseController
{
    use BibliotecaAdminAjuda;

    public function inventario(): void
    {
        if (!$this->pronto('biblioteca_inventario')) {
            return;
        }
        $model = $this->gestao()->model();
        $this->viewWithLayout('admin', 'admin/biblioteca/inventario', $this->dados('Inventário', 'biblioteca_inventario') + [
            'aberto' => $model->inventarioAberto(),
            'sessoes' => $model->listarInventarios(),
        ]);
    }

    public function abrirInventario(): void
    {
        if (!$this->pronto('biblioteca_inventario', 'cadastrar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/inventario');
            return;
        }
        $resultado = $this->gestao()->abrirInventario((string) ($_POST['observacao'] ?? ''), $this->operadorId());
        $destino = !empty($resultado['id']) ? '/admin/biblioteca/inventario/' . $resultado['id'] : '/admin/biblioteca/inventario';
        $this->concluir($resultado, 'Inventário aberto.', $destino);
    }

    public function sessao($id): void
    {
        if (!$this->pronto('biblioteca_inventario')) {
            return;
        }
        $model = $this->gestao()->model();
        $sessao = $model->obterInventario((int) $id);
        if ($sessao === null) {
            $this->setFlashMessage('Inventário não encontrado.', 'error');
            $this->redirect('/admin/biblioteca/inventario');
            return;
        }
        if ($this->barrarOutraBiblioteca($sessao, '/admin/biblioteca/inventario')) {
            return;
        }
        $itens = [];
        foreach ($model->itensInventario((int) $id) as $item) {
            $itens[(int) $item['exemplar_id']] = $item;
        }
        $this->viewWithLayout('admin', 'admin/biblioteca/inventario_sessao', $this->dados('Conferência', 'biblioteca_inventario') + [
            'sessao' => $sessao,
            'exemplares' => $model->listarExemplares(['incluir_baixados' => false], 500, 0),
            'itens' => $itens,
        ]);
    }

    public function salvarItens($id): void
    {
        if (!$this->pronto('biblioteca_inventario', 'alterar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/inventario/' . (int) $id);
            return;
        }
        $this->concluir(
            $this->gestao()->registrarItens(
                (int) $id,
                is_array($_POST['situacao'] ?? null) ? $_POST['situacao'] : [],
                is_array($_POST['localizacao_observada'] ?? null) ? $_POST['localizacao_observada'] : [],
                is_array($_POST['observacao_item'] ?? null) ? $_POST['observacao_item'] : []
            ),
            'Conferência gravada.',
            '/admin/biblioteca/inventario/' . (int) $id
        );
    }

    public function fecharInventario($id): void
    {
        if (!$this->pronto('biblioteca_inventario', 'alterar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/inventario/' . (int) $id);
            return;
        }
        $this->concluir($this->gestao()->fecharInventario((int) $id, $this->operadorId()), 'Inventário fechado.', '/admin/biblioteca/inventario/' . (int) $id);
    }

    public function relatorios(): void
    {
        if (!$this->pronto('biblioteca_relatorios')) {
            return;
        }
        $filtros = $this->filtrosRelatorio();
        $model = $this->gestao()->model();
        $pagina = $this->paginaDe($model->contarEmprestimos($filtros));
        $this->viewWithLayout('admin', 'admin/biblioteca/relatorios', $this->dados('Relatórios', 'biblioteca_relatorios') + [
            'linhas' => $model->listarEmprestimos($filtros, $pagina['per_page'], $pagina['offset']),
            'filtros' => $filtros,
            'pagination' => $pagina,
            'categorias' => $model->categorias(false),
            'turmas' => $model->turmas(),
            'hoje' => date('Y-m-d'),
        ]);
    }

    public function csv(): void
    {
        if (!$this->pronto('biblioteca_relatorios')) {
            return;
        }
        $csv = $this->gestao()->csvEmprestimos($this->filtrosRelatorio());
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="biblioteca-emprestimos.csv"');
        echo $csv;
        exit;
    }

    public function configuracoes(): void
    {
        if (!$this->pronto('biblioteca_configuracoes')) {
            return;
        }
        $this->viewWithLayout('admin', 'admin/biblioteca/configuracoes', $this->dados('Configurações da biblioteca', 'biblioteca_configuracoes') + [
            'config' => $this->gestao()->model()->config(\App\Modulos\Biblioteca\Services\BibliotecaContexto::id()),
        ]);
    }

    public function salvarConfiguracoes(): void
    {
        if (!$this->pronto('biblioteca_configuracoes', 'alterar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/configuracoes');
            return;
        }
        $this->concluir($this->gestao()->salvarConfig($_POST, $this->operadorId()), 'Configurações salvas. Empréstimos já feitos mantêm o prazo original.', '/admin/biblioteca/configuracoes');
    }

    private function filtrosRelatorio(): array
    {
        $situacao = trim((string) ($_GET['situacao'] ?? ''));

        return [
            'q' => $this->termo('q'),
            'status' => in_array($situacao, ['ativo', 'devolvido', 'perdido', 'cancelado'], true) ? $situacao : '',
            'situacao' => $situacao === 'atrasado' ? 'atrasado' : '',
            'categoria_id' => (int) ($_GET['categoria_id'] ?? 0),
            'turma_id' => (int) ($_GET['turma_id'] ?? 0),
            'data_inicio' => $this->dataGet('data_inicio'),
            'data_fim' => $this->dataGet('data_fim'),
            'hoje' => date('Y-m-d'),
        ];
    }

    private function dataGet(string $chave): string
    {
        $valor = trim((string) ($_GET[$chave] ?? ''));

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) ? $valor : '';
    }
}
}
