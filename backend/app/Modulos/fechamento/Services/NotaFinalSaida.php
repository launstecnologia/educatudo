<?php

namespace App\Modulos\Fechamento\Services;

/**
 * Nota final de cada saída. Cada método lê o formato da própria tela
 * e chama o cálculo. O boletim Colag não usa esta classe.
 */
final class NotaFinalSaida
{
    /**
     * Geração do boletim: notas e colunas do layout do assistente.
     *
     * @param array<string,mixed> $regra
     * @param array<string,mixed> $notas
     * @param list<array<string,mixed>> $colunas
     * @return array{ma:?float,nf:?float,codigo:string,rotulo:string,avisos:list<string>}
     */
    public static function daGeracao(array $regra, array $notas, array $colunas, mixed $rf = null): array
    {
        $colunas = self::colunasLegiveis($colunas);

        return self::fechar($regra, LeituraCicloAnual::periodosParaCalculo($notas, $colunas), $rf ?? self::rfFinal($notas, $colunas));
    }

    /**
     * A média do período é a coluna calculada do grupo (b1, t2, s1).
     * Nota parcial no mesmo grupo não é essa média.
     * A média anual é a coluna calculada com as médias dos períodos.
     * A recuperação final é a coluna do grupo final. A nota final cita as duas.
     * O nome que a escola deu à coluna não entra nessa escolha.
     *
     * @param list<array<string,mixed>> $colunas
     * @return array{ma:string,rf:string,nf:string}
     */
    public static function codigosAnuais(array $colunas): array
    {
        $colunas = self::colunasLegiveis($colunas);
        $rf = '';
        $porPeriodo = [];
        foreach ($colunas as $col) {
            $codigo = trim((string) ($col['codigo'] ?? ''));
            if ($codigo === '') {
                continue;
            }
            $grupo = strtolower(trim((string) ($col['layout_group'] ?? '')));
            $tipo = strtolower(trim((string) ($col['layout_type'] ?? '')));
            if ($rf === '' && $grupo === 'final' && ($tipo === 'rec' || $tipo === 'recuperacao')) {
                $rf = $codigo;
            }
            if (preg_match('/^[bts]\d+$/', $grupo) === 1 && $tipo === 'media') {
                // MT e MF do período: a MA pode ser a média de qualquer uma das duas.
                $porPeriodo[$grupo][] = $col;
            }
        }
        $mediasPeriodo = [];
        foreach ($porPeriodo as $colsPeriodo) {
            // A MA pode ser a média das MT ou das MF: entra a escolhida de cada lado da REC.
            foreach ([false, true] as $depoisDaRec) {
                $calculada = '';
                $ultima = '';
                foreach ($colsPeriodo as $colPeriodo) {
                    $codigoPeriodo = trim((string) ($colPeriodo['codigo'] ?? ''));
                    if ($codigoPeriodo === '' || LeituraCicloAnual::mediaPosRecuperacao($colPeriodo) !== $depoisDaRec) {
                        continue;
                    }
                    $ultima = $codigoPeriodo;
                    if (strtolower(trim((string) ($colPeriodo['source_type'] ?? ''))) === 'calculado') {
                        $calculada = $codigoPeriodo;
                    }
                }
                $escolhida = $calculada !== '' ? $calculada : $ultima;
                if ($escolhida !== '') {
                    $mediasPeriodo[] = $escolhida;
                }
            }
        }
        $ma = '';
        foreach ($colunas as $col) {
            $codigo = trim((string) ($col['codigo'] ?? ''));
            $expr = strtolower(trim((string) ($col['expressao'] ?? '')));
            if ($codigo === '' || $expr === '' || strtolower(trim((string) ($col['source_type'] ?? ''))) !== 'calculado') {
                continue;
            }
            // A média do ano não é coluna de um período (a MF do período também cita a MT).
            if (preg_match('/^[bts]\d+$/', strtolower(trim((string) ($col['layout_group'] ?? '')))) === 1) {
                continue;
            }
            if (self::expressaoCita($expr, $rf) || !self::expressaoCitaAlgum($expr, $mediasPeriodo)) {
                continue;
            }
            $ma = $codigo;
            break;
        }
        $nf = '';
        foreach ($colunas as $col) {
            $codigo = trim((string) ($col['codigo'] ?? ''));
            $expr = strtolower(trim((string) ($col['expressao'] ?? '')));
            if ($codigo === '' || $expr === '' || $codigo === $ma) {
                continue;
            }
            if ($ma !== '' && $rf !== '' && self::expressaoCita($expr, $ma) && self::expressaoCita($expr, $rf)) {
                $nf = $codigo;
                break;
            }
        }
        if ($nf === '') {
            foreach ($colunas as $col) {
                $codigo = trim((string) ($col['codigo'] ?? ''));
                $grupo = strtolower(trim((string) ($col['layout_group'] ?? '')));
                $tipo = strtolower(trim((string) ($col['layout_type'] ?? '')));
                if ($codigo !== '' && $grupo === 'final' && $tipo === 'media') {
                    $nf = $codigo;
                    break;
                }
            }
        }

        return ['ma' => $ma, 'rf' => $rf, 'nf' => $nf];
    }

