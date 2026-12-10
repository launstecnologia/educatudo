<?php
require_once __DIR__ . '/_nav.php';

use App\Modulos\Biblioteca\Services\BibliotecaClassificacaoLista;

$base = defined('URL') ? URL : '';
$page_header_title = 'Classificação';
$page_header_subtitle = 'Tabela da biblioteca ativa. O código não precisa ser um CDD válido.';
$page_header_icon = 'fa-solid fa-palette';
$page_header_actions = '';
include __DIR__ . '/_cabecalho.php';

$painel = is_array($painel ?? null) ? $painel : [];
$biblioteca = is_array($painel['biblioteca'] ?? null) ? $painel['biblioteca'] : null;
$itens = is_array($painel['itens'] ?? null) ? $painel['itens'] : [];
$usaCodigo = !empty($painel['usa_codigo']);
$esquemas = ['cdd' => 'CDD', 'cdd_cor' => 'CDD e cor', 'cor' => 'Somente cor', 'cdu' => 'CDU'];
$exemplo = $usaCodigo
    ? '869.93 ; Romance/Conto/Crônica ; Rosa #D86ECC'
    : 'Literatura infantil ; Azul escuro #0048A8';
$ajudaLista = $usaCodigo
    ? 'Uma linha por item: código ; descrição ; cor. A cor pode ser o nome, #RRGGBB ou os dois (Rosa #D86ECC). Se uma linha falhar, nada entra.'
    : 'Uma linha por item: descrição ; cor. A cor pode ser o nome, #RRGGBB ou os dois (Azul escuro #0048A8). Este esquema não usa código. Se uma linha falhar, nada entra.';
$actionSalvar = $base . '/admin/biblioteca/classificacoes/salvar';
$actionOrdenar = $base . '/admin/biblioteca/classificacoes/ordenar';
$actionImportar = $base . '/admin/biblioteca/classificacoes/importar';
$campo = 'w-full px-3 py-2 border border-gray-300 rounded-lg bg-white';
?>
<?php if (empty($tabela_pronta) || empty($painel['ok']) || $biblioteca === null): ?>
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full p-5 text-sm text-gray-700">
        <?= biblioteca_h((string) ($painel['erro'] ?? 'Atualize o banco da escola para usar a classificação.')) ?>
    </div>
