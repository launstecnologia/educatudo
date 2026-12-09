<?php
$seletorUnidade = \App\Dominio\Escola\Services\UnidadeContextoService::paraSeletor();
if (empty($seletorUnidade['mostrar'])) {
    return;
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<form method="post" action="<?= URL ?>/admin/unidade-ativa" class="hidden md:block">
    <input type="hidden" name="_token" value="<?= htmlspecialchars((string) $_SESSION['csrf_token']) ?>">
    <label for="unidade-ativa" class="sr-only">Unidade</label>
    <select id="unidade-ativa" name="unidade_id" onchange="this.form.submit()"
            class="max-w-[220px] px-3 py-2 border border-gray-300 rounded-lg bg-white text-sm text-gray-800 focus:outline-none focus:ring-2 focus:ring-green-500">
        <option value="0" <?= (int) $seletorUnidade['ativa'] === 0 ? 'selected' : '' ?>>Todas</option>
        <?php foreach ($seletorUnidade['opcoes'] as $opcaoUnidade): ?>
        <option value="<?= (int) $opcaoUnidade['id'] ?>" <?= (int) $seletorUnidade['ativa'] === (int) $opcaoUnidade['id'] ? 'selected' : '' ?>>
            <?= htmlspecialchars((string) $opcaoUnidade['nome']) ?>
        </option>
        <?php endforeach; ?>
    </select>
</form>
