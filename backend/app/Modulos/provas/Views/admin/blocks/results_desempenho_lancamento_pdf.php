<?php
/** HTML do PDF oficial de desempenho (Dompdf A4 portrait). */
$nomeEscola = trim((string) ($nome_escola ?? 'Escola'));
$nomeEvento = trim((string) ($nome_evento_header ?? ($bloco['titulo'] ?? 'Evento')));
$logoUrl = trim((string) ($logo_url ?? ''));
$periodoTexto = trim((string) ($periodo_texto ?? ''));
$recorteTexto = trim((string) ($recorte_texto ?? ''));
$geradoEm = trim((string) ($gerado_em ?? date('d/m/Y H:i')));
$mediaMinima = (float) ($media_minima ?? 6.0);
if ($mediaMinima <= 0) {
    $mediaMinima = 6.0;
}
$desempenho = is_array($desempenho ?? null) ? $desempenho : [];
$geral = is_array($desempenho['geral'] ?? null) ? $desempenho['geral'] : [];
$turmas = is_array($desempenho['turmas'] ?? null) ? $desempenho['turmas'] : [];
$materias = is_array($desempenho['materias'] ?? null) ? $desempenho['materias'] : [];
$professores = is_array($desempenho['professores'] ?? null) ? $desempenho['professores'] : [];
$alunosRisco = is_array($desempenho['alunos_risco'] ?? null) ? $desempenho['alunos_risco'] : [];
$alunosDestaque = is_array($desempenho['alunos_destaque'] ?? null) ? $desempenho['alunos_destaque'] : [];
$faixas = is_array($desempenho['faixas'] ?? null) ? $desempenho['faixas'] : [];
$serieLinha = is_array($serie_linha ?? null) ? $serie_linha : ['labels' => [], 'valores' => []];
$serieTitulo = trim((string) ($serie_linha_titulo ?? 'Desempenho'));
$serieLabels = is_array($serieLinha['labels'] ?? null) ? $serieLinha['labels'] : [];
$serieValores = is_array($serieLinha['valores'] ?? null) ? $serieLinha['valores'] : [];

