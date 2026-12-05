<?php

namespace App\Modulos\AppEduca\Models;

use App\Core\Database;

/**
 * Base dos models do App Educa: todos operam SEMPRE no banco MASTER.
 *
 * Usa PDO explícito (nunca Database::getInstance()), porque durante uma requisição da API o
 * AppEducaEscolaMiddleware troca a instância corrente para o banco da escola.
 * Todo SQL usa parâmetros nomeados.
 */
abstract class AppEducaMasterModel
{
    protected \PDO $pdo;

    public function __construct(?\PDO $pdo = null)
    {
        $this->pdo = $pdo ?? self::masterPdo();
    }

    public static function masterPdo(): \PDO
    {
        $global = $GLOBALS['_educatudo_master_pdo'] ?? null;
        if ($global instanceof \PDO) {
            return $global;
        }
        $pdo = Database::createMasterPdo();
        $GLOBALS['_educatudo_master_pdo'] = $pdo;
        return $pdo;
    }

    public static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-'
            . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }

    public static function uuidValido(string $valor): bool
    {
        return preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/', $valor) === 1;
    }

    public static function agora(int $deslocamentoSegundos = 0): string
    {
        return date('Y-m-d H:i:s', time() + $deslocamentoSegundos);
    }

    /**
     * @param array<string, mixed> $params
     */
    protected function executar(string $sql, array $params = []): \PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $chave => $valor) {
            $nome = ':' . ltrim((string) $chave, ':');
            if ($valor === null) {
                $stmt->bindValue($nome, null, \PDO::PARAM_NULL);
            } elseif (is_int($valor) || is_bool($valor)) {
                $stmt->bindValue($nome, (int) $valor, \PDO::PARAM_INT);
            } else {
                $stmt->bindValue($nome, (string) $valor, \PDO::PARAM_STR);
            }
        }
        $stmt->execute();
        return $stmt;
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>|null
     */
    protected function buscarUm(string $sql, array $params = []): ?array
    {
        $linha = $this->executar($sql, $params)->fetch(\PDO::FETCH_ASSOC);
        return is_array($linha) ? $linha : null;
    }

    /**
     * @param array<string, mixed> $params
     * @return list<array<string, mixed>>
     */
    protected function buscarTodos(string $sql, array $params = []): array
    {
        return $this->executar($sql, $params)->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @param array<string, mixed> $params
     */
    protected function inserir(string $sql, array $params = []): int
    {
        $this->executar($sql, $params);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $params
     */
    protected function afetar(string $sql, array $params = []): int
    {
        return $this->executar($sql, $params)->rowCount();
    }

    public function transacao(callable $fn)
    {
        $propria = !$this->pdo->inTransaction();
        if ($propria) {
            $this->pdo->beginTransaction();
        }
        try {
            $resultado = $fn();
            if ($propria) {
                $this->pdo->commit();
            }
            return $resultado;
        } catch (\Throwable $e) {
            if ($propria && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    protected static function jsonOuNulo($valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        $json = json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $json === false ? null : $json;
    }

    /**
     * @return array<string, mixed>
     */
    protected static function jsonParaArray($valor): array
    {
        if (!is_string($valor) || $valor === '') {
            return [];
        }
        $decodificado = json_decode($valor, true);
        return is_array($decodificado) ? $decodificado : [];
    }
}
