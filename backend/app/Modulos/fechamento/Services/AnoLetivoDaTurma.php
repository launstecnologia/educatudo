<?php

namespace App\Modulos\Fechamento\Services;

use App\Core\Database;

/**
 * Ano letivo de uma tela ou documento de turma: o informado na URL/formulário vale;
 * sem ele, o ano da própria turma; sem turma, o ano corrente. Link sem ano (ex.: ficha
 * aberta do prontuário) não cai no ano corrente para turma de outro ano.
 */
final class AnoLetivoDaTurma
{
    public static function escolher(mixed $informado, ?int $daTurma, int $atual): int
    {
        if (is_numeric($informado) && (int) $informado > 0) {
            return (int) $informado;
        }
        if ($daTurma !== null && $daTurma > 0) {
            return $daTurma;
        }

        return $atual;
    }

    /**
     * @param array<string,mixed> $entrada $_GET ou $_POST
     */
    public static function daRequisicao(int $turmaId, array $entrada): int
    {
        $informado = $entrada['ano_letivo'] ?? null;
        $daTurma = null;
        if (!(is_numeric($informado) && (int) $informado > 0) && $turmaId > 0) {
            $daTurma = self::doBanco($turmaId);
        }

        return self::escolher($informado, $daTurma, (int) date('Y'));
    }

    private static function doBanco(int $turmaId): ?int
    {
        try {
            $row = Database::getInstance()->fetch(
                'SELECT al.ano FROM turmas t INNER JOIN ano_letivo al ON al.id = t.ano_letivo_id WHERE t.id = :id LIMIT 1',
                ['id' => $turmaId]
            );
        } catch (\Throwable $e) {
            return null;
        }

        return is_array($row) && (int) ($row['ano'] ?? 0) > 0 ? (int) $row['ano'] : null;
    }
}
