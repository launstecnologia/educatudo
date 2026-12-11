<?php

namespace App\Modulos\Cnab\Bb\Services;

use App\Core\Database;
use App\Core\LayoutHelper;
use App\Modulos\Cnab\Bb\Models\CnabCarteira;
use App\Modulos\Cnab\Bb\Util\CnabBoletoCodigo;
use App\Modulos\Cnab\Bb\Util\CnabCodigoBarrasItf;
use App\Modulos\Cnab\Bb\Util\CnabLogoBb;
use Dompdf\Dompdf;
use Dompdf\Options;

class CnabBoletoService
{
    /** @var Database */
    private $db;
    private CnabCarteira $carteiras;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->carteiras = new CnabCarteira();
    }

    /**
     * Monta dados do boleto a partir do título CNAB (mesmo Nosso Número da remessa).
     *
     * @return array{titulo:array<string,mixed>,carteira:array<string,mixed>,boleto:array<string,string>,ctx:array<string,mixed>,modo:string}
     */
    public function preparar(int $tituloId, bool $permitirTeste = false): array
    {
        $titulo = $this->db->fetch('SELECT * FROM cnab_titulos WHERE id = :id LIMIT 1', ['id' => $tituloId]);
        if (!$titulo) {
            throw new \InvalidArgumentException('Título não encontrado.');
        }

        $oficial = CnabTituloService::pdfDisponivel($titulo);
        if (!$oficial && !$permitirTeste) {
            throw new \InvalidArgumentException('Boleto disponível somente após confirmação do registro bancário.');
        }

        $carteira = $this->carteiras->buscarPorId((int) $titulo['carteira_id']);
        if ($carteira === null) {
            throw new \InvalidArgumentException('Carteira ausente.');
        }
        $carteira = $this->comBeneficiario($carteira, $titulo);

        $boleto = CnabBoletoCodigo::montar($carteira, $titulo);
        $boleto['barras_data_uri'] = CnabCodigoBarrasItf::pngDataUri($boleto['codigo_barras'], 50, 1.2);

        if ($oficial) {
            $this->db->query(
                'UPDATE cnab_titulos SET codigo_barras = :cb, linha_digitavel = :ld WHERE id = :id',
                [
                    'cb' => $boleto['codigo_barras'],
                    'ld' => $boleto['linha_digitavel'],
                    'id' => $tituloId,
                ]
            );
        }

        return [
            'titulo' => $titulo,
            'carteira' => $carteira,
            'boleto' => $boleto,
            'ctx' => $this->contextoRecibo($titulo, $carteira),
            'modo' => $oficial ? 'oficial' : 'teste',
        ];
    }

    public function pdf(int $tituloId, bool $permitirTeste = false, string $formato = 'a4'): string
    {
        $dados = $this->preparar($tituloId, $permitirTeste);
        return $this->renderPdf([$dados], $formato);
    }

    /**
     * @param list<int> $tituloIds
     */
    public function pdfLote(array $tituloIds, bool $permitirTeste = false, string $formato = 'a4'): string
    {
        $paginas = [];
        foreach ($tituloIds as $id) {
            $id = (int) $id;
            if ($id <= 0) {
                continue;
            }
            $paginas[] = $this->preparar($id, $permitirTeste);
        }
        if ($paginas === []) {
            throw new \InvalidArgumentException('Nenhum título válido para o lote.');
        }
        return $this->renderPdf($paginas, $formato === 'carne' ? 'carne' : 'a4');
    }

    /**
     * PDF do boleto registrado pela API (EmissaoParcelaBancaria::paginaBoleto): a mesma ficha do CNAB, com o Pix.
     *
     * @param array<string,mixed> $pagina
     */
    public function pdfDaApi(array $pagina): string
    {
        $carteira = $pagina['carteira'];
        $b = $pagina['beneficiario'] ?? [];
        $endereco = implode(' — ', array_filter([
            trim(implode(', ', array_filter([trim((string) ($b['endereco'] ?? '')), trim((string) ($b['numero'] ?? '')), trim((string) ($b['bairro'] ?? ''))]))),
            trim((string) ($b['municipio'] ?? '')) . (!empty($b['uf']) ? '/' . $b['uf'] : ''),
            !empty($b['cep']) ? 'CEP ' . $b['cep'] : '',
        ]));
        if ($endereco !== '') {
            $carteira['endereco_beneficiario'] = $endereco;
        }
        $boleto = $pagina['boleto'];
        $boleto['barras_data_uri'] = CnabCodigoBarrasItf::pngDataUri($boleto['codigo_barras'], 50, 1.2);
        $ctx = $this->contextoRecibo($pagina['titulo'], $carteira);
        $ctx['aluno_nome'] = (string) ($pagina['aluno_nome'] ?? '');
        $ctx['descricao'] = (string) ($pagina['descricao'] ?? '');
        $ctx['pix_copia_cola'] = (string) ($pagina['pix'] ?? '');
        $ctx['pix_qr_data_uri'] = self::qrPix($ctx['pix_copia_cola']);

        return self::renderPdfEstatico([[
            'titulo' => $pagina['titulo'],
            'carteira' => $carteira,
            'boleto' => $boleto,
            'ctx' => $ctx,
            'modo' => (string) ($pagina['modo'] ?? 'teste'),
        ]], 'a4');
    }

    private static function qrPix(string $copia): string
    {
        if ($copia === '') {
            return '';
        }
        try {
            $png = (new \chillerlan\QRCode\QRCode(new \chillerlan\QRCode\QROptions([
                'outputType' => \chillerlan\QRCode\QRCode::OUTPUT_IMAGE_PNG,
                'eccLevel' => \chillerlan\QRCode\QRCode::ECC_M,
                'scale' => 4,
                'outputBase64' => true,
            ])))->render($copia);
        } catch (\Throwable $e) {
            return '';
        }
        if (!is_string($png) || $png === '') {
            return '';
        }
        return str_starts_with($png, 'data:image/') ? $png : 'data:image/png;base64,' . base64_encode($png);
    }

    /**
     * Demonstração offline (sem banco) — dados fictícios.
     *
     * @param array<string,mixed>|null $override
     */
    public static function pdfDemonstracao(?array $override = null): string
    {
        $carteira = array_merge([
            'convenio' => '1234567',
            'carteira_cobranca' => '17',
            'variacao' => '019',
            'agencia' => '1234',
            'digito_agencia' => '5',
            'numero_conta' => '12345678',
            'digito_conta' => '9',
            'nome_beneficiario' => 'ESCOLA DEMO EDUCATUDO LTDA',
            'documento_beneficiario' => '12.345.678/0001-90',
        ], $override['carteira'] ?? []);

        $titulo = array_merge([
            'nosso_numero' => '0000000123',
            'seu_numero' => 'P1001',
            'valor_nominal' => 350.00,
            'valor_desconto' => 10.00,
            'data_desconto' => date('Y-m-d', strtotime('+5 days')),
            'valor_juros_dia' => 1.16,
            'valor_multa' => 7.00,
            'data_vencimento' => date('Y-m-d', strtotime('+15 days')),
            'pagador_nome' => 'MARIA RESPONSAVEL DEMO',
            'pagador_documento' => '12345678909',
            'pagador_logradouro' => 'RUA DAS FLORES 100',
            'pagador_bairro' => 'CENTRO',
            'pagador_cep' => '01310100',
            'pagador_cidade' => 'SAO PAULO',
            'pagador_uf' => 'SP',
        ], $override['titulo'] ?? []);

        $boleto = CnabBoletoCodigo::montar($carteira, $titulo);
        $boleto['barras_data_uri'] = CnabCodigoBarrasItf::pngDataUri($boleto['codigo_barras'], 50, 1.2);

        $dados = [
            'titulo' => $titulo,
            'carteira' => $carteira,
            'boleto' => $boleto,
            'ctx' => [
                'aluno_nome' => 'João Aluno Demo',
                'competencia' => date('m/Y'),
                'descricao' => 'Mensalidade escolar — demonstração',
                'instrucoes' => [
                    'Após o vencimento cobrar mora e multa conforme contrato.',
                    'Não receber pagamento em cheque.',
                    'Boleto de DEMONSTRAÇÃO — NÃO PAGÁVEL.',
                ],
                'logo_data_uri' => '',
                'logo_bb_data_uri' => CnabLogoBb::pngDataUri(),
            ],
            'modo' => 'teste',
        ];

        return self::renderPdfEstatico([$dados], 'a4');
    }

    /**
     * @param list<array{titulo:array,carteira:array,boleto:array,ctx:array,modo:string}> $paginas
     */
    private function renderPdf(array $paginas, string $formato): string
    {
        return self::renderPdfEstatico($paginas, $formato);
    }

    /**
     * @param list<array{titulo:array,carteira:array,boleto:array,ctx:array,modo:string}> $paginas
     */
    private static function renderPdfEstatico(array $paginas, string $formato): string
    {
        $fichas = '';
        foreach ($paginas as $i => $p) {
            $boleto = $p['boleto'];
            $titulo = $p['titulo'];
            $carteira = $p['carteira'];
            $ctx = $p['ctx'];
            $modo = $p['modo'];
            $quebra = $i > 0 && $formato !== 'carne' ? '<div style="page-break-before:always"></div>' : '';
            if ($formato === 'carne' && $i > 0 && $i % 3 === 0) {
                $quebra = '<div style="page-break-before:always"></div>';
            }
            ob_start();
            include dirname(__DIR__) . '/Views/boleto/bb_ficha.php';
            $fichas .= $quebra . ob_get_clean();
        }

        $cssCarne = $formato === 'carne'
            ? '.ficha.carne{height:90mm;overflow:hidden;margin-bottom:4mm;page-break-inside:avoid}'
            : '';

        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>
            @page{margin:8mm}
            body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#000;margin:0}
            table{width:100%;border-collapse:collapse}
            td{border:1px solid #000;padding:2px 4px;vertical-align:top}
            .lbl{font-size:7px;text-transform:uppercase;color:#333}
            .topo td{border:none;border-bottom:2px solid #000;padding:4px}
            .corte{border-top:1px dashed #666;margin:6px 0;padding-top:2px;font-size:7px;color:#666;text-align:center}
            .barras{margin-top:6px;text-align:left}
            .cb-nums{font-size:7px;letter-spacing:1px;margin-top:2px}
            .ficha{position:relative}
            .marca-dagua{position:fixed;top:40%;left:10%;font-size:48px;color:rgba(200,0,0,0.18);transform:rotate(-30deg);font-weight:bold;z-index:10;pointer-events:none}
            .instrucoes{min-height:70px}
            ' . $cssCarne . '
        </style></head><body>' . $fichas . '</body></html>';

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        return $dompdf->output();
    }

    /**
     * @param array<string,mixed> $titulo
     * @param array<string,mixed> $carteira
     * @return array<string,mixed>
     */
    private function contextoRecibo(array $titulo, array $carteira): array
    {
        $snap = [];
        if (!empty($titulo['snapshot_json'])) {
            $decoded = json_decode((string) $titulo['snapshot_json'], true);
            if (is_array($decoded)) {
                $snap = $decoded;
            }
        }

        $aluno = (string) ($snap['aluno_nome'] ?? '');
        if ($aluno === '' && !empty($titulo['aluno_id'])) {
            $row = $this->db->fetch('SELECT nome FROM alunos WHERE id = :id LIMIT 1', ['id' => (int) $titulo['aluno_id']]);
            $aluno = (string) ($row['nome'] ?? '');
        }

        $competencia = '';
        if (!empty($titulo['data_vencimento'])) {
            $competencia = date('m/Y', strtotime((string) $titulo['data_vencimento']));
        }

        $descricao = (string) ($snap['descricao'] ?? '');
        $cfg = [];
        if (!empty($carteira['snapshot_config'])) {
            $decoded = json_decode((string) $carteira['snapshot_config'], true);
            if (is_array($decoded)) {
                $cfg = $decoded;
            }
        }

        $instrucoes = [];
        if (!empty($cfg['instrucoes']) && is_array($cfg['instrucoes'])) {
            foreach ($cfg['instrucoes'] as $i) {
                $i = trim((string) $i);
                if ($i !== '') {
                    $instrucoes[] = $i;
                }
            }
        }
        if ($instrucoes === []) {
            $instrucoes = [
                'Não receber após o vencimento sem juros e multa.',
                'Em caso de dúvidas, contate a secretaria da escola.',
            ];
        }
        if ((float) ($titulo['valor_juros_dia'] ?? 0) > 0) {
            $instrucoes[] = 'Juros de mora: R$ ' . number_format((float) $titulo['valor_juros_dia'], 2, ',', '.') . ' ao dia.';
        }
        if ((float) ($titulo['valor_multa'] ?? 0) > 0) {
            $instrucoes[] = 'Multa: R$ ' . number_format((float) $titulo['valor_multa'], 2, ',', '.') . '.';
        }

        $enderecoBenef = trim((string) ($carteira['endereco_beneficiario'] ?? ''));
        if ($enderecoBenef === '') {
            $enderecoBenef = trim((string) ($cfg['endereco_beneficiario'] ?? ''));
        }
        if ($enderecoBenef === '') {
            try {
                $partes = array_filter([
                    trim((string) LayoutHelper::get('escola_endereco', '')),
                    trim((string) LayoutHelper::get('escola_cidade', '')),
                    trim((string) LayoutHelper::get('escola_uf', '')),
                    trim((string) LayoutHelper::get('escola_cep', '')),
                ]);
                $enderecoBenef = implode(' — ', $partes);
            } catch (\Throwable $e) {
                $enderecoBenef = '';
            }
        }

        return [
            'aluno_nome' => $aluno,
            'competencia' => $competencia,
            'descricao' => $descricao,
            'instrucoes' => $instrucoes,
            'endereco_beneficiario' => $enderecoBenef,
            'logo_data_uri' => $this->logoEscolaDataUri(),
            'logo_bb_data_uri' => CnabLogoBb::pngDataUri(),
        ];
    }

    /**
     * Beneficiário do boleto: o snapshot gravado na emissão; título antigo sem snapshot usa a unidade atual.
     *
     * @param array<string,mixed> $carteira
     * @param array<string,mixed> $titulo
     * @return array<string,mixed>
     */
    private function comBeneficiario(array $carteira, array $titulo): array
    {
        $beneficiarios = new CnabBeneficiarioService();
        $snap = json_decode((string) ($titulo['snapshot_json'] ?? ''), true);
        $beneficiario = is_array($snap) ? ($snap['beneficiario'] ?? null) : null;
        if (is_array($beneficiario) && (string) ($beneficiario['documento'] ?? '') !== '') {
            return $beneficiarios->aplicarSnapshot($carteira, $beneficiario);
        }
        return $beneficiarios->aplicar($carteira);
    }

    private function logoEscolaDataUri(): string
    {
        try {
            $url = (string) LayoutHelper::getDocumentLogoUrl();
        } catch (\Throwable $e) {
            return '';
        }
        if ($url === '') {
            return '';
        }

        // Caminho local relativo a public/
        $path = $url;
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            $parts = parse_url($path);
            $path = (string) ($parts['path'] ?? '');
        }
        $path = ltrim($path, '/');
        $candidatos = [];
        if (defined('BASE_PATH')) {
            $candidatos[] = rtrim((string) BASE_PATH, '/') . '/public/' . $path;
            $candidatos[] = rtrim((string) BASE_PATH, '/') . '/' . $path;
        }
        $candidatos[] = dirname(__DIR__, 5) . '/public/' . $path;
        $candidatos[] = dirname(__DIR__, 4) . '/public/' . $path;

        foreach ($candidatos as $file) {
            if (is_file($file) && is_readable($file)) {
                $mime = 'image/png';
                $fi = new \finfo(FILEINFO_MIME_TYPE);
                $detected = $fi->file($file);
                if (is_string($detected) && str_starts_with($detected, 'image/')) {
                    $mime = $detected;
                }
                $bin = file_get_contents($file);
                if ($bin === false) {
                    continue;
                }
                return 'data:' . $mime . ';base64,' . base64_encode($bin);
            }
        }
        return '';
    }
}
