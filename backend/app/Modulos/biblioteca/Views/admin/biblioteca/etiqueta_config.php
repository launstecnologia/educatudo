<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$page_header_title = 'Etiqueta';
$page_header_subtitle = 'A folha de teste mostra as 14 posições e uma régua de 10 mm para calibrar a impressora.';
$page_header_icon = 'fa-solid fa-tag';
include __DIR__ . '/_cabecalho.php';
$c = $config ?? [];
?>
<?php if (empty($pronta)): ?>
    <div class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">Rode as migrations da biblioteca no Master para gravar esta configuração.</div>
<?php endif; ?>
<form method="post" enctype="multipart/form-data" action="<?= biblioteca_h($base . '/admin/biblioteca/configuracoes/etiqueta') ?>" class="bg-white rounded-xl shadow-lg p-6 w-full grid grid-cols-1 md:grid-cols-2 gap-6">
    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
    <div>
        <label class="block text-sm font-medium mb-1">Modelo da folha</label>
        <select name="modelo_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
            <?php foreach ($modelos ?? [] as $modelo): ?>
                <option value="<?= (int) $modelo['id'] ?>" <?= (int) ($c['modelo_id'] ?? 0) === (int) $modelo['id'] ? 'selected' : '' ?>><?= biblioteca_h($modelo['nome']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Largura da lombada (mm)</label>
        <input type="number" step="0.1" min="20" max="40" name="largura_lombada_mm" value="<?= biblioteca_h((string) ($c['largura_lombada_mm'] ?? 30)) ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Nome da escola na etiqueta</label>
        <input name="nome_escola" value="<?= biblioteca_h($c['nome_escola'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Nome da biblioteca na etiqueta</label>
        <input name="nome_biblioteca" value="<?= biblioteca_h($c['nome_biblioteca'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Ajuste horizontal (mm)</label>
        <input type="number" step="0.1" min="-10" max="10" name="ajuste_x_mm" value="<?= biblioteca_h((string) ($c['ajuste_x_mm'] ?? 0)) ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Ajuste vertical (mm)</label>
        <input type="number" step="0.1" min="-10" max="10" name="ajuste_y_mm" value="<?= biblioteca_h((string) ($c['ajuste_y_mm'] ?? 0)) ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
    </div>
    <div class="md:col-span-2">
        <label class="block text-sm font-medium mb-1">Logo (PNG, JPG, WebP ou SVG, até 2 MB)</label>
        <input type="file" name="logo" accept="image/png,image/jpeg,image/webp,image/svg+xml" class="w-full">
    </div>
    <?php foreach ([
        'mostrar_nome_escola' => 'Mostrar nome da escola',
        'mostrar_nome_biblioteca' => 'Mostrar nome da biblioteca',
        'mostrar_logo' => 'Mostrar logo',
        'mostrar_faixa_cor' => 'Mostrar faixa de cor',
        'imprimir_nome_cor' => 'Imprimir o nome da cor na lombada',
    ] as $campo => $rotulo): ?>
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="<?= $campo ?>" value="1" <?= (int) ($c[$campo] ?? 0) === 1 ? 'checked' : '' ?>>
            <?= biblioteca_h($rotulo) ?>
        </label>
    <?php endforeach; ?>
    <div class="md:col-span-2 flex flex-wrap gap-2 justify-end">
        <a class="rounded-lg border px-4 py-2 text-sm" target="_blank" href="<?= biblioteca_h($base . '/admin/biblioteca/etiquetas/teste') ?>">Imprimir folha de teste</a>
        <button class="btn-primary-custom rounded-lg px-4 py-2" type="submit">Salvar</button>
    </div>
</form>
