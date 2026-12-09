<?php

namespace App\Modulos\EducaFiscal\Controllers;

use App\Core\AdminPermissionMatrix;
use App\Core\FeatureGate;
use App\Dominio\Escola\Models\SchoolUnit;
use App\Modulos\EducaFiscal\Servicos\CadastroInstituicaoFiscal;
use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\ClienteFocus;
use App\Modulos\EducaFiscal\Infra\FocusRevendaConfig;
use App\Modulos\EducaFiscal\Infra\TransporteCurlFocus;
use App\Modulos\EducaFiscal\Repositorios\EmpresaFiscalPdo;
use App\Modulos\EducaFiscal\Seguranca\AutorizacaoFiscal;
use App\Modulos\EducaFiscal\Seguranca\CertificadoA1;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Servicos\ConfiguracaoEmpresaFiscal;

/**
 * Configuração fiscal da escola: dados da empresa, certificado A1 e CSC, enviados à Focus.
 * Exige a permissão educa_fiscal_configurar.
 */
final class ConfiguracaoFiscalAdminController extends \App\Painel\Admin\Controllers\AdminBaseController
{
    /** Campos do POST que nunca voltam para a tela. */
    private const SEGREDOS = ['senha_certificado', 'csc_nfce_homologacao', 'csc_nfce_producao', '_token'];

    public function form(): void
    {
        $user = $this->exigir();
        if ($user === null) {
            return;
        }
        $this->tela($user, $this->getFlashMessage(), [], $this->unidadeSolicitada());
    }

