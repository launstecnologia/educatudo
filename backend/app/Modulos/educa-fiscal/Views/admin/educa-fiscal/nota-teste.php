<?php
$esc = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$empresas = is_array($empresas ?? null) ? $empresas : [];
$notas = is_array($notas ?? null) ? $notas : [];
$form = is_array($form ?? null) ? $form : [];
$flash = is_array($flash ?? null) ? $flash : null;
$csrf_token = (string) ($csrf_token ?? '');
$v = static fn (string $campo, string $padrao = ''): string => htmlspecialchars((string) (($form[$campo] ?? '') !== '' ? $form[$campo] : $padrao), ENT_QUOTES, 'UTF-8');
$rotulos = [
    'na_fila' => 'Na fila', 'transmitindo' => 'Transmitindo', 'processando' => 'Processando',
    'desconhecido' => 'Sem resposta', 'autorizado' => 'Autorizada', 'rejeitado' => 'Rejeitada',
    'cancelamento_pendente' => 'Cancelando', 'cancelado' => 'Cancelada',
];
$classes = ['autorizado' => 'bg-green-100 text-green-800', 'rejeitado' => 'bg-red-100 text-red-800'];
$input = 'w-full rounded-lg border border-gray-300 px-3 py-2 text-sm';

$page_header_title = 'Nota de teste (homologação)';
$page_header_subtitle = 'Emite uma NFS-e no ambiente de homologação da Focus, no formato do cadastro da empresa (municipal ou nacional). Não tem valor fiscal.';
$cenarios = is_array($cenarios ?? null) ? $cenarios : [];
$page_header_icon = 'fa-solid fa-flask';
$page_header_actions = '<a href="' . URL . '/admin/educa-fiscal" class="px-4 py-2 rounded-lg text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Voltar à central</a>';
include __DIR__ . '/../../../../../Views/admin/_partials/page_header_list.php';
?>

<?php if ($flash !== null && !empty($flash['message'])): ?>
<?php $tipo = (string) ($flash['type'] ?? 'info'); ?>
<div class="mb-6 rounded-lg px-4 py-3 text-sm border <?= $tipo === 'error' ? 'bg-red-50 text-red-800 border-red-200' : 'bg-green-50 text-green-800 border-green-200' ?>">
    <?= $esc($flash['message']) ?>
</div>
<?php endif; ?>

<?php if ($empresas === []): ?>
<div class="mb-6 rounded-lg px-4 py-3 text-sm bg-amber-50 text-amber-900 border border-amber-200">
    Nenhuma empresa com token de homologação. Cadastre a empresa em
    <a class="underline" href="<?= URL ?>/admin/educa-fiscal/configurar">Configuração e certificado</a>.
