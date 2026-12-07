<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$page_header_title = (string) ($leitor['nome'] ?? 'Leitor');
$page_header_subtitle = \App\Modulos\Biblioteca\Services\BibliotecaRegras::rotulo((string) ($leitor['tipo_referencia'] ?? ''))
    . ' · ' . trim((string) (($leitor['ra'] ?? $leitor['codigo_prof'] ?? '') . ' ' . ($leitor['turma_nome'] ?? '') . ' ' . ($leitor['ano_letivo'] ?? '')));
$page_header_icon = 'fa-solid fa-user';
include __DIR__ . '/_cabecalho.php';
?>
<form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/leitores/' . (int) $leitor['id'] . '/atualizar') ?>" class="bg-white rounded-xl shadow-sm p-4 mb-6 flex items-center gap-3">
    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
    <input type="hidden" name="ativo" value="0">
    <label class="text-sm flex items-center gap-2"><input type="checkbox" name="ativo" value="1" <?= (int) $leitor['ativo'] === 1 ? 'checked' : '' ?>> Leitor ativo</label>
    <button class="px-3 py-1 border rounded-lg text-sm" type="submit">Salvar</button>
    <span class="text-xs text-gray-500">Id do leitor: <?= (int) $leitor['id'] ?></span>
    <?php if (!empty($bloqueio)): ?><span class="text-sm text-red-700"><?= biblioteca_h($bloqueio) ?></span><?php endif; ?>
</form>
<?php if (!empty($bloqueio)): ?>
<form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/leitores/' . (int) $leitor['id'] . '/liberar-bloqueio') ?>" class="bg-white rounded-xl shadow-lg p-5 mb-6 grid grid-cols-1 md:grid-cols-3 gap-3">
    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
    <input name="justificativa" required minlength="5" placeholder="Justificativa" class="px-3 py-2 border border-gray-300 rounded-lg">
    <select name="modo" class="px-3 py-2 border border-gray-300 rounded-lg bg-white">
        <option value="hoje">Somente hoje</option>
        <option value="ate">Até a data</option>
    </select>
    <input type="date" name="valida_ate" class="px-3 py-2 border border-gray-300 rounded-lg">
    <button class="btn-primary-custom rounded-lg px-4 py-2" type="submit">Liberar bloqueio</button>
</form>
<?php endif; ?>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <div class="bg-white rounded-xl shadow-lg overflow-x-auto">
        <h3 class="px-4 py-3 font-semibold border-b">Empréstimos</h3>
        <table class="min-w-full text-sm">
            <tbody>
            <?php if (empty($emprestimos)): ?>
                <tr><td class="px-4 py-6 text-gray-500">Sem movimentação.</td></tr>
            <?php else: foreach ($emprestimos as $linha): ?>
                <tr class="border-t border-gray-100">
                    <td class="px-4 py-3"><?= biblioteca_h($linha['titulo']) ?><div class="text-xs text-gray-500"><?= biblioteca_h($linha['tombo']) ?> · <?= biblioteca_data($linha['previsto_para']) ?></div></td>
                    <td class="px-4 py-3"><?= biblioteca_badge((string) $linha['status'], (string) $hoje, (string) $linha['previsto_para']) ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <div class="bg-white rounded-xl shadow-lg overflow-x-auto">
        <h3 class="px-4 py-3 font-semibold border-b">Reservas</h3>
        <table class="min-w-full text-sm">
            <tbody>
            <?php if (empty($reservas)): ?>
                <tr><td class="px-4 py-6 text-gray-500">Sem reservas.</td></tr>
            <?php else: foreach ($reservas as $reserva): ?>
                <tr class="border-t border-gray-100">
                    <td class="px-4 py-3"><?= biblioteca_h($reserva['titulo']) ?></td>
                    <td class="px-4 py-3"><?= biblioteca_badge((string) $reserva['status']) ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
