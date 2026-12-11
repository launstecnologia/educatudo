<?php

namespace App\Modulos\Fechamento\Services;

use App\Core\RedisCache;
use App\Modulos\Presenca\Services\FrequenciaOficialService;
use App\Modulos\Presenca\Services\FrequencyService;

/**
 * Aviso de risco durante o ano (decisão 21 do Item 2).
 *
 * Fonte única do aviso: o painel "Alunos em risco" do Fechamento, o contador do painel da
 * coordenação e o selo do perfil do aluno leem daqui. Só coordenação e direção veem
 * (permissão de Resultados Finais). Nada vai à família.
 *
 * - Frequência: a frequência oficial (FrequenciaOficialService), do início do ano até a data,
 *   no geral e, quando a regra da escola reprova por falta na matéria, por matéria (C3).
 *   "Atenção" abaixo do limite de atenção (80% por padrão) e "perigo" abaixo do limite de perigo
 *   (o mínimo da lei, 75%). Também é "perigo" quando o aluno não chega ao limite nem com presença
 *   em todas as aulas previstas que faltam no ano.
 * - Notas: a média parcial do ano com só os períodos já encerrados (C2), pela mesma conta do
 *   fechamento (CalculoResultadoService::fecharMedias sobre as médias de período da linha do
 *   fechamento anual), comparada com a média mínima da regra. "Atenção" com uma matéria abaixo,
 *   "perigo" a partir do limite de matérias (3 por padrão).
 * - Limites: os da Regra de Aprovação da escola, com versão e motivo; vazios = padrão.
 */
class RiscoAcademicoService
{
    public const NIVEIS = ['perigo' => 'Perigo', 'atencao' => 'Atenção'];

    public const MOTIVOS = [
        'frequencia' => 'Frequência geral',
        'frequencia_materia' => 'Frequência na matéria',
        'nota' => 'Média parcial',
    ];

    public const FREQ_ATENCAO_PADRAO = 80.0;
    public const MATERIAS_PERIGO_PADRAO = 3;

    private const CACHE_TTL = 600;

    /** Decisão 25: permissão própria do aviso (matriz de perfis); padrão coordenação e direção. */
    public const PERMISSAO = 'alunos_em_risco';

    /**
     * Decisão 25 só com o padrão Educa (escopo do Item 2). Na escola sem ele, o aviso segue a permissão
     * de Resultados Finais, como era (decisão 21).
     */
    /** Decisão 25: o aviso liberado aos professores (só com o padrão Educa). */
    public static function professorLiberado(): bool
    {
        return \App\Core\PadraoEduca::ativo()
            && (string) \App\Core\LayoutHelper::get(self::CHAVE_PROFESSOR, '0') === '1';
    }

    public static function permissao(): string
    {
        return \App\Core\PadraoEduca::ativo() ? self::PERMISSAO : 'resultados_finais';
    }
    /** Decisão 25: a escola libera o aviso ao professor (só as turmas e matérias dele). Padrão: desligado. */
    public const CHAVE_PROFESSOR = 'module_professor_alunos_risco';

    private ?ResultadoHomologacaoService $homologacao;
    private ?FrequenciaOficialService $frequencia;
    /** @var null|callable(int,string,string):array<int,int> */
    private $previstas;
    /** @var null|callable(int,string):list<int> */
    private $encerrados;
    /** Quantidade de períodos do ano (injetada nos testes). */
    private ?int $totalPeriodos;
    /** Com fonte injetada (testes), não usa o cache. */
    private bool $semCache;

    public function __construct(
        ?ResultadoHomologacaoService $homologacao = null,
        ?FrequenciaOficialService $frequencia = null,
        ?callable $previstas = null,
        ?callable $encerrados = null,
        ?int $totalPeriodos = null
    ) {
        $this->encerrados = $encerrados;
        $this->totalPeriodos = $totalPeriodos;
        $this->homologacao = $homologacao;
        $this->frequencia = $frequencia;
        $this->previstas = $previstas;
        $this->semCache = $homologacao !== null || $frequencia !== null || $previstas !== null || $totalPeriodos !== null;
    }