</div>
<?php else: ?>
<form method="post" action="<?= URL ?>/admin/educa-fiscal/nota-teste" class="rounded-xl border border-gray-200 bg-white shadow-sm p-5 mb-8 space-y-5">
    <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <label class="block text-sm">
            <span class="text-gray-700 font-medium">Empresa (prestador)</span>
            <select name="empresa_id" id="nota-teste-empresa" class="<?= $input ?> mt-1">
                <?php foreach ($empresas as $e): ?>
                <option value="<?= (int) $e['id'] ?>" data-cenario="<?= $esc($cenarios[(int) $e['id']] ?? '') ?>" <?= (string) ($form['empresa_id'] ?? '') === (string) $e['id'] ? 'selected' : '' ?>><?= $esc($e['razao_social']) ?> — <?= $esc($e['cnpj']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="block text-sm">
            <span class="text-gray-700 font-medium">Código IBGE do município do prestador</span>
            <input name="codigo_municipio" value="<?= $v('codigo_municipio') ?>" class="<?= $input ?> mt-1" inputmode="numeric" maxlength="7" placeholder="7 dígitos, ex.: 3550308 (São Paulo)" required>
        </label>
        <label class="block text-sm" data-formato="C">
            <span class="text-gray-700 font-medium">Código de tributação nacional do serviço</span>
            <input name="codigo_tributacao_nacional_iss" value="<?= $v('codigo_tributacao_nacional_iss') ?>" class="<?= $input ?> mt-1" inputmode="numeric" maxlength="6" placeholder="6 dígitos, ex.: 010101 (desenvolvimento de sistemas)">
            <span class="text-xs text-gray-500">O mesmo item da lista de serviços que o contador usa nas notas da empresa.</span>
        </label>
        <label class="block text-sm" data-formato="A">
            <span class="text-gray-700 font-medium">Código do serviço na prefeitura</span>
            <input name="codigo_servico_municipal" value="<?= $v('codigo_servico_municipal') ?>" class="<?= $input ?> mt-1" maxlength="10" placeholder="Em São Paulo, 5 dígitos (o mesmo das notas da Paulistana)">
            <span class="text-xs text-gray-500">O código que aparece nas notas que a empresa já emite pela prefeitura.</span>
        </label>
        <label class="block text-sm" data-formato="A">
            <span class="text-gray-700 font-medium">Alíquota do ISS (%) — opcional</span>
            <input name="aliquota_iss" value="<?= $v('aliquota_iss') ?>" class="<?= $input ?> mt-1" placeholder="ex.: 2,00 (em branco, a prefeitura calcula)">
        </label>
        <label class="block text-sm">
            <span class="text-gray-700 font-medium">Valor (R$)</span>
            <input name="valor" value="<?= $v('valor', '1,00') ?>" class="<?= $input ?> mt-1" required>
        </label>
        <label class="block text-sm">
            <span class="text-gray-700 font-medium">CPF ou CNPJ do tomador</span>
            <input name="documento_tomador" value="<?= $v('documento_tomador') ?>" class="<?= $input ?> mt-1" inputmode="numeric" required>
        </label>
        <label class="block text-sm">
            <span class="text-gray-700 font-medium">Nome do tomador</span>
            <input name="nome_tomador" value="<?= $v('nome_tomador') ?>" class="<?= $input ?> mt-1" required>
        </label>
        <label class="block text-sm">
            <span class="text-gray-700 font-medium">E-mail do tomador (opcional)</span>
            <input type="email" name="email_tomador" value="<?= $v('email_tomador') ?>" class="<?= $input ?> mt-1">
        </label>
        <label class="block text-sm">
            <span class="text-gray-700 font-medium">Descrição do serviço</span>
            <input name="descricao" value="<?= $v('descricao', 'Nota de teste em homologação.') ?>" class="<?= $input ?> mt-1">
        </label>
    </div>

    <p id="nota-teste-formato" class="text-sm text-gray-700"></p>

    <fieldset class="rounded-lg border border-gray-200 p-4" data-formato="A C">
        <legend class="text-sm font-semibold text-gray-900 px-1">Reforma tributária (IBS/CBS)</legend>
        <label class="flex items-start gap-2 text-sm mb-3" data-formato="A">
            <input type="checkbox" name="layout_reforma" value="1" class="mt-1" <?= ($form['layout_reforma'] ?? '') === '1' ? 'checked' : '' ?>>
            <span><span class="font-medium text-gray-900">Enviar os campos da reforma</span>
            <span class="block text-xs text-gray-500">Layout da reforma da prefeitura (em São Paulo, Paulistana versão 2). Exige a classificação tributária, o indicador de operação (cIndOp) e o código NBS; o CST não vai nesse layout. O valor final cobrado e o IPI zero vão sozinhos.</span></span>
        </label>
        <p class="text-xs text-gray-500 mb-3">Obrigatórios no layout novo. Em homologação, 000 e 000001 (tributação integral) servem para o teste; para produção, confirme com o contador.</p>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <label class="block text-sm"><span class="text-gray-700 font-medium">CST do IBS/CBS (3 dígitos)</span>
                <input name="ibs_cbs_situacao_tributaria" value="<?= $v('ibs_cbs_situacao_tributaria', '000') ?>" class="<?= $input ?> mt-1" maxlength="3"></label>
            <label class="block text-sm"><span class="text-gray-700 font-medium">Classificação tributária (cClassTrib, 6 dígitos)</span>
                <input name="ibs_cbs_classificacao_tributaria" value="<?= $v('ibs_cbs_classificacao_tributaria', '000001') ?>" class="<?= $input ?> mt-1" maxlength="6"></label>
            <label class="block text-sm"><span class="text-gray-700 font-medium">Indicador de operação (cIndOp, 6 dígitos)</span>
                <input name="codigo_indicador_operacao" value="<?= $v('codigo_indicador_operacao') ?>" class="<?= $input ?> mt-1" maxlength="6"></label>
        </div>
    </fieldset>

    <details class="text-sm" data-formato="A C">
        <summary class="cursor-pointer font-semibold text-gray-900">Códigos opcionais (só se a Focus pedir)</summary>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-3">
            <label class="block" data-formato="C"><span class="text-gray-700">Código de tributação municipal (3 dígitos)</span>
                <input name="codigo_tributacao_municipal_iss" value="<?= $v('codigo_tributacao_municipal_iss') ?>" class="<?= $input ?> mt-1" maxlength="3"></label>
            <label class="block"><span class="text-gray-700">Código NBS (9 dígitos; obrigatório no layout da reforma da prefeitura)</span>
                <input name="codigo_nbs" value="<?= $v('codigo_nbs') ?>" class="<?= $input ?> mt-1" maxlength="9"></label>
        </div>
    </details>

    <p class="text-xs text-gray-500">Vai para <strong>homologação</strong> (série <?= (int) \App\Modulos\EducaFiscal\Servicos\NotaTesteFiscal::SERIE_TESTE ?>). A integração de produção não é usada nesta tela.</p>
    <button type="submit" class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-semibold">Emitir nota de teste</button>
</form>
<script>
(function () {
    var select = document.getElementById('nota-teste-empresa');
    var aviso = document.getElementById('nota-teste-formato');
    if (!select) { return; }
    var textos = {
        A: 'Formato: NFS-e municipal (sistema da prefeitura, ex.: NFS-e Paulistana).',
        C: 'Formato: NFS-e nacional (Emissor Nacional).',
        '': 'Esta empresa não tem NFS-e ligada no cadastro da Focus.'
    };
    function aplicar() {
        var cenario = select.options[select.selectedIndex].getAttribute('data-cenario') || '';
        document.querySelectorAll('[data-formato]').forEach(function (el) {
            el.style.display = cenario !== '' && el.getAttribute('data-formato').split(' ').indexOf(cenario) !== -1 ? '' : 'none';
        });
        aviso.textContent = textos[cenario] || '';
    }
    select.addEventListener('change', aplicar);
    aplicar();
})();
</script>
<?php endif; ?>

<div class="rounded-xl border border-gray-200 bg-white shadow-sm overflow-hidden">
    <div class="border-b border-gray-200 bg-gray-50 px-5 py-4">
        <p class="text-sm font-semibold text-gray-900">Últimas notas de teste</p>
    </div>
    <?php if ($notas === []): ?>
    <p class="p-5 text-sm text-gray-500">Nenhuma nota de teste ainda.</p>
    <?php else: ?>
    <ul class="divide-y divide-gray-100">
        <?php foreach ($notas as $n): ?>
        <?php $r = is_array($n['retorno'] ?? null) ? $n['retorno'] : []; $s = (string) $n['situacao']; ?>
        <li class="px-5 py-4 text-sm flex flex-wrap items-start justify-between gap-4">
            <div class="space-y-1 min-w-0">
                <p class="font-medium text-gray-900"><?= $esc($n['referencia']) ?> · R$ <?= $esc($n['total']) ?> · <?= $esc($n['created_at']) ?></p>
                <p>
                    <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold <?= $classes[$s] ?? 'bg-gray-100 text-gray-700' ?>"><?= $esc($rotulos[$s] ?? $s) ?></span>
                    <?php if (!empty($r['numero'])): ?><span class="ml-2 text-gray-700">Número <?= $esc($r['numero']) ?></span><?php endif; ?>
                    <?php if (str_starts_with((string) ($r['url_danfse'] ?? ''), 'https://')): ?><a class="ml-2 text-blue-700 underline" href="<?= $esc($r['url_danfse']) ?>" target="_blank" rel="noopener noreferrer">DANFSe</a><?php endif; ?>
                </p>
                <?php if (!empty($r['mensagem'])): ?><p class="text-red-700"><?= $esc($r['mensagem']) ?></p><?php endif; ?>
                <?php foreach (($r['erros'] ?? []) as $erro): ?>
                <p class="text-red-700"><?= $esc(trim(($erro['codigo'] ?? '') . ' ' . ($erro['mensagem'] ?? ''))) ?><?php if (!empty($erro['correcao'])): ?> <span class="text-gray-600">— <?= $esc($erro['correcao']) ?></span><?php endif; ?></p>
                <?php endforeach; ?>
                <?php if (is_array($n['enviado'] ?? null)): ?>
                <details class="mt-1">
                    <summary class="cursor-pointer text-gray-600">O que o Educa enviou à Focus (JSON)</summary>
                    <pre class="mt-2 max-w-3xl overflow-x-auto rounded bg-gray-50 p-3 text-xs text-gray-800"><?= $esc(json_encode($n['enviado'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre>
                    <p class="text-xs text-gray-500 mt-1">A Focus não devolve o XML de nota recusada; ela monta o XML a partir deste JSON.</p>
                </details>
                <?php endif; ?>
            </div>
            <form method="post" action="<?= URL ?>/admin/educa-fiscal/nota-teste/<?= (int) $n['id'] ?>/consultar">
                <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
                <button type="submit" class="px-3 py-1.5 rounded-lg text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Consultar</button>
            </form>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</div>
