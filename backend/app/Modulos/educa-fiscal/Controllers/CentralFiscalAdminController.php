<?php

namespace App\Modulos\EducaFiscal\Controllers;

use App\Core\AdminPermissionMatrix;
use App\Core\FeatureGate;
use App\Dominio\Escola\Models\SchoolUnit;
use App\Modulos\EducaFiscal\Servicos\CadastroInstituicaoFiscal;
use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\TransporteCurlFocus;
use App\Modulos\EducaFiscal\Repositorios\LeituraFiscalPdo;
use App\Modulos\EducaFiscal\Repositorios\WebhookFiscalPdo;
use App\Modulos\EducaFiscal\Seguranca\AutorizacaoFiscal;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Servicos\CentralFiscal;
use App\Modulos\EducaFiscal\Servicos\DownloadXmlFiscal;

/**
 * Central fiscal do admin. Consulta e download. Não emite nota.
 */
final class CentralFiscalAdminController extends \App\Painel\Admin\Controllers\AdminBaseController
{
    public function index(): void
    {
        $user = $this->exigir();
        $permissoes = AdminPermissionMatrix::effectivePermissionsForUser($this->db, $user);
        if (!AutorizacaoFiscal::permite($permissoes, 'consultar')) {
            $this->redirect('/admin/dashboard');
            return;
        }
        $leitura = new LeituraFiscalPdo($this->db->getPdo());
        $empresas = $leitura->empresas();
        $this->viewWithLayout('admin', 'admin/educa-fiscal/index', [
            'user' => $user,
            'current_page' => 'educa-fiscal',
            'title' => 'Central fiscal',
            'empresas' => $empresas,
            'instituicoes' => CadastroInstituicaoFiscal::listar($this->unidadesAtivas(), $empresas),
            'lista' => (new CentralFiscal($leitura))->listar($_GET),
            'pode_exportar' => AutorizacaoFiscal::permite($permissoes, 'exportar'),
            'pode_dados' => AutorizacaoFiscal::permite($permissoes, 'dados_pessoais'),
            'pode_configurar' => AutorizacaoFiscal::permite($permissoes, 'configurar'),
        ]);
    }

    public function detalhe(int $id): void
    {
        $user = $this->exigir();
        $permissoes = AdminPermissionMatrix::effectivePermissionsForUser($this->db, $user);
        if (!AutorizacaoFiscal::permite($permissoes, 'consultar')) {
            $this->redirect('/admin/dashboard');
            return;
        }
        $ficha = (new CentralFiscal(new LeituraFiscalPdo($this->db->getPdo())))->detalhe($id, AutorizacaoFiscal::permite($permissoes, 'dados_pessoais'));
        if ($ficha === null) {
            $this->ausente();
            return;
        }
        $this->viewWithLayout('admin', 'admin/educa-fiscal/show', [
            'user' => $user,
            'current_page' => 'educa-fiscal',
            'title' => 'Nota fiscal',
            'ficha' => $ficha,
            'pode_exportar' => AutorizacaoFiscal::permite($permissoes, 'exportar'),
        ]);
    }

    public function xml(int $id): void
    {
        $user = $this->exigir();
        $permissoes = AdminPermissionMatrix::effectivePermissionsForUser($this->db, $user);
        $pdo = $this->db->getPdo();
        $leitura = new LeituraFiscalPdo($pdo);
        $documento = $leitura->documento($id);
        if ($documento === null) {
            $this->ausente();
            return;
        }
        $this->enviarXml($documento, $leitura->eventos($id), 'admin', AutorizacaoFiscal::permite($permissoes, 'exportar'), []);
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

    /** @return array<string,mixed> */
    private function exigir(): array
    {
        $user = $this->auth->getUser();
        if (!$user) {
            $this->redirect('/login');
        }
        if (!FeatureGate::isModuleEnabled('educa_fiscal')) {
            $this->redirect('/admin/dashboard');
        }
        return $user;
    }

    /**
     * @param array<string,mixed> $documento
     * @param list<array<string,mixed>> $eventos
     * @param list<int> $alunos
     */
    private function enviarXml(array $documento, array $eventos, string $papel, bool $podeExportar, array $alunos): void
    {
        try {
            $download = new DownloadXmlFiscal(new TransporteCurlFocus());
            $url = $download->url($documento, $eventos, $papel, $podeExportar, $alunos);
            $xml = $download->baixar($url, $this->token((int) $documento['integracao_id'], (string) $documento['ambiente']));
        } catch (FiscalException) {
            $this->ausente();
            return;
        }
        $nome = preg_replace('/[^A-Za-z0-9]/', '', (string) $documento['referencia']) ?: 'nota';
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $nome . '.xml"');
        header('X-Content-Type-Options: nosniff');
        echo $xml;
        exit;
    }

    private function token(int $integracaoId, string $ambiente): string
    {
        $pacote = (new WebhookFiscalPdo($this->db->getPdo()))->credencial($integracaoId, 'token');
        if ($pacote === null) {
            throw new FiscalException('arquivo_indisponivel', 'A nota não tem token para o download.');
        }
        return CofreFiscal::doAmbiente()->decifrar($pacote, CofreFiscal::aad(CofreFiscal::referenciaTenant(), $integracaoId, $ambiente, 'token'));
    }

    private function ausente(): void
    {
        http_response_code(404);
        echo 'Não encontrado';
    }
}
