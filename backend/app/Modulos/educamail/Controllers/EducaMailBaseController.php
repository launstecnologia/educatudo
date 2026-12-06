<?php

namespace App\Modulos\EducaMail\Controllers;

use App\Core\AdminPermissionMatrix;
use App\Core\FeatureGate;
use App\Core\Logger;
use App\Modulos\EducaMail\Services\Contexto;
use App\Painel\Admin\Controllers\AdminBaseController;

abstract class EducaMailBaseController extends AdminBaseController
{
    protected const POR_PAGINA = 10;

    private ?Contexto $contexto = null;

    protected function permitido(string $chave, string $acao = 'visualizar'): bool
    {
        if (!defined('TENANT_ID') || !TENANT_ID || !FeatureGate::isModuleEnabled('educamail')) {
            http_response_code(403);
            echo 'EducaMail não está habilitado para esta escola.';
            return false;
        }
        return $this->enforceAdminPermissionKey($chave, $acao, false);
    }

    protected function pode(string $chave, string $acao = 'visualizar'): bool
    {
        $permissoes = AdminPermissionMatrix::effectivePermissionsForUser($this->db, $this->auth->getUser() ?? []);
        return AdminPermissionMatrix::can($permissoes, $chave, $acao);
    }

    /** POST: permissão + CSRF. */
    protected function postPermitido(string $chave, string $acao = 'alterar'): bool
    {
        if (!$this->permitido($chave, $acao)) {
            return false;
        }
        if (!$this->verifyCsrfToken((string) ($_POST['_token'] ?? ''))) {
            http_response_code(403);
            echo 'Sessão expirada. Recarregue a página e tente novamente.';
            return false;
        }
        return true;
    }

    protected function ctx(): Contexto
    {
        return $this->contexto ??= Contexto::atual();
    }

    protected function usuarioId(): ?int
    {
        $id = (int) (($this->auth->getUser() ?? [])['id'] ?? 0);
        return $id > 0 ? $id : null;
    }

    protected function flash(string $status, string $mensagem): void
    {
        $_SESSION['educamail_flash'] = ['status' => $status, 'mensagem' => $mensagem];
    }

    /** Executa a ação; erro de validação vira flash, erro inesperado é logado sem detalhes para o usuário. */
    protected function executar(callable $acao, string $sucesso, string $voltar): void
    {
        try {
            $r = $acao();
            if (is_array($r) && isset($r['ok'])) {
                $this->flash($r['ok'] ? 'success' : 'error', (string) ($r['mensagem'] ?? $sucesso));
            } else {
                $this->flash('success', is_string($r) && $r !== '' ? $r : $sucesso);
            }
        } catch (\InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
        } catch (\Throwable $e) {
            Logger::error('EducaMail: ' . \App\Modulos\EducaMail\Suporte\Sanitizador::erro($e->getMessage()), ['tenant' => TENANT_ID], 'general');
            $this->flash('error', 'Não foi possível concluir a ação. Tente novamente ou fale com o suporte.');
        }
        $this->redirect($voltar);
    }

    protected function render(string $view, string $titulo, string $aba, array $dados = []): void
    {
        $flash = $_SESSION['educamail_flash'] ?? null;
        unset($_SESSION['educamail_flash']);
        $this->viewWithLayout('admin', 'admin/educamail/' . $view, $dados + [
            'title' => $titulo . ' — EducaMail',
            'page_title' => $titulo,
            'current_page' => $aba === 'campanhas' ? 'educamail_campanhas' : 'educamail',
            'user' => $this->auth->getUser(),
            'csrf_token' => $this->generateCsrfToken(),
            'em_aba' => $aba,
            'em_flash' => $flash,
            'em_pode' => [
                'configurar' => $this->pode('educamail_configurar'),
                'consultar' => $this->pode('educamail_consultar'),
                'supressoes' => $this->pode('educamail_supressoes'),
                'modelos' => $this->pode('educamail_modelos'),
                'campanhas' => $this->pode('educamail_campanhas'),
            ],
        ]);
    }

    protected function pagina(): int
    {
        return max(1, (int) ($_GET['page'] ?? 1));
    }

    protected function paginacao(int $total): array
    {
        return ['total' => $total, 'per_page' => self::POR_PAGINA, 'page' => $this->pagina(), 'total_pages' => max(1, (int) ceil($total / self::POR_PAGINA))];
    }
}
