<?php

namespace App\Modulos\Cnab\Bb\Services;

use App\Core\Database;
use App\Modulos\Cnab\Bb\Layout\GeradorCnab240Bb;
use App\Modulos\Cnab\Bb\Models\CnabCarteira;
use Dompdf\Dompdf;
use Dompdf\Options;

class CnabBoletoService
{
    /** @var Database */
    private $db;
    private GeradorCnab240Bb $gerador;
    private CnabCarteira $carteiras;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->gerador = new GeradorCnab240Bb();
        $this->carteiras = new CnabCarteira();
    }

    /** @return array{titulo:array<string,mixed>,carteira:array<string,mixed>,boleto:array<string,string>} */
    public function preparar(int $tituloId): array
    {
        $titulo = $this->db->fetch('SELECT * FROM cnab_titulos WHERE id = :id LIMIT 1', ['id' => $tituloId]);
        if (!$titulo) {
            throw new \InvalidArgumentException('Título não encontrado.');
        }
        if (empty($titulo['pdf_liberado']) || ($titulo['status_bancario'] ?? '') !== 'registrado') {
            if (!in_array($titulo['status_bancario'], ['registrado', 'liquidado'], true) || empty($titulo['pdf_liberado'])) {
                throw new \InvalidArgumentException('PDF só é liberado após registro confirmado no retorno.');
            }
        }
        $carteira = $this->carteiras->buscarPorId((int) $titulo['carteira_id']);
        if ($carteira === null) {
            throw new \InvalidArgumentException('Carteira ausente.');
        }
        $boleto = $this->gerador->montarBoleto($carteira, $titulo);
        $this->db->execute(
            'UPDATE cnab_titulos SET codigo_barras = :cb, linha_digitavel = :ld WHERE id = :id',
            ['cb' => $boleto['codigo_barras'], 'ld' => $boleto['linha_digitavel'], 'id' => $tituloId]
        );
        return ['titulo' => $titulo, 'carteira' => $carteira, 'boleto' => $boleto];
    }

    public function pdf(int $tituloId): string
    {
        $dados = $this->preparar($tituloId);
        $t = $dados['titulo'];
        $c = $dados['carteira'];
        $b = $dados['boleto'];
        $esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $html = '<html><head><meta charset="utf-8"><style>
            body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#111}
            .box{border:1px solid #333;padding:10px;margin-bottom:12px}
            .tit{font-size:14px;font-weight:bold;margin-bottom:6px}
            .linha{font-size:13px;letter-spacing:0.5px;margin:8px 0}
            .muted{color:#555;font-size:10px}
        </style></head><body>
        <div class="box">
          <div class="tit">Boleto bancário — Banco do Brasil (001-9)</div>
          <div>Beneficiário: ' . $esc($c['nome_beneficiario']) . ' · Doc: ' . $esc($c['documento_beneficiario']) . '</div>
          <div>Agência/Conta: ' . $esc($c['agencia']) . ' / ' . $esc($c['numero_conta']) . '-' . $esc($c['digito_conta'] ?? '') . '</div>
          <div>Nosso Número: ' . $esc($t['nosso_numero']) . ' · Seu Número: ' . $esc($t['seu_numero']) . '</div>
          <div>Vencimento: ' . $esc(date('d/m/Y', strtotime($t['data_vencimento']))) . ' · Valor: R$ ' . $esc(number_format((float)$t['valor_nominal'], 2, ',', '.')) . '</div>
          <div>Pagador: ' . $esc($t['pagador_nome']) . ' · Doc: ' . $esc($t['pagador_documento']) . '</div>
          <div class="linha">Linha digitável: ' . $esc($b['linha_digitavel']) . '</div>
          <div class="muted">Código de barras: ' . $esc($b['codigo_barras']) . '</div>
          <p class="muted">Renderização ITF visual completa depende de homologação da modalidade. Este PDF espelha os dados da remessa.</p>
        </div>
        </body></html>';

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        return $dompdf->output();
    }
}
