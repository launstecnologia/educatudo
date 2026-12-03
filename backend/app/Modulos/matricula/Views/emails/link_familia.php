<?php
/**
 * E-mail com o link do portal da família (termo enviado, ficha liberada, pendência, contrato enviado).
 * Renderizar com ob_start() + include e enviar como HTML.
 *
 * Variáveis:
 * - $nome_escola, $logo_url, $cor_primaria, $cor_primaria_texto
 * - $resp_nome, $aluno_nome
 * - $assunto_texto   frase principal (ex.: "A ficha de matrícula foi liberada.")
 * - $mensagem        texto adicional (opcional; ex.: descrição da pendência)
 * - $rotulo_botao    padrão "Acompanhar matrícula"
 * - $url_portal
 */
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$cor = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($cor_primaria ?? '')) ? (string) $cor_primaria : '#0B2447';
$corTexto = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($cor_primaria_texto ?? '')) ? (string) $cor_primaria_texto : '#ffffff';
$url = (string) ($url_portal ?? '');
$nomeEscola = trim((string) ($nome_escola ?? 'Secretaria escolar'));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Matrícula — <?= $esc($aluno_nome ?? '') ?></title>
</head>
<body style="margin:0;padding:0;background-color:#eef2f7;font-family:Arial,Helvetica,sans-serif;color:#111827;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#eef2f7;padding:28px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background-color:#ffffff;border:1px solid #e5e7eb;border-radius:14px;overflow:hidden;box-shadow:0 8px 24px rgba(15,23,42,0.06);">
                <?php require __DIR__ . '/_cabecalho.php'; ?>
                <tr>
                    <td style="padding:28px 24px 8px;">
                        <p style="margin:0 0 12px;font-size:15px;color:#334155;">Olá, <?= $esc($resp_nome ?? '') ?>.</p>
                        <p style="margin:0 0 12px;font-size:15px;line-height:1.6;color:#334155;">
                            <?= $esc($assunto_texto ?? 'Há uma atualização na matrícula.') ?>
                            Aluno: <strong style="color:#0f172a;"><?= $esc($aluno_nome ?? '') ?></strong>.
                        </p>
                        <?php if (!empty($mensagem)): ?>
                        <p style="margin:0 0 20px;padding:12px 14px;background-color:#f8fafc;border-left:3px solid <?= $esc($cor) ?>;font-size:14px;line-height:1.55;color:#475569;">
                            <?= nl2br($esc($mensagem)) ?>
                        </p>
                        <?php endif; ?>
                        <?php if ($url !== ''): ?>
                        <table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0 8px;">
                            <tr>
                                <td align="center" bgcolor="<?= $esc($cor) ?>" style="border-radius:10px;">
                                    <a href="<?= $esc($url) ?>" style="display:inline-block;padding:14px 28px;border-radius:10px;background-color:<?= $esc($cor) ?>;color:<?= $esc($corTexto) ?>;font-size:15px;font-weight:bold;text-decoration:none;">
                                        <?= $esc($rotulo_botao ?? 'Acompanhar matrícula') ?>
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
                        Este link é pessoal. Não encaminhe para outras pessoas.<br>
                        Mensagem automática de <?= $esc($nomeEscola) ?>.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
