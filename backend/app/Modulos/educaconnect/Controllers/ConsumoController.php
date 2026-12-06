<?php

namespace App\Modulos\EducaConnect\Controllers;

use App\Core\FeatureGate;
use App\Painel\Admin\Controllers\AdminBaseController;
use App\Modulos\EducaConnect\Services\OrcamentoService;

final class ConsumoController extends AdminBaseController
{
    private function permitido(string $acao): bool
    {
        if (!defined('TENANT_ID') || !TENANT_ID || !FeatureGate::isModuleEnabled('educaconnect')) {
            http_response_code(403);
            return false;
        }
        return $this->enforceAdminPermissionKey('educaconnect_custos',$acao);
    }

    public function index(): void
    {
        if (!$this->permitido('visualizar')) return;
        $this->viewWithLayout('admin','admin/educaconnect/consumo',[
            'title'=>'Consumo EducaConnect','page_title'=>'Consumo EducaConnect','current_page'=>'educaconnect',
            'user'=>$this->auth->getUser(),'csrf_token'=>$this->generateCsrfToken(),
            'orcamento'=>$this->db->fetch('SELECT teto,moeda FROM ec_orcamento WHERE id=1'),
            'tarifas'=>$this->db->fetchAll('SELECT * FROM ec_tarifas ORDER BY vigencia DESC,id DESC LIMIT 100'),
            'reservas'=>$this->db->fetchAll('SELECT mensagem_id,competencia,estimado,conciliado,estado FROM ec_reservas ORDER BY mensagem_id DESC LIMIT 100'),
        ]);
    }

    public function salvar(): void
    {
        if (!$this->permitido('alterar')) return;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            http_response_code(403);
            return;
        }
        $valor = (string) ($_POST['valor'] ?? '');
        if (!OrcamentoService::valorValido($valor)) {
            $this->json(['erro'=>'Informe um valor decimal válido.'],422);
            return;
        }
        $pdo = $this->db->getPdo();
        switch ($_POST['acao'] ?? '') {
            case 'orcamento':
                $pdo->prepare('UPDATE ec_orcamento SET teto=? WHERE id=1')->execute([$valor]);
                break;
            case 'tarifa':
                $data = (string) ($_POST['vigencia'] ?? '');
                $mercado = strtoupper(trim((string) ($_POST['mercado'] ?? '')));
                $categoria = $_POST['categoria'] ?? '';
                $fonte = (string) ($_POST['fonte'] ?? '');
                if (!preg_match('/^[A-Z]{2}$/D',$mercado) || !in_array($categoria,['marketing','utility','authentication'],true) ||
                    !preg_match('~^https://~',$fonte) || strlen($fonte)>500 || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$data) ||
                    !checkdate((int) substr($data,5,2),(int) substr($data,8,2),(int) substr($data,0,4))) {
                    $this->json(['erro'=>'Confira a tarifa, a vigência e a fonte.'],422);
                    return;
                }
                try {
                    $pdo->prepare("INSERT INTO ec_tarifas (mercado,categoria,moeda,preco,vigencia,fonte) VALUES (?,?,'BRL',?,?,?)")->execute([$mercado,$categoria,$valor,$data,$fonte]);
                } catch (\PDOException $e) {
                    if ($e->getCode() !== '23000') throw $e;
                    $this->json(['erro'=>'Já existe uma tarifa publicada para essa vigência.'],409);
                    return;
                }
                break;
            case 'conciliar':
                $ref = trim((string) ($_POST['fatura'] ?? ''));
                if ($ref === '' || mb_strlen($ref)>120) {
                    $this->json(['erro'=>'Informe a referência da fatura.'],422);
                    return;
                }
                $atualizar = $pdo->prepare("UPDATE ec_reservas SET conciliado=?,referencia_fatura=?,estado='conciliado' WHERE mensagem_id=? AND estado IN ('reservado','observado')");
                $atualizar->execute([$valor,$ref,(int) ($_POST['mensagem'] ?? 0)]);
                if (!$atualizar->rowCount()) {
                    $this->json(['erro'=>'Reserva indisponível para conciliação.'],409);
                    return;
                }
                break;
            default:
                http_response_code(422);
                return;
        }
        $this->redirect('/admin/educaconnect/custos');
    }
}
