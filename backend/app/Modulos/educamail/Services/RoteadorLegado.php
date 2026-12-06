<?php

namespace App\Modulos\EducaMail\Services;

use App\Core\FeatureGate;
use PDO;

/**
 * Decide, por escola, se o EmailService legado entrega pelo EducaMail.
 * Critério determinístico (módulo ligado + liberação no master + configuração ativa no banco da escola):
 * cada mensagem segue um único caminho. Suspensão pelo Master só adia na fila, não desvia para o legado.
 */
final class RoteadorLegado
{
    private static array $cache = [];
    private static ?int $escolaCli = null;

    /** Escola que o cron multi-tenant está processando (CLI não tem TENANT_ID). */
    public static function definirEscolaCli(?int $escolaId): void
    {
        self::$escolaCli = $escolaId !== null && $escolaId > 0 ? $escolaId : null;
    }

    public static function escolaCorrente(): ?int
    {
        if (defined('TENANT_ID') && TENANT_ID) {
            return (int) TENANT_ID;
        }
        return PHP_SAPI === 'cli' ? self::$escolaCli : null;
    }

    public static function ativo(): bool
    {
        $id = self::escolaCorrente();
        if ($id === null) {
            return false;
        }
        if (array_key_exists($id, self::$cache)) {
            return self::$cache[$id];
        }
        try {
            if (defined('TENANT_ID') && TENANT_ID && !FeatureGate::isModuleEnabled('educamail')) {
                return self::$cache[$id] = false;
            }
            $pdo = \App\Core\Database::getInstance()->getPdo();
            return self::$cache[$id] = self::configAtiva($pdo) && self::habilitadoNoMaster(Contexto::masterPdo(), $id);
        } catch (\Throwable) {
            return self::$cache[$id] = false;
        }
    }

    public static function configAtiva(PDO $tenant): bool
    {
        try {
            $estado = $tenant->query('SELECT estado FROM educamail_config WHERE id = 1')->fetchColumn();
        } catch (\PDOException) {
            return false;
        }
        return $estado === 'ativo';
    }

    /** Sem a liberação da plataforma o worker não processa a escola: a fila nunca sairia. */
    public static function habilitadoNoMaster(PDO $master, int $escolaId): bool
    {
        try {
            $st = $master->prepare('SELECT habilitado FROM educamail_escolas WHERE escola_id = :e');
            $st->execute([':e' => $escolaId]);
            return (int) $st->fetchColumn() === 1;
        } catch (\PDOException) {
            return false;
        }
    }

    public static function limparCache(): void
    {
        self::$cache = [];
    }
}
