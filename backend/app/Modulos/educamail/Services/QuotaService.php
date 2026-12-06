<?php

namespace App\Modulos\EducaMail\Services;

use PDO;

/**
 * Quotas atômicas no master. Cada reserva é um UPDATE condicional (contador < limite):
 * dois workers concorrentes nunca passam do limite. Minuto global reserva fatia para críticas.
 */
final class QuotaService
{
    public const MOTIVO_DIARIO = 'limite_diario';
    public const MOTIVO_MINUTO_ESCOLA = 'limite_minuto_escola';
    public const MOTIVO_MINUTO_GLOBAL = 'limite_minuto_global';
    public const MOTIVO_DIARIO_GLOBAL = 'limite_diario_global';

    public function __construct(private PDO $master)
    {
    }

    /**
     * @return string|null null = reservado; string = motivo da recusa
     */
    public function reservar(int $escolaId, string $categoria, array $controle, array $provedor, ?\DateTimeImmutable $agora = null): ?string
    {
        $agora ??= new \DateTimeImmutable();
        $dia = $agora->format('Y-m-d');
        $minuto = $agora->format('Y-m-d H:i:00');
        $coluna = ['critica' => 'limite_diario_critico', 'transacional' => 'limite_diario_transacional', 'marketing' => 'limite_diario_marketing'][$categoria] ?? '';
        $limiteDia = (int) ($controle[$coluna] ?? 0);
        $limiteMinEscola = (int) ($controle['limite_por_minuto'] ?? 60);
        $limiteMinGlobal = (int) ($provedor['limite_global_minuto'] ?? 600);
        $limiteDiaGlobal = (int) ($provedor['limite_global_diario'] ?? 45000);
        if ($categoria !== 'critica') {
            $limiteMinGlobal = (int) floor($limiteMinGlobal * (100 - (int) ($provedor['reserva_critica_percentual'] ?? 20)) / 100);
        }

        $this->master->beginTransaction();
        try {
            if (!$this->incrementar('educamail_uso_diario', ['escola_id' => $escolaId, 'dia' => $dia, 'categoria' => $categoria], 'reservados', $limiteDia)) {
                $this->master->rollBack();
                return self::MOTIVO_DIARIO;
            }
            if (!$this->incrementar('educamail_uso_diario', ['escola_id' => 0, 'dia' => $dia, 'categoria' => 'global'], 'reservados', $limiteDiaGlobal)) {
                $this->master->rollBack();
                return self::MOTIVO_DIARIO_GLOBAL;
            }
            if (!$this->incrementar('educamail_uso_minuto', ['escola_id' => $escolaId, 'minuto' => $minuto], 'enviados', $limiteMinEscola)) {
                $this->master->rollBack();
                return self::MOTIVO_MINUTO_ESCOLA;
            }
            if (!$this->incrementar('educamail_uso_minuto', ['escola_id' => 0, 'minuto' => $minuto], 'enviados', $limiteMinGlobal)) {
                $this->master->rollBack();
                return self::MOTIVO_MINUTO_GLOBAL;
            }
            $this->master->commit();
            return null;
        } catch (\Throwable $e) {
            if ($this->master->inTransaction()) {
                $this->master->rollBack();
            }
            throw $e;
        }
    }

    /** Conta o resultado de uma reserva; quando não saiu (falha antes do provedor), devolve a vaga do dia. */
    public function confirmar(int $escolaId, string $categoria, bool $aceito, bool $devolver, ?\DateTimeImmutable $agora = null): void
    {
        $dia = ($agora ?? new \DateTimeImmutable())->format('Y-m-d');
        $sql = $aceito
            ? 'UPDATE educamail_uso_diario SET aceitos = aceitos + 1 WHERE escola_id = :e AND dia = :d AND categoria = :c'
            : 'UPDATE educamail_uso_diario SET falhas = falhas + 1' . ($devolver ? ', reservados = GREATEST(reservados, 1) - 1' : '') . ' WHERE escola_id = :e AND dia = :d AND categoria = :c';
        $this->master->prepare($sql)->execute([':e' => $escolaId, ':d' => $dia, ':c' => $categoria]);
        if ($devolver && !$aceito) {
            $this->master->prepare("UPDATE educamail_uso_diario SET reservados = GREATEST(reservados, 1) - 1 WHERE escola_id = 0 AND dia = :d AND categoria = 'global'")
                ->execute([':d' => $dia]);
        }
    }

    public function usoDoDia(int $escolaId, ?string $dia = null): array
    {
        $st = $this->master->prepare('SELECT categoria, reservados, aceitos, falhas FROM educamail_uso_diario WHERE escola_id = :e AND dia = :d');
        $st->execute([':e' => $escolaId, ':d' => $dia ?? date('Y-m-d')]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $l) {
            $out[$l['categoria']] = $l;
        }
        return $out;
    }

    public function limparAntigos(int $diasMinuto = 2, int $diasDiario = 400): void
    {
        $this->master->prepare('DELETE FROM educamail_uso_minuto WHERE minuto < DATE_SUB(NOW(), INTERVAL :d DAY)')->execute([':d' => $diasMinuto]);
        $this->master->prepare('DELETE FROM educamail_uso_diario WHERE dia < DATE_SUB(CURDATE(), INTERVAL :d DAY)')->execute([':d' => $diasDiario]);
    }

    /** @param array<string,int|string> $chave */
    private function incrementar(string $tabela, array $chave, string $coluna, int $limite): bool
    {
        if ($limite <= 0) {
            return false;
        }
        $colunas = array_keys($chave);
        $marcadores = array_map(static fn($c) => ':' . $c, $colunas);
        $params = [];
        foreach ($chave as $c => $v) {
            $params[':' . $c] = $v;
        }
        $this->master->prepare('INSERT IGNORE INTO ' . $tabela . ' (' . implode(', ', $colunas) . ') VALUES (' . implode(', ', $marcadores) . ')')->execute($params);
        $where = implode(' AND ', array_map(static fn($c) => $c . ' = :' . $c, $colunas));
        $st = $this->master->prepare('UPDATE ' . $tabela . ' SET ' . $coluna . ' = ' . $coluna . ' + 1 WHERE ' . $where . ' AND ' . $coluna . ' < :limite');
        $st->execute($params + [':limite' => $limite]);
        return $st->rowCount() === 1;
    }
}
