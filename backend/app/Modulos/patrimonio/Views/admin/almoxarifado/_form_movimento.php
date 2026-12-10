<?php
/**
 * Offcanvas "Registrar movimentação". Abrir com:
 *   almox_abrir('movimentoForm', almox_url('/movimentacoes'), 'Entrada', ['tipo' => 'entrada'])
 */
require_once __DIR__ . '/_funcoes.php';

if (!empty($GLOBALS['almox_form_movimento'])) {
    return;
}
$GLOBALS['almox_form_movimento'] = true;

$rotuloDeposito = static function (array $w) use ($unidade_varias): string {
    return $w['nome'] . (!empty($unidade_varias) ? ' — ' . almox_unidade($w['unidade_id'] ?? null) : '');
};
$opItens = almox_opcoes($itens_ativos ?? [], 'descricao', 'Selecione o item…', static fn ($i) => $i['codigo'] . ' — ' . $i['descricao'] . ' (' . $i['unidade_medida'] . ')');
$opDepositos = almox_opcoes($depositos_ativos ?? [], 'nome', 'Selecione o depósito…', $rotuloDeposito);
$opDestino = almox_opcoes($depositos_destino ?? [], 'nome', 'Selecione o destino…', $rotuloDeposito);
$opFornecedores = almox_opcoes($fornecedores_ativos ?? [], 'nome', 'Sem fornecedor');
$opTurmas = almox_opcoes($turmas ?? [], 'nome', 'Nenhuma');

almox_drawer('movimento', 'Registrar movimentação', almox_url('/movimentacoes'), (string) ($csrf_token ?? ''), function () use ($opItens, $opDepositos, $opDestino, $opFornecedores, $opTurmas) {
    almox_campo('Tipo', 'tipo', ['tipo' => 'select', 'obrigatorio' => true, 'id' => 'mov_tipo', 'span' => 'full',
        'opcoes' => \App\Modulos\Patrimonio\Models\AlmoxarifadoModel::TIPOS_MOVIMENTO]);
    almox_campo('Item', 'item_id', ['tipo' => 'select', 'obrigatorio' => true, 'id' => 'mov_item', 'span' => 'full', 'opcoes' => $opItens]);
    almox_campo('Depósito', 'warehouse_id', ['tipo' => 'select', 'obrigatorio' => true, 'id' => 'mov_deposito', 'opcoes' => $opDepositos]);
    ?>
    <div>
        <label for="mov_qtd" class="block text-sm font-medium text-gray-700 mb-1">
            <span data-almox-rotulo-tipo='{"entrada":"Quantidade recebida","saida":"Quantidade","transferencia":"Quantidade a transferir","ajuste":"Saldo contado no depósito","baixa":"Quantidade perdida/vencida"}'>Quantidade</span> *
        </label>
        <input id="mov_qtd" type="number" name="quantidade" step="0.001" min="0" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent">
        <p class="text-xs text-gray-500 mt-1 hidden" data-almox-tipos="ajuste">O sistema calcula a diferença e lança um ajuste para mais ou para menos.</p>
    </div>
    <div data-almox-tipos="transferencia" class="md:col-span-2">
        <?php almox_campo('Depósito de destino', 'warehouse_destino_id', ['tipo' => 'select', 'obrigatorio' => true, 'id' => 'mov_destino', 'opcoes' => $opDestino,
            'ajuda' => 'Pode ser de outra unidade. Lote e validade são mantidos no destino.']); ?>
    </div>
    <div data-almox-tipos="entrada" class="md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-5">
        <?php
        almox_campo('Custo unitário (R$)', 'custo_unitario', ['tipo' => 'number', 'id' => 'mov_custo', 'attrs' => 'step="0.0001" min="0"']);
        almox_campo('Nota fiscal / documento', 'documento', ['id' => 'mov_doc']);
        almox_campo('Lote', 'lote', ['id' => 'mov_lote']);
        almox_campo('Validade', 'validade', ['tipo' => 'date', 'id' => 'mov_validade']);
        almox_campo('Fornecedor', 'fornecedor_id', ['tipo' => 'select', 'id' => 'mov_fornecedor', 'span' => 'full', 'opcoes' => $opFornecedores]);
        ?>
    </div>
    <div data-almox-tipos="saida" class="md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-5">
        <?php
        almox_campo('Setor / projeto', 'setor', ['id' => 'mov_setor', 'placeholder' => 'Ex.: Cozinha, Secretaria']);
        almox_campo('Turma', 'turma_id', ['tipo' => 'select', 'id' => 'mov_turma', 'opcoes' => $opTurmas]);
        ?>
    </div>
    <?php
    almox_campo('Motivo / observação', 'motivo', ['id' => 'mov_motivo', 'span' => 'full',
        'ajuda' => 'Obrigatório em saída, ajuste e baixa.']);
}, ['submit' => 'Registrar', 'form_attrs' => 'data-almox-tipo-campo="tipo"']);
