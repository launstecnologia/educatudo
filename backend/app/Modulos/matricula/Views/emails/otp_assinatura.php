<?php
/**
 * E-mail com o código de assinatura (OTP) da esteira.
 * Renderizar com ob_start() + include e enviar como HTML.
 *
 * Variáveis:
 * - $nome_escola, $logo_url, $cor_primaria (hex, opcional)
 * - $assinante_nome
 * - $aluno_nome
 * - $documento        'termo' | 'contrato'
 * - $codigo           6 dígitos
 * - $validade_minutos int
 */
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$cor = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($cor_primaria ?? '')) ? (string) $cor_primaria : '#0B2447';
$nomeDoc = ($documento ?? 'contrato') === 'termo' ? 'termo de pré-matrícula' : 'contrato de matrícula';
$validade = (int) ($validade_minutos ?? 10);
$nomeEscola = trim((string) ($nome_escola ?? 'Secretaria escolar'));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Código de assinatura</title>
</head>
<body style="margin:0;padding:0;background-color:#eef2f7;font-family:Arial,Helvetica,sans-serif;color:#111827;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#eef2f7;padding:28px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background-color:#ffffff;border:1px solid #e5e7eb;border-radius:14px;overflow:hidden;box-shadow:0 8px 24px rgba(15,23,42,0.06);">
                <?php require __DIR__ . '/_cabecalho.php'; ?>
                <tr>
                    <td style="padding:28px 24px 8px;">
                        <p style="margin:0 0 12px;font-size:15px;color:#334155;">Olá, <?= $esc($assinante_nome ?? '') ?>.</p>
                        <p style="margin:0 0 20px;font-size:15px;line-height:1.6;color:#334155;">
                            Use o código abaixo para assinar o <?= $esc($nomeDoc) ?> de <strong style="color:#0f172a;"><?= $esc($aluno_nome ?? '') ?></strong>.
                        </p>
                        <p style="margin:0 0 20px;text-align:center;">
                            <span style="display:inline-block;padding:16px 28px;border-radius:12px;background-color:#f8fafc;border:2px solid <?= $esc($cor) ?>;font-size:32px;font-weight:bold;letter-spacing:10px;font-family:'Courier New',monospace;color:#0f172a;">
                                <?= $esc($codigo ?? '') ?>
                            </span>
                        </p>
                        <p style="margin:0 0 8px;font-size:13px;color:#64748b;">O código vale por <?= $validade ?> minutos e só pode ser usado uma vez.</p>
                        <p style="margin:0 0 8px;font-size:13px;color:#64748b;">Se você não pediu este código, ignore este e-mail e avise a secretaria.</p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:18px 24px 22px;border-top:1px solid #f1f5f9;font-size:11px;line-height:1.5;color:#94a3b8;">
                        Nunca compartilhe este código. A escola não pede o código por telefone ou mensagem.<br>
                        Mensagem automática de <?= $esc($nomeEscola) ?>.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
