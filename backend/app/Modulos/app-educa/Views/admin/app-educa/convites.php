<?php
$aba = 'convites';
$titulo_pagina = 'Convites';
$subtitulo_pagina = 'Convite individual por link ou QR: o responsável vincula sem digitar CPF e senha.';
include __DIR__ . '/_menu.php';
$e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$disponivel = !empty($status['disponivel']);
$convites = $convites ?? [];
$novo = $convite_novo ?? null;
$input = 'w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent';
$rotulosStatus = ['ativo' => 'Ativo', 'usado' => 'Usado', 'expirado' => 'Expirado', 'revogado' => 'Revogado'];
$coresStatus = ['ativo' => 'bg-green-100 text-green-800', 'usado' => 'bg-blue-100 text-blue-800', 'expirado' => 'bg-gray-100 text-gray-700', 'revogado' => 'bg-red-100 text-red-800'];
?>
<?php if (!empty($tabelas_prontas)): ?>

<?php if ($novo !== null): ?>
<div class="bg-white rounded-xl shadow-lg p-6 w-full mb-6 border-l-4 border-green-500">
    <h3 class="text-lg font-semibold text-gray-900 mb-1">Convite criado para <?= $e($novo['responsavel_nome']) ?></h3>
    <p class="text-sm text-gray-600 mb-4">Copie agora: por segurança, o link e o QR não aparecem de novo. Válido até <?= $e(date('d/m/Y H:i', strtotime((string) $novo['expira_em']))) ?>.</p>
    <div class="flex flex-col md:flex-row gap-6 items-start">
        <?php if (!empty($novo['qr'])): ?>
            <img src="<?= $e($novo['qr']) ?>" alt="QR Code do convite" class="w-44 h-44 border border-gray-200 rounded-lg p-2 bg-white">
        <?php endif; ?>
        <div class="flex-1 w-full space-y-3 text-sm">
            <?php if (!empty($novo['link'])): ?>
                <div><div class="text-xs uppercase text-gray-500 mb-1">Link web</div>
                    <input readonly value="<?= $e($novo['link']) ?>" class="<?= $input ?> font-mono text-xs" onclick="this.select()"></div>
            <?php endif; ?>
            <div><div class="text-xs uppercase text-gray-500 mb-1">Link do aplicativo</div>
                <input readonly value="<?= $e($novo['deep_link'] ?? '') ?>" class="<?= $input ?> font-mono text-xs" onclick="this.select()"></div>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="bg-white rounded-xl shadow-lg p-6 w-full mb-6">
    <h3 class="text-lg font-semibold text-gray-900 mb-4">Novo convite</h3>
    <?php if (!$disponivel): ?>
        <p class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3">Habilite o App Educa na visão geral para criar convites.</p>
    <?php else: ?>
    <form method="POST" action="<?= $e($base_url) ?>/convites" autocomplete="off">
        <input type="hidden" name="_token" value="<?= $e($csrf_token ?? '') ?>">
        <input type="hidden" name="responsavel_id" id="responsavel_id" value="">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <div class="relative">
                <label class="block text-sm font-medium text-gray-700 mb-2" for="busca_responsavel">Responsável</label>
                <input id="busca_responsavel" type="search" placeholder="Digite nome, e-mail ou CPF (mín. 2 caracteres)" class="<?= $input ?>">
                <div id="resultado_responsavel" class="hidden absolute z-10 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-64 overflow-y-auto"></div>
                <p id="responsavel_escolhido" class="mt-2 text-sm text-gray-700 hidden"></p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2" for="dias_validade">Validade (dias)</label>
                <input id="dias_validade" name="dias_validade" type="number" min="1" max="30" value="7" class="<?= $input ?>">
            </div>
        </div>
        <div class="mb-6">
            <label class="block text-sm font-medium text-gray-700 mb-2" for="descricao">Observação (opcional)</label>
            <input id="descricao" name="descricao" maxlength="160" class="<?= $input ?>">
        </div>
        <div class="flex justify-end space-x-4">
            <button type="submit" id="criar_convite" class="btn-primary-custom px-6 py-2.5 rounded-lg font-semibold hover:opacity-90 opacity-50 cursor-not-allowed" disabled>Criar convite</button>
        </div>
    </form>
    <?php endif; ?>
</div>

