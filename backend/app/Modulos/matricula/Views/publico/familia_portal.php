<?php
/**
 * Portal da família na esteira (acesso por link com token, sem login).
 *
 * Variáveis:
 * - $processo       ['aluno_nome','serie_turma'?,'turma_nome'?,'status','ano_letivo_nome'?]
 * - $proximo_passo  string (texto para a família)
 * - $pendencias     list de ['descricao'] (abertas)
 * - $links          ['ficha'?, 'assinar_termo'?, 'assinar_contrato'?, 'contrato_pdf'?] — só o que estiver disponível
 * - $nomeEscola, $contato_escola? ['telefone','email']
 */
$esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$processo = $processo ?? [];
$links = is_array($links ?? null) ? $links : [];
$pendencias = $pendencias ?? [];
$status = (string) ($processo['status'] ?? '');

$etapas = [
    ['Reserva da vaga', 'fa-ticket'],
    ['Ficha e documentos', 'fa-file-pen'],
    ['Análise da escola', 'fa-magnifying-glass'],
    ['Contrato', 'fa-file-signature'],
    ['Matrícula concluída', 'fa-graduation-cap'],
];
$etapaPorStatus = [
    'visita_registrada' => 0, 'aguardando_aprovacao' => 0, 'termo_enviado' => 0,
    'vaga_reservada' => 1, 'ficha_em_preenchimento' => 1, 'pendencia_familia' => 1,
    'em_analise' => 2,
    'contrato_em_revisao' => 3, 'contrato_enviado' => 3, 'assinado_familia' => 3, 'contrato_assinado' => 3,
    'matricula_efetivada' => 5,
];
$encerrado = in_array($status, ['reserva_expirada', 'desistencia', 'nao_aprovada', 'cancelada'], true);
$etapaAtual = $etapaPorStatus[$status] ?? 0;

$acoesFamilia = [];
if (!empty($links['assinar_termo'])) {
    $acoesFamilia[] = [$links['assinar_termo'], 'Assinar termo de reserva', 'fa-signature'];
}
if (!empty($links['ficha'])) {
    $acoesFamilia[] = [$links['ficha'], $status === 'pendencia_familia' ? 'Corrigir ficha' : 'Preencher ficha', 'fa-file-pen'];
}
if (!empty($links['assinar_contrato'])) {
    $acoesFamilia[] = [$links['assinar_contrato'], 'Assinar contrato', 'fa-file-signature'];
}

include __DIR__ . '/_familia_estilo.php';
?>
<div class="fam-raiz space-y-4">
    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 sm:p-6">
        <p class="text-sm text-gray-500">Matrícula<?= !empty($processo['ano_letivo_nome']) ? ' ' . $esc($processo['ano_letivo_nome']) : '' ?></p>
        <h1 class="text-xl sm:text-2xl font-bold text-gray-900 mt-1"><?= $esc($processo['aluno_nome'] ?? '') ?></h1>
        <?php $turma = $processo['serie_turma'] ?? ($processo['turma_nome'] ?? ''); ?>
        <?php if ($turma !== ''): ?>
        <p class="text-sm text-gray-600 mt-0.5"><?= $esc($turma) ?></p>
        <?php endif; ?>
    </div>

    <?php if ($encerrado): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-6 text-center">
        <i class="fa-solid fa-circle-info text-3xl text-gray-400 mb-3 block"></i>
        <p class="font-semibold text-gray-900">Este processo de matrícula foi encerrado.</p>
        <p class="text-sm text-gray-600 mt-1">Se precisar retomar, fale com a secretaria da escola.</p>
    </div>
    <?php else: ?>

    <div class="bg-white rounded-2xl shadow-sm border-2 fam-borda-primaria p-5 sm:p-6">
        <p class="text-xs font-semibold uppercase tracking-wide fam-texto-primaria">
            <?= $status === 'matricula_efetivada' ? 'Tudo pronto' : 'Próximo passo' ?>
        </p>
        <p class="text-base sm:text-lg text-gray-900 mt-1">
            <?= $esc($proximo_passo ?? ($status === 'matricula_efetivada' ? 'A matrícula está concluída. Bem-vindos!' : 'Aguarde o contato da escola.')) ?>
        </p>

        <?php if ($pendencias !== []): ?>
        <div class="mt-4 rounded-xl bg-orange-50 border border-orange-200 p-4">
            <p class="text-sm font-semibold text-orange-800"><i class="fa-solid fa-flag mr-1.5"></i> A escola pediu ajustes</p>
            <ul class="mt-2 space-y-1 text-sm text-orange-900 list-disc ml-5">
                <?php foreach ($pendencias as $p): ?>
                <li><?= $esc($p['descricao'] ?? '') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <?php if ($acoesFamilia !== []): ?>
        <div class="mt-5 space-y-3">
            <?php foreach ($acoesFamilia as $i => [$url, $rotulo, $icone]): ?>
            <a href="<?= $esc($url) ?>"
               class="<?= $i === 0 ? 'fam-cta' : 'bg-white border border-gray-300 text-gray-800 hover:bg-gray-50' ?> w-full flex items-center justify-center gap-2 py-3.5 rounded-xl font-semibold transition">
                <i class="fa-solid <?= $icone ?>"></i>
                <?= $esc($rotulo) ?>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 sm:p-6">
        <p class="text-sm font-semibold text-gray-900 mb-4">Andamento</p>
        <ol class="space-y-4">
            <?php foreach ($etapas as $i => [$rotulo, $icone]):
                $feita = $i < $etapaAtual;
                $atual = $i === $etapaAtual;
            ?>
            <li class="flex items-center gap-3">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full <?= $feita ? 'bg-green-100 text-green-700' : ($atual ? 'fam-cta' : 'bg-gray-100 text-gray-400') ?>">
                    <i class="fa-solid <?= $feita ? 'fa-check' : $icone ?> text-sm"></i>
                </span>
                <span class="text-sm <?= $atual ? 'font-semibold text-gray-900' : ($feita ? 'text-gray-700' : 'text-gray-400') ?>"><?= $esc($rotulo) ?></span>
                <?php if ($atual && $status !== 'matricula_efetivada'): ?>
                <span class="ml-auto text-xs px-2 py-0.5 rounded-full fam-fundo-suave fam-texto-primaria font-medium">Agora</span>
                <?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ol>
    </div>
    <?php endif; ?>

    <?php if (!empty($links['contrato_pdf'])): ?>
    <a href="<?= $esc($links['contrato_pdf']) ?>" class="flex items-center justify-center gap-2 text-sm text-gray-700 hover:text-gray-900 py-2">
        <i class="fa-solid fa-file-pdf"></i> Baixar contrato assinado
    </a>
    <?php endif; ?>

    <?php $contato = is_array($contato_escola ?? null) ? $contato_escola : []; ?>
    <?php if (!empty($contato['telefone']) || !empty($contato['email'])): ?>
    <div class="text-center text-sm text-gray-500 pt-2">
        Dúvidas? Fale com a secretaria
        <?php if (!empty($contato['telefone'])): ?>
        <span class="block mt-1"><i class="fa-solid fa-phone mr-1"></i><?= $esc($contato['telefone']) ?></span>
        <?php endif; ?>
        <?php if (!empty($contato['email'])): ?>
        <a href="mailto:<?= $esc($contato['email']) ?>" class="block mt-1 underline"><?= $esc($contato['email']) ?></a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
