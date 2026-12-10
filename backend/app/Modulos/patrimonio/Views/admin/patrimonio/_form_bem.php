<?php
/**
 * Offcanvas de cadastro/edição do bem.
 * Novo: almox_abrir('bemForm', patri_url('/bens/salvar'), 'Novo bem', ['modo' => 'novo', ...])
 * Editar: ['modo' => 'editar', ...] — local, responsável e situação mudam por movimentação.
 */
require_once __DIR__ . '/_funcoes.php';

use App\Modulos\Patrimonio\Models\PatrimonioModel;

if (!empty($GLOBALS['patri_form_bem'])) {
    return;
}
$GLOBALS['patri_form_bem'] = true;

$varias = !empty($unidade_varias);
$opCategorias = almox_opcoes($categorias ?? [], 'nome', 'Sem categoria');
$opAmbientes = almox_opcoes($ambientes ?? [], 'nome', 'Sem ambiente (guardado / a definir)', static function (array $a) use ($varias): string {
    return $a['nome'] . (!empty($a['bloco']) ? ' · ' . $a['bloco'] : '') . ($varias ? ' — ' . almox_unidade($a['unidade_id'] ?? null) : '');
});
$opFornecedores = almox_opcoes($fornecedores ?? [], 'nome', 'Não informado');
$opUnidades = ['' => 'Selecione a unidade…'];
foreach ($unidade_opcoes ?? [] as $u) {
    $opUnidades[(string) $u['id']] = $u['nome'];
}
$proximo = (string) ($proximo_numero ?? '');

almox_drawer('bem', 'Novo bem', patri_url('/bens/salvar'), (string) ($csrf_token ?? ''), function () use ($opCategorias, $opAmbientes, $opFornecedores, $opUnidades, $varias, $proximo) {
    ?>
    <input type="hidden" name="modo" value="novo">
    <?php
    almox_campo('Nº de patrimônio', 'numero_patrimonio', ['id' => 'bem_numero', 'placeholder' => $proximo !== '' ? 'Automático: ' . $proximo : '',
        'ajuda' => 'Em branco, o sistema usa o próximo número.']);
    almox_campo('Categoria', 'categoria_id', ['tipo' => 'select', 'id' => 'bem_categoria', 'opcoes' => $opCategorias]);
    almox_campo('Descrição', 'descricao', ['obrigatorio' => true, 'id' => 'bem_descricao', 'span' => 'full', 'placeholder' => 'Ex.: Projetor multimídia 3500 lumens']);
    almox_campo('Marca', 'marca', ['id' => 'bem_marca']);
    almox_campo('Modelo', 'modelo', ['id' => 'bem_modelo']);
    almox_campo('Nº de série', 'numero_serie', ['id' => 'bem_serie']);
    almox_campo('Origem', 'origem', ['tipo' => 'select', 'id' => 'bem_origem', 'opcoes' => PatrimonioModel::ORIGENS]);
    ?>
    <div data-almox-tipos="novo" class="md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-5 rounded-lg border border-gray-200 p-4">
        <p class="md:col-span-2 text-xs font-semibold uppercase tracking-wider text-gray-500">Onde fica</p>
        <?php
        almox_campo('Ambiente', 'location_id', ['tipo' => 'select', 'id' => 'bem_ambiente', 'span' => $varias ? 'half' : 'full', 'opcoes' => $opAmbientes]);
        if ($varias) {
            almox_campo('Unidade (se sem ambiente)', 'unidade_id', ['tipo' => 'select', 'id' => 'bem_unidade', 'opcoes' => $opUnidades,
                'ajuda' => 'Com ambiente, vale a unidade do ambiente.']);
        }
        almox_campo('Responsável', 'responsavel_nome', ['id' => 'bem_resp', 'span' => 'full', 'placeholder' => 'Quem responde pelo bem']);
        ?>
    </div>
    <p data-almox-tipos="editar" class="md:col-span-2 text-xs text-gray-500 rounded-lg bg-gray-50 border border-gray-200 px-4 py-3">
        <i class="fa-solid fa-circle-info mr-1"></i> Para mudar ambiente, responsável ou situação, use <b>Ações › Transferir / Emprestar / Manutenção</b>. Assim a mudança fica no histórico.
    </p>
    <div class="md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-5 rounded-lg border border-gray-200 p-4">
        <p class="md:col-span-2 text-xs font-semibold uppercase tracking-wider text-gray-500">Aquisição e depreciação</p>
        <?php
        almox_campo('Data de aquisição', 'data_aquisicao', ['tipo' => 'date', 'id' => 'bem_data']);
        almox_campo('Valor de aquisição (R$)', 'valor_aquisicao', ['tipo' => 'number', 'id' => 'bem_valor', 'attrs' => 'step="0.01" min="0"']);
        almox_campo('Nota fiscal', 'nota_fiscal', ['id' => 'bem_nf']);
        almox_campo('Fornecedor', 'fornecedor_id', ['tipo' => 'select', 'id' => 'bem_fornecedor', 'opcoes' => $opFornecedores]);
        almox_campo('Vida útil (meses)', 'vida_util_meses', ['tipo' => 'number', 'id' => 'bem_vida', 'valor' => '60', 'attrs' => 'min="1" max="600"',
            'ajuda' => 'Referência: móveis 120, computadores 60, veículos 60.']);
        almox_campo('Garantia até', 'garantia_ate', ['tipo' => 'date', 'id' => 'bem_garantia']);
        ?>
    </div>
    <?php
    almox_campo('Observações', 'observacoes', ['tipo' => 'textarea', 'id' => 'bem_obs', 'span' => 'full', 'rows' => 2]);
    ?>
    <label data-almox-tipos="novo" class="md:col-span-2 inline-flex items-center gap-2 text-sm text-gray-700">
        <input type="checkbox" name="abrir_ficha" value="1" class="rounded border-gray-300"> Abrir a ficha depois de salvar (para imprimir a etiqueta)
    </label>
    <?php
}, ['form_attrs' => 'data-almox-tipo-campo="modo"']);
