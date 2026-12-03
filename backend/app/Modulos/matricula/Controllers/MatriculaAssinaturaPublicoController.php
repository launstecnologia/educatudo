<?php

namespace App\Modulos\Matricula\Controllers;

use App\Modulos\Matricula\Services\MatriculaAssinaturaService;
use App\Modulos\Matricula\Services\MatriculaEsteiraTelasService;

/**
 * Assinatura interna da esteira (termo de reserva / contrato) com código por e-mail.
 * Link /matricula/assinar/{token}, sem login.
 * Passo 1 (assinar): nome + aceite → envia o código. Passo 2 (codigo): digita o código → assina.
 */
if (!class_exists(__NAMESPACE__ . '\\MatriculaAssinaturaPublicoController', false)) {
class MatriculaAssinaturaPublicoController extends \App\Core\BaseController
{
    use MatriculaPublicoRenderizacao;

    private const SESSAO = 'matricula_esteira_assinatura';

    private MatriculaAssinaturaService $assinaturas;

    public function __construct()
    {
        parent::__construct();
        $this->assinaturas = new MatriculaAssinaturaService();
    }

    public function ver(string $token): void
    {
        $dados = $this->carregar($token);
        if ($dados === null) {
            return;
        }
        $t = $this->tokenLimpo($token);
        if (($dados['assinatura']['status'] ?? '') === 'assinado') {
            $this->renderOk($t, $dados);
            return;
        }
        $dados = $this->assinaturas->garantirTermoAtualizado($dados);
        $this->assinaturas->registrarVisualizacao($dados['assinatura'], $this->ipCliente(), $this->userAgentCliente());
        $flash = $this->getFlashMessage();
        $dadosTela = $this->telas()->telaAssinatura($dados, $t);
        $nomeSessao = $this->dadosSessao($t)['nome'] ?? null;
        if ($nomeSessao) {
            $dadosTela['assinante_nome'] = $nomeSessao;
        }
        $this->renderPublico('assinar', $dadosTela + [
            'nomeEscola' => $this->nomeEscola(),
            'csrf_token' => $this->generateCsrfToken(),
            'erro' => is_array($flash) && ($flash['type'] ?? '') === 'error' ? (string) $flash['message'] : null,
        ]);
    }

    public function documento(string $token): void
    {
        $dados = $this->carregar($token);
        if ($dados === null) {
            return;
        }
        $abs = $this->assinaturas->arquivoDaAssinatura($dados['assinatura'], 'documento');
        if ($abs === null) {
            $this->renderErroPublico('Documento não disponível.', 404);
            return;
        }
        $this->enviarPdf($abs, ($dados['assinatura']['tipo'] ?? 'documento') . '.pdf');
    }

    public function manifesto(string $token): void
    {
        $dados = $this->carregar($token);
        if ($dados === null) {
            return;
        }
        if (($dados['assinatura']['status'] ?? '') !== 'assinado') {
            $this->renderErroPublico('Comprovante disponível só após a assinatura.', 404);
            return;
        }
        $abs = $this->assinaturas->arquivoDaAssinatura($dados['assinatura'], 'manifesto');
        if ($abs === null) {
            $this->renderErroPublico('Comprovante não disponível.', 404);
            return;
        }
        $this->enviarPdf($abs, 'comprovante_assinatura.pdf');
    }

    /** GET: tela do código (depois de pedir um). */
    public function codigoForm(string $token): void
    {
        $dados = $this->carregar($token);
        if ($dados === null) {
            return;
        }
        $t = $this->tokenLimpo($token);
        if (($dados['assinatura']['status'] ?? '') === 'assinado') {
            $this->renderOk($t, $dados);
            return;
        }
        $flash = $this->getFlashMessage();
        if ($this->dadosSessao($t) === null) {
            $this->redirect('/matricula/assinar/' . $t);
            return;
        }
        $tipo = is_array($flash) ? (string) ($flash['type'] ?? '') : '';
        $this->renderPublico('assinar_otp', $this->telas()->telaCodigo($dados, $t) + [
            'nomeEscola' => $this->nomeEscola(),
            'csrf_token' => $this->generateCsrfToken(),
            'erro' => $tipo === 'error' ? (string) $flash['message'] : null,
            'aviso' => $tipo === 'success' ? (string) $flash['message'] : null,
        ]);
    }

    /** POST: na 1ª vez recebe nome + aceite; nas seguintes só reenvia o código. */
    public function enviarCodigo(string $token): void
    {
        $t = $this->tokenLimpo($token);
        $base = '/matricula/assinar/' . $t;
        if (!$this->moduloPublicoDisponivel()) {
            $this->renderErroPublico('Assinatura indisponível no momento.', 404);
            return;
        }
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente de novo.', 'error');
            $this->redirect($base);
            return;
        }

        if (array_key_exists('nome_assinante', $_POST)) {
            $nome = mb_substr(trim((string) $_POST['nome_assinante']), 0, 150);
            if (mb_strlen($nome) < 3) {
                $this->setFlashMessage('Digite seu nome completo para assinar.', 'error');
                $this->redirect($base);
                return;
            }
            if (empty($_POST['aceite'])) {
                $this->setFlashMessage('Marque que leu e concorda com o documento.', 'error');
                $this->redirect($base);
                return;
            }
            $_SESSION[self::SESSAO][$t] = ['nome' => $nome, 'aceite' => true];
        } elseif ($this->dadosSessao($t) === null) {
            $this->redirect($base);
            return;
        }

        try {
            $r = $this->assinaturas->enviarOtp($token, $this->ipCliente(), $this->userAgentCliente());
            $this->setFlashMessage($r['mensagem'], 'success');
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        } catch (\Throwable $e) {
            error_log('[MatriculaAssinaturaPublico] enviarCodigo: ' . $e->getMessage());
            $this->setFlashMessage('Não foi possível enviar o código agora.', 'error');
        }
        $this->redirect($base . '/codigo');
    }

    /** POST: confere o código e assina com o nome e o aceite do passo 1. */
    public function confirmar(string $token): void
    {
        $t = $this->tokenLimpo($token);
        $base = '/matricula/assinar/' . $t;
        if (!$this->moduloPublicoDisponivel()) {
            $this->renderErroPublico('Assinatura indisponível no momento.', 404);
            return;
        }
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente de novo.', 'error');
            $this->redirect($base . '/codigo');
            return;
        }
        $sessao = $this->dadosSessao($t) ?? [];
        $nome = (string) ($_POST['assinante_nome'] ?? ($sessao['nome'] ?? ''));
        $aceite = !empty($_POST['aceite']) || !empty($sessao['aceite']);
        if ($nome === '' || !$aceite) {
            $this->setFlashMessage('Confirme seu nome e o aceite antes de digitar o código.', 'error');
            $this->redirect($base);
            return;
        }
        try {
            $this->assinaturas->confirmar(
                $token,
                (string) ($_POST['codigo'] ?? ''),
                $nome,
                $aceite,
                $this->ipCliente(),
                $this->userAgentCliente()
            );
            unset($_SESSION[self::SESSAO][$t]);
            $this->redirect($base);
        } catch (\InvalidArgumentException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect($base . '/codigo');
        } catch (\Throwable $e) {
            error_log('[MatriculaAssinaturaPublico] confirmar: ' . $e->getMessage());
            $this->setFlashMessage('Não foi possível registrar a assinatura agora. Tente novamente.', 'error');
            $this->redirect($base . '/codigo');
        }
    }

    private function carregar(string $token): ?array
    {
        if (!$this->moduloPublicoDisponivel()) {
            $this->renderErroPublico('Assinatura indisponível no momento.', 404);
            return null;
        }
        try {
            return $this->assinaturas->obterPorToken($token);
        } catch (\InvalidArgumentException $e) {
            $this->renderErroPublico($e->getMessage(), 404);
            return null;
        }
    }

    private function renderOk(string $token, array $dados): void
    {
        $this->renderPublico('assinatura_ok', $this->telas()->telaAssinaturaOk($dados, $token) + [
            'nomeEscola' => $this->nomeEscola(),
        ]);
    }

    /** Nome e aceite do passo 1 guardados na sessão do navegador que abriu o link. */
    private function dadosSessao(string $token): ?array
    {
        $d = $_SESSION[self::SESSAO][$token] ?? null;
        return is_array($d) && !empty($d['nome']) ? $d : null;
    }

    private function telas(): MatriculaEsteiraTelasService
    {
        return new MatriculaEsteiraTelasService();
    }

    private function nomeEscola(): string
    {
        return (string) ((new \App\Modulos\Matricula\Services\MatriculaProcessoService())->getEscola()['nome'] ?? '');
    }

    private function tokenLimpo(string $token): string
    {
        return preg_replace('/[^a-f0-9]/', '', strtolower($token)) ?? '';
    }
}
}

if (!class_exists('MatriculaAssinaturaPublicoController', false) && class_exists(__NAMESPACE__ . '\\MatriculaAssinaturaPublicoController', false)) {
    class_alias(__NAMESPACE__ . '\\MatriculaAssinaturaPublicoController', 'MatriculaAssinaturaPublicoController');
}
