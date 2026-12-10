<?php

namespace App\Modulos\Boletim26Colag\Models;

use App\Core\Database;

/**
 * Texto da situação que a escola grava no boletim do Colag.
 * Uma linha por aluno, ano e referência do componente (id ou nome).
 */
class Boletim26ColagSituacao
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function tabelaPronta(): bool
    {
        try {
            $row = $this->db->fetch("SHOW TABLES LIKE 'boletim_colag_situacoes'");

            return $row !== false && $row !== null;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function colunaResultadoPronta(): bool
    {
        if (!$this->tabelaPronta()) {
            return false;
        }
        try {
            $rows = $this->db->fetchAll("SHOW COLUMNS FROM `boletim_colag_situacoes` LIKE 'resultado_final'");

            return !empty($rows);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @return array{situacoes:array<string,string>,resultados:array<string,float>}
     */
    public function ajustes(int $alunoId, int $ano): array
    {
        $vazio = ['situacoes' => [], 'resultados' => []];
        if (!$this->tabelaPronta() || $alunoId <= 0 || $ano < 2000) {
            return $vazio;
        }
        $comResultado = $this->colunaResultadoPronta();
        $sql = $comResultado
            ? 'SELECT referencia, situacao, resultado_final
                 FROM boletim_colag_situacoes
                WHERE aluno_id = :aluno_id
                  AND ano = :ano'
            : 'SELECT referencia, situacao
                 FROM boletim_colag_situacoes
                WHERE aluno_id = :aluno_id
                  AND ano = :ano';
        try {
            $rows = $this->db->fetchAll($sql, ['aluno_id' => $alunoId, 'ano' => $ano]);
        } catch (\Throwable $e) {
            return $vazio;
        }
        $situacoes = [];
        $resultados = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $referencia = trim((string) ($row['referencia'] ?? ''));
            if ($referencia === '') {
                continue;
            }
            $situacao = trim((string) ($row['situacao'] ?? ''));
            if ($situacao !== '') {
                $situacoes[$referencia] = $situacao;
            }
            if ($comResultado && is_numeric($row['resultado_final'] ?? null)) {
                $resultados[$referencia] = (float) $row['resultado_final'];
            }
        }

        return ['situacoes' => $situacoes, 'resultados' => $resultados];
    }

    /**
     * @param list<string> $referencias
     */
    public function gravar(int $alunoId, int $ano, array $referencias, string $situacao, int $usuarioId): void
    {
        foreach ($referencias as $referencia) {
            $referencia = trim((string) $referencia);
            if ($referencia === '') {
                continue;
            }
            $this->db->query(
                'INSERT INTO boletim_colag_situacoes (aluno_id, ano, referencia, situacao, usuario_id)
                 VALUES (:aluno_id, :ano, :referencia, :situacao, :usuario_id)
                 ON DUPLICATE KEY UPDATE situacao = VALUES(situacao), usuario_id = VALUES(usuario_id)',
                [
                    'aluno_id' => $alunoId,
                    'ano' => $ano,
                    'referencia' => $referencia,
                    'situacao' => $situacao,
                    'usuario_id' => $usuarioId,
                ]
            );
        }
    }

    /**
     * @param list<string> $referencias
     */
    public function apagar(int $alunoId, int $ano, array $referencias): void
    {
        foreach ($this->referenciasValidas($referencias) as $referencia) {
            if ($this->colunaResultadoPronta()) {
                $this->db->query(
                    'UPDATE boletim_colag_situacoes
                        SET situacao = :situacao
                      WHERE aluno_id = :aluno_id
                        AND ano = :ano
                        AND referencia = :referencia',
                    [
                        'situacao' => '',
                        'aluno_id' => $alunoId,
                        'ano' => $ano,
                        'referencia' => $referencia,
                    ]
                );
                $this->db->query(
                    'DELETE FROM boletim_colag_situacoes
                      WHERE aluno_id = :aluno_id
                        AND ano = :ano
                        AND referencia = :referencia
                        AND situacao = :situacao
                        AND resultado_final IS NULL',
                    [
                        'aluno_id' => $alunoId,
                        'ano' => $ano,
                        'referencia' => $referencia,
                        'situacao' => '',
                    ]
                );
                continue;
            }
            $this->db->query(
                'DELETE FROM boletim_colag_situacoes
                  WHERE aluno_id = :aluno_id
                    AND ano = :ano
                    AND referencia = :referencia',
                [
                    'aluno_id' => $alunoId,
                    'ano' => $ano,
                    'referencia' => $referencia,
                ]
            );
        }
    }

    /**
     * @param list<string> $referencias
     */
    public function gravarResultado(int $alunoId, int $ano, array $referencias, float $resultado, int $usuarioId): void
    {
        foreach ($this->referenciasValidas($referencias) as $referencia) {
            $this->db->query(
                'INSERT INTO boletim_colag_situacoes (aluno_id, ano, referencia, situacao, resultado_final, usuario_id)
                 VALUES (:aluno_id, :ano, :referencia, :situacao, :resultado_final, :usuario_id)
                 ON DUPLICATE KEY UPDATE resultado_final = VALUES(resultado_final), usuario_id = VALUES(usuario_id)',
                [
                    'aluno_id' => $alunoId,
                    'ano' => $ano,
                    'referencia' => $referencia,
                    'situacao' => '',
                    'resultado_final' => $resultado,
                    'usuario_id' => $usuarioId,
                ]
            );
        }
    }

    /**
     * @param list<string> $referencias
     */
    public function apagarResultado(int $alunoId, int $ano, array $referencias): void
    {
        foreach ($this->referenciasValidas($referencias) as $referencia) {
            $this->db->query(
                'UPDATE boletim_colag_situacoes
                    SET resultado_final = NULL
                  WHERE aluno_id = :aluno_id
                    AND ano = :ano
                    AND referencia = :referencia',
                [
                    'aluno_id' => $alunoId,
                    'ano' => $ano,
                    'referencia' => $referencia,
                ]
            );
            $this->db->query(
                'DELETE FROM boletim_colag_situacoes
                  WHERE aluno_id = :aluno_id
                    AND ano = :ano
                    AND referencia = :referencia
                    AND situacao = :situacao
                    AND resultado_final IS NULL',
                [
                    'aluno_id' => $alunoId,
                    'ano' => $ano,
                    'referencia' => $referencia,
                    'situacao' => '',
                ]
            );
        }
    }

    /**
     * @param list<string> $referencias
     * @return list<string>
     */
    private function referenciasValidas(array $referencias): array
    {
        $validas = [];
        foreach ($referencias as $referencia) {
            $referencia = trim((string) $referencia);
            if ($referencia !== '') {
                $validas[] = $referencia;
            }
        }

        return $validas;
    }
}
