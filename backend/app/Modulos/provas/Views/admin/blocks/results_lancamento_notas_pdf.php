<?php
/** HTML dedicado ao PDF oficial do relatório de notas (Dompdf A4 landscape). */
$nomeEscola = trim((string) ($nome_escola ?? 'Escola'));
$nomeEvento = trim((string) ($nome_evento_header ?? ($bloco['titulo'] ?? 'Evento')));
$logoUrl = trim((string) ($logo_url ?? ''));
$periodoTexto = trim((string) ($periodo_texto ?? ''));
$geradoEm = trim((string) ($gerado_em ?? date('d/m/Y H:i')));
$mediaMinima = (float) ($media_minima ?? 6.0);
if ($mediaMinima <= 0) {
    $mediaMinima = 6.0;
}
$matriz = is_array($matriz ?? null) ? $matriz : ['colunas' => [], 'linhas' => []];
$colunas = is_array($matriz['colunas'] ?? null) ? $matriz['colunas'] : [];
$linhas = is_array($matriz['linhas'] ?? null) ? $matriz['linhas'] : [];
$totais = is_array($totais ?? null) ? $totais : [
    'total' => 0,
    'com_nota' => 0,
    'sem_nota' => 0,
    'abaixo_media' => 0,
];

$fmtNota = static function ($nota): string {
    if ($nota === null || $nota === '') {
        return '—';
    }
    return number_format((float) $nota, 1, ',', '.');
};

$porTurma = [];
foreach ($linhas as $ln) {
    $tid = (int) ($ln['turma_id'] ?? 0);
    $chave = $tid > 0 ? (string) $tid : ('n_' . md5((string) ($ln['turma_nome'] ?? '')));
    if (!isset($porTurma[$chave])) {
        $porTurma[$chave] = [
            'turma_nome' => (string) ($ln['turma_nome'] ?? 'Turma'),
            'linhas' => [],
        ];
    }
    $porTurma[$chave]['linhas'][] = $ln;
}

