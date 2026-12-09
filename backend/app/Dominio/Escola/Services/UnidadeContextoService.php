<?php

namespace App\Dominio\Escola\Services;

use App\Core\Database;

/**
 * Unidade marcada no topo do admin. A sessão guarda a escolha.
 * A lista de turma, a lista de aluno e o painel leem o filtro daqui.
 */
final class UnidadeContextoService
{
    public const SESSAO = 'unidade_ativa_id';

    /** @var array<string,mixed>|null */
    private static ?array $estado = null;

    private static bool $resolvido = false;

    public static function limpar(): void
    {
        self::$estado = null;
        self::$resolvido = false;
    }

    /**
     * @param array<string,mixed>|null $user
     */
    public static function reconciliar(?array $user): void
    {
        self::$resolvido = true;
        self::$estado = null;
        if (!is_array($user) || !in_array((string) ($user['tipo'] ?? ''), ['admin', 'admin_escola'], true)) {
            return;
        }
        if (!self::colunaTurma()) {
            return;
        }
        $escolas = self::unidadesDaEscola();
        $perfil = (string) ($user['perfil_admin'] ?? '');
        $usuarioId = (int) ($user['id'] ?? 0);
        $marcadas = self::unidadesDoUsuario($usuarioId);
        $solicitada = (int) ($_SESSION[self::SESSAO] ?? 0);
        self::$estado = UnidadeContextoRegras::resolver($escolas, $marcadas, $perfil, $solicitada);
        self::$estado['ids_escola'] = array_map(static fn (array $u): int => (int) $u['id'], $escolas);
        $_SESSION[self::SESSAO] = (int) (self::$estado['ativa'] ?? 0);
    }

    /**
     * @param array<string,mixed>|null $user
     */
    public static function definirAtiva(int $unidadeId, ?array $user): void
    {
        $_SESSION[self::SESSAO] = $unidadeId > 0 ? $unidadeId : 0;
        self::limpar();
        self::reconciliar($user);
    }

    /** @return list<int>|null null = pode atribuir qualquer unidade da escola */
    public static function idsAcesso(): ?array
    {
        $estado = self::estado();
        if ($estado === null) {
            return null;
        }
        $ids = $estado['ids_acesso'] ?? null;
        if ($ids === null) {
            return null;
        }

        return array_values(array_map('intval', $ids));
    }

    /** @return list<int>|null null = escola inteira */
    public static function idsFiltro(): ?array
    {
        $estado = self::estado();
        if ($estado === null) {
            return null;
        }
        $ids = $estado['ids_filtro'] ?? null;
        if ($ids === null) {
            return null;
        }

        return array_values(array_map('intval', $ids));
    }

    /** @return list<int> */
    public static function idsEscola(): array
    {
        $estado = self::estado();
        if ($estado === null) {
            return [];
        }

        return array_values(array_map('intval', $estado['ids_escola'] ?? []));
    }

    public static function fixa(): int
    {
        return (int) (self::estado()['fixa'] ?? 0);
    }

    public static function ativa(): int
    {
        return (int) (self::estado()['ativa'] ?? 0);
    }

    public static function varias(): bool
    {
        return !empty(self::estado()['varias']);
    }

    /**
     * @return array{mostrar:bool,ativa:int,opcoes:list<array{id:int,nome:string}>}
     */
    public static function paraSeletor(): array
    {
        $estado = self::estado();
        if ($estado === null || empty($estado['mostrar'])) {
            return ['mostrar' => false, 'ativa' => 0, 'opcoes' => []];
        }

        return [
            'mostrar' => true,
            'ativa' => (int) ($estado['ativa'] ?? 0),
            'opcoes' => $estado['opcoes'] ?? [],
        ];
    }

    /**
     * @return list<array{id:int,nome:string}>
     */
    public static function opcoesAtribuicao(): array
    {
        $estado = self::estado();
        if ($estado === null || empty($estado['varias'])) {
            return [];
        }
        $ids = self::idsAcesso();
        $escolas = self::unidadesDaEscola();
        if ($ids === null) {
            return $escolas;
        }
        $permitidas = array_fill_keys($ids, true);
        $saida = [];
        foreach ($escolas as $unidade) {
            if (isset($permitidas[(int) $unidade['id']])) {
                $saida[] = $unidade;
            }
        }

        return $saida;
    }

    /**
     * @return array{sql:string,params:array<string,int>}
     */
    public static function fragmento(string $alias, string $prefix = 'uc'): array
    {
        if (!self::$resolvido || !self::colunaTurma()) {
            return ['sql' => '', 'params' => []];
        }

        return UnidadeContextoRegras::fragmento(self::idsFiltro(), $alias, $prefix);
    }

    public static function podeUnidade(int $unidadeId): bool
    {
        if ($unidadeId <= 0) {
            return self::idsFiltro() === null;
        }
        $ids = self::idsFiltro();
        if ($ids === null) {
            return true;
        }

        return in_array($unidadeId, $ids, true);
    }

