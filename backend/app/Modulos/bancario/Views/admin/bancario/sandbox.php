<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$integracoes = $integracoes ?? [];
$titulo = is_array($titulo ?? null) ? $titulo : null;
$csrf_token = $csrf_token ?? '';
$ativo = 'sandbox';
include __DIR__ . '/_topo.php';
?>
<div class="w-full space-y-6 mt-6">
    <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        Este registro sai no sandbox do Banco do Brasil. Não quita mensalidade, pedido, estoque nem o caixa da escola. Homologação e produção continuam fechadas.
    </div>

    <?php if (empty($cofre_pronto)): ?>
    <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        Defina <span class="font-mono">BANCARIO_ENCRYPTION_KEY</span> no ambiente antes de emitir. A chave não fica no código.
    </div>
    <?php endif; ?>

    <?php if ($titulo !== null): ?>
    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex items-center gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">1</span>
            <div>
                <p class="text-sm font-semibold text-gray-900">Último título de sandbox</p>
                <p class="text-sm text-gray-500 mt-0.5">Referência <?= (int) $titulo['origem_id'] ?> · status <?= $esc($titulo['status']) ?><?php if (!empty($titulo['status_provedor'])): ?> · no banco: <?= $esc($titulo['status_provedor']) ?><?php endif; ?><?php if (!empty($titulo['valor_pago'])): ?> · pago <?= $esc($titulo['valor_pago']) ?><?php endif; ?></p>
            </div>
        </div>
        <div class="p-5 space-y-4">
            <dl class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                <div>
                    <dt class="text-gray-500">Nosso número</dt>
                    <dd class="font-mono text-gray-900"><?= $esc($titulo['nosso_numero'] ?? '') ?></dd>
                </div>
                <div>
                    <dt class="text-gray-500">Valor / vencimento</dt>
                    <dd class="text-gray-900"><?= $esc($titulo['valor_original']) ?> · <?= $esc($titulo['data_vencimento']) ?></dd>
                </div>
                <div class="md:col-span-2">
                    <dt class="text-gray-500">Linha digitável</dt>
                    <dd class="font-mono text-gray-900 break-all"><?= $esc($titulo['linha_digitavel'] ?? '') ?></dd>
                </div>
                <div class="md:col-span-2">
                    <dt class="text-gray-500">Código de barras</dt>
                    <dd class="font-mono text-gray-900 break-all"><?= $esc($titulo['codigo_barras'] ?? '') ?></dd>
                </div>
                <?php if (!empty($titulo['pix_copia_cola'])): ?>
                <div class="md:col-span-2">
                    <dt class="text-gray-500">Pix copia e cola</dt>
                    <dd><textarea readonly rows="3" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2 bg-gray-50 font-mono text-xs"><?= $esc($titulo['pix_copia_cola']) ?></textarea></dd>
                </div>
                <?php endif; ?>
            </dl>
            <form method="post" action="<?= URL ?>/admin/finance/bancario/sandbox/consultar">
                <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
                <input type="hidden" name="titulo_id" value="<?= (int) $titulo['id'] ?>">
                <button type="submit" class="px-4 py-2 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-gray-700">Atualizar situação no banco</button>
            </form>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($integracoes === []): ?>
    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full p-5 text-sm text-gray-700">
        Grave antes uma integração do Banco do Brasil no ambiente sandbox, com convênio, client id, client secret e a app key. Depois use Testar conexão.
    </section>
    <?php else: ?>
    <form method="post" action="<?= URL ?>/admin/finance/bancario/sandbox/salvar" class="w-full space-y-6" autocomplete="off">
        <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">

        <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
            <div class="flex items-center gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">2</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Cobrança de teste</p>
                    <p class="text-sm text-gray-500 mt-0.5">A referência fica só neste módulo. Não use o número de uma mensalidade real.</p>
                </div>
            </div>
            <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                <label class="block text-sm md:col-span-2">
                    <span class="font-medium text-gray-700">Integração sandbox</span>
                    <select name="integracao_id" required class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                        <?php foreach ($integracoes as $linha): ?>
                        <option value="<?= (int) $linha['id'] ?>"><?= $esc($linha['nome']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="font-medium text-gray-700">Modalidade</span>
                    <select name="metodo" required class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                        <option value="boleto">Boleto</option>
                        <option value="bolepix">BolePix</option>
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="font-medium text-gray-700">Referência do teste</span>
                    <input name="referencia" inputmode="numeric" placeholder="Em branco, o sistema gera uma" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm">
                    <span class="font-medium text-gray-700">Valor</span>
                    <input name="valor_original" required inputmode="decimal" placeholder="10.00" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm">
                    <span class="font-medium text-gray-700">Desconto pontual</span>
                    <input name="valor_desconto" inputmode="decimal" placeholder="0.00" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm">
                    <span class="font-medium text-gray-700">Vencimento</span>
                    <input type="date" name="data_vencimento" required class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
            </div>
        </section>

        <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
            <div class="flex items-center gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">3</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Pagador</p>
                    <p class="text-sm text-gray-500 mt-0.5">Use um pagador de teste do sandbox. O documento segue como texto, com os zeros da esquerda.</p>
                </div>
            </div>
            <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                <label class="block text-sm">
                    <span class="font-medium text-gray-700">Tipo</span>
                    <select name="tipo_inscricao" required class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                        <option value="1">CPF</option>
                        <option value="2">CNPJ</option>
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="font-medium text-gray-700">CPF ou CNPJ</span>
                    <input name="numero_inscricao" required inputmode="numeric" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm md:col-span-2">
                    <span class="font-medium text-gray-700">Nome</span>
                    <input name="nome_pagador" maxlength="120" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
            </div>
        </section>

        <div class="flex justify-end">
            <button type="submit" class="btn-primary-custom inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold" <?= empty($cofre_pronto) ? 'disabled' : '' ?>>
                Registrar no sandbox
            </button>
        </div>
    </form>
    <?php endif; ?>
</div>