<?php else: ?>
<div class="space-y-6">
    <form method="post" action="<?= biblioteca_h($actionSalvar) ?>" class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token ?? '') ?>">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">1</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Tabela de <?= biblioteca_h($biblioteca['nome'] ?? 'Biblioteca') ?></p>
                    <p class="text-sm text-gray-500 mt-0.5">Esquema <?= biblioteca_h($esquemas[$biblioteca['esquema_classificacao'] ?? ''] ?? 'CDD') ?>. Inativa some do cadastro da obra e continua nas obras que já a usam. Salve a tabela antes de mudar a ordem.</p>
                </div>
            </div>
            <button type="submit" class="btn-primary-custom rounded-lg px-4 py-2 text-sm">Salvar tabela</button>
        </div>
        <div class="overflow-x-auto p-5">
            <table class="min-w-full text-sm">
                <thead class="bg-white text-left text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Ordem</th>
                        <?php if ($usaCodigo): ?><th class="px-4 py-3">Código</th><?php endif; ?>
                        <th class="px-4 py-3">Descrição</th>
                        <th class="px-4 py-3">Cor</th>
                        <th class="px-4 py-3">Hex</th>
                        <th class="px-4 py-3">Situação</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $linhas = $itens;
                $linhas[] = ['id' => 0, 'codigo' => '', 'descricao' => '', 'cor_nome' => '', 'cor_hex' => '', 'ativo' => 1];
                $ultima = count($itens) - 1;
                foreach ($linhas as $indice => $item):
                    $nova = (int) ($item['id'] ?? 0) <= 0;
                    $hex = strtoupper(trim((string) ($item['cor_hex'] ?? '')));
                    $hexValido = preg_match('/^#[0-9A-F]{6}$/', $hex) === 1;
                ?>
                    <tr class="border-t border-gray-100">
                        <td class="px-4 py-3 whitespace-nowrap">
                            <input type="hidden" name="id[]" value="<?= (int) ($item['id'] ?? 0) ?>">
                            <?php if (!$nova): ?>
                                <button type="submit" formaction="<?= biblioteca_h($actionOrdenar) ?>" name="mover" value="subir:<?= (int) $item['id'] ?>" class="rounded border border-gray-300 px-2 py-1 text-gray-600" title="Subir" aria-label="Subir classificação" <?= $indice === 0 ? 'disabled' : '' ?>>
                                    <i class="fa-solid fa-arrow-up" aria-hidden="true"></i>
                                </button>
                                <button type="submit" formaction="<?= biblioteca_h($actionOrdenar) ?>" name="mover" value="descer:<?= (int) $item['id'] ?>" class="rounded border border-gray-300 px-2 py-1 text-gray-600" title="Descer" aria-label="Descer classificação" <?= $indice === $ultima ? 'disabled' : '' ?>>
                                    <i class="fa-solid fa-arrow-down" aria-hidden="true"></i>
                                </button>
                            <?php else: ?>
                                <span class="text-gray-400">Nova</span>
                            <?php endif; ?>
                        </td>
                        <?php if ($usaCodigo): ?>
                            <td class="px-4 py-3"><input name="codigo[]" value="<?= biblioteca_h($item['codigo'] ?? '') ?>" maxlength="20" class="<?= $campo ?>" placeholder="869.93"></td>
                        <?php endif; ?>
                        <td class="px-4 py-3"><input name="descricao[]" value="<?= biblioteca_h($item['descricao'] ?? '') ?>" maxlength="160" class="<?= $campo ?> min-w-48" placeholder="Descrição"></td>
                        <td class="px-4 py-3"><input name="cor_nome[]" value="<?= biblioteca_h($item['cor_nome'] ?? '') ?>" maxlength="30" class="<?= $campo ?>" style="min-width:8rem" placeholder="Rosa"></td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <input name="cor_hex[]" value="<?= biblioteca_h($hexValido ? $hex : '') ?>" maxlength="7" pattern="#[0-9A-Fa-f]{6}" class="<?= $campo ?> w-28" placeholder="#E85A9B" data-cor-hex>
                                <input type="color" value="<?= biblioteca_h($hexValido ? $hex : '#D1D5DB') ?>" class="h-10 w-10 cursor-pointer rounded border border-gray-300 bg-white p-1" aria-label="Escolher a cor" data-cor-seletor>
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <select name="ativo[]" class="<?= $campo ?>">
                                <option value="1" <?= (int) ($item['ativo'] ?? 1) === 1 ? 'selected' : '' ?>>Ativa</option>
                                <option value="0" <?= (int) ($item['ativo'] ?? 1) === 0 ? 'selected' : '' ?>>Inativa</option>
                            </select>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </form>

    <form method="post" action="<?= biblioteca_h($actionImportar) ?>" class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token ?? '') ?>">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">2</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Colar lista</p>
                    <p class="text-sm text-gray-500 mt-0.5"><?= biblioteca_h($ajudaLista) ?> As linhas entram no fim da tabela.</p>
                </div>
            </div>
            <button type="submit" class="btn-primary-custom rounded-lg px-4 py-2 text-sm">Importar</button>
        </div>
        <div class="p-5">
            <label class="block text-sm font-medium mb-1" for="lista">Lista</label>
            <textarea id="lista" name="lista" rows="8" class="w-full px-4 py-2 border border-gray-300 rounded-lg" placeholder="<?= biblioteca_h($exemplo) ?>"></textarea>
        </div>
    </form>
</div>
<script>
document.querySelectorAll('[data-cor-seletor]').forEach(function (seletor) {
    seletor.addEventListener('input', function () {
        var campo = seletor.parentElement.querySelector('[data-cor-hex]');
        if (campo) {
            campo.value = String(seletor.value || '').toUpperCase();
        }
    });
});
</script>
<?php endif; ?>
