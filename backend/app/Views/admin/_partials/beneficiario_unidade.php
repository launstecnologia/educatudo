<?php
/**
 * Seletor de unidade + dados cadastrais da unidade em modo leitura.
 * Os dados vêm do cadastro de unidades; aqui não há campo editável de beneficiário.
 *
 * Variáveis:
 * - $beneficiario_unidades       list<array> saída de BeneficiarioUnidadeService::listarAtivas()
 * - $beneficiario_selecionada    int unidade marcada
 * - $beneficiario_pode_editar    bool usuário pode alterar o cadastro de unidades
 * - $beneficiario_campo          string name do select (padrão unidade_id)
 */
$escBenef = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$beneficiario_unidades = $beneficiario_unidades ?? [];
$beneficiario_selecionada = (int) ($beneficiario_selecionada ?? 0);
$beneficiario_pode_editar = !empty($beneficiario_pode_editar);
$beneficiario_campo = $beneficiario_campo ?? 'unidade_id';
$idBloco = 'beneficiario-unidade-' . substr(md5($beneficiario_campo), 0, 6);
$porId = [];
foreach ($beneficiario_unidades as $u) {
    $porId[(int) $u['unidade_id']] = $u;
}
$atual = $porId[$beneficiario_selecionada] ?? null;
$linhas = [
    'razao_social' => 'Razão social',
    'nome_fantasia' => 'Nome fantasia',
    'documento' => 'CNPJ ou CPF',
    'endereco' => 'Endereço',
    'numero' => 'Número',
    'complemento' => 'Complemento',
    'bairro' => 'Bairro',
    'cep' => 'CEP',
    'municipio' => 'Município',
    'uf' => 'Estado',
    'telefone' => 'Telefone',
    'email' => 'E-mail',
];
?>
<div id="<?= $escBenef($idBloco) ?>" class="space-y-4">
    <label class="block text-sm">
        <span class="font-medium text-gray-700">Vincular unidade *</span>
        <?php if ($beneficiario_unidades === []): ?>
        <p class="mt-1 text-sm text-amber-800">Nenhuma unidade ativa. Cadastre a unidade em Instituição → Unidades antes de criar a conta.</p>
        <?php else: ?>
        <select name="<?= $escBenef($beneficiario_campo) ?>" required data-beneficiario-select
                class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
            <option value="">Escolha a unidade</option>
            <?php foreach ($beneficiario_unidades as $u): ?>
            <option value="<?= (int) $u['unidade_id'] ?>" <?= (int) $u['unidade_id'] === $beneficiario_selecionada ? 'selected' : '' ?>>
                <?= $escBenef($u['nome_fantasia']) ?><?= $u['tipo'] === 'matriz' ? ' — Matriz' : '' ?>
            </option>
            <?php endforeach; ?>
        </select>
        <?php endif; ?>
    </label>

    <div data-beneficiario-bloco class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-4 <?= $atual === null ? 'hidden' : '' ?>">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <p class="text-sm font-semibold text-gray-900"><i class="fa-solid fa-link text-teal-600 mr-1"></i> Dados vinculados à unidade</p>
            <?php if ($beneficiario_pode_editar): ?>
            <a data-beneficiario-editar href="<?= URL ?>/admin/unidades?editar=<?= (int) $beneficiario_selecionada ?>" target="_blank" rel="noopener"
               class="text-sm text-teal-700 hover:underline"><i class="fa-solid fa-pen mr-1"></i>Corrigir no cadastro da unidade</a>
            <?php endif; ?>
        </div>
        <dl class="grid grid-cols-1 md:grid-cols-3 gap-x-6 gap-y-3 text-sm">
            <?php foreach ($linhas as $campo => $rotulo): ?>
            <div>
                <dt class="text-gray-500"><?= $escBenef($rotulo) ?></dt>
                <dd class="text-gray-900" data-beneficiario-campo="<?= $escBenef($campo) ?>"><?= $escBenef(($atual[$campo] ?? '') !== '' ? $atual[$campo] : '—') ?></dd>
            </div>
            <?php endforeach; ?>
        </dl>
        <div data-beneficiario-faltantes class="mt-3 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900 <?= empty($atual['faltantes']) ? 'hidden' : '' ?>">
            Antes de ativar a integração ou gerar remessa, preencha no cadastro da unidade:
            <span data-beneficiario-faltantes-lista><?= $escBenef(implode(', ', $atual['faltantes'] ?? [])) ?></span>.
        </div>
        <p class="mt-3 pt-3 border-t border-gray-200 text-xs text-gray-500"><i class="fa-solid fa-lock mr-1"></i>Dados obtidos automaticamente do cadastro de unidades.</p>
    </div>
</div>
<script>
(function () {
    const raiz = document.getElementById(<?= json_encode($idBloco) ?>);
    if (!raiz) return;
    const unidades = <?= json_encode($porId, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const select = raiz.querySelector('[data-beneficiario-select]');
    const bloco = raiz.querySelector('[data-beneficiario-bloco]');
    if (!select || !bloco) return;
    select.addEventListener('change', function () {
        const u = unidades[select.value];
        bloco.classList.toggle('hidden', !u);
        if (!u) return;
        bloco.querySelectorAll('[data-beneficiario-campo]').forEach(function (el) {
            const valor = u[el.dataset.beneficiarioCampo];
            el.textContent = valor ? String(valor) : '—';
        });
        const faltam = u.faltantes || [];
        bloco.querySelector('[data-beneficiario-faltantes]').classList.toggle('hidden', faltam.length === 0);
        bloco.querySelector('[data-beneficiario-faltantes-lista]').textContent = faltam.join(', ');
        const editar = bloco.querySelector('[data-beneficiario-editar]');
        if (editar) editar.href = <?= json_encode(URL . '/admin/unidades?editar=') ?> + encodeURIComponent(select.value);
    });
})();
</script>
