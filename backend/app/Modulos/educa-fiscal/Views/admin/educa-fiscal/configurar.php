<?php
$esc = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$empresas = is_array($empresas ?? null) ? $empresas : [];
$rascunho = is_array($rascunho ?? null) ? $rascunho : [];
$flash = is_array($flash ?? null) ? $flash : null;
$pronto = is_array($pronto ?? null) ? $pronto : ['cofre' => false, 'revenda' => false, 'banco' => false];
$csrf_token = (string) ($csrf_token ?? '');
$v = static fn (string $campo): string => htmlspecialchars((string) ($rascunho[$campo] ?? ''), ENT_QUOTES, 'UTF-8');
$hoje = new DateTimeImmutable('today');
$regimes = ['1' => 'Simples Nacional', '2' => 'Simples Nacional — excesso de sublimite', '3' => 'Regime normal', '4' => 'MEI'];
$rotulosUso = ['mensalidade' => 'Mensalidade', 'material_didatico' => 'Material didático'];
$usosMarcados = is_array($rascunho['usos'] ?? null) ? $rascunho['usos'] : [];
$instituicao = is_array($instituicao ?? null) ? $instituicao : [];
$unidade_id = (int) ($unidade_id ?? 0);
$unidade_nome = trim((string) ($unidade_nome ?? ''));
$tituloForm = $unidade_nome !== ''
    ? 'Confirmar nota fiscal — ' . $unidade_nome
    : ($empresas === [] ? 'Cadastrar empresa na Focus' : 'Cadastrar outra empresa');

$page_header_title = 'Configuração fiscal';
$page_header_subtitle = 'Dados da empresa, certificado digital A1 e CSC, enviados à Focus NFe.';
$page_header_icon = 'fa-solid fa-gear';
$page_header_actions = '<a href="' . URL . '/admin/educa-fiscal" class="px-4 py-2 rounded-lg text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Voltar à central</a>';
include __DIR__ . '/../../../../../Views/admin/_partials/page_header_list.php';
?>

<?php if ($flash !== null && !empty($flash['message'])): ?>
<?php $tipo = (string) ($flash['type'] ?? 'info'); ?>
<div class="mb-6 rounded-lg px-4 py-3 text-sm border <?= $tipo === 'error' ? 'bg-red-50 text-red-800 border-red-200' : ($tipo === 'warning' ? 'bg-amber-50 text-amber-900 border-amber-200' : 'bg-green-50 text-green-800 border-green-200') ?>">
    <?= $esc($flash['message']) ?>
</div>
<?php endif; ?>

<?php if (!$pronto['cofre'] || !$pronto['revenda'] || !$pronto['banco']): ?>
<div class="mb-6 rounded-lg px-4 py-3 text-sm bg-amber-50 text-amber-900 border border-amber-200">
    <p class="font-semibold mb-1">O servidor ainda não está pronto para cadastrar na Focus:</p>
    <ul class="list-disc ml-5 space-y-0.5">
        <?php if (!$pronto['banco']): ?><li>As tabelas do Educa Fiscal não existem. Aplique as migrations <code>2026_12_04_educa_fiscal_*</code>.</li><?php endif; ?>
        <?php if (!$pronto['cofre']): ?><li>Falta <code>MASTER_ENCRYPTION_KEY</code> no servidor (a chave do cofre fiscal é derivada dela).</li><?php endif; ?>
        <?php if (!$pronto['revenda']): ?><li>O token de revenda da Focus ainda não foi gravado no Master (Configuração › Focus NFe).</li><?php endif; ?>
    </ul>
</div>
<?php endif; ?>

