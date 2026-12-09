<?php

namespace App\Modulos\EducaFiscal\Controllers;

use App\Core\FeatureGate;
use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\TransporteCurlFocus;
use App\Modulos\EducaFiscal\Repositorios\LeituraFiscalPdo;
use App\Modulos\EducaFiscal\Repositorios\WebhookFiscalPdo;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Servicos\CentralFiscal;
use App\Modulos\EducaFiscal\Servicos\DownloadXmlFiscal;

/**
 * Notas autorizadas do filho para o responsável. Não mostra a fila interna.
 */
final class CentralFiscalPaisController extends \App\Core\BaseController
{
    private \App\Core\AuthManager $auth;

    private \App\Core\Database $db;

    public function __construct()
    {
        parent::__construct();
        $this->auth = new \App\Core\AuthManager();
        $this->db = \App\Core\Database::getInstance();
        $user = $this->auth->getUser();
        if ($user && ($user['tipo'] ?? '') !== 'pai') {
            $this->redirectToCorrectDashboard((string) $user['tipo']);
        }
    }

    public function index(int $filhoId): void
    {
        $filho = $this->filho($filhoId);
        if ($filho === null) {
            $this->ausente();
            return;
        }
        $lista = (new CentralFiscal(new LeituraFiscalPdo($this->db->getPdo())))->listar([
            'aluno_id' => $filhoId,
            'somente_publicados' => true,
            'page' => $_GET['page'] ?? 1,
        ]);
        $this->viewWithLayout('parent', 'parents/educa-fiscal/index', [
            'user' => $this->auth->getUser(),
            'current_page' => 'educa-fiscal',
            'title' => 'Notas fiscais',
            'filho' => $filho,
            'lista' => $lista,
        ]);
    }

    public function xml(int $filhoId, int $id): void
    {
        if ($this->filho($filhoId) === null) {
            $this->ausente();
            return;
        }
        $leitura = new LeituraFiscalPdo($this->db->getPdo());
        $documento = $leitura->documento($id);
        if ($documento === null) {
            $this->ausente();
            return;
        }
        try {
            $download = new DownloadXmlFiscal(new TransporteCurlFocus());
            $url = $download->url($documento, $leitura->eventos($id), 'pais', false, [$filhoId]);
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

    /** @return array{id:int,nome:string}|null */
    private function filho(int $filhoId): ?array
    {
        $user = $this->auth->getUser();
        $paiId = is_array($user) ? (int) ($user['id'] ?? 0) : 0;
        if ($paiId <= 0 || $filhoId <= 0 || !FeatureGate::isModuleEnabled('educa_fiscal')) {
            return null;
        }
        $linha = $this->db->fetch(
            'SELECT a.id, a.nome
             FROM alunos a
             WHERE a.id = :filho_id
               AND a.ativo = 1
               AND (
                    a.responsavel_id = :pai_id_legacy
                    OR EXISTS (
                        SELECT 1 FROM alunos_responsaveis ar
                        WHERE ar.aluno_id = a.id
                          AND ar.responsavel_id = :pai_id_rel
                          AND ar.ativo = 1
                    )
               )',
            [
                'filho_id' => $filhoId,
                'pai_id_legacy' => $paiId,
                'pai_id_rel' => $paiId,
            ]
        );
        if ($linha === false || $linha === null) {
            return null;
        }
        return ['id' => (int) $linha['id'], 'nome' => (string) $linha['nome']];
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
