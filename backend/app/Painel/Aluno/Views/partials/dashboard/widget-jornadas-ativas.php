<?php
require __DIR__ . '/_helpers.php';
$jornadas_ativas = is_array($jornadas_ativas ?? null) ? $jornadas_ativas : [];
$jornadas_habilitadas = !empty($jornadas_habilitadas) || $dashPreview;
if (!$jornadas_habilitadas && !$dashPreview) {
    return;
}
if ($dashPreview && empty($jornadas_ativas)) {
    $jornadas_ativas = [[
        'id' => 0,
        'titulo' => 'Jornada exemplo',
        'materia_nome' => 'Matemática',
        'professor_nome' => 'Ana',
        'jornada_concluida' => false,
        'data_inicio' => date('Y-m-d'),
        'data_fim' => date('Y-m-d', time() + 86400 * 7),
    ]];
}
$primaryHex = $dashPrimaryHex;
?>
    <div class="bg-white rounded-2xl shadow-md overflow-hidden<?= $dashPreview ? ' pointer-events-none' : '' ?>">
        <div class="p-6 border-b border-gray-100">
            <div class="flex items-center justify-between">
                <h2 class="text-lg sm:text-xl font-semibold text-gray-900">Jornadas ativas</h2>
                <?php if (!$dashPreview): ?><a href="<?= URL ?>/jornadas" class="text-sm font-medium hover:underline transition-opacity" style="color: <?= htmlspecialchars($primaryHex ?? '#3b82f6') ?>">Ver todas</a><?php endif; ?>
            </div>
        </div>
        <div class="p-6">
            <?php if (empty($jornadas_ativas)): ?>
                <div class="text-center py-8">
                    <svg class="w-12 h-12 text-gray-400 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                    </svg>
                    <p class="text-gray-500">Nenhuma jornada ativa no momento</p>
                    <p class="text-sm text-gray-400">Seus professores ainda não criaram jornadas para sua turma</p>
                </div>
            <?php else:
                $layoutJornadas = $jornadas_ativas_layout ?? 'default';
            ?>
                <div class="space-y-3 sm:space-y-4">
                    <?php foreach ($jornadas_ativas as $jornada): ?>
                        <?php
                        $podeIniciar = true;
                        $mensagemBloqueio = '';
                        $statusJornada = 'Aguardando';
                        $corStatus = 'bg-amber-100 text-amber-800';
                        $dataAtual = date('Y-m-d');
                        $agoraTs = time();
                        if (!empty($jornada['jornada_concluida'])) {
                            $statusJornada = 'Concluído';
                            $corStatus = 'bg-blue-100 text-blue-800';
                        } elseif (!empty($jornada['data_fim'])) {
                            $horaFim = trim((string)($jornada['hora_fim'] ?? '')) ?: '23:59:59';
                            $tsFim = strtotime($jornada['data_fim'] . ' ' . $horaFim);
                            if ($agoraTs > $tsFim) {
                                $podeIniciar = false;
                                $statusJornada = 'Expirado';
                                $corStatus = 'bg-red-100 text-red-700';
                                $mensagemBloqueio = 'Expirado';
                            }
                        }
                        if ($podeIniciar && !empty($jornada['data_inicio']) && empty($jornada['jornada_concluida'])) {
                            $dataInicioFormatada = date('Y-m-d', strtotime($jornada['data_inicio']));
                            if ($dataAtual < $dataInicioFormatada) {
                                $podeIniciar = false;
                                $statusJornada = 'Aguardando';
                                $corStatus = 'bg-orange-100 text-orange-800';
                                $mensagemBloqueio = 'Disponível em ' . date('d/m/Y', strtotime($jornada['data_inicio']));
                            }
                        }
                        $tituloJornada = $jornada['titulo'] ?? '';
                        $metaLine = trim(implode(' • ', array_filter([$jornada['materia_nome'] ?? '', !empty($jornada['professor_nome']) ? 'Prof. ' . $jornada['professor_nome'] : ''])));
                        ?>
                        <?php if ($layoutJornadas === 'compact'): ?>
                        <div class="border border-gray-200 rounded-lg p-3 hover:bg-gray-50/80 transition-colors flex flex-wrap items-center gap-2 sm:gap-3">
                            <div class="flex-1 min-w-0">
                                <h3 class="font-semibold text-gray-900 text-sm line-clamp-1 truncate" title="<?= htmlspecialchars($tituloJornada) ?>"><?= htmlspecialchars($tituloJornada) ?></h3>
                                <?php if ($metaLine !== ''): ?><p class="text-xs text-gray-500 mt-0.5 truncate"><?= htmlspecialchars($metaLine) ?></p><?php endif; ?>
                            </div>
                            <span class="px-2 py-0.5 <?= $corStatus ?> text-xs font-medium rounded-full flex-shrink-0"><?= $statusJornada ?></span>
                            <?php if ($podeIniciar): ?>
                                <a href="<?= URL ?>/jornadas/<?= $jornada['id'] ?>" class="inline-flex items-center px-3 py-2 bg-blue-500 text-white text-sm font-medium rounded-lg hover:bg-blue-600 transition-colors flex-shrink-0">
                                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                    <?= !empty($jornada['jornada_concluida']) ? 'Ver' : 'Iniciar' ?>
                                </a>
                            <?php else: ?>
                                <span class="px-3 py-2 <?= ($statusJornada === 'Expirado') ? 'bg-red-100 text-red-700' : 'bg-gray-200 text-gray-600' ?> text-sm font-medium rounded-lg cursor-not-allowed flex-shrink-0" title="<?= htmlspecialchars($mensagemBloqueio) ?>"><?= htmlspecialchars($mensagemBloqueio) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php elseif ($layoutJornadas === 'list'): ?>
                        <div class="border border-gray-200 rounded-xl p-4 hover:bg-gray-50/80 transition-colors">
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                <div class="flex-1 min-w-0">
                                    <h3 class="font-semibold text-gray-900 text-sm sm:text-base line-clamp-2 break-words" title="<?= htmlspecialchars($tituloJornada) ?>"><?= htmlspecialchars($tituloJornada) ?></h3>
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-0.5 mt-1 text-sm text-gray-600">
                                        <?php if (!empty($jornada['materia_nome'])): ?><span><?= htmlspecialchars($jornada['materia_nome']) ?></span><?php endif; ?>
                                        <?php if (!empty($jornada['professor_nome'])): ?><span>Prof. <?= htmlspecialchars($jornada['professor_nome']) ?></span><?php endif; ?>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2 flex-shrink-0">
                                    <span class="px-2.5 py-1 <?= $corStatus ?> text-xs font-medium rounded-full"><?= $statusJornada ?></span>
                                    <?php if ($podeIniciar): ?>
                                        <a href="<?= URL ?>/jornadas/<?= $jornada['id'] ?>" class="inline-flex items-center px-4 py-2 bg-blue-500 text-white text-sm font-medium rounded-lg hover:bg-blue-600 transition-colors">
                                            <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                            <?= !empty($jornada['jornada_concluida']) ? 'Ver Jornada' : 'Iniciar Jornada' ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="px-4 py-2 <?= ($statusJornada === 'Expirado') ? 'bg-red-100 text-red-700' : 'bg-gray-200 text-gray-600' ?> text-sm font-medium rounded-lg cursor-not-allowed" title="<?= htmlspecialchars($mensagemBloqueio) ?>"><?= htmlspecialchars($mensagemBloqueio) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php else: ?>
                        <div class="border border-gray-200 rounded-xl p-4 sm:p-5 hover:bg-gray-50/80 transition-colors">
                            <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                                <div class="flex-1 min-w-0">
                                    <div class="flex flex-wrap items-center gap-2 sm:gap-3 mb-2">
                                        <h3 class="font-semibold text-gray-900 text-sm sm:text-base line-clamp-2 break-words flex-1 min-w-0" title="<?= htmlspecialchars($tituloJornada) ?>"><?= htmlspecialchars($tituloJornada) ?></h3>
                                        <span class="px-2.5 py-1 <?= $corStatus ?> text-xs font-medium rounded-full flex-shrink-0"><?= $statusJornada ?></span>
                                    </div>
                                    <div class="flex flex-col gap-1 text-sm text-gray-600">
                                        <?php if (!empty($jornada['materia_nome'])): ?>
                                            <span class="flex items-center gap-1.5">
                                                <svg class="w-4 h-4 flex-shrink-0 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13"></path></svg>
                                                <?= htmlspecialchars($jornada['materia_nome']) ?>
                                            </span>
                                        <?php endif; ?>
                                        <?php if (!empty($jornada['professor_nome'])): ?>
                                            <span class="flex items-center gap-1.5">
                                                <svg class="w-4 h-4 flex-shrink-0 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                                                Prof. <?= htmlspecialchars($jornada['professor_nome']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($jornada['data_inicio']) || !empty($jornada['data_fim'])): ?>
                                        <div class="mt-2 pt-2 border-t border-gray-100 flex flex-wrap gap-x-4 gap-y-0.5 text-xs text-gray-500">
                                            <?php if (!empty($jornada['data_inicio'])): ?>
                                                <span>Início: <?= date('d/m/Y', strtotime($jornada['data_inicio'])) ?><?= !empty($jornada['hora_inicio']) ? ' às ' . date('H:i', strtotime($jornada['hora_inicio'])) : '' ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($jornada['data_fim'])): ?>
                                                <span>Término: <?= date('d/m/Y', strtotime($jornada['data_fim'])) ?><?= !empty($jornada['hora_fim']) ? ' às ' . date('H:i', strtotime($jornada['hora_fim'])) : '' ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="flex-shrink-0 sm:ml-4">
                                    <?php if ($podeIniciar): ?>
                                        <a href="<?= URL ?>/jornadas/<?= $jornada['id'] ?>" 
                                           class="inline-flex items-center justify-center px-4 py-2.5 bg-blue-500 text-white text-sm font-medium rounded-lg hover:bg-blue-600 transition-colors w-full sm:w-auto">
                                            <svg class="w-4 h-4 mr-1.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"></path>
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                            </svg>
                                            <?= !empty($jornada['jornada_concluida']) ? 'Ver Jornada' : 'Iniciar Jornada' ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="inline-flex items-center justify-center px-4 py-2.5 <?= ($statusJornada === 'Expirado') ? 'bg-red-100 text-red-700' : 'bg-gray-200 text-gray-600' ?> text-sm font-medium rounded-lg cursor-not-allowed w-full sm:w-auto" title="<?= htmlspecialchars($mensagemBloqueio) ?>">
                                            <?= htmlspecialchars($mensagemBloqueio) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
