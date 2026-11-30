<?php
/** Reserva, se o layout visual não estiver disponível. A grade vem em $vars['tabela_html']. */
$vars = is_array($vars ?? null) ? $vars : [];
$tabela = (string) ($vars['tabela_html'] ?? '');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Ata completa da turma</title>
    <?php $timbre_parte = 'css'; include __DIR__ . '/_timbre.php'; ?>
</head>
<body>
    <?php $timbre_parte = 'cabecalho'; include __DIR__ . '/_timbre.php'; ?>
    <h2>ATA CONSELHO FINAL - RENDIMENTO ESCOLAR</h2>
    <p class="lead" style="text-align:left;font-weight:bold;">
        <?= $vars['ano_letivo'] ?? '' ?><br>
        <?= $vars['turno'] ?? '' ?><br>
        <?= $vars['etapa'] ?? '' ?><br>
        <?= $vars['turma_nome'] ?? '' ?>
    </p>
    <?= $tabela ?>
    <table class="assin">
        <tr>
            <td><span><?= $vars['diretor_nome'] ?? 'Direção' ?><br>DIRETOR DE ENSINO</span></td>
            <td><span><?= $vars['secretario_nome'] ?? 'Secretaria' ?><br>SECRETÁRIA ESCOLAR</span></td>
        </tr>
    </table>
    <?php $timbre_parte = 'rodape'; include __DIR__ . '/_timbre.php'; ?>
</body>
</html>