<div class="bg-white rounded-xl shadow-lg p-6 w-full">
    <h3 class="text-lg font-semibold text-gray-900 mb-4">Convites emitidos</h3>
    <?php if ($convites === []): ?>
        <p class="text-sm text-gray-500">Nenhum convite criado ainda.</p>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead><tr class="text-left text-gray-500 border-b">
                <th class="py-2 pr-4">Responsável</th><th class="py-2 pr-4">Observação</th><th class="py-2 pr-4">Status</th>
                <th class="py-2 pr-4">Usos</th><th class="py-2 pr-4">Expira em</th><th class="py-2 text-right">Ações</th>
            </tr></thead>
            <tbody>
            <?php foreach ($convites as $c): $st = (string) $c['status']; ?>
                <tr class="border-b last:border-0">
                    <td class="py-2 pr-4 text-gray-900"><?= $e($c['responsavel_nome'] ?? '—') ?></td>
                    <td class="py-2 pr-4 text-gray-600"><?= $e($c['descricao'] ?? '') ?></td>
                    <td class="py-2 pr-4"><span class="px-2 py-1 rounded-full text-xs font-semibold <?= $e($coresStatus[$st] ?? 'bg-gray-100 text-gray-700') ?>"><?= $e($rotulosStatus[$st] ?? $st) ?></span></td>
                    <td class="py-2 pr-4 text-gray-600"><?= (int) $c['usos'] ?>/<?= (int) $c['max_usos'] ?></td>
                    <td class="py-2 pr-4 text-gray-600"><?= $e(date('d/m/Y H:i', strtotime((string) $c['expira_em']))) ?></td>
                    <td class="py-2 text-right">
                        <?php if ($st === 'ativo'): ?>
                            <form method="POST" action="<?= $e($base_url) ?>/convites/<?= (int) $c['id'] ?>/revogar" class="inline">
                                <input type="hidden" name="_token" value="<?= $e($csrf_token ?? '') ?>">
                                <button type="submit" class="text-red-700 hover:underline" onclick="return confirm('Revogar este convite?');">Revogar</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php if ($disponivel): ?>
<script <?= $csp_nonce_attr ?? \App\Core\CspPolitica::attrNonce() ?>>
(function () {
    var busca = document.getElementById('busca_responsavel');
    var lista = document.getElementById('resultado_responsavel');
    var campoId = document.getElementById('responsavel_id');
    var escolhido = document.getElementById('responsavel_escolhido');
    var botao = document.getElementById('criar_convite');
    var urlBusca = <?= json_encode($base_url . '/convites/responsaveis', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>;
    var timer = null;
    if (!busca) { return; }

    function limparEscolha() {
        campoId.value = '';
        escolhido.classList.add('hidden');
        botao.disabled = true;
        botao.classList.add('opacity-50', 'cursor-not-allowed');
    }
    function escolher(r) {
        campoId.value = String(r.id);
        escolhido.textContent = 'Selecionado: ' + r.nome + (r.cpf_mascarado ? ' — ' + r.cpf_mascarado : '');
        escolhido.classList.remove('hidden');
        lista.classList.add('hidden');
        busca.value = r.nome;
        botao.disabled = false;
        botao.classList.remove('opacity-50', 'cursor-not-allowed');
    }
    busca.addEventListener('input', function () {
        limparEscolha();
        clearTimeout(timer);
        var termo = busca.value.trim();
        if (termo.length < 2) { lista.classList.add('hidden'); return; }
        timer = setTimeout(function () {
            fetch(urlBusca + '?q=' + encodeURIComponent(termo), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    lista.textContent = '';
                    var itens = (j && j.data) || [];
                    if (!itens.length) {
                        var vazio = document.createElement('div');
                        vazio.className = 'px-4 py-3 text-sm text-gray-500';
                        vazio.textContent = 'Nenhum responsável encontrado.';
                        lista.appendChild(vazio);
                    }
                    itens.forEach(function (r) {
                        var b = document.createElement('button');
                        b.type = 'button';
                        b.className = 'block w-full text-left px-4 py-2 text-sm hover:bg-gray-50';
                        b.textContent = r.nome + (r.cpf_mascarado ? ' — ' + r.cpf_mascarado : '') + (r.email ? ' (' + r.email + ')' : '');
                        b.addEventListener('click', function () { escolher(r); });
                        lista.appendChild(b);
                    });
                    lista.classList.remove('hidden');
                })
                .catch(function () { lista.classList.add('hidden'); });
        }, 300);
    });
})();
</script>
<?php endif; ?>
<?php endif; ?>