    /**
     * Limites do aviso pela regra da escola. Campo vazio = padrão.
     *
     * @param array<string,mixed> $regra
     * @return array{freq_atencao:float,freq_perigo:float,materias_perigo:int}
     */
    public static function limites(array $regra): array
    {
        $num = static fn ($v): ?float => is_numeric($v) ? (float) $v : null;

        return [
            'freq_atencao' => $num($regra['risco_freq_atencao'] ?? null) ?? self::FREQ_ATENCAO_PADRAO,
            'freq_perigo' => $num($regra['risco_freq_perigo'] ?? null) ?? FrequencyService::MINIMO_LEGAL,
            'materias_perigo' => max(1, (int) ($num($regra['risco_materias_perigo'] ?? null) ?? self::MATERIAS_PERIGO_PADRAO)),
        ];
    }

    /**
     * Quantas aulas seguidas com presença o aluno precisa para chegar ao limite. 0 = já chegou.
     */
    public static function aulasParaChegar(float $aulas, float $faltas, float $limite): int
    {
        if ($limite >= 100.0) {
            return $faltas > 0 ? PHP_INT_MAX : 0;
        }
        // (aulas + n - faltas) / (aulas + n) >= limite/100  →  n >= faltas / (1 - limite/100) - aulas
        $n = $faltas / (1 - $limite / 100) - $aulas;

        return $n <= 0 ? 0 : (int) ceil(round($n, 6));
    }

    /**
     * Quantas faltas ainda cabem no ano, contando as aulas previstas que faltam, até o limite.
     */
    public static function faltasQueCabem(float $aulasDoAno, float $faltas, float $limite): int
    {
        $cabem = $aulasDoAno * (1 - $limite / 100) - $faltas;

        return $cabem <= 0 ? 0 : (int) floor(round($cabem, 6));
    }

    /**
     * Classificação de um aluno. Sem efeito em nota, situação ou documento: é só o aviso.
     *
     * @param array{
     *   frequencia?:array{aulas:float|int,faltas:float|int,restantes?:float|int},
     *   por_materia?:array<string,array{aulas:float|int,faltas:float|int,restantes?:float|int}>,
     *   reprova_por_materia?:bool,
     *   medias?:array<string,float|null>,
     *   nota_minima?:float|null
     * } $aluno
     * @param array{freq_atencao:float,freq_perigo:float,materias_perigo:int} $limites
     * @return array{nivel:?string,motivos:list<array{tipo:string,nivel:string,texto:string}>}
     */
    public static function classificar(array $aluno, array $limites): array
    {
        $motivos = [];
        // Decisão 25: cada motivo de matéria leva o id dela, para o professor ver só as matérias dele.
        $ids = is_array($aluno['materia_ids'] ?? null) ? $aluno['materia_ids'] : [];
        $freq = $aluno['frequencia'] ?? null;
        if (is_array($freq)) {
            $m = self::motivoDeFrequencia('frequencia', 'Frequência geral', $freq, $limites);
            if ($m !== null) {
                $motivos[] = $m;
            }
        }
        if (!empty($aluno['reprova_por_materia'])) {
            foreach ((array) ($aluno['por_materia'] ?? []) as $nome => $f) {
                if (!is_array($f)) {
                    continue;
                }
                $m = self::motivoDeFrequencia('frequencia_materia', 'Frequência em ' . $nome, $f, $limites);
                if ($m !== null) {
                    $m['materia_id'] = (int) ($ids[$nome] ?? 0);
                    $motivos[] = $m;
                }
            }
        }

        $minima = $aluno['nota_minima'] ?? null;
        // O texto mostra as casas da regra: o valor comparado é o mesmo que aparece.
        $casas = isset($aluno['casas']) && is_numeric($aluno['casas']) && \App\Core\PadraoEduca::ativo() ? (int) $aluno['casas'] : 1;
        if (is_numeric($minima)) {
            $abaixo = [];
            foreach ((array) ($aluno['medias'] ?? []) as $nome => $media) {
                if (is_numeric($media) && (float) $media < (float) $minima) {
                    $abaixo[(string) $nome] = (float) $media;
                }
            }
            if ($abaixo !== []) {
                $nivel = count($abaixo) >= (int) $limites['materias_perigo'] ? 'perigo' : 'atencao';
                foreach ($abaixo as $nome => $media) {
                    $motivos[] = [
                        'tipo' => 'nota',
                        'materia_id' => (int) ($ids[$nome] ?? 0),
                        'nivel' => $nivel,
                        'texto' => 'Média parcial ' . self::fmt($media, $casas) . ' em ' . $nome
                            . ' (mínima ' . self::fmt((float) $minima, $casas) . ')',
                    ];
                }
            }
        }

        usort($motivos, static fn (array $a, array $b): int => ($a['nivel'] === 'perigo' ? 0 : 1) <=> ($b['nivel'] === 'perigo' ? 0 : 1));
        $nivel = null;
        foreach ($motivos as $m) {
            if ($m['nivel'] === 'perigo') {
                $nivel = 'perigo';
                break;
            }
            $nivel = 'atencao';
        }

        return ['nivel' => $nivel, 'motivos' => $motivos];
    }

