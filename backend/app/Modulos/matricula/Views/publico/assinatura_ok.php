<?php
/**
 * Assinatura interna concluída.
 *
 * Variáveis:
 * - $documento        'termo' | 'contrato'
 * - $assinante_nome, $assinado_em (Y-m-d H:i:s)
 * - $codigo_verificacao (opcional) — protocolo da assinatura
 * - $logo_src, $escola_nome, $processo
 * - $url_portal, $url_pdf, $url_comprovante (opcionais)
 */
$esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$ehTermo = ($documento ?? 'contrato') === 'termo';
$processo = $processo ?? [];
$sem_cabecalho_marca = true;
$larguraPublica = 'max-w-4xl';
$tituloOk = $ehTermo ? 'Pré-matrícula realizada com sucesso' : 'Contrato assinado com sucesso';

include __DIR__ . '/_familia_estilo.php';
?>
<div class="fam-raiz">
    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 pt-8 pb-6 text-center border-b border-gray-100">
            <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-green-100 text-green-600">
                <i class="fa-solid fa-check text-3xl"></i>
            </span>
            <h1 class="mt-4 text-2xl font-bold text-gray-900"><?= $esc($tituloOk) ?></h1>
            <p class="mt-2 text-sm text-gray-500">
                <?php if ($ehTermo): ?>
                A vaga de <?= $esc($processo['aluno_nome'] ?? 'o aluno') ?><?= !empty($processo['serie_turma']) ? ' · ' . $esc($processo['serie_turma']) : '' ?> está reservada.
                <?php else: ?>
                Recebemos sua assinatura. A secretaria vai concluir a matrícula.
                <?php endif; ?>
            </p>
        </div>

        <div class="p-5 sm:p-6 space-y-5">
            <div class="rounded-xl bg-gray-50 p-4 text-sm space-y-1">
                <?php if (!empty($assinante_nome)): ?>
                <p><span class="text-gray-500">Assinado por:</span> <span class="text-gray-900 font-medium"><?= $esc($assinante_nome) ?></span></p>
                <?php endif; ?>
                <?php if (!empty($assinado_em)): ?>
                <p><span class="text-gray-500">Data e hora:</span> <span class="text-gray-900"><?= $esc(date('d/m/Y H:i', strtotime((string) $assinado_em))) ?></span></p>
                <?php endif; ?>
                <?php if (!empty($codigo_verificacao)): ?>
                <p><span class="text-gray-500">Protocolo:</span> <span class="text-gray-900 font-mono text-xs break-all"><?= $esc($codigo_verificacao) ?></span></p>
                <?php endif; ?>
            </div>

            <?php if (!empty($url_pdf)): ?>
            <div class="rounded-xl border border-gray-200 overflow-hidden bg-gray-100">
                <div class="flex items-center justify-between gap-3 px-4 py-2 bg-white border-b border-gray-200">
                    <p class="text-sm font-medium text-gray-800"><?= $ehTermo ? 'Termo assinado' : 'Contrato assinado' ?></p>
                    <a href="<?= $esc($url_pdf) ?>" target="_blank" rel="noopener" class="text-sm text-gray-600 hover:text-gray-900">
                        Abrir em nova aba
                    </a>
                </div>
                <iframe src="<?= $esc($url_pdf) ?>" title="<?= $esc($tituloOk) ?>"
                        style="display:block;width:100%;height:72vh;min-height:520px;border:0;background:#525659"></iframe>
            </div>
            <?php endif; ?>

            <div class="space-y-3">
                <?php if (!empty($url_portal)): ?>
                <a href="<?= $esc($url_portal) ?>" class="fam-cta w-full flex items-center justify-center gap-2 py-3.5 rounded-xl font-semibold transition">
                    <i class="fa-solid fa-list-check"></i> Ver próximos passos
                </a>
                <?php endif; ?>
                <?php if (!empty($url_comprovante)): ?>
                <a href="<?= $esc($url_comprovante) ?>" target="_blank" rel="noopener" class="w-full flex items-center justify-center gap-2 py-3 rounded-xl font-medium border border-gray-300 text-gray-700 hover:bg-gray-50 transition">
                    <i class="fa-solid fa-file-pdf"></i> Baixar comprovante da assinatura
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
