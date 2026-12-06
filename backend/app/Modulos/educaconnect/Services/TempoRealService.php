<?php

namespace App\Modulos\EducaConnect\Services;

use PDO;

final class TempoRealService
{
    public static function acesso(PDO $pdo,int $escola,int $usuario): array
    {
        $segredo = IntegracaoMetaService::variavel('EDUCACONNECT_WS_SEGREDO');
        $url = IntegracaoMetaService::variavel('EDUCACONNECT_WS_URL');
        if (strlen($segredo) < 32 || (!str_starts_with($url, 'wss://') && !str_starts_with($url, 'ws://'))) {
            return [];
        }
        $equipes = $pdo->prepare('SELECT departamento_id FROM ec_equipe WHERE usuario_id=?');
        $equipes->execute([$usuario]);
        $json = json_encode(['escola'=>$escola,'usuario'=>$usuario,'departamentos'=>array_map('intval',$equipes->fetchAll(PDO::FETCH_COLUMN)),
            'expira'=>time()+90],JSON_THROW_ON_ERROR);
        $dados = rtrim(strtr(base64_encode($json),'+/','-_'),'=');
        return ['url'=>$url,'ticket'=>$dados.'.'.hash_hmac('sha256',$dados,$segredo)];
    }

    public static function publicar(PDO $pdo,int $escola,string $numero,string $idMeta): void
    {
        $url = IntegracaoMetaService::variavel('EDUCACONNECT_WS_PUBLICAR');
        $segredo = IntegracaoMetaService::variavel('EDUCACONNECT_WS_SEGREDO');
        if ($url === '' || strlen($segredo)<32) return;
        $busca = $pdo->prepare('SELECT c.departamento_id FROM ec_mensagens m JOIN ec_conversas c ON c.id=m.conversa_id WHERE m.numero_meta=? AND m.id_meta=?');
        $busca->execute([$numero,$idMeta]);
        $dep = $busca->fetchColumn();
        if (!$dep) return;
        $dados = json_encode(['escola'=>$escola,'departamento'=>(int) $dep,'hora'=>time()],JSON_THROW_ON_ERROR);
        $http = curl_init($url);
        curl_setopt_array($http,[CURLOPT_POSTFIELDS=>$dados,CURLOPT_HTTPHEADER=>['Content-Type: application/json',
            'X-Educaconnect: '.hash_hmac('sha256',$dados,$segredo)],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT_MS=>500]);
        curl_exec($http);
        curl_close($http);
    }
}
