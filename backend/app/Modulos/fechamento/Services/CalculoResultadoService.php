<?php

namespace App\Modulos\Fechamento\Services;

use App\Modulos\Presenca\Services\FrequencyService;

/**
 * Fonte única de média do período, média do ano, recuperação final, nota final,
 * situação e frequência. Boletim, fechamento, ficha, histórico, ata, conselho
 * e portal leem daqui. Não acessa banco.
 *
 * Os parâmetros C1–C9 entram na regra. O padrão de regra já salva reproduz o
 * efeito cadastrado; frequência que decide a situação é o total do ano.
 */
class CalculoResultadoService
{
    /** Aviso da decisão 20, quando a escola libera a aprovação pelo conselho abaixo dos 75% da LDB. */
    public const AVISO_LDB = 'Contraria a LDB, art. 24, VI: a aprovação exige ' . FrequencyService::MINIMO_LEGAL . '% de frequência no total de horas letivas.';

    /** O mínimo da lei escrito para a tela ("75%"), a partir de FrequencyService::MINIMO_LEGAL. */
    public static function minimoLegalTexto(): string
    {
        return number_format(FrequencyService::MINIMO_LEGAL, 0, ',', '.') . '%';
    }

    /**
     * @param array<string,mixed> $regra
     * @param array<string,array<string,mixed>> $componentes
     * @param array<string,mixed> $contexto
     * @return array<string,mixed>
     */
    public static function calcular(array $regra, array $componentes, array $contexto = []): array
    {
        $regra = self::completarRegra($regra);
        if (!empty($contexto['homologado'])) {
            return [
                'congelado' => true,
                'preliminar' => $contexto['resultado'] ?? null,
                'resultado' => $contexto['resultado'] ?? null,
                'resultado_oficial' => self::rotuloOficial($regra, (string) ($contexto['resultado'] ?? '')),
                'frequencia_decisao' => $contexto['frequencia_decisao'] ?? null,
                'avisos' => [],
                'avisos_convocacao' => [],
                'componentes' => is_array($contexto['snapshot'] ?? null) ? $contexto['snapshot'] : [],
            ];
        }

        $rot = self::rotulos($regra);
        $especiais = is_array($contexto['especiais'] ?? null) ? $contexto['especiais'] : [];
        if (isset($especiais['*']) && self::situacaoSemCalculo((string) $especiais['*'])) {
            $resultado = $rot[$especiais['*']];

            return [
                'congelado' => false,
                'preliminar' => $resultado,
                'resultado' => $resultado,
                'resultado_oficial' => self::rotuloOficial($regra, $resultado),
                'frequencia_decisao' => null,
                'avisos' => [],
                'avisos_convocacao' => [],
                'componentes' => [],
            ];
        }

        $base = [];
        $avisosComp = [];
        foreach ($componentes as $nome => $comp) {
            if (($especiais[$nome] ?? '') === 'dispensado') {
                continue;
            }
            $avisosComp[$nome] = [];
            $base[$nome] = self::periodos($regra, (array) ($comp['periodos'] ?? []), 'medias', $avisosComp[$nome]);
        }
        $abaixo = [];
        foreach ($base as $nome => $calc) {
            if ($calc['MA'] !== null && $regra['rf_efeito'] !== null && $calc['MA'] < $regra['rf_limiar']) {
                $abaixo[] = (string) $nome;
            }
        }
        $podeRf = $regra['rf_max_comp'] === null || count($abaixo) <= $regra['rf_max_comp'];
        $bruto = [];
        foreach ($componentes as $nome => $comp) {
            if (!isset($base[$nome])) {
                continue;
            }
            $ignorar = [];
            $bruto[$nome] = self::aplicaRf(
                $regra,
                self::periodos($regra, (array) ($comp['periodos'] ?? []), 'bruto', $ignorar),
                self::num($comp['rf'] ?? null),
                $podeRf,
                'bruto',
                $ignorar
            );
            $avisosComp[$nome] = [];
            $base[$nome] = self::aplicaRf(
                $regra,
                self::periodos($regra, (array) ($comp['periodos'] ?? []), 'medias', $avisosComp[$nome]),
                self::num($comp['rf'] ?? null),
                $podeRf,
                'medias',
                $avisosComp[$nome]
            );
        }

        $freq = self::separarFrequencias(self::contagens($componentes, $especiais), (string) $regra['frequencia_modo']);
        $linhas = [];
        $avisos = [];
        if (!$podeRf) {
            $avisos[] = count($abaixo) . ' componentes abaixo da média (' . implode(', ', $abaixo)
                . '): acima do limite de ' . $regra['rf_max_comp'] . ' para a RF';
        }
        foreach ($componentes as $nome => $comp) {
            if (($especiais[$nome] ?? '') === 'dispensado') {
                $linhas[$nome] = ['dispensado' => true, 'situacao' => $rot['dispensado'], 'nf' => null];
                continue;
            }
            $freqComp = $freq['por_chave'][$nome] ?? null;
            $sit = self::situacao($regra, $base[$nome], $freqComp);
            $sitBruta = self::situacao($regra, $bruto[$nome], $freqComp);
            if ($sit !== $sitBruta) {
                $avisosComp[$nome][] = 'DÚVIDA D1: arredondamento decide a situação (com arredondamento: ' . $sit . '; sem: ' . $sitBruta . ')';
            }
            foreach ($avisosComp[$nome] as $aviso) {
                $avisos[] = $nome . ': ' . $aviso;
            }
            $linhas[$nome] = [
                'dispensado' => false,
                'ma' => $base[$nome]['MA'],
                'nf' => $base[$nome]['NF'],
                'nf_bruta' => $bruto[$nome]['NF'],
                'convocado' => $base[$nome]['convocado_rf'],
                'rf' => $base[$nome]['RF'],
                'mf' => $base[$nome]['MF'],
                'mt' => $base[$nome]['MT'] ?? [],
                'frequencia_componente' => $freqComp,
                'situacao' => $sit,
                'codigo' => self::codigo($sit, $rot),
                'avisos' => $avisosComp[$nome],
            ];
        }

        $reprov = [];
        foreach ($linhas as $nome => $linha) {
            if (!empty($linha['dispensado'])) {
                continue;
            }
            if (in_array($linha['situacao'], [$rot['reprovado'], $rot['sem_rf'], $rot['reprovado_freq']], true)) {
                $reprov[] = (string) $nome;
            }
        }
        $freqOk = $freq['decisao'] === null || $freq['decisao'] >= (float) $regra['frequencia_minima'];
        $semNota = self::componentesNaoAvaliados($linhas, $rot);
        if ($linhas !== [] && self::todosNaoAvaliados($linhas, $rot)) {
            $preliminar = $rot['nao_avaliado'];
        } elseif ($semNota !== []) {
            // Componente ativo sem nota: o ano não fecha (Item 0-C, 10/12/2026), como no oráculo.
            $preliminar = $rot['notas_incompletas'];
        } elseif (!$freqOk) {
            $preliminar = $rot['retido_freq'];
        } elseif (!$podeRf && $reprov !== []) {
            $preliminar = $rot['retido'];
        } elseif ($reprov !== []) {
            $preliminar = $rot['reprovado'];
        } elseif (self::algum($linhas, $rot['aguardando_rf'])) {
            $preliminar = $rot['aguardando_rf'];
        } elseif (self::algumConvocado($linhas)) {
            $preliminar = $rot['aprovado_rf'];
        } else {
            $preliminar = $rot['aprovado'];
        }

        $resultado = $preliminar;
        $codigos = [];
        foreach ($linhas as $nome => $linha) {
            $codigos[$nome] = (string) ($linha['codigo'] ?? '');
        }
        $efeito = self::aplicarDecisaoConselho(
            $codigos,
            (string) ($contexto['decisao'] ?? ''),
            !self::abaixoDaLei($freq['geral'] ?? $freq['decisao']) || !empty($contexto['contraria_lei']),
            !$freqOk
        );
        foreach ($efeito['componentes'] as $nome => $codigo) {
            if ($codigo !== $codigos[$nome]) {
                $linhas[$nome]['situacao'] = $rot[$codigo] ?? $linhas[$nome]['situacao'];
                $linhas[$nome]['codigo'] = $codigo;
            }
        }
        if ($efeito['resultado'] !== null) {
            $resultado = $rot[$efeito['resultado']];
        }

        $marcados = is_array($contexto['marcados'] ?? null) ? $contexto['marcados'] : [];
        $convocados = [];
        foreach ($linhas as $nome => $linha) {
            if (!empty($linha['convocado'])) {
                $convocados[$nome] = true;
            }
        }
        $avisosConv = self::cruzarConvocacao($convocados, $marcados);

        return [
            'congelado' => false,
            'preliminar' => $preliminar,
            'resultado' => $resultado,
            'resultado_oficial' => self::rotuloOficial($regra, $resultado),
            'frequencia_decisao' => $freq['decisao'],
            'reprovado_em' => $reprov,
            'avisos' => $avisos,
            'avisos_convocacao' => $avisosConv,
            'componentes' => $linhas,
        ];
    }

