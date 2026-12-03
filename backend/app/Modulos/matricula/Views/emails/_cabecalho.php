<?php
/**
 * Cabeçalho dos e-mails da esteira (logo + nome da escola).
 * Variáveis: $nome_escola, $logo_url (absoluta ou vazia), $cor_primaria (hex).
 */
$esc = $esc ?? static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$cor = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($cor_primaria ?? '')) ? (string) $cor_primaria : '#0B2447';
$nome = trim((string) ($nome_escola ?? 'Secretaria escolar'));
$logo = trim((string) ($logo_url ?? ''));
?>
<tr>
    <td style="padding:22px 24px 18px;border-bottom:3px solid <?= $esc($cor) ?>;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
            <tr>
                <td align="left" style="vertical-align:middle;">
                    <?php if ($logo !== ''): ?>
                    <img src="<?= $esc($logo) ?>" alt="<?= $esc($nome) ?>" width="160" style="display:block;max-width:160px;height:auto;border:0;outline:none;text-decoration:none;">
                    <?php else: ?>
                    <span style="font-size:18px;font-weight:bold;color:#111827;letter-spacing:-0.02em;"><?= $esc($nome) ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php if ($logo !== '' && $nome !== ''): ?>
            <tr>
                <td style="padding-top:10px;font-size:12px;color:#6b7280;letter-spacing:0.02em;">
                    <?= $esc($nome) ?>
                </td>
            </tr>
            <?php endif; ?>
        </table>
    </td>
</tr>
