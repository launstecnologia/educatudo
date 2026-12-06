<?php
$em_subtitulo = $modelo['rotulo'] . ' — versão em uso: v' . (int) $modelo['versao'] . ($modelo['origem'] === 'escola' ? ' (da escola)' : ' (padrão da plataforma)');
$em_acoes = '<a href="' . URL . '/admin/educamail/modelos" class="text-gray-600 hover:text-gray-900">← Voltar</a>';
include dirname(__DIR__) . '/_cabecalho.php';
$variaveis = implode(' ', array_map(static fn($v) => '{{' . $v . '}}', $modelo['variaveis']));
?>
<div class="space-y-6">
    <div class="bg-white rounded-xl shadow-lg p-6 w-full">
        <form method="post" action="<?= URL ?>/admin/educamail/modelos/salvar">
            <?= $emToken ?>
            <input type="hidden" name="chave" value="<?= educamail_e($modelo['chave']) ?>">
            <p class="text-sm text-gray-600 mb-6">Variáveis disponíveis: <code class="text-xs bg-gray-100 rounded px-1 py-0.5"><?= educamail_e($variaveis) ?></code>. Valores são escapados automaticamente; links (<code>_url</code>) só aceitam http(s).</p>
            <div class="mb-6">
                <label class="<?= $emLabel ?>" for="em-assunto">Assunto <span class="text-red-500">*</span></label>
                <input id="em-assunto" name="assunto" required maxlength="255" class="<?= $emCampo ?>" value="<?= educamail_e($modelo['assunto']) ?>" <?= $pode_alterar ? '' : 'disabled' ?>>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                <div>
                    <label class="<?= $emLabel ?>" for="em-html">Versão HTML</label>
                    <textarea id="em-html" name="html" rows="14" class="<?= $emCampo ?> font-mono text-sm" <?= $pode_alterar ? '' : 'disabled' ?>><?= educamail_e($modelo['html']) ?></textarea>
                    <p class="text-xs text-gray-500 mt-1">Scripts, formulários e estilos externos são removidos ao salvar.</p>
                </div>
                <div>
                    <label class="<?= $emLabel ?>" for="em-texto">Versão texto <span class="text-red-500">*</span></label>
                    <textarea id="em-texto" name="texto" rows="14" required class="<?= $emCampo ?> font-mono text-sm" <?= $pode_alterar ? '' : 'disabled' ?>><?= educamail_e($modelo['texto']) ?></textarea>
                </div>
            </div>
            <?php if ($pode_alterar): ?>
                <div class="flex justify-end">
                    <button type="submit" class="<?= $emBotao ?>"><i class="fa-solid fa-floppy-disk mr-2" aria-hidden="true"></i>Salvar como nova versão</button>
                </div>
            <?php endif; ?>
        </form>
    </div>

    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div>
                <p class="text-sm font-semibold text-gray-900">Prévia da versão em uso</p>
                <p class="text-xs text-gray-500">Com dados fictícios. Salve antes para ver as alterações.</p>
            </div>
            <?php if (!empty($pode_testar) && $email_usuario !== ''): ?>
                <form method="post" action="<?= URL ?>/admin/educamail/modelos/testar">
                    <?= $emToken ?>
                    <input type="hidden" name="chave" value="<?= educamail_e($modelo['chave']) ?>">
                    <button type="submit" class="<?= $emBotaoSecundario ?>"><i class="fa-solid fa-paper-plane mr-2 text-gray-500" aria-hidden="true"></i>Enviar teste para <?= educamail_e($email_usuario) ?></button>
                </form>
            <?php endif; ?>
        </div>
        <div class="p-5 space-y-4">
            <p class="text-sm"><span class="text-gray-500">Assunto:</span> <strong class="text-gray-900"><?= educamail_e($previa['assunto']) ?></strong></p>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <iframe title="Prévia HTML do modelo" sandbox="" referrerpolicy="no-referrer" class="w-full h-80 border border-gray-200 rounded-lg bg-white"
                        srcdoc="<?= educamail_e('<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{font-family:sans-serif;color:#111827;padding:12px}</style></head><body>' . $previa['html'] . '</body></html>') ?>"></iframe>
                <pre class="w-full h-80 overflow-auto border border-gray-200 rounded-lg bg-gray-50 p-3 text-xs text-gray-800 whitespace-pre-wrap"><?= educamail_e($previa['texto']) ?></pre>
            </div>
        </div>
    </section>

    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <p class="text-sm font-semibold text-gray-900">Versões da escola</p>
            <?php if ($pode_alterar && $modelo['origem'] === 'escola'): ?>
                <form method="post" action="<?= URL ?>/admin/educamail/modelos/restaurar" onsubmit="return confirm('Voltar a usar o modelo padrão da plataforma? As versões da escola ficam guardadas.');">
                    <?= $emToken ?>
                    <input type="hidden" name="chave" value="<?= educamail_e($modelo['chave']) ?>">
                    <button type="submit" class="<?= $emBotaoSecundario ?>"><i class="fa-solid fa-rotate-left mr-2 text-gray-500" aria-hidden="true"></i>Restaurar padrão</button>
                </form>
            <?php endif; ?>
        </div>
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Versão</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Assunto</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Criada em</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Situação</th>
            </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
            <?php if (!$versoes): ?>
                <tr><td colspan="4" class="px-6 py-10 text-center text-gray-500 text-sm">Nenhuma versão própria. Em uso: modelo padrão da plataforma.</td></tr>
            <?php endif; ?>
            <?php foreach ($versoes as $v): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 text-sm text-gray-900">v<?= (int) $v['versao'] ?></td>
                    <td class="px-6 py-4 text-sm text-gray-700"><?= educamail_e($v['assunto']) ?></td>
                    <td class="px-6 py-4 text-sm text-gray-700"><?= educamail_data($v['criado_em']) ?></td>
                    <td class="px-6 py-4 text-sm"><?= (int) $v['ativo'] === 1 ? educamail_badge('ativo', 'Em uso') : educamail_badge('neutro', 'Arquivada') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
</div>
