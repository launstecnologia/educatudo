<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$brl = static fn($v) => number_format((float) $v, 2, ',', '.');
$candidatas = $candidatas ?? [];
$mes = $mes ?? date('Y-m');
$ambiente = $ambiente ?? null;
$lote = (int) ($lote ?? 20);
$ativo = 'emissao';
include __DIR__ . '/_topo.php';
?>
<div class="bg-white rounded-xl shadow-sm border border-gray-200 w-full mt-6 p-5 space-y-4">
    <form method="get" action="<?= URL ?>/admin/finance/bancario/emissao" class="flex flex-wrap items-end gap-3">
        <label class="text-sm text-gray-700">Vencimento no mês
            <input type="month" name="mes" value="<?= $esc($mes) ?>" class="mt-1 block rounded-lg border-gray-300 text-sm">
        </label>
        <button type="submit" class="px-3 py-2 rounded-lg text-sm border border-gray-300 bg-white">Ver parcelas</button>
    </form>

    <?php if (!empty($erro)): ?>
    <p class="text-sm text-red-700"><?= $esc($erro) ?></p>
    <?php endif; ?>

    <?php if ($ambiente === null): ?>
    <p class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
        Sem rota de mensalidade de banco por API (Banco do Brasil ou Itaú). Cadastre em Rotas antes de emitir.
    </p>
    <?php elseif ($ambiente !== 'producao'): ?>
    <p class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
        Ambiente de teste do banco: os boletos saem marcados como teste, não pagáveis, com o pagador de teste.
    </p>
    <?php endif; ?>

    <p class="text-sm text-gray-600">
        Parcelas em aberto com vencimento no mês, sem boleto ativo (nem pelo arquivo CNAB, nem pela API):
        <strong id="total-candidatas"><?= count($candidatas) ?></strong>.
        A emissão vai de <?= $lote ?> em <?= $lote ?>; pode fechar a tela no meio e continuar depois, quem já tem boleto sai da lista.
    </p>

    <?php if ($candidatas !== []): ?>
    <div class="flex items-center gap-3">
        <button type="button" id="emitir-lote" class="px-4 py-2 rounded-lg text-sm btn-primary-custom" <?= $ambiente === null ? 'disabled' : '' ?>>
            Emitir boletos selecionados
        </button>
        <span id="andamento" class="text-sm text-gray-600"></span>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-3 py-2 text-left"><input type="checkbox" id="marcar-todas" checked aria-label="Marcar todas"></th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Aluno</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Responsável</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Parcela</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Vencimento</th>
                    <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase">Valor</th>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Resultado</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 text-gray-700">
            <?php foreach ($candidatas as $p): ?>
                <tr data-parcela="<?= (int) $p['id'] ?>">
                    <td class="px-3 py-2"><input type="checkbox" class="marca-parcela" value="<?= (int) $p['id'] ?>" checked aria-label="Emitir parcela <?= (int) $p['id'] ?>"></td>
                    <td class="px-3 py-2"><a class="text-sky-700 hover:underline" href="<?= URL ?>/admin/finance/contracts/<?= (int) $p['contract_id'] ?>"><?= $esc($p['aluno_nome'] ?? '') ?></a></td>
                    <td class="px-3 py-2"><?= $esc($p['responsavel_nome'] ?? '') ?></td>
                    <td class="px-3 py-2"><?= (int) $p['num_parcela'] ?></td>
                    <td class="px-3 py-2 whitespace-nowrap"><?= $esc(date('d/m/Y', strtotime((string) $p['data_vencimento']))) ?></td>
                    <td class="px-3 py-2 text-right whitespace-nowrap">R$ <?= $esc($brl($p['valor_cobrado'])) ?></td>
                    <td class="px-3 py-2 resultado text-gray-500">—</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<script <?= \App\Core\CspPolitica::attrNonce() ?>>
(function () {
    var botao = document.getElementById('emitir-lote');
    if (!botao) return;
    var todas = document.getElementById('marcar-todas');
    var andamento = document.getElementById('andamento');
    var token = <?= json_encode((string) ($csrf_token ?? '')) ?>;
    var tamanho = <?= $lote ?>;
    todas.addEventListener('change', function () {
        document.querySelectorAll('.marca-parcela').forEach(function (c) { c.checked = todas.checked; });
    });
    botao.addEventListener('click', async function () {
        var ids = Array.from(document.querySelectorAll('.marca-parcela:checked')).map(function (c) { return c.value; });
        if (ids.length === 0) { andamento.textContent = 'Nenhuma parcela marcada.'; return; }
        if (!confirm('Emitir ' + ids.length + ' boleto(s) no banco?')) return;
        botao.disabled = true;
        var ok = 0, falhas = 0;
        for (var i = 0; i < ids.length; i += tamanho) {
            var bloco = ids.slice(i, i + tamanho);
            andamento.textContent = 'Emitindo ' + Math.min(i + tamanho, ids.length) + ' de ' + ids.length + '…';
            var dados = new FormData();
            dados.append('_token', token);
            bloco.forEach(function (id) { dados.append('parcelas[]', id); });
            var resposta;
            try {
                resposta = await fetch(<?= json_encode(URL . '/admin/finance/bancario/emissao/lote') ?>, { method: 'POST', body: dados, credentials: 'same-origin' });
                resposta = await resposta.json();
            } catch (e) {
                andamento.textContent = 'A conexão caiu no meio. Recarregue a tela: quem já tem boleto sai da lista.';
                botao.disabled = false;
                return;
            }
            if (resposta.erro) { andamento.textContent = resposta.erro; botao.disabled = false; return; }
            (resposta.resultados || []).forEach(function (r) {
                var linha = document.querySelector('tr[data-parcela="' + r.parcela_id + '"]');
                if (!linha) return;
                var cel = linha.querySelector('.resultado');
                cel.textContent = r.mensagem;
                var certo = r.situacao === 'emitido' || r.situacao === 'reutilizado';
                cel.className = 'px-3 py-2 resultado ' + (certo ? 'text-green-700' : 'text-red-700');
                linha.querySelector('.marca-parcela').checked = !certo;
                certo ? ok++ : falhas++;
            });
        }
        andamento.textContent = 'Pronto: ' + ok + ' emitido(s), ' + falhas + ' com problema (veja o motivo na linha).';
        botao.disabled = false;
    });
})();
</script>
