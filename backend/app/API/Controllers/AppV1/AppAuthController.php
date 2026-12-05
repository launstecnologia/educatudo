<?php

namespace App\API\Controllers\AppV1;

use App\Modulos\AppEduca\Services\AppEducaContaService;
use App\Modulos\AppEduca\Services\AppEducaRespostaApi;
use App\Modulos\AppEduca\Services\AppEducaSessaoService;

/** Autenticação da conta global: cadastro, login, refresh, logout, verificação de e-mail e recuperação de senha. */
class AppAuthController extends AppBaseController
{
    public function registrar(): void
    {
        $this->executar(function (): void {
            $entrada = $this->entrada();
            $resultado = (new AppEducaContaService())->registrar($entrada, $this->dispositivoDaEntrada($entrada));
            AppEducaRespostaApi::sucesso($resultado, [], 201);
        });
    }

    public function entrar(): void
    {
        $this->executar(function (): void {
            $entrada = $this->entrada();
            $resultado = (new AppEducaContaService())->login(
                (string) ($entrada['email'] ?? ''),
                (string) ($entrada['password'] ?? $entrada['senha'] ?? ''),
                $this->dispositivoDaEntrada($entrada)
            );
            AppEducaRespostaApi::sucesso($resultado);
        });
    }

    public function renovar(): void
    {
        $this->executar(function (): void {
            $entrada = $this->entrada();
            $refresh = trim((string) ($entrada['refresh_token'] ?? ''));
            $tokens = (new AppEducaSessaoService())->renovar($refresh);
            AppEducaRespostaApi::sucesso($tokens);
        });
    }

    /** Logout pelo refresh token: funciona mesmo com o access token já expirado. Sempre 204. */
    public function sair(): void
    {
        $this->executar(function (): void {
            $entrada = $this->entrada();
            $refresh = trim((string) ($entrada['refresh_token'] ?? ''));
            if ($refresh !== '') {
                (new AppEducaSessaoService())->revogarPorRefresh($refresh);
            }
            AppEducaRespostaApi::semConteudo();
        });
    }

    public function verificarEmail(): void
    {
        $this->executar(function (): void {
            $entrada = $this->entrada();
            (new AppEducaContaService())->verificarEmail((string) ($entrada['email'] ?? ''), (string) ($entrada['code'] ?? $entrada['codigo'] ?? ''));
            AppEducaRespostaApi::sucesso(['email_verified' => true]);
        });
    }

    public function reenviarVerificacao(): void
    {
        $this->executar(function (): void {
            $entrada = $this->entrada();
            (new AppEducaContaService())->reenviarVerificacao((string) ($entrada['email'] ?? ''));
            AppEducaRespostaApi::sucesso(['sent' => true], [], 202);
        });
    }

    public function recuperarSenha(): void
    {
        $this->executar(function (): void {
            $entrada = $this->entrada();
            (new AppEducaContaService())->solicitarRecuperacao((string) ($entrada['email'] ?? ''));
            // Sempre a mesma resposta: não revela se o e-mail existe.
            AppEducaRespostaApi::sucesso(['sent' => true], [], 202);
        });
    }

    public function redefinirSenha(): void
    {
        $this->executar(function (): void {
            $entrada = $this->entrada();
            (new AppEducaContaService())->redefinirSenha(
                (string) ($entrada['email'] ?? ''),
                (string) ($entrada['code'] ?? $entrada['codigo'] ?? ''),
                (string) ($entrada['password'] ?? $entrada['senha'] ?? '')
            );
            AppEducaRespostaApi::sucesso(['password_reset' => true]);
        });
    }

    /**
     * Entrada de quem já é responsável na escola: código/QR + CPF + senha do portal.
     * Cria a conta App Educa se necessário e já vincula a escola.
     */
    public function entrarPelaEscola(): void
    {
        $this->executar(function (): void {
            $entrada = $this->entrada();
            $resultado = (new AppEducaContaService())->entrarPelaEscola(
                $entrada,
                $this->dispositivoDaEntrada($entrada)
            );
            AppEducaRespostaApi::sucesso($resultado);
        });
    }

    /**
     * Entrada pelo convite (QR/link/código): abre sessão + vínculo sem cadastro manual.
     */
    public function entrarPeloConvite(): void
    {
        $this->executar(function (): void {
            $entrada = $this->entrada();
            $resultado = (new AppEducaContaService())->entrarPeloConvite(
                $entrada,
                $this->dispositivoDaEntrada($entrada)
            );
            AppEducaRespostaApi::sucesso($resultado);
        });
    }
}