    public function salvar(): void
    {
        $user = $this->exigir();
        if ($user === null) {
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$this->verifyCsrfToken((string) ($_POST['_token'] ?? ''))) {
            $this->setFlashMessage('A sessão expirou. Envie o formulário de novo.', 'error');
            $this->redirect('/admin/educa-fiscal/configurar');
            return;
        }
        try {
            $pfx = $this->arquivoCertificado();
            $resultado = $this->servico()->salvar(
                CofreFiscal::referenciaTenant(),
                self::tokenRevenda(),
                $_POST,
                $pfx,
                $pfx === null ? null : (string) ($_POST['senha_certificado'] ?? ''),
                new \DateTimeImmutable('now')
            );
        } catch (FiscalException $e) {
            $this->tela($user, ['message' => $e->getMessage(), 'type' => 'error'], $this->rascunho($_POST), $this->unidadeSolicitada());
            return;
        } catch (\PDOException) {
            $this->tela($user, ['message' => 'Não foi possível gravar. As tabelas do Educa Fiscal foram criadas (migrations)?', 'type' => 'error'], $this->rascunho($_POST), $this->unidadeSolicitada());
            return;
        }
        $mensagem = ($resultado['criada'] ? 'Empresa cadastrada na Focus' : 'Cadastro atualizado na Focus')
            . ' (id ' . $resultado['focus_id'] . ').';
        if ($resultado['certificado_valido_ate'] !== null) {
            $mensagem .= ' Certificado válido até ' . date('d/m/Y', (int) strtotime($resultado['certificado_valido_ate'])) . '.';
        }
        if ($resultado['avisos'] !== []) {
            $mensagem .= ' Atenção: ' . implode(' ', $resultado['avisos']);
        }
        $this->setFlashMessage($mensagem, $resultado['avisos'] === [] ? 'success' : 'warning');
        $this->redirect('/admin/educa-fiscal/configurar');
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

    /**
     * @param array<string,mixed> $user
     * @param array<string,mixed>|null $flash
     * @param array<string,mixed> $rascunho
     */
    private function tela(array $user, ?array $flash, array $rascunho, int $unidadeId = 0): void
    {
        $empresas = [];
        $erroBanco = false;
        try {
            $empresas = (new EmpresaFiscalPdo($this->db->getPdo()))->resumoEmpresas();
        } catch (\PDOException) {
            $erroBanco = true;
        }
        $unidades = $this->unidadesAtivas();
        $unidade = CadastroInstituicaoFiscal::porId($unidades, $unidadeId);
        $instituicao = $unidade !== null
            ? CadastroInstituicaoFiscal::paraFormulario($unidade)
            : ($rascunho === [] && $empresas === [] && count(CadastroInstituicaoFiscal::listar($unidades, [])) === 1
                ? CadastroInstituicaoFiscal::paraFormulario(CadastroInstituicaoFiscal::escolher($unidades) ?? [])
                : []);
        if ($rascunho === [] && $instituicao !== []) {
            $rascunho = CadastroInstituicaoFiscal::completar($rascunho, $instituicao);
        }
        $this->viewWithLayout('admin', 'admin/educa-fiscal/configurar', [
            'user' => $user,
            'current_page' => 'educa-fiscal',
            'title' => 'Configuração fiscal',
            'empresas' => $empresas,
            'rascunho' => $rascunho,
            'instituicao' => $instituicao,
            'unidade_id' => $unidade !== null ? (int) $unidade['id'] : 0,
            'unidade_nome' => $unidade !== null ? trim((string) ($unidade['nome'] ?? '')) : '',
            'flash' => $flash,
            'csrf_token' => $this->generateCsrfToken(),
            'pronto' => [
                'cofre' => self::cofrePronto(),
                'revenda' => self::tokenRevenda() !== '',
                'banco' => !$erroBanco,
            ],
        ]);
    }

    private function arquivoCertificado(): ?string
    {
        $arquivo = $_FILES['certificado'] ?? null;
        if (!is_array($arquivo) || (int) ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ((int) $arquivo['error'] !== UPLOAD_ERR_OK) {
            throw new FiscalException('upload_falhou', 'O envio do arquivo falhou. Tente de novo.');
        }
        $nome = strtolower((string) ($arquivo['name'] ?? ''));
        if (!preg_match('/\.(pfx|p12)$/', $nome)) {
            throw new FiscalException('certificado_extensao', 'Envie o certificado A1 no formato .pfx ou .p12.');
        }
        $tmp = (string) ($arquivo['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp) || (int) ($arquivo['size'] ?? 0) > CertificadoA1::TAMANHO_MAXIMO) {
            throw new FiscalException('certificado_grande', 'Arquivo inválido ou maior que 100 KB.');
        }
        $conteudo = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $conteudo;
    }

    /** @return list<array<string,mixed>> */
    private function unidadesAtivas(): array
    {
        try {
            $unidades = (new SchoolUnit())->getActive();
        } catch (\Throwable) {
            return [];
        }

        return is_array($unidades) ? $unidades : [];
    }

    private function unidadeSolicitada(): int
    {
        $id = (int) ($_POST['unidade_id'] ?? $_GET['unidade_id'] ?? 0);

        return $id > 0 ? $id : 0;
    }

    /**
     * @param array<string,mixed> $post
     * @return array<string,mixed>
     */
    private function rascunho(array $post): array
    {
        $saida = [];
        foreach ($post as $chave => $valor) {
            if (!is_string($chave) || in_array($chave, self::SEGREDOS, true)) {
                continue;
            }
            if ($chave === 'usos' && is_array($valor)) {
                $saida['usos'] = array_values(array_map('strval', $valor));
                continue;
            }
            if (is_scalar($valor)) {
                $saida[$chave] = (string) $valor;
            }
        }
        return $saida;
    }

    private function servico(): ConfiguracaoEmpresaFiscal
    {
        return new ConfiguracaoEmpresaFiscal(
            new ClienteFocus(new TransporteCurlFocus()),
            new EmpresaFiscalPdo($this->db->getPdo()),
            CofreFiscal::doAmbiente()
        );
    }

    /** Token da conta de revenda da Focus: um por plataforma, gravado no Master (/master/focus-nfe). */
    private static function tokenRevenda(): string
    {
        return FocusRevendaConfig::token();
    }

    private static function cofrePronto(): bool
    {
        try {
            CofreFiscal::doAmbiente();
            return true;
        } catch (FiscalException) {
            return false;
        }
    }
}
