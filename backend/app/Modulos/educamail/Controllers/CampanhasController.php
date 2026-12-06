<?php

namespace App\Modulos\EducaMail\Controllers;

use App\Modulos\EducaMail\Services\CampanhaService;

/** Campanhas: rascunho, público, prévia, teste, aprovação, agendamento, pausa, cancelamento e relatório. */
final class CampanhasController extends EducaMailBaseController
{
    public function index(): void
    {
        if (!$this->permitido('educamail_campanhas')) {
            return;
        }
        $servico = new CampanhaService($this->ctx());
        $this->render('campanhas/index', 'Campanhas de e-mail', 'campanhas', [
            'campanhas' => $servico->listar($this->pagina(), self::POR_PAGINA),
            'pagination' => $this->paginacao($servico->contar()),
            'pode_cadastrar' => $this->pode('educamail_campanhas', 'cadastrar'),
        ]);
    }

    public function formulario($id = null): void
    {
        if (!$this->permitido('educamail_campanhas', $id ? 'alterar' : 'cadastrar')) {
            return;
        }
        $servico = new CampanhaService($this->ctx());
        $campanha = $id ? $servico->obter((int) $id) : null;
        if ($id && (!$campanha || !in_array($campanha['estado'], ['rascunho', 'aguardando_aprovacao'], true))) {
            $this->flash('error', 'Só rascunhos podem ser editados.');
            $this->redirect('/admin/educamail/campanhas' . ($campanha ? '/' . (int) $id : ''));
            return;
        }
        $this->render('campanhas/formulario', $campanha ? 'Editar campanha' : 'Nova campanha', 'campanhas', [
            'campanha' => $campanha,
            'segmento' => $campanha ? (json_decode((string) $campanha['segmento_json'], true) ?: []) : ['publicos' => ['responsaveis'], 'turmas' => []],
            'turmas' => $servico->turmas(),
        ]);
    }

    public function salvar(): void
    {
        if (!$this->postPermitido('educamail_campanhas', 'cadastrar')) {
            return;
        }
        $id = (int) ($_POST['id'] ?? 0) ?: null;
        $novoId = null;
        $this->executarSemRedirecionar(function () use ($id, &$novoId) {
            $novoId = (new CampanhaService($this->ctx()))->salvar($id, $_POST, $this->usuarioId());
        }, 'Rascunho salvo.');
        $this->redirect($novoId ? '/admin/educamail/campanhas/' . $novoId : ($id ? '/admin/educamail/campanhas/' . $id . '/editar' : '/admin/educamail/campanhas/nova'));
    }

    public function detalhe($id): void
    {
        if (!$this->permitido('educamail_campanhas')) {
            return;
        }
        $servico = new CampanhaService($this->ctx());
        $campanha = $servico->obter((int) $id);
        if (!$campanha) {
            $this->flash('error', 'Campanha não encontrada.');
            $this->redirect('/admin/educamail/campanhas');
            return;
        }
        $previa = null;
        $erroPrevia = null;
        if (in_array($campanha['estado'], ['rascunho', 'aguardando_aprovacao', 'aprovada', 'agendada'], true)) {
            try {
                $previa = $servico->previa((int) $id);
            } catch (\Throwable $e) {
                $erroPrevia = 'Não foi possível calcular o público agora.';
            }
        }
        $this->render('campanhas/detalhe', $campanha['nome'], 'campanhas', [
            'campanha' => $campanha,
            'segmento' => json_decode((string) $campanha['segmento_json'], true) ?: [],
            'previa' => $previa,
            'erro_previa' => $erroPrevia,
            'relatorio' => $servico->relatorio((int) $id),
            'pode_alterar' => $this->pode('educamail_campanhas', 'alterar'),
            'pode_aprovar' => $this->pode('educamail_aprovar', 'alterar'),
            'email_usuario' => (string) (($this->auth->getUser() ?? [])['email'] ?? ''),
        ]);
    }

    public function acao($id): void
    {
        if (!$this->postPermitido('educamail_campanhas')) {
            return;
        }
        $id = (int) $id;
        $servico = new CampanhaService($this->ctx());
        $u = $this->usuarioId();
        $mensagens = [
            'solicitar' => 'Campanha enviada para aprovação.',
            'agendar' => 'Campanha agendada.',
            'pausar' => 'Campanha pausada. Mensagens ainda não enviadas foram retiradas da fila.',
            'retomar' => 'Campanha retomada.',
            'cancelar' => 'Campanha cancelada.',
            'teste' => 'Teste enfileirado. Acompanhe no histórico.',
        ];
        $acao = (string) ($_POST['acao'] ?? '');
        if (!isset($mensagens[$acao])) {
            $this->flash('error', 'Ação inválida.');
            $this->redirect('/admin/educamail/campanhas/' . $id);
            return;
        }
        $this->executar(function () use ($acao, $servico, $id, $u) {
            match ($acao) {
                'solicitar' => $servico->solicitarAprovacao($id, $u),
                'agendar' => $servico->agendar($id, (string) ($_POST['agendada_para'] ?? ''), $u),
                'pausar' => $servico->pausar($id, $u),
                'retomar' => $servico->retomar($id, $u),
                'cancelar' => $servico->cancelar($id, $u),
                'teste' => $servico->enviarTeste($id, (string) (($this->auth->getUser() ?? [])['email'] ?? ''), $u),
            };
        }, $mensagens[$acao], '/admin/educamail/campanhas/' . $id);
    }

    /** Aprovação: quem criou só aprova a própria campanha se for direção (diretor/dev). */
    public function aprovar($id): void
    {
        if (!$this->postPermitido('educamail_aprovar')) {
            return;
        }
        $u = $this->usuarioId();
        $perfil = (string) (($this->auth->getUser() ?? [])['perfil_admin'] ?? '');
        $this->executar(
            fn() => (new CampanhaService($this->ctx()))->aprovar((int) $id, (int) $u, in_array($perfil, ['diretor', 'dev'], true)),
            'Campanha aprovada. Agora ela pode ser agendada.',
            '/admin/educamail/campanhas/' . (int) $id
        );
    }

    private function executarSemRedirecionar(callable $acao, string $sucesso): void
    {
        try {
            $acao();
            $this->flash('success', $sucesso);
        } catch (\InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
        } catch (\Throwable $e) {
            error_log('[EducaMail] campanha: ' . \App\Modulos\EducaMail\Suporte\Sanitizador::erro($e->getMessage()));
            $this->flash('error', 'Não foi possível concluir a ação. Tente novamente.');
        }
    }
}
