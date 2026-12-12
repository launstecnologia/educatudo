<?php
require __DIR__ . '/_helpers.php';
$stats = is_array($stats ?? null) ? $stats : [
    'total_jornadas' => 0,
    'jornadas_aguardando' => 0,
    'jornadas_em_andamento' => 0,
    'jornadas_concluidas' => 0,
    'total_realizou_jornada' => 0,
    'total_nao_realizou_jornada' => 0,
    'total_turmas' => 0,
    'pontos_atencao' => [],
];
$total_mensagens_nao_lidas = (int) ($total_mensagens_nao_lidas ?? 0);

static $profResumoCssEmitido = false;
if (!$profResumoCssEmitido):
    $profResumoCssEmitido = true;
?>
<style>
.prof-resumo-root {
    container-type: inline-size;
    container-name: prof-resumo;
    width: 100%;
    height: 100%;
}
.prof-resumo-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 0.75rem;
    height: 100%;
}
.prof-resumo-card {
    background: #fff;
    border-radius: 0.75rem;
    box-shadow: 0 4px 14px rgba(15, 23, 42, 0.08);
    padding: 0.875rem 1rem;
    min-width: 0;
}
.prof-resumo-card .prof-resumo-title { font-size: 0.75rem; font-weight: 500; color: #4b5563; margin: 0; }
.prof-resumo-card .prof-resumo-value { font-size: 1.5rem; font-weight: 700; color: #111827; margin: 0.15rem 0 0; line-height: 1.15; }
.prof-resumo-card .prof-resumo-icon {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 0.5rem;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.prof-resumo-card .prof-resumo-icon svg { width: 1.1rem; height: 1.1rem; }
.prof-resumo-card .prof-resumo-meta { font-size: 0.7rem; color: #6b7280; }
.prof-resumo-card .prof-resumo-rows { margin-top: 0.65rem; padding-top: 0.65rem; border-top: 1px solid #e5e7eb; display: grid; gap: 0.3rem; }
.prof-resumo-card .prof-resumo-row { display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; font-size: 0.7rem; }
@container prof-resumo (min-width: 420px) {
    .prof-resumo-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; }
    .prof-resumo-card { padding: 1.15rem; }
    .prof-resumo-card .prof-resumo-title { font-size: 0.875rem; }
    .prof-resumo-card .prof-resumo-value { font-size: 1.875rem; }
    .prof-resumo-card .prof-resumo-icon { width: 3rem; height: 3rem; border-radius: 0.75rem; }
    .prof-resumo-card .prof-resumo-icon svg { width: 1.5rem; height: 1.5rem; }
    .prof-resumo-card .prof-resumo-row { font-size: 0.8rem; }
}
@container prof-resumo (min-width: 760px) {
    .prof-resumo-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1.25rem; }
}
</style>
<?php endif; ?>
<div class="prof-resumo-root">
    <div class="prof-resumo-grid">
        <div class="prof-resumo-card" style="border-left: 4px solid #3b82f6">
            <div class="flex items-center justify-between gap-2 mb-2">
                <div class="min-w-0">
                    <p class="prof-resumo-title">Total de Jornadas</p>
                    <p class="prof-resumo-value"><?= (int) ($stats['total_jornadas'] ?? 0) ?></p>
                </div>
                <div class="prof-resumo-icon" style="background:#dbeafe;color:#2563eb">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path></svg>
                </div>
            </div>
            <div class="prof-resumo-rows">
                <div class="prof-resumo-row"><span class="text-gray-600">Aguardando</span><span class="font-semibold text-yellow-600"><?= (int) ($stats['jornadas_aguardando'] ?? 0) ?></span></div>
                <div class="prof-resumo-row"><span class="text-gray-600">Em Andamento</span><span class="font-semibold text-blue-600"><?= (int) ($stats['jornadas_em_andamento'] ?? 0) ?></span></div>
                <div class="prof-resumo-row"><span class="text-gray-600">Concluído</span><span class="font-semibold text-green-600"><?= (int) ($stats['jornadas_concluidas'] ?? 0) ?></span></div>
                <div class="prof-resumo-row"><span class="text-gray-600">Realizou</span><span class="font-semibold text-green-600"><?= (int) ($stats['total_realizou_jornada'] ?? 0) ?></span></div>
                <div class="prof-resumo-row"><span class="text-gray-600">Não realizou</span><span class="font-semibold text-red-600"><?= (int) ($stats['total_nao_realizou_jornada'] ?? 0) ?></span></div>
            </div>
        </div>

        <div class="prof-resumo-card" style="border-left: 4px solid #22c55e">
            <div class="flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="prof-resumo-title">Mensagens de Alunos</p>
                    <p class="prof-resumo-value"><?= $total_mensagens_nao_lidas ?></p>
                    <p class="prof-resumo-meta mt-1"><?= $total_mensagens_nao_lidas > 0 ? 'não lida(s)' : 'nenhuma pendente' ?></p>
                </div>
                <div class="prof-resumo-icon" style="background:#dcfce7;color:#16a34a">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path></svg>
                </div>
            </div>
            <?php if ($total_mensagens_nao_lidas > 0): ?>
                <div class="mt-3 pt-3 border-t border-gray-200">
                    <a href="<?= htmlspecialchars($dashHref('/professor/chat')) ?>" class="text-xs font-medium text-blue-600 hover:text-blue-700<?= $dashPreview ? ' pointer-events-none' : '' ?>">Ver conversas →</a>
                </div>
            <?php endif; ?>
        </div>

        <div class="prof-resumo-card" style="border-left: 4px solid #a855f7">
            <div class="flex items-center justify-between gap-2 mb-2">
                <div class="min-w-0">
                    <p class="prof-resumo-title">Turmas Ativas</p>
                    <p class="prof-resumo-value"><?= (int) ($stats['total_turmas'] ?? 0) ?></p>
                </div>
                <div class="prof-resumo-icon" style="background:#f3e8ff;color:#9333ea">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                </div>
            </div>
            <div class="pt-3 border-t border-gray-200">
                <?php if (!empty($stats['pontos_atencao'])): ?>
                    <p class="text-xs font-semibold text-gray-700 mb-1">Pontos de Atenção</p>
                    <?php foreach ($stats['pontos_atencao'] as $ponto): ?>
                        <?php if (($ponto['tipo'] ?? '') === 'alunos_pendentes'): ?>
                            <div class="space-y-1">
                                <?php foreach (array_slice($ponto['dados'] ?? [], 0, 3) as $aluno): ?>
                                    <div class="flex justify-between items-center text-xs gap-2">
                                        <span class="text-gray-600 truncate"><?= htmlspecialchars((string) ($aluno['nome'] ?? '')) ?></span>
                                        <span class="text-red-600 font-semibold"><?= (int) ($aluno['total_pendentes'] ?? 0) ?> pend.</span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="prof-resumo-meta">Nenhum ponto de atenção</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
