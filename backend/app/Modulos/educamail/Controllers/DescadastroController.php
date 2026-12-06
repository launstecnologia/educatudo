<?php

namespace App\Modulos\EducaMail\Controllers;

use App\Core\BaseController;
use App\Core\Database;
use App\Core\Logger;
use App\Modulos\EducaMail\Services\AuditoriaService;
use App\Modulos\EducaMail\Services\ControleEscolaService;
use App\Modulos\EducaMail\Services\Contexto;
use App\Modulos\EducaMail\Services\DescadastroService;
use App\Modulos\EducaMail\Suporte\Sanitizador;

/**
 * Descadastro público de campanhas. GET só mostra a confirmação (scanners de link não descadastram);
 * POST aplica — tanto o botão da página quanto o one-click do provedor (RFC 8058). Idempotente.
 */
final class DescadastroController extends BaseController
{
    public function exibir($token): void
    {
        $dados = $this->validar((string) $token);
        $this->pagina($dados === null ? 'invalido' : 'confirmar', $dados, (string) $token);
    }

    public function confirmar($token): void
    {
        $dados = $this->validar((string) $token);
        if ($dados === null) {
            $this->pagina('invalido', null, (string) $token);
            return;
        }
        try {
            $tenant = Database::getInstance()->getPdo();
            $email = DescadastroService::aplicar($tenant, $dados['mensagem'], 'link');
            if ($email !== null) {
                $email = Sanitizador::mascararEmail($email);
                AuditoriaService::escola($tenant, null, 'descadastro', $email . ' (mensagem #' . $dados['mensagem'] . ')');
            }
        } catch (\Throwable $e) {
            Logger::error('EducaMail descadastro: ' . Sanitizador::erro($e->getMessage()), ['tenant' => TENANT_ID], 'general');
            http_response_code(500);
            $this->pagina('erro', $dados, (string) $token);
            return;
        }
        $this->pagina($email === null ? 'invalido' : 'concluido', $dados + ['email' => $email], (string) $token);
    }

    /** @return array{escola:int,mensagem:int}|null */
    private function validar(string $token): ?array
    {
        if (!defined('TENANT_ID') || !TENANT_ID) {
            return null;
        }
        $dados = DescadastroService::validar($token);
        return $dados !== null && $dados['escola'] === (int) TENANT_ID ? $dados : null;
    }

    private function pagina(string $estado, ?array $dados, string $token): void
    {
        if ($estado === 'invalido') {
            http_response_code(404);
        }
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex');
        $nomeEscola = '';
        try {
            $nomeEscola = (new ControleEscolaService(Contexto::masterPdo()))->nomeEscola((int) TENANT_ID);
        } catch (\Throwable) {
        }
        $acao = (defined('URL') ? URL : '') . '/educamail/descadastro/' . rawurlencode($token);
        $email = $dados['email'] ?? null;
        require dirname(__DIR__) . '/Views/publico/descadastro.php';
    }
}