    public static function podeTurmaId(int $turmaId): bool
    {
        $ids = self::idsFiltro();
        if ($ids === null) {
            return true;
        }
        if ($turmaId <= 0 || $ids === []) {
            return false;
        }
        if (!self::colunaTurma()) {
            return true;
        }
        try {
            $row = Database::getInstance()->fetch(
                'SELECT unidade_id FROM turmas WHERE id = :id LIMIT 1',
                ['id' => $turmaId]
            );
        } catch (\Throwable $e) {
            return false;
        }
        if (!$row) {
            return false;
        }
        $unidade = (int) ($row['unidade_id'] ?? 0);
        if ($unidade <= 0) {
            return false;
        }

        return in_array($unidade, $ids, true);
    }

    public static function podeAlunoId(int $alunoId): bool
    {
        $ids = self::idsFiltro();
        if ($ids === null) {
            return true;
        }
        if ($alunoId <= 0 || $ids === []) {
            return false;
        }
        try {
            $temTurma = self::colunaTurma();
            $sql = $temTurma
                ? 'SELECT a.turma_id, a.unidade_id, t.unidade_id AS turma_unidade_id
                   FROM alunos a
                   LEFT JOIN turmas t ON t.id = a.turma_id
                   WHERE a.id = :id LIMIT 1'
                : 'SELECT 0 AS turma_id, a.unidade_id, 0 AS turma_unidade_id FROM alunos a WHERE a.id = :id LIMIT 1';
            $row = Database::getInstance()->fetch($sql, ['id' => $alunoId]);
        } catch (\Throwable $e) {
            return false;
        }
        if (!$row) {
            return false;
        }
        if ((int) ($row['turma_id'] ?? 0) > 0) {
            $turma = (int) ($row['turma_unidade_id'] ?? 0);

            return $turma > 0 && in_array($turma, $ids, true);
        }

        return in_array((int) ($row['unidade_id'] ?? 0), $ids, true);
    }

    public static function alinharAlunosDaTurma(int $turmaId, int $unidadeId): void
    {
        if ($turmaId <= 0 || $unidadeId <= 0 || !self::colunaAluno()) {
            return;
        }
        Database::getInstance()->query(
            'UPDATE alunos SET unidade_id = :unidade WHERE turma_id = :turma',
            ['unidade' => $unidadeId, 'turma' => $turmaId]
        );
    }

    /**
     * @param list<int> $postadas
     */
    public static function gravarUnidadesDoUsuario(int $usuarioId, string $perfilAlvo, array $postadas): void
    {
        if ($usuarioId <= 0 || !self::tabelaVinculo()) {
            return;
        }
        $ids = UnidadeContextoRegras::unidadesParaGravar(
            $perfilAlvo,
            $postadas,
            self::idsAcesso(),
            self::idsEscola() !== [] ? self::idsEscola() : array_map(
                static fn (array $u): int => (int) $u['id'],
                self::unidadesDaEscola()
            )
        );
        $db = Database::getInstance();
        $db->query('DELETE FROM usuarios_unidades WHERE usuario_id = :id', ['id' => $usuarioId]);
        foreach ($ids as $unidadeId) {
            $db->query(
                'INSERT INTO usuarios_unidades (usuario_id, unidade_id) VALUES (:usuario, :unidade)',
                ['usuario' => $usuarioId, 'unidade' => $unidadeId]
            );
        }
    }

    /** @return list<int> */
    public static function unidadesDoUsuario(int $usuarioId): array
    {
        if ($usuarioId <= 0 || !self::tabelaVinculo()) {
            return [];
        }
        try {
            $rows = Database::getInstance()->fetchAll(
                'SELECT unidade_id FROM usuarios_unidades WHERE usuario_id = :id ORDER BY unidade_id ASC',
                ['id' => $usuarioId]
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $ids = [];
        foreach ($rows as $row) {
            $id = (int) ($row['unidade_id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    public static function colunaTurma(): bool
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        try {
            $cache = Database::getInstance()->fetch("SHOW COLUMNS FROM turmas LIKE 'unidade_id'") !== false;
        } catch (\Throwable $e) {
            $cache = false;
        }

        return $cache;
    }

    /**
     * @return list<array{id:int,nome:string}>
     */
    private static function unidadesDaEscola(): array
    {
        try {
            if (Database::getInstance()->fetch("SHOW TABLES LIKE 'unidades'") === false) {
                return [];
            }
            $rows = Database::getInstance()->fetchAll(
                "SELECT id, nome FROM unidades WHERE ativo = 1 ORDER BY tipo = 'matriz' DESC, nome ASC"
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $saida = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $saida[] = ['id' => $id, 'nome' => (string) ($row['nome'] ?? '')];
        }

        return $saida;
    }

    private static function colunaAluno(): bool
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        try {
            $cache = Database::getInstance()->fetch("SHOW COLUMNS FROM alunos LIKE 'unidade_id'") !== false;
        } catch (\Throwable $e) {
            $cache = false;
        }

        return $cache;
    }

    private static function tabelaVinculo(): bool
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        try {
            $cache = Database::getInstance()->fetch("SHOW TABLES LIKE 'usuarios_unidades'") !== false;
        } catch (\Throwable $e) {
            $cache = false;
        }

        return $cache;
    }

    /** @return array<string,mixed>|null */
    private static function estado(): ?array
    {
        if (!self::$resolvido) {
            return null;
        }

        return self::$estado;
    }
}
