<?php

namespace App\API\Controllers\AppV1;

use App\Modulos\AppEduca\Services\AppEducaDescobertaEscolaService;
use App\Modulos\AppEduca\Services\AppEducaExcecao;
use App\Modulos\AppEduca\Services\AppEducaRespostaApi;
use App\Modulos\AppEduca\Services\AppEducaVinculoService;

/** Descoberta de escola e vínculos da conta (lista, vincular, desvincular). */
class AppEscolasController extends AppBaseController
{
    /** GET /vinculos (e /schools) — vínculos ativos da conta com os alunos de cada escola. */
    public function vinculos(): void
    {
        $this->executar(function (): void {
            $lista = (new AppEducaVinculoService())->listarDaConta($this->contaId());
            AppEducaRespostaApi::sucesso($lista, ['count' => count($lista)]);
        });
    }

    /** GET /schools/resolve (público) — identidade da escola por código/QR ou convite. */
    public function resolverPublico(): void
    {
        $this->resolverComConta(null);
    }

    /** GET /schools/resolve-auth — mesma descoberta, com rate limit por conta. */
    public function resolver(): void
    {
        $this->resolverComConta($this->contaId());
    }

    private function resolverComConta(?int $contaId): void
    {
        $this->executar(function () use ($contaId): void {
            $descoberta = new AppEducaDescobertaEscolaService();
            $codigo = trim((string) ($_GET['code'] ?? $_GET['codigo'] ?? ''));
            $convite = trim((string) ($_GET['invite'] ?? $_GET['convite'] ?? ''));

            if ($convite !== '') {
                $escola = $descoberta->resolverPorConvite($convite, $contaId);
            } elseif ($codigo !== '') {
                $escola = $descoberta->resolverPorCodigo($codigo, $contaId);
            } else {
                throw new AppEducaExcecao('validation_error', 'Informe o código da escola ou o convite.', 422, ['code' => 'Obrigatório.']);
            }
            AppEducaRespostaApi::sucesso($escola);
        });
    }

    /** POST /schools/link — method=credentials (code+cpf+password) ou method=invite (invite_token). */
    public function vincular(): void
    {
        $this->executar(function (): void {
            $entrada = $this->entrada();
            $servico = new AppEducaVinculoService();
            $metodo = strtolower(trim((string) ($entrada['method'] ?? '')));
            if ($metodo === '') {
                $metodo = isset($entrada['invite_token']) ? 'invite' : 'credentials';
            }

            if ($metodo === 'invite' || $metodo === 'convite') {
                $vinculo = $servico->vincularPorConvite($this->conta(), (string) ($entrada['invite_token'] ?? $entrada['convite'] ?? ''));
            } elseif ($metodo === 'credentials' || $metodo === 'credenciais') {
                $vinculo = $servico->vincularPorCodigo(
                    $this->conta(),
                    (string) ($entrada['code'] ?? $entrada['codigo'] ?? ''),
                    (string) ($entrada['cpf'] ?? ''),
                    (string) ($entrada['password'] ?? $entrada['senha'] ?? '')
                );
            } else {
                throw new AppEducaExcecao('validation_error', 'Método de vínculo inválido.', 422, ['method' => 'Use credentials ou invite.']);
            }
            AppEducaRespostaApi::sucesso(['vinculo' => $vinculo], [], 201);
        });
    }

    /** DELETE /vinculos/{id} — o próprio responsável remove o vínculo. */
    public function desvincular($id): void
    {
        $this->executar(function () use ($id): void {
            (new AppEducaVinculoService())->desvincular($this->contaId(), (string) $id);
            AppEducaRespostaApi::semConteudo();
        });
    }
}
