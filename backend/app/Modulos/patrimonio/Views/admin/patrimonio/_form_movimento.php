<?php
/**
 * Offcanvas de movimentação do bem. Abrir com patri_registro_movimento($bem, $tipo).
 */
require_once __DIR__ . '/_funcoes.php';

if (!empty($GLOBALS['patri_form_movimento'])) {
    return;
}
$GLOBALS['patri_form_movimento'] = true;

$varias = !empty($unidade_varias);
$opDestino = almox_opcoes($ambientes_destino ?? [], 'nome', 'Mantém o ambiente atual', static function (array $a) use ($varias): string {
    return $a['nome'] . (!empty($a['bloco']) ? ' · ' . $a['bloco'] : '') . ($varias ? ' — ' . almox_unidade($a['unidade_id'] ?? null) : '');
});

almox_drawer('movimento', 'Movimentar bem', patri_url('/movimentacoes'), (string) ($csrf_token ?? ''), function () use ($opDestino, $varias) {
    ?>
    <input type="hidden" name="asset_id" value="">
    <input type="hidden" name="tipo" value="transferencia">
    <div class="md:col-span-2 rounded-lg bg-gray-50 border border-gray-200 px-4 py-3">
        <input name="bem_rotulo" readonly tabindex="-1" class="w-full bg-transparent text-sm font-semibold text-gray-900 border-0 p-0 focus:ring-0" aria-label="Bem">
        <input name="local_atual" readonly tabindex="-1" class="w-full bg-transparent text-xs text-gray-500 border-0 p-0 focus:ring-0" aria-label="Local atual">
    </div>
    <div data-almox-tipos="transferencia,devolucao,manutencao_retorno" class="md:col-span-2">
        <label for="mov_destino" class="block text-sm font-medium text-gray-700 mb-1">
            <span data-almox-rotulo-tipo='{"transferencia":"Novo ambiente","devolucao":"Ambiente onde o bem volta a ficar","manutencao_retorno":"Ambiente onde o bem volta a ficar"}'>Novo ambiente</span>
        </label>
        <select id="mov_destino" name="location_destino_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-purple-500">
            <?php foreach ($opDestino as $v => $r): ?>
                <option value="<?= almox_h($v) ?>"><?= almox_h($r) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($varias): ?>
            <p class="text-xs text-gray-500 mt-1">Ambiente de outra unidade transfere o bem para ela (fica no histórico).</p>
        <?php endif; ?>
    </div>
    <div data-almox-tipos="transferencia,emprestimo,devolucao" class="md:col-span-2">
        <label for="mov_resp" class="block text-sm font-medium text-gray-700 mb-1">
            <span data-almox-rotulo-tipo='{"transferencia":"Novo responsável","emprestimo":"Emprestado para *","devolucao":"Responsável depois da devolução"}'>Novo responsável</span>
        </label>
        <input id="mov_resp" name="responsavel_destino" maxlength="160" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500" placeholder="Nome de quem responde pelo bem">
        <p class="text-xs text-gray-500 mt-1" data-almox-tipos="transferencia">Deixe em branco para manter o responsável atual.</p>
    </div>
    <div class="md:col-span-2">
        <label for="mov_motivo" class="block text-sm font-medium text-gray-700 mb-1">
            <span data-almox-rotulo-tipo='{"baixa":"Motivo da baixa *","emprestimo":"Finalidade / previsão de devolução","manutencao_envio":"Defeito / empresa de manutenção"}'>Motivo / observação</span>
        </label>
        <input id="mov_motivo" name="motivo" maxlength="255" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
        <p class="text-xs text-red-600 mt-1" data-almox-tipos="baixa">A baixa tira o bem do patrimônio ativo. Ex.: inservível, furto (com B.O.), doação, leilão.</p>
    </div>
    <?php
    almox_campo('Documento / nº do processo', 'documento', ['id' => 'mov_doc', 'span' => 'full', 'placeholder' => 'Ex.: OS 123, B.O. 4567, ofício']);
}, ['submit' => 'Registrar', 'form_attrs' => 'data-almox-tipo-campo="tipo"']);