    /**
     * Um componente a partir das médias do período que o boletim já compôs (MT)
     * e da recuperação lançada. A nota final não passa de novo por maior(MA, RF).
     *
     * @param array<string,mixed> $regra
     * @param array<int,array{mt:?float,rec:?float}> $periodos
     * @return array{ma:?float,nf:?float,convocado:bool,mf:array<int,float>,codigo:string,rotulo:string,avisos:list<string>}
     */
    public static function fecharMedias(array $regra, array $periodos, mixed $rf): array
    {
        $entrada = [];
        foreach ($periodos as $numero => $periodo) {
            if (!is_array($periodo)) {
                continue;
            }
            $entrada[(int) $numero] = [
                'mt' => $periodo['mt'] ?? null,
                'rec' => $periodo['rec'] ?? null,
                'instrumentos' => [],
            ];
        }
        $calc = self::calcular($regra, [
            'componente' => ['periodos' => $entrada, 'rf' => $rf],
        ]);
        $linha = $calc['componentes']['componente'] ?? [];

        return [
            'ma' => $linha['ma'] ?? null,
            'nf' => $linha['nf'] ?? null,
            'convocado' => !empty($linha['convocado']),
            // Média de cada período depois da recuperação do período (a que entra na MA).
            'mf' => array_filter(is_array($linha['mf'] ?? null) ? $linha['mf'] : [], static fn ($v) => $v !== null),
            // Média de cada período antes da recuperação, já arredondada pela regra (D1).
            'mt' => array_filter(is_array($linha['mt'] ?? null) ? $linha['mt'] : [], static fn ($v) => $v !== null),
            'codigo' => (string) ($linha['codigo'] ?? 'nao_avaliado'),
            'rotulo' => (string) ($linha['situacao'] ?? 'Não avaliado'),
            'avisos' => is_array($linha['avisos'] ?? null) ? $linha['avisos'] : [],
        ];
    }

    /** Situações do ano sem cálculo de nota: o aluno não cursou aqui (ou saiu). */
    public const SITUACOES_SEM_CALCULO = ['transferido', 'transferencia', 'nao_compareceu', 'deixou_de_frequentar', 'falecido', 'saida_sem_motivo'];

    public static function situacaoSemCalculo(?string $codigo): bool
    {
        return in_array(strtolower(trim((string) $codigo)), self::SITUACOES_SEM_CALCULO, true);
    }