<?php if ($empresas !== []): ?>
<div class="bg-white rounded-xl shadow-sm border border-gray-200 w-full overflow-x-auto mb-6">
    <table class="min-w-full divide-y divide-gray-200 text-sm">
        <thead class="bg-gray-50">
            <tr>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Empresa</th>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Uso</th>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Focus</th>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Certificado</th>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Documentos</th>
                <th class="px-4 py-3"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
        <?php foreach ($empresas as $e): ?>
            <?php
            $focusId = '';
            $tokens = [];
            foreach ($e['integracoes'] ?? [] as $i) {
                $focusId = $focusId !== '' ? $focusId : (string) ($i['provedor_empresa_id'] ?? '');
                if (!empty($i['tem_token'])) {
                    $tokens[] = $i['ambiente'] === 'producao' ? 'produção' : 'homologação';
                }
            }
            $cert = $e['certificado'] ?? null;
            $ate = $cert && !empty($cert['valido_ate']) ? new DateTimeImmutable((string) $cert['valido_ate']) : null;
            $cap = $e['cadastro']['config']['capacidades'] ?? [];
            $docs = [];
            if (!empty($cap['habilita_nfse'])) { $docs[] = 'NFS-e municipal'; }
            if (!empty($cap['habilita_nfsen_producao'])) { $docs[] = 'NFS-e nacional'; }
            if (!empty($cap['habilita_nfe'])) { $docs[] = 'NF-e'; }
            if (!empty($cap['habilita_nfce'])) { $docs[] = 'NFC-e'; }
            $end = is_array($e['endereco'] ?? null) ? $e['endereco'] : [];
            $dados = [
                'cnpj' => $e['cnpj'], 'nome' => $e['razao_social'], 'inscricao_municipal' => $e['inscricao_municipal'] ?? '',
                'inscricao_estadual' => $e['inscricao_estadual'] ?? '', 'regime_tributario' => $e['crt'] ?? '',
                'nome_fantasia' => $end['nome_fantasia'] ?? '', 'logradouro' => $end['logradouro'] ?? '', 'numero' => $end['numero'] ?? '',
                'complemento' => $end['complemento'] ?? '', 'bairro' => $end['bairro'] ?? '', 'municipio' => $end['municipio'] ?? '',
                'uf' => $end['uf'] ?? '', 'cep' => $end['cep'] ?? '', 'email' => $end['email'] ?? '', 'telefone' => $end['telefone'] ?? '',
                'nfse_tipo' => !empty($cap['habilita_nfse']) ? 'municipal' : (!empty($cap['habilita_nfsen_producao']) ? 'nacional' : 'nenhuma'),
                'habilita_nfe' => !empty($cap['habilita_nfe']) ? '1' : '', 'habilita_nfce' => !empty($cap['habilita_nfce']) ? '1' : '',
                'usos' => array_values(array_filter(
                    is_array($e['cadastro']['config']['usos'] ?? null) ? $e['cadastro']['config']['usos'] : [],
                    static fn ($uso): bool => isset($rotulosUso[(string) $uso])
                )),
            ];
            $usosEmpresa = $dados['usos'];
            ?>
            <tr>
                <td class="px-4 py-3">
                    <p class="font-medium text-gray-900"><?= $esc($e['razao_social']) ?></p>
                    <p class="text-gray-500"><?= $esc($e['cnpj']) ?></p>
                </td>
                <td class="px-4 py-3 text-gray-700"><?= $usosEmpresa !== [] ? $esc(implode(', ', array_map(static fn ($uso): string => $rotulosUso[(string) $uso], $usosEmpresa))) : '<span class="text-gray-400">—</span>' ?></td>
                <td class="px-4 py-3 text-gray-700">
                    <?= $focusId !== '' ? 'id ' . $esc($focusId) : '<span class="text-gray-400">não cadastrada</span>' ?>
                    <p class="text-xs text-gray-500"><?= $tokens !== [] ? 'Token: ' . $esc(implode(' e ', $tokens)) : 'Sem token' ?></p>
                </td>
                <td class="px-4 py-3">
                    <?php if ($ate === null): ?>
                        <span class="text-gray-400"><?= $cert ? 'Enviado, validade não informada' : 'Não enviado' ?></span>
                    <?php elseif ($ate < $hoje): ?>
                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-800">Vencido em <?= $ate->format('d/m/Y') ?></span>
                    <?php elseif ($ate < $hoje->modify('+30 days')): ?>
                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-900">Vence em <?= $ate->format('d/m/Y') ?></span>
                    <?php else: ?>
                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-800">Válido até <?= $ate->format('d/m/Y') ?></span>
                    <?php endif; ?>
                </td>
                <td class="px-4 py-3 text-gray-700"><?= $docs !== [] ? $esc(implode(', ', $docs)) : '<span class="text-gray-400">—</span>' ?></td>
                <td class="px-4 py-3 text-right">
                    <button type="button" class="js-editar-empresa text-sm font-semibold text-purple-700 hover:underline"
                        data-empresa="<?= $esc(json_encode($dados, JSON_UNESCAPED_UNICODE)) ?>">Atualizar / trocar certificado</button>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<form id="form-configuracao-fiscal" method="post" enctype="multipart/form-data" action="<?= URL ?>/admin/educa-fiscal/configurar" autocomplete="off"
      class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
    <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
    <?php if ($unidade_id > 0): ?>
    <input type="hidden" name="unidade_id" value="<?= $unidade_id ?>">
    <?php endif; ?>

    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
        <div>
            <p class="text-sm font-semibold text-gray-900" id="titulo-form"><?= $esc($tituloForm) ?></p>
            <p class="text-sm text-gray-500 mt-0.5">Cada CNPJ é uma empresa. Uma pode emitir a mensalidade e outra o material didático. O mesmo CNPJ atualiza a empresa que já existe. Campos em branco não apagam o que já está na Focus.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <?php if ($empresas !== []): ?>
            <button type="button" id="js-nova-empresa" class="px-4 py-2 rounded-lg text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Nova empresa</button>
            <?php endif; ?>
            <?php if ($instituicao !== []): ?>
            <button type="button" id="js-copiar-unidade" class="px-4 py-2 rounded-lg text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Copiar dados da unidade</button>
            <?php endif; ?>
            <button type="submit" class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-semibold">Enviar à Focus</button>
        </div>
    </div>

    <div class="p-5 space-y-6">
        <fieldset>
            <legend class="text-sm font-semibold text-gray-900 mb-1">O que esta empresa emite</legend>
            <p class="text-sm text-gray-500 mb-3">Marque um ou os dois. A mensalidade e o material didático podem ficar em empresas diferentes.</p>
            <div class="flex flex-wrap gap-4 text-sm">
                <?php foreach ($rotulosUso as $codigo => $rotulo): ?>
                <label class="inline-flex items-center gap-2">
                    <input type="checkbox" name="usos[]" value="<?= $esc($codigo) ?>" <?= in_array($codigo, $usosMarcados, true) ? 'checked' : '' ?>>
                    <?= $esc($rotulo) ?>
                </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <fieldset>
            <legend class="text-sm font-semibold text-gray-900 mb-3">Empresa</legend>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <label class="block text-sm"><span class="font-medium text-gray-700">CNPJ *</span>
                    <input name="cnpj" required value="<?= $v('cnpj') ?>" placeholder="00.000.000/0000-00" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm md:col-span-2"><span class="font-medium text-gray-700">Razão social *</span>
                    <input name="nome" required maxlength="200" value="<?= $v('nome') ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm"><span class="font-medium text-gray-700">Nome fantasia</span>
                    <input name="nome_fantasia" maxlength="200" value="<?= $v('nome_fantasia') ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm"><span class="font-medium text-gray-700">Inscrição municipal</span>
                    <input name="inscricao_municipal" value="<?= $v('inscricao_municipal') ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm"><span class="font-medium text-gray-700">Inscrição estadual</span>
                    <input name="inscricao_estadual" value="<?= $v('inscricao_estadual') ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm"><span class="font-medium text-gray-700">Regime tributário</span>
                    <select name="regime_tributario" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                        <option value="">—</option>
                        <?php foreach ($regimes as $cod => $nome): ?>
                        <option value="<?= $cod ?>" <?= ($rascunho['regime_tributario'] ?? '') === (string) $cod ? 'selected' : '' ?>><?= $esc($nome) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="block text-sm"><span class="font-medium text-gray-700">E-mail</span>
                    <input name="email" type="email" value="<?= $v('email') ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm"><span class="font-medium text-gray-700">Telefone</span>
                    <input name="telefone" value="<?= $v('telefone') ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
            </div>
        </fieldset>

        <fieldset>
            <legend class="text-sm font-semibold text-gray-900 mb-3">Endereço</legend>
            <div class="grid grid-cols-1 md:grid-cols-6 gap-4">
                <label class="block text-sm md:col-span-1"><span class="font-medium text-gray-700">CEP</span>
                    <input name="cep" value="<?= $v('cep') ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm md:col-span-4"><span class="font-medium text-gray-700">Logradouro</span>
                    <input name="logradouro" value="<?= $v('logradouro') ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm md:col-span-1"><span class="font-medium text-gray-700">Número</span>
                    <input name="numero" value="<?= $v('numero') ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm md:col-span-2"><span class="font-medium text-gray-700">Complemento</span>
                    <input name="complemento" value="<?= $v('complemento') ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm md:col-span-2"><span class="font-medium text-gray-700">Bairro</span>
                    <input name="bairro" value="<?= $v('bairro') ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm md:col-span-1"><span class="font-medium text-gray-700">Município</span>
                    <input name="municipio" value="<?= $v('municipio') ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm md:col-span-1"><span class="font-medium text-gray-700">UF</span>
                    <input name="uf" maxlength="2" value="<?= $v('uf') ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white uppercase">
                </label>
            </div>
        </fieldset>

        <fieldset>
            <legend class="text-sm font-semibold text-gray-900 mb-3">Documentos que a escola emite</legend>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                <div>
                    <p class="font-medium text-gray-700 mb-1">NFS-e (mensalidade, serviços)</p>
                    <?php $nfse = $rascunho['nfse_tipo'] ?? 'municipal'; ?>
                    <?php foreach (['municipal' => 'Municipal (prefeitura)', 'nacional' => 'Nacional (padrão nacional)', 'nenhuma' => 'Não emite'] as $valor => $rotulo): ?>
                    <label class="flex items-center gap-2 py-0.5"><input type="radio" name="nfse_tipo" value="<?= $valor ?>" <?= $nfse === $valor ? 'checked' : '' ?>> <?= $esc($rotulo) ?></label>
                    <?php endforeach; ?>
                </div>
                <div>
                    <p class="font-medium text-gray-700 mb-1">Produtos (EducaShop, cantina)</p>
                    <label class="flex items-center gap-2 py-0.5"><input type="checkbox" name="habilita_nfe" value="1" <?= !empty($rascunho['habilita_nfe']) ? 'checked' : '' ?>> NF-e</label>
                    <label class="flex items-center gap-2 py-0.5"><input type="checkbox" name="habilita_nfce" value="1" <?= !empty($rascunho['habilita_nfce']) ? 'checked' : '' ?>> NFC-e</label>
                </div>
            </div>
        </fieldset>

        <fieldset class="rounded-lg border border-purple-200 bg-purple-50/40 p-4">
            <legend class="text-sm font-semibold text-gray-900 px-1">Certificado digital A1</legend>
            <p class="text-sm text-gray-600 mb-3">O arquivo e a senha vão direto para a Focus e não ficam guardados no Educa. Aqui ficam só a impressão digital e a validade.
                Obrigatório no primeiro cadastro; numa atualização, envie só para trocar o certificado.</p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <label class="block text-sm"><span class="font-medium text-gray-700">Arquivo (.pfx ou .p12, até 100 KB)</span>
                    <input name="certificado" type="file" accept=".pfx,.p12,application/x-pkcs12" class="mt-1 w-full text-sm">
                </label>
                <label class="block text-sm"><span class="font-medium text-gray-700">Senha do certificado</span>
                    <input name="senha_certificado" type="password" autocomplete="new-password" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
            </div>
        </fieldset>

        <details class="rounded-lg border border-gray-200 p-4" <?= !empty($rascunho['habilita_nfce']) ? 'open' : '' ?>>
            <summary class="text-sm font-semibold text-gray-900 cursor-pointer">CSC da NFC-e (só para quem emite NFC-e)</summary>
            <p class="text-sm text-gray-600 my-3">Gerado no portal da SEFAZ do estado. Em branco, mantém o que já estiver na Focus.</p>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <label class="block text-sm"><span class="font-medium text-gray-700">ID do token (homologação)</span>
                    <input name="id_token_nfce_homologacao" value="<?= $v('id_token_nfce_homologacao') ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm"><span class="font-medium text-gray-700">CSC (homologação)</span>
                    <input name="csc_nfce_homologacao" type="password" autocomplete="new-password" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm"><span class="font-medium text-gray-700">ID do token (produção)</span>
                    <input name="id_token_nfce_producao" value="<?= $v('id_token_nfce_producao') ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
                <label class="block text-sm"><span class="font-medium text-gray-700">CSC (produção)</span>
                    <input name="csc_nfce_producao" type="password" autocomplete="new-password" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                </label>
            </div>
        </details>
    </div>
