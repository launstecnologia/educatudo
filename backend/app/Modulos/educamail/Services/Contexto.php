<?php

namespace App\Modulos\EducaMail\Services;

use App\Core\Database;
use PDO;
use RuntimeException;

/**
 * Conexões de uma operação do EducaMail: banco da escola (isolamento por PDO) e banco master
 * (provedor, quotas, domínios). O master é aberto sob demanda, uma vez por processo.
 */
final class Contexto
{
    private static ?PDO $masterCompartilhado = null;

    public function __construct(public readonly int $escolaId, public readonly PDO $tenant, private ?PDO $master = null)
    {
        if ($escolaId <= 0) {
            throw new RuntimeException('Escola inválida para o EducaMail.');
        }
    }

    /** Escola da requisição web (TENANT_ID) ou a que o cron multi-tenant está processando. */
    public static function atual(): self
    {
        $escolaId = RoteadorLegado::escolaCorrente();
        if ($escolaId === null) {
            throw new RuntimeException('EducaMail exige uma escola resolvida.');
        }
        return new self($escolaId, Database::getInstance()->getPdo());
    }

    public function master(): PDO
    {
        return $this->master ??= self::masterPdo();
    }

    public static function masterPdo(): PDO
    {
        return self::$masterCompartilhado ??= Database::createMasterPdo();
    }

    public static function definirMasterPdo(?PDO $pdo): void
    {
        self::$masterCompartilhado = $pdo;
    }
}
