<?php

namespace App\Dominio\Escola\Services;

/**
 * Quem vê qual unidade no admin.
 *
 * A escola com uma unidade não filtra. Dev e diretor veem as duas.
 * Coordenador, secretaria, financeiro e AEE sem unidade marcada veem todas,
 * para não trancar quem já existia. Com uma unidade marcada, ficam nela.
 * Com duas ou mais, o seletor troca, e "Todas" junta só as que são deles.
 * Quem edita usuário preso a uma unidade não consegue soltar o outro na escola inteira.
 */
final class UnidadeContextoRegras
{
    /** @var list<string> */
    public const PERFIS_SEM_RESTRICAO = ['dev', 'diretor'];

    /**
     * @param list<array{id:int,nome:string}> $unidadesEscola
     * @param list<int> $unidadesUsuario
     * @return array{
     *   mostrar:bool,
     *   fixa:int,
     *   ativa:int,
     *   ids_filtro:?list<int>,
     *   ids_acesso:?list<int>,
     *   opcoes:list<array{id:int,nome:string}>,
     *   todas:bool,
     *   varias:bool
     * }
     */
    public static function resolver(array $unidadesEscola, array $unidadesUsuario, string $perfil, int $solicitada): array
    {
        $escolas = [];
        foreach ($unidadesEscola as $unidade) {
            $id = (int) ($unidade['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $escolas[$id] = [
                'id' => $id,
                'nome' => trim((string) ($unidade['nome'] ?? '')) !== ''
                    ? trim((string) $unidade['nome'])
                    : ('Unidade ' . $id),
            ];
        }
        $idsEscola = array_keys($escolas);
        $vazio = [
            'mostrar' => false,
            'fixa' => 0,
            'ativa' => 0,
            'ids_filtro' => null,
            'ids_acesso' => null,
            'opcoes' => array_values($escolas),
            'todas' => true,
            'varias' => false,
        ];
        if (count($idsEscola) < 2) {
            return $vazio;
        }

        $restrito = !in_array($perfil, self::PERFIS_SEM_RESTRICAO, true);
        $permitidas = [];
        if ($restrito) {
            foreach ($unidadesUsuario as $id) {
                $id = (int) $id;
                if (isset($escolas[$id])) {
                    $permitidas[$id] = $id;
                }
            }
            $permitidas = array_values($permitidas);
        }

        if (!$restrito || $permitidas === []) {
            $possiveis = $idsEscola;
            $veEscolaInteira = true;
        } else {
            $possiveis = $permitidas;
            $veEscolaInteira = false;
        }

        if (count($possiveis) === 1) {
            $unica = $possiveis[0];

            return [
                'mostrar' => false,
                'fixa' => $unica,
                'ativa' => $unica,
                'ids_filtro' => [$unica],
                'ids_acesso' => [$unica],
                'opcoes' => [$escolas[$unica]],
                'todas' => false,
                'varias' => true,
            ];
        }

        $acesso = $veEscolaInteira ? null : $possiveis;

        $ativa = 0;
        if ($solicitada > 0 && in_array($solicitada, $possiveis, true)) {
            $ativa = $solicitada;
        }
        $opcoes = [];
        foreach ($possiveis as $id) {
            $opcoes[] = $escolas[$id];
        }

        return [
            'mostrar' => true,
            'fixa' => 0,
            'ativa' => $ativa,
            'ids_filtro' => $ativa > 0 ? [$ativa] : ($veEscolaInteira ? null : $possiveis),
            'ids_acesso' => $acesso,
            'opcoes' => $opcoes,
            'todas' => $ativa === 0,
            'varias' => true,
        ];
    }

    /**
     * @param list<int> $postadas
     * @param list<int>|null $idsEditor null quando o editor vê a escola inteira
     * @param list<int> $idsEscola
     * @return list<int> vazio = sem restrição
     */
    public static function unidadesParaGravar(string $perfilAlvo, array $postadas, ?array $idsEditor, array $idsEscola): array
    {
        if (in_array($perfilAlvo, self::PERFIS_SEM_RESTRICAO, true)) {
            return [];
        }
        $validasEscola = [];
        foreach ($idsEscola as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $validasEscola[$id] = $id;
            }
        }
        $validas = [];
        foreach ($postadas as $id) {
            $id = (int) $id;
            if (isset($validasEscola[$id])) {
                $validas[$id] = $id;
            }
        }
        $validas = array_values($validas);
        if ($idsEditor === null) {
            return $validas;
        }
        $editor = [];
        foreach ($idsEditor as $id) {
            $id = (int) $id;
            if (isset($validasEscola[$id])) {
                $editor[$id] = $id;
            }
        }
        $editor = array_values($editor);
        $inter = array_values(array_intersect($validas, $editor));
        if ($inter === []) {
            return $editor;
        }

        return $inter;
    }

    /**
     * @param list<int> $idsEscola
     * @param list<int>|null $idsFiltro
     */
    public static function unidadeParaTurma(array $idsEscola, ?array $idsFiltro, int $fixa, int $ativa, int $escolha, int $atual): int
    {
        $idsEscola = array_values(array_unique(array_filter(array_map('intval', $idsEscola), static fn (int $id): bool => $id > 0)));
        if (count($idsEscola) === 1) {
            return $idsEscola[0];
        }
        if ($fixa > 0) {
            return $fixa;
        }
        $permitida = static function (int $id) use ($idsEscola, $idsFiltro): bool {
            if ($id <= 0 || !in_array($id, $idsEscola, true)) {
                return false;
            }
            if ($idsFiltro === null) {
                return true;
            }

            return in_array($id, $idsFiltro, true);
        };
        if ($permitida($escolha)) {
            return $escolha;
        }
        if ($permitida($ativa)) {
            return $ativa;
        }
        if ($permitida($atual)) {
            return $atual;
        }
        if (count($idsEscola) >= 2) {
            return 0;
        }

        return 0;
    }

    /**
     * @param list<int>|null $ids null = sem filtro
     * @return array{sql:string,params:array<string,int>}
     */
    public static function fragmento(?array $ids, string $alias, string $prefix): array
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/i', $alias) || !preg_match('/^[a-z][a-z0-9_]*$/i', $prefix)) {
            return ['sql' => '', 'params' => []];
        }
        if ($ids === null) {
            return ['sql' => '', 'params' => []];
        }
        $limpos = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $limpos[$id] = $id;
            }
        }
        $limpos = array_values($limpos);
        if ($limpos === []) {
            return ['sql' => '1=0', 'params' => []];
        }
        $marcas = [];
        $params = [];
        foreach ($limpos as $i => $id) {
            $chave = $prefix . '_' . $i;
            $marcas[] = ':' . $chave;
            $params[$chave] = $id;
        }

        return [
            'sql' => $alias . '.unidade_id IN (' . implode(', ', $marcas) . ')',
            'params' => $params,
        ];
    }
}
