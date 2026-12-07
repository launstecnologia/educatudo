<?php

namespace App\Modulos\Biblioteca\Controllers;

require_once __DIR__ . '/BibliotecaAdminAjuda.php';

if (!class_exists(__NAMESPACE__ . '\\BibliotecaCirculacaoAdminController', false)) {
class BibliotecaCirculacaoAdminController extends \App\Painel\Admin\Controllers\AdminBaseController
{
    use BibliotecaAdminAjuda;

    public function emprestimos(): void
    {
        if (!$this->pronto('biblioteca_circulacao')) {
            return;
        }
        $this->circulacao()->expirarReservas();
        $situacao = trim((string) ($_GET['situacao'] ?? ''));
        $filtros = [
            'q' => $this->termo('q'),
            'situacao' => $situacao === 'atrasado' ? 'atrasado' : '',
            'status' => in_array($situacao, ['ativo', 'devolvido', 'perdido', 'cancelado'], true) ? $situacao : '',
            'turma_id' => (int) ($_GET['turma_id'] ?? 0),
            'hoje' => date('Y-m-d'),
        ];
        $model = $this->circulacao()->model();
        $pagina = $this->paginaDe($model->contarEmprestimos($filtros));
        $this->viewWithLayout('admin', 'admin/biblioteca/emprestimos', $this->dados('Empréstimos', 'biblioteca_circulacao') + [
            'emprestimos' => $model->listarEmprestimos($filtros, $pagina['per_page'], $pagina['offset']),
            'turmas' => $model->turmas(),
            'filtros' => $filtros,
            'pagination' => $pagina,
            'config' => $model->config(\App\Modulos\Biblioteca\Services\BibliotecaContexto::id()),
            'prazo_sugerido' => $this->circulacao()->sugerirPrevistoPara(),
            'hoje' => date('Y-m-d'),
            'abrir_emprestimo' => !empty($_GET['novo']),
        ]);
    }

    public function buscarLeitoresEmprestimo(): void
    {
        if (!$this->pronto('biblioteca_circulacao')) {
            return;
        }
        $q = $this->termo('q');
        if (mb_strlen($q) < 2) {
            $this->json(['itens' => []]);
            return;
        }
        $model = $this->circulacao()->model();
        $itens = [];
        foreach ($model->buscarPessoas($q) as $pessoa) {
            $tipo = (string) ($pessoa['tipo_referencia'] ?? '');
            $referenciaId = (int) ($pessoa['id'] ?? 0);
            $leitor = $model->obterLeitorPorReferencia($tipo, $referenciaId);
            $itens[] = [
                'tipo_referencia' => $tipo,
                'referencia_id' => $referenciaId,
                'leitor_id' => $leitor !== null ? (int) $leitor['id'] : null,
                'nome' => (string) ($pessoa['nome'] ?? ''),
                'identificador' => (string) ($pessoa['identificador'] ?? ''),
                'turma_nome' => (string) ($pessoa['turma_nome'] ?? ''),
                'serie' => (string) ($pessoa['serie'] ?? ''),
            ];
        }
        $this->json(['itens' => $itens]);
    }

    public function buscarExemplaresEmprestimo(): void
    {
        if (!$this->pronto('biblioteca_circulacao')) {
            return;
        }
        $q = $this->termo('q');
        if (mb_strlen($q) < 1) {
            $this->json(['itens' => []]);
            return;
        }
        $model = $this->circulacao()->model();
        $linhas = $model->listarExemplares(['q' => $q], 20, 0);
        $itens = [];
        foreach ($linhas as $linha) {
            $status = (string) ($linha['status'] ?? '');
            if (!in_array($status, ['disponivel', 'reservado'], true)) {
                continue;
            }
            $itens[] = [
                'id' => (int) ($linha['id'] ?? 0),
                'tombo' => (string) ($linha['tombo'] ?? ''),
                'titulo' => (string) ($linha['obra_titulo'] ?? ''),
                'status' => $status,
                'localizacao' => (string) ($linha['localizacao'] ?? ''),
            ];
            if (count($itens) >= 15) {
                break;
            }
        }
        $this->json(['itens' => $itens]);
    }

    public function retirada(): void
    {
        if (!$this->pronto('biblioteca_circulacao', 'cadastrar') || !$this->pronto('biblioteca_reservas')) {
            return;
        }
        $servico = $this->circulacao();
        $id = (int) ($_GET['reserva'] ?? 0);
        $codigo = '';
        $erro = '';
        $reserva = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$this->csrfOk()) {
                $this->redirect('/admin/biblioteca/retirada');
                return;
            }
            $codigo = strtoupper(trim((string) ($_POST['codigo'] ?? '')));
            if (isset($_POST['confirmar'])) {
                $resultado = $servico->liberarRetirada((int) $_POST['confirmar'], $codigo, $this->operadorId());
                if (!empty($resultado['ok'])) {
                    $this->concluir($resultado, 'Empréstimo registrado. Devolução até ' . date('d/m/Y', strtotime($resultado['previsto_para'])) . '.', '/admin/biblioteca/emprestimos');
                    return;
                }
                $erro = $resultado['erro'];
            } else {
                $modelo = $servico->model();
                $exemplar = $codigo !== '' ? $modelo->exemplarUnicoPorCodigo($codigo) : null;
                if ($exemplar) {
                    $linhas = $modelo->listarReservas(['exemplar_id' => $exemplar, 'status' => 'disponibilizada'], 2, 0);
                    if (count($linhas) === 1 && (!$id || $id === (int) $linhas[0]['id']) && $linhas[0]['expira_em'] >= date('Y-m-d H:i:s')) {
                        $reserva = $linhas[0];
                    }
                }
                if (!$reserva) {
                    $erro = 'Nenhuma reserva pronta corresponde a esta etiqueta. Confira o tombo e o prazo de retirada.';
                }
            }
        }
        $this->viewWithLayout('admin', 'admin/biblioteca/retirada', $this->dados('Liberar retirada', 'biblioteca_reservas') + [
            'reserva' => $reserva, 'codigo' => $codigo, 'erro' => $erro, 'reservaId' => $id,
            'previsto' => $servico->sugerirPrevistoPara(),
        ]);
    }

    public function salvarEmprestimo(): void
    {
        if (!$this->pronto('biblioteca_circulacao', 'cadastrar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/emprestimos');
            return;
        }
        $excecao = !empty($_POST['excecao']);
        if ($excecao && !$this->enforceAdminPermissionKey('biblioteca_circulacao', 'alterar', false)) {
            return;
        }
        $model = $this->circulacao()->model();
        $exemplarId = (int) ($_POST['exemplar_id'] ?? 0);
        $exemplar = $exemplarId > 0 ? $model->obterExemplar($exemplarId) : null;
        if ($exemplar === null) {
            $codigo = strtoupper(trim((string) ($_POST['codigo'] ?? '')));
            $codigoId = $codigo !== '' ? $model->exemplarUnicoPorCodigo($codigo) : null;
            $exemplar = $codigoId ? $model->obterExemplar($codigoId) : null;
        }
        if ($exemplar === null) {
            $this->setFlashMessage('Selecione um exemplar disponível pelo tombo ou pela busca.', 'error');
            $this->redirect('/admin/biblioteca/emprestimos?novo=1');
            return;
        }

        $leitorId = (int) ($_POST['leitor_id'] ?? 0);
        if ($leitorId <= 0) {
            $tipo = (string) ($_POST['tipo_referencia'] ?? '');
            $referenciaId = (int) ($_POST['referencia_id'] ?? 0);
            $vinculo = $this->catalogo()->vincularLeitor($tipo, $referenciaId, $this->operadorId());
            if (empty($vinculo['ok']) || empty($vinculo['id'])) {
                $this->setFlashMessage((string) ($vinculo['erro'] ?? 'Selecione o aluno, professor ou usuário.'), 'error');
                $this->redirect('/admin/biblioteca/emprestimos?novo=1');
                return;
            }
            $leitorId = (int) $vinculo['id'];
        }

        $previsto = trim((string) ($_POST['previsto_para'] ?? ''));
        $resultado = $this->circulacao()->emprestar(
            (int) $exemplar['id'],
            $leitorId,
            $this->operadorId(),
            'admin',
            $excecao,
            trim((string) ($_POST['motivo_excecao'] ?? '')),
            $previsto !== '' ? $previsto : null
        );
        $msg = 'Empréstimo registrado';
        if (!empty($resultado['ok'])) {
            $msg .= ' até ' . date('d/m/Y', strtotime((string) $resultado['previsto_para'])) . ' (' . $resultado['titulo'] . ').';
        }
        $this->concluir($resultado, $msg, empty($resultado['ok']) ? '/admin/biblioteca/emprestimos?novo=1' : '/admin/biblioteca/emprestimos');
    }

    public function renovar($id): void
    {
        if (!$this->pronto('biblioteca_circulacao', 'alterar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/emprestimos');
            return;
        }
        $resultado = $this->circulacao()->renovar((int) $id, $this->operadorId());
        $msg = 'Empréstimo renovado';
        if (!empty($resultado['ok'])) {
            $msg .= ' até ' . date('d/m/Y', strtotime((string) $resultado['previsto_para'])) . '.';
        }
        $this->concluir($resultado, $msg, '/admin/biblioteca/emprestimos');
    }

    public function cancelarEmprestimo($id): void
    {
        if (!$this->pronto('biblioteca_circulacao', 'alterar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/emprestimos');
            return;
        }
        $this->concluir(
            $this->circulacao()->cancelarEmprestimo((int) $id, $this->operadorId(), (string) ($_POST['motivo'] ?? '')),
            'Empréstimo cancelado.',
            '/admin/biblioteca/emprestimos'
        );
    }

    public function devolucoes(): void
    {
        if (!$this->pronto('biblioteca_circulacao')) {
            return;
        }
        $codigo = strtoupper($this->termo('codigo'));
        $model = $this->circulacao()->model();
        $encontrado = null;
        if ($codigo !== '') {
            $exemplar = $model->obterExemplarPorCodigo($codigo);
            if ($exemplar !== null) {
                $encontrado = $model->emprestimoAtivoDoExemplar((int) $exemplar['id']);
                if ($encontrado !== null) {
                    $encontrado = $model->obterEmprestimo((int) $encontrado['id']);
                }
            }
        }
        $this->viewWithLayout('admin', 'admin/biblioteca/devolucoes', $this->dados('Devoluções', 'biblioteca_circulacao') + [
            'codigo' => $codigo,
            'emprestimo' => $encontrado,
            'hoje' => date('Y-m-d'),
        ]);
    }

    public function salvarDevolucao(): void
    {
        if (!$this->pronto('biblioteca_circulacao', 'cadastrar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/devolucoes');
            return;
        }
        $this->concluir(
            $this->circulacao()->devolver(
                (int) ($_POST['emprestimo_id'] ?? 0),
                (string) ($_POST['condicao'] ?? ''),
                trim((string) ($_POST['observacao'] ?? '')),
                $this->operadorId()
            ),
            'Devolução registrada.',
            '/admin/biblioteca/devolucoes'
        );
    }

    public function reservas(): void
    {
        if (!$this->pronto('biblioteca_reservas')) {
            return;
        }
        $this->circulacao()->expirarReservas();
        $filtros = ['q' => $this->termo('q'), 'status' => trim((string) ($_GET['status'] ?? ''))];
        $model = $this->circulacao()->model();
        $this->viewWithLayout('admin', 'admin/biblioteca/reservas', $this->dados('Reservas', 'biblioteca_reservas') + [
            'reservas' => $model->listarReservas($filtros, 50, 0),
            'filtros' => $filtros,
        ]);
    }

    public function salvarReserva(): void
    {
        if (!$this->pronto('biblioteca_reservas', 'cadastrar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/reservas');
            return;
        }
        $resultado = $this->circulacao()->reservar(
            (int) ($_POST['obra_id'] ?? 0),
            (int) ($_POST['leitor_id'] ?? 0),
            $this->operadorId(),
            false
        );
        $msg = 'Reserva registrada.';
        if (!empty($resultado['ok']) && ($resultado['status'] ?? '') === 'disponibilizada') {
            $msg = 'Reserva registrada e exemplar separado para retirada.';
        }
        $this->concluir($resultado, $msg, '/admin/biblioteca/reservas');
    }

    public function cancelarReserva($id): void
    {
        if (!$this->pronto('biblioteca_reservas', 'alterar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/reservas');
            return;
        }
        $this->concluir($this->circulacao()->cancelarReserva((int) $id, $this->operadorId()), 'Reserva cancelada.', '/admin/biblioteca/reservas');
    }

    public function pendencias(): void
    {
        if (!$this->pronto('biblioteca_pendencias')) {
            return;
        }
        $filtros = ['status' => trim((string) ($_GET['status'] ?? 'aberta'))];
        $this->viewWithLayout('admin', 'admin/biblioteca/pendencias', $this->dados('Pendências', 'biblioteca_pendencias') + [
            'pendencias' => $this->circulacao()->model()->listarPendencias($filtros, 50, 0),
            'filtros' => $filtros,
            'hoje' => date('Y-m-d'),
        ]);
    }

    public function regularizar($id): void
    {
        if (!$this->pronto('biblioteca_pendencias', 'alterar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/pendencias');
            return;
        }
        $this->concluir(
            $this->circulacao()->regularizarPendencia(
                (int) $id,
                (string) ($_POST['acao'] ?? ''),
                (string) ($_POST['motivo'] ?? ''),
                $this->operadorId(),
                (string) ($_POST['forma'] ?? '')
            ),
            'Pendência atualizada. O histórico foi mantido.',
            '/admin/biblioteca/pendencias'
        );
    }

    public function recibo($id): void
    {
        if (!$this->pronto('biblioteca_pendencias')) {
            return;
        }
        $pendencia = $this->circulacao()->model()->obterPendencia((int) $id);
        if ($pendencia === null || !in_array($pendencia['status'], ['regularizada', 'isentada'], true)) {
            $this->setFlashMessage('O recibo fica disponível depois da regularização.', 'error');
            $this->redirect('/admin/biblioteca/pendencias');
            return;
        }
        $bibliotecaId = (int) ($pendencia['biblioteca_id'] ?? 0);
        if (!\App\Modulos\Biblioteca\Services\BibliotecaContexto::aceita($bibliotecaId > 0 ? $bibliotecaId : null)) {
            $this->setFlashMessage('Esta pendência pertence a outra biblioteca.', 'error');
            $this->redirect('/admin/biblioteca/pendencias');
            return;
        }
        $leitor = $this->circulacao()->model()->obterLeitor((int) $pendencia['leitor_id']);
        $nome = htmlspecialchars((string) ($leitor['nome'] ?? 'Leitor'), ENT_QUOTES, 'UTF-8');
        $valor = number_format((float) $pendencia['valor'], 2, ',', '.');
        $forma = htmlspecialchars((string) ($pendencia['forma_pagamento'] ?? ''), ENT_QUOTES, 'UTF-8');
        $motivo = htmlspecialchars((string) ($pendencia['motivo'] ?? ''), ENT_QUOTES, 'UTF-8');
        $html = '<html><head><meta charset="UTF-8"></head><body style="font-family:DejaVu Sans,sans-serif">'
            . '<h1>Recibo da biblioteca</h1><p>Leitor: ' . $nome . '</p>'
            . '<p>Valor: R$ ' . $valor . '</p><p>Forma: ' . $forma . '</p><p>' . $motivo . '</p></body></html>';
        $opcoes = new \Dompdf\Options();
        $opcoes->set('isRemoteEnabled', false);
        $pdf = new \Dompdf\Dompdf($opcoes);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A5');
        $pdf->render();
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="recibo-biblioteca.pdf"');
        echo $pdf->output();
        exit;
    }
}
}
