<?php
/**
 * @var array  $prefill
 * @var array  $irmaos
 * @var array  $anos_letivos
 * @var array  $turmas
 * @var array  $discount_rules
 * @var array  $plans
 * @var array  $config
 * @var int    $aluno_id
 * @var int    $enrollment_id
 * @var int    $ano_letivo_id
 * @var string $csrf_token
 */
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$aluno   = $prefill['aluno']       ?? [];
$resp    = $prefill['responsavel'] ?? [];
$matric  = $prefill['matricula']   ?? [];
$anoAtual= $prefill['ano_letivo']  ?? [];
$diaVencPadrao = (int) ($config['dia_vencimento_padrao'] ?? 10);

$posicaoIrmaos = count($irmaos) + 1;
$pctIrmaos = $posicaoIrmaos >= 3 ? 15 : ($posicaoIrmaos === 2 ? 10 : 0);

$regrasJs = [];
foreach ($discount_rules as $rule) {
    if (($rule['tipo'] ?? '') === 'irmaos') {
        continue;
    }
    $regrasJs[] = [
        'id' => (int) $rule['id'],
        'nome' => (string) $rule['nome'],
        'calculo' => (string) $rule['calculo'],
        'valor' => (float) $rule['valor'],
        'requer_aprovacao' => !empty($rule['requer_aprovacao']),
    ];
}

