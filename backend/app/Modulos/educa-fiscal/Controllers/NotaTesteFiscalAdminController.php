<?php

namespace App\Modulos\EducaFiscal\Controllers;

use App\Core\AdminPermissionMatrix;
use App\Core\FeatureGate;
use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\ClienteFocus;
use App\Modulos\EducaFiscal\Infra\TransporteCurlFocus;
use App\Modulos\EducaFiscal\Repositorios\ArmazenamentoIntencaoPdo;
use App\Modulos\EducaFiscal\Repositorios\EmpresaFiscalPdo;
use App\Modulos\EducaFiscal\Repositorios\LeituraFiscalPdo;
use App\Modulos\EducaFiscal\Repositorios\OutboxPdo;
use App\Modulos\EducaFiscal\Repositorios\WebhookFiscalPdo;
use App\Modulos\EducaFiscal\Seguranca\AutorizacaoFiscal;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Servicos\EmissorServicoFiscal;
use App\Modulos\EducaFiscal\Servicos\IntencaoFiscalService;
use App\Modulos\EducaFiscal\Servicos\NotaTesteFiscal;
use App\Modulos\EducaFiscal\Servicos\ReconciliadorDocumentosFiscal;

/**
 * Nota de teste em homologação: emite pela mesma fila das notas reais e consulta na hora.
 * Exige a permissão educa_fiscal_configurar.
 */
final class NotaTesteFiscalAdminController extends \App\Painel\Admin\Controllers\AdminBaseController
{
    private const CAMPOS = [
        'empresa_id', 'codigo_municipio', 'codigo_tributacao_nacional_iss', 'codigo_servico_municipal', 'aliquota_iss', 'codigo_tributacao_municipal_iss',
        'codigo_nbs', 'documento_tomador', 'nome_tomador', 'email_tomador', 'valor', 'descricao',
        'codigo_indicador_operacao', 'ibs_cbs_situacao_tributaria', 'ibs_cbs_classificacao_tributaria', 'layout_reforma',
    ];

    public function form(): void
    {
        $user = $this->exigir();
        if ($user === null) {
            return;
        }
        $this->tela($user, $this->getFlashMessage(), $_SESSION['educa_fiscal_nota_teste'] ?? []);
    }

    public function emitir(): void
    {
        $user = $this->exigir();
        if ($user === null || !$this->csrfOk()) {
            return;
        }
        $form = [];
        foreach (self::CAMPOS as $campo) {
            $form[$campo] = trim((string) ($_POST[$campo] ?? ''));
        }
        $_SESSION['educa_fiscal_nota_teste'] = $form;
        try {
            [$servico] = $this->servicos();
            $resultado = $servico->emitir((int) $form['empresa_id'], $form, new \DateTimeImmutable('now'));
        } catch (FiscalException $e) {
            $this->tela($user, ['message' => $e->getMessage(), 'type' => 'error'], $form);
            return;
        } catch (\PDOException) {
            $this->tela($user, ['message' => 'Não foi possível gravar a nota. As migrations do Educa Fiscal foram aplicadas?', 'type' => 'error'], $form);
            return;
        }
        $mensagens = [
            'processando' => 'A Focus aceitou a nota ' . $resultado['referencia'] . ' e está processando. Clique em "Consultar" em alguns segundos.',
            'rejeitado' => 'A nota ' . $resultado['referencia'] . ' foi recusada. O motivo está na lista abaixo.',
            'na_fila' => 'A nota ' . $resultado['referencia'] . ' ficou na fila. O cron envia; ou tente "Consultar" depois.',
        ];
        $this->setFlashMessage(
            $mensagens[$resultado['situacao']] ?? ('Nota ' . $resultado['referencia'] . ': ' . $resultado['situacao'] . '.'),
            $resultado['situacao'] === 'rejeitado' ? 'error' : 'success'
        );
        $this->redirect('/admin/educa-fiscal/nota-teste');
    }

