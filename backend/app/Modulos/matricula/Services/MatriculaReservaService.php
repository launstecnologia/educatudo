<?php

namespace App\Modulos\Matricula\Services;

use App\Core\Database;
use App\Infra\Services\EvolutionApiService;
use App\Modulos\Matricula\Models\MatriculaInteracao;
use App\Modulos\Matricula\Models\MatriculaProcesso;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Reserva após a visita: gera PIX da entrada, acompanha o pagamento e monta o envio do termo (e-mail + WhatsApp).
 */
class MatriculaReservaService
{
    public const FORMAS = ['pix', 'cartao', 'boleto', 'dinheiro'];

    public const ROTULOS_FORMA = [
        'pix' => 'PIX',
        'cartao' => 'Cartão',
        'boleto' => 'Boleto',
        'dinheiro' => 'Dinheiro',
    ];

    private Database $db;
    private MatriculaProcesso $model;
    private MatriculaProcessoService $processoService;
    private MatriculaInteracao $interacoes;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->model = new MatriculaProcesso($this->db);
        $this->processoService = new MatriculaProcessoService($this->db);
        $this->interacoes = new MatriculaInteracao($this->db);
    }

    /**
     * Define a forma de pagamento da entrada (pix, cartao, boleto ou dinheiro).
     * PIX gera/reusa o BR Code; demais formas ficam aguardando confirmação manual.
     *
     * @return array{
     *   ok:bool,
     *   tem_entrada:bool,
     *   valor:float,
     *   status:string,
     *   forma:?string,
     *   copia_cola:?string,
     *   qr_data_uri:?string,
     *   txid:?string,
     *   chave:?string,
     *   mensagem:string
     * }
     */
    public function definirFormaEntrada(int $processoId, string $forma, ?array $user = null, ?string $canal = null): array
    {
        $forma = strtolower(trim($forma));
        if (!in_array($forma, self::FORMAS, true)) {
            throw new \InvalidArgumentException('Forma de pagamento inválida. Use pix, cartão, boleto ou dinheiro.');
        }

        $proc = $this->carregarProcesso($processoId);
        $atual = $this->extrairEntrada($proc);
        if ($atual !== null && ($atual['status'] ?? '') === 'pago') {
            throw new \InvalidArgumentException('Entrada já está paga. Não é possível alterar a forma.');
        }

        if ($forma === 'pix') {
            return $this->gerarPixEntrada($processoId, $user);
        }

        $valor = $atual !== null && (float) ($atual['valor'] ?? 0) > 0
            ? round((float) $atual['valor'], 2)
            : $this->resolverValorEntrada($proc);
        if ($valor <= 0) {
            return [
                'ok' => true,
                'tem_entrada' => false,
                'valor' => 0.0,
                'status' => 'dispensado',
                'forma' => $forma,
                'copia_cola' => null,
                'qr_data_uri' => null,
                'txid' => null,
                'chave' => null,
                'mensagem' => 'Plano sem item de matrícula/entrada — pagamento dispensado.',
            ];
        }

        if ($forma === 'cartao' && !in_array($canal, ['link', 'maquininha'], true)) {
            throw new \InvalidArgumentException('No cartão, escolha link de pagamento ou maquininha.');
        }
        $canalCartao = $forma === 'cartao' ? $canal : null;
        $entrada = [
            'status' => 'aguardando',
            'forma' => $forma,
            'canal' => $canalCartao,
            'valor' => $valor,
            'chave' => null,
            'txid' => null,
            'copia_cola' => null,
            'gerado_em' => date('Y-m-d H:i:s'),
            'pago_em' => null,
        ];
        $this->persistirEntrada($proc, $entrada, 'aguardando');

        $rotulo = self::ROTULOS_FORMA[$forma] ?? $forma;
        if ($forma === 'cartao' && $canalCartao === 'maquininha') {
            $rotulo = 'Cartão na maquininha';
        } elseif ($forma === 'cartao' && $canalCartao === 'link') {
            $rotulo = 'Link de pagamento';
        }
        $this->interacoes->create(
            $processoId,
            'sistema',
            'Forma de pagamento da entrada: ' . $rotulo
                . ' (R$ ' . number_format($valor, 2, ',', '.') . ')',
            isset($user['id']) ? (int) $user['id'] : null,
            $user['nome'] ?? null
        );

        return $this->formatarRespostaEntrada(
            $entrada,
            true,
            'Pagamento da entrada definido como ' . $rotulo . '. Confirme quando receber.'
        );
    }

    /**
     * Garante o PIX da entrada no processo (idempotente se já existir aguardando/pago).
     *
     * @return array{
     *   ok:bool,
     *   tem_entrada:bool,
     *   valor:float,
     *   status:string,
     *   forma:?string,
     *   copia_cola:?string,
     *   qr_data_uri:?string,
     *   txid:?string,
     *   chave:?string,
     *   mensagem:string
     * }
     */
    public function gerarPixEntrada(int $processoId, ?array $user = null): array
    {
        $proc = $this->carregarProcesso($processoId);
        $atual = $this->extrairEntrada($proc);
        if ($atual !== null && ($atual['status'] ?? '') === 'pago') {
            return $this->formatarRespostaEntrada($atual, true, 'Entrada já está paga.');
        }
        if ($atual !== null && in_array((string) ($atual['status'] ?? ''), ['aguardando', 'pago'], true)
            && !empty($atual['copia_cola'])
            && (($atual['forma'] ?? 'pix') === 'pix')) {
            return $this->formatarRespostaEntrada($atual, true, 'PIX da entrada já estava gerado.');
        }

        $valor = $this->resolverValorEntrada($proc);
        if ($valor <= 0) {
            return [
                'ok' => true,
                'tem_entrada' => false,
                'valor' => 0.0,
                'status' => 'dispensado',
                'forma' => 'pix',
                'copia_cola' => null,
                'qr_data_uri' => null,
                'txid' => null,
                'chave' => null,
                'mensagem' => 'Plano sem item de matrícula/entrada — PIX dispensado.',
            ];
        }

        $escola = $this->processoService->getEscola();
        $chave = $this->resolverChavePix($escola);
        if ($chave === '') {
            $entrada = [
                'status' => 'aguardando',
                'forma' => 'pix',
                'valor' => $valor,
                'chave' => null,
                'txid' => null,
                'copia_cola' => null,
                'gerado_em' => date('Y-m-d H:i:s'),
                'pago_em' => null,
                'aviso' => 'Configure a chave PIX da escola (config_layout: pix_chave) para gerar o QR.',
            ];
            $this->persistirEntrada($proc, $entrada, 'aguardando');
            $this->interacoes->create(
                $processoId,
                'sistema',
                'Entrada de R$ ' . number_format($valor, 2, ',', '.') . ' registrada — chave PIX da escola não configurada.',
                isset($user['id']) ? (int) $user['id'] : null,
                $user['nome'] ?? null
            );
            return $this->formatarRespostaEntrada(
                $entrada,
                true,
                'Entrada registrada. Configure a chave PIX da escola para gerar o QR copia e cola.'
            );
        }

        $txid = $this->montarTxid($processoId);
        $copia = $this->montarPixCopiaCola(
            $chave,
            (string) ($escola['nome'] ?? 'Escola'),
            (string) ($escola['cidade'] ?? 'SAO PAULO'),
            $valor,
            $txid
        );

        $entrada = [
            'status' => 'aguardando',
            'forma' => 'pix',
            'valor' => $valor,
            'chave' => $chave,
            'txid' => $txid,
            'copia_cola' => $copia,
            'gerado_em' => date('Y-m-d H:i:s'),
            'pago_em' => null,
        ];
        $this->persistirEntrada($proc, $entrada, 'aguardando');

        $this->interacoes->create(
            $processoId,
            'sistema',
            'PIX da entrada gerado: R$ ' . number_format($valor, 2, ',', '.'),
            isset($user['id']) ? (int) $user['id'] : null,
            $user['nome'] ?? null
        );

        return $this->formatarRespostaEntrada($entrada, true, 'PIX da entrada gerado.');
    }

    /** Texto padrão do WhatsApp (termo + PIX). */
    public function mensagemWhatsAppReserva(array $proc, string $linkTermo, ?array $entrada = null): string
    {
        $escola = $this->processoService->getEscola();
        $msg = "Olá, {$proc['resp_nome']}!\n\n"
            . "Segue a reserva de vaga de *{$proc['aluno_nome']}* — {$escola['nome']}.\n\n"
            . "1) Assine o termo de pré-matrícula:\n{$linkTermo}\n";

        $pago = $entrada && (($entrada['status'] ?? '') === 'pago');
        $forma = strtolower((string) ($entrada['forma'] ?? ''));
        $canal = strtolower((string) ($entrada['canal'] ?? ''));
        $soTermo = $pago || $forma === 'dinheiro' || ($forma === 'cartao' && $canal === 'maquininha');
        if ($entrada && (float) ($entrada['valor'] ?? 0) > 0 && !$soTermo) {
            $rotuloForma = self::ROTULOS_FORMA[$forma] ?? 'PIX';
            $msg .= "\n2) Pague a entrada (" . $rotuloForma . ") — R$ "
                . number_format((float) $entrada['valor'], 2, ',', '.')
                . ":\n";
            if ($forma === 'pix' && !empty($entrada['copia_cola'])) {
                $msg .= (string) $entrada['copia_cola'] . "\n";
            } elseif ($forma === 'boleto') {
                $msg .= "A secretaria enviará o boleto.\n";
            } elseif ($forma === 'cartao' && $canal === 'link') {
                $msg .= "A secretaria envia o link de pagamento do cartão.\n";
            } elseif ($forma === 'cartao') {
                $msg .= "Combine o pagamento na maquininha com a secretaria.\n";
            }
        }

        return $msg . "\nQualquer dúvida, responda esta mensagem.";
    }

    /**
     * Monta o link wa.me com termo + PIX (se houver).
     */
    /** Normaliza telefone BR com DDI 55 (12–13 dígitos) ou null se inválido. */
    public function telefoneWhatsApp(?string $telefone): ?string
    {
        $phone = preg_replace('/\D+/', '', (string) $telefone) ?? '';
        if ($phone === '') {
            return null;
        }
        if (!str_starts_with($phone, '55')) {
            $phone = '55' . $phone;
        }
        $len = strlen($phone);
        if ($len < 12 || $len > 13) {
            return null;
        }
        return $phone;
    }

    public function linkWhatsAppReserva(array $proc, string $linkTermo, ?array $entrada = null): ?string
    {
        $phone = $this->telefoneWhatsApp($proc['resp_telefone'] ?? null);
        if ($phone === null) {
            return null;
        }
        return 'https://wa.me/' . $phone . '?text=' . rawurlencode(
            $this->mensagemWhatsAppReserva($proc, $linkTermo, $entrada)
        );
    }

    /**
     * Tenta envio automático via Evolution; se falhar, só devolve o link wa.me.
     *
     * @return array{enviado:bool, link:?string}
     */
    public function enviarWhatsAppReserva(array $proc, string $linkTermo, ?array $entrada, ?array $user = null): array
    {
        $link = $this->linkWhatsAppReserva($proc, $linkTermo, $entrada);
        if ($link === null) {
            return ['enviado' => false, 'link' => null];
        }

        $phone = $this->telefoneWhatsApp($proc['resp_telefone'] ?? null);
        $texto = $this->mensagemWhatsAppReserva($proc, $linkTermo, $entrada);
        $enviado = $phone !== null && EvolutionApiService::sendTextToNumber($phone, $texto, 5);

        $this->interacoes->create(
            (int) $proc['id'],
            'whatsapp',
            $enviado
                ? 'Termo/PIX enviados por WhatsApp (Evolution) para ' . $this->mascararTelefone((string) $phone)
                : 'Link de WhatsApp preparado para envio manual',
            isset($user['id']) ? (int) $user['id'] : null,
            $user['nome'] ?? null
        );

        return ['enviado' => $enviado, 'link' => $link];
    }

    /**
     * Marca a entrada como paga (baixa manual).
     *
     * @return array{ok:bool,mensagem:string}
     */
    public function marcarEntradaPaga(int $processoId, ?array $user = null): array
    {
        $proc = $this->carregarProcesso($processoId);
        $entrada = $this->extrairEntrada($proc);
        if ($entrada === null || (float) ($entrada['valor'] ?? 0) <= 0) {
            throw new \InvalidArgumentException('Este processo não tem entrada/PIX para baixar.');
        }
        if (($entrada['status'] ?? '') === 'pago') {
            (new MatriculaEsteiraService($this->db))->liberarFichasProntas($user);
            return ['ok' => true, 'mensagem' => 'Entrada já estava marcada como paga.'];
        }

        $entrada['status'] = 'pago';
        $entrada['pago_em'] = date('Y-m-d H:i:s');
        $this->persistirEntrada($proc, $entrada, 'pago');

        $this->interacoes->create(
            $processoId,
            'sistema',
            'Entrada marcada como paga (R$ ' . number_format((float) $entrada['valor'], 2, ',', '.') . ')',
            isset($user['id']) ? (int) $user['id'] : null,
            $user['nome'] ?? null
        );

        (new MatriculaEsteiraService($this->db))->liberarFichasProntas($user);

        return ['ok' => true, 'mensagem' => 'Entrada marcada como paga.'];
    }

    /** Entrada quitada, dispensada ou inexistente. */
    public function entradaQuitada(array $proc): bool
    {
        $entrada = $this->extrairEntrada($proc);
        if ($entrada === null) {
            return $this->resolverValorEntrada($proc) <= 0;
        }
        $status = (string) ($entrada['status'] ?? '');
        if (in_array($status, ['pago', 'dispensado'], true)) {
            return true;
        }
        return (float) ($entrada['valor'] ?? 0) <= 0;
    }

    /**
     * Dados da entrada/PIX para a ficha admin.
     *
     * @return array<string,mixed>|null
     */
    public function dadosEntradaParaTela(array $proc): ?array
    {
        $cob = $this->cobrancaMatricula($proc);
        $parcelas = [];
        $valorTotal = null;
        if ($cob !== null) {
            if (!empty($cob['parcelas']) && is_array($cob['parcelas'])) {
                $parcelas = array_values($cob['parcelas']);
            }
            if (isset($cob['valor_total']) && (float) $cob['valor_total'] > 0) {
                $valorTotal = round((float) $cob['valor_total'], 2);
            }
        }

        $entrada = $this->extrairEntrada($proc);
        if ($entrada === null) {
            $valor = $this->resolverValorEntrada($proc);
            if ($valor <= 0) {
                return null;
            }
            return [
                'tem_entrada' => true,
                'valor' => $valor,
                'valor_total' => $valorTotal ?? $valor,
                'parcelas' => $parcelas,
                'status' => (string) ($proc['pagamento_status'] ?? 'nao_solicitado'),
                'forma' => null,
                'canal' => null,
                'copia_cola' => null,
                'qr_data_uri' => null,
                'txid' => null,
                'chave' => null,
            ];
        }
        $fmt = $this->formatarRespostaEntrada($entrada, true, '');
        return [
            'tem_entrada' => $fmt['tem_entrada'],
            'valor' => $fmt['valor'],
            'valor_total' => $valorTotal ?? $fmt['valor'],
            'parcelas' => $parcelas,
            'status' => $fmt['status'],
            'forma' => $fmt['forma'],
            'canal' => isset($entrada['canal']) ? (string) $entrada['canal'] : null,
            'copia_cola' => $fmt['copia_cola'],
            'qr_data_uri' => $fmt['qr_data_uri'],
            'txid' => $fmt['txid'],
            'chave' => $fmt['chave'],
            'gerado_em' => $entrada['gerado_em'] ?? null,
            'pago_em' => $entrada['pago_em'] ?? null,
        ];
    }

    /** @return array<string,mixed>|null */
    private function cobrancaMatricula(array $proc): ?array
    {
        foreach ($this->decodificarCobrancas($proc['finance_cobrancas'] ?? null) as $cob) {
            if (($cob['tipo'] ?? '') === 'matricula') {
                return $cob;
            }
        }
        return null;
    }

    /** @return array<string,mixed>|null */
    public function extrairEntrada(array $proc): ?array
    {
        $cobrancas = $this->decodificarCobrancas($proc['finance_cobrancas'] ?? null);
        foreach ($cobrancas as $cob) {
            if (($cob['tipo'] ?? '') !== 'matricula') {
                continue;
            }
            if (!empty($cob['pagamento']) && is_array($cob['pagamento'])) {
                $pag = $cob['pagamento'];
                if (!isset($pag['valor'])) {
                    $pag['valor'] = $cob['valor'] ?? $this->resolverValorEntrada($proc);
                }
                return $pag;
            }
        }
        return null;
    }

    // ── Internos ────────────────────────────────────────────────────────────

    /** @return array<string,mixed> */
    private function carregarProcesso(int $id): array
    {
        $proc = $this->model->findById($id);
        if (!$proc) {
            throw new \InvalidArgumentException('Processo não encontrado.');
        }
        return $proc;
    }

    private function resolverValorEntrada(array $proc): float
    {
        $cobrancas = $this->decodificarCobrancas($proc['finance_cobrancas'] ?? null);
        $planId = 0;
        foreach ($cobrancas as $cob) {
            if (($cob['tipo'] ?? '') === 'matricula') {
                if (isset($cob['valor']) && (float) $cob['valor'] > 0) {
                    return round((float) $cob['valor'], 2);
                }
                $planId = (int) ($cob['plan_id'] ?? 0);
                break;
            }
        }
        if ($planId <= 0) {
            $planId = (int) ($proc['finance_plan_id'] ?? 0);
        }
        if ($planId <= 0) {
            return 0.0;
        }
        $detalhe = $this->processoService->listarItensPlano($planId);
        $candidato = null;
        foreach ($detalhe['itens'] ?? [] as $item) {
            $cat = (string) ($item['categoria'] ?? '');
            if ($cat === 'matricula') {
                $candidato = $item;
                break;
            }
            if ($cat === 'mensalidade' && $candidato === null
                && ((float) ($item['valor_cobrado_reserva'] ?? 0) > 0 || (float) ($item['valor_entrada'] ?? 0) > 0)) {
                $candidato = $item;
            }
        }
        if ($candidato === null) {
            return 0.0;
        }
        if (isset($candidato['valor_cobrado_reserva']) && (float) $candidato['valor_cobrado_reserva'] > 0) {
            return round((float) $candidato['valor_cobrado_reserva'], 2);
        }
        if (isset($candidato['valor_entrada']) && (float) $candidato['valor_entrada'] > 0) {
            return round((float) $candidato['valor_entrada'], 2);
        }
        return round((float) ($candidato['valor_base'] ?? 0), 2);
    }

    /** @param array<string,mixed> $escola */
    private function resolverChavePix(array $escola): string
    {
        $cfg = $this->configLayout();
        foreach (['pix_chave', 'chave_pix', 'pix_key'] as $k) {
            $v = trim((string) ($cfg[$k] ?? ''));
            if ($v !== '') {
                return $v;
            }
        }
        $cnpj = preg_replace('/\D+/', '', (string) ($escola['cnpj'] ?? '')) ?? '';
        return strlen($cnpj) === 14 ? $cnpj : '';
    }

    /** @return array<string,string> */
    private function configLayout(): array
    {
        $rows = $this->db->fetchAll('SELECT config_key, config_value FROM config_layout') ?: [];
        $cfg = [];
        foreach ($rows as $r) {
            $cfg[(string) $r['config_key']] = (string) $r['config_value'];
        }
        return $cfg;
    }

    private function montarTxid(int $processoId): string
    {
        $raw = 'MAT' . $processoId . 'E' . strtoupper(bin2hex(random_bytes(4)));
        return substr(preg_replace('/[^A-Za-z0-9]/', '', $raw) ?? $raw, 0, 25);
    }

    /**
     * BR Code PIX estático (EMV) com CRC16-CCITT.
     */
    private function montarPixCopiaCola(string $chave, string $nome, string $cidade, float $valor, string $txid): string
    {
        $nome = $this->normalizarPixTexto($nome, 25);
        $cidade = $this->normalizarPixTexto($cidade !== '' ? $cidade : 'SAO PAULO', 15);
        $txid = substr(preg_replace('/[^A-Za-z0-9]/', '', $txid) ?? '***', 0, 25);
        if ($txid === '') {
            $txid = '***';
        }

        $merchantAccount = $this->emv('00', 'BR.GOV.BCB.PIX') . $this->emv('01', $chave);
        $additional = $this->emv('05', $txid);

        $payload = $this->emv('00', '01')
            . $this->emv('26', $merchantAccount)
            . $this->emv('52', '0000')
            . $this->emv('53', '986')
            . $this->emv('54', number_format($valor, 2, '.', ''))
            . $this->emv('58', 'BR')
            . $this->emv('59', $nome)
            . $this->emv('60', $cidade)
            . $this->emv('62', $additional)
            . '6304';

        return $payload . $this->crc16($payload);
    }

    private function emv(string $id, string $value): string
    {
        $len = strlen($value);
        return $id . str_pad((string) $len, 2, '0', STR_PAD_LEFT) . $value;
    }

    private function normalizarPixTexto(string $texto, int $max): string
    {
        $t = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto);
        if ($t === false) {
            $t = $texto;
        }
        $t = strtoupper(preg_replace('/[^A-Za-z0-9 ]/', '', $t) ?? '');
        $t = trim(preg_replace('/\s+/', ' ', $t) ?? '');
        if ($t === '') {
            $t = 'ESCOLA';
        }
        return substr($t, 0, $max);
    }

    private function crc16(string $payload): string
    {
        $crc = 0xFFFF;
        $len = strlen($payload);
        for ($i = 0; $i < $len; $i++) {
            $crc ^= (ord($payload[$i]) << 8);
            for ($b = 0; $b < 8; $b++) {
                if ($crc & 0x8000) {
                    $crc = (($crc << 1) ^ 0x1021) & 0xFFFF;
                } else {
                    $crc = ($crc << 1) & 0xFFFF;
                }
            }
        }
        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    private function qrDataUri(?string $copia): ?string
    {
        if ($copia === null || $copia === '') {
            return null;
        }
        try {
            $opcoes = new QROptions([
                'outputType' => QRCode::OUTPUT_IMAGE_PNG,
                'eccLevel' => QRCode::ECC_M,
                'scale' => 5,
                'outputBase64' => true,
            ]);
            $png = (new QRCode($opcoes))->render($copia);
            if (!is_string($png) || $png === '') {
                return null;
            }
            return str_starts_with($png, 'data:image/') ? $png : ('data:image/png;base64,' . base64_encode($png));
        } catch (\Throwable $e) {
            error_log('[MatriculaReservaService::qr] ' . $e->getMessage());
            return null;
        }
    }

    /**
     * @param array<string,mixed> $entrada
     * @return array{ok:bool,tem_entrada:bool,valor:float,status:string,forma:?string,copia_cola:?string,qr_data_uri:?string,txid:?string,chave:?string,mensagem:string}
     */
    private function formatarRespostaEntrada(array $entrada, bool $ok, string $mensagem): array
    {
        $copia = isset($entrada['copia_cola']) ? (string) $entrada['copia_cola'] : null;
        $forma = isset($entrada['forma']) ? strtolower((string) $entrada['forma']) : null;
        if ($forma === '') {
            $forma = null;
        }
        return [
            'ok' => $ok,
            'tem_entrada' => (float) ($entrada['valor'] ?? 0) > 0,
            'valor' => round((float) ($entrada['valor'] ?? 0), 2),
            'status' => (string) ($entrada['status'] ?? 'nao_solicitado'),
            'forma' => $forma,
            'copia_cola' => $copia,
            'qr_data_uri' => ($forma === null || $forma === 'pix') ? $this->qrDataUri($copia) : null,
            'txid' => isset($entrada['txid']) ? (string) $entrada['txid'] : null,
            'chave' => isset($entrada['chave']) ? (string) $entrada['chave'] : null,
            'mensagem' => $mensagem,
        ];
    }

    /** @param array<string,mixed> $entrada */
    private function persistirEntrada(array $proc, array $entrada, string $pagamentoStatus): void
    {
        $id = (int) $proc['id'];
        $cobrancas = $this->decodificarCobrancas($proc['finance_cobrancas'] ?? null);
        $achou = false;
        foreach ($cobrancas as &$cob) {
            if (($cob['tipo'] ?? '') === 'matricula') {
                $cob['valor'] = (float) ($entrada['valor'] ?? 0);
                $cob['pagamento'] = $entrada;
                $achou = true;
                break;
            }
        }
        unset($cob);
        if (!$achou) {
            $cobrancas[] = [
                'tipo' => 'matricula',
                'plan_id' => (int) ($proc['finance_plan_id'] ?? 0),
                'valor' => (float) ($entrada['valor'] ?? 0),
                'pagamento' => $entrada,
            ];
        }

        $upd = [
            'finance_cobrancas' => json_encode($cobrancas, JSON_UNESCAPED_UNICODE),
        ];
        if ($this->model->temColuna('pagamento_status')) {
            $upd['pagamento_status'] = $pagamentoStatus;
        }
        $this->model->update($id, $upd);
    }

    /** @return list<array<string,mixed>> */
    private function decodificarCobrancas(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function mascararTelefone(string $phone): string
    {
        $d = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($d) < 4) {
            return '****';
        }
        return str_repeat('*', max(0, strlen($d) - 4)) . substr($d, -4);
    }
}

if (!class_exists('MatriculaReservaService', false) && class_exists(__NAMESPACE__ . '\\MatriculaReservaService', false)) {
    class_alias(__NAMESPACE__ . '\\MatriculaReservaService', 'MatriculaReservaService');
}