</form>

<script>
var instituicaoFiscal = <?= json_encode($instituicao, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
function preencherEmpresa(dados, titulo) {
    var form = document.getElementById('form-configuracao-fiscal');
    form.querySelectorAll('input, select, textarea').forEach(function (el) {
        if (el.type === 'hidden' || el.type === 'file') { return; }
        if (el.type === 'checkbox' || el.type === 'radio') { el.checked = false; }
        else { el.value = ''; }
    });
    Object.keys(dados || {}).forEach(function (campo) {
        if (campo === 'usos') {
            var marcados = Array.isArray(dados.usos) ? dados.usos.map(String) : [];
            form.querySelectorAll('[name="usos[]"]').forEach(function (el) {
                el.checked = marcados.indexOf(el.value) !== -1;
            });
            return;
        }
        var campos = form.querySelectorAll('[name="' + campo + '"]');
        campos.forEach(function (el) {
            if (el.type === 'radio') { el.checked = el.value === String(dados[campo]); }
            else if (el.type === 'checkbox') { el.checked = dados[campo] === '1' || dados[campo] === 1 || dados[campo] === true; }
            else { el.value = dados[campo] == null ? '' : dados[campo]; }
        });
    });
    document.getElementById('titulo-form').textContent = titulo;
    form.scrollIntoView({behavior: 'smooth'});
}
document.querySelectorAll('.js-editar-empresa').forEach(function (botao) {
    botao.addEventListener('click', function () {
        var dados = JSON.parse(botao.getAttribute('data-empresa') || '{}');
        preencherEmpresa(dados, 'Atualizar ' + (dados.nome || 'empresa'));
    });
});
var nova = document.getElementById('js-nova-empresa');
if (nova) {
    nova.addEventListener('click', function () {
        preencherEmpresa({}, 'Cadastrar outra empresa');
    });
}
var copiar = document.getElementById('js-copiar-unidade');
if (copiar) {
    copiar.addEventListener('click', function () {
        var form = document.getElementById('form-configuracao-fiscal');
        Object.keys(instituicaoFiscal || {}).forEach(function (campo) {
            var el = form.querySelector('[name="' + campo + '"]');
            if (el && el.type !== 'checkbox' && el.type !== 'radio') {
                el.value = instituicaoFiscal[campo] == null ? '' : instituicaoFiscal[campo];
            }
        });
    });
}
</script>