    /**
     * Traduz a regra gravada e as recuperações da regra para o cálculo.
     * Efeito já gravado permanece. Frequência que decide nasce no total do ano.
     * Catraca nasce desligada.
     *
     * @param array<string,mixed> $regra
     * @param list<array<string,mixed>> $recuperacoes
     * @return array<string,mixed>
     */
    public static function regraDoCadastro(array $regra, array $recuperacoes = []): array
    {
        $casas = (int) ($regra['decimal_places'] ?? $regra['casas'] ?? 1);
        $modo = (string) ($regra['round_mode'] ?? '');
        $arred = match ($modo) {
            'half' => 'meio_ponto',
            'none' => 'half_up',
            default => (string) ($regra['arredondamento'] ?? 'half_up'),
        };
        if (!in_array($arred, ['half_up', 'truncar', 'para_cima', 'meio_ponto'], true)) {
            $arred = 'half_up';
        }
        $escopoBanco = (string) ($regra['escopo_arredondamento'] ?? '');
        $escopo = (string) ($regra['arredondamento_escopo'] ?? '');
        if ($escopo === '') {
            $escopo = $escopoBanco === 'so_final' ? 'so_final' : 'cada_media';
        }
        $efeitoLegado = self::mapearEfeito((string) ($regra['recuperacao_composicao'] ?? 'maior_nota'));
        $recPeriodo = ['efeito' => $efeitoLegado, 'abaixo_de' => $regra['media_minima'] ?? 6];
        $recFinal = ['efeito' => $efeitoLegado, 'abaixo_de' => $regra['media_minima'] ?? 6];
        foreach ($recuperacoes as $rec) {
            if (!is_array($rec)) {
                continue;
            }
            $bloco = [
                'efeito' => self::mapearEfeito((string) ($rec['efeito'] ?? '')),
                'abaixo_de' => $rec['nota_minima'] ?? ($regra['media_minima'] ?? 6),
            ];
            if (isset($rec['nota_maxima']) && is_numeric($rec['nota_maxima'])) {
                $bloco['teto'] = (float) $rec['nota_maxima'];
            }
            if (($rec['quando'] ?? '') === 'final') {
                $recFinal = $bloco;
            } else {
                $recPeriodo = $bloco;
            }
        }

        return self::completarRegra([
            // A regra cadastrada guarda o tipo do período; a quantidade sai dele (trimestre = 3).
            'periodos' => (int) ($regra['periodos'] ?? \App\Core\PeriodoLetivo::quantidade((string) ($regra['periodo_tipo'] ?? 'bimestre'))),
            'media_minima' => $regra['media_minima'] ?? 6,
            'casas' => $casas,
            'arredondamento' => $arred,
            'arredondamento_escopo' => $escopo,
            'frequencia_minima' => $regra['frequencia_minima'] ?? 75,
            'frequencia_modo' => (string) ($regra['frequencia_modo'] ?? 'total'),
            'pesos' => $regra['pesos'] ?? null,
            'pesos_periodos' => $regra['pesos_periodos'] ?? null,
            'rec_periodo' => $recPeriodo,
            'rec_final' => $recFinal,
            'nota_maxima' => $regra['nota_maxima'] ?? 10,
            'aprovacao_por' => $regra['aprovacao_por'] ?? 'parte',
            'presenca_conta' => !empty($regra['presenca_conta']),
            'rotulos' => is_array($regra['rotulos'] ?? null) ? $regra['rotulos'] : [],
            'rotulos_oficiais' => is_array($regra['rotulos_oficiais'] ?? null) ? $regra['rotulos_oficiais'] : [],
            'conselho' => $regra['conselho'] ?? null,
            'rf_max_comp' => $regra['rf_max_comp'] ?? ($recFinal['max_componentes'] ?? null),
        ]);
    }

    /**
     * @param array<string,mixed> $regra
     * @return array<string,mixed>
     */
    public static function completarRegra(array $regra): array
    {
        $media = (float) ($regra['media_minima'] ?? 6);
        $recPeriodo = is_array($regra['rec_periodo'] ?? null) ? $regra['rec_periodo'] : [];
        $recFinal = is_array($regra['rec_final'] ?? null) ? $regra['rec_final'] : null;
        $regra['periodos'] = max(1, (int) ($regra['periodos'] ?? 3));
        $regra['casas'] = (int) ($regra['casas'] ?? 1);
        $regra['arredondamento'] = (string) ($regra['arredondamento'] ?? 'half_up');
        $regra['arredondamento_escopo'] = (string) ($regra['arredondamento_escopo'] ?? 'cada_media');
        $regra['frequencia_minima'] = (float) ($regra['frequencia_minima'] ?? 75);
        $regra['frequencia_modo'] = (string) ($regra['frequencia_modo'] ?? 'total');
        $regra['nota_maxima'] = (float) ($regra['nota_maxima'] ?? 10);
        $regra['rec_efeito'] = (string) ($recPeriodo['efeito'] ?? 'maior');
        $regra['rec_limiar'] = (float) ($recPeriodo['abaixo_de'] ?? $media);
        $regra['rec_teto'] = isset($recPeriodo['teto']) && is_numeric($recPeriodo['teto']) ? (float) $recPeriodo['teto'] : null;
        $regra['rf_efeito'] = is_array($recFinal) ? (string) ($recFinal['efeito'] ?? 'maior') : null;
        $regra['rf_limiar'] = is_array($recFinal) ? (float) ($recFinal['abaixo_de'] ?? $media) : null;
        $regra['rf_max_comp'] = is_array($recFinal) && isset($recFinal['max_componentes']) && $recFinal['max_componentes'] !== null
            ? (int) $recFinal['max_componentes']
            : ($regra['rf_max_comp'] ?? null);
        $regra['media_apos_rf'] = is_array($recFinal) && isset($recFinal['media_apos']) && is_numeric($recFinal['media_apos'])
            ? (float) $recFinal['media_apos']
            : $media;
        $regra['media_minima'] = $media;
        $regra['presenca_conta'] = !empty($regra['presenca_conta']);
        if (!isset($regra['rotulos_oficiais']) || !is_array($regra['rotulos_oficiais'])) {
            $regra['rotulos_oficiais'] = [];
        }
        if (!array_key_exists('aprovado_conselho', $regra['rotulos_oficiais'])) {
            $regra['rotulos_oficiais']['aprovado_conselho'] = 'Aprovado';
        }

        return $regra;
    }

    /**
     * Coluna (por componente) e frequência que decide a situação.
     * Nenhuma tela soma: as contagens entram prontas e o percentual sai daqui.
     *
     * @param list<array{chave?:string|int,aulas?:int|float,faltas?:int|float}> $contagens
     * @return array{decisao:?float,por_chave:array<string|int,?float>}
     */
    public static function separarFrequencias(array $contagens, string $modo = 'total'): array
    {
        $porChave = [];
        $aulas = 0.0;
        $faltas = 0.0;
        $tem = false;
        foreach ($contagens as $item) {
            if (!is_array($item)) {
                continue;
            }
            $total = (float) ($item['aulas'] ?? 0);
            $falta = (float) ($item['faltas'] ?? 0);
            $chave = $item['chave'] ?? null;
            if ($total > 0) {
                $tem = true;
                $aulas += $total;
                $faltas += $falta;
                if ($chave !== null) {
                    $porChave[$chave] = round((100 * ($total - $falta)) / $total, 1);
                }
            } elseif ($chave !== null) {
                $porChave[$chave] = null;
            }
        }
        $decisao = null;
        $geral = $tem ? round((100 * ($aulas - $faltas)) / $aulas, 1) : null;
        if ($tem && ($modo === 'total' || $modo === '')) {
            $decisao = $geral;
        }

        // 'geral' é a frequência do total de aulas, sempre: o trinco da LDB olha ela (decisão 20).
        return ['decisao' => $decisao, 'por_chave' => $porChave, 'geral' => $geral];
    }

