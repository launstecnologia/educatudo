<?php
/** Ícone Banco do Brasil — uso em botões/links de boleto. */
$bbSize = (int) ($bbSize ?? 16);
$bbUrl = (defined('URL') ? URL : '') . '/static/images/banco-do-brasil.svg';
?>
<img src="<?= htmlspecialchars($bbUrl, ENT_QUOTES, 'UTF-8') ?>"
     width="<?= $bbSize ?>"
     height="<?= $bbSize ?>"
     alt="Banco do Brasil"
     class="inline-block flex-shrink-0 rounded-sm"
     style="width:<?= $bbSize ?>px;height:<?= $bbSize ?>px;object-fit:contain">
