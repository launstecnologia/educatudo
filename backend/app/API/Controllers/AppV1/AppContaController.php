<?php

namespace App\API\Controllers\AppV1;

use App\Modulos\AppEduca\Models\AppEducaLgpdModel;
use App\Modulos\AppEduca\Services\AppEducaContaService;
use App\Modulos\AppEduca\Services\AppEducaLgpdService;
use App\Modulos\AppEduca\Services\AppEducaRespostaApi;
use App\Modulos\AppEduca\Services\AppEducaSessaoService;
use App\Middleware\AppEducaAuthMiddleware;

/** Dados da conta global e exclusão (LGPD). */
class AppContaController extends AppBaseController
{
    public function eu(): void
    {
        $this->executar(function (): void {
            $contas = new AppEducaContaService();
            $lgpd = new AppEducaLgpdService();
            $dados = $contas->serializar($this->conta());
            $exclusao = $lgpd->situacaoExclusao($this->conta());
            $dados['deletion_request'] = $exclusao;
            $dados['consents'] = array_map(static fn (array $c): array => [
                'type' => (string) $c['tipo'],
                'version' => (string) $c['versao'],
                'accepted' => (int) $c['aceito'] === 1,
                'at' => date(DATE_ATOM, strtotime((string) $c['criado_em'])),
            ], (new AppEducaLgpdModel())->consentimentosAtuais($this->contaId()));
            AppEducaRespostaApi::sucesso($dados);
        });
    }

    /** DELETE /me — agenda a exclusão (carência) após confirmar a senha. */
    public function excluir(): void
    {
        $this->executar(function (): void {
            $entrada = $this->entrada();
            $resultado = (new AppEducaLgpdService())->solicitarExclusao(
                $this->conta(),
                (string) ($entrada['password'] ?? $entrada['senha'] ?? ''),
                isset($entrada['reason']) ? (string) $entrada['reason'] : null
            );
            AppEducaRespostaApi::sucesso($resultado, [], 202);
        });
    }

    public function cancelarExclusao(): void
    {
        $this->executar(function (): void {
            $cancelada = (new AppEducaLgpdService())->cancelarExclusao($this->conta());
            AppEducaRespostaApi::sucesso(['cancelled' => $cancelada]);
        });
    }

    /** POST /me/logout-all — encerra as demais sessões. */
    public function sairDeTodos(): void
    {
        $this->executar(function (): void {
            $total = (new AppEducaSessaoService())->revogarTodas($this->contaId(), AppEducaAuthMiddleware::$sessaoId);
            AppEducaRespostaApi::sucesso(['revoked' => $total]);
        });
    }
}