    /**
     * Lançamento consolidado do período vale; sem ele, o diário.
     * Presença (catraca) só entra se a regra ligou a opção.
     *
     * @param array{aulas:float,faltas:float}|null $consolidado
     * @param array{aulas:float,faltas:float}|null $diario
     * @param array{aulas:float,faltas:float}|null $presenca
     * @return array{origem:string,aulas:float,faltas:float}
     */
    public static function escolherFonteFrequencia(?array $consolidado, ?array $diario, bool $presencaConta, ?array $presenca): array
    {
        if (is_array($consolidado) && (float) ($consolidado['aulas'] ?? 0) > 0) {
            return ['origem' => 'lancamento', 'aulas' => (float) $consolidado['aulas'], 'faltas' => (float) ($consolidado['faltas'] ?? 0)];
        }
        if ($presencaConta && is_array($presenca) && (float) ($presenca['aulas'] ?? 0) > 0 && !is_array($diario)) {
            return ['origem' => 'presenca', 'aulas' => (float) $presenca['aulas'], 'faltas' => (float) ($presenca['faltas'] ?? 0)];
        }

        return [
            'origem' => 'diario',
            'aulas' => (float) ($diario['aulas'] ?? 0),
            'faltas' => (float) ($diario['faltas'] ?? 0),
        ];
    }

    /**
     * @return array{inicio:string,fim:string,origem:string}
     */
    public static function intervaloDoAnoLetivo(?string $inicio, ?string $fim, int $ano): array
    {
        $inicio = substr(trim((string) $inicio), 0, 10);
        $fim = substr(trim((string) $fim), 0, 10);
        $data = static fn (string $valor): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) === 1;
        if ($data($inicio) && $data($fim)) {
            return ['inicio' => $inicio, 'fim' => $fim, 'origem' => 'ano_letivo'];
        }

