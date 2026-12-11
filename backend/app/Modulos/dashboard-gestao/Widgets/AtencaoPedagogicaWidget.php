<?php

namespace App\Modulos\DashboardGestao\Widgets;

use App\Modulos\DashboardGestao\Services\DashboardFiltro;
use App\Modulos\Fechamento\Services\RiscoAcademicoService;

/**
 * Atenção pedagógica do painel. Decisão 25: a frequência e a média parcial vêm do aviso de risco
 * (RiscoAcademicoService, a mesma fonte da lista "Alunos em risco") e só aparecem para quem tem a
 * permissão "Ver alunos em risco". O resto (recuperação e acompanhamento) continua.
 */
class AtencaoPedagogicaWidget implements WidgetDashboard
{
    private bool $veRisco = true;
    /** @var null|callable(DashboardFiltro):list<array<string,mixed>> */
    private $fonteRisco;
    /** @var null|callable(DashboardFiltro,int):list<array<string,string>> */
    private $fonteResto;

    public function __construct(?callable $fonteRisco = null, ?callable $fonteResto = null)
    {
        $this->fonteRisco = $fonteRisco;
        $this->fonteResto = $fonteResto;
    }

    public function chave(): string
    {
        return 'atencao_pedagogica';
    }

    public function comPermissaoDeRisco(bool $veRisco): self
    {
        $this->veRisco = $veRisco;

        return $this;
    }

    public function montar(DashboardFiltro $filtro): array
    {
        if (!\App\Core\PadraoEduca::ativo()) {
            return $this->montarSemPadraoEduca($filtro);
        }
        $linhas = [];
        $risco = null;
        if ($this->veRisco && !$filtro->semTurmas) {
            $turmas = $filtro->turmaId > 0 ? [$filtro->turmaId] : $filtro->turmaIds;
            $alunos = $this->fonteRisco !== null
                ? ($this->fonteRisco)($filtro)
                : (new RiscoAcademicoService())->doAno((int) $filtro->anoCivil, $turmas);
            $risco = ['perigo' => 0, 'atencao' => 0];
            foreach ($alunos as $aluno) {
                $risco[$aluno['nivel']] = ($risco[$aluno['nivel']] ?? 0) + 1;
                if (count($linhas) >= 12) {
                    continue;
                }
                $motivo = $aluno['motivos'][0] ?? ['tipo' => '', 'texto' => ''];
                $linhas[] = [
                    'aluno' => (string) $aluno['nome'],
                    'turma' => (string) $aluno['turma_nome'],
                    'indicador' => (string) (RiscoAcademicoService::MOTIVOS[$motivo['tipo']] ?? 'Aviso de risco'),
                    'valor' => (string) $motivo['texto'] . (count($aluno['motivos']) > 1 ? ' (+' . (count($aluno['motivos']) - 1) . ')' : ''),
                    'situacao' => (string) (RiscoAcademicoService::NIVEIS[$aluno['nivel']] ?? ''),
                    'badge' => $aluno['nivel'] === 'perigo' ? 'critico' : 'atencao',
                ];
            }
        }

        if (count($linhas) < 12) {
            $linhas = array_merge($linhas, $this->fonteResto !== null
                ? ($this->fonteResto)($filtro, 12 - count($linhas))
                : $this->recuperacaoEAcompanhamento($filtro, 12 - count($linhas)));
        }

        $nota = 'Componente em recuperação ou em acompanhamento.';
        if ($risco !== null) {
            $nota = 'Alunos em risco: ' . ($risco['perigo'] + $risco['atencao']) . ' ('
                . RiscoAcademicoService::NIVEIS['perigo'] . ' ' . $risco['perigo'] . ' · '
                . RiscoAcademicoService::NIVEIS['atencao'] . ' ' . $risco['atencao'] . '), como na lista "Alunos em risco". ' . $nota;
        }

        return [
            'ok' => true,
            'disponivel' => true,
            'linhas' => $linhas,
            'risco' => $risco,
            'href' => $risco !== null ? '/admin/fechamento/risco?ano_letivo=' . (int) $filtro->anoCivil : '/admin/students',
            'nota' => $nota,
        ];
    }

