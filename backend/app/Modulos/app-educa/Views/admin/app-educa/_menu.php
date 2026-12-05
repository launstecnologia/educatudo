<?php
/**
 * Cabeçalho + abas do App Educa (admin).
 * @var string $base_url  URL base do módulo
 * @var string $aba       aba ativa
 * @var string $titulo_pagina
 * @var string $subtitulo_pagina
 */
$abas = [
    'index' => ['Visão geral', ''],
    'identidade' => ['Identidade', '/identidade'],
    'funcionalidades' => ['Funcionalidades', '/funcionalidades'],
    'convites' => ['Convites', '/convites'],
    'vinculos' => ['Vínculos', '/vinculos'],
];
$aba = $aba ?? 'index';
?>
<div class="mb-6">
    <div class="flex justify-between items-center">
        <div>
            <h2 class="text-2xl font-bold text-gray-900 mb-2"><?= htmlspecialchars($titulo_pagina ?? 'App Educa') ?></h2>
            <p class="text-gray-600"><?= htmlspecialchars($subtitulo_pagina ?? 'Aplicativo dos responsáveis para acompanhar os alunos da escola.') ?></p>
        </div>
    </div>
    <nav class="mt-4 flex flex-wrap gap-2 border-b border-gray-200" aria-label="Seções do App Educa">
        <?php foreach ($abas as $chave => [$rotulo, $caminho]): ?>
            <a href="<?= htmlspecialchars($base_url . $caminho) ?>"
               class="px-4 py-2 text-sm font-medium rounded-t-lg <?= $chave === $aba ? 'bg-white border border-b-white border-gray-200 text-gray-900 -mb-px' : 'text-gray-600 hover:text-gray-900' ?>">
                <?= htmlspecialchars($rotulo) ?>
            </a>
        <?php endforeach; ?>
    </nav>
</div>
<?php if (empty($tabelas_prontas)): ?>
    <div class="mb-6 px-4 py-3 rounded-lg border border-amber-200 bg-amber-50 text-amber-800 text-sm">
        O App Educa ainda não foi instalado na plataforma (migrations do master pendentes). Fale com o suporte EducaTudo.
    </div>
<?php endif; ?>
