<?php
/**
 * Gera PDF de demonstração do boleto BB (dados fictícios, marca NÃO PAGÁVEL).
 *
 * Uso: php backend/scripts/cnab_bb_demo_boleto.php [caminho-saida.pdf]
 */

declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

use App\Modulos\Cnab\Bb\Services\CnabBoletoService;
use App\Modulos\Cnab\Bb\Util\CnabBoletoCodigo;

$out = $argv[1] ?? ($root . '/storage/tmp/boleto_bb_demo.pdf');
$dir = dirname($out);
if (!is_dir($dir)) {
    mkdir($dir, 0775, true);
}

$pdf = CnabBoletoService::pdfDemonstracao();
file_put_contents($out, $pdf);

$carteira = [
    'convenio' => '1234567',
    'carteira_cobranca' => '17',
    'agencia' => '1234',
    'numero_conta' => '12345678',
    'nome_beneficiario' => 'ESCOLA DEMO',
    'documento_beneficiario' => '12345678000190',
];
$titulo = [
    'nosso_numero' => '0000000123',
    'valor_nominal' => 350.00,
    'data_vencimento' => date('Y-m-d', strtotime('+15 days')),
];
$b = CnabBoletoCodigo::montar($carteira, $titulo);

echo "PDF: {$out} (" . strlen($pdf) . " bytes)\n";
echo "Código de barras (44): {$b['codigo_barras']}\n";
echo "Linha digitável (47): {$b['linha_digitavel']}\n";
echo "Campo livre (25): {$b['campo_livre']}\n";
echo "Nosso número impresso: {$b['nosso_numero_impresso']}\n";
echo "Fator vencimento: {$b['fator_vencimento']}\n";
echo "Validação DV: " . (CnabBoletoCodigo::validarBarrasELinha($b['codigo_barras'], $b['linha_digitavel']) ? 'OK' : 'FALHA') . "\n";
