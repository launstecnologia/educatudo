<?php

namespace App\Modulos\DashboardGestao\Services;

/**
 * O que o painel lê da ficha do boletim.
 *
 * Nota do período: origem calculada, externa ou mista, com número. Vazia fica de fora.
 * Frequência: a chamada do diário, quando existe. Sem chamada, presença só sai se houver
 * aulas dadas. Sem aulas, o número é a média de faltas, e não um percentual.
 */
class LeituraFichaPainel
{
    /**
     * @return list<string>
     */
    public static function origensComNota(): array
    {
        return ['calculada', 'externa', 'mista'];
    }

    public static function sqlOrigemNota(string $alias): string
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/i', $alias)) {
            $alias = 'c';
        }

        return $alias . ".origem IN ('calculada', 'externa', 'mista')";
    }

    /**
     * @param list<float|int|string|null> $notas
     */
    public static function escala(array $notas): int
    {
        foreach ($notas as $nota) {
            if (is_numeric($nota) && (float) $nota > 10) {
                return 100;
            }
        }

        return 10;
    }

    /**
     * @param list<float|int|string|null> $notas
     * @return list<array{faixa:string,total:int}>
     */
    public static function faixas(array $notas): array
    {
        $escala = self::escala($notas);
        $cortes = $escala === 100 ? [30.0, 50.0, 70.0, 90.0] : [3.0, 5.0, 7.0, 9.0];
        $rotulos = $escala === 100
            ? ['0–30', '30,1–50', '50,1–70', '70,1–90', '90,1–100']
            : ['0–3', '3,1–5', '5,1–7', '7,1–9', '9,1–10'];
        $totais = [0, 0, 0, 0, 0];
        foreach ($notas as $nota) {
            if (!is_numeric($nota)) {
                continue;
            }
            $valor = (float) $nota;
            if ($valor <= $cortes[0]) {
                $totais[0]++;
            } elseif ($valor <= $cortes[1]) {
                $totais[1]++;
            } elseif ($valor <= $cortes[2]) {
                $totais[2]++;
            } elseif ($valor <= $cortes[3]) {
                $totais[3]++;
            } else {
                $totais[4]++;
            }
        }
        $out = [];
        foreach ($rotulos as $i => $faixa) {
            $out[] = ['faixa' => $faixa, 'total' => $totais[$i]];
        }

        return $out;
    }

    public static function percentualPresenca(int $aulas, int $faltas): ?float
    {
        if ($aulas <= 0) {
            return null;
        }

        return round(max(0, min(100, (1 - ($faltas / $aulas)) * 100)), 1);
    }

    /**
     * @param array{alunos?:int,faltas?:int,aulas?:int}|null $boletim
     * @return array{valor:?float,sufixo:string,vazio:?string,detalhe:string,modo:string}
     */
    public static function apresentarFrequencia(?float $percentualDiario, ?array $boletim): array
    {
        if ($percentualDiario !== null) {
            return [
                'valor' => $percentualDiario,
                'sufixo' => '%',
                'vazio' => null,
                'detalhe' => 'média no período',
                'modo' => 'chamada',
            ];
        }

        $aulas = (int) ($boletim['aulas'] ?? 0);
        $faltas = (int) ($boletim['faltas'] ?? 0);
        $alunos = (int) ($boletim['alunos'] ?? 0);
        $percentual = self::percentualPresenca($aulas, $faltas);
        if ($percentual !== null) {
            return [
                'valor' => $percentual,
                'sufixo' => '%',
                'vazio' => null,
                'detalhe' => 'presença pelas faltas e aulas do boletim',
                'modo' => 'boletim_percentual',
            ];
        }

        if ($alunos > 0) {
            return [
                'valor' => round($faltas / $alunos, 1),
                'sufixo' => '',
                'vazio' => null,
                'detalhe' => 'média de faltas no boletim',
                'modo' => 'boletim_faltas',
            ];
        }

        return [
            'valor' => null,
            'sufixo' => '',
            'vazio' => 'Sem chamada',
            'detalhe' => 'média no período',
            'modo' => 'vazio',
        ];
    }
}
