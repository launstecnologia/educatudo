<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$b = $biblioteca ?? [];
$editando = !empty($b['id']);
$page_header_title = $editando ? 'Editar biblioteca' : 'Nova biblioteca';
$page_header_subtitle = 'Unidade, segmentos atendidos e equipe que opera o acervo.';
$page_header_icon = 'fa-solid fa-building-columns';
$page_header_actions = '<a href="' . biblioteca_h($base . '/admin/biblioteca/bibliotecas') . '" class="text-gray-600 hover:text-gray-900">← Voltar</a>';
include __DIR__ . '/_cabecalho.php';
$acao = $editando
    ? $base . '/admin/biblioteca/bibliotecas/' . (int) $b['id'] . '/atualizar'
    : $base . '/admin/biblioteca/bibliotecas/salvar';
$esquemas = ['cdd' => 'CDD', 'cdd_cor' => 'CDD e cor', 'cor' => 'Somente cor', 'cdu' => 'CDU'];
$marcados = $segmentos ?? [];
$equipeMarcada = array_map('intval', $equipe ?? []);
?>
<form method="post" action="<?= biblioteca_h($acao) ?>" class="space-y-6">
    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">1</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Dados</p>
                    <p class="text-sm text-gray-500 mt-0.5">Nome, sede e situação.</p>
                </div>
            </div>
        </div>
        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label class="block text-sm font-medium mb-1" for="nome">Nome</label>
                <input id="nome" name="nome" required maxlength="120" value="<?= biblioteca_h($b['nome'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1" for="unidade_id">Unidade</label>
                <select id="unidade_id" name="unidade_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                    <option value="">Sem unidade (escola inteira)</option>
                    <?php foreach ($unidades as $unidade): ?>
                        <option value="<?= (int) $unidade['id'] ?>" <?= (int) ($b['unidade_id'] ?? 0) === (int) $unidade['id'] ? 'selected' : '' ?>><?= biblioteca_h($unidade['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium mb-1" for="esquema_classificacao">Esquema de classificação</label>
                <select id="esquema_classificacao" name="esquema_classificacao" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                    <?php foreach ($esquemas as $valor => $rotulo): ?>
                        <option value="<?= biblioteca_h($valor) ?>" <?= ($b['esquema_classificacao'] ?? 'cdd') === $valor ? 'selected' : '' ?>><?= biblioteca_h($rotulo) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <label class="flex items-center gap-2 text-sm md:mt-7">
                <input type="checkbox" name="ativo" value="1" <?= $editando && empty($b['ativo']) ? '' : 'checked' ?>> Biblioteca ativa
            </label>
        </div>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">2</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Segmentos</p>
                    <p class="text-sm text-gray-500 mt-0.5">Alunos desses segmentos, na unidade, usam esta biblioteca.</p>
                </div>
            </div>
        </div>
        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-3">
            <?php foreach ($rotulos_segmento as $chave => $rotulo): ?>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="segmentos[]" value="<?= biblioteca_h($chave) ?>" <?= in_array($chave, $marcados, true) ? 'checked' : '' ?>>
                    <?= biblioteca_h($rotulo) ?>
                </label>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">3</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Tombo</p>
                    <p class="text-sm text-gray-500 mt-0.5">Prefixo opcional e próximo número. A numeração automática entra na entrega seguinte.</p>
                </div>
            </div>
        </div>
        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label class="block text-sm font-medium mb-1" for="tombo_prefixo">Prefixo</label>
                <input id="tombo_prefixo" name="tombo_prefixo" maxlength="10" value="<?= biblioteca_h($b['tombo_prefixo'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg" placeholder="MA-">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1" for="tombo_proximo">Próximo número</label>
                <input id="tombo_proximo" name="tombo_proximo" type="number" min="1" max="9999999" value="<?= (int) ($b['tombo_proximo'] ?? 1) ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
            </div>
        </div>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">4</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Equipe</p>
                    <p class="text-sm text-gray-500 mt-0.5">Quem não é direção só vê as bibliotecas marcadas aqui. Com uma biblioteca, isso não restringe ninguém.</p>
                </div>
            </div>
        </div>
        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-3 max-h-72 overflow-y-auto">
            <?php if (empty($usuarios)): ?>
                <p class="text-sm text-gray-500">Nenhum usuário administrativo ativo.</p>
            <?php else: foreach ($usuarios as $usuario): ?>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="usuario_id[]" value="<?= (int) $usuario['id'] ?>" <?= in_array((int) $usuario['id'], $equipeMarcada, true) ? 'checked' : '' ?>>
                    <?= biblioteca_h($usuario['nome']) ?>
                </label>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <div class="flex justify-end">
        <button class="btn-primary-custom px-5 py-2 rounded-lg" type="submit">Salvar</button>
    </div>
</form>
