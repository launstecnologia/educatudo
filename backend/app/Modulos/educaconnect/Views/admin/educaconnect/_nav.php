<?php
$ecNav = (string) ($ec_nav ?? 'atendimentos');
$itens = [
    'atendimentos' => ['/admin/educaconnect', 'Atendimentos'],
    'contatos' => ['/admin/educaconnect/contatos', 'Contatos'],
    'relatorios' => ['/admin/educaconnect/relatorios', 'Relatórios'],
    'monitoramento' => ['/admin/educaconnect/monitoramento', 'Monitoramento'],
    'gestao' => ['/admin/educaconnect/gestao', 'Gestão'],
    'configuracao' => ['/admin/educaconnect/configuracao', 'Conexão'],
];
?>
<nav class="mb-4 flex flex-wrap gap-2" aria-label="EducaConnect">
    <?php foreach ($itens as $chave => [$caminho, $rotulo]): ?>
        <a href="<?= URL . $caminho ?>"
           class="px-3 py-1.5 rounded-lg text-sm font-medium <?= $ecNav === $chave ? 'bg-primary text-primary' : 'bg-white border border-gray-200 text-gray-700 hover:bg-gray-50' ?>">
            <?= htmlspecialchars($rotulo) ?>
        </a>
    <?php endforeach; ?>
</nav>
