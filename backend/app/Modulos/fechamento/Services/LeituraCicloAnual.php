<?php

namespace App\Modulos\Fechamento\Services;

/**
 * Lê o boletim anual já gravado e separa ausência, zero e nota de outra escola.
 * Não cria fórmula nova: usa a média do período que o layout já calculou.
 */
final class LeituraCicloAnual
{
    /**
     * Médias já calculadas de cada período do layout (bimestre, trimestre ou semestre).
     *
     * @param array<string,mixed> $notas
     * @param list<array<string,mixed>> $colunas
     * @param array<int,float> $externas
     * @return array<int, array{valor:float,origem:string,rotulo:string}>
     */
    public static function mediasDosPeriodos(array $notas, array $colunas, array $externas = []): array
    {
        $out = [];
        foreach (self::gruposDePeriodo($colunas) as $periodo => $grupo) {
            $cols = $grupo['colunas'];
            $prefixo = (string) $grupo['prefixo'];
            $temInterna = self::temLancamentoInterno($notas, $cols, (int) $periodo, $prefixo);
            if (!$temInterna && isset($externas[$periodo]) && is_numeric($externas[$periodo])) {
                $out[(int) $periodo] = [
                    'valor' => (float) $externas[$periodo],
                    'origem' => 'externa',
                    'rotulo' => $prefixo . $periodo,
                ];
                continue;
            }
            $mb = self::ultimaMedia($notas, $cols);
            if ($mb === null) {
                continue;
            }
            $out[(int) $periodo] = [
                'valor' => $mb,
                'origem' => 'interna',
                'rotulo' => $prefixo . $periodo,
            ];
        }

        return $out;
    }

    public static function resumir(array $notas, array $colunas, array $externas): array
    {
        $periodos = self::mediasDosPeriodos($notas, $colunas, $externas);
        $nums = [];
        $partes = [];
        foreach ($periodos as $info) {
            $nums[] = (float) $info['valor'];
            $texto = $info['rotulo'] . ' ' . self::formatar((float) $info['valor']);
            if ($info['origem'] === 'externa') {
                $texto .= ' (externa)';
            }
            $partes[] = $texto;
        }
        $media = $nums !== [] ? round(array_sum($nums) / count($nums), 2) : null;
        if ($media === null) {
            $media = self::numero($notas, self::codigoPorLayout($colunas, 'final', 'media'));
        }
        $recuperacao = self::numero($notas, self::codigoPorLayout($colunas, 'final', 'rec'));
        if ($nums === []) {
            $memoria = $media === null ? 'Sem média anual.' : 'Média anual ' . self::formatar($media) . '.';
        } else {
            $memoria = implode(' + ', $partes) . ' / ' . count($nums) . ' = ' . self::formatar($media ?? 0);
        }
        if ($recuperacao !== null) {
            $memoria .= ' Exame final ' . self::formatar($recuperacao) . '.';
        }

        return [
            'media' => $media,
            'recuperacao' => $recuperacao,
            'memoria' => $memoria,
        ];
    }

    /**
     * @param array<string,mixed> $notas
     * @param list<array<string,mixed>> $colunas
     */
    /**
     * @param list<array<string,mixed>> $colunas
     * @return array<int, array{prefixo:string,colunas:list<array<string,mixed>>}>
     */
    private static function gruposDePeriodo(array $colunas): array
    {
        $out = [];
        foreach ($colunas as $col) {
            if (!is_array($col)) {
                continue;
            }
            $grupo = strtolower(trim((string) ($col['layout_group'] ?? '')));
            if (preg_match('/^([bts])(\d+)$/', $grupo, $m) !== 1) {
                continue;
            }
            $periodo = (int) $m[2];
            if ($periodo < 1 || $periodo > 6) {
                continue;
            }
            if (!isset($out[$periodo])) {
                $out[$periodo] = [
                    'prefixo' => strtoupper($m[1]),
                    'colunas' => [],
                ];
            }
            $out[$periodo]['colunas'][] = $col;
        }
        ksort($out);

        return $out;
    }

    /**
     * @param array<string,mixed> $notas
     * @param list<array<string,mixed>> $colunas
     */
    private static function temLancamentoInterno(array $notas, array $colunas, int $periodo, string $prefixo = 'B'): bool
    {
        $letra = strtolower($prefixo);
        foreach (['pm', 'pb', 'tr'] as $sufixo) {
            if (self::numero($notas, $letra . $periodo . '_' . $sufixo) !== null) {
                return true;
            }
        }
        foreach ($colunas as $col) {
            $fonte = strtolower(trim((string) ($col['source_type'] ?? '')));
            if (!in_array($fonte, ['provas_sistema', 'manual', 'jornadas'], true)) {
                continue;
            }
            $codigo = trim((string) ($col['codigo'] ?? ''));
            if ($codigo !== '' && self::numero($notas, $codigo) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * A última coluna de média do período é a média depois da recuperação da etapa.
     *
     * @param array<string,mixed> $notas
     * @param list<array<string,mixed>> $colunas
     */
    private static function ultimaMedia(array $notas, array $colunas): ?float
    {
        $valor = null;
        $valorCalculado = null;
        foreach ($colunas as $col) {
            if (strtolower(trim((string) ($col['layout_type'] ?? ''))) !== 'media') {
                continue;
            }
            $codigo = trim((string) ($col['codigo'] ?? ''));
            $nota = self::numero($notas, $codigo);
            if ($nota === null) {
                continue;
            }
            $valor = $nota;
            if (strtolower(trim((string) ($col['source_type'] ?? ''))) === 'calculado') {
                $valorCalculado = $nota;
            }
        }

        return $valorCalculado ?? $valor;
    }

    /**
     * @param list<array<string,mixed>> $colunas
     */
    private static function codigoPorLayout(array $colunas, string $grupo, string $tipo): string
    {
        foreach ($colunas as $col) {
            if (!is_array($col)) {
                continue;
            }
            $g = strtolower(trim((string) ($col['layout_group'] ?? '')));
            $t = strtolower(trim((string) ($col['layout_type'] ?? '')));
            if ($g === $grupo && $t === $tipo) {
                return trim((string) ($col['codigo'] ?? ''));
            }
        }

        return '';
    }

    /**
     * @param array<string,mixed> $notas
     */
    private static function numero(array $notas, string $codigo): ?float
    {
        if ($codigo === '' || !array_key_exists($codigo, $notas) || !is_numeric($notas[$codigo])) {
            return null;
        }

        return (float) $notas[$codigo];
    }

    private static function formatar(float $valor): string
    {
        return number_format($valor, 1, ',', '');
    }
}
