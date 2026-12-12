<?php
require __DIR__ . '/_helpers.php';
$jornadas_recentes = is_array($jornadas_recentes ?? null) ? $jornadas_recentes : [];
?>
    <div class="bg-white rounded-xl shadow-lg">
        <div class="p-6 border-b border-gray-200">
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold text-gray-900">Jornadas Recentes</h2>
                <a href="<?= htmlspecialchars($dashHref('/professor/jornadas')) ?>" class="text-blue-600 hover:text-blue-700 text-sm font-medium<?= $dashPreview ? ' pointer-events-none' : '' ?>">
                    Ver todas
                </a>
            </div>
        </div>
        <div class="p-6">
            <?php if (empty($jornadas_recentes)): ?>
                <div class="text-center py-8">
                    <svg class="w-12 h-12 text-gray-400 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                    </svg>
                    <p class="text-gray-500">Nenhuma jornada criada ainda</p>
                    <p class="text-sm text-gray-400">Crie sua primeira jornada para começar</p>
                </div>
            <?php else: ?>
                <div class="space-y-4">
                    <?php foreach ($jornadas_recentes as $jornada): ?>
                        <?php 
                        // Determina status da jornada (prioriza status_jornada calculado, senão usa status)
                        if ($jornada['status'] === 'pausada') {
                            $statusExibir = 'pausada';
                        } else {
                            $statusExibir = $jornada['status_jornada'] ?? $jornada['status'] ?? 'ativa';
                        }
                        
                        // Define cores e labels do status
                        $statusLabels = [
                            'aguardando' => 'Aguardando',
                            'em_andamento' => 'Em Andamento',
                            'concluido' => 'Concluído',
                            'ativa' => 'Ativa',
                            'pausada' => 'Pausada',
                            'finalizada' => 'Finalizada'
                        ];
                        
                        $statusColors = [
                            'aguardando' => 'bg-yellow-100 text-yellow-800',
                            'em_andamento' => 'bg-blue-100 text-blue-800',
                            'concluido' => 'bg-green-100 text-green-800',
                            'ativa' => 'bg-green-100 text-green-800',
                            'pausada' => 'bg-amber-700 text-white',
                            'finalizada' => 'bg-gray-100 text-gray-800'
                        ];
                        
                        $status_label = $statusLabels[$statusExibir] ?? ucfirst($statusExibir);
                        $status_color = $statusColors[$statusExibir] ?? 'bg-blue-100 text-blue-800';
                        
                        // Mesmo formato do detalhe da jornada: X turmas (1°A, ...) • Y alunos
                        $turmasNomes = $jornada['turmas_selecionadas_nomes'] ?? [$jornada['turma_nome'] ?? ''];
                        $totalTurmas = count($turmasNomes);
                                        $totalAlunos = (int)($jornada['visualizado'] ?? 0) + (int)($jornada['nao_visualizado'] ?? 0) + (int)($jornada['concluido'] ?? 0);
                        $turmasTexto = $totalTurmas > 0 ? $totalTurmas . ' ' . ($totalTurmas == 1 ? 'turma' : 'turmas') . ' (' . implode(', ', array_map('htmlspecialchars', $turmasNomes)) . ')' : 'Sem turmas';
                        $realizouJornada = (int)($jornada['visualizado'] ?? 0) + (int)($jornada['concluido'] ?? 0);
                        $naoRealizouJornada = (int)($jornada['nao_visualizado'] ?? 0);
                        ?>
                        <div class="block p-4 bg-gray-50 rounded-lg hover:bg-gray-100 transition-colors border border-transparent hover:border-gray-300">
                            <div class="flex items-start justify-between mb-2">
                                <div class="flex-1">
                                    <h3 class="font-medium text-gray-900 mb-1"><?= htmlspecialchars($jornada['titulo']) ?></h3>
                                    <p class="text-sm text-gray-600 mb-1">
                                        <?= htmlspecialchars($jornada['materia_nome'] ?? 'N/A') ?> • <?= $turmasTexto ?> • <?= $totalAlunos ?> <?= $totalAlunos == 1 ? 'aluno' : 'alunos' ?>
                                    </p>
                                    <?php if ($jornada['data_inicio'] && $jornada['data_fim']): ?>
                                        <p class="text-xs text-gray-500">
                                            <?= date('d/m/Y', strtotime($jornada['data_inicio'])) ?><?= !empty($jornada['hora_inicio']) ? ' às ' . htmlspecialchars($jornada['hora_inicio']) : '' ?> - 
                                            <?= date('d/m/Y', strtotime($jornada['data_fim'])) ?><?= !empty($jornada['hora_fim']) ? ' às ' . htmlspecialchars($jornada['hora_fim']) : '' ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                                <span class="px-2 py-1 <?= $status_color ?> text-xs rounded-full font-medium ml-2">
                                    <?= $status_label ?>
                                </span>
                            </div>
                            <div class="flex items-center space-x-4 text-xs text-gray-600 mt-2">
                                <span class="flex items-center">
                                    <span class="w-2 h-2 bg-green-500 rounded-full mr-1"></span>
                                    Realizou Jornada: <?= $realizouJornada ?> aluno(s)
                                </span>
                                <span class="flex items-center">
                                    <span class="w-2 h-2 bg-red-500 rounded-full mr-1"></span>
                                    Não realizou Jornada: <?= $naoRealizouJornada ?> aluno(s)
                                </span>
                            </div>
                            <div class="mt-3 pt-3 border-t border-gray-200">
                                <a href="<?= htmlspecialchars($dashHref('/professor/jornadas')) ?>/<?= $jornada['id'] ?>" 
                                   class="inline-flex items-center gap-2 text-sm font-medium text-blue-600 hover:text-blue-700<?= $dashPreview ? ' pointer-events-none' : '' ?>">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                    </svg>
                                    Ver Detalhes
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
