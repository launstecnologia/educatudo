<?php
require __DIR__ . '/_helpers.php';
$eventos_prova_recentes = is_array($eventos_prova_recentes ?? null) ? $eventos_prova_recentes : [];
?>
    <div class="bg-white rounded-xl shadow-lg">
        <div class="p-6 border-b border-gray-200">
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold text-gray-900">Prova Online</h2>
                <a href="<?= htmlspecialchars($dashHref('/professor/provas')) ?>" class="text-blue-600 hover:text-blue-700 text-sm font-medium<?= $dashPreview ? ' pointer-events-none' : '' ?>">
                    Ver todas
                </a>
            </div>
        </div>
        <div class="p-6">
            <?php if (empty($eventos_prova_recentes)): ?>
                <div class="text-center py-8">
                    <svg class="w-12 h-12 text-gray-400 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                    </svg>
                    <p class="text-gray-500">Nenhum evento de prova ainda</p>
                    <p class="text-sm text-gray-400">Aguardando eventos criados pela coordenação</p>
                </div>
            <?php else: ?>
                <div class="space-y-4">
                    <?php foreach ($eventos_prova_recentes as $evento):
                        $isLancamentoNota = (($evento['formato_evento'] ?? 'online_questoes') === 'lancamento_nota');
                        $escolaElaboraImpressa = (($evento['formato_evento'] ?? '') === 'prova_impressa')
                            && (($evento['configuracao_nota'] ?? '') === 'coordenacao_calcula');
                        if ($escolaElaboraImpressa) {
                            $urlProva = $dashHref('/professor/provas');
                        } elseif ($isLancamentoNota) {
                            $urlProva = $dashHref('/professor/provas/evento-lancar-notas/' . (int)$evento['id'] . '?materia_id=' . (int)$evento['materia_id']);
                        } else {
                            $urlProva = !empty($evento['prova_existente_id'])
                                ? $dashHref('/professor/provas/editar/' . (int)$evento['prova_existente_id'])
                                : $dashHref('/professor/provas/criar/evento/' . (int)$evento['id'] . '?materia_id=' . (int)$evento['materia_id']);
                        }
                    ?>
                        <a href="<?= $urlProva ?>" 
                           class="block p-4 bg-gray-50 rounded-lg hover:bg-gray-100 transition-colors cursor-pointer<?= $dashPreview ? ' pointer-events-none' : '' ?>">
                            <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2 mb-2">
                                <div class="flex-1 min-w-0">
                                    <h3 class="font-medium text-gray-900 mb-1"><?= htmlspecialchars($evento['titulo']) ?></h3>
                                    <p class="text-sm text-gray-600 mb-1">
                                        <span class="font-semibold">Matéria:</span> <?= htmlspecialchars($evento['materia_nome'] ?? 'N/A') ?>
                                    </p>
                                    <?php if ($evento['data_prova']): ?>
                                        <p class="text-xs text-gray-500">
                                            <?= date('d/m/Y', strtotime($evento['data_prova'])) ?> - 
                                            <?= date('H:i', strtotime($evento['hora_inicio'])) ?> às <?= date('H:i', strtotime($evento['hora_fim'])) ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                                <div class="sm:ml-4 sm:text-right shrink-0">
                                    <?php if ($isLancamentoNota): ?>
                                        <span class="px-2 py-1 bg-violet-100 text-violet-800 text-xs rounded-full font-medium">
                                            Lançamento de notas
                                        </span>
                                    <?php elseif (($evento['provas_criadas_professor'] ?? 0) > 0): ?>
                                        <span class="px-2 py-1 bg-green-100 text-green-800 text-xs rounded-full font-medium">
                                            Prova criada
                                        </span>
                                    <?php else: ?>
                                        <span class="px-2 py-1 bg-yellow-100 text-yellow-800 text-xs rounded-full font-medium">
                                            Pendente
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php if (!$isLancamentoNota): ?>
                            <div class="flex items-center mt-2">
                                <span class="text-xs text-gray-600">
                                    Provas criadas: <strong><?= $evento['provas_criadas_professor'] ?? 0 ?></strong>
                                </span>
                            </div>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
