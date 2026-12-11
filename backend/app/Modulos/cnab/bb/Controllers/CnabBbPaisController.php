<?php

namespace App\Modulos\Cnab\Bb\Controllers;

use App\Core\AuthManager;
use App\Core\Database;
use App\Modulos\Cnab\Bb\Services\CnabBoletoService;
use App\Modulos\Cnab\Bb\Services\CnabTituloService;

/**
 * Boletos BB no portal do responsável — só após pdf_liberado (registro confirmado).
 */
if (!class_exists(__NAMESPACE__ . '\\CnabBbPaisController', false)) {
class CnabBbPaisController extends \App\Core\BaseController
{
    private AuthManager $auth;
    /** @var Database */
    private $db;

    public function __construct()
    {
        parent::__construct();
        $this->auth = new AuthManager();
        $this->db = Database::getInstance();
        $user = $this->auth->getUser();
        if (!$user) {
            $this->redirect('/login');
            exit;
        }
        if (($user['tipo'] ?? '') !== 'pai') {
            $this->redirect('/pais');
            exit;
        }
    }

    public function boletoPdf($alunoId, $tituloId): void
    {
        $titulo = $this->tituloDoFilho((int) $alunoId, (int) $tituloId);
        if ($titulo === null || !CnabTituloService::pdfDisponivel($titulo)) {
            http_response_code(404);
            echo 'Boleto indisponível. Aguarde a confirmação do registro bancário.';
            exit;
        }
        try {
            $pdf = (new CnabBoletoService())->pdf((int) $tituloId, false);
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="boleto-' . (int) $tituloId . '.pdf"');
            echo $pdf;
            exit;
        } catch (\Throwable $e) {
            http_response_code(422);
            echo $e->getMessage();
            exit;
        }
    }

    public function linhaDigitavel($alunoId, $tituloId): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $titulo = $this->tituloDoFilho((int) $alunoId, (int) $tituloId);
        if ($titulo === null || !CnabTituloService::pdfDisponivel($titulo)) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'erro' => 'Boleto indisponível até o registro bancário.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        try {
            $dados = (new CnabBoletoService())->preparar((int) $tituloId, false);
            echo json_encode([
                'ok' => true,
                'linha_digitavel' => $dados['boleto']['linha_digitavel'],
                'linha_digitavel_numeros' => $dados['boleto']['linha_digitavel_numeros'],
            ], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'erro' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    /** Boleto registrado pela API do banco: só o de produção em aberto, de um filho deste responsável financeiro. */
    public function boletoBancoPdf($alunoId, $tituloId): void
    {
        $alunoId = (int) $alunoId;
        $tituloId = (int) $tituloId;
        try {
            $servico = new \App\Modulos\Bancario\Servicos\EmissaoParcelaBancaria(
                $this->db->getPdo(),
                \App\Modulos\Bancario\Seguranca\CofreBancario::referenciaTenant()
            );
            if ($tituloId <= 0 || !$this->responsavelFinanceiro($alunoId) || !$servico->boletoDoAluno($tituloId, $alunoId)) {
                http_response_code(404);
                echo 'Boleto indisponível.';
                exit;
            }
            $pdf = (new CnabBoletoService())->pdfDaApi($servico->paginaBoleto($tituloId));
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="boleto-' . $tituloId . '.pdf"');
            echo $pdf;
        } catch (\Throwable $e) {
            error_log('[CnabBbPaisController::boletoBancoPdf] ' . $e->getMessage());
            http_response_code(422);
            echo 'Não foi possível abrir o boleto agora. Tente de novo em alguns minutos.';
        }
        exit;
    }

    private function responsavelFinanceiro(int $alunoId): bool
    {
        $paiId = (int) ($this->auth->getUser()['id'] ?? 0);
        if ($paiId <= 0 || $alunoId <= 0) {
            return false;
        }
        // Mesmo critério de ParentController::canAccessFinanceiroFilho.
        return (bool) $this->db->fetch(
            'SELECT ar.id
             FROM alunos_responsaveis ar
             WHERE ar.aluno_id = :filho_id
               AND ar.responsavel_id = :pai_id
               AND ar.ativo = 1
               AND ar.is_financeiro = 1
             LIMIT 1',
            ['filho_id' => $alunoId, 'pai_id' => $paiId]
        );
    }

    /** @return array<string,mixed>|null */
    private function tituloDoFilho(int $alunoId, int $tituloId): ?array
    {
        $paiId = (int) ($this->auth->getUser()['id'] ?? 0);
        if ($paiId <= 0 || $alunoId <= 0 || $tituloId <= 0) {
            return null;
        }

        // Mesmo critério de ParentController::canAccessFinanceiroFilho.
        $fin = $this->db->fetch(
            'SELECT ar.id
             FROM alunos_responsaveis ar
             WHERE ar.aluno_id = :filho_id
               AND ar.responsavel_id = :pai_id
               AND ar.ativo = 1
               AND ar.is_financeiro = 1
             LIMIT 1',
            ['filho_id' => $alunoId, 'pai_id' => $paiId]
        );
        if (!$fin) {
            return null;
        }

        $titulo = $this->db->fetch(
            'SELECT * FROM cnab_titulos WHERE id = :id AND aluno_id = :aid LIMIT 1',
            ['id' => $tituloId, 'aid' => $alunoId]
        );
        return $titulo ?: null;
    }
}
}
