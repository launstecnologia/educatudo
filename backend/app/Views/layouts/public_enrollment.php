<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($nomeEscola ?? 'EducaTudo') ?> — Matrícula</title>
<?php include __DIR__ . '/components/estilos_plataforma.php'; ?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<?php include __DIR__ . '/components/form_control_safari.php'; ?>
</head>
<body class="bg-gray-50 min-h-screen flex flex-col">

<?php
$logoSrc = is_string($logo_src ?? null) ? trim($logo_src) : '';
$nomeCabecalho = trim((string) ($escola_nome ?? $nomeEscola ?? ''));
if ($logoSrc === '') {
    try {
        $escolaLayout = new \App\Modulos\Matricula\Services\MatriculaProcessoService();
        $logoSrc = $escolaLayout->urlLogoParaNavegador();
        if ($nomeCabecalho === '') {
            $nomeCabecalho = trim((string) ($escolaLayout->getEscola()['nome'] ?? ''));
        }
    } catch (\Throwable $e) {
        $logoSrc = '';
    }
}
?>
<header class="pt-8 pb-2 px-4 text-center">
    <?php if ($logoSrc !== ''): ?>
    <img src="<?= htmlspecialchars($logoSrc, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($nomeCabecalho !== '' ? $nomeCabecalho : 'Logo da escola', ENT_QUOTES, 'UTF-8') ?>"
         style="display:block;margin:0 auto 12px;max-height:88px;max-width:240px;width:auto;height:auto;object-fit:contain;">
    <?php endif; ?>
    <?php if ($nomeCabecalho !== ''): ?>
    <p class="text-sm font-semibold text-gray-800"><?= htmlspecialchars($nomeCabecalho, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>
</header>

<main class="flex-1 flex items-start justify-center py-10 px-4">
    <div class="w-full <?= htmlspecialchars((string) ($larguraPublica ?? 'max-w-3xl'), ENT_QUOTES, 'UTF-8') ?>">
        <?php if (isset($error)): ?>
        <div class="bg-red-50 border border-red-200 text-red-700 rounded-2xl p-8 text-center">
            <i class="fa-solid fa-circle-exclamation text-4xl mb-4 block"></i>
            <p class="font-medium text-lg"><?= htmlspecialchars($error) ?></p>
            <p class="text-sm mt-2 text-red-500">Em caso de dúvidas, entre em contato com a secretaria.</p>
        </div>
        <?php elseif (isset($content)): ?>
        <?= $content ?>
        <?php elseif (isset($enrollment)): ?>
        <?php
        // Fallback legado (views antigas em Views/public/enrollment/)
        if (isset($assinado) || ($enrollment['status'] ?? '') === 'confirmada') {
            include __DIR__ . '/../public/enrollment/contrato_assinado.php';
        } else {
            include __DIR__ . '/../public/enrollment/contrato.php';
        }
        ?>
        <?php endif; ?>
    </div>
</main>

<footer class="py-4 text-center text-xs text-gray-400 border-t border-gray-100">
    <?= htmlspecialchars($nomeCabecalho !== '' ? $nomeCabecalho : 'EducaTudo', ENT_QUOTES, 'UTF-8') ?>
</footer>

</body>
</html>
