<?php
/**
 * Ficha de compensação BB — layout para Dompdf.
 * Variáveis: $boleto, $titulo, $carteira, $ctx, $modo ('oficial'|'teste'), $formato ('a4'|'carne')
 */
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$brl = static fn($v) => number_format((float) $v, 2, ',', '.');
$dt = static fn($d) => $d ? date('d/m/Y', strtotime((string) $d)) : '';
$modo = $modo ?? 'oficial';
$formato = $formato ?? 'a4';
$isTeste = $modo === 'teste';
$nn = $boleto['nosso_numero_impresso'] ?? ($titulo['nosso_numero'] ?? '');
$agenciaConta = trim(($carteira['agencia'] ?? '') . (!empty($carteira['digito_agencia']) ? '-' . $carteira['digito_agencia'] : ''))
    . ' / '
    . trim(($carteira['numero_conta'] ?? '') . (!empty($carteira['digito_conta']) ? '-' . $carteira['digito_conta'] : ''));
$instrucoes = $ctx['instrucoes'] ?? [];
$logoData = $ctx['logo_data_uri'] ?? '';
$bancoNome = (string) ($carteira['banco_nome'] ?? 'Banco do Brasil S.A.');
$bancoCodigo = (string) ($carteira['banco_codigo'] ?? '001-9');
// O logo guardado é o do BB: outro banco sai com o nome por extenso.
$logoBb = $bancoCodigo === '001-9' ? ($ctx['logo_bb_data_uri'] ?? '') : '';
$aluno = $ctx['aluno_nome'] ?? '';
$competencia = $ctx['competencia'] ?? '';
$descricao = $ctx['descricao'] ?? '';
$barrasImg = $boleto['barras_data_uri'] ?? '';
$linha = $boleto['linha_digitavel'] ?? '';
$linhaNums = $boleto['linha_digitavel_numeros'] ?? preg_replace('/\D+/', '', $linha);
$pixQr = $ctx['pix_qr_data_uri'] ?? '';
$pixCopia = $ctx['pix_copia_cola'] ?? '';
$hCarne = $formato === 'carne';
?>
<div class="ficha <?= $hCarne ? 'carne' : '' ?>">
  <?php if ($isTeste): ?>
  <div class="marca-dagua">NÃO PAGÁVEL</div>
  <?php endif; ?>

  <!-- Recibo do pagador -->
  <div class="recibo">
    <?php if ($logoData !== ''): ?>
    <div style="margin-bottom:4px">
      <img src="<?= $esc($logoData) ?>" alt="Logo escola" style="max-height:28px;max-width:120px">
    </div>
    <?php endif; ?>
    <table class="topo">
      <tr>
        <td class="banco" style="width:38%;vertical-align:middle;padding:4px 6px 4px 0;border:none;border-bottom:2px solid #000">
          <?php if ($logoBb !== ''): ?>
          <img src="<?= $esc($logoBb) ?>" alt="Banco do Brasil" style="height:28px;width:auto;max-width:190px;vertical-align:middle">
          <?php else: ?>
          <strong style="font-size:12px"><?= $esc($bancoNome) ?></strong>
          <?php endif; ?>
        </td>
        <td style="width:12%;border:none;border-bottom:2px solid #000;border-left:2px solid #000;border-right:2px solid #000;text-align:center;font-size:16px;font-weight:bold;vertical-align:middle;padding:2px 4px">
          <?= $esc($bancoCodigo) ?>
        </td>
        <td class="linha-dig" style="width:50%;border:none;border-bottom:2px solid #000;font-size:11px;font-weight:bold;letter-spacing:0.3px;padding-left:8px;vertical-align:middle">
          <?= $esc($linha) ?>
        </td>
      </tr>
    </table>

    <table class="campos">
      <tr>
        <td colspan="4"><span class="lbl">Beneficiário</span><br><?= $esc($carteira['nome_beneficiario'] ?? '') ?> — CNPJ/CPF <?= $esc($carteira['documento_beneficiario'] ?? '') ?><?php if (!empty($ctx['endereco_beneficiario'])): ?><br><?= $esc($ctx['endereco_beneficiario']) ?><?php endif; ?></td>
        <td style="width:22%"><span class="lbl">Vencimento</span><br><strong><?= $esc($dt($titulo['data_vencimento'] ?? '')) ?></strong></td>
      </tr>
      <tr>
        <td style="width:22%"><span class="lbl">Agência / Código do beneficiário</span><br><?= $esc($agenciaConta) ?></td>
        <td style="width:18%"><span class="lbl">Nosso Número</span><br><?= $esc($nn) ?></td>
        <td style="width:18%"><span class="lbl">Nº do documento</span><br><?= $esc($titulo['seu_numero'] ?? '') ?></td>
        <td style="width:20%"><span class="lbl">Espécie / Aceite</span><br>DM / N</td>
        <td><span class="lbl">Valor do documento</span><br><strong>R$ <?= $esc($brl($titulo['valor_nominal'] ?? 0)) ?></strong></td>
      </tr>
      <tr>
        <td colspan="5">
          <span class="lbl">Pagador</span><br>
          <?= $esc($titulo['pagador_nome'] ?? '') ?> — Doc. <?= $esc($titulo['pagador_documento'] ?? '') ?>
          <?php if ($aluno !== ''): ?><br>Aluno: <?= $esc($aluno) ?><?php endif; ?>
          <?php if ($competencia !== ''): ?> · Competência: <?= $esc($competencia) ?><?php endif; ?>
          <?php if ($descricao !== ''): ?><br><?= $esc($descricao) ?><?php endif; ?>
        </td>
      </tr>
    </table>
    <div class="corte">✂ Recibo do pagador — corte aqui</div>
  </div>

  <!-- Ficha de compensação -->
  <div class="compensacao">
    <table class="topo">
      <tr>
        <td class="banco" style="width:38%;vertical-align:middle;padding:4px 6px 4px 0;border:none;border-bottom:2px solid #000">
          <?php if ($logoBb !== ''): ?>
          <img src="<?= $esc($logoBb) ?>" alt="Banco do Brasil" style="height:28px;width:auto;max-width:190px;vertical-align:middle">
          <?php else: ?>
          <strong style="font-size:12px"><?= $esc($bancoNome) ?></strong>
          <?php endif; ?>
        </td>
        <td style="width:12%;border:none;border-bottom:2px solid #000;border-left:2px solid #000;border-right:2px solid #000;text-align:center;font-size:16px;font-weight:bold;vertical-align:middle;padding:2px 4px">
          <?= $esc($bancoCodigo) ?>
        </td>
        <td class="linha-dig" style="width:50%;border:none;border-bottom:2px solid #000;font-size:12px;font-weight:bold;letter-spacing:0.4px;padding-left:8px;vertical-align:middle">
          <?= $esc($linha) ?>
        </td>
      </tr>
    </table>

    <table class="campos">
      <tr>
        <td colspan="5"><span class="lbl">Local de pagamento</span><br>Pagável em qualquer banco.</td>
        <td style="width:22%"><span class="lbl">Vencimento</span><br><strong><?= $esc($dt($titulo['data_vencimento'] ?? '')) ?></strong></td>
      </tr>
      <tr>
        <td colspan="5"><span class="lbl">Beneficiário</span><br><?= $esc($carteira['nome_beneficiario'] ?? '') ?> — <?= $esc($carteira['documento_beneficiario'] ?? '') ?></td>
        <td><span class="lbl">Agência/Código beneficiário</span><br><?= $esc($agenciaConta) ?></td>
      </tr>
      <tr>
        <td style="width:16%"><span class="lbl">Data do documento</span><br><?= $esc(date('d/m/Y')) ?></td>
        <td style="width:16%"><span class="lbl">Nº documento</span><br><?= $esc($titulo['seu_numero'] ?? '') ?></td>
        <td style="width:12%"><span class="lbl">Espécie</span><br>DM</td>
        <td style="width:12%"><span class="lbl">Aceite</span><br>N</td>
        <td style="width:16%"><span class="lbl">Data process.</span><br><?= $esc(date('d/m/Y')) ?></td>
        <td><span class="lbl">Nosso Número</span><br><?= $esc($nn) ?></td>
      </tr>
      <tr>
        <td><span class="lbl">Uso do banco</span><br>&nbsp;</td>
        <td><span class="lbl">Carteira</span><br><?= $esc($carteira['carteira_cobranca'] ?? '') ?><?= !empty($carteira['variacao']) ? '/' . $esc($carteira['variacao']) : '' ?></td>
        <td><span class="lbl">Espécie moeda</span><br>R$</td>
        <td><span class="lbl">Qtde</span><br>&nbsp;</td>
        <td><span class="lbl">Valor</span><br>&nbsp;</td>
        <td><span class="lbl">(=) Valor do documento</span><br><strong>R$ <?= $esc($brl($titulo['valor_nominal'] ?? 0)) ?></strong></td>
      </tr>
      <tr>
        <td colspan="5" rowspan="5" class="instrucoes">
          <span class="lbl">Instruções (texto de responsabilidade do beneficiário)</span><br>
          <?php foreach ($instrucoes as $ins): ?>
          <div><?= $esc($ins) ?></div>
          <?php endforeach; ?>
          <?php if ($aluno !== ''): ?><div>Aluno: <?= $esc($aluno) ?></div><?php endif; ?>
          <?php if ($competencia !== ''): ?><div>Competência: <?= $esc($competencia) ?></div><?php endif; ?>
          <?php if ($descricao !== ''): ?><div><?= $esc($descricao) ?></div><?php endif; ?>
          <?php if ((float) ($titulo['valor_desconto'] ?? 0) > 0): ?>
          <div>Desconto: R$ <?= $esc($brl($titulo['valor_desconto'])) ?><?= !empty($titulo['data_desconto']) ? ' até ' . $esc($dt($titulo['data_desconto'])) : '' ?></div>
          <?php endif; ?>
          <?php if ((float) ($titulo['valor_juros_dia'] ?? 0) > 0): ?>
          <div>Juros de mora: R$ <?= $esc($brl($titulo['valor_juros_dia'])) ?> ao dia</div>
          <?php endif; ?>
          <?php if ((float) ($titulo['valor_multa'] ?? 0) > 0): ?>
          <div>Multa: R$ <?= $esc($brl($titulo['valor_multa'])) ?></div>
          <?php endif; ?>
        </td>
        <td><span class="lbl">(-) Descontos/Abatimentos</span><br><?= (float)($titulo['valor_desconto'] ?? 0) > 0 ? 'R$ ' . $esc($brl($titulo['valor_desconto'])) : '&nbsp;' ?></td>
      </tr>
      <tr><td><span class="lbl">(-) Outras deduções</span><br>&nbsp;</td></tr>
      <tr><td><span class="lbl">(+) Mora/Multa/Juros</span><br>&nbsp;</td></tr>
      <tr><td><span class="lbl">(+) Outros acréscimos</span><br>&nbsp;</td></tr>
      <tr><td><span class="lbl">(=) Valor cobrado</span><br>&nbsp;</td></tr>
      <tr>
        <td colspan="6">
          <span class="lbl">Pagador</span><br>
          <?= $esc($titulo['pagador_nome'] ?? '') ?> — <?= $esc($titulo['pagador_documento'] ?? '') ?><br>
          <?= $esc($titulo['pagador_logradouro'] ?? '') ?>
          <?= !empty($titulo['pagador_bairro']) ? ' — ' . $esc($titulo['pagador_bairro']) : '' ?>
          <?= !empty($titulo['pagador_cidade']) ? ' — ' . $esc($titulo['pagador_cidade']) . '/' . $esc($titulo['pagador_uf'] ?? '') : '' ?>
          <?= !empty($titulo['pagador_cep']) ? ' CEP ' . $esc($titulo['pagador_cep']) : '' ?>
        </td>
      </tr>
    </table>

    <table class="topo" style="border:none;margin-top:4px">
      <tr>
        <td style="border:none;width:70%">
          <div class="barras">
            <?php if ($barrasImg !== ''): ?>
            <img src="<?= $esc($barrasImg) ?>" alt="Código de barras" style="height:13mm;width:103mm;max-width:100%">
            <?php endif; ?>
          </div>
        </td>
        <td style="border:none;vertical-align:bottom;text-align:right;font-size:7px">
          Autenticação Mecânica — Ficha de Compensação
        </td>
      </tr>
    </table>
    <?php if ($pixQr !== '' || $pixCopia !== ''): ?>
    <div class="corte">Pague com Pix</div>
    <table class="topo" style="border:none">
      <tr>
        <?php if ($pixQr !== ''): ?>
        <td style="border:none;width:32mm"><img src="<?= $esc($pixQr) ?>" alt="QR Code Pix" style="width:30mm;height:30mm"></td>
        <?php endif; ?>
        <td style="border:none;vertical-align:top">
          <span class="lbl">Pix copia e cola</span><br>
          <span style="font-size:7px;word-break:break-all"><?= $esc($pixCopia) ?></span>
        </td>
      </tr>
    </table>
    <?php endif; ?>
  </div>
</div>