    /**
     * Troca a média anual e a nota final gravadas pela fórmula pelos números do fechamento.
     * A recuperação lançada e as médias de cada período ficam como estão.
     *
     * @param list<array<string,mixed>> $linhas
     * @param array{ma:string,rf:string,nf:string} $codigos
     * @param list<array<string,mixed>> $componentes
     * @return list<array<string,mixed>>
     */
    public static function aplicarAnuais(array $linhas, array $codigos, array $componentes, array $colunas = []): array
    {
        $porPeriodo = $colunas !== [] ? self::codigosDosPeriodos($colunas) : [];
        $ma = trim((string) ($codigos['ma'] ?? ''));
        $nf = trim((string) ($codigos['nf'] ?? ''));
        if ($ma === '' && $nf === '') {
            return $linhas;
        }
        $porId = [];
        $porNome = [];
        foreach ($componentes as $comp) {
            if (!is_array($comp)) {
                continue;
            }
            $id = (int) ($comp['materia_id'] ?? 0);
            $nome = mb_strtolower(trim((string) ($comp['materia_nome'] ?? $comp['nome'] ?? '')));
            if ($id > 0) {
                $porId[$id] = $comp;
            }
            if ($nome !== '') {
                $porNome[$nome] = $comp;
            }
        }
        foreach ($linhas as $i => $linha) {
            if (!is_array($linha)) {
                continue;
            }
            $id = (int) ($linha['materia_id'] ?? 0);
            $nome = mb_strtolower(trim((string) ($linha['materia_nome'] ?? $linha['nome'] ?? '')));
            $comp = ($id > 0 && isset($porId[$id])) ? $porId[$id] : ($porNome[$nome] ?? null);
            if (!is_array($comp)) {
                if (!empty($linha['eh_grupo_pai'])) {
                    // Área sem número no fechamento: sem a conta gravada no boletim (até a C3).
                    $notas = is_array($linha['notas'] ?? null) ? $linha['notas'] : [];
                    foreach ([$ma, $nf] as $codigo) {
                        if ($codigo !== '') {
                            $notas[$codigo] = null;
                        }
                    }
                    $linhas[$i]['notas'] = $notas;
                }
                continue;
            }
            $notas = is_array($linha['notas'] ?? null) ? $linha['notas'] : [];
            if ($ma !== '' && is_numeric($comp['media'] ?? null)) {
                $notas[$ma] = (float) $comp['media'];
            }
            if ($nf !== '' && is_numeric($comp['media_final'] ?? null)) {
                $notas[$nf] = (float) $comp['media_final'];
            }
            // Períodos do fechamento: MT arredondada e MF (média depois da REC do período).
            foreach ($porPeriodo as $numero => $cods) {
                $mt = $comp['mts_periodo'][$numero] ?? null;
                $mf = $comp['medias_periodo'][$numero] ?? null;
                if ($cods['mt'] !== '' && is_numeric($mt)) {
                    $notas[$cods['mt']] = (float) $mt;
                }
                if ($cods['mf'] !== '' && is_numeric($mf)) {
                    $notas[$cods['mf']] = (float) $mf;
                }
            }
            // Saída oficial mostra só nota que entrou na conta: RF de quem não foi convocado fica "—".
            if (($codigos['rf'] ?? '') !== '' && array_key_exists('rf_convocado', $comp) && $comp['rf_convocado'] === false) {
                $notas[$codigos['rf']] = null;
            }
            $linha['notas'] = $notas;
            $linhas[$i] = $linha;
        }

        return $linhas;
    }

