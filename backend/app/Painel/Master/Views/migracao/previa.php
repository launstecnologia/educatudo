<?php
$esc = static fn($valor) => htmlspecialchars(is_scalar($valor) ? (string) $valor : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="w-full space-y-4 rounded-lg border bg-white p-6">
    <h1 class="text-xl font-semibold">Prévia dos dados Sponte BI</h1>
    <p>Consulte até 25 registros por página. A chave é usada somente nesta consulta. A data filtra a extração na origem. A base BI tem defasagem de um dia.</p>
    <form method="post" action="<?= URL ?>/master/migracao-dados" class="flex flex-wrap items-end gap-4">
        <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
        <label>Chave BI <input class="block rounded border p-2" type="password" name="chave" autocomplete="off" required></label>
        <label>Código da unidade Sponte <input class="block rounded border p-2" type="number" name="unidade" min="1" required value="<?= $esc($_POST['unidade'] ?? '') ?>"></label>
        <label>Recurso <select class="block rounded border p-2" name="recurso">
            <?php foreach ($recursos as $nome): ?>
                <option <?= $nome === ($_POST['recurso'] ?? 'notas') ? 'selected' : '' ?>><?= $esc($nome) ?></option>
            <?php endforeach; ?>
        </select></label>
        <label>Data de extração <input class="block rounded border p-2" type="date" name="data" required value="<?= $esc($_POST['data'] ?? '') ?>"></label>
        <label>Página <input class="block w-24 rounded border p-2" type="number" min="1" name="pagina" required value="<?= $esc($_POST['pagina'] ?? 1) ?>"></label>
        <button class="rounded bg-blue-700 px-4 py-2 text-white">Consultar</button>
    </form>
    <?php if ($erro !== ''): ?><p role="alert"><?= $esc($erro) ?></p><?php endif; ?>
    <?php if ($resultado !== null): ?>
        <p>Página <?= $esc($resultado['currentPage'] ?? '') ?> de <?= $esc($resultado['totalPages'] ?? '') ?> · <?= $esc($resultado['totalCount'] ?? '') ?> registros na consulta</p>
        <?php if (!$resultado['items']): ?><p>Nenhum registro para os filtros selecionados.</p>
        <?php else:
            $colunas = array_keys($resultado['items'][0]); ?>
            <div class="overflow-x-auto"><table class="text-sm"><thead><tr>
                <?php foreach ($colunas as $campo): ?><th class="p-2 text-left"><?= $esc($campo) ?></th><?php endforeach; ?>
            </tr></thead><tbody>
                <?php foreach ($resultado['items'] as $linha): ?><tr class="border-t">
                    <?php foreach ($colunas as $campo):
                        $valor = $linha[$campo] ?? null;
                    ?><td class="whitespace-nowrap p-2"><?= $esc(is_bool($valor) ? ($valor ? 'Sim' : 'Não') : ($valor ?? '—')) ?></td><?php endforeach; ?>
                </tr><?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
    <?php endif; ?>
</section>
