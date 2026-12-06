<?php
/**
 * Leitura do estado de TudiCoins no banco da escola, para a página Master → Escola → TudiCoins.
 * Só leitura. Cada bloco falha sozinho (tabela ou coluna ausente em escola com migration pendente).
 */

namespace App\Painel\Master\Services;

use App\Core\CreditosDecimalHelper;
use App\Core\CreditosModuleRegistry;

final class MasterEscolaTudiCoinsResumoService
{
    /**
     * @return array{
     *   ativos: array{aluno:int,professor:int,admin:int},
     *   carteiras: array<string,array{carteiras:int,escola:float,comprado:float}>,
     *   cortesia_disponivel: float,
     *   consumo_30d: float,
     *   consumo_30d_por_modulo: list<array{modulo_key:string,label:string,total:float,usos:int}>,
     *   ultimas: list<array<string,mixed>>
     * }
     */
    public static function carregar(\PDO $pdo): array
    {
        return [
            'ativos' => self::ativos($pdo),
            'carteiras' => self::carteiras($pdo),
            'cortesia_disponivel' => self::cortesiaDisponivel($pdo),
            'consumo_30d' => self::consumo30d($pdo),
            'consumo_30d_por_modulo' => self::consumoPorModulo($pdo),
            'ultimas' => self::ultimasMovimentacoes($pdo),
        ];
    }

    /** @return array{aluno:int,professor:int,admin:int} */
    private static function ativos(\PDO $pdo): array
    {
        $out = ['aluno' => 0, 'professor' => 0, 'admin' => 0];
        $consultas = [
            'aluno' => 'SELECT COUNT(*) FROM alunos WHERE ativo = 1',
            'professor' => 'SELECT COUNT(*) FROM professores WHERE ativo = 1',
            'admin' => "SELECT COUNT(*) FROM usuarios WHERE ativo = 1 AND tipo IN ('admin','admin_escola')",
        ];
        foreach ($consultas as $k => $sql) {
            try {
                $out[$k] = (int) $pdo->query($sql)->fetchColumn();
            } catch (\Throwable $e) {
                $out[$k] = 0;
            }
        }
        return $out;
    }

    /** @return array<string,array{carteiras:int,escola:float,comprado:float}> */
    private static function carteiras(\PDO $pdo): array
    {
        $out = [];
        try {
            $rows = $pdo->query(
                'SELECT user_type, COUNT(*) AS carteiras, COALESCE(SUM(saldo_escola), 0) AS escola, COALESCE(SUM(saldo_comprado), 0) AS comprado
                 FROM carteira_usuarios
                 GROUP BY user_type'
            )->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $out[(string) $r['user_type']] = [
                    'carteiras' => (int) $r['carteiras'],
                    'escola' => CreditosDecimalHelper::fromScalar($r['escola'], 0.0),
                    'comprado' => CreditosDecimalHelper::fromScalar($r['comprado'], 0.0),
                ];
            }
        } catch (\Throwable $e) {
            return [];
        }
        return $out;
    }

    private static function cortesiaDisponivel(\PDO $pdo): float
    {
        try {
            $v = $pdo->query(
                'SELECT COALESCE(SUM(valor_restante), 0)
                 FROM carteira_cortesia_lotes
                 WHERE cancelado = 0 AND inicio_em <= NOW() AND expira_em > NOW()'
            )->fetchColumn();
            return CreditosDecimalHelper::fromScalar($v, 0.0);
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    private static function consumo30d(\PDO $pdo): float
    {
        try {
            $v = $pdo->query(
                "SELECT COALESCE(SUM(-valor), 0) FROM carteira_movimentacoes
                 WHERE tipo = 'consumo' AND created_at >= (NOW() - INTERVAL 30 DAY)"
            )->fetchColumn();
            return CreditosDecimalHelper::fromScalar($v, 0.0);
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    /** @return list<array{modulo_key:string,label:string,total:float,usos:int}> */
    private static function consumoPorModulo(\PDO $pdo): array
    {
        try {
            $rows = $pdo->query(
                "SELECT modulo_key, SUM(-valor) AS total, COUNT(*) AS usos
                 FROM carteira_movimentacoes
                 WHERE tipo = 'consumo' AND created_at >= (NOW() - INTERVAL 30 DAY) AND modulo_key IS NOT NULL
                 GROUP BY modulo_key
                 ORDER BY total DESC
                 LIMIT 5"
            )->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $key = (string) $r['modulo_key'];
            $out[] = [
                'modulo_key' => $key,
                'label' => CreditosModuleRegistry::getLabel($key),
                'total' => CreditosDecimalHelper::fromScalar($r['total'], 0.0),
                'usos' => (int) $r['usos'],
            ];
        }
        return $out;
    }

    /** @return list<array<string,mixed>> */
    private static function ultimasMovimentacoes(\PDO $pdo): array
    {
        try {
            return $pdo->query(
                "SELECT user_type, user_id, tipo, valor, modulo_key, observacao, created_at
                 FROM carteira_movimentacoes
                 WHERE tipo <> 'consumo'
                 ORDER BY id DESC
                 LIMIT 12"
            )->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }
    }
}