    /**
     * Códigos da MT e da MF de cada período, pela ordem das colunas: a média antes da
     * coluna de REC do período é a MT, a média depois dela é a MF.
     *
     * @param list<array<string,mixed>> $colunas
     * @return array<int,array{mt:string,mf:string}>
     */
    public static function codigosDosPeriodos(array $colunas): array
    {
        $out = [];
        foreach (self::colunasLegiveis($colunas) as $col) {
            $grupo = strtolower(trim((string) ($col['layout_group'] ?? '')));
            $codigo = trim((string) ($col['codigo'] ?? ''));
            if ($codigo === '' || preg_match('/^[bts](\d+)$/', $grupo, $m) !== 1
                || strtolower(trim((string) ($col['layout_type'] ?? ''))) !== 'media') {
                continue;
            }
            $n = (int) $m[1];
            $out[$n] ??= ['mt' => '', 'mf' => ''];
            $out[$n][LeituraCicloAnual::mediaPosRecuperacao($col) ? 'mf' : 'mt'] = $codigo;
        }
        ksort($out);

        return $out;
    }

    /**
     * A área (mãe do grupo, ex.: Língua Portuguesa) é só cabeçalho até a regra da área (C3):
     * nome, carga horária e faltas. Nenhuma nota (períodos, REC, MA, RF, NF), porque o
     * fechamento aprova por parte e não calcula a área.
     *
     * @param list<array<string,mixed>> $linhas
     * @param list<array<string,mixed>> $colunas
     * @return list<array<string,mixed>>
     */
    public static function areaSoCabecalho(array $linhas, array $colunas): array
    {
        $faltas = [];
        $codigos = [];
        foreach (self::colunasLegiveis($colunas) as $col) {
            $codigo = trim((string) ($col['codigo'] ?? ''));
            if ($codigo === '') {
                continue;
            }
            $tipo = strtolower(trim((string) ($col['layout_type'] ?? '')));
            $fonte = strtolower(trim((string) ($col['source_type'] ?? '')));
            if ($tipo === 'faltas' || str_starts_with($fonte, 'faltas')) {
                $faltas[$codigo] = true;
            } else {
                $codigos[$codigo] = true;
            }
        }
        foreach ($linhas as $i => $linha) {
            if (!is_array($linha) || empty($linha['eh_grupo_pai'])) {
                continue;
            }
            $notas = is_array($linha['notas'] ?? null) ? $linha['notas'] : [];
            foreach (array_keys($notas + $codigos) as $codigo) {
                if (!isset($faltas[$codigo])) {
                    $notas[$codigo] = null;
                }
            }
            $linhas[$i]['notas'] = $notas;
        }

        return $linhas;
    }

