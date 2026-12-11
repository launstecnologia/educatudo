<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$formulario = $formulario ?? null;
$instituicoes = $instituicoes ?? [];
$csrf_token = $csrf_token ?? '';
$rascunho = is_array($rascunho ?? null) ? $rascunho : [];
$editando = is_array($formulario);
$valor = static function (string $chave, string $padrao = '') use ($formulario, $rascunho): string {
    if (array_key_exists($chave, $rascunho) && !is_array($rascunho[$chave])) {
        return (string) $rascunho[$chave];
    }
    if (!is_array($formulario)) {
        return $padrao;
    }
    if (isset($formulario[$chave]) && !is_array($formulario[$chave])) {
        return (string) $formulario[$chave];
    }
    return (string) ($formulario['configuracoes'][$chave] ?? $padrao);
};
$marcado = static function (string $chave) use ($formulario, $rascunho): bool {
    if ($rascunho !== []) {
        return !empty($rascunho[$chave]);
    }
    return is_array($formulario) && !empty($formulario['capacidades'][$chave]);
};
$ambienteAtual = $valor('ambiente', 'sandbox');
$segredos = is_array($formulario) ? ($formulario['segredos'] ?? []) : [];
$ativo = 'integracoes';
$codigoAtual = $editando ? (string) ($formulario['provedor_codigo'] ?? '') : (string) ($escolha ?? $valor('provedor_codigo'));
include __DIR__ . '/_topo.php';
?>
<style>
.bancario-form:not(:has(select[name="provedor_codigo"] option[value="banco_do_brasil"]:checked)):not(:has(input[name="provedor_codigo"][value="banco_do_brasil"])) .campo-banco_do_brasil { display: none; }
.bancario-form:not(:has(select[name="provedor_codigo"] option[value="asaas"]:checked)):not(:has(input[name="provedor_codigo"][value="asaas"])) .campo-asaas { display: none; }
.bancario-form:not(:has(select[name="provedor_codigo"] option[value="itau"]:checked)):not(:has(input[name="provedor_codigo"][value="itau"])) .campo-itau { display: none; }
</style>
<form method="post" action="<?= URL ?>/admin/finance/bancario/salvar" class="bancario-form w-full space-y-6 mt-6" autocomplete="off">
    <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
    <?php if ($editando): ?>
    <input type="hidden" name="id" value="<?= (int) $formulario['id'] ?>">
    <input type="hidden" name="provedor_codigo" value="<?= $esc($formulario['provedor_codigo']) ?>">
    <input type="hidden" name="ambiente" value="<?= $esc($formulario['ambiente']) ?>">
    <?php endif; ?>

    <?php if (!empty($migracao_pendente)): ?>
    <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        A migration <span class="font-mono">2026_12_06_bancario_contas_unidade</span> ainda não rodou nesta escola. Sem ela a conta não é gravada.
    </div>
    <?php endif; ?>

    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex items-center gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">1</span>
            <div>
                <p class="text-sm font-semibold text-gray-900">Unidade</p>
                <p class="text-sm text-gray-500 mt-0.5">A unidade é o beneficiário da cobrança. Razão social, CNPJ e endereço vêm do cadastro de unidades.</p>
            </div>
        </div>
        <div class="p-5 space-y-4">
            <?php if ($editando && is_array($formulario['legado'] ?? null)): ?>
            <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                Conta cadastrada antes do vínculo com unidade<?= $formulario['legado']['documento'] !== '' ? ' (CNPJ/CPF gravado: ' . $esc($formulario['legado']['documento']) . ')' : '' ?>.
                Escolha a unidade para continuar. Cobranças já emitidas não mudam.
                <?php if ($formulario['legado']['documento'] !== ''): ?>
                <label class="mt-2 flex items-center gap-2">
                    <input type="checkbox" name="confirmar_divergencia" value="1" class="rounded border-gray-300">
                    Vincular mesmo se o CNPJ da unidade for diferente do gravado
                </label>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php
            $beneficiario_unidades = $unidades ?? [];
            $beneficiario_selecionada = (int) ($valor('unidade_id') !== '' ? $valor('unidade_id') : ($unidade_sugerida ?? 0));
            $beneficiario_pode_editar = !empty($pode_editar_unidade);
            $beneficiario_campo = 'unidade_id';
            include __DIR__ . '/../../../../../Views/admin/_partials/beneficiario_unidade.php';
            ?>
        </div>
    </section>

    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex items-center gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">2</span>
            <div>
                <p class="text-sm font-semibold text-gray-900">Instituição</p>
                <p class="text-sm text-gray-500 mt-0.5">Banco do Brasil ou Asaas da própria escola. O Asaas do master não entra aqui.</p>
            </div>
        </div>
        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
            <label class="block text-sm">
                <span class="font-medium text-gray-700">Nome interno da conta</span>
                <input name="nome" required maxlength="120" placeholder="Ex.: Recebimento de mensalidades" value="<?= $esc($valor('nome')) ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
            </label>
            <label class="block text-sm">
                <span class="font-medium text-gray-700">Instituição</span>
                <?php if ($editando): ?>
                <input readonly value="<?= $esc($formulario['provedor_nome']) ?>" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2 bg-gray-50">
                <?php else: ?>
                <?php if ($instituicoes === []): ?>
                <p class="mt-1 text-sm text-amber-800">Nenhuma instituição está ligada. Em Master, Catálogo bancário, Disponível precisa estar Sim.</p>
                <?php else: ?>
                <select name="provedor_codigo" required class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    <?php foreach ($instituicoes as $item): ?>
                    <option value="<?= $esc($item['codigo']) ?>" <?= $codigoAtual === (string) $item['codigo'] ? 'selected' : '' ?>><?= $esc($item['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
                <?php endif; ?>
            </label>
            <label class="block text-sm">
                <span class="font-medium text-gray-700">Ambiente</span>
                <?php if ($editando): ?>
                <input readonly value="<?= $esc($formulario['ambiente']) ?>" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2 bg-gray-50">
                <?php else: ?>
                <select name="ambiente" required class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    <option value="sandbox" <?= $ambienteAtual === 'sandbox' ? 'selected' : '' ?>>Sandbox</option>
                    <option value="homologacao" <?= $ambienteAtual === 'homologacao' ? 'selected' : '' ?>>Homologação</option>
                    <option value="producao" <?= $ambienteAtual === 'producao' ? 'selected' : '' ?>>Produção</option>
                </select>
                <?php endif; ?>
            </label>
            <label class="block text-sm">
                <span class="font-medium text-gray-700">Finalidade</span>
                <input name="finalidade" maxlength="120" placeholder="Ex.: Mensalidades, material didático" value="<?= $esc($valor('finalidade')) ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
            </label>
        </div>
    </section>

    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex items-center gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">3</span>
            <div>
                <p class="text-sm font-semibold text-gray-900">Conta de recebimento</p>
                <p class="campo-banco_do_brasil text-sm text-gray-500 mt-0.5">Agência e conta da escola. No teste de sandbox, qualquer número serve.</p>
                <p class="campo-itau text-sm text-gray-500 mt-0.5">Agência e conta da escola no Itaú (as mesmas do ID do beneficiário).</p>
                <p class="campo-asaas text-sm text-gray-500 mt-0.5">Use a identificação da conta Asaas da escola na agência e na conta.</p>
            </div>
        </div>
        <div class="p-5 grid grid-cols-1 md:grid-cols-4 gap-4">
            <label class="block text-sm"><span class="font-medium text-gray-700">Agência</span>
                <input name="agencia" required maxlength="10" value="<?= $esc($valor('agencia')) ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
            </label>
            <label class="block text-sm"><span class="font-medium text-gray-700">Dígito</span>
                <input name="digito_agencia" maxlength="2" value="<?= $esc($valor('digito_agencia')) ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
            </label>
            <label class="block text-sm"><span class="font-medium text-gray-700">Conta</span>
                <input name="numero_conta" required maxlength="20" value="<?= $esc($valor('numero_conta')) ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
            </label>
            <label class="block text-sm"><span class="font-medium text-gray-700">Dígito</span>
                <input name="digito_conta" maxlength="2" value="<?= $esc($valor('digito_conta')) ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
            </label>
            <label class="block text-sm md:col-span-2"><span class="font-medium text-gray-700">Tipo de conta</span>
                <?php $tipoContaAtual = $valor('tipo_conta', 'corrente'); ?>
                <select name="tipo_conta" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    <?php foreach (['corrente' => 'Conta corrente', 'poupanca' => 'Poupança', 'pagamento' => 'Conta de pagamento'] as $k => $rotulo): ?>
                    <option value="<?= $k ?>" <?= $tipoContaAtual === $k ? 'selected' : '' ?>><?= $rotulo ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
    </section>

    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex items-center gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">4</span>
            <div>
                <p class="text-sm font-semibold text-gray-900">Credenciais</p>
                <p class="text-sm text-gray-500 mt-0.5">Gravação só de ida. O token de acesso não é pedido: o banco emite o token na fase de conexão.</p>
            </div>
        </div>
        <div class="p-5 space-y-6">
            <?php if (empty($cofre_pronto)): ?>
            <p class="text-sm text-amber-800">Sem BANCARIO_ENCRYPTION_KEY a gravação do segredo é recusada.</p>
            <?php endif; ?>
            <div class="campo-banco_do_brasil">
                <p class="text-sm font-medium text-gray-900 mb-3">Banco do Brasil</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <label class="block text-sm"><span class="font-medium text-gray-700">Convênio</span>
                        <input name="numeroConvenio" value="<?= $esc($valor('numeroConvenio')) ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    </label>
                    <label class="block text-sm"><span class="font-medium text-gray-700">Carteira</span>
                        <input name="numeroCarteira" value="<?= $esc($valor('numeroCarteira')) ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    </label>
                    <label class="block text-sm"><span class="font-medium text-gray-700">Variação da carteira</span>
                        <input name="numeroVariacaoCarteira" value="<?= $esc($valor('numeroVariacaoCarteira')) ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    </label>
                    <label class="block text-sm"><span class="font-medium text-gray-700">Client ID</span>
                        <input type="password" name="client_id" autocomplete="new-password" placeholder="<?= in_array('client_id', $segredos, true) ? 'Gravado. Deixe em branco para manter.' : '' ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    </label>
                    <label class="block text-sm"><span class="font-medium text-gray-700">Client secret</span>
                        <input type="password" name="client_secret" autocomplete="new-password" placeholder="<?= in_array('client_secret', $segredos, true) ? 'Gravado. Deixe em branco para manter.' : '' ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    </label>
                    <label class="block text-sm"><span class="font-medium text-gray-700">Developer application key</span>
                        <input type="password" name="gw-dev-app-key" autocomplete="new-password" placeholder="<?= in_array('gw-dev-app-key', $segredos, true) ? 'Gravado. Deixe em branco para manter.' : '' ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    </label>
                    <label class="block text-sm md:col-span-2"><span class="font-medium text-gray-700">Pagador de teste (CPF ou CNPJ)</span>
                        <input name="pagadorTeste" inputmode="numeric" maxlength="18" value="<?= $esc($valor('pagadorTeste')) ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                        <span class="mt-1 block text-xs text-gray-500">Só no ambiente de teste: todo boleto de teste sai em nome deste pagador, aceito pelo sandbox do BB. Em produção vai o responsável da parcela.</span>
                    </label>
                </div>
                <p class="mt-4 text-xs text-gray-500">O certificado mTLS do Banco do Brasil entra na fase de conexão. Esta tela não recebe arquivo.</p>
            </div>
            <div class="campo-itau">
                <p class="text-sm font-medium text-gray-900 mb-3">Itaú</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <label class="block text-sm"><span class="font-medium text-gray-700">ID do beneficiário</span>
                        <input name="itau[idBeneficiario]" inputmode="numeric" maxlength="20" value="<?= $esc($valor('idBeneficiario')) ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                        <span class="mt-1 block text-xs text-gray-500">Agência + conta + dígito, só números (ex.: 1500 + 0012345 + 6).</span>
                    </label>
                    <label class="block text-sm"><span class="font-medium text-gray-700">Carteira</span>
                        <input name="itau[codigoCarteira]" inputmode="numeric" maxlength="3" placeholder="109" value="<?= $esc($valor('codigoCarteira')) ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    </label>
                    <label class="block text-sm md:col-span-2"><span class="font-medium text-gray-700">Chave Pix da conta</span>
                        <input name="itau[chavePix]" maxlength="77" value="<?= $esc($valor('chavePix')) ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                        <span class="mt-1 block text-xs text-gray-500">Obrigatória para boleto com Pix (bolecode). Sem ela, só boleto comum.</span>
                    </label>
                    <label class="block text-sm"><span class="font-medium text-gray-700">Client ID</span>
                        <input type="password" name="itau[client_id]" autocomplete="new-password" placeholder="<?= in_array('client_id', $segredos, true) ? 'Gravado. Deixe em branco para manter.' : '' ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    </label>
                    <label class="block text-sm"><span class="font-medium text-gray-700">Client secret</span>
                        <input type="password" name="itau[client_secret]" autocomplete="new-password" placeholder="<?= in_array('client_secret', $segredos, true) ? 'Gravado. Deixe em branco para manter.' : '' ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    </label>
                    <label class="block text-sm md:col-span-2"><span class="font-medium text-gray-700">Certificado (PEM, só produção)</span>
                        <textarea name="itau[certificado]" rows="3" placeholder="<?= in_array('certificado', $segredos, true) ? 'Gravado. Deixe em branco para manter.' : '-----BEGIN CERTIFICATE-----' ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white font-mono text-xs"></textarea>
                    </label>
                    <label class="block text-sm md:col-span-2"><span class="font-medium text-gray-700">Chave privada do certificado (PEM, só produção)</span>
                        <textarea name="itau[chave_privada]" rows="3" placeholder="<?= in_array('chave_privada', $segredos, true) ? 'Gravada. Deixe em branco para manter.' : '-----BEGIN PRIVATE KEY-----' ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white font-mono text-xs"></textarea>
                    </label>
                    <label class="block text-sm md:col-span-2"><span class="font-medium text-gray-700">Pagador de teste (CPF ou CNPJ)</span>
                        <input name="itau[pagadorTeste]" inputmode="numeric" maxlength="18" value="<?= $esc($valor('pagadorTeste')) ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                        <span class="mt-1 block text-xs text-gray-500">Só no ambiente de teste. Em produção vai o responsável da parcela.</span>
                    </label>
                </div>
                <p class="mt-4 text-xs text-gray-500">Em produção o Itaú só aceita chamada com o certificado da escola (mTLS). Certificado e chave ficam cifrados no cofre.</p>
            </div>
            <div class="campo-asaas">
                <p class="text-sm font-medium text-gray-900 mb-3">Asaas da escola</p>
                <label class="block text-sm">
                    <span class="font-medium text-gray-700">Chave da conta Asaas da escola</span>
                    <input type="password" name="api_key" autocomplete="new-password" placeholder="<?= in_array('api_key', $segredos, true) ? 'Gravada. Deixe em branco para manter.' : '' ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
            </div>
        </div>
    </section>

    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex items-center gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">5</span>
            <div>
                <p class="text-sm font-semibold text-gray-900">Modalidades</p>
                <p class="text-sm text-gray-500 mt-0.5">O que a escola pretende receber nesta conta. A rota por finalidade fica na tela de rotas.</p>
            </div>
        </div>
        <div class="p-5 flex flex-wrap gap-6 text-sm text-gray-700">
            <label class="inline-flex items-center gap-2"><input type="checkbox" name="boleto" value="1" <?= $marcado('boleto') ? 'checked' : '' ?>> Boleto</label>
            <label class="inline-flex items-center gap-2"><input type="checkbox" name="bolepix" value="1" <?= $marcado('bolepix') ? 'checked' : '' ?>> BolePix</label>
            <label class="inline-flex items-center gap-2"><input type="checkbox" name="pix" value="1" <?= $marcado('pix') ? 'checked' : '' ?>> Pix</label>
        </div>
    </section>

    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">6</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Validação</p>
                    <p class="text-sm text-gray-500 mt-0.5">Salvar deixa a integração em rascunho. Ativar exige o cadastro da unidade completo. Produção só ativa com confirmação na lista. O teste não emite cobrança.</p>
                </div>
            </div>
            <button type="submit" class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-semibold">Salvar integração</button>
        </div>
        <div class="p-5 text-sm text-gray-600">
            Enquanto o módulo estiver desligado para a escola, o checkout atual da loja permanece. A rota EducaShop passa a valer quando a emissão usar o provedor escolhido.
        </div>
    </section>
</form>
