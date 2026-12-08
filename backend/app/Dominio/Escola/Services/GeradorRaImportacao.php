<?php

namespace App\Dominio\Escola\Services;

use App\Core\Database;
use App\Models\User\Student;

/**
 * Gera RA de importação no formato IMP{YY}{NNN} (YY = ano letivo, NNN sequencial por tenant/ano).
 */
class GeradorRaImportacao
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    /**
     * @param list<string> $ras Lista de valores de RA (ex.: do banco ou simulação em teste).
     */
    public static function proximoSequencialAPartirDeRas(array $ras, int $anoLetivo): int
    {
        $max = 0;
        foreach ($ras as $ra) {
            if (!is_string($ra) || $ra === '') {
                continue;
            }
            $seq = self::extrairSequencialFormatoLimpo($ra, $anoLetivo);
            if ($seq !== null && $seq > $max) {
                $max = $seq;
            }
        }

        return $max + 1;
    }

    public static function formatarRa(int $anoLetivo, int $sequencial): string
    {
        $yy = self::sufixoAno($anoLetivo);
        $seq = max(1, $sequencial);

        return 'IMP' . $yy . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
    }

    /**
     * @param list<string> $ras
     */
    public static function montarProximoRa(array $ras, int $anoLetivo): string
    {
        $seq = self::proximoSequencialAPartirDeRas($ras, $anoLetivo);

        return self::formatarRa($anoLetivo, $seq);
    }

    public function gerarParaImportacao(Student $studentModel, int $anoLetivo): string
    {
        $ano = $anoLetivo > 0 ? $anoLetivo : (int) date('Y');
        $ras = $this->listarRasFormatoLimpoDoAno($ano);
        $sequencial = self::proximoSequencialAPartirDeRas($ras, $ano);
        $tentativas = 0;

        do {
            $ra = self::formatarRa($ano, $sequencial);
            if (!$studentModel->raExists($ra)) {
                return substr($ra, 0, 50);
            }
            $sequencial++;
            $tentativas++;
        } while ($tentativas <= 1000);

        return substr(self::formatarRa($ano, $sequencial) . substr(uniqid(), -4), 0, 50);
    }

    /**
     * @return list<string>
     */
    private function listarRasFormatoLimpoDoAno(int $anoLetivo): array
    {
        $yy = self::sufixoAno($anoLetivo);
        $padrao = '^IMP' . $yy . '[0-9]{3}$';
        $rows = $this->db->fetchAll(
            'SELECT ra FROM alunos WHERE ra REGEXP :padrao',
            ['padrao' => $padrao]
        );

        $lista = [];
        foreach ($rows ?: [] as $row) {
            if (isset($row['ra']) && is_string($row['ra']) && $row['ra'] !== '') {
                $lista[] = $row['ra'];
            }
        }

        return $lista;
    }

    private static function sufixoAno(int $anoLetivo): string
    {
        $yy = abs($anoLetivo) % 100;

        return str_pad((string) $yy, 2, '0', STR_PAD_LEFT);
    }

    private static function extrairSequencialFormatoLimpo(string $ra, int $anoLetivo): ?int
    {
        $yy = self::sufixoAno($anoLetivo);
        $prefixo = 'IMP' . $yy;
        if (!str_starts_with(strtoupper($ra), $prefixo)) {
            return null;
        }
        $suffix = substr($ra, strlen($prefixo));
        if (!preg_match('/^\d{3}$/', $suffix)) {
            return null;
        }

        return (int) $suffix;
    }
}