<?php

namespace App\Modulos\EducaMail\Controllers;

use App\Modulos\EducaMail\Services\ControleEscolaService;
use App\Modulos\EducaMail\Services\ModeloService;

/** Modelos versionados: a escola cria versões próprias sobre o padrão da plataforma. */
final class ModelosController extends EducaMailBaseController
{
    public function index(): void
    {
        if (!$this->permitido('educamail_modelos')) {
            return;
        }
        $servico = new ModeloService($this->ctx()->tenant);
        $modelos = [];
        foreach (array_keys(ModeloService::padroes()) as $chave) {
            $modelos[] = $servico->efetivo($chave);
        }
        $this->render('modelos/index', 'Modelos de e-mail', 'modelos', ['modelos' => $modelos]);
    }

    public function editar(): void
    {
        if (!$this->permitido('educamail_modelos')) {
            return;
        }
        $chave = (string) ($_GET['chave'] ?? '');
        if (!isset(ModeloService::padroes()[$chave])) {
            $this->flash('error', 'Modelo não encontrado.');
            $this->redirect('/admin/educamail/modelos');
            return;
        }
        $ctx = $this->ctx();
        $servico = new ModeloService($ctx->tenant);
        $this->render('modelos/editar', 'Editar modelo', 'modelos', [
            'modelo' => $servico->efetivo($chave),
            'versoes' => $servico->versoes($chave),
            'previa' => $servico->previa($chave, (new ControleEscolaService($ctx->master()))->nomeEscola($ctx->escolaId)),
            'pode_alterar' => $this->pode('educamail_modelos', 'cadastrar'),
            'pode_testar' => $this->pode('educamail_modelos', 'alterar'),
            'email_usuario' => (string) (($this->auth->getUser() ?? [])['email'] ?? ''),
        ]);
    }

    public function testar(): void
    {
        if (!$this->postPermitido('educamail_modelos')) {
            return;
        }
        $chave = (string) ($_POST['chave'] ?? '');
        $email = (string) (($this->auth->getUser() ?? [])['email'] ?? '');
        $this->executar(function () use ($chave, $email) {
            if (!isset(ModeloService::padroes()[$chave])) {
                throw new \InvalidArgumentException('Modelo não encontrado.');
            }
            if ($email === '') {
                throw new \InvalidArgumentException('Seu usuário não tem e-mail cadastrado.');
            }
            ModeloService::enviarTeste($this->ctx(), $chave, $email, $this->usuarioId());
            return 'Teste com dados fictícios enviado para a fila, destino ' . $email . '.';
        }, '', '/admin/educamail/modelos/editar?chave=' . rawurlencode($chave));
    }

    public function salvar(): void
    {
        if (!$this->postPermitido('educamail_modelos', 'cadastrar')) {
            return;
        }
        $chave = (string) ($_POST['chave'] ?? '');
        $this->executar(
            fn() => 'Nova versão v' . (new ModeloService($this->ctx()->tenant))->salvar($chave, (string) ($_POST['assunto'] ?? ''), (string) ($_POST['html'] ?? ''), (string) ($_POST['texto'] ?? ''), $this->usuarioId()) . ' ativada.',
            '',
            '/admin/educamail/modelos/editar?chave=' . rawurlencode($chave)
        );
    }

    public function restaurar(): void
    {
        if (!$this->postPermitido('educamail_modelos')) {
            return;
        }
        $chave = (string) ($_POST['chave'] ?? '');
        $this->executar(fn() => (new ModeloService($this->ctx()->tenant))->restaurarPadrao($chave, $this->usuarioId()), 'Modelo padrão da plataforma restaurado.', '/admin/educamail/modelos/editar?chave=' . rawurlencode($chave));
    }
}
