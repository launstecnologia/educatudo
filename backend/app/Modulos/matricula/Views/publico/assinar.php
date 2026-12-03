<?php
/**
 * Assinatura interna (termo de reserva ou contrato) — passo 1: revisar e pedir código.
 *
 * Variáveis:
 * - $documento          'termo' | 'contrato'
 * - $processo           ['aluno_nome','serie_turma'?,'ano_letivo_nome'?]
 * - $resumo             list de ['rotulo','valor'] (valores, vencimentos, prazo da reserva…)
 * - $conteudo_html      HTML do documento já sanitizado no servidor (opcional)
 * - $url_pdf            prévia em PDF (opcional)
 * - $assinante_nome     nome do responsável
 * - $email_mascarado    ex.: ma***@gmail.com
 * - $url_pedir_codigo   POST
 * - $url_portal, $csrf_token, $erro?
 */
$esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$ehTermo = ($documento ?? 'contrato') === 'termo';
$titulo = $ehTermo ? 'Termo de pré-matrícula' : 'Contrato de prestação de serviços educacionais';
$processo = $processo ?? [];
$resumo = $resumo ?? [];
$temHtml = is_string($conteudo_html ?? null) && trim((string) $conteudo_html) !== '';

$sem_cabecalho_marca = true;
$larguraPublica = 'max-w-4xl';

include __DIR__ . '/_familia_estilo.php';
?>
<div class="fam-raiz space-y-4">
    <?php if (!empty($url_portal)): ?>
    <a href="<?= $esc($url_portal) ?>" class="inline-flex items-center text-sm text-gray-600 hover:text-gray-900">
        <i class="fa-solid fa-arrow-left mr-2"></i> Voltar
    </a>
    <?php endif; ?>

    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 pt-8 pb-6 text-center border-b border-gray-100">
            <h1 class="text-2xl font-bold text-gray-900"><?= $esc($titulo) ?></h1>
            <p class="mt-1 text-sm text-gray-500">
                <?= $esc($processo['aluno_nome'] ?? '') ?><?= !empty($processo['serie_turma']) ? ' · ' . $esc($processo['serie_turma']) : '' ?>
            </p>
        </div>

        <div class="p-5 sm:p-6 space-y-5">
            <?php if (!empty($erro)): ?>
            <div class="p-3 rounded-xl text-sm bg-red-50 text-red-700 border border-red-200">
                <i class="fa-solid fa-circle-exclamation mr-1.5"></i><?= $esc($erro) ?>
            </div>
            <?php endif; ?>

            <?php if ($resumo !== []): ?>
            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <?php foreach ($resumo as $linha): ?>
                <div class="rounded-xl bg-gray-50 p-3">
                    <dt class="text-xs text-gray-500"><?= $esc($linha['rotulo'] ?? '') ?></dt>
                    <dd class="text-sm font-semibold text-gray-900 mt-0.5"><?= $esc($linha['valor'] ?? '') ?></dd>
                </div>
                <?php endforeach; ?>
            </dl>
            <?php endif; ?>

            <?php if ($temHtml): ?>
            <div class="prose prose-sm max-w-none text-gray-800 border border-gray-100 rounded-xl p-4 max-h-96 overflow-y-auto">
                <?= $conteudo_html ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($url_pdf)): ?>
            <div class="rounded-xl border border-gray-200 overflow-hidden bg-gray-100">
                <div class="flex items-center justify-between gap-3 px-4 py-2 bg-white border-b border-gray-200">
                    <p class="text-sm font-medium text-gray-800">Termo em PDF</p>
                    <a href="<?= $esc($url_pdf) ?>" target="_blank" rel="noopener" class="text-sm text-gray-600 hover:text-gray-900">
                        Abrir em nova aba
                    </a>
                </div>
                <iframe src="<?= $esc($url_pdf) ?>" title="<?= $esc($titulo) ?>"
                        style="display:block;width:100%;height:72vh;min-height:520px;border:0;background:#525659"></iframe>
            </div>
            <?php endif; ?>

            <?php if (!empty($documento_hash)): ?>
            <div class="rounded-xl bg-gray-50 border border-gray-200 p-3">
                <p class="text-xs text-gray-500">Hash SHA-256 do documento</p>
                <p class="mt-1 text-xs font-mono text-gray-800 break-all"><?= $esc($documento_hash) ?></p>
            </div>
            <?php endif; ?>

            <form method="POST" action="<?= $esc($url_pedir_codigo ?? '') ?>" class="space-y-4 pt-2 border-t border-gray-100"
                  data-fam-loading-texto="Enviando o código…">
                <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
                <div>
                    <label for="nome_assinante" class="block text-sm font-medium text-gray-700 mb-1.5">Seu nome completo <span class="text-red-500">*</span></label>
                    <input id="nome_assinante" type="text" name="nome_assinante" value="<?= $esc($assinante_nome ?? '') ?>" required maxlength="150" autocomplete="name"
                           class="fam-input w-full border border-gray-300 rounded-xl px-4 py-3 text-base">
                </div>
                <label class="flex items-start gap-3 text-sm text-gray-700">
                    <input type="checkbox" name="aceite" value="1" required class="mt-0.5 w-5 h-5 rounded border-gray-300">
                    Li e concordo com o <?= $ehTermo ? 'termo de pré-matrícula' : 'contrato' ?> acima.
                </label>
                <button type="submit" class="fam-cta w-full flex items-center justify-center gap-2 py-3.5 rounded-xl font-semibold transition">
                    <i class="fa-solid fa-envelope"></i> Receber código de assinatura
                </button>
                <p class="text-xs text-gray-500 text-center">
                    Enviaremos um código de 6 dígitos<?= !empty($email_mascarado) ? ' para ' . $esc($email_mascarado) : ' para o seu e-mail' ?> e por SMS no celular cadastrado.
                    Registramos data, hora e IP da assinatura.
                </p>
            </form>
        </div>
    </div>
</div>
