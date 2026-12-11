<?php

namespace App\Modulos\DashboardGestao\Widgets;

use App\Modulos\DashboardGestao\Services\DashboardConsulta;
use App\Modulos\DashboardGestao\Services\DashboardFiltro;
use App\Modulos\DashboardGestao\Services\LeituraFichaPainel;


/**
 * Desempenho a partir do snapshot homologado (ResultadoAcademico).
 * Não aplica média hardcoded — só agrupa situações oficiais do motor.
 */
class DesempenhoWidget implements WidgetDashboard
{
    private DashboardConsulta $consulta;

    public function __construct(DashboardConsulta $consulta)
    {
        $this->consulta = $consulta;
    }

    public function chave(): string
    {
        return 'desempenho';
    }

    public function montar(DashboardFiltro $filtro): array
    {
        $model = new \App\Models\Education\ResultadoAcademico();
        if (!$model->schemaPronto()) {
            $ficha = $this->montarDaFicha($filtro);
            if ($ficha !== null) {
                return $ficha;
            }
            return [
                'ok' => true,
                'disponivel' => false,
                'motivo' => 'Resultados finais ainda não estão disponíveis nesta escola.',
                'href' => '/admin/resultados-finais',
                'link_rotulo' => 'Abrir Resultados Finais',
            ];
        }

        if ($filtro->semTurmas) {
            return [
                'ok' => true,
                'disponivel' => false,
                'motivo' => 'Nenhuma turma neste recorte.',
                'href' => '/admin/resultados-finais',
                'link_rotulo' => 'Abrir Resultados Finais',
                'buckets' => [
                    'dentro_criterio' => 0,
                    'atencao' => 0,
                    'recuperacao' => 0,
                    'risco' => 0,
                ],
            ];
        }

        $db = \App\Core\Database::getInstance();
        $where = ['r.status = :status', 'r.ano_letivo = :ano', 'r.periodo_tipo = :periodo_tipo', 'r.periodo_numero = :periodo_numero'];
        $params = [
            'status' => 'homologado',
            'ano' => $filtro->anoCivil,
            'periodo_tipo' => $this->tipoPeriodo($filtro->anoCivil),
            'periodo_numero' => $filtro->bimestre,
        ];
        [$turmaSql, $turmaParams] = $this->consulta->sqlInTurmas($filtro->turmaIds, 'r.turma_id');

        $rows = $db->fetchAll(
            'SELECT r.situacao, COUNT(*) AS n
             FROM resultado_academico r
             WHERE ' . implode(' AND ', $where) . $turmaSql . '
             GROUP BY r.situacao',
            array_merge($params, $turmaParams)
        ) ?: [];

        $buckets = [
            'dentro_criterio' => 0,
            'atencao' => 0,
            'recuperacao' => 0,
            'risco' => 0,
        ];
        $total = 0;
        foreach ($rows as $row) {
            $n = (int) ($row['n'] ?? 0);
            $total += $n;
            $sit = (string) ($row['situacao'] ?? '');
            $buckets[$this->bucket($sit)] += $n;
        }

        if ($total === 0) {
            $ficha = $this->montarDaFicha($filtro);
            if ($ficha !== null) {
                return $ficha;
            }
            return [
                'ok' => true,
                'disponivel' => false,
                'motivo' => 'Ainda não há resultado homologado neste período.',
                'href' => '/admin/resultados-finais?' . http_build_query($filtro->queryModulo()),
                'link_rotulo' => 'Abrir Resultados Finais',
                'buckets' => $buckets,
            ];
        }

        $qs = http_build_query($filtro->queryModulo());

        return [
            'ok' => true,
            'disponivel' => true,
            'total' => $total,
            'buckets' => $buckets,
            'disciplinas' => $this->disciplinas($filtro, $turmaSql, $turmaParams),
            'distribuicao' => $this->distribuicao($filtro, $turmaSql, $turmaParams),
            'escala' => $this->escalaHomologada($filtro, $turmaSql, $turmaParams),
            'periodo_rotulo' => \App\Core\PeriodoLetivo::rotulo($filtro->anoCivil, $filtro->bimestre),
            'href' => '/admin/resultados-finais?' . $qs,
            'rotulos' => [
                // Decisão 23: no período, "Atingiu a média no período" no lugar de "Aprovados".
                'dentro_criterio' => \App\Modulos\Fechamento\Services\ResultadoHomologacaoService::rotuloDoResultado(
                    'aprovado',
                    'Aprovados',
                    $this->tipoPeriodo($filtro->anoCivil),
                    (int) $filtro->bimestre
                ),
                'recuperacao' => 'Em recuperação',
                'atencao' => 'Em atenção',
                // Ajuste 1 do Item 2: o painel é de período, e no período não existe "Reprovado".
                'risco' => \App\Modulos\Fechamento\Services\ResultadoHomologacaoService::rotuloDoResultado(
                    'reprovado',
                    'Reprovados',
                    $this->tipoPeriodo($filtro->anoCivil),
                    (int) $filtro->bimestre
                ),
            ],
        ];
    }