    /**
     * @param array{aulas:float|int,faltas:float|int,restantes?:float|int} $f
     * @param array{freq_atencao:float,freq_perigo:float,materias_perigo:int} $limites
     * @return array{tipo:string,nivel:string,texto:string}|null
     */
    private static function motivoDeFrequencia(string $tipo, string $rotulo, array $f, array $limites): ?array
    {
        $aulas = (float) ($f['aulas'] ?? 0);
        $faltas = (float) ($f['faltas'] ?? 0);
        $restantes = max(0.0, (float) ($f['restantes'] ?? 0));
        $pct = FrequenciaOficialService::percentual($aulas, $faltas);
        if ($pct === null) {
            return null;
        }
        $perigo = (float) $limites['freq_perigo'];
        $atencao = (float) $limites['freq_atencao'];
        $limiteTxt = self::fmtPct($perigo);
        $base = $rotulo . ' ' . self::fmtPct($pct) . '.';
        $total = $aulas + $restantes;
        $maxima = FrequenciaOficialService::percentual($total, $faltas) ?? $pct;

        if ($maxima < $perigo) {
            $texto = $restantes > 0
                ? $base . ' Não chega a ' . $limiteTxt . ' nem com presença nas ' . (int) $restantes . ' aulas previstas que faltam.'
                : $base . ' Abaixo de ' . $limiteTxt . ', sem aulas previstas para recuperar.';

            return ['tipo' => $tipo, 'nivel' => 'perigo', 'texto' => $texto];
        }
        if ($pct < $perigo) {
            $n = self::aulasParaChegar($aulas, $faltas, $perigo);

            return [
                'tipo' => $tipo,
                'nivel' => 'perigo',
                'texto' => $base . ' Faltam ' . $n . ' aulas com presença para chegar a ' . $limiteTxt . '.',
            ];
        }
        if ($pct < $atencao) {
            $cabem = self::faltasQueCabem($total, $faltas, $perigo);

            return [
                'tipo' => $tipo,
                'nivel' => 'atencao',
                'texto' => $base . ' Pode faltar a mais ' . $cabem . ' aulas no ano até ' . $limiteTxt . '.',
            ];
        }

        return null;
    }

