<?php
/** Logo oficial Banco do Brasil (monograma azul). */
$bbSize = (int) ($bbSize ?? 16);
$bbUrl = (defined('URL') ? rtrim((string) URL, '/') : '') . '/static/images/banco-do-brasil.png';
?>
<img src="<?= htmlspecialchars($bbUrl, ENT_QUOTES, 'UTF-8') ?>"
     width="<?= $bbSize ?>"
     height="<?= $bbSize ?>"
     alt="Banco do Brasil"
     class="inline-block flex-shrink-0"
     style="width:<?= $bbSize ?>px;height:<?= $bbSize ?>px;object-fit:contain">