    /**
     * Ano aberto: a média anual e a nota final de cada linha do boletim saem da regra
     * (daGeracao), e não da fórmula gravada. A linha da área (mãe do grupo, ex.: Língua
     * Portuguesa) não tem conta própria até a regra da área existir (C3): fica sem
     * número, e não com a média das médias sem a recuperação.
     *
     * @param array<string,mixed> $regra
     * @param list<array<string,mixed>> $linhas
     * @param list<array<string,mixed>> $colunasRegra
     * @return list<array<string,mixed>>
     */
    public static function paraAnoAberto(array $regra, array $linhas, array $colunasRegra): array
    {
        $codigos = self::codigosAnuais($colunasRegra);
        if ($codigos['ma'] === '' && $codigos['nf'] === '') {
            return $linhas;
        }
        $legiveis = self::colunasLegiveis($colunasRegra);
        $calc = [];
        foreach ($linhas as $i => $linha) {
            if (!is_array($linha)) {
                continue;
            }
            if (!empty($linha['eh_grupo_pai'])) {
                $notas = is_array($linha['notas'] ?? null) ? $linha['notas'] : [];
                foreach (['ma', 'nf'] as $papel) {
                    if ($codigos[$papel] !== '') {
                        $notas[$codigos[$papel]] = null;
                    }
                }
                $linhas[$i]['notas'] = $notas;
                continue;
            }
            $fechado = self::daGeracao($regra, is_array($linha['notas'] ?? null) ? $linha['notas'] : [], $legiveis);
            $calc[] = [
                'materia_id' => (int) ($linha['materia_id'] ?? 0),
                'materia_nome' => (string) ($linha['materia_nome'] ?? ''),
                'media' => $fechado['ma'],
                'media_final' => $fechado['nf'],
                'mts_periodo' => $fechado['mt'] ?? [],
                'medias_periodo' => $fechado['mf'] ?? [],
                'rf_convocado' => $fechado['nf'] !== null ? (bool) ($fechado['convocado'] ?? false) : null,
            ];
        }

        return self::aplicarAnuais($linhas, $codigos, $calc, $colunasRegra);
    }

    /**
     * O assistente guarda o grupo dentro de config.layout. A leitura do ciclo usa o campo direto.
     *
     * @param list<array<string,mixed>> $colunas
     * @return list<array<string,mixed>>
     */
    public static function colunasLegiveis(array $colunas): array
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