    /**
     * Média parcial de cada matéria com só os períodos encerrados até a data (C2), pela mesma
     * conta do fechamento (pesos e arredondamento da regra).
     *
     * @param list<array<string,mixed>> $componentes componentes da linha do fechamento anual
     * @param list<int> $encerrados números dos períodos encerrados
     * @param array<string,mixed> $regraCalc CalculoResultadoService::regraDoCadastro
     * @return array<string,float>
     */
    public static function mediasParciais(array $componentes, array $encerrados, array $regraCalc): array
    {
        $out = [];
        if ($encerrados === []) {
            return $out;
        }
        foreach ($componentes as $c) {
            $sit = (string) ($c['situacao'] ?? '');
            if ($sit === 'coberta_mae' || !empty($c['situacao_especial']) || CalculoResultadoService::situacaoSemCalculo($sit)) {
                continue;
            }
            $mfs = is_array($c['medias_periodo'] ?? null) ? $c['medias_periodo'] : [];
            $periodos = [];
            foreach ($encerrados as $n) {
                if (isset($mfs[$n]) && is_numeric($mfs[$n])) {
                    $periodos[$n] = ['mt' => (float) $mfs[$n], 'rec' => null];
                }
            }
            if ($periodos === []) {
                continue;
            }
            $regraParcial = $regraCalc;
            $regraParcial['periodos'] = max(array_keys($periodos));
            // Defeito 4: arredonda como a regra manda antes de comparar (D1), pela mesma função do cálculo.
            $ma = CalculoResultadoService::fecharMedias($regraParcial, $periodos, null)['ma'];
            if (\App\Core\PadraoEduca::ativo()) {
                $ma = CalculoResultadoService::arredondarMedia($ma, $regraCalc);
            }
            if ($ma !== null) {
                $out[(string) ($c['materia_nome'] ?? 'Componente')] = (float) $ma;
            }
        }

        return $out;
    }

    /**
     * Decisão 24: o período conta como encerrado quando passa o corte (inclusive o dia) ou quando
     * é homologado para a turma, o que vier primeiro. Período "sem corte" (decisão 28) conta pelo fim.
     *
     * @return list<int>
     */
    public static function periodosEncerrados(int $ano, string $data, int $turmaId = 0): array
    {
        $tipo = (string) (\App\Core\PeriodoLetivo::doAno($ano)['tipo'] ?? \App\Core\PeriodoLetivo::tipoPadrao());
        if (!\App\Core\PadraoEduca::ativo()) {
            // Escola sem o padrão Educa (escopo do Item 2): encerrado quando o fim do período já passou, como era.
            $out = [];
            for ($n = 1, $q = \App\Core\PeriodoLetivo::quantidade($tipo); $n <= $q; $n++) {
                $p = \App\Core\PeriodoLetivo::intervalo($ano, $n, $tipo);
                if ((string) ($p['fim'] ?? '') !== '' && (string) $p['fim'] < $data) {
                    $out[] = $n;
                }
            }

            return $out;
        }
        $limites = [];
        $homologados = [];
        $fechamento = $turmaId > 0 ? new \App\Modulos\Fechamento\Models\FechamentoPeriodo() : null;
        for ($n = 1, $q = \App\Core\PeriodoLetivo::quantidade($tipo); $n <= $q; $n++) {
            $prazo = \App\Core\PeriodoLetivo::prazo($ano, $n);
            $limites[$n] = (string) ($prazo['data'] ?? $prazo['fim']);
            try {
                if ($fechamento !== null && $fechamento->estaTravado($turmaId, $ano, $tipo, $n)) {
                    $homologados[] = $n;
                }
            } catch (\Throwable $e) {
                // Sem a tabela do fechamento, vale só a data.
            }
        }

        return self::encerradosPeloCorte($limites, $homologados, $data);
    }

    /**
     * @param array<int,string> $limitePorPeriodo corte (ou fim, quando sem corte) de cada período
     * @param list<int> $homologados períodos homologados para a turma
     * @return list<int>
     */
    public static function encerradosPeloCorte(array $limitePorPeriodo, array $homologados, string $data): array
    {
        $out = [];
        foreach ($limitePorPeriodo as $n => $limite) {
            if (in_array((int) $n, $homologados, true) || ((string) $limite !== '' && (string) $limite <= $data)) {
                $out[] = (int) $n;
            }
        }

        return $out;
    }

    /**
     * Defeito 3: o período conta como encerrado a partir do próprio dia da data-limite.
     *
     * @param array<int,string> $fimPorPeriodo
     * @return list<int>
     */
    public static function encerradosPelasDatas(array $fimPorPeriodo, string $data): array
    {
        return self::encerradosPeloCorte($fimPorPeriodo, [], $data);
    }

