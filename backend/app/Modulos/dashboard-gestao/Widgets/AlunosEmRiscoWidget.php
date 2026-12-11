<?php

namespace App\Modulos\DashboardGestao\Widgets;

use App\Modulos\DashboardGestao\Services\DashboardFiltro;
use App\Modulos\Fechamento\Services\RiscoAcademicoService;

/**
 * Decisão 21: o contador de alunos em risco no painel da coordenação. Lê RiscoAcademicoService,
 * a mesma fonte do painel "Alunos em risco" do Fechamento e do selo do perfil do aluno.
 * Permissão: Resultados Finais (coordenação e direção).
 */
class AlunosEmRiscoWidget implements WidgetDashboard
{
    public function chave(): string
    {
        return 'alunos_em_risco';
    }

    public function montar(DashboardFiltro $filtro): array
    {
        $href = '/admin/fechamento/risco?ano_letivo=' . (int) $filtro->anoCivil;
        if ($filtro->semTurmas) {
            return ['ok' => true, 'disponivel' => true, 'perigo' => 0, 'atencao' => 0, 'href' => $href];
        }
        $turmas = $filtro->turmaId > 0 ? [$filtro->turmaId] : $filtro->turmaIds;
        $contagem = ['perigo' => 0, 'atencao' => 0];
        foreach ((new RiscoAcademicoService())->doAno((int) $filtro->anoCivil, $turmas) as $aluno) {
            $contagem[$aluno['nivel']] = ($contagem[$aluno['nivel']] ?? 0) + 1;
        }

        return [
            'ok' => true,
            'disponivel' => true,
            'perigo' => $contagem['perigo'],
            'atencao' => $contagem['atencao'],
            'rotulo_perigo' => RiscoAcademicoService::NIVEIS['perigo'],
            'rotulo_atencao' => RiscoAcademicoService::NIVEIS['atencao'],
            'href' => $href . ($filtro->turmaId > 0 ? '&turma_id=' . (int) $filtro->turmaId : ''),
        ];
    }
}
