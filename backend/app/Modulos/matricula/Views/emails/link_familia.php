<?php
/**
 * E-mail com o link do portal da família (termo enviado, ficha liberada, pendência, contrato enviado).
 * Renderizar com ob_start() + include e enviar como HTML.
 *
 * Variáveis:
 * - $nome_escola, $cor_primaria (hex, opcional), $cor_primaria_texto (hex, opcional)
 * - $resp_nome, $aluno_nome
 * - $assunto_texto   frase principal (ex.: "A ficha de matrícula foi liberada.")
 * - $mensagem        texto adicional (opcional; ex.: descrição da pendência)
 * - $rotulo_botao    padrão "Acompanhar matrícula"
 * - $url_portal
 */
$esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$cor = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($cor_primaria ?? '')) ? (string) $cor_primaria : '#4f46e5';
$corTexto = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($cor_primaria_texto ?? '')) ? (string) $cor_primaria_texto : '#ffffff';
$url = (string) ($url_portal ?? '');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Matrícula — <?= $esc($aluno_nome ?? '') ?></title>
</head>
<body style="margin:0;padding:0;background-color:#f8fafc;font-family:Arial,Helvetica,sans-serif;color:#111827;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f8fafc;padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background-color:#ffffff;border:1px solid #e5e7eb;border-radius:12px;">
                <tr>
                    <td style="padding:20px 24px;border-bottom:1px solid #f3f4f6;font-size:16px;font-weight:bold;color:#111827;">
                        <?= $esc($nome_escola ?? 'Secretaria escolar') ?>
                    </td>
                </tr>
                <tr>
                    <td style="padding:24px;">
                        <p style="margin:0 0 12px;font-size:15px;">Olá, <?= $esc($resp_nome ?? '') ?>.</p>
                        <p style="margin:0 0 12px;font-size:15px;line-height:1.5;">
                            <?= $esc($assunto_texto ?? 'Há uma atualização na matrícula.') ?>
                            Aluno: <strong><?= $esc($aluno_nome ?? '') ?></strong>.
                        </p>
                        <?php if (!empty($mensagem)): ?>
                        <p style="margin:0 0 20px;padding:12px 14px;background-color:#f9fafb;border-left:3px solid <?= $esc($cor) ?>;font-size:14px;line-height:1.5;color:#374151;">
                            <?= nl2br($esc($mensagem)) ?>
                        </p>
                        <?php endif; ?>
                        <?php if ($url !== ''): ?>
                        <p style="margin:20px 0;text-align:center;">
                            <a href="<?= $esc($url) ?>" style="display:inline-block;padding:14px 28px;border-radius:10px;background-color:<?= $esc($cor) ?>;color:<?= $esc($corTexto) ?>;font-size:15px;font-weight:bold;text-decoration:none;">
                                <?= $esc($rotulo_botao ?? 'Acompanhar matrícula') ?>
                            </a>
                        </p>
                        <p style="margin:0;font-size:12px;color:#6b7280;line-height:1.5;">
                            Se o botão não abrir, copie este endereço no navegador:<br>
                            <span style="word-break:break-all;color:#374151;"><?= $esc($url) ?></span>
                        </p>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td style="padding:16px 24px;border-top:1px solid #f3f4f6;font-size:11px;color:#9ca3af;">
                        Este link é pessoal. Não encaminhe para outras pessoas.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
