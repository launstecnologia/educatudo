<?php
/**
 * PDF só com as folhas de gabarito (bolhas). O caderno de questões sai em “Baixar prova”.
 *
 * @var array<string, mixed> $bloco
 * @var list<array{prova: array<string, mixed>}> $pacotes
 * @var list<array<string, mixed>> $folhas
 */
$bloco = $bloco ?? [];
$pacotes = $pacotes ?? [];
$folhas = $folhas ?? [];
$gabaritoConjunto = !empty($gabarito_conjunto);
$materias = [];
foreach ($pacotes as $pacote) {
    $nome = trim((string) ($pacote['prova']['materia_nome'] ?? ''));
    if ($nome !== '' && !in_array($nome, $materias, true)) {
        $materias[] = $nome;
    }
}
if ($materias === []) {
    foreach ($folhas as $folha) {
        $nome = trim((string) ($folha['materia_nome'] ?? ''));
        if ($nome !== '' && !in_array($nome, $materias, true)) {
            $materias[] = $nome;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; }
        h1 { font-size: 18px; margin: 0 0 6px; }
        h2 { font-size: 12px; margin: 0 0 4px; }
        .meta { color: #444; font-size: 11px; margin-bottom: 10px; }
        .capa p { margin: 4px 0; }
        .gabarito { page-break-before: always; }
        .gabarito img { width: 180mm; height: auto; }
        .vazio { margin-top: 24px; color: #666; }
    </style>
</head>
<body>
    <div class="capa">
        <h1><?= htmlspecialchars((string) ($bloco['titulo'] ?? 'Gabaritos')) ?></h1>
        <p class="meta">
            Data: <?= !empty($bloco['data_prova']) ? date('d/m/Y', strtotime((string) $bloco['data_prova'])) : '—' ?>
            — <?= !empty($bloco['hora_inicio']) ? date('H:i', strtotime((string) $bloco['hora_inicio'])) : '—' ?>
            às <?= !empty($bloco['hora_fim']) ? date('H:i', strtotime((string) $bloco['hora_fim'])) : '—' ?>
        </p>
        <?php if ($materias !== []): ?>
        <p>Matérias: <?= htmlspecialchars(implode(', ', $materias)) ?>.</p>
        <?php endif; ?>
        <?php if ($gabaritoConjunto): ?>
        <p>Uma folha por aluno, com todas as matérias no mesmo gabarito (QR Code do aluno).</p>
        <?php else: ?>
        <p>Gabarito desta matéria, com o QR Code do aluno.</p>
        <?php endif; ?>
        <p>Este PDF traz só as folhas de resposta. O caderno de questões fica em “Baixar prova”.</p>
    </div>

    <?php if ($folhas === []): ?>
    <p class="vazio">Nenhuma folha de gabarito gerada. Confira turmas vinculadas e questões objetivas.</p>
    <?php endif; ?>

    <?php foreach ($folhas as $folha): ?>
    <div class="gabarito">
        <h2>
            Gabarito — <?= htmlspecialchars((string) ($folha['aluno_nome'] ?? '')) ?>
            <?php if (!$gabaritoConjunto && !empty($folha['materia_nome'])): ?>
            — <?= htmlspecialchars((string) $folha['materia_nome']) ?>
            <?php endif; ?>
            <?php if (!empty($folha['turma_nome'])): ?>
            — Turma <?= htmlspecialchars((string) $folha['turma_nome']) ?>
            <?php endif; ?>
        </h2>
        <?php if (!empty($folha['imagem'])): ?>
        <img src="<?= $folha['imagem'] ?>" alt="Gabarito">
        <?php else: ?>
        <p><?= htmlspecialchars((string) (($folha['erro'] ?? '') !== '' ? $folha['erro'] : 'Folha não gerada.')) ?></p>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</body>
</html>