        return [
            'inicio' => sprintf('%04d-01-01', $ano),
            'fim' => sprintf('%04d-12-31', $ano),
            'origem' => 'civil',
        ];
    }

    /**
     * Marca fora da regra, ou falta de marca de quem a regra convocou.
     *
     * @param array<string,bool> $pelaRegra
     * @param array<string,string> $marcados componente => motivo
     * @return list<array{componente:string,tipo:string,motivo:string}>
     */
    public static function cruzarConvocacao(array $pelaRegra, array $marcados): array
    {
        $avisos = [];
        foreach ($marcados as $nome => $motivo) {
            if (!empty($pelaRegra[$nome])) {
                continue;
            }
            $avisos[] = [
                'componente' => (string) $nome,
                'tipo' => 'fora_da_regra',
                'motivo' => trim((string) $motivo) !== '' ? trim((string) $motivo) : 'Marcado na tela fora da regra',
            ];
        }
        foreach ($pelaRegra as $nome => $convocado) {
            if (!$convocado || array_key_exists($nome, $marcados)) {
                continue;
            }
            $avisos[] = [
                'componente' => (string) $nome,
                'tipo' => 'sem_marca',
                'motivo' => 'A regra convocou e a tela não marcou',
            ];
        }

        return $avisos;
    }

    public static function formulaContradizRegra(string $expressao, string $efeito): ?string
    {
        $texto = strtolower($expressao);
        $efeito = self::mapearEfeito($efeito);
        $fazMaior = str_contains($texto, 'max(') || str_contains($texto, 'maior');
        $fazMedia = str_contains($texto, '/2') || str_contains($texto, '/ 2');
        if ($efeito === 'media' && $fazMaior && !$fazMedia) {
            return 'A regra diz que a recuperação é (média + recuperação) / 2; esta coluna faz maior nota.';
        }
        if ($efeito === 'maior' && $fazMedia && !$fazMaior) {
            return 'A regra diz que a recuperação substitui se for maior; esta coluna faz a média.';
        }

        return null;
    }

    /**
     * @param array<string,mixed> $regra
     * @param array<string,float|null> $instrumentos
     */
    private static function mediaInstrumentos(array $regra, array $instrumentos): ?float
    {
        $vals = [];
        foreach ($instrumentos as $chave => $valor) {
            $n = self::num($valor);
            if ($n !== null) {
                $vals[(string) $chave] = $n;
            }
        }
        if ($vals === []) {
            return null;
        }
        $pesos = is_array($regra['pesos'] ?? null) ? $regra['pesos'] : null;
        if ($pesos) {
            $tot = 0.0;
            $soma = 0.0;
            foreach ($vals as $chave => $valor) {
                $peso = (float) ($pesos[$chave] ?? 0);
                $tot += $peso;
                $soma += $valor * $peso;
            }
            if ($tot <= 0) {
                return null;
            }

            return $soma / $tot;
        }

        return array_sum($vals) / count($vals);
    }

    /**
     * @param array<string,mixed> $regra
     * @param array<int,array<string,mixed>> $periodos
     * @param list<string> $avisos
     * @return array{MT:array<int,?float>,MF:array<int,?float>,MA:?float}
     */
    private static function periodos(array $regra, array $periodos, string $modo, array &$avisos): array
    {
        $mts = [];
        $mfs = [];
        $qtd = (int) $regra['periodos'];
        for ($n = 1; $n <= $qtd; $n++) {
            $p = $periodos[$n] ?? null;
            if (!is_array($p)) {
                $mts[$n] = null;
                $mfs[$n] = null;
                continue;
            }
            $mtInformado = self::num($p['mt'] ?? null);
            $mt = $mtInformado ?? self::mediaInstrumentos($regra, (array) ($p['instrumentos'] ?? []));
            $mt = self::arredondar($mt, $regra, $modo);
            $rec = self::num($p['rec'] ?? null);
            $mf = $mt;
            if ($rec !== null && $mt !== null && $mt < (float) $regra['rec_limiar']) {
                $mf = self::efeitoPeriodo($regra, $p, $mt, $rec, $n, $avisos);
                if ($regra['rec_teto'] !== null && $mf > $mt) {
                    $mf = max($mt, min($mf, (float) $regra['rec_teto']));
                }
                $mf = self::arredondar($mf, $regra, $modo);
            } elseif ($rec !== null && $mt !== null) {
                $avisos[] = 'REC do período ' . $n . ' lançada para quem não precisava (MT ' . self::fmt($mt) . ')';
            }
            $mts[$n] = $mt;
            $mfs[$n] = $mf;
        }
        $validos = [];
        foreach ($mfs as $n => $valor) {
            if ($valor !== null) {
                $validos[$n] = $valor;
            }
        }
        $ma = null;
        if ($validos !== []) {
            $pesos = is_array($regra['pesos_periodos'] ?? null) ? $regra['pesos_periodos'] : null;
            if ($pesos) {
                $soma = 0.0;
                $tot = 0.0;
                foreach ($validos as $n => $valor) {
                    $peso = (float) ($pesos[$n - 1] ?? 0);
                    $soma += $valor * $peso;
                    $tot += $peso;
                }
                $ma = $tot > 0 ? $soma / $tot : null;
            } else {
                $ma = array_sum($validos) / count($validos);
            }
            $ma = self::arredondar($ma, $regra, $modo);
        }

        return ['MT' => $mts, 'MF' => $mfs, 'MA' => $ma];
    }

    /**
     * @param array<string,mixed> $regra
     * @param array<string,mixed> $periodo
     * @param list<string> $avisos
     */
    private static function efeitoPeriodo(array $regra, array $periodo, float $mt, float $rec, int $n, array &$avisos): float
    {
        $efeito = (string) $regra['rec_efeito'];
        if ($efeito === 'maior') {
            return max($mt, $rec);
        }
        if ($efeito === 'media') {
            $mf = ($mt + $rec) / 2;
            if ($mf < $mt) {
                $avisos[] = 'DÚVIDA D2: no período ' . $n . ', (MT+REC)/2 baixa a nota (' . self::fmt($mt) . ' → ' . self::fmt($mf) . ')';
            }

            return $mf;
        }
        if ($efeito === 'soma') {
            $avisos[] = 'DÚVIDA D4: efeito soma da REC sem teto definido; usei a nota máxima';

            return min($mt + $rec, (float) $regra['nota_maxima']);
        }
        if ($efeito === 'menor_nota') {
            $inst = [];
            foreach ((array) ($periodo['instrumentos'] ?? []) as $chave => $valor) {
                $nro = self::num($valor);
                if ($nro !== null) {
                    $inst[(string) $chave] = $nro;
                }
            }
            if ($inst === []) {
                return max($mt, $rec);
            }
            $menorChave = array_key_first($inst);
            foreach ($inst as $chave => $valor) {
                if ($valor < $inst[$menorChave]) {
                    $menorChave = $chave;
                }
            }
            if ($rec > $inst[$menorChave]) {
                $inst[$menorChave] = $rec;
            }
            $mf = self::mediaInstrumentos($regra, $inst);

            return $mf ?? $mt;
        }

        return max($mt, $rec);
    }

    /**
     * @param array<string,mixed> $regra
     * @param array{MT:array<int,?float>,MF:array<int,?float>,MA:?float} $calc
     * @param list<string> $avisos
     * @return array{MT:array<int,?float>,MF:array<int,?float>,MA:?float,convocado_rf:bool,abaixo_sem_rf:bool,RF:?float,NF:?float}
     */
    private static function aplicaRf(array $regra, array $calc, ?float $rf, bool $podeRf, string $modo, array &$avisos): array
    {
        $ma = $calc['MA'];
        $abaixo = $ma !== null && $regra['rf_efeito'] !== null && $ma < (float) $regra['rf_limiar'];
        $convocado = $abaixo && $podeRf;
        $nf = $ma;
        if ($rf !== null && !$convocado) {
            $avisos[] = 'RF lançada para quem não devia ser convocado (MA ' . self::fmt($ma) . ')';
        }
        if ($convocado && $rf !== null && $ma !== null) {
            if ($regra['rf_efeito'] === 'maior') {
                $nf = max($ma, $rf);
            } elseif ($regra['rf_efeito'] === 'media_sem_baixar') {
                $nf = max($ma, ($ma + $rf) / 2);
            } else {
                $nf = ($ma + $rf) / 2;
                if ($nf < $ma && (float) $regra['media_apos_rf'] === (float) $regra['media_minima']) {
                    $avisos[] = 'DÚVIDA D2: (Média+RF)/2 baixa a nota (' . self::fmt($ma) . ' → ' . self::fmt($nf) . ')';
                }
            }
            $nf = self::arredondar($nf, $regra, $modo);
        }
        if ($modo === 'medias' && $regra['arredondamento_escopo'] === 'so_final') {
            $nf = self::arredondar($nf, $regra, 'final');
        }

        return $calc + [
            'convocado_rf' => $convocado,
            'abaixo_sem_rf' => $abaixo && !$podeRf,
            'RF' => $rf,
            'NF' => $nf,
        ];
    }

    /**
     * @param array<string,mixed> $regra
     * @param array{NF:?float,abaixo_sem_rf?:bool,convocado_rf?:bool,RF:?float} $calc
     */
    private static function situacao(array $regra, array $calc, ?float $freq): string
    {
        $rot = self::rotulos($regra);
        if ($calc['NF'] === null) {
            return $rot['nao_avaliado'];
        }
        if ($regra['frequencia_modo'] === 'componente' && $freq !== null && $freq < (float) $regra['frequencia_minima']) {
            return $rot['reprovado_freq'];
        }
        if (!empty($calc['abaixo_sem_rf'])) {
            return $rot['sem_rf'];
        }
        if (!empty($calc['convocado_rf'])) {
            if ($calc['RF'] === null) {
                return $rot['aguardando_rf'];
            }

            return $calc['NF'] >= (float) $regra['media_apos_rf'] ? $rot['aprovado_rf'] : $rot['reprovado'];
        }

        return $calc['NF'] >= (float) $regra['media_minima'] ? $rot['aprovado'] : $rot['reprovado'];
    }

    /**
     * Arredonda uma média como a regra manda para a média final (D1): casas e modo da regra,
     * qualquer que seja o escopo. É a mesma conta do fechamento; quem compara média com a
     * mínima fora do cálculo (aviso de risco) usa esta função antes de comparar.
     *
     * @param array<string,mixed> $regraCalc regraDoCadastro()
     */
    public static function arredondarMedia(?float $valor, array $regraCalc): ?float
    {
        $regraCalc['casas'] = (int) ($regraCalc['casas'] ?? 1);
        $regraCalc['arredondamento'] = (string) ($regraCalc['arredondamento'] ?? 'half_up');

        return self::arredondar($valor, $regraCalc, 'final');
    }

    /**
     * @param array<string,mixed> $regra
     */
    private static function arredondar(?float $valor, array $regra, string $modo): ?float
    {
        if ($valor === null || $modo === 'bruto' || ($modo === 'medias' && ($regra['arredondamento_escopo'] ?? '') === 'so_final')) {
            return $valor;
        }
        $casas = (int) $regra['casas'];
        $como = (string) $regra['arredondamento'];
        if ($como === 'meio_ponto') {
            return round(round($valor * 2, 0, PHP_ROUND_HALF_UP) / 2, $casas);
        }
        if ($como === 'truncar') {
            $fator = 10 ** $casas;

            return floor($valor * $fator + 1e-9) / $fator;
        }
        if ($como === 'para_cima') {
            $fator = 10 ** $casas;

            return ceil($valor * $fator - 1e-9) / $fator;
        }

        return round($valor, $casas, PHP_ROUND_HALF_UP);
    }

    /**
     * @param array<string,mixed> $regra
     * @return array<string,string>
     */
    private static function rotulos(array $regra): array
    {
        $base = [
            'aprovado' => 'Aprovado',
            'aprovado_rf' => 'Aprovado após recuperação',
            'aprovado_conselho' => 'Aprovado pelo Conselho',
            'reprovado' => 'Reprovado',
            'reprovado_freq' => 'Reprovado por frequência',
            'retido' => 'Retido',
            'retido_freq' => 'Retido por frequência',
            'sem_rf' => 'Reprovado (sem direito à RF)',
            'transferido' => 'Transferido',
            'nao_compareceu' => 'Não compareceu',
            'deixou_de_frequentar' => 'Deixou de frequentar',
            'nao_avaliado' => 'Não avaliado',
            'notas_incompletas' => 'Notas incompletas',
            'dispensado' => 'Dispensado',
            'aguardando_rf' => 'Aguardando RF',
        ];
        $custom = is_array($regra['rotulos'] ?? null) ? $regra['rotulos'] : [];
        foreach ($custom as $chave => $texto) {
            if (isset($base[$chave]) && is_string($texto) && $texto !== '') {
                $base[$chave] = $texto;
            }
        }

        return $base;
    }

    /**
     * Item 2: quem entra no conselho do ano, a fonte única da fila do conselho anual.
     *
     * Lê a linha do fechamento anual (depois da Recuperação Final) pela situação de cada
     * matéria ANTES da decisão do conselho, para que a decisão registrada não tire o aluno da
     * fila. Entra quem reprovou em alguma matéria no ano ou ficou abaixo da frequência mínima
     * da regra. Quem saiu da turma (situação sem cálculo) fica fora.
     *
     * Quem entra (ex.: só até 2 matérias) é a C6 do Bloco 5; até lá, entram todos os reprovados.
     *
     * @param array<string,mixed> $linha linha de ResultadoHomologacaoService::montarLinhaPreview
     * @return array{entra:bool,reprovadas:list<string>,frequencia_baixa:bool,percentual:?float,minimo:float}
     */
    public static function entradaNoConselhoDoAno(array $linha): array
    {
        $minimo = is_numeric($linha['regra']['frequencia_minima'] ?? null) ? (float) $linha['regra']['frequencia_minima'] : 75.0;
        $pct = is_numeric($linha['frequencia']['percentual'] ?? null) ? (float) $linha['frequencia']['percentual'] : null;
        $fora = ['entra' => false, 'reprovadas' => [], 'frequencia_baixa' => false, 'percentual' => $pct, 'minimo' => $minimo];
        if (!empty($linha['aluno']['transferido']) || self::situacaoSemCalculo((string) ($linha['situacao'] ?? ''))) {
            return $fora;
        }
        $reprovadas = [];
        foreach ((array) ($linha['componentes'] ?? []) as $comp) {
            if (!is_array($comp)) {
                continue;
            }
            // Snapshot homologado antigo não tem a situação de antes: "aprovado_conselho" veio de reprovado.
            $codigo = (string) ($comp['situacao_antes_conselho'] ?? $comp['situacao'] ?? '');
            if (in_array($codigo, ['reprovado_rendimento', 'reprovado_frequencia', 'aprovado_conselho'], true)) {
                $reprovadas[] = (string) ($comp['materia_nome'] ?? $comp['nome'] ?? '');
            }
        }
        $baixa = $pct !== null && $pct < $minimo;

        return [
            'entra' => $reprovadas !== [] || $baixa,
            'reprovadas' => $reprovadas,
            'frequencia_baixa' => $baixa,
            'percentual' => $pct,
            'minimo' => $minimo,
        ];
    }

    /**
     * Decisão 20 e ajuste 2: o trinco legal olha a frequência GERAL do ano (LDB, art. 24, VI:
     * 75% do total de horas letivas). O mínimo é o da lei (FrequencyService::MINIMO_LEGAL), não o
     * da escola. Reprovar por falta numa matéria, ou por um mínimo maior da escola, é regra da escola.
     */
    public static function abaixoDaLei($percentual): bool
    {
        return is_numeric($percentual) && (float) $percentual < FrequencyService::MINIMO_LEGAL;
    }

    /**
     * Situação de uma nota contra a mínima, para os quadros que mostram só a nota (app, vida
     * escolar). No período (número > 0) não existe "Reprovado" (ajuste 1 do Item 2): o nome vem de
     * ResultadoHomologacaoService::rotuloDoResultado.
     *
     * @return array{aprovado:?bool,texto:string}
     */
    public static function situacaoDaNota(?float $nota, float $minima, int $periodo = 0): array
    {
        $aprovado = \App\Modulos\RegrasAcademicas\Services\EscalaNota::aprovado($nota, $minima);
        if ($aprovado === null) {
            return ['aprovado' => null, 'texto' => ''];
        }
        // Decisão 23: no período o nome diz se atingiu a média; no ano, "Aprovado"/"Reprovado".
        $texto = ResultadoHomologacaoService::rotuloDoResultado(
            $aprovado ? 'aprovado' : 'reprovado',
            $aprovado ? ResultadoAcademicoService::rotuloDoCodigo('aprovado') : 'Reprovado',
            $periodo > 0 ? 'periodo' : 'ano',
            $periodo
        );

        return ['aprovado' => $aprovado, 'texto' => $texto];
    }

    /**
     * Situação do ano antes da decisão do conselho, para o "Manter: …" e o registro da deliberação.
     * Abaixo dos 75% da lei vale a frequência, mesmo que haja também matéria reprovada.
     *
     * @param array<string,mixed> $linha
     */
    public static function situacaoAntesDoConselho(array $linha): string
    {
        $entrada = self::entradaNoConselhoDoAno($linha);
        if (self::abaixoDaLei($entrada['percentual'])) {
            return 'reprovado_frequencia';
        }
        foreach ((array) ($linha['componentes'] ?? []) as $comp) {
            if (is_array($comp) && in_array((string) ($comp['situacao_antes_conselho'] ?? $comp['situacao'] ?? ''), ['reprovado_rendimento', 'aprovado_conselho'], true)) {
                return 'reprovado_rendimento';
            }
        }
        if ($entrada['reprovadas'] !== [] || $entrada['frequencia_baixa']) {
            return 'reprovado_frequencia';
        }
        $atual = (string) ($linha['situacao'] ?? '');

        return $atual === 'aprovado_conselho' ? 'reprovado_rendimento' : $atual;
    }

    /**
     * Correção 1 da volta do Item 2 (decisões 19 e 20): as decisões que o conselho do ano pode
     * registrar, pela causa. É a fonte única da tela e da validação no servidor.
     *
     * - Fora da fila: só "Manter".
     * - Frequência geral abaixo dos 75% da LDB: só "Manter" (o resultado de frequência). Com a
     *   liberação da escola na Regra de Aprovação (A1), também "Aprovado pelo Conselho", marcado
     *   como contrário à lei, com o aviso.
     * - Reprovado por rendimento, por falta numa matéria ou abaixo de um mínimo maior da escola:
     *   "Aprovado pelo Conselho" ou "Manter".
     *
     * Os nomes vêm da regra da escola. "Aprovado", "Recuperação" e "Transferido" não são decisão do
     * conselho do ano; "Retido" é o próprio "Manter".
     *
     * @param array<string,mixed> $linha linha do fechamento anual (montarLinhaPreview)
     * @return array{opcoes:array<string,string>,contraria_lei:list<string>,aviso:string,abaixo_da_lei:bool}
     */
    public static function decisoesDoConselhoDoAno(array $linha): array
    {
        $regra = is_array($linha['regra'] ?? null) ? $linha['regra'] : [];
        $entrada = self::entradaNoConselhoDoAno($linha);
        $abaixoDaLei = self::abaixoDaLei($entrada['percentual']);
        $manter = ['manter' => 'Manter: ' . ResultadoAcademicoService::rotuloDoCodigo(self::situacaoAntesDoConselho($linha), $regra)];
        $aprovar = ['aprovado_conselho' => ResultadoAcademicoService::rotuloDoCodigo('aprovado_conselho', $regra)];
        $resposta = ['opcoes' => $manter, 'contraria_lei' => [], 'aviso' => '', 'abaixo_da_lei' => $entrada['entra'] && $abaixoDaLei];
        if (!$entrada['entra']) {
            return $resposta;
        }
        if (!$abaixoDaLei) {
            $resposta['opcoes'] = $aprovar + $manter;

            return $resposta;
        }
        if (!empty($regra['conselho_abaixo_ldb'])) {
            $resposta['opcoes'] = $aprovar + $manter;
            $resposta['contraria_lei'] = ['aprovado_conselho'];
            $resposta['aviso'] = self::AVISO_LDB;
        }

        return $resposta;
    }

    /**
     * Efeito da decisão do conselho (D6), a fonte única para o fechamento e o cálculo.
     * Entra e sai só o código da situação de cada componente: a nota nunca passa por aqui.
     *
     * - "aprovado_conselho": as matérias reprovadas (por rendimento ou por falta na matéria, que é
     *   regra da escola, ajuste 2) mudam; o ano vira "aprovado_conselho" se nada continuar reprovado.
     *   Com o trinco legal fechado (frequência geral abaixo de 75% sem a liberação), nada muda.
     * - "retido": o ano vira "retido"; os componentes ficam como estavam.
     * - "manter" ou outra decisão: nada muda.
     *
     * @param array<array-key,string> $codigos
     * @param bool $trincoAberto frequência geral em 75% ou mais, ou aprovação liberada (contraria_lei)
     * @param bool $frequenciaAbaixoDaEscola frequência geral abaixo do mínimo maior da escola (decisão 20)
     * @return array{componentes:array<array-key,string>,resultado:?string}
     */
    public static function aplicarDecisaoConselho(array $codigos, string $decisao, bool $trincoAberto, bool $frequenciaAbaixoDaEscola = false): array
    {
        $decisao = trim($decisao);
        if ($decisao === 'retido') {
            return ['componentes' => $codigos, 'resultado' => 'retido'];
        }
        if ($decisao !== 'aprovado_conselho' || !$trincoAberto) {
            return ['componentes' => $codigos, 'resultado' => null];
        }
        $mudou = $frequenciaAbaixoDaEscola;
        foreach ($codigos as $chave => $codigo) {
            if ($codigo === 'reprovado_rendimento' || $codigo === 'reprovado_frequencia') {
                $codigos[$chave] = 'aprovado_conselho';
                $mudou = true;
            }
        }
        $aindaReprova = in_array('reprovado_rendimento', $codigos, true) || in_array('reprovado_frequencia', $codigos, true);

        return [
            'componentes' => $codigos,
            'resultado' => $mudou && !$aindaReprova ? 'aprovado_conselho' : null,
        ];
    }

    /**
     * Resultado nos documentos oficiais e para a família (D6, C5): decide pelo código
     * da situação. "aprovado_conselho" (ou "Aprovado_Conselho", do histórico) sai com o
     * nome oficial da regra, padrão "Aprovado". Os outros códigos mantêm o texto interno.
     * Sem código, compara o texto com os nomes internos que a regra conhece.
     *
     * @param array<string,mixed> $regra
     */
    public static function rotuloOficialDoCodigo(string $codigo, string $interno, array $regra = []): string
    {
        $chave = strtolower(trim($codigo));
        if ($chave === '') {
            return self::textoOficial($interno, $regra);
        }
        if ($chave !== 'aprovado_conselho') {
            return $interno;
        }
        $oficiais = is_array($regra['rotulos_oficiais'] ?? null) ? $regra['rotulos_oficiais'] : [];
        $oficial = $oficiais['aprovado_conselho'] ?? '';

        return is_string($oficial) && trim($oficial) !== '' ? trim($oficial) : 'Aprovado';
    }

    /**
     * Para quem só tem o texto: troca o nome interno de "aprovado pelo conselho"
     * (o padrão ou o que a regra deu) pelo nome oficial.
     *
     * @param array<string,mixed> $regra
     */
    public static function textoOficial(string $texto, array $regra = []): string
    {
        $texto = trim($texto);
        $internos = ['aprovado_conselho', 'aprovado pelo conselho'];
        $proprios = [
            self::rotulos($regra)['aprovado_conselho'],
            self::situacoesDaRegra($regra)['aprovado_conselho'] ?? '',
        ];
        foreach ($proprios as $nome) {
            if (is_string($nome) && trim($nome) !== '') {
                $internos[] = mb_strtolower(trim($nome), 'UTF-8');
            }
        }
        if (in_array(mb_strtolower($texto, 'UTF-8'), $internos, true)) {
            return self::rotuloOficialDoCodigo('aprovado_conselho', $texto, $regra);
        }

        return $texto;
    }

    /**
     * @param array<string,mixed> $regra
     * @return array<string,mixed>
     */
    private static function situacoesDaRegra(array $regra): array
    {
        $raw = $regra['situacoes_json'] ?? null;
        if (is_string($raw) && trim($raw) !== '') {
            $raw = json_decode($raw, true);
        }

        return is_array($raw) ? $raw : [];
    }

    public static function rotuloOficial(array $regra, string $interno): string
    {
        $rot = self::rotulos(self::completarRegra($regra));
        $oficiais = is_array($regra['rotulos_oficiais'] ?? null) ? $regra['rotulos_oficiais'] : ['aprovado_conselho' => 'Aprovado'];
        foreach ($rot as $chave => $texto) {
            if ($texto === $interno && isset($oficiais[$chave]) && is_string($oficiais[$chave]) && $oficiais[$chave] !== '') {
                return $oficiais[$chave];
            }
        }

        return $interno;
    }

    private static function codigo(string $situacao, array $rot): string
    {
        $mapa = [
            $rot['aprovado'] => 'aprovado',
            $rot['aprovado_rf'] => 'aprovado_recuperacao',
            $rot['aprovado_conselho'] => 'aprovado_conselho',
            $rot['reprovado'] => 'reprovado_rendimento',
            $rot['sem_rf'] => 'reprovado_rendimento',
            $rot['reprovado_freq'] => 'reprovado_frequencia',
            $rot['retido_freq'] => 'reprovado_frequencia',
            $rot['retido'] => 'reprovado_rendimento',
            $rot['aguardando_rf'] => 'exame_final',
            $rot['nao_avaliado'] => 'nao_avaliado',
            $rot['notas_incompletas'] => 'notas_incompletas',
            $rot['dispensado'] => 'dispensado',
            $rot['transferido'] => 'transferido',
        ];

        return $mapa[$situacao] ?? 'resultado_pendente';
    }

    /**
     * @param array<string,array<string,mixed>> $componentes
     * @param array<string,string> $especiais
     * @return list<array{chave:string,aulas:float,faltas:float}>
     */
    private static function contagens(array $componentes, array $especiais): array
    {
        $lista = [];
        foreach ($componentes as $nome => $comp) {
            if (($especiais[$nome] ?? '') === 'dispensado') {
                continue;
            }
            if (!isset($comp['aulas']) || $comp['aulas'] === '' || $comp['aulas'] === null) {
                continue;
            }
            $lista[] = [
                'chave' => (string) $nome,
                'aulas' => (float) $comp['aulas'],
                'faltas' => (float) ($comp['faltas'] ?? 0),
            ];
        }

        return $lista;
    }

    /**
     * @param array<string,array<string,mixed>> $linhas
     * @param array<string,string> $rot
     */
    private static function componentesNaoAvaliados(array $linhas, array $rot): array
    {
        $out = [];
        foreach ($linhas as $nome => $linha) {
            if (!empty($linha['dispensado'])) {
                continue;
            }
            if (($linha['situacao'] ?? '') === $rot['nao_avaliado']) {
                $out[] = (string) $nome;
            }
        }

        return $out;
    }

    /**
     * @param array<string,array<string,mixed>> $linhas
     * @param array<string,string> $rot
     */
    private static function todosNaoAvaliados(array $linhas, array $rot): bool
    {
        $ativos = 0;
        foreach ($linhas as $linha) {
            if (!empty($linha['dispensado'])) {
                continue;
            }
            $ativos++;
            if (($linha['situacao'] ?? '') !== $rot['nao_avaliado']) {
                return false;
            }
        }

        return $ativos > 0;
    }

    /**
     * @param array<string,array<string,mixed>> $linhas
     */
    private static function algum(array $linhas, string $situacao): bool
    {
        foreach ($linhas as $linha) {
            if (empty($linha['dispensado']) && ($linha['situacao'] ?? '') === $situacao) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string,array<string,mixed>> $linhas
     */
    private static function algumConvocado(array $linhas): bool
    {
        foreach ($linhas as $linha) {
            if (!empty($linha['convocado'])) {
                return true;
            }
        }

        return false;
    }

    private static function mapearEfeito(string $efeito): string
    {
        return match ($efeito) {
            'maior_nota', 'maior' => 'maior',
            'substitui_menor', 'menor_nota' => 'menor_nota',
            'composicao', 'media' => 'media',
            'media_sem_baixar' => 'media_sem_baixar',
            'soma' => 'soma',
            default => $efeito !== '' ? $efeito : 'maior',
        };
    }

    private static function num(mixed $valor): ?float
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if (is_string($valor)) {
            $valor = str_replace(',', '.', trim($valor));
        }
        if (!is_numeric($valor)) {
            return null;
        }

        return (float) $valor;
    }

    private static function fmt(?float $valor): string
    {
        if ($valor === null) {
            return '—';
        }

        return number_format($valor, 2, ',', '');
    }
}
