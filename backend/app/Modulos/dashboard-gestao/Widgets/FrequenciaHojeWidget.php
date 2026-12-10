<?php

namespace App\Modulos\DashboardGestao\Widgets;

use App\Modulos\DashboardGestao\Services\DashboardConsulta;
use App\Modulos\DashboardGestao\Services\DashboardFiltro;
use App\Modulos\DashboardGestao\Services\LeituraFichaPainel;
use App\Modulos\Diario\Services\ClassDiaryService;
use App\Services\FrequencyService;
class FrequenciaHojeWidget implements WidgetDashboard
{
    public function chave(): string
    {
        return 'frequencia_hoje';
    }

    public function montar(DashboardFiltro $filtro): array
    {
        if ($filtro->semTurmas) {
            return [
                'ok' => true,
                'disponivel' => true,
                'vazio' => true,
                'resumo' => [
                    'percentual' => null,
                    'presentes' => 0,
                    'ausentes' => 0,
                    'justificadas' => 0,
                    'total' => 0,
                    'aulas_finalizadas' => 0,
                    'chamadas_pendentes' => 0,
                ],
                'turmas' => [],
                'links' => [
                    'presenca' => (class_exists('LayoutHelper', false) && \App\Core\LayoutHelper::isModuleEnabled('presenca')) ? '/admin/presenca' : null,
                    'diario' => '/admin/diario',
                    'chamadas' => '/admin/diario',
                ],
            ];
        }

        $freq = new FrequencyService();
        $resumo = $freq->resumoDoDia($filtro->hoje, $filtro->turmaIds);
        $porTurma = $freq->frequenciaPorTurma($filtro->inicio, $filtro->fim, $filtro->turmaIds);
        $modo = 'chamada';
        $nota = null;
        if ($porTurma === []) {
            $boletim = (new DashboardConsulta(\App\Core\Database::getInstance()))->faltasBoletim($filtro);
            $apresentacao = LeituraFichaPainel::apresentarFrequencia(null, $boletim);
            if ($apresentacao['modo'] === 'boletim_percentual') {
                $modo = 'percentual';
                $nota = $apresentacao['detalhe'];
                $porTurma = [];
                foreach ($boletim['turmas'] as $turma) {
                    if ($turma['percentual'] === null) {
                        continue;
                    }
                    $porTurma[] = [
                        'id' => $turma['id'],
                        'nome' => $turma['nome'],
                        'percentual' => $turma['percentual'],
                    ];
                }
            } elseif ($apresentacao['modo'] === 'boletim_faltas') {
                $modo = 'faltas';
                $nota = 'Média de faltas no boletim. Sem aulas dadas, isso não vira percentual de presença.';
                $porTurma = [];
                foreach ($boletim['turmas'] as $turma) {
                    $porTurma[] = [
                        'id' => $turma['id'],
                        'nome' => $turma['nome'],
                        'percentual' => null,
                        'faltas_media' => $turma['media_faltas'],
                    ];
                }
            }
        }
        $diario = new ClassDiaryService();
        $pendentes = $diario->acompanhamento($filtro->hoje, $filtro->hoje, 0, 'pendente', $filtro->turmaId);
        if ($filtro->turmaIds !== [] && $filtro->turmaId <= 0) {
            $permitidas = array_flip($filtro->turmaIds);
            $pendentes = array_values(array_filter(
                $pendentes,
                static fn ($a) => isset($permitidas[(int) ($a['turma_id'] ?? 0)])
            ));
        }
        $resumo['chamadas_pendentes'] = count($pendentes);

        $qs = http_build_query(array_merge($filtro->queryModulo(), ['status' => 'pendente']));
        $presencaOn = class_exists('LayoutHelper', false) && \App\Core\LayoutHelper::isModuleEnabled('presenca');

        return [
            'ok' => true,
            'disponivel' => true,
            'vazio' => ((int) ($resumo['aulas_finalizadas'] ?? 0) === 0) && $porTurma === [],
            'modo' => $modo,
            'nota' => $nota,
            'resumo' => $resumo,
            'turmas' => $porTurma,
            'links' => [
                'presenca' => $presencaOn ? '/admin/presenca' : null,
                'diario' => '/admin/diario?' . $qs,
                'chamadas' => '/admin/diario?' . $qs,
            ],
        ];
    }
}

if (!class_exists('FrequenciaHojeWidget', false) && class_exists(__NAMESPACE__ . '\\FrequenciaHojeWidget', false)) {
    class_alias(__NAMESPACE__ . '\\FrequenciaHojeWidget', 'FrequenciaHojeWidget');
}