    /**
     * Alunos em risco de uma turma no ano, na data (hoje, limitado ao ano letivo).
     * Aluno com o ano homologado, transferido ou sem aviso não entra.
     *
     * @return list<array{aluno_id:int,nome:string,turma_id:int,turma_nome:string,nivel:string,motivos:list<array{tipo:string,nivel:string,texto:string}>}>
     */
    public function daTurma(int $turmaId, int $ano, ?string $data = null): array
    {
        if ($turmaId <= 0 || $ano <= 0) {
            return [];
        }
        $hom = $this->homologacao ??= new ResultadoHomologacaoService();
        $intervalo = $hom->intervaloAnual($ano);
        $referencia = $data ?? date('Y-m-d');
        $data = max((string) $intervalo['inicio'], min((string) $intervalo['fim'], $referencia));
        // Decisão 29: o ano encerrado da turma não aparece no aviso (o resultado está no Fechamento).
        // O encerramento usa a data real (o corte do último período cai depois do fim do ano).
        $encerrados = \App\Core\PadraoEduca::ativo()
            ? $this->encerradosDaTurma($turmaId, $ano, max($data, $referencia))
            : $this->encerradosDaTurma($turmaId, $ano, $data);
        if (\App\Core\PadraoEduca::ativo() && $this->todosEncerrados($ano, $encerrados)) {
            return [];
        }

        $chave = sprintf('risco:%s:%d:%d:%s', defined('TENANT_SLUG') ? (string) TENANT_SLUG : 'default', $turmaId, $ano, $data);
        if (!$this->semCache) {
            $cache = self::lerCache($chave);
            if ($cache !== null) {
                return $cache;
            }
        }

        $preview = $hom->previewTurma($turmaId, $ano, 'ano', 0, false);
        $turmaNome = (string) ($preview['turma']['nome'] ?? '');
        // A mesma instância do cálculo da turma: a contagem do diário do ano já feita no previewTurma é
        // reaproveitada (cache da própria FrequenciaOficialService), em vez de contar tudo de novo.
        $doCalculo = $hom->frequencia();
        $freq = ($this->frequencia ??= ($doCalculo instanceof FrequenciaOficialService ? $doCalculo : new FrequenciaOficialService()))
            ->oficialPorAlunoEComponente($turmaId, (string) $intervalo['inicio'], $data);
        $amanha = date('Y-m-d', strtotime($data . ' +1 day'));
        $restantes = $amanha <= (string) $intervalo['fim']
            ? $this->aulasPrevistas($turmaId, $amanha, (string) $intervalo['fim'])
            : [];

        $out = [];
        foreach ((array) ($preview['linhas'] ?? []) as $linha) {
            $alunoLinha = is_array($linha['aluno'] ?? null) ? $linha['aluno'] : [];
            $alunoId = (int) ($alunoLinha['id'] ?? 0);
            if ($alunoId <= 0 || !empty($linha['_homologado']) || !empty($linha['_persistido_homologado'])
                || !empty($alunoLinha['transferido'])
                || CalculoResultadoService::situacaoSemCalculo((string) ($linha['situacao'] ?? ''))) {
                continue;
            }
            $regraLinha = is_array($linha['regra'] ?? null) ? $linha['regra'] : [];
            $nomes = [];
            foreach ((array) ($linha['componentes'] ?? []) as $c) {
                if (!empty($c['materia_id'])) {
                    $nomes[(int) $c['materia_id']] = (string) ($c['materia_nome'] ?? '');
                }
            }
            $geral = ['aulas' => 0, 'faltas' => 0, 'restantes' => array_sum($restantes)];
            $porMateria = [];
            foreach ((array) ($freq[$alunoId] ?? []) as $mid => $c) {
                $geral['aulas'] += (float) ($c['aulas'] ?? 0);
                $geral['faltas'] += (float) ($c['faltas'] ?? 0);
                $nome = $nomes[(int) $mid] ?? '';
                if ($nome !== '') {
                    $porMateria[$nome] = [
                        'aulas' => (float) ($c['aulas'] ?? 0),
                        'faltas' => (float) ($c['faltas'] ?? 0),
                        'restantes' => (float) ($restantes[(int) $mid] ?? 0),
                    ];
                }
            }
            $calc = is_array($regraLinha['calculo'] ?? null) ? $regraLinha['calculo'] : CalculoResultadoService::regraDoCadastro([]);
            $minima = $regraLinha['media_minima'] ?? ($linha['nota_minima'] ?? null);
            $r = self::classificar([
                'frequencia' => $geral,
                'por_materia' => $porMateria,
                'reprova_por_materia' => !empty($regraLinha['usar_frequencia']) && (string) ($calc['frequencia_modo'] ?? 'total') === 'componente',
                'medias' => self::mediasParciais((array) ($linha['componentes'] ?? []), $encerrados, $calc),
                'nota_minima' => is_numeric($minima) ? (float) $minima : null,
                'casas' => (int) ($calc['casas'] ?? 1),
                'materia_ids' => array_flip(array_filter($nomes, static fn ($n): bool => $n !== '')),
            ], self::limites(is_array($regraLinha['risco'] ?? null) ? $regraLinha['risco'] : []));
            if ($r['nivel'] === null) {
                continue;
            }
            $out[] = [
                'aluno_id' => $alunoId,
                'nome' => (string) ($alunoLinha['nome'] ?? ''),
                'turma_id' => $turmaId,
                'turma_nome' => $turmaNome,
                'ano_letivo' => $ano,
                'nivel' => $r['nivel'],
                'motivos' => $r['motivos'],
            ];
        }
        usort($out, static fn (array $a, array $b): int => [$a['nivel'] === 'perigo' ? 0 : 1, $a['nome']] <=> [$b['nivel'] === 'perigo' ? 0 : 1, $b['nome']]);
        if (!$this->semCache) {
            self::gravarCache($chave, $out);
        }

        return $out;
    }