$fmt = static function ($v): string {
    if ($v === null || $v === '') {
        return '—';
    }
    return number_format((float) $v, 1, ',', '.');
};
$melhorTurma = (string) (($geral['melhor_turma']['turma_nome'] ?? '') ?: '—');
$melhorMedia = $fmt($geral['melhor_turma']['media'] ?? null);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Desempenho — <?= htmlspecialchars($nomeEvento, ENT_QUOTES, 'UTF-8') ?></title>
    <style>
        @page { margin: 14mm 12mm; }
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
            margin-bottom: 12px;
        }
        .cabecalho td { vertical-align: middle; }
        .logo { max-height: 48px; max-width: 120px; }
        .escola-nome { font-size: 13px; font-weight: bold; color: #0f172a; }
        .doc-titulo { font-size: 12px; font-weight: bold; margin-top: 2px; }
        .doc-meta { font-size: 8px; color: #64748b; margin-top: 2px; }
        .kpis {
            width: 100%;
            border-collapse: separate;
            border-spacing: 4px;
            margin-bottom: 12px;
        }
        .kpis td {
            width: 33.33%;
            background: #f8fafc;
            border: 0.6px solid #e2e8f0;
            border-radius: 4px;
            padding: 8px 10px;
            vertical-align: top;
        }
        .kpi-label { font-size: 7.5px; color: #64748b; text-transform: uppercase; letter-spacing: 0.03em; }
        .kpi-valor { font-size: 16px; font-weight: bold; color: #0f172a; margin-top: 2px; }
        .kpi-sub { font-size: 7.5px; color: #94a3b8; margin-top: 2px; }
        .secao {
            font-size: 11px;
            font-weight: bold;
            color: #0f172a;
            margin: 14px 0 6px;
            padding: 4px 6px;
            background: #e2e8f0;
        }
        table.dados {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }
        table.dados th,
        table.dados td {
            border: 0.6px solid #e2e8f0;
            padding: 4px 6px;
            text-align: left;
        }
        table.dados th {
            background: #f1f5f9;
            font-size: 7.5px;
            font-weight: bold;
            color: #64748b;
            text-transform: uppercase;
        }
        table.dados tr.zebra-par td { background: #f8fafc; }
        table.dados tr.zebra-impar td { background: #ffffff; }
        .num { text-align: right; }
        .baixa { color: #b91c1c; font-weight: bold; }
        .ok { color: #047857; font-weight: bold; }
        .duas-cols { width: 100%; border-collapse: separate; border-spacing: 8px 0; }
        .duas-cols > td { width: 50%; vertical-align: top; }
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
                <div class="doc-titulo">Relatório de desempenho — notas lançadas</div>
                <div class="doc-meta">
                    Evento: <?= htmlspecialchars($nomeEvento, ENT_QUOTES, 'UTF-8') ?>
                    <?php if ($periodoTexto !== ''): ?>
                        · <?= htmlspecialchars($periodoTexto, ENT_QUOTES, 'UTF-8') ?>
                    <?php endif; ?>
                    · Gerado em <?= htmlspecialchars($geradoEm, ENT_QUOTES, 'UTF-8') ?>
                    · Corte <?= htmlspecialchars($fmt($mediaMinima), ENT_QUOTES, 'UTF-8') ?>
                    <?php if ($recorteTexto !== ''): ?>
                        · <?= htmlspecialchars($recorteTexto, ENT_QUOTES, 'UTF-8') ?>
                    <?php endif; ?>
                </div>
            </td>
        </tr>
    </table>

    <table class="kpis">
        <tr>
            <td>
                <div class="kpi-label">Alunos no evento</div>
                <div class="kpi-valor"><?= (int) ($geral['alunos'] ?? 0) ?></div>
            </td>
            <td>
                <div class="kpi-label">Notas completas</div>
                <div class="kpi-valor"><?= htmlspecialchars($fmt($geral['pct_completos'] ?? 0), ENT_QUOTES, 'UTF-8') ?>%</div>
                <div class="kpi-sub"><?= (int) ($geral['completos'] ?? 0) ?> alunos</div>
            </td>
            <td>
                <div class="kpi-label">Média geral</div>
                <div class="kpi-valor"><?= htmlspecialchars($fmt($geral['media_geral'] ?? null), ENT_QUOTES, 'UTF-8') ?></div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="kpi-label">Abaixo de <?= htmlspecialchars($fmt($mediaMinima), ENT_QUOTES, 'UTF-8') ?></div>
                <div class="kpi-valor"><?= (int) ($geral['abaixo_media'] ?? 0) ?></div>
                <div class="kpi-sub"><?= htmlspecialchars($fmt($geral['pct_abaixo'] ?? 0), ENT_QUOTES, 'UTF-8') ?>%</div>
            </td>
            <td>
                <div class="kpi-label">Disciplinas &lt; <?= htmlspecialchars($fmt($mediaMinima), ENT_QUOTES, 'UTF-8') ?></div>
                <div class="kpi-valor"><?= (int) ($geral['disciplinas_abaixo'] ?? 0) ?></div>
            </td>
            <td>
                <div class="kpi-label">Melhor turma</div>
                <div class="kpi-valor" style="font-size: 13px;"><?= htmlspecialchars($melhorTurma, ENT_QUOTES, 'UTF-8') ?></div>
                <div class="kpi-sub">Média <?= htmlspecialchars($melhorMedia, ENT_QUOTES, 'UTF-8') ?></div>
            </td>
        </tr>
    </table>

    <div class="secao"><?= htmlspecialchars($serieTitulo, ENT_QUOTES, 'UTF-8') ?></div>
    <?php if ($serieLabels === []): ?>
        <p>Sem dados no recorte.</p>
    <?php else: ?>
        <table class="dados">
            <thead>
                <tr>
                    <th><?= $serieTitulo === 'Desempenho por disciplina' ? 'Disciplina' : 'Turma' ?></th>
                    <th class="num">Média</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($serieLabels as $i => $label): ?>
                <?php
                $val = $serieValores[$i] ?? null;
                $zebra = ($i % 2 === 1) ? 'zebra-par' : 'zebra-impar';
                $cls = ($val !== null && (float) $val < $mediaMinima) ? 'baixa' : 'ok';
                ?>
                <tr class="<?= $zebra ?>">
                    <td><?= htmlspecialchars((string) $label, ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="num <?= $val !== null ? $cls : '' ?>"><?= htmlspecialchars($fmt($val), ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <table class="duas-cols">
        <tr>
            <td>
                <div class="secao">Por turma</div>
                <table class="dados">
                    <thead>
                        <tr>
                            <th>Turma</th>
                            <th class="num">Alunos</th>
                            <th class="num">Média</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($turmas === []): ?>
                        <tr><td colspan="3">Sem dados</td></tr>
                    <?php else: ?>
                        <?php foreach ($turmas as $i => $t): ?>
                        <?php $media = $t['media'] ?? null; ?>
                        <tr class="<?= ($i % 2 === 1) ? 'zebra-par' : 'zebra-impar' ?>">
                            <td><?= htmlspecialchars((string) ($t['turma_nome'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="num"><?= (int) ($t['alunos'] ?? 0) ?></td>
                            <td class="num <?= $media !== null && (float) $media < $mediaMinima ? 'baixa' : 'ok' ?>"><?= htmlspecialchars($fmt($media), ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </td>
            <td>
                <div class="secao">Por disciplina</div>
                <table class="dados">
                    <thead>
                        <tr>
                            <th>Disciplina</th>
                            <th class="num">Lançadas</th>
                            <th class="num">Média</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($materias === []): ?>
                        <tr><td colspan="3">Sem dados</td></tr>
                    <?php else: ?>
                        <?php foreach ($materias as $i => $m): ?>
                        <?php $media = $m['media'] ?? null; ?>
                        <tr class="<?= ($i % 2 === 1) ? 'zebra-par' : 'zebra-impar' ?>">
                            <td><?= htmlspecialchars((string) ($m['materia_nome'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="num"><?= (int) ($m['lancadas'] ?? 0) ?>/<?= (int) ($m['esperadas'] ?? 0) ?></td>
                            <td class="num <?= $media !== null && (float) $media < $mediaMinima ? 'baixa' : 'ok' ?>"><?= htmlspecialchars($fmt($media), ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    <div class="secao">Por professor</div>
    <table class="dados">
        <thead>
            <tr>
                <th>Professor</th>
                <th class="num">% lançado</th>
                <th class="num">Média</th>
            </tr>
        </thead>
        <tbody>
        <?php if ($professores === []): ?>
            <tr><td colspan="3">Sem dados</td></tr>
        <?php else: ?>
            <?php foreach ($professores as $i => $p): ?>
            <?php $media = $p['media'] ?? null; ?>
            <tr class="<?= ($i % 2 === 1) ? 'zebra-par' : 'zebra-impar' ?>">
                <td><?= htmlspecialchars((string) ($p['professor_nome'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                <td class="num"><?= htmlspecialchars($fmt($p['pct_lancado'] ?? 0), ENT_QUOTES, 'UTF-8') ?>%</td>
                <td class="num <?= $media !== null && (float) $media < $mediaMinima ? 'baixa' : 'ok' ?>"><?= htmlspecialchars($fmt($media), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>

    <table class="duas-cols">
        <tr>
            <td>
                <div class="secao">Alunos em risco</div>
                <table class="dados">
                    <thead>
                        <tr>
                            <th>Aluno</th>
                            <th>Turma</th>
                            <th class="num">Média</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($alunosRisco === []): ?>
                        <tr><td colspan="3">Nenhum</td></tr>
                    <?php else: ?>
                        <?php foreach ($alunosRisco as $i => $a): ?>
                        <tr class="<?= ($i % 2 === 1) ? 'zebra-par' : 'zebra-impar' ?>">
                            <td><?= htmlspecialchars((string) ($a['aluno_nome'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) ($a['turma_nome'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="num baixa"><?= htmlspecialchars($fmt($a['media'] ?? null), ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </td>
            <td>
                <div class="secao">Destaques</div>
                <table class="dados">
                    <thead>
                        <tr>
                            <th>Aluno</th>
                            <th>Turma</th>
                            <th class="num">Média</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($alunosDestaque === []): ?>
                        <tr><td colspan="3">Nenhum</td></tr>
                    <?php else: ?>
                        <?php foreach ($alunosDestaque as $i => $a): ?>
                        <tr class="<?= ($i % 2 === 1) ? 'zebra-par' : 'zebra-impar' ?>">
                            <td><?= htmlspecialchars((string) ($a['aluno_nome'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) ($a['turma_nome'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="num ok"><?= htmlspecialchars($fmt($a['media'] ?? null), ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    <?php if ($faixas !== []): ?>
    <div class="secao">Distribuição de médias</div>
    <table class="dados">
        <thead>
            <tr>
                <th>Faixa</th>
                <th class="num">Alunos</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($faixas as $i => $f): ?>
            <tr class="<?= ($i % 2 === 1) ? 'zebra-par' : 'zebra-impar' ?>">
                <td><?= htmlspecialchars((string) ($f['rotulo'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                <td class="num"><?= (int) ($f['qtd'] ?? 0) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <div class="rodape">
        Gerado em <?= htmlspecialchars($geradoEm, ENT_QUOTES, 'UTF-8') ?> · EducaTudo
        · Notas em vermelho estão abaixo de <?= htmlspecialchars($fmt($mediaMinima), ENT_QUOTES, 'UTF-8') ?>
    </div>
</body>
</html>
