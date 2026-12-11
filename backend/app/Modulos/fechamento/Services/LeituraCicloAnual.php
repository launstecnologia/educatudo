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

    /**
     * Médias do período (MT) e a recuperação da etapa, para o serviço único.
     *
     * @param array<string,mixed> $notas
     * @param list<array<string,mixed>> $colunas
     * @param array<int,float> $externas
     * @return array<int,array{mt:float,rec:?float}>
     */
    public static function periodosParaCalculo(array $notas, array $colunas, array $externas = []): array
    {
        $out = [];
        $colunas = self::marcarPosRecuperacao($colunas);
        foreach (self::gruposDePeriodo($colunas) as $periodo => $grupo) {
            $cols = $grupo['colunas'];
            $prefixo = (string) $grupo['prefixo'];
            $temInterna = self::temLancamentoInterno($notas, $cols, (int) $periodo, $prefixo);
            if (!$temInterna && isset($externas[$periodo]) && is_numeric($externas[$periodo])) {
                $out[(int) $periodo] = ['mt' => (float) $externas[$periodo], 'rec' => null];
                continue;
            }
            $rec = self::recuperacaoDoPeriodo($notas, $colunas, (int) $periodo);
            $antes = null;
            $depois = null;
            foreach ($cols as $col) {
                if (!is_array($col) || strtolower(trim((string) ($col['layout_type'] ?? ''))) !== 'media') {
                    continue;
                }
                $nota = self::numero($notas, trim((string) ($col['codigo'] ?? '')));
                if ($nota === null) {
                    continue;
                }
                if (self::mediaPosRecuperacao($col)) {
                    $depois = $nota;
                } else {
                    $antes = $nota;
                }
            }
            if ($antes !== null) {
                $out[(int) $periodo] = ['mt' => $antes, 'rec' => $rec];
                continue;
            }
            if ($depois === null) {
                continue;
            }
            $out[(int) $periodo] = ['mt' => $depois, 'rec' => null];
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
     * Média e recuperação de um período só (1º trimestre, 2º bimestre…).
     * Não mistura os outros períodos nem o exame final.
     *
     * @param array<string,mixed> $notas
     * @param list<array<string,mixed>> $colunas
     * @param array<int,float> $externas
     * @return array{media:?float,recuperacao:?float,memoria:string}
     */
    public static function doPeriodo(array $notas, array $colunas, int $numero, array $externas = []): array
    {
        $vazio = ['media' => null, 'media_final' => null, 'recuperacao' => null, 'memoria' => 'Sem média neste período.'];
        if ($numero < 1) {
            return $vazio;
        }
        $info = self::mediasDosPeriodos($notas, $colunas, $externas)[$numero] ?? null;
        // Defeito 6 (decisões 23 e 27): a média do período é a MT, antes da recuperação, pela mesma
        // separação antes/depois de periodosParaCalculo. A MF (última média calculada) fica em
        // media_final; a MA do ano continua usando a MF.
        $mediaFinal = is_array($info) && isset($info['valor']) && is_numeric($info['valor'])
            ? (float) $info['valor']
            : null;
        // Escola sem o padrão Educa (escopo do Item 2): a média do período como estava (a última calculada).
        $calc = \App\Core\PadraoEduca::ativo() ? (self::periodosParaCalculo($notas, $colunas, $externas)[$numero] ?? null) : null;
        $media = is_array($calc) && isset($calc['mt']) && is_numeric($calc['mt']) ? (float) $calc['mt'] : $mediaFinal;
        $rotulo = is_array($info) ? (string) ($info['rotulo'] ?? ('P' . $numero)) : ('P' . $numero);
        $recuperacao = self::recuperacaoDoPeriodo($notas, $colunas, $numero);
        if ($media === null && $recuperacao === null) {
            return $vazio;
        }
        $memoria = $media === null
            ? 'Sem média neste período.'
            : $rotulo . ' ' . self::formatar($media) . '.';
        if ($recuperacao !== null) {
            $memoria .= ' Recuperação ' . self::formatar($recuperacao) . '.';
        }

        return [
            'media' => $media,
            'media_final' => $mediaFinal,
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
        foreach (self::marcarPosRecuperacao($colunas) as $col) {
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
     * A coluna do assistente diz se a média já inclui a recuperação da etapa.
     * O número da célula não entra nessa decisão.
     *
     * @param array<string,mixed> $coluna
     */
    public static function mediaPosRecuperacao(array $coluna): bool
    {
        if (array_key_exists('media_pos_recuperacao', $coluna)) {
            return self::flag($coluna['media_pos_recuperacao']);
        }
        $config = is_array($coluna['config'] ?? null) ? $coluna['config'] : [];
        if (array_key_exists('media_pos_recuperacao', $config)) {
            return self::flag($config['media_pos_recuperacao']);
        }
        if (!empty($coluna['_depois_da_rec'])) {
            return true;
        }
        $expr = strtolower(trim((string) ($coluna['expressao'] ?? $config['expressao'] ?? '')));

        return $expr !== '' && (str_contains($expr, 'rec') || str_contains($expr, 'recuper'));
    }

    /**
     * No período, a média que vem depois da coluna de recuperação do período é a média
     * depois da recuperação (MF), qualquer que seja o nome ou a fórmula dela. Marca
     * explícita no cadastro continua valendo.
     *
     * @param list<array<string,mixed>> $colunas
     * @return list<array<string,mixed>>
     */
    public static function marcarPosRecuperacao(array $colunas): array
    {
        $colunas = self::recNoPeriodoEmQueEsta(self::normalizarColunas($colunas));
        $viuRec = [];
        foreach ($colunas as $i => $col) {
            if (!is_array($col)) {
                continue;
            }
            $grupo = strtolower(trim((string) ($col['layout_group'] ?? '')));
            if (preg_match('/^[bts]\d+$/', $grupo) !== 1) {
                continue;
            }
            $tipo = strtolower(trim((string) ($col['layout_type'] ?? '')));
            if ($tipo === 'rec' || $tipo === 'recuperacao') {
                $viuRec[$grupo] = true;
                continue;
            }
            if ($tipo === 'media' && !empty($viuRec[$grupo])) {
                $colunas[$i]['_depois_da_rec'] = true;
            }
        }

        return $colunas;
    }

    /**
     * Tipo, grupo e fórmula da coluna podem estar só no config (ou config_json):
     * leva para o topo, para toda leitura ver a mesma coluna.
     *
     * @param list<mixed> $colunas
     * @return list<mixed>
     */
    public static function normalizarColunas(array $colunas): array
    {
        foreach ($colunas as $i => $col) {
            if (!is_array($col)) {
                continue;
            }
            $cfg = is_array($col['config'] ?? null) ? $col['config'] : [];
            if ($cfg === []) {
                $bruto = $col['config_json'] ?? '';
                if (is_string($bruto) && trim($bruto) !== '') {
                    $decodificado = json_decode($bruto, true);
                    if (is_array($decodificado)) {
                        $cfg = $decodificado;
                        $col['config'] = $decodificado;
                    }
                }
            }
            $layout = is_array($cfg['layout'] ?? null) ? $cfg['layout'] : [];
            if (trim((string) ($col['layout_group'] ?? '')) === '') {
                $grupo = trim((string) ($layout['group'] ?? $cfg['layout_group'] ?? ''));
                if ($grupo !== '') {
                    $col['layout_group'] = $grupo;
                }
            }
            if (trim((string) ($col['layout_type'] ?? '')) === '') {
                $tipo = trim((string) ($layout['type'] ?? $cfg['layout_type'] ?? ''));
                if ($tipo !== '') {
                    $col['layout_type'] = $tipo;
                }
            }
            if (trim((string) ($col['expressao'] ?? '')) === '' && trim((string) ($cfg['expressao'] ?? '')) !== '') {
                $col['expressao'] = $cfg['expressao'];
            }
            $colunas[$i] = $col;
        }


        return $colunas;
    }

    /**
     * REC sem grupo de período, entre duas médias do mesmo período, é a REC daquele
     * período (layout MT · REC · MF). Fora disso (ex.: recuperação final no fim), fica como está.
     *
     * @param list<mixed> $colunas
     * @return list<mixed>
     */
    private static function recNoPeriodoEmQueEsta(array $colunas): array
    {
        $grupoDe = static function ($col): string {
            $g = is_array($col) ? strtolower(trim((string) ($col['layout_group'] ?? ''))) : '';

            return preg_match('/^[bts]\d+$/', $g) === 1 ? $g : '';
        };
        $chaves = array_keys($colunas);
        $total = count($chaves);
        foreach ($chaves as $pos => $i) {
            $col = $colunas[$i];
            if (!is_array($col)) {
                continue;
            }
            $tipo = strtolower(trim((string) ($col['layout_type'] ?? '')));
            if (($tipo !== 'rec' && $tipo !== 'recuperacao') || trim((string) ($col['layout_group'] ?? '')) !== '') {
                continue;
            }
            $antes = '';
            for ($k = $pos - 1; $k >= 0 && $antes === ''; $k--) {
                $antes = $grupoDe($colunas[$chaves[$k]]);
            }
            $depois = '';
            for ($k = $pos + 1; $k < $total && $depois === ''; $k++) {
                $depois = $grupoDe($colunas[$chaves[$k]]);
            }
            if ($antes !== '' && $antes === $depois) {
                $colunas[$i]['layout_group'] = $antes;
            }
        }

        return $colunas;
    }

    private static function flag(mixed $valor): bool
    {
        if (is_bool($valor)) {
            return $valor;
        }
        $texto = strtolower(trim((string) $valor));

        return in_array($texto, ['1', 'true', 'sim', 'yes'], true);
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
     * Recuperação da etapa (REC1, REC2…), não o exame final.
     *
     * @param array<string,mixed> $notas
     * @param list<array<string,mixed>> $colunas
     */
    private static function recuperacaoDoPeriodo(array $notas, array $colunas, int $numero): ?float
    {
        foreach ($colunas as $col) {
            if (!is_array($col)) {
                continue;
            }
            $grupo = strtolower(trim((string) ($col['layout_group'] ?? '')));
            $tipo = strtolower(trim((string) ($col['layout_type'] ?? '')));
            if (preg_match('/^[bts]' . $numero . '$/', $grupo) !== 1) {
                continue;
            }
            if ($tipo !== 'rec' && $tipo !== 'recuperacao') {
                continue;
            }
            $nota = self::numero($notas, trim((string) ($col['codigo'] ?? '')));
            if ($nota !== null) {
                return $nota;
            }
        }
        foreach ($notas as $codigo => $valor) {
            if (!is_numeric($valor)) {
                continue;
            }
            if (preg_match('/^rec' . $numero . '$/i', (string) $codigo) === 1) {
                return (float) $valor;
            }
        }

        return null;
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