    /**
     * @param array<string,int> $turmaParams
     * @return list<array{nome:string,media:float}>
     */
    private function disciplinas(DashboardFiltro $filtro, string $turmaSql, array $turmaParams): array
    {
        if (!$this->consulta->tabelaExiste('resultado_academico_itens')) {
            return [];
        }
        $db = \App\Core\Database::getInstance();
        try {
            $rows = $db->fetchAll(
                "SELECT i.materia_nome AS nome, AVG(i.media_final) AS media
                 FROM resultado_academico_itens i
                 INNER JOIN resultado_academico r ON r.id = i.resultado_id
                 WHERE r.status = 'homologado'
                   AND r.ano_letivo = :ano
                   AND r.periodo_tipo = 'bimestre'
                   AND r.periodo_numero = :bim
                   AND i.media_final IS NOT NULL{$turmaSql}
                 GROUP BY i.materia_nome
                 ORDER BY media DESC
                 LIMIT 8",
                array_merge(['ano' => $filtro->anoCivil, 'bim' => $filtro->bimestre], $turmaParams)
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'nome' => (string) ($row['nome'] ?? 'Componente'),
                'media' => round((float) $row['media'], 1),
            ];
        }
        return $out;
    }

    /**
     * @param array<string,int> $turmaParams
     * @return list<array{faixa:string,total:int}>
     */
    private function distribuicao(DashboardFiltro $filtro, string $turmaSql, array $turmaParams): array
    {
        $db = \App\Core\Database::getInstance();
        try {
            $rows = $db->fetchAll(
                "SELECT r.media_final
                 FROM resultado_academico r
                 WHERE r.status = 'homologado'
                   AND r.ano_letivo = :ano
                   AND r.periodo_tipo = 'bimestre'
                   AND r.periodo_numero = :bim
                   AND r.media_final IS NOT NULL{$turmaSql}",
                array_merge(['ano' => $filtro->anoCivil, 'bim' => $filtro->bimestre], $turmaParams)
            ) ?: [];
        } catch (\Throwable $e) {
            return LeituraFichaPainel::faixas([]);
        }
        $notas = [];
        foreach ($rows as $row) {
            if (is_numeric($row['media_final'] ?? null)) {
                $notas[] = (float) $row['media_final'];
            }
        }

        return LeituraFichaPainel::faixas($notas);
    }

    /**
     * @param array<string,int> $turmaParams
     */
    private function escalaHomologada(DashboardFiltro $filtro, string $turmaSql, array $turmaParams): int
    {
        $db = \App\Core\Database::getInstance();
        try {
            $row = $db->fetch(
                "SELECT MAX(r.media_final) AS topo
                 FROM resultado_academico r
                 WHERE r.status = 'homologado'
                   AND r.ano_letivo = :ano
                   AND r.periodo_tipo = 'bimestre'
                   AND r.periodo_numero = :bim
                   AND r.media_final IS NOT NULL{$turmaSql}",
                array_merge(['ano' => $filtro->anoCivil, 'bim' => $filtro->bimestre], $turmaParams)
            );
        } catch (\Throwable $e) {
            return 10;
        }

        return LeituraFichaPainel::escala([is_numeric($row['topo'] ?? null) ? (float) $row['topo'] : 0]);
    }

    /**
     * @return array<string,mixed>|null
     */
    private function montarDaFicha(DashboardFiltro $filtro): ?array
    {
        $medias = $this->consulta->mediasPorAlunoFicha($filtro);
        if ($medias === []) {
            return null;
        }
        $minima = $this->consulta->notaMinimaRegra($filtro);
        $acima = 0;
        $abaixo = 0;
        if ($minima !== null) {
            foreach ($medias as $media) {
                if ($media + 0.00001 >= $minima) {
                    $acima++;
                } else {
                    $abaixo++;
                }
            }
        }
        $minTxt = $minima !== null ? number_format($minima, 1, ',', '.') : '';

        return [
            'ok' => true,
            'disponivel' => true,
            'fonte' => 'ficha',
            'total' => count($medias),
            'buckets' => [
                'dentro_criterio' => $acima,
                'atencao' => $abaixo,
                'recuperacao' => 0,
                'risco' => 0,
            ],
            'chaves' => $minima !== null ? ['dentro_criterio', 'atencao'] : [],
            'disciplinas' => $this->consulta->disciplinasFicha($filtro),
            'distribuicao' => LeituraFichaPainel::faixas($medias),
            'escala' => LeituraFichaPainel::escala($medias),
            'periodo_rotulo' => \App\Core\PeriodoLetivo::rotulo($filtro->anoCivil, $filtro->bimestre),
            'href' => '/admin/boletim',
            'rotulos' => [
                'dentro_criterio' => 'A partir de ' . $minTxt,
                'atencao' => 'Abaixo de ' . $minTxt,
            ],
            'nota' => 'Notas do boletim neste período. Aprovação e reprovação só entram depois da homologação.',
        ];
    }

    /**
     * @param list<float> $medias
     * @return list<array{faixa:string,total:int}>
     */
    private function tipoPeriodo(int $ano): string
    {
        $tipo = (string) (\App\Core\PeriodoLetivo::doAno($ano)['tipo'] ?? 'bimestre');
        return in_array($tipo, ['bimestre', 'trimestre', 'semestre', 'ano'], true) ? $tipo : 'bimestre';
    }

    private function bucket(string $situacao): string
    {
        if (in_array($situacao, ['aprovado', 'aprovado_recuperacao', 'aprovado_conselho'], true)) {
            return 'dentro_criterio';
        }
        if (in_array($situacao, ['recuperacao', 'exame_final'], true)) {
            return 'recuperacao';
        }
        if (in_array($situacao, ['reprovado_rendimento', 'reprovado_frequencia'], true)) {
            return 'risco';
        }
        return 'atencao';
    }
}

if (!class_exists('DesempenhoWidget', false) && class_exists(__NAMESPACE__ . '\\DesempenhoWidget', false)) {
    class_alias(__NAMESPACE__ . '\\DesempenhoWidget', 'DesempenhoWidget');
}
