<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$carteira = $carteira ?? null;
$rascunho = $rascunho ?? [];
$erros = $erros ?? [];
$seq = is_array($carteira['sequencia'] ?? null) ? $carteira['sequencia'] : [];
$val = static function (string $campo, $padrao = '') use ($rascunho, $carteira, $seq) {
    if (array_key_exists($campo, $rascunho)) {
        return $rascunho[$campo];
    }
    if ($campo === 'proxima_remessa' || $campo === 'proximo_nosso_numero') {
        return $seq[$campo] ?? $padrao;
    }
    if (is_array($carteira) && array_key_exists($campo, $carteira)) {
        return $carteira[$campo];
    }
    return $padrao;
};
include __DIR__ . '/_topo.php';
?>
<div class="w-full space-y-6">
    <?php if ($erros !== []): ?>
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
        <ul class="list-disc pl-5 space-y-1">
            <?php foreach ($erros as $erro): ?>
            <li><?= $esc($erro) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <div class="bg-white rounded-xl shadow-lg p-6">
        <form method="POST" action="<?= URL ?>/admin/finance/cnab/carteiras/salvar" class="space-y-6">
            <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
            <?php if (!empty($carteira['id'])): ?>
            <input type="hidden" name="id" value="<?= (int) $carteira['id'] ?>">
            <?php endif; ?>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="mb-0 md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="nome">Nome da carteira</label>
                    <input id="nome" name="nome" required value="<?= $esc($val('nome')) ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="nome_beneficiario">Beneficiário</label>
                    <input id="nome_beneficiario" name="nome_beneficiario" required value="<?= $esc($val('nome_beneficiario')) ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="documento_beneficiario">CPF/CNPJ</label>
                    <input id="documento_beneficiario" name="documento_beneficiario" required value="<?= $esc($val('documento_beneficiario')) ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent"
                           inputmode="numeric">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="agencia">Agência</label>
                    <input id="agencia" name="agencia" required value="<?= $esc($val('agencia')) ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="digito_agencia">Dígito agência</label>
                    <input id="digito_agencia" name="digito_agencia" value="<?= $esc($val('digito_agencia')) ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="numero_conta">Conta</label>
                    <input id="numero_conta" name="numero_conta" required value="<?= $esc($val('numero_conta')) ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="digito_conta">Dígito conta</label>
                    <input id="digito_conta" name="digito_conta" value="<?= $esc($val('digito_conta')) ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="convenio">Convênio</label>
                    <input id="convenio" name="convenio" required value="<?= $esc($val('convenio')) ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent"
                           autocomplete="off">
                    <p class="text-xs text-gray-500 mt-1">Preserve zeros à esquerda conforme o BB. Não invente tamanho de convênio.</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="carteira_cobranca">Carteira</label>
                    <input id="carteira_cobranca" name="carteira_cobranca" required value="<?= $esc($val('carteira_cobranca')) ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="variacao">Variação</label>
                    <input id="variacao" name="variacao" value="<?= $esc($val('variacao')) ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="modalidade">Modalidade</label>
                    <input id="modalidade" name="modalidade" value="<?= $esc($val('modalidade')) ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="versao_layout">Versão de layout</label>
                    <input id="versao_layout" name="versao_layout" value="<?= $esc($val('versao_layout', 'cnab240')) ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="codigo_emissao">Código emissão</label>
                    <input id="codigo_emissao" name="codigo_emissao" value="<?= $esc($val('codigo_emissao')) ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="codigo_distribuicao">Código distribuição</label>
                    <input id="codigo_distribuicao" name="codigo_distribuicao" value="<?= $esc($val('codigo_distribuicao')) ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="ambiente_operacional">Ambiente operacional</label>
                    <select id="ambiente_operacional" name="ambiente_operacional"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent bg-white">
                        <?php foreach (['homologacao' => 'Homologação', 'producao' => 'Produção'] as $k => $label): ?>
                        <option value="<?= $k ?>" <?= $val('ambiente_operacional', 'homologacao') === $k ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="status">Status</label>
                    <select id="status" name="status"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent bg-white">
                        <?php
                        $statusAtual = (string) $val('status', 'rascunho');
                        $statusOpcoes = [
                            'rascunho' => 'Rascunho',
                            'em_homologacao' => 'Em homologação',
                            'suspensa' => 'Suspensa',
                        ];
                        if ($statusAtual === 'homologada') {
                            $statusOpcoes = ['homologada' => 'Homologada'] + $statusOpcoes;
                        }
                        foreach ($statusOpcoes as $k => $label):
                        ?>
                        <option value="<?= $k ?>" <?= $statusAtual === $k ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="text-xs text-gray-500 mt-1">Homologada só via fluxo F8 com evidências BB.</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="proxima_remessa">Próxima sequência de remessa</label>
                    <input id="proxima_remessa" name="proxima_remessa" type="number" min="1" value="<?= $esc($val('proxima_remessa', '1')) ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="proximo_nosso_numero">Próximo Nosso Número</label>
                    <input id="proximo_nosso_numero" name="proximo_nosso_numero" type="number" min="1" value="<?= $esc($val('proximo_nosso_numero', '1')) ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-6">
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="padrao" value="1" <?= !empty($val('padrao')) ? 'checked' : '' ?> class="rounded border-gray-300">
                    Usar como padrão (não obriga uso)
                </label>
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="ativo" value="1" <?= $val('ativo', '1') !== '0' && $val('ativo', 1) ? 'checked' : '' ?> class="rounded border-gray-300">
                    Ativa
                </label>
            </div>

            <div class="flex justify-end gap-3">
                <a href="<?= URL ?>/admin/finance/cnab/carteiras" class="px-4 py-2 rounded-lg border border-gray-300 text-sm text-gray-700 hover:bg-gray-50">Cancelar</a>
                <button type="submit" class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-semibold">Salvar carteira</button>
            </div>
        </form>
    </div>
</div>
