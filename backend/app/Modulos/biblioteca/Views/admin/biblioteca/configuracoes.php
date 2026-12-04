<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$page_header_title = 'Configurações da biblioteca';
$page_header_subtitle = 'Alterar o prazo não reescreve empréstimos já registrados.';
$page_header_icon = 'fa-solid fa-sliders';
include __DIR__ . '/_cabecalho.php';
$c = $config;
$atalhos = [
    'Liberar retirada' => '/retirada',
    'Cadastrar por foto ou ISBN' => '/acervo/nova',
    'Cadastrar exemplar' => '/exemplares/novo',
    'Novo empréstimo' => '/emprestimos?novo=1',
];
?>
<section class="bg-white rounded-xl shadow-sm p-5 mb-5 space-y-3">
    <h2 class="font-semibold text-lg">Biblioteca no celular</h2>
    <p class="text-sm">Escaneie o atalho desejado com o celular da equipe. Entre no painel e permita o uso da câmera. Se o login abrir o painel inicial, escaneie novamente.</p>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <?php foreach ($atalhos as $rotulo => $caminho):
            $urlLeitor = rtrim($base, '/') . '/admin/biblioteca' . $caminho;
            $qrLeitor = (new \chillerlan\QRCode\QRCode())->render($urlLeitor);
        ?>
            <a class="flex flex-col items-center border rounded-xl p-3 text-accent font-medium text-sm" href="<?= biblioteca_h($urlLeitor) ?>">
                <img width="168" height="168" src="<?= biblioteca_h($qrLeitor) ?>" alt="">
                <?= biblioteca_h($rotulo) ?>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/configuracoes/atualizar') ?>" class="bg-white rounded-xl shadow-lg p-6 w-full grid grid-cols-1 md:grid-cols-2 gap-6">
    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
    <div>
        <label class="block text-sm font-medium mb-1">Prazo padrão (dias)</label>
        <input type="number" name="prazo_dias" min="1" max="365" value="<?= (int) ($c['prazo_dias'] ?? 14) ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Contagem do prazo</label>
        <select name="contagem_prazo" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
            <option value="corridos" <?= ($c['contagem_prazo'] ?? '') === 'corridos' ? 'selected' : '' ?>>Dias corridos</option>
            <option value="uteis" <?= ($c['contagem_prazo'] ?? '') === 'uteis' ? 'selected' : '' ?>>Dias úteis, pulando sábado, domingo e feriado do calendário</option>
        </select>
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Limite de empréstimos do aluno</label>
        <input type="number" name="limite_aluno" min="0" max="100" value="<?= (int) ($c['limite_aluno'] ?? 3) ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Limite do professor</label>
        <input type="number" name="limite_professor" min="0" max="100" value="<?= (int) ($c['limite_professor'] ?? 5) ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Limite da equipe</label>
        <input type="number" name="limite_usuario" min="0" max="100" value="<?= (int) ($c['limite_usuario'] ?? 3) ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Renovações</label>
        <input type="number" name="limite_renovacoes" min="0" max="20" value="<?= (int) ($c['limite_renovacoes'] ?? 2) ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Dias para retirar reserva</label>
        <input type="number" name="prazo_retirada_dias" min="1" max="30" value="<?= (int) ($c['prazo_retirada_dias'] ?? 2) ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
    </div>
    <div>
        <label class="block text-sm font-medium mb-1">Valor da multa por dia (R$)</label>
        <input name="valor_multa_dia" value="<?= biblioteca_h($c['valor_multa_dia'] ?? '0.00') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
    </div>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="bloquear_atrasados" value="1" <?= !empty($c['bloquear_atrasados']) ? 'checked' : '' ?>> Bloquear novos empréstimos de quem está atrasado</label>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="multas_ativas" value="1" <?= !empty($c['multas_ativas']) ? 'checked' : '' ?>> Calcular multa (sem cobrança financeira)</label>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="reserva_aluno" value="1" <?= !empty($c['reserva_aluno']) ? 'checked' : '' ?>> Aluno pode reservar</label>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="reserva_professor" value="1" <?= !empty($c['reserva_professor']) ? 'checked' : '' ?>> Professor pode reservar</label>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="reserva_usuario" value="1" <?= !empty($c['reserva_usuario']) ? 'checked' : '' ?>> Equipe pode reservar</label>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="danificado_empresta" value="1" <?= !empty($c['danificado_empresta']) ? 'checked' : '' ?>> Permitir emprestar exemplar danificado</label>
    <div class="md:col-span-2 flex justify-end"><button class="btn-primary-custom px-5 py-2 rounded-lg" type="submit">Salvar</button></div>
</form>
