<?php

namespace App\Modulos\RegrasAcademicas\Services;

use App\Core\PeriodoLetivo;
use App\Modulos\RegrasAcademicas\Models\RecuperacaoConfig;
use App\Modulos\RegrasAcademicas\Models\RegraAcademica;

/**
 * EducaTudo - CRUD de Regras de Aprovação (validação + versionamento).
 */
class RegraAcademicaService
{
    private RegraAcademica $model;

    public function __construct()
    {
        $this->model = new RegraAcademica();
    }

    public function model(): RegraAcademica
    {
        return $this->model;
    }

    /**
     * @return array{success: bool, id?: int, error?: string}
     */
    public function criar(array $input, ?int $usuarioId = null, ?string $usuarioNome = null): array
    {
        if (!$this->model->schemaPronto()) {
            return ['success' => false, 'error' => 'Rode a migration 2026_08_22_regras_academicas.sql no painel Master.'];
        }

        $data = $this->normalizar($input);
        $erro = $this->validar($data) ?? $this->validarLiberacao($data, []) ?? self::validarLimitesDeRisco($data, []);
        if ($erro !== null) {
            return ['success' => false, 'error' => $erro];
        }
        $data['versao'] = 1;
        $id = $this->model->create($data);
        if ($this->model->boletimPronto()) {
            $this->model->substituirMaterias($id, (array) ($data['materias_ids'] ?? []));
            $this->espelharMateriasNosBoletins($id, (array) ($data['materias_ids'] ?? []));
        }
        if ($this->model->seriesProntas()) {
            $this->model->substituirSeries($id, (array) ($data['series_ids'] ?? []));
        }
        $this->model->gravarHistorico($id, 1, $data, $usuarioId, $usuarioNome);

        return ['success' => true, 'id' => $id];
    }

    /**
     * @return array{success: bool, error?: string}
     */
    public function atualizar(int $id, array $input, ?int $usuarioId = null, ?string $usuarioNome = null): array
    {
        $atual = $this->model->findById($id);
        if (!$atual) {
            return ['success' => false, 'error' => 'Regra de aprovação não encontrada.'];
        }

        $data = $this->normalizar($input);
        $erro = $this->validar($data) ?? $this->validarLiberacao($data, $atual) ?? self::validarLimitesDeRisco($data, $atual);
        if ($erro !== null) {
            return ['success' => false, 'error' => $erro];
        }
        if (!empty($data['conselho_abaixo_ldb']) && $data['conselho_abaixo_ldb_motivo'] === '' && !empty($atual['conselho_abaixo_ldb'])) {
            $data['conselho_abaixo_ldb_motivo'] = (string) ($atual['conselho_abaixo_ldb_motivo'] ?? '');
        }
        if ($data['risco_motivo'] === '' && !self::limitesDeRiscoMudaram($data, $atual)) {
            $data['risco_motivo'] = (string) ($atual['risco_motivo'] ?? '');
        }

        $data['versao'] = ((int) ($atual['versao'] ?? 1)) + 1;
        $data['codigo'] = trim((string) ($atual['codigo'] ?? '')) !== ''
            ? (string) $atual['codigo']
            : null;
        $this->model->update($id, $data);
        if ($this->model->boletimPronto()) {
            $this->model->substituirMaterias($id, (array) ($data['materias_ids'] ?? []));
            $this->espelharMateriasNosBoletins($id, (array) ($data['materias_ids'] ?? []));
        }
        if ($this->model->seriesProntas()) {
            $this->model->substituirSeries($id, (array) ($data['series_ids'] ?? []));
        }
        $this->model->gravarHistorico($id, $data['versao'], $data, $usuarioId, $usuarioNome);
        $ano = (int) ($data['ano_letivo'] ?? 0);
        if ($ano >= 2000 && $ano <= 2100) {
            (new RecuperacaoConfig())->alinharAno($id, $ano);
        }

        return ['success' => true];
    }

