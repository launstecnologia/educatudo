<?php

namespace App\Core;
/**
 * Conexão PDO ao banco de uma escola (tenant) a partir do escolas.id — uso no Master / webhooks.
 */
class MasterTenantConnection
{
    private static function getMasterPdo(): ?\PDO
    {
        $masterPdo = $GLOBALS['_educatudo_master_pdo'] ?? null;
        if ($masterPdo instanceof \PDO) {
            return $masterPdo;
        }
        try {
            $masterPdo = Database::createMasterPdo();
            $GLOBALS['_educatudo_master_pdo'] = $masterPdo;
            return $masterPdo;
        } catch (\Throwable $e) {
            error_log('[MasterTenantConnection] falha ao conectar master: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * @return array{pdo:\PDO,escola:array}|null
     */
    public static function getPdoAndEscola(int $escolaId): ?array
    {
        $masterPdo = self::getMasterPdo();
        if (!$masterPdo) {
            return null;
        }
        $stmt = $masterPdo->prepare(
            "SELECT e.id, e.nome, e.slug, b.host, b.porta, b.nome_banco, b.usuario, b.senha_criptografada
             FROM escolas e
             INNER JOIN config_escolas_banco b ON b.escola_id = e.id
             WHERE e.id = ?"
        );
        $stmt->execute([$escolaId]);
        $escola = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$escola) {
            return null;
        }
        $host = $escola['host'] ?? '';
        $port = (int) ($escola['porta'] ?? 3306);
        $dbName = $escola['nome_banco'] ?? '';
        $user = $escola['usuario'] ?? '';
        $pass = MasterSecretVault::decryptDbPassword($escola['senha_criptografada'] ?? '');
        if ($host === '' || $dbName === '' || $user === '') {
            return null;
        }
        [$host, $port] = Database::enderecoDeConexao((string) $host, (int) $port);
        $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4";
        try {
            $pdo = new \PDO($dsn, $user, $pass, [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            ]);
            $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
            // Alinha NOW() do MySQL com o fuso da aplicação (evita falso "travado" na Fila IA).
            $pdo->exec("SET time_zone = '-03:00'");
            return ['pdo' => $pdo, 'escola' => $escola];
        } catch (\PDOException $e) {
            error_log('[MasterTenantConnection] ' . $e->getMessage());
            return null;
        }
    }
}

if (!class_exists('MasterTenantConnection', false) && class_exists(__NAMESPACE__ . '\\MasterTenantConnection', false)) {
    class_alias(__NAMESPACE__ . '\\MasterTenantConnection', 'MasterTenantConnection');
}
