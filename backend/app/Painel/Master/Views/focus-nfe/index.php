<?php
$esc = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$estado = is_array($estado ?? null) ? $estado : ['configurado' => false];
$erro_tabela = $erro_tabela ?? null;
$flash = $flash ?? null;
$csrf_token = (string) ($csrf_token ?? '');
$tipoFlash = (string) ($flash['type'] ?? '');
?>
<div class="max-w-3xl mx-auto space-y-8">
    <div>
        <h1 class="text-2xl font-bold text-slate-900"><?= $esc($page_title ?? 'Focus NFe') ?></h1>
        <p class="text-slate-600 mt-1 text-sm">Token da conta de <strong>revenda</strong> da Focus NFe. Com ele, cada escola cadastra a própria empresa e o certificado A1 em
            <span class="font-mono text-xs bg-slate-100 px-1 rounded">/admin/educa-fiscal/configurar</span>, e a Focus devolve o token da escola, que fica no cofre dela.
            O token é cifrado e nunca é exibido depois de gravado.</p>
    </div>

    <?php if (!empty($flash['message'])): ?>
    <div class="rounded-lg px-4 py-3 text-sm border <?= $tipoFlash === 'error' ? 'bg-red-50 text-red-800 border-red-200' : ($tipoFlash === 'success' ? 'bg-green-50 text-green-800 border-green-200' : 'bg-slate-50 text-slate-700 border-slate-200') ?>">
        <?= $esc($flash['message']) ?>
    </div>
    <?php endif; ?>

    <?php if ($erro_tabela): ?>
    <div class="bg-amber-50 border border-amber-200 text-amber-900 text-sm rounded-lg p-4"><?= $esc($erro_tabela) ?></div>
    <?php else: ?>

    <div class="bg-white rounded-xl shadow border border-slate-200 p-6 space-y-3">
        <h2 class="text-lg font-semibold text-slate-900">Situação</h2>
        <?php if (!empty($estado['configurado'])): ?>
            <p class="text-sm text-slate-700">Token gravado, terminando em <span class="font-mono">…<?= $esc($estado['final'] ?? '????') ?></span>.</p>
            <?php if ($estado['teste_ok'] !== null): ?>
            <p class="text-sm <?= $estado['teste_ok'] ? 'text-green-700' : 'text-red-700' ?>">
                Último teste (<?= $esc(date('d/m/Y H:i', (int) strtotime((string) $estado['teste_em']))) ?>): <?= $esc($estado['teste_msg']) ?>
            </p>
            <?php endif; ?>
            <div class="flex flex-wrap gap-2 pt-1">
                <form method="post" action="<?= URL ?>/master/focus-nfe/testar">
                    <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
                    <button class="px-4 py-2 rounded-lg text-sm font-semibold border border-slate-300 bg-white text-slate-700 hover:bg-slate-50">Testar acesso</button>
                </form>
                <form method="post" action="<?= URL ?>/master/focus-nfe/remover" onsubmit="return confirm('Remover o token de revenda? As escolas não conseguirão cadastrar empresa na Focus até gravar outro.');">
                    <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
                    <button class="px-4 py-2 rounded-lg text-sm font-semibold border border-red-200 bg-white text-red-700 hover:bg-red-50">Remover token</button>
                </form>
            </div>
        <?php else: ?>
            <p class="text-sm text-amber-800">Nenhum token gravado. As escolas ainda não conseguem cadastrar empresa nem certificado.</p>
        <?php endif; ?>
    </div>

    <form method="post" action="<?= URL ?>/master/focus-nfe/salvar" autocomplete="off" class="bg-white rounded-xl shadow border border-slate-200 p-6 space-y-4">
        <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
        <h2 class="text-lg font-semibold text-slate-900"><?= !empty($estado['configurado']) ? 'Trocar token' : 'Gravar token' ?></h2>
        <label class="block text-sm">
            <span class="font-medium text-slate-700">Token de revenda</span>
            <input name="token_revenda" type="password" autocomplete="new-password" class="mt-1 w-full border border-slate-300 rounded-lg px-3 py-2 font-mono">
            <span class="text-xs text-slate-500">No painel da Focus: Minha conta → Revenda → Token. Ao gravar, o Educa testa o acesso na hora.</span>
        </label>
        <button class="px-4 py-2 rounded-lg text-sm font-semibold bg-slate-900 text-white hover:bg-slate-800">Gravar e testar</button>
    </form>

    <div class="bg-slate-50 rounded-xl border border-slate-200 p-6 text-sm text-slate-600 space-y-1">
        <p class="font-semibold text-slate-800">Chave do cofre fiscal</p>
        <p>Não precisa configurar. A chave de cada escola é derivada da <span class="font-mono text-xs">MASTER_ENCRYPTION_KEY</span> que já está no servidor; uma escola não abre o segredo de outra.</p>
    </div>
    <?php endif; ?>
</div>