$page_header_back_url = URL . '/admin/finance/contracts';
$page_header_title = 'Novo Contrato Financeiro';
$page_header_subtitle = 'Defina o plano, responsável e condições de pagamento.';
$page_header_icon = 'fa-solid fa-file-contract';
$page_header_actions = '';
include \App\Core\ViewPaths::adminPartial('page_header_form.php');
include \App\Core\ViewPaths::adminPartial('flash_message.php');
?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
    <div class="xl:col-span-2 min-w-0">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden w-full">
            <form method="POST" action="<?= URL ?>/admin/finance/contracts" id="contract-form" class="divide-y divide-gray-200">
                <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
                <input type="hidden" name="enrollment_id" value="<?= (int) $enrollment_id ?>">
                <input type="hidden" name="responsavel_id" id="responsavel-id" value="<?= (int) ($resp['id'] ?? 0) ?>">
                <input type="hidden" name="responsavel_nome" id="responsavel-nome" value="<?= $esc($resp['nome'] ?? '') ?>" required>
                <input type="hidden" name="responsavel_cpf" id="responsavel-cpf" value="<?= $esc($resp['cpf'] ?? '') ?>">
                <input type="hidden" name="responsavel_email" id="responsavel-email" value="<?= $esc($resp['email'] ?? '') ?>">
                <input type="hidden" name="responsavel_telefone" id="responsavel-telefone" value="<?= $esc($resp['telefone'] ?? '') ?>">

                <div id="irmaos-alert" class="px-6 py-4 bg-amber-50 text-sm <?= empty($irmaos) ? 'hidden' : '' ?>">
                    <p class="font-semibold text-amber-800 mb-1"><i class="fa-solid fa-people-arrows mr-1"></i> Irmãos identificados</p>
                    <p class="text-amber-700" id="irmaos-alert-text">
                        <?php if (!empty($irmaos)): ?>
                        <?= count($irmaos) ?> irmão(s) identificado(s): <?= $esc(implode(', ', array_column($irmaos, 'nome'))) ?>.
                        Desconto de irmãos será sugerido automaticamente abaixo.
                        <?php endif; ?>
                    </p>
                </div>

                <section class="p-6 space-y-6">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">Aluno</h3>
                        <p class="mt-1 text-sm text-gray-500">Busque por nome, RA, CPF do aluno ou do responsável.</p>
                    </div>

                    <input type="hidden" name="ano_letivo_id" id="ano-letivo-id"
                           value="<?= (int) ($ano_letivo_id ?: ($anoAtual['id'] ?? 0)) ?>">

                    <?php if (!$aluno_id): ?>
                    <input type="hidden" name="aluno_id" id="aluno-id-hidden">
                    <div class="relative">
                        <label for="aluno-search" class="block text-sm font-medium text-gray-700 mb-2">
                            Buscar <span class="text-red-500">*</span>
                        </label>
                        <div class="relative">
                            <input type="text" id="aluno-search" placeholder="Nome, RA, CPF do aluno ou do responsável..." autocomplete="off"
                                   class="w-full px-3 py-2 pr-10 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <i class="fa-solid fa-search absolute right-3 top-2.5 text-gray-400"></i>
                        </div>
                        <div id="aluno-results" class="absolute z-20 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg hidden max-h-56 overflow-y-auto"></div>
                    </div>
                    <?php else: ?>
                    <input type="hidden" name="aluno_id" id="aluno-id-hidden" value="<?= (int) $aluno_id ?>">
                    <?php endif; ?>

                    <div id="aluno-resumo" class="<?= ($aluno_id || !empty($resp['nome'])) ? '' : 'hidden' ?> rounded-xl border border-gray-200 bg-gray-50 p-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <p class="text-xs font-medium text-gray-500 uppercase">Aluno</p>
                                <p class="text-sm font-semibold text-gray-900 mt-0.5" id="resumo-aluno-nome"><?= $esc($aluno['nome'] ?? '') ?></p>
                                <p class="text-xs text-gray-500 mt-0.5" id="resumo-aluno-meta">
                                    <?php if ($aluno_id): ?>
                                    RA: <?= $esc($aluno['ra'] ?? '—') ?><?= !empty($matric['turma_nome']) ? ' · ' . $esc($matric['turma_nome']) : '' ?>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <div>
                                <p class="text-xs font-medium text-gray-500 uppercase">Responsável financeiro</p>
                                <p class="text-sm font-semibold text-gray-900 mt-0.5" id="resumo-resp-nome"><?= $esc($resp['nome'] ?? '—') ?></p>
                                <p class="text-xs text-gray-500 mt-0.5" id="resumo-resp-cpf">
                                    CPF: <?= $esc($resp['cpf'] ?? '—') ?>
                                </p>
                            </div>
                        </div>
                        <p id="resp-status" class="mt-3 text-xs text-amber-700 hidden"></p>
                    </div>
                </section>

                <section class="p-6 space-y-6">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">Plano Financeiro</h3>
                        <p class="mt-1 text-sm text-gray-500">Selecione o plano do contrato.</p>
                    </div>

                    <?php if (!empty($plans)): ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 items-stretch">
                        <?php foreach ($plans as $idx => $plan): ?>
                        <?php
                          $items = $plan['items'] ?? [];
                          $mensais = array_values(array_filter($items, static fn($i) => ($i['categoria'] ?? '') === 'mensalidade'));
                          $total   = (float) ($plan['total'] ?? 0);
                          $mesI    = $items ? (int) min(array_column($items, 'mes_inicio')) : 1;
                          $mesF    = $items ? (int) max(array_map(static fn($i) => $i['mes_fim'] ?? $i['mes_inicio'], $items)) : 12;
                          $numP    = $items ? (int) array_sum(array_column($items, 'num_parcelas')) : 12;
                          $mensalPlano = !empty($mensais) ? (float) $mensais[0]['valor_base'] : ($numP > 0 ? $total / $numP : 0);
                          $checked = $idx === 0;
                        ?>
                        <label class="plan-card h-full border-2 rounded-xl p-4 cursor-pointer hover:border-green-400 transition <?= $checked ? 'border-green-500 bg-green-50' : 'border-gray-200' ?>"
                               data-total="<?= $total ?>" data-mes-inicio="<?= $mesI ?>" data-mes-fim="<?= $mesF ?>"
                               data-num-parcelas="<?= $numP ?>" data-mensal="<?= $mensalPlano ?>"
                               data-plan-items='<?= htmlspecialchars(json_encode($items, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'>
                            <input type="radio" name="plan_id" value="<?= (int) $plan['id'] ?>" class="sr-only" <?= $checked ? 'checked' : '' ?> required>
                            <div class="font-semibold text-gray-800 text-sm mb-1"><?= $esc($plan['nome']) ?></div>
                            <?php if (!empty($mensais)): ?>
                            <div class="text-xl font-bold text-gray-900">R$ <?= number_format($mensalPlano, 2, ',', '.') ?></div>
                            <div class="text-xs text-gray-400">por mês</div>
                            <?php endif; ?>
                            <div class="mt-1 text-xs text-gray-500">Total: R$ <?= number_format($total, 2, ',', '.') ?></div>
                            <div class="text-xs text-gray-400"><?= (int) $numP ?>x parcelas</div>
                        </label>
                        <?php endforeach; ?>
                    </div>

                    <div id="plan-detail" class="hidden bg-gray-50 rounded-xl p-4 text-sm border border-gray-200">
                        <h4 class="font-semibold text-gray-700 mb-2">Itens incluídos no plano</h4>
                        <div id="plan-detail-items" class="space-y-1"></div>
                        <div class="flex justify-between font-semibold text-gray-800 border-t border-gray-200 mt-2 pt-2">
                            <span>Total</span><span id="plan-detail-total">—</span>
                        </div>
                    </div>
                    <?php else: ?>
                    <p class="text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3">
                        Nenhum plano cadastrado.
                        <a href="<?= URL ?>/admin/finance/plans" class="font-medium underline">Criar planos</a>
                        antes de gerar o contrato.
                    </p>
                    <input type="hidden" name="plan_id" value="0">
                    <?php endif; ?>

                    <input type="hidden" name="valor_bruto" id="valor-bruto" value="">
                    <input type="hidden" name="mes_inicio" id="mes-inicio" value="1">
                    <input type="hidden" name="mes_fim" id="mes-fim" value="12">
                    <input type="hidden" name="num_parcelas" id="num-parcelas" value="12">
                    <div class="max-w-xs">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Dia Vencimento</label>
                        <input type="number" name="dia_vencimento" value="<?= $diaVencPadrao ?>" min="1" max="31"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                </section>

                <section class="p-6 space-y-6">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">Descontos</h3>
                        <p class="mt-1 text-sm text-gray-500">
                            Selecione um ou mais. Em cascata, o próximo percentual incide no que sobrou.
                        </p>
                    </div>

                    <input type="hidden" name="irmao_posicao" id="irmao-posicao" value="<?= (int) $posicaoIrmaos ?>">
                    <input type="hidden" name="irmao_aluno_id" id="irmao-aluno-id" value="<?= (int) ($irmaos[0]['id'] ?? 0) ?>">

                    <div id="descontos-grid" class="grid grid-cols-1 md:grid-cols-2 gap-3 items-stretch">
                        <label id="irmaos-discount-box"
                               class="discount-card h-full border-2 rounded-xl p-4 cursor-pointer hover:border-green-400 transition <?= $pctIrmaos > 0 ? 'border-green-500 bg-green-50' : 'border-gray-200 hidden' ?>">
                            <input type="checkbox" name="desconto_irmaos_ativo" id="desconto-irmaos-ativo" value="1"
                                   class="js-desconto sr-only"
                                   data-nome="Desconto de irmãos"
                                   data-calculo="percentual"
                                   data-valor="<?= (int) $pctIrmaos ?>"
                                   <?= $pctIrmaos > 0 ? 'checked' : '' ?>>
                            <div class="font-semibold text-gray-800 text-sm mb-1" id="irmaos-discount-title">
                                Desconto de irmãos (<?= (int) $posicaoIrmaos ?>º filho)
                            </div>
                            <div class="text-xl font-bold text-gray-900" id="irmaos-discount-valor"><?= (int) $pctIrmaos ?>%</div>
                            <div class="text-xs text-gray-400" id="irmaos-discount-sub">sobre o saldo restante</div>
                        </label>

                        <?php foreach ($discount_rules as $rule): ?>
                        <?php if (($rule['tipo'] ?? '') === 'irmaos') continue; ?>
                        <?php
                          $isPct = ($rule['calculo'] ?? '') === 'percentual';
                          $valorLabel = $isPct
                              ? ((float) $rule['valor']) . '%'
                              : 'R$ ' . number_format((float) $rule['valor'], 2, ',', '.');
                        ?>
                        <label class="discount-card h-full border-2 border-gray-200 rounded-xl p-4 cursor-pointer hover:border-green-400 transition">
                            <input type="checkbox" name="discount_rule_ids[]" value="<?= (int) $rule['id'] ?>"
                                   class="js-desconto sr-only"
                                   data-nome="<?= $esc($rule['nome']) ?>"
                                   data-calculo="<?= $esc($rule['calculo']) ?>"
                                   data-valor="<?= (float) $rule['valor'] ?>">
                            <div class="flex items-start justify-between gap-2 mb-1">
                                <div class="font-semibold text-gray-800 text-sm"><?= $esc($rule['nome']) ?></div>
                                <?php if (($rule['tipo'] ?? '') === 'bolsa'): ?>
                                <span class="inline-flex px-1.5 py-0.5 text-xs rounded bg-green-100 text-green-700 shrink-0">bolsa</span>
                                <?php endif; ?>
                            </div>
                            <div class="text-xl font-bold text-gray-900"><?= $esc($valorLabel) ?></div>
                            <div class="text-xs text-gray-400 mt-0.5">
                                <?= $isPct ? 'percentual em cascata' : 'valor fixo' ?>
                                <?php if (!empty($rule['requer_aprovacao'])): ?>
                                · requer aprovação
                                <?php endif; ?>
                            </div>
                        </label>
                        <?php endforeach; ?>
                    </div>

                    <?php if (empty($regrasJs) && $pctIrmaos <= 0): ?>
                    <p class="text-xs text-gray-400 italic">Nenhuma regra de desconto cadastrada.
                        <a href="<?= URL ?>/admin/finance/discount-rules" class="text-blue-600 hover:underline">Criar regras</a>
                    </p>
                    <?php endif; ?>
                </section>

                <section class="p-6 space-y-6">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">Observações</h3>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Observações internas</label>
                        <textarea name="observacoes" rows="3"
                                  placeholder="Observações internas sobre o contrato..."
                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500"></textarea>
                    </div>
                </section>

                <div class="p-6 bg-gray-50 border-t border-gray-200">
                    <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-3">
                        <a href="<?= URL ?>/admin/finance/contracts"
                           class="inline-flex items-center justify-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
                            Cancelar
                        </a>
                        <button type="submit"
                                class="btn-primary-custom inline-flex items-center justify-center px-4 py-2.5 rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm">
                            <i class="fa-solid fa-file-invoice-dollar mr-2"></i>
                            Gerar Contrato e Parcelas
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <aside id="contract-preview-aside" class="xl:col-span-1 min-w-0">
        <div id="contract-preview-card" class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-200 bg-gray-50">
                <h3 class="text-sm font-semibold text-gray-900">Preview do contrato</h3>
                <p class="text-xs text-gray-500 mt-0.5">Atualiza conforme plano e descontos</p>
            </div>
            <div class="p-5 space-y-4 max-h-[calc(100vh-8rem)] overflow-y-auto">
                <div>
                    <p class="text-xs font-medium text-gray-500 uppercase">Valor bruto</p>
                    <p class="text-lg font-semibold text-gray-900" id="pv-bruto">R$ 0,00</p>
                </div>

                <div>
                    <p class="text-xs font-medium text-gray-500 uppercase mb-2">Descontos em cascata</p>
                    <div id="pv-descontos" class="space-y-2 text-sm text-gray-500">
                        <p class="italic">Nenhum desconto selecionado</p>
                    </div>
                </div>

                <div class="border-t border-gray-200 pt-4">
                    <div class="flex items-center justify-between text-sm mb-1">
                        <span class="text-gray-500">Total de descontos</span>
                        <span class="font-medium text-red-600" id="pv-desconto-total">− R$ 0,00</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium text-gray-700">Valor líquido</span>
                        <span class="text-xl font-bold text-gray-900" id="pv-liquido">R$ 0,00</span>
                    </div>
                </div>

                <div class="rounded-xl bg-primary/5 border border-primary/20 p-4">
                    <p class="text-xs font-medium text-gray-500 uppercase">Valor mensal estimado</p>
                    <p class="text-2xl font-bold text-gray-900 mt-1" id="pv-mensal">R$ 0,00</p>
                    <p class="text-xs text-gray-500 mt-1" id="pv-parcelas">—</p>
                </div>
            </div>
        </div>
    </aside>
