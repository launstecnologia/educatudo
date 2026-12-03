<?php
/**
 * E-mail genérico da esteira (termo, contrato, avisos com CTA).
 *
 * Variáveis:
 * - $nome_escola, $logo_url, $cor_primaria, $cor_primaria_texto
 * - $titulo
 * - $paragrafos   string[]
 * - $link_url, $link_texto (opcionais)
 */
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$cor = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($cor_primaria ?? '')) ? (string) $cor_primaria : '#0B2447';
$corTexto = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($cor_primaria_texto ?? '')) ? (string) $cor_primaria_texto : '#ffffff';
$url = trim((string) ($link_url ?? ''));
$paragrafos = is_array($paragrafos ?? null) ? $paragrafos : [];
$titulo = (string) ($titulo ?? '');
$nomeEscola = trim((string) ($nome_escola ?? 'Secretaria escolar'));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $esc($titulo !== '' ? $titulo : $nomeEscola) ?></title>
</head>
<body style="margin:0;padding:0;background-color:#eef2f7;font-family:Arial,Helvetica,sans-serif;color:#111827;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#eef2f7;padding:28px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background-color:#ffffff;border:1px solid #e5e7eb;border-radius:14px;overflow:hidden;box-shadow:0 8px 24px rgba(15,23,42,0.06);">
                <?php require __DIR__ . '/_cabecalho.php'; ?>
                <tr>
                    <td style="padding:28px 24px 8px;">
                        <?php if ($titulo !== ''): ?>
                        <h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;font-weight:bold;color:#0f172a;">
                            <?= $esc($titulo) ?>
                        </h1>
                        <?php endif; ?>
                        <?php foreach ($paragrafos as $p): ?>
                        <p style="margin:0 0 14px;font-size:15px;line-height:1.6;color:#334155;">
                            <?= $esc((string) $p) ?>
                        </p>
                        <?php endforeach; ?>
                        <?php if ($url !== ''): ?>
                        <table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0 8px;">
                            <tr>
                                <td align="center" bgcolor="<?= $esc($cor) ?>" style="border-radius:10px;">
                                    <a href="<?= $esc($url) ?>" style="display:inline-block;padding:14px 28px;border-radius:10px;background-color:<?= $esc($cor) ?>;color:<?= $esc($corTexto) ?>;font-size:15px;font-weight:bold;text-decoration:none;letter-spacing:0.01em;">
                                        <?= $esc($link_texto ?? 'Abrir') ?>
                                    </a>
                                </td>
                            </tr>
                        </table>
                        <p style="margin:12px 0 0;font-size:12px;line-height:1.5;color:#64748b;">
                            Se o botão não abrir, copie este endereço no navegador:<br>
                            <span style="word-break:break-all;color:#334155;"><?= $esc($url) ?></span>
                        </p>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td style="padding:18px 24px 22px;border-top:1px solid #f1f5f9;font-size:11px;line-height:1.5;color:#94a3b8;">
                        Mensagem automática de <?= $esc($nomeEscola) ?>. Não responda a este e-mail.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
