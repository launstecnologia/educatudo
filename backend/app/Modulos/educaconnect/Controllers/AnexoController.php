<?php

namespace App\Modulos\EducaConnect\Controllers;

use App\Core\Database;
use App\Core\FeatureGate;
use App\Painel\Admin\Controllers\AdminBaseController;
use App\Modulos\EducaConnect\Services\IntegracaoMetaService as Meta;
use App\Modulos\EducaConnect\Services\MidiaService;
use App\Modulos\EducaConnect\Services\RespostaService;

final class AnexoController extends AdminBaseController
{
    private function permitido(string $acao): bool
    {
        if (!defined('TENANT_ID') || !TENANT_ID || !FeatureGate::isModuleEnabled('educaconnect')) { http_response_code(403); return false; }
        return $this->enforceAdminPermissionKey('educaconnect_'.$acao);
    }

    private function token(string $numero): string
    {
        $consulta = Database::createMasterPdo()->prepare("SELECT credencial_cifrada FROM ec_ativos WHERE escola_id=? AND tipo='numero' AND identificador=? AND ativo=1");
        $consulta->execute([TENANT_ID,$numero]);
        $valor = $consulta->fetchColumn();
        if (!$valor) throw new \RuntimeException('Número desconectado.');
        return Meta::decifrar($valor);
    }

    public function enviar(): void
    {
        if (!$this->permitido('enviar')) return;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { http_response_code(403); return; }
        $id = (int) ($_POST['conversa'] ?? 0);
        $usuario = (int) $this->auth->getUser()['id'];
        $elegivel = $this->db->fetch("SELECT c.numero_meta FROM ec_conversas c JOIN ec_equipe e ON e.departamento_id=c.departamento_id AND e.usuario_id=c.atendente_id WHERE c.id=? AND c.atendente_id=? AND (c.numero_meta LIKE 'qr:%' OR c.ultima_entrada>UTC_TIMESTAMP()-INTERVAL 24 HOUR)",[$id,$usuario]);
        $arquivo = $_FILES['arquivo']['tmp_name'] ?? '';
        if (!$elegivel || !ctype_digit($elegivel['numero_meta']) || !is_uploaded_file($arquivo)) {
            $this->json(['erro'=>'Anexo ou atendimento indisponível.'],422);
            return;
        }
        try {
            [$mime] = MidiaService::tipo($arquivo);
            $numero = $elegivel['numero_meta'];
            $metaId = (new Meta())->carregarMidia($numero,$this->token($numero),$arquivo,$mime);
            $dados = MidiaService::armazenar($this->config,$arquivo);
            $dados['id'] = $metaId;
            if (!(new RespostaService($this->db->getPdo()))->enfileirar($id,$usuario,'Anexo',$this->chaveCliente(),$dados)) throw new \RuntimeException('Atendimento alterado.');
        } catch (\RuntimeException $e) {
            $this->json(['erro'=>'Não foi possível validar ou enviar o anexo.'],422);
            return;
        }
        $this->redirect('/admin/educaconnect?conversa='.$id);
    }

    private function chaveCliente(): string
    {
        return (string) ($_POST['chave'] ?? '');
    }

    public function baixar(): void
    {
        if (!$this->permitido('visualizar')) return;
        $id = (int) ($_GET['id'] ?? 0);
        $m = $this->db->fetch("SELECT m.numero_meta,m.conteudo,m.direcao FROM ec_mensagens m JOIN ec_conversas c ON c.id=m.conversa_id JOIN ec_equipe e ON e.departamento_id=c.departamento_id WHERE m.id=? AND e.usuario_id=? AND m.tipo IN ('image','audio','video','document')",[$id,$this->auth->getUser()['id']]);
        if (!$m) { http_response_code(404); return; }
        $dados = json_decode($m['conteudo'],true);
        try {
            if (empty($dados['chave'])) {
                $tmp = tempnam(sys_get_temp_dir(),'ec_');
                try {
                    (new Meta())->baixarMidia($m['numero_meta'],$this->token($m['numero_meta']),(string) ($dados['id'] ?? ''),$tmp);
                    $dados = MidiaService::armazenar($this->config,$tmp) + $dados;
                    $this->db->getPdo()->prepare('UPDATE ec_mensagens SET conteudo=? WHERE id=?')->execute([json_encode($dados,JSON_THROW_ON_ERROR),$id]);
                } finally {
                    if (is_file($tmp)) unlink($tmp);
                }
            }
            $bytes = MidiaService::ler($this->config,$dados['chave']);
        } catch (\RuntimeException $e) { http_response_code(422); return; }
        $permitidos = [
            'image/png' => 'image',
            'image/jpeg' => 'image',
            'application/pdf' => 'document',
            'audio/mpeg' => 'audio',
            'audio/ogg' => 'audio',
            'audio/webm' => 'audio',
            'video/webm' => 'audio',
            'video/mp4' => 'video',
        ];
        $mime = (string) ($dados['mime'] ?? '');
        $tipoMidia = $permitidos[$mime] ?? '';
        if ($tipoMidia === '') {
            $mime = 'application/octet-stream';
        }
        $inline = in_array($tipoMidia, ['image', 'audio', 'video'], true);
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . $mime);
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="anexo-' . $id . '"');
        echo $bytes;
    }
}
