<?php
$produtos = $produtos ?? [];
$config = $config ?? [];
$lojaAtiva = !empty($config['ativa']);
require __DIR__ . '/_nav.php';

$catalogo = [];
foreach ($produtos as $p) {
    if (!empty($p['esgotado'])) {
        continue;
    }
    $catalogo[] = [
        'id' => (int) $p['id'],
        'nome' => (string) $p['nome'],
        'preco_centavos' => (int) ($p['preco_centavos'] ?? 0),
        'preco_display' => (string) ($p['preco_display'] ?? ''),
        'disponivel' => !empty($p['controla_estoque']) ? (int) ($p['disponivel'] ?? 0) : null,
        'imagem' => (string) ($p['imagem_src'] ?? $p['imagem_url'] ?? ''),
    ];
}
?>
<div class="w-full space-y-6" data-educashop-pdv>
    <?php if (!$lojaAtiva): ?>
    <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        A loja está inativa. Ative em <a href="<?= URL ?>/admin/educashop/config" class="font-semibold underline">Configurações</a> para vender no PDV.
    </div>
    <?php endif; ?>

    <form method="POST" action="<?= URL ?>/admin/educashop/pdv/vender" id="pdv-form" class="grid grid-cols-1 gap-6 xl:grid-cols-5">
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
        <input type="hidden" name="comprador_tipo" id="pdv-comprador-tipo" value="">
        <input type="hidden" name="comprador_id" id="pdv-comprador-id" value="">
        <input type="hidden" name="aluno_vinculo_id" id="pdv-aluno-vinculo" value="">
        <input type="hidden" name="itens" id="pdv-itens-json" value="[]">

        <div class="xl:col-span-3 space-y-4">
            <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-5">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <div>
                        <h3 class="text-base font-semibold text-gray-900">1. Comprador</h3>
                        <p class="text-sm text-gray-500">Aluno ou responsável. Se for responsável, escolha o filho da venda.</p>
                    </div>
                    <div class="flex gap-2 text-sm">
                        <button type="button" data-pdv-tipo="aluno" class="pdv-tipo-btn inline-flex items-center rounded-full px-3.5 py-1.5 font-medium bg-primary text-white">Aluno</button>
                        <button type="button" data-pdv-tipo="pai" class="pdv-tipo-btn inline-flex items-center rounded-full px-3.5 py-1.5 font-medium bg-gray-100 text-gray-700">Responsável</button>
                    </div>
                </div>
                <div class="relative">
                    <input type="search" id="pdv-busca" autocomplete="off" placeholder="Buscar por nome…"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary/30 focus:border-primary">
                    <div id="pdv-busca-lista" class="hidden absolute z-20 mt-1 w-full max-h-64 overflow-y-auto rounded-xl border border-gray-200 bg-white shadow-lg"></div>
                </div>
                <div id="pdv-comprador-card" class="hidden mt-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-sm font-semibold text-emerald-950" id="pdv-comprador-nome"></p>
                            <p class="text-xs text-emerald-800" id="pdv-comprador-extra"></p>
                        </div>
                        <button type="button" id="pdv-comprador-limpar" class="text-xs font-semibold text-emerald-800 hover:underline">Trocar</button>
                    </div>
                    <div id="pdv-filhos-wrap" class="hidden mt-3">
                        <label class="block text-xs font-medium text-emerald-900 mb-1" for="pdv-filho">Aluno da venda</label>
                        <select id="pdv-filho" class="w-full px-3 py-2 border border-emerald-200 rounded-lg bg-white text-sm"></select>
                    </div>
                </div>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-5">
                <h3 class="text-base font-semibold text-gray-900 mb-1">2. Produtos</h3>
                <p class="text-sm text-gray-500 mb-4">Toque para adicionar ao carrinho do PDV.</p>
                <?php if ($catalogo === []): ?>
                <p class="text-sm text-gray-500">Nenhum produto ativo na vitrine.</p>
                <?php else: ?>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <?php foreach ($catalogo as $p): ?>
                    <button type="button"
                            class="text-left rounded-xl border border-gray-200 hover:border-primary/40 hover:bg-slate-50 p-3 transition-colors"
                            data-pdv-add
                            data-id="<?= (int) $p['id'] ?>"
                            data-nome="<?= htmlspecialchars($p['nome'], ENT_QUOTES, 'UTF-8') ?>"
                            data-preco="<?= (int) $p['preco_centavos'] ?>"
                            data-disp="<?= $p['disponivel'] === null ? '' : (int) $p['disponivel'] ?>">
                        <div class="flex gap-3">
                            <div class="h-14 w-14 shrink-0 rounded-lg bg-gray-100 overflow-hidden">
                                <?php if ($p['imagem'] !== ''): ?>
                                <img src="<?= htmlspecialchars($p['imagem']) ?>" alt="" class="h-full w-full object-cover">
                                <?php else: ?>
                                <div class="h-full w-full flex items-center justify-center text-gray-400"><i class="fa-solid fa-box"></i></div>
                                <?php endif; ?>
                            </div>
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-gray-900 truncate"><?= htmlspecialchars($p['nome']) ?></p>
                                <p class="text-sm font-bold text-accent mt-0.5"><?= htmlspecialchars($p['preco_display']) ?></p>
                                <?php if ($p['disponivel'] !== null): ?>
                                <p class="text-xs text-gray-500 mt-0.5"><?= (int) $p['disponivel'] ?> em estoque</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </button>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="xl:col-span-2">
            <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-5 sticky top-4 space-y-4">
                <div>
                    <h3 class="text-base font-semibold text-gray-900">3. Carrinho e pagamento</h3>
                    <p class="text-sm text-gray-500">Baixa na hora: dinheiro ou cartão na maquininha.</p>
                </div>

                <div id="pdv-carrinho" class="space-y-2 min-h-[6rem]">
                    <p class="text-sm text-gray-400" data-pdv-vazio>Nenhum item ainda.</p>
                </div>

                <div class="border-t border-gray-100 pt-3 flex items-center justify-between">
                    <span class="text-sm font-medium text-gray-600">Total</span>
                    <span class="text-xl font-bold text-gray-900" id="pdv-total">R$ 0,00</span>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="forma_recebimento">Forma de recebimento</label>
                    <select id="forma_recebimento" name="forma_recebimento" required class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white">
                        <option value="">Selecione…</option>
                        <option value="dinheiro">Dinheiro</option>
                        <option value="cartao">Cartão de crédito na maquininha</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="observacoes">Observação (opcional)</label>
                    <textarea id="observacoes" name="observacoes" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-lg" placeholder="Ex.: troco, cupom…"></textarea>
                </div>

                <button type="submit" id="pdv-submit" <?= $lojaAtiva ? '' : 'disabled' ?>
                        class="w-full btn-primary-custom inline-flex items-center justify-center rounded-xl px-4 py-3 text-sm font-semibold disabled:opacity-50 disabled:cursor-not-allowed">
                    <i class="fa-solid fa-check mr-2" aria-hidden="true"></i>
                    Finalizar venda
                </button>
            </div>
        </div>
    </form>
