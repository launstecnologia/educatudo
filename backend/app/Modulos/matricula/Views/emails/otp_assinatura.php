<?php
/**
 * E-mail com o código de assinatura (OTP) da esteira.
 * Renderizar com ob_start() + include e enviar como HTML.
 *
 * Variáveis:
 * - $nome_escola, $cor_primaria (hex, opcional)
 * - $assinante_nome
 * - $aluno_nome
 * - $documento        'termo' | 'contrato'
 * - $codigo           6 dígitos
 * - $validade_minutos int
 */
$esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$cor = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($cor_primaria ?? '')) ? (string) $cor_primaria : '#4f46e5';
$nomeDoc = ($documento ?? 'contrato') === 'termo' ? 'termo de pré-matrícula' : 'contrato de matrícula';
$validade = (int) ($validade_minutos ?? 10);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Código de assinatura</title>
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
                        <p style="margin:0 0 12px;font-size:15px;">Olá, <?= $esc($assinante_nome ?? '') ?>.</p>
                        <p style="margin:0 0 20px;font-size:15px;line-height:1.5;">
                            Use o código abaixo para assinar o <?= $esc($nomeDoc) ?> de <strong><?= $esc($aluno_nome ?? '') ?></strong>.
                        </p>
                        <p style="margin:0 0 20px;text-align:center;">
                            <span style="display:inline-block;padding:14px 24px;border-radius:10px;background-color:#f3f4f6;border:2px solid <?= $esc($cor) ?>;font-size:30px;font-weight:bold;letter-spacing:8px;font-family:'Courier New',monospace;color:#111827;">
                                <?= $esc($codigo ?? '') ?>
                            </span>
                        </p>
                        <p style="margin:0 0 8px;font-size:13px;color:#4b5563;">O código vale por <?= $validade ?> minutos e só pode ser usado uma vez.</p>
                        <p style="margin:0;font-size:13px;color:#4b5563;">Se você não pediu este código, ignore este e-mail e avise a secretaria.</p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:16px 24px;border-top:1px solid #f3f4f6;font-size:11px;color:#9ca3af;">
                        Nunca compartilhe este código. A escola não pede o código por telefone ou mensagem.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
