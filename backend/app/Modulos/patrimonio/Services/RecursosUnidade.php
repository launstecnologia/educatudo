<?php

namespace App\Modulos\Patrimonio\Services;

use App\Core\Database;
use App\Dominio\Escola\Services\UnidadeContextoRegras;
use App\Dominio\Escola\Services\UnidadeContextoService;

/**
 * Unidade escolar no Almoxarifado e no Patrimônio.
 *
 * Usa a unidade marcada no topo do admin (UnidadeContextoService), a mesma
 * das turmas e dos alunos. O registro guarda unidade_id; quem só vê alguns
 * campi não enxerga nem altera o que é de outra unidade.
 */
final class RecursosUnidade
{
    /** @var array<int,string>|null */
    private static ?array $nomes = null;

    /**
     * Trecho de WHERE para a unidade marcada. Vazio = escola inteira.
     *
     * @return array{sql:string,params:array<string,int>}
     */
    public static function filtro(string $alias, string $prefixo = 'ru'): array
    {
        return UnidadeContextoRegras::fragmento(UnidadeContextoService::idsFiltro(), $alias, $prefixo);
    }

    /** Anexa o filtro de unidade a uma lista de condições. */
    public static function aplicar(array &$where, array &$params, string $alias, string $prefixo = 'ru'): void
    {
        $f = self::filtro($alias, $prefixo);
        if ($f['sql'] !== '') {
            $where[] = $f['sql'];
            $params += $f['params'];
        }
    }

    public static function pode(?int $unidadeId): bool
    {
        return UnidadeContextoService::podeUnidade((int) $unidadeId);
    }

    /**
     * O usuário tem acesso à unidade, mesmo que outra esteja marcada no topo
     * (ex.: destino de uma transferência). Sem unidade = só quem vê a escola toda.
     */
    public static function acessa(?int $unidadeId): bool
    {
        $ids = UnidadeContextoService::idsAcesso();
        if ($ids === null) {
            return true;
        }

        return (int) $unidadeId > 0 && in_array((int) $unidadeId, $ids, true);
    }

    /** A escola tem mais de uma unidade (mostra coluna e campo de unidade). */
    public static function varias(): bool
    {
        return count(self::nomes()) >= 2;
    }

    /**
     * Unidades que o usuário pode escolher num cadastro.
     *
     * @return list<array{id:int,nome:string}>
     */
    public static function opcoes(): array
    {
        $ids = UnidadeContextoService::idsAcesso();
        $saida = [];
        foreach (self::nomes() as $id => $nome) {
            if ($ids === null || in_array($id, $ids, true)) {
                $saida[] = ['id' => $id, 'nome' => $nome];
            }
        }

        return $saida;
    }

    /**
     * Unidade gravada num cadastro: a escolhida, se o usuário puder; senão a
     * marcada no topo; senão a atual. Escola com uma unidade usa sempre ela.
     * 0 = sem unidade (escola com várias e ninguém escolheu).
     */
    public static function paraGravar(int $escolha, int $atual = 0): int
    {
        $idsEscola = array_keys(self::nomes());
        $acesso = UnidadeContextoService::idsAcesso();

        return UnidadeContextoRegras::unidadeParaTurma(
            $idsEscola,
            $acesso,
            UnidadeContextoService::fixa(),
            UnidadeContextoService::ativa(),
            $escolha,
            $atual
        );
    }

    public static function nome(?int $id): string
    {
        $id = (int) $id;
        if ($id <= 0) {
            return '';
        }

        return self::nomes()[$id] ?? ('Unidade ' . $id);
    }

    /** Nome da unidade marcada no topo, ou "Todas as unidades". */
    public static function rotuloAtual(): string
    {
        $ativa = UnidadeContextoService::ativa();

        return $ativa > 0 ? self::nome($ativa) : 'Todas as unidades';
    }

    /** @return array<int,string> */
    public static function nomes(): array
    {
        if (self::$nomes !== null) {
            return self::$nomes;
        }
        self::$nomes = [];
        try {
            $db = Database::getInstance();
            if (!$db->tableExists('unidades')) {
                return self::$nomes;
            }
            $rows = $db->fetchAll(
                "SELECT id, nome FROM unidades WHERE ativo = 1 ORDER BY tipo = 'matriz' DESC, nome ASC"
            ) ?: [];
            foreach ($rows as $row) {
                $id = (int) ($row['id'] ?? 0);
                if ($id > 0) {
                    self::$nomes[$id] = trim((string) ($row['nome'] ?? '')) ?: ('Unidade ' . $id);
                }
            }
        } catch (\Throwable $e) {
            self::$nomes = [];
        }

        return self::$nomes;
    }
}