</div>

<script>
(function () {
    var root = document.querySelector('[data-educashop-pdv]');
    if (!root) return;

    var tipoAtual = 'aluno';
    var carrinho = {};
    var buscaTimer = null;
    var filhosCache = [];

    var elTipo = document.getElementById('pdv-comprador-tipo');
    var elId = document.getElementById('pdv-comprador-id');
    var elVinculo = document.getElementById('pdv-aluno-vinculo');
    var elItens = document.getElementById('pdv-itens-json');
    var elBusca = document.getElementById('pdv-busca');
    var elLista = document.getElementById('pdv-busca-lista');
    var elCard = document.getElementById('pdv-comprador-card');
    var elNome = document.getElementById('pdv-comprador-nome');
    var elExtra = document.getElementById('pdv-comprador-extra');
    var elFilhosWrap = document.getElementById('pdv-filhos-wrap');
    var elFilho = document.getElementById('pdv-filho');
    var elCarrinho = document.getElementById('pdv-carrinho');
    var elTotal = document.getElementById('pdv-total');
    var form = document.getElementById('pdv-form');

    function money(cents) {
        return 'R$ ' + (cents / 100).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function setTipo(tipo) {
        tipoAtual = tipo === 'pai' ? 'pai' : 'aluno';
        root.querySelectorAll('.pdv-tipo-btn').forEach(function (btn) {
            var ativo = btn.getAttribute('data-pdv-tipo') === tipoAtual;
            btn.className = 'pdv-tipo-btn inline-flex items-center rounded-full px-3.5 py-1.5 font-medium ' +
                (ativo ? 'bg-primary text-white' : 'bg-gray-100 text-gray-700');
        });
        limparComprador();
        elBusca.placeholder = tipoAtual === 'pai' ? 'Buscar responsável…' : 'Buscar aluno…';
    }

    function limparComprador() {
        elTipo.value = '';
        elId.value = '';
        elVinculo.value = '';
        elCard.classList.add('hidden');
        elFilhosWrap.classList.add('hidden');
        elFilho.innerHTML = '';
        filhosCache = [];
        elBusca.value = '';
        elLista.classList.add('hidden');
        elLista.innerHTML = '';
    }

    function escolherComprador(item) {
        elTipo.value = item.tipo;
        elId.value = String(item.id);
        elNome.textContent = item.nome;
        elExtra.textContent = item.extra || '';
        elCard.classList.remove('hidden');
        elLista.classList.add('hidden');
        elBusca.value = item.nome;

        if (item.tipo === 'pai') {
            filhosCache = item.filhos || [];
            elFilho.innerHTML = '<option value="">Selecione o aluno…</option>';
            filhosCache.forEach(function (f) {
                var opt = document.createElement('option');
                opt.value = String(f.id);
                opt.textContent = f.nome;
                elFilho.appendChild(opt);
            });
            elFilhosWrap.classList.toggle('hidden', filhosCache.length === 0);
            elVinculo.value = '';
            if (filhosCache.length === 1) {
                elFilho.value = String(filhosCache[0].id);
                elVinculo.value = String(filhosCache[0].id);
            }
        } else {
            elFilhosWrap.classList.add('hidden');
            elVinculo.value = String(item.id);
        }
    }

    function syncItens() {
        var lista = Object.keys(carrinho).map(function (id) {
            return { produto_id: Number(id), quantidade: carrinho[id].qtd };
        });
        elItens.value = JSON.stringify(lista);
        var total = 0;
        Object.keys(carrinho).forEach(function (id) {
            total += carrinho[id].preco * carrinho[id].qtd;
        });
        elTotal.textContent = money(total);

        elCarrinho.innerHTML = '';
        var ids = Object.keys(carrinho);
        if (ids.length === 0) {
            elCarrinho.innerHTML = '<p class="text-sm text-gray-400" data-pdv-vazio>Nenhum item ainda.</p>';
            return;
        }
        ids.forEach(function (id) {
            var item = carrinho[id];
            var row = document.createElement('div');
            row.className = 'flex items-center gap-2 rounded-lg border border-gray-100 px-3 py-2';
            row.innerHTML =
                '<div class="min-w-0 flex-1">' +
                    '<p class="text-sm font-medium text-gray-900 truncate"></p>' +
                    '<p class="text-xs text-gray-500"></p>' +
                '</div>' +
                '<div class="flex items-center gap-1">' +
                    '<button type="button" data-menos class="h-7 w-7 rounded-md border border-gray-200 text-gray-700">−</button>' +
                    '<span class="w-6 text-center text-sm font-semibold"></span>' +
                    '<button type="button" data-mais class="h-7 w-7 rounded-md border border-gray-200 text-gray-700">+</button>' +
                    '<button type="button" data-remover class="ml-1 text-red-500 text-xs font-semibold">✕</button>' +
                '</div>';
            row.querySelector('p.text-sm').textContent = item.nome;
            row.querySelector('p.text-xs').textContent = money(item.preco) + ' / un.';
            row.querySelector('span.w-6').textContent = String(item.qtd);
            row.querySelector('[data-menos]').addEventListener('click', function () {
                item.qtd -= 1;
                if (item.qtd <= 0) delete carrinho[id];
                syncItens();
            });
            row.querySelector('[data-mais]').addEventListener('click', function () {
                if (item.disp !== null && item.qtd >= item.disp) return;
                item.qtd += 1;
                syncItens();
            });
            row.querySelector('[data-remover]').addEventListener('click', function () {
                delete carrinho[id];
                syncItens();
            });
            elCarrinho.appendChild(row);
        });
    }

    root.querySelectorAll('.pdv-tipo-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            setTipo(btn.getAttribute('data-pdv-tipo'));
        });
    });

    document.getElementById('pdv-comprador-limpar').addEventListener('click', limparComprador);
    elFilho.addEventListener('change', function () {
        elVinculo.value = elFilho.value || '';
    });

    elBusca.addEventListener('input', function () {
        clearTimeout(buscaTimer);
        var q = elBusca.value.trim();
        if (q.length < 2) {
            elLista.classList.add('hidden');
            elLista.innerHTML = '';
            return;
        }
        buscaTimer = setTimeout(function () {
            fetch('<?= URL ?>/admin/educashop/pdv/buscar?q=' + encodeURIComponent(q), {
                headers: { 'Accept': 'application/json' }
            })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    var itens = (data && data.itens) ? data.itens.filter(function (i) {
                        return i.tipo === tipoAtual;
                    }) : [];
                    elLista.innerHTML = '';
                    if (itens.length === 0) {
                        elLista.innerHTML = '<p class="px-4 py-3 text-sm text-gray-500">Nenhum resultado.</p>';
                        elLista.classList.remove('hidden');
                        return;
                    }
                    itens.forEach(function (item) {
                        var btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'w-full text-left px-4 py-2.5 hover:bg-gray-50 border-b border-gray-50';
                        btn.innerHTML = '<p class="text-sm font-medium text-gray-900"></p><p class="text-xs text-gray-500"></p>';
                        btn.querySelector('p.text-sm').textContent = item.nome;
                        btn.querySelector('p.text-xs').textContent = item.extra || '';
                        btn.addEventListener('click', function () { escolherComprador(item); });
                        elLista.appendChild(btn);
                    });
                    elLista.classList.remove('hidden');
                })
                .catch(function () {
                    elLista.classList.add('hidden');
                });
        }, 250);
    });

    document.addEventListener('click', function (e) {
        if (!elLista.contains(e.target) && e.target !== elBusca) {
            elLista.classList.add('hidden');
        }
    });

    root.querySelectorAll('[data-pdv-add]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var id = btn.getAttribute('data-id');
            var nome = btn.getAttribute('data-nome');
            var preco = Number(btn.getAttribute('data-preco') || 0);
            var dispRaw = btn.getAttribute('data-disp');
            var disp = dispRaw === '' || dispRaw === null ? null : Number(dispRaw);
            if (!carrinho[id]) {
                carrinho[id] = { nome: nome, preco: preco, qtd: 0, disp: disp };
            }
            if (disp !== null && carrinho[id].qtd >= disp) {
                return;
            }
            carrinho[id].qtd += 1;
            syncItens();
        });
    });

    form.addEventListener('submit', function (e) {
        if (!elId.value) {
            e.preventDefault();
            alert('Selecione o aluno ou o responsável.');
            return;
        }
        if (elTipo.value === 'pai' && !elVinculo.value) {
            e.preventDefault();
            alert('Selecione o aluno vinculado à venda.');
            return;
        }
        if (Object.keys(carrinho).length === 0) {
            e.preventDefault();
            alert('Adicione pelo menos um produto.');
            return;
        }
        if (!confirm('Confirmar a venda e baixar o pagamento agora?')) {
            e.preventDefault();
        }
    });

    setTipo('aluno');
    syncItens();
})();
</script>
