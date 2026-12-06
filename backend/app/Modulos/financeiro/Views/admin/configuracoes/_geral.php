<?php /** @var array $config @var string $csrf_token @var callable $h */ ?>
<form method="POST" action="<?= URL ?>/admin/finance/settings" class="w-full space-y-6">
    <input type="hidden" name="_token" value="<?= $h($csrf_token) ?>">
    <input type="hidden" name="aba" value="geral">

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="border-b border-gray-200 bg-gray-50 px-5 py-4">
            <p class="text-sm font-semibold text-gray-900">Vencimento padrão</p>
            <p class="text-sm text-gray-500 mt-0.5">Prazo usado em novos contratos.</p>
        </div>
        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label for="dia_vencimento_padrao" class="fin-rotulo">Dia de vencimento padrão</label>
                <input type="number" id="dia_vencimento_padrao" name="dia_vencimento_padrao" min="1" max="31"
                       value="<?= $h((int) ($config['dia_vencimento_padrao'] ?? 10)) ?>" class="fin-campo">
            </div>
            <div>
                <label for="dias_carencia" class="fin-rotulo">Dias de carência</label>
                <input type="number" id="dias_carencia" name="dias_carencia" min="0" max="30"
                       value="<?= $h((int) ($config['dias_carencia'] ?? 0)) ?>" class="fin-campo">
                <p class="fin-ajuda">Dias após o vencimento antes de cobrar encargos.</p>
            </div>
        </div>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="border-b border-gray-200 bg-gray-50 px-5 py-4">
            <p class="text-sm font-semibold text-gray-900">Boleto e e-mail</p>
            <p class="text-sm text-gray-500 mt-0.5">Informações exibidas nos documentos e nas comunicações enviadas ao responsável.</p>
        </div>
        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label for="nome_escola_boleto" class="fin-rotulo">Nome da escola no boleto</label>
                <input type="text" id="nome_escola_boleto" name="nome_escola_boleto" maxlength="200"
                       placeholder="Nome exibido no boleto e nas mensagens"
                       value="<?= $h($config['nome_escola_boleto'] ?? '') ?>" class="fin-campo">
                <p class="fin-ajuda">Também é o valor da variável {escola_nome} nas mensagens da régua.</p>
            </div>
            <div>
                <label for="email_remetente" class="fin-rotulo">E-mail remetente</label>
                <input type="email" id="email_remetente" name="email_remetente" maxlength="200"
                       placeholder="financeiro@escola.com"
                       value="<?= $h($config['email_remetente'] ?? '') ?>" class="fin-campo">
            </div>
            <div class="md:col-span-2">
                <label class="lx-flag <?= !empty($config['gerar_debito_auto']) ? 'is-on' : '' ?>">
                    <input type="checkbox" name="gerar_debito_auto" value="1" <?= !empty($config['gerar_debito_auto']) ? 'checked' : '' ?>>
                    <span class="lx-switch" aria-hidden="true"></span>
                    <span>Gerar débito automático no extrato na data de vencimento</span>
                </label>
            </div>
        </div>
        <div class="px-5 py-4 bg-gray-50/70 border-t border-gray-200 flex justify-end">
            <button type="submit" class="inline-flex items-center justify-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm">
                <i class="fa-solid fa-check mr-2"></i>Salvar
            </button>
        </div>
    </div>
</form>
