<?php
/**
 * Offcanvas "Termo de responsabilidade" (GET -> PDF em nova aba).
 * Leva os filtros da lista (ou o id do bem) como campos escondidos.
 *
 * Variáveis: $termo_query (array) filtros ou ['id' => X]; $termo_responsavel (string)
 */
require_once __DIR__ . '/_funcoes.php';

$termoQuery = array_filter($termo_query ?? [], static fn ($v) => $v !== '' && $v !== null && $v !== 0);
$termoResp = (string) ($termo_responsavel ?? '');

almox_drawer('termo', 'Termo de responsabilidade', patri_url('/termo'), '', function () use ($termoQuery, $termoResp) {
    foreach ($termoQuery as $k => $v) {
        echo '<input type="hidden" name="' . almox_h($k) . '" value="' . almox_h((string) $v) . '">';
    }
    ?>
    <p class="md:col-span-2 text-sm text-gray-600">
        O termo lista <?= isset($termoQuery['id']) ? 'este bem' : 'os bens da lista atual (com os filtros aplicados)' ?>
        e traz o espaço para a assinatura do responsável. Ele abre em PDF numa nova aba.
    </p>
    <?php
    almox_campo('Responsável', 'termo_responsavel', ['obrigatorio' => true, 'id' => 'termo_resp', 'span' => 'full', 'valor' => $termoResp]);
    almox_campo('CPF / matrícula', 'termo_documento', ['id' => 'termo_doc']);
    almox_campo('Cargo / função', 'termo_cargo', ['id' => 'termo_cargo', 'placeholder' => 'Ex.: Professora, Coordenador']);
}, ['submit' => 'Gerar PDF', 'metodo' => 'get', 'max_w' => 'max-w-lg', 'form_attrs' => 'target="_blank"']);
