<?php

namespace App\Modulos\AppEduca\Services;

use App\Core\Database;
use App\Core\DatabaseManager;
use App\Core\LayoutHelper;
use App\Modulos\AppEduca\Models\AppEducaMasterModel;

/**
 * Abre a conexão do banco de uma escola a partir de escolas.id (vindo SEMPRE do master, nunca do cliente).
 *
 * - conexao(): devolve o Database do tenant sem alterar a instância corrente (uso em services).
 * - abrirComoCorrente(): troca a instância corrente + define TENANT_* (uso no middleware e nos crons).
 */
class AppEducaTenantService
{
    private function gerenciador(): DatabaseManager
    {
        $manager = $GLOBALS['_educatudo_db_manager'] ?? null;
        if (!$manager instanceof DatabaseManager) {
            $manager = new DatabaseManager(AppEducaMasterModel::masterPdo());
            $GLOBALS['_educatudo_db_manager'] = $manager;
        }
        return $manager;
    }

    public function conexao(int $escolaId): Database
    {
        if ($escolaId <= 0) {
            throw new AppEducaExcecao('school_unavailable', 'Escola indisponível.', 403);
        }
        try {
            return $this->gerenciador()->getConnectionForTenant($escolaId);
        } catch (\Throwable $e) {
            error_log('[AppEduca] falha ao abrir tenant ' . $escolaId . ': ' . $e->getMessage());
            throw new AppEducaExcecao('school_unavailable', 'Escola temporariamente indisponível.', 503);
        }
    }

    /** @return array<string, mixed>|null */
    public function dadosEscola(int $escolaId): ?array
    {
        $stmt = AppEducaMasterModel::masterPdo()->prepare(
            'SELECT id, nome, slug, dominio, ativo FROM escolas WHERE id = :id LIMIT 1'
        );
        $stmt->bindValue(':id', $escolaId, \PDO::PARAM_INT);
        $stmt->execute();
        $linha = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($linha) ? $linha : null;
    }

    /**
     * Torna a escola o tenant da requisição. Só chamar com escolaId já validado por vínculo do próprio usuário.
     *
     * @return array<string, mixed> dados da escola
     */
    public function abrirComoCorrente(int $escolaId): array
    {
        $escola = $this->dadosEscola($escolaId);
        if ($escola === null || (int) $escola['ativo'] !== 1) {
            throw new AppEducaExcecao('school_unavailable', 'Escola indisponível.', 403);
        }
        $db = $this->conexao($escolaId);
        Database::setCurrentInstance($db);

        if (!defined('TENANT_ID')) {
            define('TENANT_ID', (int) $escola['id']);
        }
        if (!defined('TENANT_NOME')) {
            define('TENANT_NOME', trim((string) $escola['nome']));
        }
        if (!defined('TENANT_SLUG')) {
            define('TENANT_SLUG', (string) $escola['slug']);
        }
        if (!defined('TENANT_DOMAIN')) {
            define('TENANT_DOMAIN', (string) ($escola['dominio'] ?? ''));
        }
        // O Router consultou o LayoutHelper antes de o tenant existir (cache vazio em memória).
        LayoutHelper::resetarCacheMemoria();

        return $escola;
    }
}