        return LeituraCicloAnual::marcarPosRecuperacao($colunas);
    }

    /**
     * @param array<string,mixed> $regra
     * @param array<int,array{media?:mixed,recuperacao?:mixed}> $bimestres
     * @return array{ma:?float,nf:?float,codigo:string,rotulo:string,avisos:list<string>}
     */
    public static function daFicha(array $regra, array $bimestres, mixed $rf): array
    {
        $periodos = [];
        foreach ($bimestres as $numero => $bimestre) {
            if (!is_array($bimestre) || !is_numeric($bimestre['media'] ?? null)) {
                continue;
            }
            $periodos[(int) $numero] = [
                'mt' => (float) $bimestre['media'],
                'rec' => isset($bimestre['recuperacao']) && is_numeric($bimestre['recuperacao'])
                    ? (float) $bimestre['recuperacao']
                    : null,
            ];
        }

        return self::fechar($regra, $periodos, $rf);
    }

    /**
     * @param array<string,mixed> $regra
     * @param array<int,array{mt?:mixed,rec?:mixed}> $periodos
     * @return array{ma:?float,nf:?float,codigo:string,rotulo:string,avisos:list<string>}
     */
    public static function daAta(array $regra, array $periodos, mixed $rf): array
    {
        return self::fechar($regra, $periodos, $rf);
    }

    /**
     * @param array<string,mixed> $regra
     * @param array<int,array{mt?:mixed,media?:mixed,rec?:mixed,recuperacao?:mixed}|float> $medias
     * @return array{ma:?float,nf:?float,codigo:string,rotulo:string,avisos:list<string>}
     */
    public static function doHistorico(array $regra, array $medias, mixed $rf): array
    {
        $periodos = [];
        foreach ($medias as $numero => $info) {
            if (is_array($info)) {
                $mt = $info['mt'] ?? $info['media'] ?? null;
                if (!is_numeric($mt)) {
                    continue;
                }
                $rec = $info['rec'] ?? $info['recuperacao'] ?? null;
                $periodos[(int) $numero] = [
                    'mt' => (float) $mt,
                    'rec' => is_numeric($rec) ? (float) $rec : null,
                ];
                continue;
            }
            if (is_numeric($info)) {
                $periodos[(int) $numero] = ['mt' => (float) $info, 'rec' => null];
            }
        }

        return self::fechar($regra, $periodos, $rf);
    }

    /**
     * @param array<string,mixed> $regra
     * @param array<int,array{nota?:mixed,media?:mixed,recuperacao?:mixed}|float> $celulas
     * @return array{ma:?float,nf:?float,codigo:string,rotulo:string,avisos:list<string>}
     */
    public static function doPortal(array $regra, array $celulas, mixed $rf): array
    {
        $bimestres = [];
        foreach ($celulas as $numero => $celula) {
            if (is_array($celula)) {
                $bimestres[(int) $numero] = [
                    'media' => $celula['nota'] ?? $celula['media'] ?? null,
                    'recuperacao' => $celula['recuperacao'] ?? null,
                ];
                continue;
            }
            $bimestres[(int) $numero] = ['media' => $celula, 'recuperacao' => null];
        }

        return self::daFicha($regra, $bimestres, $rf);
    }

    /**
     * @param array<string,mixed> $regra
     * @param array<int,array{mt?:mixed,rec?:mixed}> $periodos
     * @return array{ma:?float,nf:?float,codigo:string,rotulo:string,avisos:list<string>}
     */
    public static function doFechamento(array $regra, array $periodos, mixed $rf): array
    {
        return self::fechar($regra, $periodos, $rf);
    }

    /**
     * @param list<array<string,mixed>> $componentes
     * @return list<string>
     */
    public static function avisosDeColunas(array $componentes, string $efeito): array
    {
        $avisos = [];
        foreach ($componentes as $coluna) {
            if (!is_array($coluna)) {
                continue;
            }
            $config = is_array($coluna['config'] ?? null) ? $coluna['config'] : [];
            $expr = trim((string) ($coluna['expressao'] ?? $config['expressao'] ?? ''));
            if ($expr === '') {
                continue;
            }
            $aviso = CalculoResultadoService::formulaContradizRegra($expr, $efeito);
            if ($aviso === null) {
                continue;
            }
            $nome = trim((string) ($coluna['nome'] ?? $coluna['codigo'] ?? 'Coluna'));
            $avisos[] = $nome . ': ' . $aviso;
        }

        return $avisos;
    }

    /**
     * @param array<string,mixed> $regra
     * @param array<int,array{mt?:mixed,rec?:mixed}> $periodos
     * @return array{ma:?float,nf:?float,codigo:string,rotulo:string,avisos:list<string>}
     */
    private static function fechar(array $regra, array $periodos, mixed $rf): array
    {
        $vazio = ['ma' => null, 'nf' => null, 'codigo' => 'nao_avaliado', 'rotulo' => 'Não avaliado', 'avisos' => []];
        if ($periodos === []) {
            return $vazio;
        }
        if (!isset($regra['rec_final']) && !isset($regra['rec_periodo'])) {
            $regra = CalculoResultadoService::regraDoCadastro($regra);
        }
        $numeros = array_keys($periodos);
        $regra['periodos'] = $numeros !== [] ? max($numeros) : ($regra['periodos'] ?? 1);

        return CalculoResultadoService::fecharMedias($regra, $periodos, $rf);
    }

    /**
     * @param array<string,mixed> $notas
     * @param list<array<string,mixed>> $colunas
     */
    private static function rfFinal(array $notas, array $colunas): mixed
    {
        foreach ($colunas as $col) {
            if (!is_array($col)) {
                continue;
            }
            $grupo = strtolower(trim((string) ($col['layout_group'] ?? '')));
            $tipo = strtolower(trim((string) ($col['layout_type'] ?? '')));
            if ($grupo !== 'final' || ($tipo !== 'rec' && $tipo !== 'recuperacao')) {
                continue;
            }
            $codigo = trim((string) ($col['codigo'] ?? ''));
            if ($codigo !== '' && isset($notas[$codigo]) && is_numeric($notas[$codigo])) {
                return (float) $notas[$codigo];
            }
        }

        return null;
    }

    private static function expressaoCita(string $expr, string $codigo): bool
    {
        $codigo = strtolower(trim($codigo));
        if ($codigo === '' || $expr === '') {
            return false;
        }

        return preg_match('/(?<![a-z0-9_])' . preg_quote($codigo, '/') . '(?![a-z0-9_])/', $expr) === 1;
    }

    /**
     * @param list<string> $codigos
     */
    private static function expressaoCitaAlgum(string $expr, array $codigos): bool
    {
        foreach ($codigos as $codigo) {
            if (self::expressaoCita($expr, $codigo)) {
                return true;
            }
        }

        return false;
    }
}