    public function consultar(int $id): void
    {
        $user = $this->exigir();
        if ($user === null || !$this->csrfOk()) {
            return;
        }
        $pdo = $this->db->getPdo();
        $repo = new WebhookFiscalPdo($pdo);
        $documento = $repo->documentoPorId($id);
        if ($documento === null || (string) $documento['ambiente'] !== 'homologacao' || !str_starts_with((string) $documento['chave_negocio'], NotaTesteFiscal::PREFIXO_CHAVE)) {
            $this->setFlashMessage('Nota de teste não encontrada.', 'error');
            $this->redirect('/admin/educa-fiscal/nota-teste');
            return;
        }
        try {
            [, $reconciliador] = $this->servicos();
            $r = $reconciliador->consultarAgora($id, new \DateTimeImmutable('now'));
            $texto = 'Focus: ' . ($r['status'] !== '' ? $r['status'] : 'sem status') . '.';
            if (isset($r['resumo']['numero'])) {
                $texto .= ' Número ' . $r['resumo']['numero'] . '.';
            }
            foreach ($r['resumo']['erros'] ?? [] as $erro) {
                $texto .= ' ' . trim($erro['codigo'] . ' ' . $erro['mensagem'] . ($erro['correcao'] !== '' ? ' (' . $erro['correcao'] . ')' : ''));
            }
            $this->setFlashMessage($texto, $r['situacao'] === 'rejeitado' ? 'error' : 'success');
        } catch (FiscalException $e) {
            $this->setFlashMessage('Consulta: ' . $e->getMessage(), 'error');
        }
        $this->redirect('/admin/educa-fiscal/nota-teste');
    }

    /** @return array{0:NotaTesteFiscal,1:ReconciliadorDocumentosFiscal} */
    private function servicos(): array
    {
        $pdo = $this->db->getPdo();
        $tenant = CofreFiscal::referenciaTenant();
        $cofre = CofreFiscal::doAmbiente($tenant);
        $repo = new WebhookFiscalPdo($pdo);
        $outbox = new OutboxPdo($pdo);
        $cliente = new ClienteFocus(new TransporteCurlFocus());
        return [
            new NotaTesteFiscal(
                new EmpresaFiscalPdo($pdo),
                $repo,
                new IntencaoFiscalService(new ArmazenamentoIntencaoPdo($pdo)),
                new EmissorServicoFiscal($repo, $outbox, $cliente, $cofre, $tenant)
            ),
            new ReconciliadorDocumentosFiscal($repo, $outbox, $cliente, $cofre, $tenant),
        ];
    }

    /**
     * @param array<string,mixed> $user
     * @param array<string,mixed>|null $flash
     * @param array<string,mixed> $form
     */
    private function tela(array $user, ?array $flash, array $form): void
    {
        $empresas = [];
        $notas = [];
        try {
            $pdo = $this->db->getPdo();
            $empresas = array_values(array_filter(
                (new EmpresaFiscalPdo($pdo))->resumoEmpresas(),
                static function (array $e): bool {
                    try {
                        NotaTesteFiscal::integracaoHomologacao($e);
                        return true;
                    } catch (FiscalException) {
                        return false;
                    }
                }
            ));
            $notas = (new LeituraFiscalPdo($pdo))->notasTeste(10);
        } catch (\PDOException) {
        }
        $this->viewWithLayout('admin', 'admin/educa-fiscal/nota-teste', [
            'user' => $user,
            'current_page' => 'educa-fiscal',
            'title' => 'Nota de teste',
            'empresas' => $empresas,
            'cenarios' => array_combine(
                array_map(static fn (array $e): int => (int) $e['id'], $empresas),
                array_map(static fn (array $e): ?string => NotaTesteFiscal::cenarioDaEmpresa($e), $empresas)
            ) ?: [],
            'notas' => $notas,
            'form' => $form,
            'flash' => $flash,
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    private function csrfOk(): bool
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $this->verifyCsrfToken((string) ($_POST['_token'] ?? ''))) {
            return true;
        }
        $this->setFlashMessage('A sessão expirou. Envie de novo.', 'error');
        $this->redirect('/admin/educa-fiscal/nota-teste');
        return false;
    }

    /** @return array<string,mixed>|null */
    private function exigir(): ?array
    {
        $user = $this->auth->getUser();
        if (!$user) {
            $this->redirect('/login');
            return null;
        }
        if (!FeatureGate::isModuleEnabled('educa_fiscal')) {
            $this->redirect('/admin/dashboard');
            return null;
        }
        $permissoes = AdminPermissionMatrix::effectivePermissionsForUser($this->db, $user);
        if (!AutorizacaoFiscal::permite($permissoes, 'configurar')) {
            $this->redirect('/admin/educa-fiscal');
            return null;
        }
        return $user;
    }
}
