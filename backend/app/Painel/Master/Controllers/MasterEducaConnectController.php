<?php

namespace App\Painel\Master\Controllers;

use App\Core\BaseController;
use App\Core\Database;

final class MasterEducaConnectController extends BaseController
{
    private function autorizado(): bool
    {
        if (empty($_SESSION['master_user_id']) || (defined('TENANT_ID') && TENANT_ID)) {
            http_response_code(403);
            return false;
        }
        return true;
    }

    public function index(): void
    {
        if (!$this->autorizado()) return;
        $pdo = Database::createMasterPdo();
        $escolas = $pdo->query("SELECT e.id,e.nome,COALESCE(q.max_numeros,10) AS limite,
            (SELECT COUNT(*) FROM ec_ativos a WHERE a.escola_id=e.id AND a.tipo='numero' AND a.ativo=1) AS ativos
            FROM escolas e LEFT JOIN ec_quotas q ON q.escola_id=e.id WHERE e.ativo=1 ORDER BY e.nome")->fetchAll(\PDO::FETCH_ASSOC);
        $fila = $pdo->query('SELECT estado,COUNT(*) AS quantidade,MIN(disponivel_em) AS mais_antigo FROM ec_eventos_recebidos GROUP BY estado')->fetchAll(\PDO::FETCH_ASSOC);
        $this->viewWithLayout('master','master/educaconnect/index',[
            'title'=>'EducaConnect','page_title'=>'EducaConnect','current_page'=>'educaconnect',
            'master_nome'=>$_SESSION['master_user_nome'] ?? 'Master','escolas'=>$escolas,'fila'=>$fila,'csrf_token'=>$this->generateCsrfToken(),
        ]);
    }

    public function quota(): void
    {
        if (!$this->autorizado()) return;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { http_response_code(403); return; }
        $limite = filter_var($_POST['limite'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10000]]);
        if ($limite === false) { http_response_code(422); return; }
        Database::createMasterPdo()->prepare('INSERT INTO ec_quotas (escola_id,max_numeros) SELECT id,? FROM escolas WHERE id=? AND ativo=1 ON DUPLICATE KEY UPDATE max_numeros=?')
            ->execute([$limite,(int) ($_POST['escola'] ?? 0),$limite]);
        $this->redirect('/master/educaconnect');
    }
}
