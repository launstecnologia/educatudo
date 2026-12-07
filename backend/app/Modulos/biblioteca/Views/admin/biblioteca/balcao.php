<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$page_header_title = 'Balcão';
$page_header_subtitle = 'Leia a carteirinha (matrícula ou apelido) e depois os exemplares. Enter vazio confirma as saídas.';
$page_header_icon = 'fa-solid fa-cash-register';
include __DIR__ . '/_cabecalho.php';
$cor = ($som ?? '') === 'ok' ? 'bg-green-50 text-green-800' : 'bg-red-50 text-red-800';
?>
<?php if (!empty($aviso)): ?>
    <div class="mb-4 rounded-lg px-4 py-3 text-sm <?= $cor ?>"><?= biblioteca_h($aviso) ?></div>
    <script>
        try {
            const ctx = new AudioContext();
            const osc = ctx.createOscillator();
            osc.frequency.value = <?= ($som ?? '') === 'ok' ? 880 : 220 ?>;
            osc.connect(ctx.destination);
            osc.start();
            osc.stop(ctx.currentTime + 0.12);
        } catch (e) {}
    </script>
<?php endif; ?>
<form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/balcao/ler') ?>" class="bg-white rounded-xl shadow-lg p-6 w-full mb-4">
    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
    <label class="block text-sm font-medium mb-1" for="balcao-codigo">Leitura</label>
    <input id="balcao-codigo" data-leitura name="codigo" autofocus autocomplete="off" class="w-full px-4 py-3 border border-gray-300 rounded-lg text-lg">
    <div class="mt-3 flex flex-wrap gap-2 items-center">
        <label class="text-sm">Devolução danificada
            <input type="checkbox" name="condicao" value="danificado">
        </label>
        <button class="btn-primary-custom rounded-lg px-4 py-2" type="submit">Ler</button>
        <button form="balcao-confirmar" data-confirmar class="rounded-lg border px-4 py-2" type="submit">Confirmar saídas</button>
    </div>
</form>
<form id="balcao-confirmar" method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/balcao/confirmar') ?>">
    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
</form>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <div class="bg-white rounded-xl shadow-lg p-5 text-sm">
        <h3 class="font-semibold mb-2">Leitor</h3>
        <?php if (empty($leitor)): ?>
            <p class="text-gray-500">Nenhum leitor carregado.</p>
        <?php else: ?>
            <p class="font-medium"><?= biblioteca_h($leitor['nome'] ?? '') ?></p>
            <p>Limite: <?= (int) ($limite ?? 0) ?> · Pendências: <?= (int) ($pendencias ?? 0) ?></p>
            <?php if (!empty($bloqueio)): ?><p class="text-red-700"><?= biblioteca_h($bloqueio) ?></p><?php endif; ?>
            <ul class="mt-2 space-y-1">
                <?php foreach ($emprestimos as $linha): ?>
                    <li><?= biblioteca_h($linha['titulo']) ?> · <?= biblioteca_h($linha['tombo']) ?> · <?= biblioteca_data($linha['previsto_para']) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
    <div class="bg-white rounded-xl shadow-lg p-5 text-sm">
        <h3 class="font-semibold mb-2">Lista de saída</h3>
        <?php if (empty($saidas)): ?>
            <p class="text-gray-500">Nenhum exemplar aguardando confirmação.</p>
        <?php else: foreach ($saidas as $exemplar): ?>
            <p>EX:<?= (int) ($exemplar['numero_exemplar'] ?? 1) ?> · <?= biblioteca_h($exemplar['tombo']) ?> · <?= biblioteca_h($exemplar['obra_titulo'] ?? '') ?></p>
        <?php endforeach; endif; ?>
    </div>
</div>
<?php $modoCaptura = 'balcao'; require __DIR__ . '/_conexao.php'; ?>
