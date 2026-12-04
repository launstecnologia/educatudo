<?php

namespace App\Modulos\Biblioteca\Controllers;

use App\Modulos\Biblioteca\Services\CapturaBiblioteca;

require_once __DIR__ . '/BibliotecaAdminAjuda.php';

if (!class_exists(__NAMESPACE__ . '\\BibliotecaAdminController', false)) {
class BibliotecaAdminController extends \App\Painel\Admin\Controllers\AdminBaseController
{
    use BibliotecaAdminAjuda;

    public function index(): void
    {
        if (!$this->pronto('biblioteca')) {
            return;
        }
        $circ = $this->circulacao();
        $circ->expirarReservas();
        $hoje = date('Y-m-d');
        $inicio = (new \DateTimeImmutable('today'))->modify('-30 days')->format('Y-m-d');
        $model = $this->gestao()->model();
        $this->viewWithLayout('admin', 'admin/biblioteca/dashboard', $this->dados('Biblioteca', 'biblioteca') + [
            'indicadores' => $model->indicadores($hoje, $inicio),
            'movimentacao' => $model->movimentacaoSemana($hoje),
            'movimentos' => $model->ultimasMovimentacoes(8),
            'hoje' => $hoje,
        ]);
    }

    public function acervo(): void
    {
        if (!$this->pronto('biblioteca_acervo')) {
            return;
        }
        $filtros = ['q' => $this->termo('q'), 'categoria_id' => (int) ($_GET['categoria_id'] ?? 0)];
        $model = $this->catalogo()->model();
        $pagina = $this->paginaDe($model->contarObras($filtros));
        $this->viewWithLayout('admin', 'admin/biblioteca/acervo', $this->dados('Acervo', 'biblioteca_acervo') + [
            'obras' => $model->listarObras($filtros, $pagina['per_page'], $pagina['offset']),
            'categorias' => $model->categorias(),
            'filtros' => $filtros,
            'pagination' => $pagina,
        ]);
    }

    public function celular(): void
    {
        $modo = (string) ($_GET['modo'] ?? '');
        $canal = (string) ($_GET['canal'] ?? '');
        if (!CapturaBiblioteca::autorizado($this->operadorId(), $canal, $modo)) {
            $this->setFlashMessage('Use a mesma conta do computador e escaneie um QR Code válido.', 'error');
            $this->redirect('/admin/biblioteca');
            return;
        }
        if (!$this->pronto(CapturaBiblioteca::MODOS[$modo][2], 'cadastrar')) {
            return;
        }
        $this->viewWithLayout('admin', 'admin/biblioteca/celular', $this->dados('Leitor do celular', 'biblioteca') + [
            'modo' => $modo, 'canal' => $canal, 'rotulo' => CapturaBiblioteca::MODOS[$modo][0],
        ]);
    }

    public function captura(): void
    {
        header('Cache-Control: no-store');
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->json(['erro' => 'Sessão expirada. Atualize a página.'], 403);
            return;
        }
        $canal = (string) ($_POST['canal'] ?? '');
        $acao = (string) ($_POST['acao'] ?? '');
        $usuario = $this->operadorId();
        if ($acao === 'enviar') {
            $modo = (string) ($_POST['modo'] ?? '');
            if (!isset(CapturaBiblioteca::MODOS[$modo]) || !$this->pronto(CapturaBiblioteca::MODOS[$modo][2], 'cadastrar')) {
                return;
            }
            $ok = CapturaBiblioteca::enviar($usuario, $canal, $modo, trim((string) ($_POST['codigo'] ?? '')), $_FILES['foto'] ?? null);
            $this->json($ok ? ['ok' => true] : ['erro' => 'Confira a leitura e o computador. Se a conexão expirou, escaneie um novo QR Code.']);
            return;
        }
        $this->json(CapturaBiblioteca::consultar($usuario, $canal, $acao === 'receber' ? (string) ($_POST['modo'] ?? '') : 'todos'));
    }

    public function identificar(): void
    {
        if (!$this->pronto('biblioteca_acervo', 'cadastrar') || !$this->csrfOk()) {
            $this->json(['erro' => 'Atualize a página e tente de novo.'], 403);
            return;
        }
        try {
            $servico = new \App\Modulos\Biblioteca\Services\IdentificacaoLivro();
            $this->json($servico->identificar(trim((string) ($_POST['isbn'] ?? '')), $_FILES['foto'] ?? null));
        } catch (\InvalidArgumentException $e) {
            $this->json(['erro' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            $this->json(['erro' => 'Consulta indisponível. Tente o ISBN ou preencha manualmente.'], 503);
        }
    }

    public function obraForm($id = null): void
    {
        $id = (int) $id;
        if (!$this->pronto('biblioteca_acervo', $id > 0 ? 'alterar' : 'cadastrar')) {
            return;
        }
        $model = $this->catalogo()->model();
        $obra = $id > 0 ? $model->obterObra($id) : null;
        if ($id > 0 && $obra === null) {
            $this->setFlashMessage('Obra não encontrada.', 'error');
            $this->redirect('/admin/biblioteca/acervo');
            return;
        }
        $this->viewWithLayout('admin', 'admin/biblioteca/obra_form', $this->dados($obra ? 'Editar obra' : 'Nova obra', 'biblioteca_acervo') + [
            'obra' => $obra,
            'categorias' => $model->categorias(),
            'editoras' => $model->editoras(),
        ]);
    }

    public function salvarObra($id = null): void
    {
        $id = (int) $id;
        $destino = $id > 0 ? '/admin/biblioteca/acervo/' . $id . '/editar' : '/admin/biblioteca/acervo/nova';
        if (!$this->pronto('biblioteca_acervo', $id > 0 ? 'alterar' : 'cadastrar') || !$this->csrfOk()) {
            if ($this->catalogo()->model()->esquemaPronto()) {
                $this->redirect($destino);
            }
            return;
        }
        $resultado = $this->catalogo()->salvarObra($_POST, $_FILES['capa'] ?? null, $id > 0 ? $id : null, $this->operadorId());
        $this->concluir($resultado, 'Obra salva.', !empty($resultado['id']) ? '/admin/biblioteca/acervo/' . $resultado['id'] : $destino);
    }

    public function obra($id): void
    {
        if (!$this->pronto('biblioteca_acervo')) {
            return;
        }
        $obra = $this->catalogo()->model()->obterObra((int) $id);
        if ($obra === null) {
            $this->setFlashMessage('Obra não encontrada.', 'error');
            $this->redirect('/admin/biblioteca/acervo');
            return;
        }
        $this->viewWithLayout('admin', 'admin/biblioteca/obra', $this->dados($obra['titulo'], 'biblioteca_acervo') + ['obra' => $obra]);
    }

    public function desativarObra($id): void
    {
        if (!$this->pronto('biblioteca_acervo', 'alterar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/acervo/' . (int) $id);
            return;
        }
        $this->concluir($this->catalogo()->desativarObra((int) $id, $this->operadorId()), 'Obra desativada.', '/admin/biblioteca/acervo');
    }

    public function exemplares(): void
    {
        if (!$this->pronto('biblioteca_exemplares')) {
            return;
        }
        $filtros = [
            'q' => $this->termo('q'),
            'status' => trim((string) ($_GET['status'] ?? '')),
            'obra_id' => (int) ($_GET['obra_id'] ?? 0),
        ];
        $model = $this->catalogo()->model();
        $pagina = $this->paginaDe($model->contarExemplares($filtros));
        $this->viewWithLayout('admin', 'admin/biblioteca/exemplares', $this->dados('Exemplares', 'biblioteca_exemplares') + [
            'exemplares' => $model->listarExemplares($filtros, $pagina['per_page'], $pagina['offset']),
            'filtros' => $filtros,
            'pagination' => $pagina,
        ]);
    }

    public function exemplarForm($id = null): void
    {
        $id = (int) $id;
        if (!$this->pronto('biblioteca_exemplares', $id > 0 ? 'alterar' : 'cadastrar')) {
            return;
        }
        $model = $this->catalogo()->model();
        $exemplar = $id > 0 ? $model->obterExemplar($id) : null;
        if ($id > 0 && $exemplar === null) {
            $this->setFlashMessage('Exemplar não encontrado.', 'error');
            $this->redirect('/admin/biblioteca/exemplares');
            return;
        }
        $this->viewWithLayout('admin', 'admin/biblioteca/exemplar_form', $this->dados($exemplar ? 'Editar exemplar' : 'Novo exemplar', 'biblioteca_exemplares') + [
            'exemplar' => $exemplar,
            'obras' => $model->listarObras([], 500, 0),
            'obra_id' => (int) ($_GET['obra_id'] ?? ($exemplar['obra_id'] ?? 0)),
        ]);
    }

    public function salvarExemplar($id = null): void
    {
        $id = (int) $id;
        $destino = $id > 0 ? '/admin/biblioteca/exemplares/' . $id . '/editar' : '/admin/biblioteca/exemplares/novo';
        if (!$this->pronto('biblioteca_exemplares', $id > 0 ? 'alterar' : 'cadastrar') || !$this->csrfOk()) {
            $this->redirect($destino);
            return;
        }
        $resultado = $this->catalogo()->salvarExemplar($_POST, $id > 0 ? $id : null, $this->operadorId());
        $this->concluir($resultado, 'Exemplar salvo.', '/admin/biblioteca/exemplares');
    }

    public function baixarExemplar($id): void
    {
        if (!$this->pronto('biblioteca_exemplares', 'alterar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/exemplares/' . (int) $id . '/editar');
            return;
        }
        $this->concluir(
            $this->catalogo()->baixarExemplar((int) $id, (string) ($_POST['motivo_baixa'] ?? ''), $this->operadorId()),
            'Exemplar baixado.',
            '/admin/biblioteca/exemplares'
        );
    }

    public function leitores(): void
    {
        if (!$this->pronto('biblioteca')) {
            return;
        }
        $filtros = ['q' => $this->termo('q'), 'com_pendencia' => !empty($_GET['com_pendencia'])];
        $pessoa = $this->termo('pessoa');
        $model = $this->catalogo()->model();
        $pagina = $this->paginaDe($model->contarLeitores($filtros));
        $this->viewWithLayout('admin', 'admin/biblioteca/leitores', $this->dados('Leitores', 'biblioteca_leitores') + [
            'leitores' => $model->listarLeitores($filtros, $pagina['per_page'], $pagina['offset']),
            'pessoas' => mb_strlen($pessoa) >= 2 ? $model->buscarPessoas($pessoa) : [],
            'filtros' => $filtros,
            'pagination' => $pagina,
        ]);
    }

    public function buscarPessoas(): void
    {
        if (!$this->pronto('biblioteca')) {
            return;
        }
        $q = $this->termo('q');
        $pessoas = mb_strlen($q) < 2 ? [] : $this->catalogo()->model()->buscarPessoas($q);
        $this->json(['pessoas' => $pessoas]);
    }

    public function salvarLeitor(): void
    {
        if (!$this->pronto('biblioteca', 'cadastrar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/leitores');
            return;
        }
        $resultado = $this->catalogo()->vincularLeitor(
            (string) ($_POST['tipo_referencia'] ?? ''),
            (int) ($_POST['referencia_id'] ?? 0),
            $this->operadorId()
        );
        $destino = !empty($resultado['id']) ? '/admin/biblioteca/leitores/' . $resultado['id'] : '/admin/biblioteca/leitores';
        $this->concluir($resultado, 'Leitor vinculado.', $destino);
    }

    public function leitor($id): void
    {
        if (!$this->pronto('biblioteca')) {
            return;
        }
        $model = $this->catalogo()->model();
        $leitor = $model->obterLeitor((int) $id);
        if ($leitor === null) {
            $this->setFlashMessage('Leitor não encontrado.', 'error');
            $this->redirect('/admin/biblioteca/leitores');
            return;
        }
        $hoje = date('Y-m-d');
        $this->viewWithLayout('admin', 'admin/biblioteca/leitor', $this->dados($leitor['nome'], 'biblioteca_leitores') + [
            'leitor' => $leitor,
            'emprestimos' => $model->listarEmprestimos(['leitor_id' => (int) $id, 'hoje' => $hoje], 50, 0),
            'reservas' => $model->listarReservas(['leitor_id' => (int) $id], 30, 0),
            'hoje' => $hoje,
        ]);
    }

    public function atualizarLeitor($id): void
    {
        if (!$this->pronto('biblioteca', 'alterar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/leitores/' . (int) $id);
            return;
        }
        $ativo = (int) ($_POST['ativo'] ?? 0) === 1 ? 1 : 0;
        $this->catalogo()->model()->definirLeitorAtivo((int) $id, $ativo);
        $this->catalogo()->model()->auditar('leitor', (int) $id, 'ativo', $this->operadorId(), null, ['ativo' => $ativo]);
        $this->setFlashMessage('Leitor atualizado.', 'success');
        $this->redirect('/admin/biblioteca/leitores/' . (int) $id);
    }
}
}
