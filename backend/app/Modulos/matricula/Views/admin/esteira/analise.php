<?php
/**
 * Esteira de Matrícula — análise da ficha e documentos (status em_analise).
 *
 * Variáveis:
 * - $processo      ['id','aluno_nome','resp_nome','resp_email','serie_turma'|'turma_nome','status']
 * - $checklist     list de ['chave','rotulo','obrigatorio'(bool),'situacao' (pendente|enviado|conferido|recusado),
 *                  'arquivo_url'?,'arquivo_nome'?,'enviado_em'?,'observacao'?]
 * - $resumo_ficha  list de ['rotulo','valor'] (opcional)
 * - $pendencias    pendências já abertas: ['descricao','criado_em','resolvido_em'?] (opcional)
 * - $csrf_token, $status_message, $status_type
 * POST: /admin/matricula/esteira/{id}/analise/aprovar   (documentos_conferidos[])
 *       /admin/matricula/esteira/{id}/analise/pendencia (itens[], mensagem)
 */
$esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$fmtDt = fn($d) => $d ? date('d/m/Y H:i', strtotime((string) $d)) : '—';
$processo = $processo ?? [];
$checklist = $checklist ?? [];
$resumoFicha = $resumo_ficha ?? [];
$pendencias = $pendencias ?? [];
$id = (int) ($processo['id'] ?? 0);
$base = URL . '/admin/matricula/esteira/' . $id;
$urlProcesso = URL . '/admin/matricula/' . $id;
$emAnalise = ($processo['status'] ?? '') === 'em_analise';

$situacoes = [
    'pendente'  => ['Não enviado', 'bg-gray-100 text-gray-700'],
    'enviado'   => ['Enviado', 'bg-blue-100 text-blue-700'],
    'conferido' => ['Conferido', 'bg-green-100 text-green-700'],
    'recusado'  => ['Recusado', 'bg-red-100 text-red-700'],
];
$obrigatoriosFaltando = 0;
foreach ($checklist as $item) {
    if (!empty($item['obrigatorio']) && ($item['situacao'] ?? 'pendente') === 'pendente') {
        $obrigatoriosFaltando++;
    }
}

$page_header_title    = 'Análise — ' . ($processo['aluno_nome'] ?? '');
$page_header_subtitle = trim(($processo['serie_turma'] ?? ($processo['turma_nome'] ?? '')) . (!empty($processo['resp_nome']) ? ' · Responsável: ' . $processo['resp_nome'] : ''));
$page_header_icon     = 'fa-solid fa-clipboard-check';
ob_start(); ?>
<a href="<?= $esc($urlProcesso) ?>" class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
    <i class="fa-solid fa-file-lines mr-2 text-gray-500"></i>
    Ver processo
</a>
<a href="<?= $esc(URL . '/admin/matricula/esteira') ?>" class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
    <i class="fa-solid fa-table-columns mr-2 text-gray-500"></i>
    Esteira
</a>
<?php $page_header_actions = ob_get_clean();
include __DIR__ . '/../../../../../Views/admin/_partials/page_header_list.php'; ?>

<?php if (!empty($status_message)): ?>
<div class="mb-4 p-3 rounded-xl text-sm <?= ($status_type ?? '') === 'error' ? 'bg-red-50 text-red-700 border border-red-200' : 'bg-green-50 text-green-700 border border-green-200' ?>">
    <?= $esc($status_message) ?>
</div>
<?php endif; ?>

<?php if (!$emAnalise): ?>
<div class="mb-4 p-3 rounded-xl text-sm bg-yellow-50 text-yellow-800 border border-yellow-200">
    <i class="fa-solid fa-circle-info mr-1.5"></i>
    Este processo não está em análise. As ações abaixo ficam desabilitadas.
</div>
<?php endif; ?>