    /**
     * Alunos em risco do ano, nas turmas pedidas (todas, sem filtro), com filtro por motivo.
     *
     * @param list<int> $turmaIds
     * @return list<array<string,mixed>>
     */
    public function doAno(int $ano, array $turmaIds = [], string $motivo = '', ?string $data = null): array
    {
        $hom = $this->homologacao ??= new ResultadoHomologacaoService();
        if ($turmaIds === []) {
            foreach ($hom->model()->turmasAtivas($ano) as $t) {
                $turmaIds[] = (int) ($t['id'] ?? 0);
            }
        }
        $out = [];
        foreach (array_filter($turmaIds) as $tid) {
            foreach ($this->daTurma((int) $tid, $ano, $data) as $aluno) {
                $aluno = self::filtrarMotivo($aluno, $motivo);
                if ($aluno !== null) {
                    $out[] = $aluno;
                }
            }
        }

        return $out;
    }

    /**
     * @param array<string,mixed> $aluno
     * @return array<string,mixed>|null
     */
    public static function filtrarMotivo(array $aluno, string $motivo): ?array
    {
        if ($motivo === '' || !isset(self::MOTIVOS[$motivo])) {
            return $aluno;
        }
        $motivos = array_values(array_filter((array) $aluno['motivos'], static fn (array $m): bool => $m['tipo'] === $motivo));
        if ($motivos === []) {
            return null;
        }
        $aluno['motivos'] = $motivos;
        $aluno['nivel'] = in_array('perigo', array_column($motivos, 'nivel'), true) ? 'perigo' : 'atencao';

        return $aluno;
    }

    /**
     * Decisão 25: o professor com a permissão vê só os alunos das turmas e matérias dele.
     * Fica o motivo de frequência geral (é do aluno na turma) e os motivos das matérias dele;
     * o nível é o do aluno, que não depende de quem olha.
     *
     * @param list<array<string,mixed>> $alunos saída de doAno/daTurma
     * @param list<array{turma_id:int,materia_id:int}> $pares turma e matéria do professor (grade horária)
     * @return list<array<string,mixed>>
     */
    public static function doProfessor(array $alunos, array $pares): array
    {
        $materias = [];
        foreach ($pares as $p) {
            $materias[(int) $p['turma_id']][(int) $p['materia_id']] = true;
        }
        $out = [];
        foreach ($alunos as $aluno) {
            $daTurma = $materias[(int) ($aluno['turma_id'] ?? 0)] ?? null;
            if ($daTurma === null) {
                continue;
            }
            $motivos = array_values(array_filter((array) ($aluno['motivos'] ?? []), static function (array $m) use ($daTurma): bool {
                return ($m['tipo'] ?? '') === 'frequencia' || isset($daTurma[(int) ($m['materia_id'] ?? 0)]);
            }));
            if ($motivos === []) {
                continue;
            }
            $aluno['motivos'] = $motivos;
            $out[] = $aluno;
        }

        return $out;
    }