$nCol = max(1, count($colunas));
$wAluno = 22;
$wMedia = 8;
$wNota = max(4.5, (100 - $wAluno - $wMedia) / $nCol);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Relatório de notas — <?= htmlspecialchars($nomeEvento, ENT_QUOTES, 'UTF-8') ?></title>
    <style>
        @page { margin: 12mm 10mm; }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9px;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }
        .cabecalho {
            width: 100%;
            border-bottom: 1.5px solid #334155;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }
        .cabecalho td { vertical-align: middle; }
        .logo { max-height: 48px; max-width: 120px; }
        .escola-nome { font-size: 13px; font-weight: bold; color: #0f172a; }
        .doc-titulo { font-size: 12px; font-weight: bold; margin-top: 2px; }
        .doc-meta { font-size: 8px; color: #64748b; margin-top: 2px; }
        .resumo {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 6px 8px;
            margin-bottom: 12px;
            font-size: 8.5px;
        }
        .turma-titulo {
            font-size: 11px;
            font-weight: bold;
            color: #0f172a;
            margin: 14px 0 6px;
            padding: 4px 6px;
            background: #e2e8f0;
        }
        table.grade {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 4px;
        }
        table.grade th,
        table.grade td {
            border: 0.6px solid #e2e8f0;
            padding: 4px 5px;
            text-align: center;
            word-wrap: break-word;
        }
        table.grade th {
            background: #f1f5f9;
            font-size: 7.5px;
            font-weight: bold;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        table.grade td.aluno {
            text-align: left;
            font-size: 8px;
            color: #0f172a;
            font-weight: 600;
        }
        table.grade tr.zebra-par td {
            background-color: #f8fafc;
        }
        table.grade tr.zebra-impar td {
            background-color: #ffffff;
        }
        .nota-ok {
            color: #047857;
            font-weight: bold;
        }
        .nota-baixa {
            color: #b91c1c;
            font-weight: bold;
            background-color: #fef2f2 !important;
        }
        .nota-vazia {
            color: #b45309;
        }
        .page-break {
            page-break-before: always;
        }
        .rodape {
            margin-top: 16px;
            padding-top: 6px;
            border-top: 0.5px solid #cbd5e1;
            font-size: 7.5px;
            color: #64748b;
            text-align: center;
        }
    </style>
</head>
<body>
    <table class="cabecalho" cellpadding="0" cellspacing="0">
        <tr>
            <td style="width: 130px;">
                <?php if ($logoUrl !== ''): ?>
                <img src="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>" class="logo" alt="Logo">
                <?php endif; ?>
            </td>
            <td>
                <div class="escola-nome"><?= htmlspecialchars($nomeEscola, ENT_QUOTES, 'UTF-8') ?></div>
                <div class="doc-titulo">Relatório de notas lançadas</div>
                <div class="doc-meta">
                    Evento: <?= htmlspecialchars($nomeEvento, ENT_QUOTES, 'UTF-8') ?>
                    <?php if ($periodoTexto !== ''): ?>
                        · <?= htmlspecialchars($periodoTexto, ENT_QUOTES, 'UTF-8') ?>
                    <?php endif; ?>
                    · Gerado em <?= htmlspecialchars($geradoEm, ENT_QUOTES, 'UTF-8') ?>
                </div>
            </td>
        </tr>
    </table>

    <div class="resumo">
        <strong><?= (int) ($totais['total'] ?? 0) ?></strong> alunos
        · <strong><?= (int) ($totais['com_nota'] ?? 0) ?></strong> com nota
        · <strong><?= (int) ($totais['sem_nota'] ?? 0) ?></strong> sem nota
        · <strong><?= (int) ($totais['abaixo_media'] ?? 0) ?></strong> com nota abaixo de <?= number_format($mediaMinima, 1, ',', '.') ?>
    </div>

    <?php if ($porTurma === []): ?>
        <p>Nenhum aluno neste evento.</p>
    <?php else: ?>
        <?php $primeira = true; foreach ($porTurma as $grupo): ?>
            <?php if (!$primeira): ?>
            <div class="page-break"></div>
            <?php endif; $primeira = false; ?>

            <div class="turma-titulo"><?= htmlspecialchars((string) ($grupo['turma_nome'] ?? 'Turma'), ENT_QUOTES, 'UTF-8') ?></div>
            <table class="grade">
                <thead>
                    <tr>
                        <th style="width: <?= $wAluno ?>%; text-align: left;">Aluno</th>
                        <?php foreach ($colunas as $col): ?>
                        <th style="width: <?= $wNota ?>%;" title="<?= htmlspecialchars((string) ($col['nome'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars((string) ($col['sigla'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                        </th>
                        <?php endforeach; ?>
                        <th style="width: <?= $wMedia ?>%;">Média</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($grupo['linhas'] as $idxLinha => $ln): ?>
                    <?php
                    $notas = is_array($ln['notas'] ?? null) ? $ln['notas'] : [];
                    $vals = [];
                    foreach ($colunas as $col) {
                        $mid = (int) ($col['materia_id'] ?? 0);
                        $cel = $notas[$mid] ?? null;
                        $n = is_array($cel) ? ($cel['nota'] ?? null) : null;
                        if ($n !== null && $n !== '') {
                            $vals[] = (float) $n;
                        }
                    }
                    $mediaAluno = $vals !== [] ? array_sum($vals) / count($vals) : null;
                    $nomeAluno = \App\Helpers\AlunoLancamentoNotaHelper::rotuloNomeComTransferencia(
                        (string) ($ln['aluno_nome'] ?? ''),
                        !empty($ln['transferido']),
                        (int) ($ln['aluno_id'] ?? 0),
                        (int) ($ln['turma_id'] ?? 0)
                    );
                    $zebraClass = ((int) $idxLinha % 2 === 1) ? 'zebra-par' : 'zebra-impar';
                    $bgZebra = ((int) $idxLinha % 2 === 1) ? '#f8fafc' : '#ffffff';
                    $mediaBaixa = ($mediaAluno !== null && $mediaAluno < $mediaMinima);
                    $mediaOk = ($mediaAluno !== null && !$mediaBaixa);
                    ?>
                    <tr class="<?= $zebraClass ?>">
                        <td class="aluno" style="background-color: <?= $bgZebra ?>;"><?= htmlspecialchars($nomeAluno, ENT_QUOTES, 'UTF-8') ?></td>
                        <?php foreach ($colunas as $col): ?>
                            <?php
                            $mid = (int) ($col['materia_id'] ?? 0);
                            $cel = $notas[$mid] ?? null;
                            $n = is_array($cel) ? ($cel['nota'] ?? null) : null;
                            $temNota = ($n !== null && $n !== '');
                            $baixa = $temNota && (float) $n < $mediaMinima;
                            $cls = !$temNota ? 'nota-vazia' : ($baixa ? 'nota-baixa' : 'nota-ok');
                            $bgCel = $baixa ? '#fef2f2' : $bgZebra;
                            ?>
                            <td class="<?= $cls ?>" style="background-color: <?= $bgCel ?>;"><?= htmlspecialchars($fmtNota($n), ENT_QUOTES, 'UTF-8') ?></td>
                        <?php endforeach; ?>
                        <td class="<?= $mediaBaixa ? 'nota-baixa' : ($mediaOk ? 'nota-ok' : 'nota-vazia') ?>"
                            style="background-color: <?= $mediaBaixa ? '#fef2f2' : $bgZebra ?>;">
                            <?= htmlspecialchars($fmtNota($mediaAluno), ENT_QUOTES, 'UTF-8') ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endforeach; ?>
    <?php endif; ?>

    <div class="rodape">
        Gerado em <?= htmlspecialchars($geradoEm, ENT_QUOTES, 'UTF-8') ?> · EducaTudo
        · Verde ≥ <?= number_format($mediaMinima, 1, ',', '.') ?> · Vermelho abaixo do corte
    </div>
</body>
</html>
