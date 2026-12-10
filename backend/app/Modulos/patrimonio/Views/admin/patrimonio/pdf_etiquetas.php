<?php
/**
 * Etiquetas patrimoniais com QR para folha A4 de 21 etiquetas
 * (3 colunas × 7 linhas, 63,5 × 38,1 mm). Renderizado pelo dompdf.
 *
 * @var list<array> $etiquetas bens + 'qr' (data URI)
 * @var string $escola
 */
$h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$corta = static fn (string $t, int $n): string => mb_strlen($t) > $n ? mb_substr($t, 0, $n - 1) . '…' : $t;
$porPagina = 21;
$paginas = array_chunk($etiquetas, $porPagina);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<style>
    @page { size: A4 portrait; margin: 15.1mm 7.2mm 0 7.2mm; }
    body { margin: 0; font-family: 'DejaVu Sans', sans-serif; color: #111; }
    table.folha { border-collapse: separate; border-spacing: 2.5mm 0; table-layout: fixed; width: 195.5mm; margin-left: -2.5mm; }
    td.etq { width: 63.5mm; height: 38.1mm; padding: 0; vertical-align: middle; overflow: hidden; }
    .caixa { height: 34mm; padding: 2mm 2mm 2mm 1mm; }
    .qr { width: 28mm; height: 28mm; }
    .esc { font-size: 6.5pt; color: #555; text-transform: uppercase; letter-spacing: .3pt; }
    .num { font-size: 13pt; font-weight: bold; font-family: 'DejaVu Sans Mono', monospace; margin: 1mm 0; }
    .desc { font-size: 7pt; line-height: 1.25; }
    .amb { font-size: 6.5pt; color: #555; margin-top: 1mm; }
    .quebra { page-break-after: always; }
</style>
</head>
<body>
<?php foreach ($paginas as $p => $lote): ?>
    <table class="folha<?= $p < count($paginas) - 1 ? ' quebra' : '' ?>">
        <?php foreach (array_chunk($lote, 3) as $linha): ?>
            <tr>
                <?php for ($i = 0; $i < 3; $i++): $b = $linha[$i] ?? null; ?>
                    <td class="etq">
                        <?php if ($b): ?>
                            <table class="caixa" style="border-collapse: collapse; width: 100%;"><tr>
                                <td style="width: 29mm; padding: 0; vertical-align: middle;">
                                    <?php if (!empty($b['qr'])): ?><img class="qr" src="<?= $h($b['qr']) ?>" alt=""><?php endif; ?>
                                </td>
                                <td style="padding: 0 0 0 1.5mm; vertical-align: middle;">
                                    <div class="esc"><?= $h($corta($escola, 28)) ?></div>
                                    <div class="num"><?= $h($b['numero_patrimonio']) ?></div>
                                    <div class="desc"><?= $h($corta((string) $b['descricao'], 48)) ?></div>
                                    <?php if (!empty($b['ambiente_nome'])): ?><div class="amb"><?= $h($corta((string) $b['ambiente_nome'], 30)) ?></div><?php endif; ?>
                                </td>
                            </tr></table>
                        <?php endif; ?>
                    </td>
                <?php endfor; ?>
            </tr>
        <?php endforeach; ?>
    </table>
<?php endforeach; ?>
</body>
</html>