    /**
     * Modelo de boletim herda as disciplinas da regra (com desdobramentos).
     *
     * @param list<int> $materiasOficiais
     */
    private function espelharMateriasNosBoletins(int $regraId, array $materiasOficiais): void
    {
        if ($regraId <= 0 || !$this->model->boletimPronto()) {
            return;
        }
        $ids = array_values(array_filter(array_map('intval', $materiasOficiais), static fn ($id) => $id > 0));
        try {
            $ids = (new \App\Dominio\Escola\Models\ComponenteCurricular())->expandirIdsComFilhos($ids);
        } catch (\Throwable $e) {
            // mantém oficiais
        }
        $json = json_encode(array_values(array_unique($ids)), JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return;
        }
        try {
            $db = \App\Core\Database::getInstance();
            $db->query(
                'UPDATE boletins
                    SET materias_ids = :mats
                  WHERE regra_academica_id = :regra
                    AND excluido_em IS NULL',
                ['mats' => $json, 'regra' => $regraId]
            );
        } catch (\Throwable $e) {
            // tabela/coluna ainda não pronta
        }
    }

    /**
     * @return array{success: bool, error?: string}
     */
    public function excluir(int $id): array
    {
        if (!$this->model->exists($id)) {
            return ['success' => false, 'error' => 'Regra de aprovação não encontrada.'];
        }
        $this->model->delete($id);
        return ['success' => true];
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizar(array $input): array
    {
        $intOrNull = static function ($v): ?int {
            if ($v === null || $v === '') {
                return null;
            }
            $n = (int) $v;
            return $n > 0 ? $n : null;
        };

        $anoLetivo = $intOrNull($input['ano_letivo'] ?? null);
        $periodoTipo = $anoLetivo
            ? (string) (PeriodoLetivo::doAno($anoLetivo)['tipo'] ?? 'bimestre')
            : (string) ($input['periodo_tipo'] ?? 'bimestre');
        if (!isset(RegraAcademica::PERIODO_TIPOS[$periodoTipo])) {
            $periodoTipo = 'bimestre';
        }

        $roundMode = strtolower(trim((string) ($input['round_mode'] ?? 'none')));
        if (!in_array($roundMode, ['none', 'half', 'places'], true)) {
            $roundMode = 'none';
        }

        $recTipo = (string) ($input['recuperacao_tipo'] ?? 'periodo');
        if (!isset(RegraAcademica::RECUPERACAO_TIPOS[$recTipo])) {
            $recTipo = 'periodo';
        }
        $recComp = (string) ($input['recuperacao_composicao'] ?? 'maior_nota');
        if (!isset(RegraAcademica::RECUPERACAO_COMPOSICOES[$recComp])) {
            $recComp = 'maior_nota';
        }

        $dec = (int) ($input['decimal_places'] ?? 2);
        if (!in_array($dec, [0, 1, 2], true)) {
            $dec = 2;
        }

        $seriesIds = $this->idsPositivos($input['series_ids'] ?? []);
        if ($seriesIds === []) {
            $serieUnica = $intOrNull($input['serie_id'] ?? null);
            if ($serieUnica !== null) {
                $seriesIds = [$serieUnica];
            }
        }
        $serieId = count($seriesIds) === 1 ? $seriesIds[0] : null;

        $formulaMedia = trim((string) ($input['formula_media'] ?? ''));
        $formulaFinal = trim((string) ($input['formula_final'] ?? ''));

        return [
            'nome' => trim((string) ($input['nome'] ?? '')),
            'codigo' => null,
            'ano_letivo' => $anoLetivo,
            'curso_id' => $intOrNull($input['curso_id'] ?? null),
            'serie_id' => $serieId,
            'series_ids' => $seriesIds,
            'series_modo' => (string) ($input['series_modo'] ?? ''),
            'matriz_curricular_id' => null,
            'materia_id' => null,
            'agrupamento_id' => null,
            'periodo_tipo' => $periodoTipo,
            'periodo_numero' => null,
            'media_minima' => is_numeric($input['media_minima'] ?? null)
                ? (float) str_replace(',', '.', (string) $input['media_minima'])
                : 6.0,
            'escala' => $escala = isset(RegraAcademica::ESCALAS[(string) ($input['escala'] ?? '')])
                ? (string) $input['escala']
                : '10',
            'conceito_minimo' => ($conceitosEscala = RegraAcademica::conceitosDa($escala)) !== null
                && isset($conceitosEscala[(string) ($input['conceito_minimo'] ?? '')])
                ? (string) $input['conceito_minimo']
                : null,
            'frequencia_minima' => is_numeric($input['frequencia_minima'] ?? null)
                ? (float) str_replace(',', '.', (string) $input['frequencia_minima'])
                : 75.0,
            'usar_frequencia' => !empty($input['usar_frequencia']) ? 1 : 0,
            'round_mode' => $roundMode,
            'decimal_places' => $dec,
            'escopo_arredondamento' => (($escopo = strtolower(trim((string) ($input['escopo_arredondamento'] ?? 'medias'))))
                && isset(RegraAcademica::ESCOPOS_ARREDONDAMENTO[$escopo]))
                ? $escopo
                : 'medias',
            'formula_media' => $formulaMedia !== '' ? $formulaMedia : null,
            'formula_final' => $formulaFinal !== '' ? $formulaFinal : null,
            'recuperacao_tipo' => $recTipo,
            'recuperacao_composicao' => $recComp,
            'min_avaliacoes' => null,
            'max_avaliacoes' => null,
            'componentes_sem_nota' => 0,
            'aprovacao_so_frequencia' => !empty($input['aprovacao_so_frequencia']) ? 1 : 0,
            'conselho_abaixo_ldb' => !empty($input['conselho_abaixo_ldb']) ? 1 : 0,
            'conselho_abaixo_ldb_motivo' => trim((string) ($input['conselho_abaixo_ldb_motivo'] ?? '')),
            'risco_freq_atencao' => self::numeroOuNulo($input['risco_freq_atencao'] ?? null),
            'risco_freq_perigo' => self::numeroOuNulo($input['risco_freq_perigo'] ?? null),
            'risco_materias_perigo' => ($m = self::numeroOuNulo($input['risco_materias_perigo'] ?? null)) === null ? null : (int) $m,
            'risco_motivo' => trim((string) ($input['risco_motivo'] ?? '')),
            'situacoes_json' => null,
            'observacoes' => null,
            'ativo' => array_key_exists('ativo', $input) ? (!empty($input['ativo']) ? 1 : 0) : 1,
            'finalidade' => ((string) ($input['finalidade'] ?? '')) === 'complementar' ? 'complementar' : 'oficial',
            'vis_aluno' => !empty($input['vis_aluno']) ? 1 : 0,
            'vis_pais' => !empty($input['vis_pais']) ? 1 : 0,
            'materias_ids' => $this->materiasOficiais($input['materias_ids'] ?? []),
        ];
    }

    /**
     * Disciplinas da regra = oficiais da matriz (pai). Filho vira o pai.
     *
     * @param mixed $bruto
     * @return list<int>
     */
    private function materiasOficiais($bruto): array
    {
        $ids = $this->idsPositivos($bruto);
        if ($ids === []) {
            return [];
        }
        try {
            return (new \App\Dominio\Escola\Models\ComponenteCurricular())->comprimirParaOficiais($ids);
        } catch (\Throwable $e) {
            return $ids;
        }
    }

    private static function numeroOuNulo(mixed $v): ?float
    {
        $v = is_string($v) ? str_replace(',', '.', trim($v)) : $v;

        return is_numeric($v) ? (float) $v : null;
    }

    /**
     * Decisão 21: os limites do aviso de risco valem pelo efetivo (campo vazio = padrão).
     *
     * @param array<string,mixed> $data
     * @param array<string,mixed> $atual
     */
    public static function limitesDeRiscoMudaram(array $data, array $atual): bool
    {
        return \App\Modulos\Fechamento\Services\RiscoAcademicoService::limites($data)
            != \App\Modulos\Fechamento\Services\RiscoAcademicoService::limites($atual);
    }

    /**
     * Decisão 21: a escola muda os limites do aviso de risco com motivo, que fica na versão da
     * regra (o mesmo histórico da liberação do conselho). Atenção acima do perigo; até 100%.
     *
     * @param array<string,mixed> $data
     * @param array<string,mixed> $atual
     */
    public static function validarLimitesDeRisco(array $data, array $atual): ?string
    {
        $l = \App\Modulos\Fechamento\Services\RiscoAcademicoService::limites($data);
        if ($l['freq_perigo'] <= 0 || $l['freq_atencao'] > 100 || $l['freq_atencao'] < $l['freq_perigo']) {
            return 'Aviso de risco: o limite de atenção deve ficar entre o de perigo e 100%.';
        }
        if (self::limitesDeRiscoMudaram($data, $atual) && trim((string) ($data['risco_motivo'] ?? '')) === '') {
            return 'Informe o motivo para mudar os limites do aviso de risco.';
        }

        return null;
    }

    private function validarLiberacao(array $data, array $atual): ?string
    {
        $erro = self::validarLiberacaoDoConselho($data, $atual);
        if ($erro === null && !empty($data['conselho_abaixo_ldb']) && !$this->model->liberacaoDoConselhoPronta()) {
            return 'Rode a migration 2026_12_15_item2_volta.sql no painel Master antes de ligar a liberação do conselho.';
        }
        if ($erro === null && self::limitesDeRiscoMudaram($data, $atual) && !$this->model->limitesDeRiscoProntos()) {
            return 'Rode a migration 2026_12_16_aviso_risco.sql no painel Master antes de mudar os limites do aviso de risco.';
        }

        return $erro;
    }

    /**
     * Decisão 20 (A1): ligar a liberação da aprovação pelo conselho abaixo dos 75% da LDB exige o
     * motivo, que fica na versão da regra (regras_academicas_historico: quem, quando e por quê).
     * Se a liberação já estava ligada, o motivo anterior continua valendo.
     *
     * @param array<string,mixed> $data
     * @param array<string,mixed> $atual
     */
    public static function validarLiberacaoDoConselho(array $data, array $atual): ?string
    {
        if (empty($data['conselho_abaixo_ldb']) || !empty($atual['conselho_abaixo_ldb'])) {
            return null;
        }
        if (trim((string) ($data['conselho_abaixo_ldb_motivo'] ?? '')) === '') {
            return 'Informe o motivo para liberar a aprovação pelo conselho abaixo de ' . \App\Modulos\Fechamento\Services\CalculoResultadoService::minimoLegalTexto() . ' (contraria a LDB, art. 24, VI).';
        }

        return null;
    }

    private function validar(array $data): ?string
    {
        if ($data['nome'] === '') {
            return 'Nome é obrigatório.';
        }
        $escala = (string) ($data['escala'] ?? '10');
        $conceitosEscala = RegraAcademica::conceitosDa($escala);
        if ($conceitosEscala !== null) {
            if (!isset($conceitosEscala[(string) ($data['conceito_minimo'] ?? '')])) {
                return 'Escolha o conceito mínimo para aprovar.';
            }
            if (!$this->model->conceitoMinimoCabe((string) $data['conceito_minimo'])) {
                return 'Rode a migration 2026_10_29_conceito_minimo_tamanho.sql no painel Master antes de usar este conceito.';
            }
        } elseif (RegraAcademica::numerica($escala)) {
            $teto = $escala === '100' ? 100.0 : 10.0;
            if ($data['media_minima'] < 0 || $data['media_minima'] > $teto) {
                return 'Média mínima deve estar entre 0 e ' . (int) $teto . '.';
            }
        }
        if (!$this->model->escalaPronta() && ($escala !== '10' || ($data['conceito_minimo'] ?? null) !== null)) {
            return 'Rode a migration 2026_10_28_regra_escala.sql no painel Master antes de mudar a escala.';
        }
        if ($data['frequencia_minima'] < 0 || $data['frequencia_minima'] > 100) {
            return 'Frequência mínima deve estar entre 0 e 100.';
        }
        if (($data['series_modo'] ?? '') === 'nenhuma') {
            return 'Marque ao menos uma série ou escolha Todas as Séries / Anos.';
        }
        if (count($data['series_ids'] ?? []) > 1 && !$this->model->seriesProntas()) {
            return 'Rode a migration 2026_10_29_regra_series.sql no painel Master para escolher mais de uma série.';
        }
        if ($this->model->boletimPronto() && ($data['materias_ids'] ?? []) === []) {
            return 'Marque ao menos uma disciplina nesta regra.';
        }
        return null;
    }

    /**
     * @param mixed $bruto
     * @return list<int>
     */
    private function idsPositivos($bruto): array
    {
        $ids = [];
        foreach ((array) $bruto as $valor) {
            $id = (int) $valor;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }
}

if (!class_exists('RegraAcademicaService', false) && class_exists(__NAMESPACE__ . '\\RegraAcademicaService', false)) {
    class_alias(__NAMESPACE__ . '\\RegraAcademicaService', 'RegraAcademicaService');
}
