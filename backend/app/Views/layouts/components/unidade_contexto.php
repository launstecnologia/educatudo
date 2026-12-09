<?php
$seletorUnidade = \App\Dominio\Escola\Services\UnidadeContextoService::paraSeletor();
if (empty($seletorUnidade['mostrar'])) {
    return;
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$rotuloUnidadeAtiva = 'Todas as unidades';
if ((int) $seletorUnidade['ativa'] > 0) {
    foreach ($seletorUnidade['opcoes'] as $opcaoUnidade) {
        if ((int) $seletorUnidade['ativa'] === (int) $opcaoUnidade['id']) {
            $rotuloUnidadeAtiva = (string) $opcaoUnidade['nome'];
            break;
        }
    }
}
?>
<form method="post" action="<?= URL ?>/admin/unidade-ativa" class="hidden min-w-0 max-w-[15rem] md:block xl:max-w-[17rem]">
    <input type="hidden" name="_token" value="<?= htmlspecialchars((string) $_SESSION['csrf_token']) ?>">
    <div class="relative">
        <div class="pointer-events-none flex min-w-0 items-center gap-2 rounded-xl border border-slate-200 bg-white py-1.5 pl-1.5 pr-2.5">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6"></path>
                </svg>
            </span>
            <span class="min-w-0 flex-1 text-left">
                <span class="block text-[11px] leading-tight text-slate-500">Unidade escolar</span>
                <span class="block truncate text-sm font-semibold leading-tight text-slate-900"><?= htmlspecialchars($rotuloUnidadeAtiva) ?></span>
            </span>
            <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </div>
        <label for="unidade-ativa" class="sr-only">Unidade escolar</label>
        <select id="unidade-ativa" name="unidade_id" onchange="this.form.submit()"
                class="absolute inset-0 h-full w-full cursor-pointer opacity-0">
            <option value="0" <?= (int) $seletorUnidade['ativa'] === 0 ? 'selected' : '' ?>>Todas as unidades</option>
            <?php foreach ($seletorUnidade['opcoes'] as $opcaoUnidade): ?>
            <option value="<?= (int) $opcaoUnidade['id'] ?>" <?= (int) $seletorUnidade['ativa'] === (int) $opcaoUnidade['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars((string) $opcaoUnidade['nome']) ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
</form>
