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

    /**
     * @return array<string, string>
     */
    public function doAluno(int $alunoId, int $ano): array
    {
        if (!$this->tabelaPronta() || $alunoId <= 0 || $ano < 2000) {
            return [];
        }
        try {
            $rows = $this->db->fetchAll(
                'SELECT referencia, situacao
                   FROM boletim_colag_situacoes
                  WHERE aluno_id = :aluno_id
                    AND ano = :ano',
                ['aluno_id' => $alunoId, 'ano' => $ano]
            );
        } catch (\Throwable $e) {
            return [];
        }
        $mapa = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $referencia = trim((string) ($row['referencia'] ?? ''));
            $situacao = trim((string) ($row['situacao'] ?? ''));
            if ($referencia === '' || $situacao === '') {
                continue;
            }
            $mapa[$referencia] = $situacao;
        }

        return $mapa;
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
        foreach ($referencias as $referencia) {
            $referencia = trim((string) $referencia);
            if ($referencia === '') {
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
}
