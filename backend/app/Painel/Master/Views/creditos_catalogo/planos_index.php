<?php
$lista = $lista ?? [];
$tabelas = $tabelas ?? [];
$erro_tabela = $erro_tabela ?? null;
$flash = $flash ?? [];
$csrf_token = $csrf_token ?? '';
$fmtCota = static fn ($v): string => \App\Core\CreditosDecimalHelper::formatDisplay(\App\Core\CreditosDecimalHelper::fromScalar($v ?? 0, 0.0));
$inputClass = 'w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500';
?>
<style>
.lx-flag { display: inline-flex; align-items: center; gap: 0.55rem; color: #4b5563; font-size: 0.8125rem; font-weight: 500; cursor: pointer; user-select: none; }
.lx-flag input { position: absolute; opacity: 0; pointer-events: none; width: 0; height: 0; }
.lx-flag .lx-switch { position: relative; width: 2.25rem; height: 1.25rem; border-radius: 9999px; background: #d1d5db; flex-shrink: 0; transition: background 0.15s ease; }
.lx-flag .lx-switch::after { content: ''; position: absolute; top: 0.125rem; left: 0.125rem; width: 1rem; height: 1rem; border-radius: 9999px; background: #fff; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.2); transition: transform 0.15s ease; }
.lx-flag.is-on { color: var(--primary-color, #2563eb); }
.lx-flag.is-on .lx-switch { background: var(--primary-color, #2563eb); }
.lx-flag.is-on .lx-switch::after { transform: translateX(1rem); }
</style>

<div class="mb-6 flex flex-wrap justify-between gap-4 items-start">
    <div>
        <h2 class="text-2xl font-bold text-slate-900 mb-2">Planos da escola</h2>
        <p class="text-slate-600 text-sm max-w-3xl">
            Um plano é um pacote pronto de <strong>cota mensal</strong> (aluno, professor, admin e escola), com a opção de quem paga o consumo e de uma tabela de preço.
            Em cada escola, na página TudiCoins, você aplica o plano de uma vez e o histórico fica registrado.
        </p>
    </div>
    <?php if (!$erro_tabela): ?>
    <button type="button" data-csp-click="openPlanoDrawer"
            class="inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold bg-blue-600 text-white hover:bg-blue-700 shadow-sm transition-colors">
        <i class="fa-solid fa-plus mr-2"></i> Novo plano
    </button>
    <?php endif; ?>
</div>

<?php $catalogo_tab = 'planos'; include __DIR__ . '/_nav_tabs.php'; ?>

<?php if (!empty($flash['message'])): ?>
<div class="mb-6 px-4 py-3 rounded-lg <?= ($flash['type'] ?? '') === 'error' ? 'bg-red-100 border border-red-200 text-red-800' : 'bg-green-100 border border-green-200 text-green-800' ?>">
    <?= htmlspecialchars((string) $flash['message']) ?>
</div>
<?php endif; ?>

<?php if ($erro_tabela): ?>
<div class="mb-6 px-4 py-3 rounded-lg bg-amber-100 border border-amber-200 text-amber-800"><?= htmlspecialchars($erro_tabela) ?></div>
<?php else: ?>

<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-slate-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">Plano</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">Aluno</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">Professor</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">Admin</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">Escola</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">Quem paga</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">Tabela de preço</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">Escolas</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">Status</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-slate-500 uppercase tracking-wider">Ações</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php foreach ($lista as $pl): ?>
                <?php $planoId = (int) ($pl['id'] ?? 0); ?>
                <tr class="hover:bg-slate-50">
                    <td class="px-6 py-4 text-sm">
                        <p class="font-medium text-slate-900"><?= htmlspecialchars((string) ($pl['nome'] ?? '')) ?></p>
                        <?php if (!empty($pl['descricao'])): ?>
                        <p class="text-xs text-slate-500 mt-0.5 max-w-xs"><?= htmlspecialchars((string) $pl['descricao']) ?></p>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-700 tabular-nums"><?= htmlspecialchars($fmtCota($pl['cota_aluno'] ?? 0)) ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-700 tabular-nums"><?= htmlspecialchars($fmtCota($pl['cota_professor'] ?? 0)) ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-700 tabular-nums"><?= htmlspecialchars($fmtCota($pl['cota_admin'] ?? 0)) ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-700 tabular-nums"><?= htmlspecialchars($fmtCota($pl['cota_escola'] ?? 0)) ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-700"><?= !empty($pl['modo_pool']) ? 'Escola' : 'Cada usuário' ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-700"><?= htmlspecialchars((string) ($pl['tabela_nome'] ?? '—')) ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-700"><?= (int) ($pl['escolas_usando'] ?? 0) ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm">
                        <?php if (!empty($pl['ativo'])): ?>
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">Ativo</span>
                        <?php else: ?>
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">Inativo</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm">
                        <?php ob_start(); ?>
                        <button type="button" data-csp-click="openPlanoDrawer" data-csp-arg="<?= $planoId ?>" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">
                            <i class="fa-solid fa-pen text-gray-400 w-4 text-center"></i> Editar
                        </button>
                        <button type="button" data-csp-click="togglePlano" data-csp-arg="<?= $planoId ?>" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">
                            <i class="fa-solid fa-power-off text-gray-400 w-4 text-center"></i> <?= !empty($pl['ativo']) ? 'Desativar' : 'Ativar' ?>
                        </button>
                        <?php $row_actions_dropdown_items = ob_get_clean(); ?>
                        <?php $row_actions_dropdown_id = 'row-actions-plano-' . $planoId; ?>
                        <?php include \App\Core\ViewPaths::adminPartial('row_actions_dropdown.php'); ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($lista)): ?>
                <tr>
                    <td colspan="10" class="px-6 py-12 text-center text-slate-500 text-sm">
                        Nenhum plano no catálogo.
                        <button type="button" data-csp-click="openPlanoDrawer" class="ml-1 text-blue-600 hover:underline font-medium">Criar o primeiro</button>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="planoDrawerBackdrop" class="fixed inset-0 bg-black/40 z-[60] hidden" data-csp-click="closePlanoDrawer"></div>
<aside id="planoDrawer"
       class="fixed top-0 right-0 h-full w-full max-w-xl bg-white shadow-2xl z-[70] transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col"
       aria-hidden="true">
    <div class="flex items-center justify-between px-6 sm:px-8 py-5 border-b border-gray-200">
        <h2 id="planoDrawerTitle" class="text-xl font-bold text-gray-900">Novo plano</h2>
        <button type="button" data-csp-click="closePlanoDrawer" class="text-gray-400 hover:text-gray-600 p-1" aria-label="Fechar">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>

    <form id="plano-form" class="flex flex-col flex-1 overflow-hidden" data-mode="create">
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
        <input type="hidden" name="ajax" value="1">
        <input type="hidden" name="id" id="plano_id" value="">

        <div class="flex-1 overflow-y-auto px-6 sm:px-8 py-6 space-y-8">
            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Dados do plano</h3>
                <div class="grid grid-cols-1 gap-y-5">
                    <div>
                        <label for="plano_nome" class="block text-sm font-medium text-gray-700 mb-1">Nome <span class="text-red-500">*</span></label>
                        <input type="text" id="plano_nome" name="nome" required maxlength="120" class="<?= $inputClass ?>" placeholder="Ex.: Plano Essencial">
                    </div>
                    <div>
                        <label for="plano_descricao" class="block text-sm font-medium text-gray-700 mb-1">Descrição</label>
                        <input type="text" id="plano_descricao" name="descricao" maxlength="255" class="<?= $inputClass ?>" placeholder="Para quem é este plano">
                    </div>
                </div>
            </section>

            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-1">Cota mensal</h3>
                <p class="text-xs text-slate-500 mb-4">TudiCoins creditados todo mês a cada pessoa ativa. 1 TudiCoin = R$ 0,20.</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                    <?php foreach (['cota_aluno' => 'Aluno', 'cota_professor' => 'Professor', 'cota_admin' => 'Usuário admin', 'cota_escola' => 'Escola (carteira institucional)'] as $campo => $rotulo): ?>
                    <div>
                        <label for="plano_<?= $campo ?>" class="block text-sm font-medium text-gray-700 mb-1"><?= htmlspecialchars($rotulo) ?></label>
                        <input type="text" id="plano_<?= $campo ?>" name="<?= $campo ?>" value="0" inputmode="decimal" autocomplete="off" class="<?= $inputClass ?> tabular-nums">
                    </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Regras</h3>
                <div class="space-y-5">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-sm font-medium text-gray-700">Escola paga o consumo</p>
                            <p class="text-xs text-slate-500 mt-0.5">Ligado: o uso de todos sai da carteira da escola, que recebe a soma das cotas. Desligado: cada um gasta o próprio saldo.</p>
                        </div>
                        <label class="lx-flag shrink-0" data-lx-flag>
                            <input type="checkbox" id="plano_modo_pool" name="modo_pool" value="1">
                            <span class="lx-switch" aria-hidden="true"></span>
                        </label>
                    </div>
                    <div>
                        <label for="plano_tabela_custo_id" class="block text-sm font-medium text-gray-700 mb-1">Tabela de preço aplicada junto</label>
                        <select id="plano_tabela_custo_id" name="tabela_custo_id" class="<?= $inputClass ?> bg-white appearance-none">
                            <option value="0">Não mexer na tabela de preço da escola</option>
                            <?php foreach ($tabelas as $t): ?>
                            <option value="<?= (int) $t['id'] ?>"><?= htmlspecialchars((string) $t['nome']) ?><?= empty($t['ativo']) ? ' (inativa)' : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="text-xs text-slate-500 mt-1">Na hora de aplicar, o Master escolhe se usa esta tabela.</p>
                    </div>
                    <div id="plano-ativo-wrap" class="hidden flex items-center justify-between gap-4">
                        <p class="text-sm font-medium text-gray-700">Plano ativo (aparece para aplicar nas escolas)</p>
                        <label class="lx-flag shrink-0" data-lx-flag>
                            <input type="checkbox" id="plano_ativo" name="ativo" value="1" checked>
                            <span class="lx-switch" aria-hidden="true"></span>
                        </label>
                    </div>
                </div>
            </section>
        </div>

        <div class="px-6 sm:px-8 py-5 border-t border-gray-200 flex flex-col-reverse sm:flex-row justify-end gap-3">
            <button type="button" data-csp-click="closePlanoDrawer"
                    class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                Cancelar
            </button>
            <button type="submit"
                    class="px-6 py-2.5 rounded-lg font-semibold bg-blue-600 text-white hover:bg-blue-700 transition-colors shadow-sm">
                <span id="plano-form-submit-label">Salvar</span>
            </button>
        </div>
    </form>
</aside>

<script>
const URL_BASE = <?= json_encode(URL) ?>;
const CSRF_TOKEN = <?= json_encode($csrf_token) ?>;
const CAMPOS_COTA = ['cota_aluno', 'cota_professor', 'cota_admin', 'cota_escola'];

function sincronizarFlags() {
    document.querySelectorAll('[data-lx-flag]').forEach(function (label) {
        var input = label.querySelector('input[type="checkbox"]');
        label.classList.toggle('is-on', !!(input && input.checked));
    });
}
document.querySelectorAll('[data-lx-flag] input').forEach(function (input) {
    input.addEventListener('change', sincronizarFlags);
});

function showPlanoDrawer() {
    document.getElementById('planoDrawerBackdrop').classList.remove('hidden');
    const drawer = document.getElementById('planoDrawer');
    drawer.classList.remove('translate-x-full');
    drawer.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
}
function closePlanoDrawer() {
    document.getElementById('planoDrawerBackdrop').classList.add('hidden');
    const drawer = document.getElementById('planoDrawer');
    drawer.classList.add('translate-x-full');
    drawer.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
}

function openPlanoDrawer(id) {
    const form = document.getElementById('plano-form');
    form.reset();
    document.getElementById('plano_id').value = '';
    CAMPOS_COTA.forEach(function (c) { document.getElementById('plano_' + c).value = '0'; });
    document.getElementById('plano_ativo').checked = true;
    document.getElementById('plano-ativo-wrap').classList.add('hidden');
    sincronizarFlags();

    if (!id) {
        form.dataset.mode = 'create';
        document.getElementById('planoDrawerTitle').textContent = 'Novo plano';
        document.getElementById('plano-form-submit-label').textContent = 'Salvar';
        showPlanoDrawer();
        return;
    }

    form.dataset.mode = 'edit';
    document.getElementById('planoDrawerTitle').textContent = 'Editar plano';
    document.getElementById('plano-form-submit-label').textContent = 'Salvar alterações';
    document.getElementById('plano-ativo-wrap').classList.remove('hidden');
    showPlanoDrawer();

    fetch(URL_BASE + '/master/creditos-catalogo/planos/' + id + '/dados', { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (!data.success) {
                alert('Erro: ' + (data.error || 'Não foi possível carregar.'));
                closePlanoDrawer();
                return;
            }
            var item = data.item;
            document.getElementById('plano_id').value = item.id;
            document.getElementById('plano_nome').value = item.nome || '';
            document.getElementById('plano_descricao').value = item.descricao || '';
            CAMPOS_COTA.forEach(function (c) { document.getElementById('plano_' + c).value = item[c]; });
            document.getElementById('plano_modo_pool').checked = !!item.modo_pool;
            document.getElementById('plano_tabela_custo_id').value = String(item.tabela_custo_id || 0);
            document.getElementById('plano_ativo').checked = !!item.ativo;
            sincronizarFlags();
        })
        .catch(function () {
            alert('Erro de conexão ao carregar o plano.');
            closePlanoDrawer();
        });
}

document.getElementById('plano-form').addEventListener('submit', function (e) {
    e.preventDefault();
    var submitBtn = this.querySelector('button[type="submit"]');
    var submitLabel = document.getElementById('plano-form-submit-label');
    var originalText = submitLabel.textContent;
    submitBtn.disabled = true;
    submitLabel.textContent = 'Salvando...';

    fetch(URL_BASE + '/master/creditos-catalogo/planos/salvar', {
        method: 'POST',
        body: new FormData(this),
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json' }
    })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (data.success) {
                window.location.reload();
            } else {
                alert('Erro: ' + (data.error || 'Erro ao salvar'));
            }
        })
        .catch(function () { alert('Erro de conexão. Tente novamente.'); })
        .finally(function () {
            submitBtn.disabled = false;
            submitLabel.textContent = originalText;
        });
});

function togglePlano(id) {
    if (!confirm('Alternar status ativo deste plano?')) return;
    var fd = new FormData();
    fd.append('_token', CSRF_TOKEN);
    fd.append('id', id);
    fd.append('ajax', '1');
    fetch(URL_BASE + '/master/creditos-catalogo/planos/toggle', {
        method: 'POST',
        body: fd,
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json' }
    })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            if (d.success) { window.location.reload(); }
            else { alert(d.error || 'Erro'); }
        })
        .catch(function () { alert('Erro de conexão.'); });
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closePlanoDrawer();
});
</script>
<?php endif; ?>
