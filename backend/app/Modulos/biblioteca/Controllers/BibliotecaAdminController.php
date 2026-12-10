<?php

namespace App\Modulos\Biblioteca\Controllers;

use App\Core\AdminPermissionMatrix;
use App\Modulos\Biblioteca\Services\BibliotecaClassificacaoService;
use App\Modulos\Biblioteca\Services\BibliotecaContexto;
use App\Modulos\Biblioteca\Services\BibliotecaEscopoService;
use App\Modulos\Biblioteca\Services\BibliotecaSugestaoService;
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
        $model = $this->catalogo()->model();
        $usaClassificacao = $model->temClassificacao();
        $filtros = [
            'q' => $this->termo('q'),
            'categoria_id' => $usaClassificacao ? 0 : (int) ($_GET['categoria_id'] ?? 0),
            'classificacao_id' => $usaClassificacao ? (int) ($_GET['classificacao_id'] ?? 0) : 0,
        ];
        $pagina = $this->paginaDe($model->contarObras($filtros));
        $bibliotecaId = (int) (BibliotecaContexto::id() ?? 0);
        $this->viewWithLayout('admin', 'admin/biblioteca/acervo', $this->dados('Acervo', 'biblioteca_acervo') + [
            'obras' => $model->listarObras($filtros, $pagina['per_page'], $pagina['offset']),
            'categorias' => $usaClassificacao ? [] : $model->categorias(),
            'classificacoes' => $usaClassificacao ? $model->listarClassificacoes($bibliotecaId, false) : [],
            'usa_classificacao' => $usaClassificacao,
            'filtros' => $filtros,
            'pagination' => $pagina,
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
        $modo = (string) ($_POST['modo'] ?? '');
        if ($acao === 'encerrar') {
            CapturaBiblioteca::encerrar($usuario, $canal);
            unset($_SESSION['biblioteca_canal_' . $modo]);
            $this->json(['ok' => true, 'fim' => true]);
            return;
        }
        $this->json(CapturaBiblioteca::consultar($usuario, $canal, $acao === 'receber' ? $modo : 'todos'));
    }

    public function identificar(): void
    {
        if (!$this->pronto('biblioteca_acervo', 'cadastrar') || !$this->csrfOk()) {
            $this->json(['erro' => 'Atualize a página e tente de novo.'], 403);
            return;
        }
        try {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            $modo = (string) ($_POST['modo'] ?? '') === 'ficha' ? 'ficha' : 'capa';
            $servico = new \App\Modulos\Biblioteca\Services\IdentificacaoLivro();
            $this->json($servico->identificar(trim((string) ($_POST['isbn'] ?? '')), $_FILES['foto'] ?? null, $modo));
        } catch (\InvalidArgumentException $e) {
            $this->json(['erro' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            $this->json(['erro' => 'Consulta indisponível. Tente o ISBN ou preencha manualmente.'], 503);
        }
    }

    /** Procura a capa da obra na internet pelo ISBN (Open Library, depois Google Livros). */
    public function capaOnline(): void
    {
        // Serve tanto ao cadastro quanto à edição da obra.
        $permissoes = \App\Core\AdminPermissionMatrix::effectivePermissionsForUser($this->db, $this->auth->getUser() ?? []);
        $acao = \App\Core\AdminPermissionMatrix::can($permissoes, 'biblioteca_acervo', 'alterar') ? 'alterar' : 'cadastrar';
        if (!$this->pronto('biblioteca_acervo', $acao) || !$this->csrfOk()) {
            $this->json(['erro' => 'Atualize a página e tente de novo.'], 403);
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        try {
            $capa = (new \App\Modulos\Biblioteca\Services\BibliotecaCapaOnline())->procurar((string) ($_POST['isbn'] ?? ''));
            $this->json($capa ?? ['erro' => 'Não encontrei a capa na internet. Tire uma foto da capa.'], $capa ? 200 : 404);
        } catch (\Throwable $e) {
            $this->json(['erro' => 'Busca de capa indisponível. Tire uma foto da capa.'], 503);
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
        if ($obra !== null && $this->barrarOutraBiblioteca($obra, '/admin/biblioteca/acervo')) {
            return;
        }
        $usaClassificacao = $model->temClassificacao();
        $bibliotecaId = (int) (BibliotecaContexto::id() ?? 0);
        $atual = 0;
        if (is_array($obra)) {
            if ((int) ($obra['biblioteca_id'] ?? 0) > 0) {
                $bibliotecaId = (int) $obra['biblioteca_id'];
            }
            $atual = (int) ($obra['classificacao_id'] ?? 0);
        }
        $this->viewWithLayout('admin', 'admin/biblioteca/obra_form', $this->dados($obra ? 'Editar obra' : 'Nova obra', 'biblioteca_acervo') + [
            'obra' => $obra,
            'categorias' => $usaClassificacao ? [] : $model->categorias(),
            'classificacoes' => $usaClassificacao
                ? (new BibliotecaClassificacaoService($model))->opcoesParaObra($bibliotecaId, $atual > 0 ? $atual : null)
                : [],
            'usa_classificacao' => $usaClassificacao,
            'usa_ficha' => $model->temFicha(),
            'editoras' => $model->editoras(),
        ]);
    }

    public function sugerir(): void
    {
        header('Cache-Control: no-store');
        $user = $this->auth->getUser() ?: [];
        $permissoes = AdminPermissionMatrix::effectivePermissionsForUser($this->db, $user);
        $pode = AdminPermissionMatrix::can($permissoes, 'biblioteca_acervo', 'cadastrar')
            || AdminPermissionMatrix::can($permissoes, 'biblioteca_acervo', 'alterar');
        if (!$pode || !$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->json(['erro' => 'Atualize a página e tente de novo.'], 403);
            return;
        }
        if (!$this->catalogo()->model()->esquemaPronto()) {
            $this->json(['erro' => 'Biblioteca indisponível.'], 422);
            return;
        }
        (new BibliotecaEscopoService($this->catalogo()->model()))->ligarAdmin($user);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $this->json((new BibliotecaSugestaoService($this->catalogo()->model()))->montar($_POST));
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
        if ($this->barrarOutraBiblioteca($obra, '/admin/biblioteca/acervo')) {
            return;
        }
        $criados = [];
        foreach (explode(',', (string) ($_GET['criados'] ?? '')) as $parte) {
            $exemplarId = (int) $parte;
            if ($exemplarId > 0) {
                $criados[] = $exemplarId;
            }
        }
        $this->viewWithLayout('admin', 'admin/biblioteca/obra', $this->dados($obra['titulo'], 'biblioteca_acervo') + [
            'obra' => $obra,
            'criados' => $criados,
        ]);
    }

    public function desativarObra($id): void
    {
        if (!$this->pronto('biblioteca_acervo', 'alterar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/acervo/' . (int) $id);
            return;
        }
        $this->concluir($this->catalogo()->desativarObra((int) $id, $this->operadorId()), 'Obra desativada.', '/admin/biblioteca/acervo');
    }

    public function salvarExemplaresLote($id): void
    {
        $id = (int) $id;
        if (!$this->pronto('biblioteca_exemplares', 'cadastrar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/acervo/' . $id);
            return;
        }
        $resultado = $this->catalogo()->salvarExemplaresLote($id, $_POST, $this->operadorId());
        if (!empty($resultado['ok'])) {
            $ids = array_map('intval', $resultado['ids'] ?? []);
            $this->setFlashMessage(count($ids) . ' exemplar(es) criado(s).', 'success');
            $this->redirect('/admin/biblioteca/acervo/' . $id . '?criados=' . implode(',', $ids));
            return;
        }
        $this->concluir($resultado, '', '/admin/biblioteca/acervo/' . $id);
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
        if ($exemplar !== null && $this->barrarOutraBiblioteca($exemplar, '/admin/biblioteca/exemplares')) {
            return;
        }
        $this->viewWithLayout('admin', 'admin/biblioteca/exemplar_form', $this->dados($exemplar ? 'Editar exemplar' : 'Novo exemplar', 'biblioteca_exemplares') + [
            'exemplar' => $exemplar,
            'obras' => $model->listarObras([], 500, 0),
            'obra_id' => (int) ($_GET['obra_id'] ?? ($exemplar['obra_id'] ?? 0)),
            'sugestao_tombo' => $exemplar ? '' : $this->catalogo()->sugestaoTombo(),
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
        if (!empty($resultado['ok']) && !empty($resultado['id'])) {
            $this->setFlashMessage('Exemplar salvo.', 'success');
            $this->redirect('/admin/biblioteca/exemplares/' . (int) $resultado['id'] . '/editar');
            return;
        }
        $this->concluir($resultado, 'Exemplar salvo.', $destino);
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
        $filtros = [
            'q' => $this->termo('q'),
            'com_pendencia' => !empty($_GET['com_pendencia']),
            'bloqueados' => !empty($_GET['bloqueados']),
        ];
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
        $bibliotecaId = \App\Modulos\Biblioteca\Services\BibliotecaContexto::id();
        $config = $model->config($bibliotecaId);
        $motivo = \App\Modulos\Biblioteca\Services\BibliotecaRegras::motivoBloqueio(
            (int) ($config['bloquear_atrasados'] ?? 0) === 1,
            $model->temAtraso((int) $id, $hoje, $bibliotecaId),
            $model->liberacaoVigente((int) $id, $bibliotecaId, $hoje),
            $model->suspensaoAte((int) $id, $bibliotecaId, $hoje),
            $hoje
        );
        $this->viewWithLayout('admin', 'admin/biblioteca/leitor', $this->dados($leitor['nome'], 'biblioteca_leitores') + [
            'leitor' => $leitor,
            'emprestimos' => $model->listarEmprestimos(['leitor_id' => (int) $id, 'hoje' => $hoje], 50, 0),
            'reservas' => $model->listarReservas(['leitor_id' => (int) $id], 30, 0),
            'hoje' => $hoje,
            'bloqueio' => $motivo,
        ]);
    }

    public function liberarBloqueio($id): void
    {
        if (!$this->pronto('biblioteca', 'alterar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/leitores/' . (int) $id);
            return;
        }
        $this->concluir(
            $this->circulacao()->liberarBloqueio(
                (int) $id,
                (string) ($_POST['justificativa'] ?? ''),
                (string) ($_POST['modo'] ?? 'hoje'),
                (string) ($_POST['valida_ate'] ?? ''),
                $this->operadorId()
            ),
            'Bloqueio liberado nesta biblioteca.',
            '/admin/biblioteca/leitores/' . (int) $id
        );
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
