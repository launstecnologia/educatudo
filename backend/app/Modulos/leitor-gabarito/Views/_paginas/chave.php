<?php
$chave = $chave ?? ['bloco' => [], 'materias' => [], 'sem_gabarito' => 0, 'total' => 0];
$titulo = trim((string) ($chave['bloco']['titulo'] ?? '')) ?: 'Prova impressa';
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Chave de correção — <?= $e($titulo) ?></title>
    <style>
        body { margin: 0; font-family: sans-serif; background: #f3f4f6; color: #111827; }
        .barra { padding: 12px 16px; background: #fff; border-bottom: 1px solid #e5e7eb; display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
        .barra button { padding: 8px 14px; border: 0; border-radius: 8px; background: #0f766e; color: #fff; font-weight: 600; cursor: pointer; }
        .folha { background: #fff; margin: 12px auto; width: 190mm; padding: 10mm; box-sizing: border-box; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .sub { font-size: 12px; color: #4b5563; margin: 0 0 12px; }
        .alerta { border: 1px solid #fca5a5; background: #fef2f2; color: #991b1b; padding: 8px 10px; border-radius: 6px; font-size: 13px; margin-bottom: 12px; }
        h2 { font-size: 14px; margin: 14px 0 6px; border-bottom: 1px solid #e5e7eb; padding-bottom: 4px; }
        .grade { display: grid; grid-template-columns: repeat(auto-fill, minmax(26mm, 1fr)); gap: 4px; }
        .item { border: 1px solid #d1d5db; border-radius: 4px; padding: 4px 6px; font-size: 13px; display: flex; justify-content: space-between; }
        .item b { font-size: 14px; }
        .item.falta { border-color: #f87171; color: #b91c1c; }
        @media print {
            .barra { display: none; }
            body { background: #fff; }
            .folha { margin: 0 auto; padding: 0; }
            @page { size: A4; margin: 12mm; }
        }
    </style>
</head>
<body>
    <div class="barra">
        <button type="button" data-csp-click="print">Imprimir</button>
        <span>Mesma numeração e mesmas letras do cartão-resposta.</span>
    </div>
    <div class="folha">
        <h1>Chave de correção — <?= $e($titulo) ?></h1>
        <p class="sub"><?= (int) $chave['total'] ?> questões objetivas. Alunos com versão adaptada podem ter outra ordem.</p>
        <?php if ((int) $chave['sem_gabarito'] > 0): ?>
        <div class="alerta"><?= (int) $chave['sem_gabarito'] === 1 ? '1 questão está sem alternativa correta' : (int) $chave['sem_gabarito'] . ' questões estão sem alternativa correta' ?>. Corrija antes de ler os cartões.</div>
        <?php endif; ?>
        <?php if ($chave['materias'] === []): ?>
        <p>Nenhuma questão objetiva no layout deste bloco.</p>
        <?php endif; ?>
        <?php foreach ($chave['materias'] as $materia): ?>
        <h2><?= $e($materia['nome']) ?></h2>
        <div class="grade">
            <?php foreach ($materia['itens'] as $item): ?>
            <div class="item<?= $item['letra'] === '' ? ' falta' : '' ?>"><span><?= (int) $item['numero'] ?></span><b><?= $item['letra'] !== '' ? $e($item['letra']) : '—' ?></b></div>
            <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
    </div>
</body>
</html>