    /**
     * Escola sem o padrão Educa (escopo do Item 2): o bloco como era antes da decisão 25.
     */
    private function montarSemPadraoEduca(DashboardFiltro $filtro): array
    {
        $linhas = [];
        if (!$filtro->semTurmas) {
            $freq = new \App\Services\FrequencyService();
            foreach ($freq->abaixoDoMinimoGeral($filtro->inicio, $filtro->fim, $filtro->turmaIds, \App\Services\FrequencyService::MINIMO_LEGAL, 12) as $aluno) {
                $pct = (float) ($aluno['percentual'] ?? 0);
                $linhas[] = [
                    'aluno' => (string) $aluno['nome'],
                    'turma' => (string) $aluno['turma_nome'],
                    'indicador' => 'Frequência',
                    'valor' => number_format($pct, 0, ',', '.') . '%',
                    'situacao' => 'Em risco',
                    'badge' => $pct < 50 ? 'critico' : 'atencao',
                ];
            }
        }

        $model = new \App\Models\Education\ResultadoAcademico();
        if ($model->schemaPronto() && count($linhas) < 12) {
            $linhas = array_merge($linhas, $this->componentesAbaixo($filtro, 12 - count($linhas)));
        }
        if (count($linhas) < 5) {
            $consulta = new \App\Modulos\DashboardGestao\Services\DashboardConsulta(\App\Core\Database::getInstance());
            $linhas = array_merge($linhas, $consulta->atencaoNotasFicha($filtro, 5 - count($linhas)));
        }

        return [
            'ok' => true,
            'disponivel' => true,
            'linhas' => $linhas,
            'href' => '/admin/students',
            'nota' => 'Frequência abaixo de 75% ou componente em recuperação/reprovação.',
        ];
    }

    /**
     * Recuperação e acompanhamento (o resto do bloco, como antes).
     *
     * @return list<array<string,string>>
     */
    private function recuperacaoEAcompanhamento(DashboardFiltro $filtro, int $limite): array
    {
        $linhas = [];
        $model = new \App\Models\Education\ResultadoAcademico();
        if ($model->schemaPronto()) {
            $linhas = $this->componentesAbaixo($filtro, $limite);
        }
        if (count($linhas) < min(5, $limite)) {
            $consulta = new \App\Modulos\DashboardGestao\Services\DashboardConsulta(\App\Core\Database::getInstance());
            $linhas = array_merge($linhas, $consulta->atencaoNotasFicha($filtro, min(5, $limite) - count($linhas)));
        }

        return $linhas;
    }

    /**
     * @return list<array<string,string>>
     */
    private function componentesAbaixo(DashboardFiltro $filtro, int $limite): array
    {
        if ($limite <= 0) {
            return [];
        }
        $db = \App\Core\Database::getInstance();
        $where = [
            "r.status = 'homologado'",
            'r.ano_letivo = :ano',
            "r.periodo_tipo = 'bimestre'",
            'r.periodo_numero = :bim',
            "r.situacao IN ('recuperacao','exame_final','reprovado_rendimento','progressao_parcial','dependencia','resultado_pendente')",
        ];
        $params = ['ano' => $filtro->anoCivil, 'bim' => $filtro->bimestre];
        $turmaSql = '';
        if ($filtro->turmaIds !== []) {
            $ph = [];
            foreach ($filtro->turmaIds as $i => $id) {
                $k = 'at_turma_' . $i;
                $ph[] = ':' . $k;
                $params[$k] = (int) $id;
            }
            $turmaSql = ' AND r.turma_id IN (' . implode(',', $ph) . ')';
        }
        $limite = (int) $limite;
        $rows = $db->fetchAll(
            "SELECT a.nome AS aluno, t.nome AS turma, r.situacao, r.rotulo, r.media_final
             FROM resultado_academico r
             INNER JOIN alunos a ON a.id = r.aluno_id
             INNER JOIN turmas t ON t.id = r.turma_id
             WHERE " . implode(' AND ', $where) . "{$turmaSql}
             ORDER BY r.situacao ASC, a.nome ASC
             LIMIT {$limite}",
            $params
        ) ?: [];

        $out = [];
        foreach ($rows as $row) {
            $sit = (string) ($row['situacao'] ?? '');
            $critico = in_array($sit, ['reprovado_rendimento', 'reprovado_frequencia'], true);
            $recuperacao = in_array($sit, ['recuperacao', 'exame_final'], true);
            $media = $row['media_final'] ?? null;
            $out[] = [
                'aluno' => (string) $row['aluno'],
                'turma' => (string) $row['turma'],
                'indicador' => 'Notas',
                'valor' => $media === null ? '—' : number_format((float) $media, 1, ',', '.'),
                'situacao' => $critico ? 'Em risco' : ($recuperacao ? 'Recuperação' : 'Acompanhamento'),
                'badge' => $critico ? 'critico' : ($recuperacao ? 'recuperacao' : 'atencao'),
            ];
        }
        return $out;
    }
}

if (!class_exists('AtencaoPedagogicaWidget', false) && class_exists(__NAMESPACE__ . '\\AtencaoPedagogicaWidget', false)) {
    class_alias(__NAMESPACE__ . '\\AtencaoPedagogicaWidget', 'AtencaoPedagogicaWidget');
}