    /**
     * Decisão 29: o ano da turma está encerrado para o aviso quando o último período encerrou
     * (o corte, decisão 24; ou a homologação). Lista, selo, painel e Atenção pedagógica leem daqui.
     */
    public function anoEncerrado(int $turmaId, int $ano, ?string $data = null): bool
    {
        if (!\App\Core\PadraoEduca::ativo()) {
            return false; // decisão 29 só com o padrão Educa
        }
        $hom = $this->homologacao ??= new ResultadoHomologacaoService();
        $intervalo = $hom->intervaloAnual($ano);
        $referencia = $data ?? date('Y-m-d');
        $data = max((string) $intervalo['inicio'], min((string) $intervalo['fim'], $referencia));

        return $this->todosEncerrados($ano, $this->encerradosDaTurma($turmaId, $ano, max($data, $referencia)));
    }

    /** @return list<int> */
    private function encerradosDaTurma(int $turmaId, int $ano, string $data): array
    {
        return $this->encerrados !== null
            ? ($this->encerrados)($ano, $data, $turmaId)
            : self::periodosEncerrados($ano, $data, $turmaId);
    }

    /** @param list<int> $encerrados */
    private function todosEncerrados(int $ano, array $encerrados): bool
    {
        $total = $this->totalPeriodos ?? \App\Core\PeriodoLetivo::quantidade(
            (string) (\App\Core\PeriodoLetivo::doAno($ano)['tipo'] ?? \App\Core\PeriodoLetivo::tipoPadrao())
        );

        return $total > 0 && count(array_unique($encerrados)) >= $total;
    }

    /** Selo do perfil do aluno: o aviso do aluno na turma da matrícula do ano. */
    public function doAluno(int $alunoId, int $turmaId, int $ano, ?string $data = null): ?array
    {
        foreach ($this->daTurma($turmaId, $ano, $data) as $aluno) {
            if ((int) $aluno['aluno_id'] === $alunoId) {
                return $aluno;
            }
        }

        return null;
    }

    /** @return array<int,int> matéria → aulas previstas pela grade, de $inicio a $fim (futuro incluído) */
    private function aulasPrevistas(int $turmaId, string $inicio, string $fim): array
    {
        if ($this->previstas !== null) {
            return ($this->previstas)($turmaId, $inicio, $fim);
        }
        try {
            return (new \App\Modulos\Diario\Models\ClassDiary())->aulasPrevistasNaGrade($turmaId, $inicio, $fim);
        } catch (\Throwable $e) {
            error_log('[risco] aulas previstas: ' . $e->getMessage());

            return [];
        }
    }

    private static function lerCache(string $chave): ?array
    {
        try {
            $raw = RedisCache::get($chave);
        } catch (\Throwable $e) {
            return null;
        }
        $dados = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

        return is_array($dados) ? $dados : null;
    }

    private static function gravarCache(string $chave, array $dados): void
    {
        try {
            RedisCache::set($chave, (string) json_encode($dados, JSON_UNESCAPED_UNICODE), self::CACHE_TTL);
        } catch (\Throwable $e) {
            // Sem cache, o aviso é calculado de novo na próxima vez.
        }
    }

    private static function fmt(float $v, int $casas = 1): string
    {
        return number_format($v, max(0, $casas), ',', '.');
    }

    private static function fmtPct(float $v): string
    {
        return (floor($v) == $v ? number_format($v, 0, ',', '.') : number_format($v, 1, ',', '.')) . '%';
    }
}