<div class="space-y-6">
    <form method="POST" action="<?= $esc($base . '/analise/aprovar') ?>" class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">1</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Documentos</p>
                    <p class="text-sm text-gray-500 mt-0.5">Marque o que foi conferido. Obrigatórios precisam estar conferidos para aprovar.</p>
                </div>
            </div>
            <?php if ($obrigatoriosFaltando > 0): ?>
            <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-orange-100 text-orange-700 text-xs font-medium">
                <?= $obrigatoriosFaltando ?> obrigatório<?= $obrigatoriosFaltando > 1 ? 's' : '' ?> sem envio
            </span>
            <?php endif; ?>
        </div>
        <div class="p-5">
            <?php if ($checklist === []): ?>
            <p class="text-sm text-gray-500">Nenhum documento configurado para este processo.</p>
            <?php else: ?>
            <ul class="divide-y divide-gray-100">
                <?php foreach ($checklist as $item):
                    $chave = (string) ($item['chave'] ?? '');
                    $situacao = (string) ($item['situacao'] ?? 'pendente');
                    [$rotuloSit, $corSit] = $situacoes[$situacao] ?? [$situacao, 'bg-gray-100 text-gray-700'];
                    $temArquivo = !empty($item['arquivo_url']);
                ?>
                <li class="flex flex-wrap items-center gap-4 py-3">
                    <label class="flex items-center gap-3 flex-1 min-w-[14rem] <?= $temArquivo ? 'cursor-pointer' : '' ?>">
                        <input type="checkbox" name="documentos_conferidos[]" value="<?= $esc($chave) ?>"
                               class="w-4 h-4 rounded border-gray-300"
                               <?= $situacao === 'conferido' ? 'checked' : '' ?>
                               <?= (!$temArquivo || !$emAnalise) ? 'disabled' : '' ?>>
                        <span class="text-sm text-gray-800">
                            <?= $esc($item['rotulo'] ?? $chave) ?>
                            <?php if (!empty($item['obrigatorio'])): ?><span class="text-red-500" title="Obrigatório">*</span><?php endif; ?>
                            <?php if (!empty($item['observacao'])): ?>
                            <span class="block text-xs text-gray-500"><?= $esc($item['observacao']) ?></span>
                            <?php endif; ?>
                        </span>
                    </label>
                    <span class="text-xs px-2 py-0.5 rounded-full <?= $corSit ?>"><?= $esc($rotuloSit) ?></span>
                    <?php if ($temArquivo): ?>
                    <a href="<?= $esc($item['arquivo_url']) ?>" target="_blank" rel="noopener"
                       class="inline-flex items-center gap-1.5 text-sm text-gray-700 hover:text-gray-900" title="<?= $esc($item['arquivo_nome'] ?? 'Abrir arquivo') ?>">
                        <i class="fa-regular fa-file text-gray-400"></i>
                        Abrir
                        <span class="text-xs text-gray-400"><?= $esc($fmtDt($item['enviado_em'] ?? null)) ?></span>
                    </a>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
            <div class="flex justify-end mt-5">
                <button type="submit" <?= !$emAnalise ? 'disabled' : '' ?>
                        class="inline-flex items-center px-6 py-2 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                    <i class="fa-solid fa-check-double mr-2"></i>
                    Aprovar análise
                </button>
            </div>
        </div>
    </form>

    <form method="POST" action="<?= $esc($base . '/analise/pendencia') ?>" class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">2</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Abrir pendência para a família</p>
                    <p class="text-sm text-gray-500 mt-0.5">O processo volta para a coluna Ficha e a família recebe o aviso por e-mail.</p>
                </div>
            </div>
        </div>
        <div class="p-5">
            <?php if ($checklist !== []): ?>
            <p class="text-sm font-medium text-gray-700 mb-2">Itens com problema</p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-2 mb-5">
                <?php foreach ($checklist as $item): $chave = (string) ($item['chave'] ?? ''); ?>
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="itens[]" value="<?= $esc($chave) ?>" class="w-4 h-4 rounded border-gray-300"
                           <?= ($item['situacao'] ?? '') === 'recusado' ? 'checked' : '' ?> <?= !$emAnalise ? 'disabled' : '' ?>>
                    <?= $esc($item['rotulo'] ?? $chave) ?>
                </label>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <label for="mensagem" class="block text-sm font-medium text-gray-700 mb-2">Mensagem para a família <span class="text-red-500">*</span></label>
            <textarea id="mensagem" name="mensagem" rows="3" maxlength="1000" required <?= !$emAnalise ? 'disabled' : '' ?>
                      placeholder="Ex.: o comprovante de residência está ilegível, envie uma nova foto."
                      class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent"></textarea>
            <div class="flex justify-end mt-5">
                <button type="submit" <?= !$emAnalise ? 'disabled' : '' ?>
                        class="inline-flex items-center px-6 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                    <i class="fa-solid fa-flag mr-2 text-orange-500"></i>
                    Abrir pendência
                </button>
            </div>
        </div>
    </form>

    <?php if ($resumoFicha !== []): ?>
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="border-b border-gray-200 bg-gray-50 px-5 py-4">
            <p class="text-sm font-semibold text-gray-900">Ficha preenchida pela família</p>
        </div>
        <dl class="p-5 grid grid-cols-1 md:grid-cols-3 gap-4">
            <?php foreach ($resumoFicha as $linha): ?>
            <div>
                <dt class="text-xs text-gray-500"><?= $esc($linha['rotulo'] ?? '') ?></dt>
                <dd class="text-sm text-gray-900 mt-0.5 break-words"><?= $esc(($linha['valor'] ?? '') !== '' ? $linha['valor'] : '—') ?></dd>
            </div>
            <?php endforeach; ?>
        </dl>
    </div>
    <?php endif; ?>

    <?php if ($pendencias !== []): ?>
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="border-b border-gray-200 bg-gray-50 px-5 py-4">
            <p class="text-sm font-semibold text-gray-900">Histórico de pendências</p>
        </div>
        <ul class="p-5 space-y-3">
            <?php foreach ($pendencias as $pend): ?>
            <li class="flex items-start gap-3 text-sm">
                <i class="fa-solid <?= !empty($pend['resolvido_em']) ? 'fa-circle-check text-green-600' : 'fa-flag text-orange-500' ?> mt-0.5"></i>
                <div>
                    <p class="text-gray-800"><?= nl2br($esc($pend['descricao'] ?? '')) ?></p>
                    <p class="text-xs text-gray-400 mt-0.5">
                        Aberta em <?= $esc($fmtDt($pend['criado_em'] ?? null)) ?>
                        <?php if (!empty($pend['resolvido_em'])): ?> · resolvida em <?= $esc($fmtDt($pend['resolvido_em'])) ?><?php endif; ?>
                    </p>
                </div>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
</div>
