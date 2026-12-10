<?php
/**
 * Termo de responsabilidade por bens patrimoniais. Renderizado pelo dompdf.
 *
 * @var list<array> $bens
 * @var string $escola, $unidade, $responsavel, $documento, $cargo, $emissor
 */
$h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$moeda = static fn ($v): string => 'R$ ' . number_format((float) $v, 2, ',', '.');
$meses = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$total = array_sum(array_map(static fn ($b) => (float) $b['valor_aquisicao'], $bens));
$linha = '________________________________________';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<style>
    @page { size: A4 portrait; margin: 18mm 16mm 18mm 16mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #111; line-height: 1.45; }
    h1 { font-size: 13pt; text-align: center; margin: 0 0 1mm; text-transform: uppercase; letter-spacing: .5pt; }
    .escola { text-align: center; font-size: 10pt; font-weight: bold; margin-bottom: 1mm; }
    .sub { text-align: center; font-size: 8.5pt; color: #555; margin-bottom: 6mm; }
    p { margin: 0 0 3mm; text-align: justify; }
    table.bens { width: 100%; border-collapse: collapse; margin: 3mm 0 5mm; font-size: 8pt; }
    table.bens th { background: #f0f0f0; text-align: left; padding: 1.5mm; border: .3mm solid #bbb; }
    table.bens td { padding: 1.5mm; border: .3mm solid #ccc; vertical-align: top; }
    .dir { text-align: right; white-space: nowrap; }
    .assin { width: 100%; margin-top: 16mm; }
    .assin td { width: 50%; text-align: center; font-size: 8.5pt; padding: 0 4mm; vertical-align: top; }
    .rodape { margin-top: 10mm; font-size: 7pt; color: #777; text-align: center; }
</style>
</head>
<body>
    <div class="escola"><?= $h($escola) ?></div>
    <h1>Termo de responsabilidade</h1>
    <div class="sub">Guarda e uso de bens patrimoniais<?= $unidade !== '' ? ' · ' . $h($unidade) : '' ?></div>

    <p>
        Eu, <b><?= $responsavel !== '' ? $h($responsavel) : $linha ?></b><?= $documento !== '' ? ', CPF/matrícula <b>' . $h($documento) . '</b>' : '' ?><?= $cargo !== '' ? ', ' . $h($cargo) : '' ?>,
        declaro ter recebido de <b><?= $h($escola) ?></b> os bens patrimoniais relacionados abaixo, em perfeito estado de
        conservação e funcionamento, salvo o que estiver anotado nas observações.
    </p>

    <table class="bens">
        <thead>
            <tr>
                <th style="width: 18%">Nº patrimônio</th>
                <th>Descrição</th>
                <th style="width: 20%">Marca / modelo / série</th>
                <th style="width: 18%">Ambiente</th>
                <th style="width: 13%" class="dir">Valor</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($bens as $b): ?>
                <tr>
                    <td><?= $h($b['numero_patrimonio']) ?></td>
                    <td><?= $h($b['descricao']) ?></td>
                    <td><?= $h(implode(' · ', array_filter([trim(($b['marca'] ?? '') . ' ' . ($b['modelo'] ?? '')), $b['numero_serie'] ?? '']))) ?></td>
                    <td><?= $h($b['ambiente_nome'] ?? '') ?></td>
                    <td class="dir"><?= $moeda($b['valor_aquisicao']) ?></td>
                </tr>
            <?php endforeach; ?>
            <tr>
                <td colspan="4" class="dir"><b><?= count($bens) ?> bem(ns) · total</b></td>
                <td class="dir"><b><?= $moeda($total) ?></b></td>
            </tr>
        </tbody>
    </table>

    <p>Comprometo-me a:</p>
    <p>
        1. zelar pela guarda, conservação e uso adequado dos bens, usando-os somente nas atividades da escola;<br>
        2. não retirar, emprestar ou transferir os bens sem registro no setor de patrimônio;<br>
        3. comunicar de imediato qualquer dano, defeito, extravio, furto ou roubo, com boletim de ocorrência quando for o caso;<br>
        4. devolver os bens quando solicitado ou ao deixar a função, no estado em que os recebi, ressalvado o desgaste natural de uso.
    </p>
    <p>
        Estou ciente de que poderei responder pelos danos ou pelo extravio causados por uso indevido, negligência ou descumprimento
        destas obrigações, conforme as normas da escola e a legislação aplicável.
    </p>

    <p style="margin-top: 6mm;">____________________, <?= (int) date('d') ?> de <?= $meses[(int) date('n')] ?> de <?= date('Y') ?>.</p>

    <table class="assin">
        <tr>
            <td><?= $linha ?><br><b><?= $h($responsavel !== '' ? $responsavel : 'Responsável') ?></b><br>Responsável pelos bens</td>
            <td><?= $linha ?><br><b><?= $h($emissor !== '' ? $emissor : 'Setor de patrimônio') ?></b><br>Pela escola</td>
        </tr>
    </table>

    <div class="rodape">Emitido pelo EducaTudo em <?= date('d/m/Y H:i') ?>.</div>
</body>
</html>