</div>

<script>
(function () {
    var URL_BASE = <?= json_encode(rtrim(URL, '/'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    var prefillSeq = 0;

    function brl(v) {
        return 'R$ ' + (Number(v) || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function escHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function parseMoney(raw) {
        if (raw == null) return 0;
        var s = String(raw).trim();
        if (!s) return 0;
        if (s.indexOf(',') >= 0) {
            s = s.replace(/\./g, '').replace(',', '.');
        }
        return parseFloat(s) || 0;
    }

    function collectDescontos() {
        var list = [];
        document.querySelectorAll('.js-desconto:checked').forEach(function (el) {
            list.push({
                nome: el.getAttribute('data-nome') || 'Desconto',
                calculo: el.getAttribute('data-calculo') || 'percentual',
                valor: parseFloat(el.getAttribute('data-valor') || '0') || 0
            });
        });
        return list;
    }

    function calcCascata(bruto, descontos) {
        var saldo = Math.max(0, bruto);
        var totalDesc = 0;
        var linhas = [];
        descontos.forEach(function (d) {
            var aplicado = 0;
            if (d.calculo === 'percentual') {
                var pct = Math.max(0, Math.min(100, d.valor));
                aplicado = Math.round(saldo * (pct / 100) * 100) / 100;
            } else {
                aplicado = Math.round(Math.max(0, Math.min(d.valor, saldo)) * 100) / 100;
            }
            aplicado = Math.max(0, Math.min(aplicado, saldo));
            saldo = Math.max(0, Math.round((saldo - aplicado) * 100) / 100);
            totalDesc += aplicado;
            linhas.push({
                nome: d.nome,
                regra: d.calculo === 'percentual' ? (d.valor + '%') : brl(d.valor),
                aplicado: aplicado,
                saldo: saldo
            });
        });
        return { liquido: saldo, desconto: totalDesc, linhas: linhas };
    }

    function atualizarPreview() {
        var bruto = parseMoney(document.getElementById('valor-bruto').value);
        var parcelas = parseInt(document.getElementById('num-parcelas').value, 10) || 1;
        var tot = calcCascata(bruto, collectDescontos());
        var mensal = parcelas > 0 ? (tot.liquido / parcelas) : tot.liquido;

        document.getElementById('pv-bruto').textContent = brl(bruto);
        document.getElementById('pv-desconto-total').textContent = '− ' + brl(tot.desconto);
        document.getElementById('pv-liquido').textContent = brl(tot.liquido);
        document.getElementById('pv-mensal').textContent = brl(mensal);
        document.getElementById('pv-parcelas').textContent = bruto > 0
            ? (parcelas + 'x de ' + brl(mensal))
            : '—';

        var box = document.getElementById('pv-descontos');
        if (!tot.linhas.length) {
            box.innerHTML = '<p class="italic text-gray-400">Nenhum desconto selecionado</p>';
            return;
        }
        box.innerHTML = tot.linhas.map(function (l, idx) {
            return '<div class="rounded-lg border border-gray-100 bg-gray-50 px-3 py-2">'
                + '<div class="flex justify-between gap-2">'
                + '<span class="font-medium text-gray-700">' + (idx + 1) + '. ' + escHtml(l.nome) + '</span>'
                + '<span class="text-red-600 font-medium">− ' + brl(l.aplicado) + '</span>'
                + '</div>'
                + '<div class="text-xs text-gray-500 mt-0.5">' + escHtml(l.regra) + ' sobre o saldo → sobra ' + brl(l.saldo) + '</div>'
                + '</div>';
        }).join('');
    }

    function mostrarResumoAluno(alunoNome, alunoMeta, resp) {
        var box = document.getElementById('aluno-resumo');
        box.classList.remove('hidden');
        document.getElementById('resumo-aluno-nome').textContent = alunoNome || '—';
        document.getElementById('resumo-aluno-meta').textContent = alunoMeta || '';

        var status = document.getElementById('resp-status');
        if (!resp || !resp.nome) {
            document.getElementById('responsavel-id').value = '';
            document.getElementById('responsavel-nome').value = '';
            document.getElementById('responsavel-cpf').value = '';
            document.getElementById('responsavel-email').value = '';
            document.getElementById('responsavel-telefone').value = '';
            document.getElementById('resumo-resp-nome').textContent = 'Não cadastrado';
            document.getElementById('resumo-resp-cpf').textContent = 'CPF: —';
            status.textContent = 'Este aluno não tem responsável financeiro no cadastro.';
            status.classList.remove('hidden', 'text-green-700');
            status.classList.add('text-amber-700');
            return;
        }
        document.getElementById('responsavel-id').value = resp.id || '';
        document.getElementById('responsavel-nome').value = resp.nome || '';
        document.getElementById('responsavel-cpf').value = resp.cpf || '';
        document.getElementById('responsavel-email').value = resp.email || '';
        document.getElementById('responsavel-telefone').value = resp.telefone || '';
        document.getElementById('resumo-resp-nome').textContent = resp.nome || '—';
        document.getElementById('resumo-resp-cpf').textContent = 'CPF: ' + (resp.cpf || '—');
        status.classList.add('hidden');
    }

    function preencherResponsavel(resp) {
        var alunoNome = document.getElementById('resumo-aluno-nome').textContent || '';
        var alunoMeta = document.getElementById('resumo-aluno-meta').textContent || '';
        mostrarResumoAluno(alunoNome, alunoMeta, resp);
    }

    function atualizarIrmaosUI(irmaos) {
        var alertBox = document.getElementById('irmaos-alert');
        var alertText = document.getElementById('irmaos-alert-text');
        var discBox = document.getElementById('irmaos-discount-box');
        var chk = document.getElementById('desconto-irmaos-ativo');
        var lista = (irmaos && irmaos.lista) ? irmaos.lista : [];
        var pct = (irmaos && irmaos.percentual) ? irmaos.percentual : 0;
        var pos = (irmaos && irmaos.posicao) ? irmaos.posicao : 1;

        document.getElementById('irmao-posicao').value = pos;
        document.getElementById('irmao-aluno-id').value = (irmaos && irmaos.irmao_aluno_id) ? irmaos.irmao_aluno_id : 0;

        if (lista.length) {
            alertBox.classList.remove('hidden');
            alertText.textContent = lista.length + ' irmão(s) com contrato ativo: '
                + lista.map(function (i) { return i.aluno_nome; }).join(', ')
                + '. Desconto de irmãos será sugerido automaticamente abaixo.';
        } else {
            alertBox.classList.add('hidden');
        }

        if (pct > 0) {
            discBox.classList.remove('hidden');
            chk.checked = true;
            chk.setAttribute('data-valor', String(pct));
            document.getElementById('irmaos-discount-title').textContent = 'Desconto de irmãos (' + pos + 'º filho)';
            var valorEl = document.getElementById('irmaos-discount-valor');
            if (valorEl) valorEl.textContent = pct + '%';
            document.getElementById('irmaos-discount-sub').textContent = 'sobre o saldo restante';
            discBox.classList.add('border-green-500', 'bg-green-50');
            discBox.classList.remove('border-gray-200');
        } else {
            discBox.classList.add('hidden');
            chk.checked = false;
            chk.setAttribute('data-valor', '0');
            discBox.classList.remove('border-green-500', 'bg-green-50');
            discBox.classList.add('border-gray-200');
        }
        atualizarPreview();
    }

    function syncDiscountCard(card) {
        var chk = card.querySelector('.js-desconto');
        if (!chk) return;
        if (chk.checked) {
            card.classList.add('border-green-500', 'bg-green-50');
            card.classList.remove('border-gray-200');
        } else {
            card.classList.remove('border-green-500', 'bg-green-50');
            card.classList.add('border-gray-200');
        }
    }

    function carregarPrefill(alunoId, opts) {
        opts = opts || {};
        var seq = ++prefillSeq;
        var anoSelect = document.getElementById('ano-letivo-id');
        var anoId = anoSelect.value || '';
        fetch(URL_BASE + '/admin/finance/contracts/prefill?aluno_id=' + encodeURIComponent(alunoId)
            + (anoId ? '&ano_letivo_id=' + encodeURIComponent(anoId) : ''))
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (seq !== prefillSeq) return;
                if (String(document.getElementById('aluno-id-hidden').value || '') !== String(alunoId)) return;
                if (!data.success) {
                    if (opts.preencherResp !== false) preencherResponsavel(null);
                    return;
                }
                var alunoNome = (data.aluno && data.aluno.nome) ? data.aluno.nome : document.getElementById('resumo-aluno-nome').textContent;
                var metaParts = [];
                if (data.aluno && data.aluno.ra) metaParts.push('RA: ' + data.aluno.ra);
                if (data.matricula && data.matricula.turma_nome) metaParts.push(data.matricula.turma_nome);
                if (opts.preencherResp !== false) {
                    mostrarResumoAluno(alunoNome, metaParts.join(' · '), data.responsavel);
                } else {
                    atualizarIrmaosUI(data.irmaos || {});
                    return;
                }
                if (data.ano_letivo && data.ano_letivo.id) {
                    anoSelect.value = String(data.ano_letivo.id);
                }
                atualizarIrmaosUI(data.irmaos || {});
            })
            .catch(function () {
                if (seq !== prefillSeq) return;
                if (opts.preencherResp !== false) {
                    mostrarResumoAluno(document.getElementById('resumo-aluno-nome').textContent || '', '', null);
                }
            });
    }

    window.selectAluno = function (id, nome) {
        document.getElementById('aluno-id-hidden').value = id;
        document.getElementById('aluno-search').value = nome;
        document.getElementById('aluno-results').classList.add('hidden');
        mostrarResumoAluno(nome, '', null);
        carregarPrefill(id, { preencherResp: true });
    };

    document.getElementById('valor-bruto')?.addEventListener('input', atualizarPreview);
    document.getElementById('num-parcelas')?.addEventListener('input', atualizarPreview);
    document.querySelectorAll('.discount-card').forEach(function (card) {
        card.addEventListener('click', function (e) {
            // Deixa o checkbox nativo do label marcar/desmarcar; só sincroniza visual.
            setTimeout(function () {
                syncDiscountCard(card);
                atualizarPreview();
            }, 0);
        });
        syncDiscountCard(card);
    });

    function aplicarPlano(card) {
        if (!card) return;
        document.querySelectorAll('.plan-card').forEach(function (c) {
            c.classList.remove('border-green-500', 'bg-green-50');
            c.classList.add('border-gray-200');
        });
        card.classList.remove('border-gray-200');
        card.classList.add('border-green-500', 'bg-green-50');
        var radio = card.querySelector('input[type=radio]');
        if (radio) radio.checked = true;

        var total = parseFloat(card.dataset.total || '0');
        document.getElementById('mes-inicio').value = card.dataset.mesInicio || '1';
        document.getElementById('mes-fim').value = card.dataset.mesFim || '12';
        document.getElementById('num-parcelas').value = card.dataset.numParcelas || '12';
        document.getElementById('valor-bruto').value = total > 0
            ? total.toFixed(2).replace('.', ',')
            : '';

        var detail = document.getElementById('plan-detail');
        var items = document.getElementById('plan-detail-items');
        if (detail && card.dataset.planItems) {
            var planItems = JSON.parse(card.dataset.planItems);
            items.innerHTML = planItems.map(function (i) {
                return '<div class="flex justify-between text-gray-600">'
                    + '<span>' + escHtml(i.descricao) + ' (' + escHtml(i.num_parcelas) + 'x / mês ' + escHtml(i.mes_inicio)
                    + (i.mes_fim && i.mes_fim !== i.mes_inicio ? '–' + escHtml(i.mes_fim) : '') + ')</span>'
                    + '<span class="font-medium">' + brl(i.valor_base) + '</span></div>';
            }).join('');
            document.getElementById('plan-detail-total').textContent = brl(total);
            detail.classList.remove('hidden');
        } else if (detail) {
            detail.classList.add('hidden');
        }
        atualizarPreview();
    }

    document.querySelectorAll('.plan-card').forEach(function (card) {
        card.addEventListener('click', function () {
            aplicarPlano(this);
        });
    });
    aplicarPlano(document.querySelector('.plan-card'));

    var searchInput = document.getElementById('aluno-search');
    if (searchInput) {
        var timer;
        searchInput.addEventListener('input', function () {
            clearTimeout(timer);
            var q = this.value.trim();
            timer = setTimeout(function () {
                if (q.length < 2) {
                    document.getElementById('aluno-results').classList.add('hidden');
                    return;
                }
                fetch(URL_BASE + '/admin/alunos/search?q=' + encodeURIComponent(q))
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        var box = document.getElementById('aluno-results');
                        if (!data.length) {
                            box.classList.add('hidden');
                            return;
                        }
                        box.innerHTML = '';
                        data.forEach(function (a) {
                            var row = document.createElement('div');
                            row.className = 'px-4 py-2.5 hover:bg-gray-50 cursor-pointer text-sm border-b last:border-0';
                            var meta = [];
                            if (a.ra) meta.push('RA: ' + a.ra);
                            if (a.cpf) meta.push('CPF: ' + a.cpf);
                            if (a.turma) meta.push(a.turma);
                            if (a.responsavel_nome) meta.push('Resp.: ' + a.responsavel_nome);
                            row.innerHTML = '<div class="font-medium text-gray-900"></div><div class="text-xs text-gray-500 mt-0.5"></div>';
                            row.querySelector('.font-medium').textContent = a.nome || '';
                            row.querySelector('.text-xs').textContent = meta.join(' · ') || '—';
                            row.addEventListener('click', function () {
                                selectAluno(a.id, a.nome || '');
                            });
                            box.appendChild(row);
                        });
                        box.classList.remove('hidden');
                    });
            }, 300);
        });
    }

    <?php if ($aluno_id): ?>
    carregarPrefill(<?= (int) $aluno_id ?>, { preencherResp: true });
    <?php endif; ?>
    atualizarPreview();

    // Preview acompanha o scroll do <main> (sticky CSS quebra com overflow do layout admin).
    (function initPreviewScrollFollow() {
        var aside = document.getElementById('contract-preview-aside');
        var card = document.getElementById('contract-preview-card');
        if (!aside || !card) return;

        var scroller = document.querySelector('main');
        var mq = window.matchMedia('(min-width: 1280px)');
        var TOP_GAP = 96;
        var ticking = false;

        function resetCard() {
            card.style.transform = '';
            card.style.willChange = '';
        }

        function updateCard() {
            ticking = false;
            if (!mq.matches) {
                resetCard();
                return;
            }

            var scrollerRect = scroller
                ? scroller.getBoundingClientRect()
                : { top: 0, bottom: window.innerHeight };
            var asideRect = aside.getBoundingClientRect();
            var cardH = card.offsetHeight;
            var stickLine = (scroller ? scrollerRect.top : 0) + TOP_GAP;
            var maxY = Math.max(0, aside.offsetHeight - cardH);
            var y = stickLine - asideRect.top;

            if (y < 0) y = 0;
            if (y > maxY) y = maxY;

            card.style.willChange = 'transform';
            card.style.transform = y > 0 ? ('translateY(' + y + 'px)') : '';
        }

        function onScroll() {
            if (ticking) return;
            ticking = true;
            window.requestAnimationFrame(updateCard);
        }

        var target = scroller || window;
        target.addEventListener('scroll', onScroll, { passive: true });
        window.addEventListener('resize', onScroll, { passive: true });
        if (typeof mq.addEventListener === 'function') {
            mq.addEventListener('change', onScroll);
        } else if (typeof mq.addListener === 'function') {
            mq.addListener(onScroll);
        }
        updateCard();
    })();
})();
</script>
