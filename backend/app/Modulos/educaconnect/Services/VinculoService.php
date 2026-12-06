<?php

namespace App\Modulos\EducaConnect\Services;

use PDO;

final class VinculoService
{
    public function __construct(private PDO $master)
    {
    }

    public function vincular(int $escola, string $conta, string $numero, string $token): bool
    {
        $pdo = $this->master;
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO ec_quotas (escola_id) VALUES (?) ON DUPLICATE KEY UPDATE escola_id=escola_id')->execute([$escola]);
            $quota = $pdo->prepare('SELECT max_numeros FROM ec_quotas WHERE escola_id=? FOR UPDATE');
            $quota->execute([$escola]);
            $contar = $pdo->prepare("SELECT COUNT(*) FROM ec_ativos WHERE escola_id=? AND tipo='numero' AND ativo=1 AND identificador<>?");
            $contar->execute([$escola,$numero]);
            if ((int) $contar->fetchColumn() >= (int) $quota->fetchColumn()) {
                $pdo->rollBack();
                return false;
            }
            foreach (['conta' => $conta, 'numero' => $numero] as $tipo => $id) {
                $inserir = $pdo->prepare('INSERT INTO ec_ativos (tipo, identificador, escola_id, conta_mensagens) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE identificador=identificador');
                $inserir->execute([$tipo, $id, $escola, $conta]);
                $dono = $pdo->prepare('SELECT escola_id,conta_mensagens FROM ec_ativos WHERE tipo=? AND identificador=? FOR UPDATE');
                $dono->execute([$tipo, $id]);
                $ativo = $dono->fetch(\PDO::FETCH_ASSOC);
                if ((int) $ativo['escola_id'] !== (int) $escola || $ativo['conta_mensagens'] !== $conta) {
                    $pdo->rollBack();
                    return false;
                }
                $alterar = $pdo->prepare('UPDATE ec_ativos SET ativo=1, credencial_cifrada=? WHERE tipo=? AND identificador=?');
                $alterar->execute([$tipo === 'numero' ? IntegracaoMetaService::cifrar($token) : null, $tipo, $id]);
            }
            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
