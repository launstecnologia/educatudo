<?php

namespace App\Modulos\Biblioteca\Controllers;

use App\Modulos\Biblioteca\Services\BibliotecaContexto;
use App\Modulos\Biblioteca\Services\BibliotecaRegras;

require_once __DIR__ . '/BibliotecaAdminAjuda.php';

if (!class_exists(__NAMESPACE__ . '\\BibliotecaBalcaoAdminController', false)) {
class BibliotecaBalcaoAdminController extends \App\Painel\Admin\Controllers\AdminBaseController
{
    use BibliotecaAdminAjuda;

    public function index(): void
    {
        if (!$this->pronto('biblioteca_circulacao')) {
            return;
        }
        $estado = $this->estado();
        $model = $this->circulacao()->model();
        $leitor = $estado['leitor_id'] > 0 ? $model->obterLeitor($estado['leitor_id']) : null;
        $hoje = date('Y-m-d');
        $bibliotecaId = BibliotecaContexto::id();
        $config = $model->config($bibliotecaId);
        $bloqueio = $leitor ? BibliotecaRegras::motivoBloqueio(
            (int) ($config['bloquear_atrasados'] ?? 0) === 1,
            $model->temAtraso((int) $leitor['id'], $hoje, $bibliotecaId),
            $model->liberacaoVigente((int) $leitor['id'], $bibliotecaId, $hoje),
            $model->suspensaoAte((int) $leitor['id'], $bibliotecaId, $hoje),
            $hoje
        ) : null;
        $saidas = [];
        foreach ($estado['saidas'] as $exemplarId) {
            $exemplar = $model->obterExemplar((int) $exemplarId);
            if ($exemplar !== null) {
                $saidas[] = $exemplar;
            }
        }
        $this->viewWithLayout('admin', 'admin/biblioteca/balcao', $this->dados('Balcão', 'biblioteca_balcao') + [
            'leitor' => $leitor,
            'bloqueio' => $bloqueio,
            'emprestimos' => $leitor ? $model->listarEmprestimos(['leitor_id' => (int) $leitor['id'], 'status' => 'ativo', 'hoje' => $hoje], 20, 0) : [],
            'pendencias' => $leitor ? $model->pendenciasAbertas((int) $leitor['id'], $bibliotecaId) : 0,
            'limite' => $leitor ? BibliotecaRegras::limiteDoPerfil($config, (string) $leitor['tipo_referencia']) : 0,
            'saidas' => $saidas,
            'aviso' => $estado['aviso'],
            'som' => $estado['som'],
            'hoje' => $hoje,
        ]);
        $_SESSION['biblioteca_balcao']['aviso'] = '';
        $_SESSION['biblioteca_balcao']['som'] = '';
    }

    public function ler(): void
    {
        if (!$this->pronto('biblioteca_circulacao', 'cadastrar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/balcao');
            return;
        }
        $codigo = trim((string) ($_POST['codigo'] ?? ''));
        $estado = $this->estado();
        $model = $this->circulacao()->model();
        $exemplar = $codigo !== '' ? $model->obterExemplarPorCodigo($codigo) : null;
        if ($exemplar !== null) {
            $this->lerExemplar($exemplar, $estado);
            $this->redirect('/admin/biblioteca/balcao');
            return;
        }
        $leitor = $this->leitorPorCodigo($codigo);
        if ($leitor === null) {
            $this->guardar($estado, 'Código não encontrado.', 'erro');
        } else {
            $estado['leitor_id'] = (int) $leitor['id'];
            $this->guardar($estado, 'Leitor carregado.', 'ok');
        }
        $this->redirect('/admin/biblioteca/balcao');
    }

    public function confirmar(): void
    {
        if (!$this->pronto('biblioteca_circulacao', 'cadastrar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/balcao');
            return;
        }
        $estado = $this->estado();
        if ($estado['leitor_id'] <= 0 || $estado['saidas'] === []) {
            $this->guardar($estado, 'Leia a carteirinha e os exemplares antes de confirmar.', 'erro');
            $this->redirect('/admin/biblioteca/balcao');
            return;
        }
        $vencimentos = [];
        $erros = [];
        foreach ($estado['saidas'] as $exemplarId) {
            $resultado = $this->circulacao()->emprestar((int) $exemplarId, $estado['leitor_id'], $this->operadorId(), 'admin', false, '');
            if (empty($resultado['ok'])) {
                $erros[] = (string) ($resultado['erro'] ?? 'Não foi possível emprestar.');
                continue;
            }
            $vencimentos[] = (string) ($resultado['tombo'] ?? '') . ' até ' . (string) ($resultado['previsto_para'] ?? '');
        }
        $estado['saidas'] = [];
        $texto = $vencimentos !== [] ? 'Saídas: ' . implode('; ', $vencimentos) : '';
        if ($erros !== []) {
            $texto = trim($texto . ' ' . implode(' ', $erros));
        }
        $this->guardar($estado, $texto !== '' ? $texto : 'Nenhuma saída registrada.', $erros === [] ? 'ok' : 'erro');
        $this->redirect('/admin/biblioteca/balcao');
    }

    /**
     * @param array<string, mixed> $exemplar
     * @param array{leitor_id: int, saidas: list<int>, aviso: string, som: string} $estado
     */
    private function lerExemplar(array $exemplar, array $estado): void
    {
        $model = $this->circulacao()->model();
        $emprestimo = $model->emprestimoAtivoDoExemplar((int) $exemplar['id']);
        $reservaPara = null;
        if ((string) $exemplar['status'] === 'reservado') {
            foreach ($model->filaObra((int) $exemplar['obra_id']) as $reserva) {
                if ($reserva['status'] === 'disponibilizada' && (int) ($reserva['exemplar_id'] ?? 0) === (int) $exemplar['id']) {
                    $reservaPara = (int) $reserva['leitor_id'];
                }
            }
        }
        $decisao = BibliotecaRegras::decidirBalcao(
            (string) $exemplar['status'],
            $estado['leitor_id'] > 0 ? $estado['leitor_id'] : null,
            $emprestimo ? (int) $emprestimo['leitor_id'] : null,
            $reservaPara
        );
        if ($decisao['acao'] === 'devolver' && $emprestimo) {
            $condicao = (string) ($_POST['condicao'] ?? 'bom');
            $resultado = $this->circulacao()->devolver((int) $emprestimo['id'], $condicao !== '' ? $condicao : 'bom', '', $this->operadorId());
            $this->guardar($estado, empty($resultado['ok']) ? (string) $resultado['erro'] : 'Devolvido: ' . $exemplar['tombo'], empty($resultado['ok']) ? 'erro' : 'ok');
            return;
        }
        if ($decisao['acao'] === 'retirar') {
            $resultado = $this->circulacao()->emprestar((int) $exemplar['id'], $estado['leitor_id'], $this->operadorId(), 'admin', false, '');
            $this->guardar($estado, empty($resultado['ok']) ? (string) $resultado['erro'] : 'Reserva retirada: ' . $exemplar['tombo'], empty($resultado['ok']) ? 'erro' : 'ok');
            return;
        }
        if ($decisao['acao'] === 'sair') {
            if (!in_array((int) $exemplar['id'], $estado['saidas'], true)) {
                $estado['saidas'][] = (int) $exemplar['id'];
            }
            $this->guardar($estado, 'Na lista de saída: ' . $exemplar['tombo'], 'ok');
            return;
        }
        $this->guardar($estado, $decisao['erro'] !== '' ? $decisao['erro'] : 'Leitura não aplicada.', 'erro');
    }

    private function leitorPorCodigo(string $codigo): ?array
    {
        if ($codigo === '') {
            return null;
        }
        $db = $this->circulacao()->model()->db();
        $aluno = $db->fetch(
            'SELECT id FROM alunos WHERE ativo = 1 AND (ra = :codigo OR nickname = :codigo) LIMIT 1',
            ['codigo' => $codigo]
        );
        if (is_array($aluno)) {
            return $this->catalogo()->model()->garantirLeitor('aluno', (int) $aluno['id']);
        }
        $professor = $db->fetch(
            'SELECT id FROM professores WHERE ativo = 1 AND codigo_prof = :codigo LIMIT 1',
            ['codigo' => $codigo]
        );
        if (is_array($professor)) {
            return $this->catalogo()->model()->garantirLeitor('professor', (int) $professor['id']);
        }

        return null;
    }

    /**
     * @return array{leitor_id: int, saidas: list<int>, aviso: string, som: string}
     */
    private function estado(): array
    {
        $estado = $_SESSION['biblioteca_balcao'] ?? [];

        return [
            'leitor_id' => (int) ($estado['leitor_id'] ?? 0),
            'saidas' => array_values(array_map('intval', $estado['saidas'] ?? [])),
            'aviso' => (string) ($estado['aviso'] ?? ''),
            'som' => (string) ($estado['som'] ?? ''),
        ];
    }

    /**
     * @param array{leitor_id: int, saidas: list<int>, aviso: string, som: string} $estado
     */
    private function guardar(array $estado, string $aviso, string $som): void
    {
        $estado['aviso'] = $aviso;
        $estado['som'] = $som;
        $_SESSION['biblioteca_balcao'] = $estado;
    }
}
}
