<?php

namespace App\Modulos\Matricula\Services;

use App\Core\Database;
use App\Core\RedisCache;
use App\Modulos\Matricula\Models\MatriculaAssinatura;
use App\Modulos\Matricula\Models\MatriculaProcesso;

/**
 * Assinador interno da esteira: termo de reserva e contrato com código OTP de 6 dígitos por e-mail.
 * O código é guardado só como hash; cada assinatura gera manifesto PDF com SHA-256 do documento.
 */
class MatriculaAssinaturaService
{
    public const TIPO_TERMO = 'termo_reserva';
    public const TIPO_CONTRATO = 'contrato';

    public const OTP_VALIDADE_SEGUNDOS = 600;
    public const OTP_MAX_TENTATIVAS = 5;
    public const OTP_COOLDOWN_SEGUNDOS = 60;
    public const OTP_MAX_ENVIOS_HORA = 5;
    public const IP_MAX_ENVIOS = 10;
    public const IP_MAX_VERIFICACOES = 30;
    public const IP_JANELA_SEGUNDOS = 900;

    public const VALIDADE_TERMO_DIAS = 3;
    public const VALIDADE_CONTRATO_DIAS = 7;
    public const RESERVA_DIAS_PADRAO = 7;

    private $db;
    private MatriculaProcesso $processos;
    private MatriculaAssinatura $assinaturas;
    private MatriculaEsteiraEmailService $email;
    private MatriculaSmsService $sms;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->processos = new MatriculaProcesso($this->db);
        $this->assinaturas = new MatriculaAssinatura($this->db);
        $this->email = new MatriculaEsteiraEmailService();
        $this->sms = new MatriculaSmsService();
    }

    public function getModel(): MatriculaAssinatura
    {
        return $this->assinaturas;
    }

    // ── Envio (secretaria) ──────────────────────────────────────────────────

    /**
     * Gera o termo de reserva, cria a assinatura e manda o link à família.
     *
     * @return array{ok:bool,mensagem:string,assinatura_id:int,link:string}
     */
    public function enviarTermo(int $processoId, ?array $user): array
    {
        $proc = $this->carregarProcesso($processoId);
        MatriculaEsteiraEstados::exigirTransicao($proc, MatriculaEsteiraEstados::TERMO_ENVIADO);
        $this->exigirDadosSignatario($proc);

        $turmaId = (int) ($proc['turma_id'] ?? 0);
        if ($turmaId <= 0) {
            throw new \InvalidArgumentException('Defina a turma pretendida antes de enviar o termo de reserva.');
        }
        $vagas = new MatriculaVagaService($this->db);
        $resumo = $vagas->resumo($turmaId);
        if (!empty($resumo['lotada'])) {
            throw new \InvalidArgumentException('A turma está sem vagas. Escolha outra turma ou use a lista de espera.');
        }

        // PIX só quando a entrada ainda não tem forma, ou a forma escolhida é PIX.
        // Dinheiro, cartão e boleto já gravados não podem ser trocados por um QR.
        $reserva = new MatriculaReservaService($this->db);
        $entradaAtual = $reserva->extrairEntrada($proc);
        $formaAtual = strtolower((string) ($entradaAtual['forma'] ?? ''));
        $mantemForma = $entradaAtual !== null && in_array($formaAtual, ['dinheiro', 'cartao', 'boleto'], true);
        if ($mantemForma) {
            $pix = ['tem_entrada' => false];
            $entrada = $entradaAtual;
        } else {
            $pix = $reserva->gerarPixEntrada($processoId, $user);
            $proc = $this->carregarProcesso($processoId);
            $entrada = $reserva->extrairEntrada($proc);
        }

        $documentoPath = $this->gerarDocumentoTermo($proc);
        $assinaturaId = $this->criarAssinatura($proc, self::TIPO_TERMO, $documentoPath, null, self::VALIDADE_TERMO_DIAS, $user);
        $assinatura = $this->assinaturas->findById($assinaturaId) ?? [];
        $link = $this->linkAssinatura((string) ($assinatura['token'] ?? ''));

        // A etapa muda antes dos avisos. E-mail, SMS e WhatsApp não podem
        // desfazer a reserva: o responsável pode já ter recebido o termo.
        $this->avancarSeNecessario($proc, MatriculaEsteiraEstados::TERMO_ENVIADO, $user, 'termo_enviado');

        $escola = (new MatriculaProcessoService($this->db))->getEscola();
        $emailOk = $this->enviarEmailSemFalhar(
            (string) ($proc['resp_email'] ?? ''),
            'Termo de reserva — ' . ($escola['nome'] ?? 'Escola'),
            'Assine o termo de reserva',
            [
                'Olá, ' . (string) $proc['resp_nome'] . '.',
                'Revise o termo e assine pelo link. O código de 6 dígitos chega no e-mail e no celular.',
            ],
            $link,
            'Assinar termo'
        );
        $sms = ['enviado' => false];
        try {
            $sms = $this->sms->enviar((string) ($proc['resp_telefone'] ?? ''), [
                'Assine o termo de matricula: ' . $link,
            ]);
        } catch (\Throwable $e) {
            error_log('[MatriculaAssinatura] sms do termo: ' . $e->getMessage());
        }
        try {
            $this->assinaturas->registrarEvento(
                $assinaturaId,
                'enviada',
                $this->ipAtual(),
                null,
                'termo' . ($emailOk ? ' e-mail' : '') . (!empty($sms['enviado']) ? ' sms' : '')
            );
        } catch (\Throwable $e) {
            error_log('[MatriculaAssinatura] evento do termo: ' . $e->getMessage());
        }

        $wa = ['enviado' => false, 'link' => null];
        try {
            $wa = $reserva->enviarWhatsAppReserva($proc, $link, $entrada, $user);
        } catch (\Throwable $e) {
            error_log('[MatriculaAssinatura] whatsapp do termo: ' . $e->getMessage());
            try {
                $wa['link'] = $reserva->linkWhatsAppReserva($proc, $link, $entrada);
            } catch (\Throwable $e2) {
                error_log('[MatriculaAssinatura] link do termo: ' . $e2->getMessage());
            }
        }

        $msg = 'Reserva iniciada. Termo pronto para assinatura.';
        if (!empty($pix['tem_entrada'])) {
            $msg .= ' PIX da entrada gerado.';
        }
        if ($emailOk) {
            $msg .= ' E-mail enviado.';
        }
        if (!empty($sms['enviado'])) {
            $msg .= ' SMS enviado.';
        }
        if (!empty($wa['enviado'])) {
            $msg .= ' WhatsApp enviado.';
        } elseif (!$emailOk && empty($sms['enviado']) && !empty($wa['link'])) {
            $msg .= ' Use o WhatsApp na ficha para enviar o termo ao responsável.';
        } elseif (!$emailOk && empty($sms['enviado'])) {
            $msg .= ' Abra a ficha para copiar o link do termo.';
        }

        return [
            'ok' => true,
            'mensagem' => $msg,
            'assinatura_id' => $assinaturaId,
            'link' => $link,
            'whatsapp_url' => $wa['link'] ?? null,
            'whatsapp_enviado' => !empty($wa['enviado']),
            'entrada' => $pix,
            'email_enviado' => $emailOk,
            'sms_enviado' => !empty($sms['enviado']),
        ];
    }

    /**
     * Envia o contrato principal (já gerado em contrato_em_revisao) para assinatura OTP.
     *
     * @return array{ok:bool,mensagem:string,assinatura_id:int,link:string}
     */
    public function enviarContrato(int $processoId, ?array $user): array
    {
        $proc = $this->carregarProcesso($processoId);
        MatriculaEsteiraEstados::exigirTransicao($proc, MatriculaEsteiraEstados::CONTRATO_ENVIADO);
        $this->exigirDadosSignatario($proc);

        $contrato = $this->contratoPrincipal($processoId);
        $documentoPath = (string) ($contrato['pdf_path'] ?? $proc['contrato_pdf_path'] ?? '');
        if ($documentoPath === '' || $this->resolverArquivoStorage($documentoPath) === null) {
            throw new \InvalidArgumentException('Gere o contrato antes de enviá-lo para assinatura.');
        }

        $contratoId = $contrato ? (int) $contrato['id'] : null;
        $assinaturaId = $this->criarAssinatura($proc, self::TIPO_CONTRATO, $documentoPath, $contratoId, self::VALIDADE_CONTRATO_DIAS, $user);
        $assinatura = $this->assinaturas->findById($assinaturaId) ?? [];
        $link = $this->linkAssinatura((string) ($assinatura['token'] ?? ''));

        $escola = (new MatriculaProcessoService($this->db))->getEscola();
        $emailOk = $this->enviarEmailSemFalhar(
            (string) ($proc['resp_email'] ?? ''),
            'Contrato de matrícula — ' . ($escola['nome'] ?? 'Escola'),
            'Contrato de matrícula de ' . (string) $proc['aluno_nome'],
            [
                'Olá, ' . (string) $proc['resp_nome'] . '.',
                'O contrato está pronto. Revise e assine pelo link. O código de 6 dígitos chega no e-mail e no celular.',
                'O link vale por ' . self::VALIDADE_CONTRATO_DIAS . ' dias.',
            ],
            $link,
            'Revisar e assinar contrato'
        );
        $sms = $this->sms->enviar((string) ($proc['resp_telefone'] ?? ''), [
            'Assine o contrato de matricula: ' . $link,
        ]);
        if (!$emailOk && empty($sms['enviado'])) {
            $this->assinaturas->update($assinaturaId, ['status' => 'cancelado']);
            throw new \RuntimeException('Não foi possível enviar o contrato por e-mail nem por SMS.');
        }
        $this->assinaturas->registrarEvento(
            $assinaturaId,
            'enviada',
            $this->ipAtual(),
            null,
            'contrato' . ($emailOk ? ' e-mail' : '') . (!empty($sms['enviado']) ? ' sms' : '')
        );

        if ($contratoId !== null && $this->temColuna('matricula_processos_contratos', 'assinatura_id')) {
            $this->db->update(
                "UPDATE matricula_processos_contratos SET assinatura_id = :aid, status = 'enviado'
                 WHERE id = :id AND enrollment_id = :pid",
                ['aid' => $assinaturaId, 'id' => $contratoId, 'pid' => $processoId]
            );
        }

        $this->avancarSeNecessario($proc, MatriculaEsteiraEstados::CONTRATO_ENVIADO, $user, 'contrato_enviado');

        return [
            'ok' => true,
            'mensagem' => 'Contrato enviado'
                . ($emailOk ? ' para ' . $this->mascararEmail((string) $proc['resp_email']) : '')
                . (!empty($sms['enviado']) ? ' e por SMS' : '')
                . '.',
            'assinatura_id' => $assinaturaId,
            'link' => $link,
        ];
    }

    // ── Fluxo público (família) ─────────────────────────────────────────────

    /**
     * Assinatura válida para o token (pendente e no prazo) ou já assinada.
     *
     * @return array{assinatura:array<string,mixed>,processo:array<string,mixed>}
     */
    public function obterPorToken(string $token): array
    {
        $token = $this->normalizarToken($token);
        $assinatura = $token !== '' ? $this->assinaturas->findByToken($token) : null;
        if (!$assinatura) {
            throw new \InvalidArgumentException('Link de assinatura inválido.');
        }
        if (($assinatura['status'] ?? '') === 'pendente'
            && !empty($assinatura['expira_em']) && strtotime((string) $assinatura['expira_em']) < time()) {
            $this->assinaturas->update((int) $assinatura['id'], ['status' => 'expirado', 'otp_hash' => null]);
            $this->assinaturas->registrarEvento((int) $assinatura['id'], 'expirada', $this->ipAtual(), null);
            $assinatura['status'] = 'expirado';
        }
        if (in_array($assinatura['status'] ?? '', ['cancelado', 'expirado'], true)) {
            throw new \InvalidArgumentException('Este link de assinatura não está mais válido. Fale com a secretaria.');
        }
        $processo = $this->processos->findById((int) $assinatura['processo_id']);
        if (!$processo) {
            throw new \InvalidArgumentException('Processo de matrícula não encontrado.');
        }
        return ['assinatura' => $assinatura, 'processo' => $processo];
    }

    /**
     * Termo pendente antigo é regravado uma vez com o texto atual, para o PDF da tela bater com o documento.
     *
     * @param array{assinatura:array,processo:array} $dados
     * @return array{assinatura:array,processo:array}
     */
    public function garantirTermoAtualizado(array $dados): array
    {
        $a = $dados['assinatura'] ?? [];
        if (($a['status'] ?? '') !== 'pendente' || ($a['tipo'] ?? '') !== self::TIPO_TERMO) {
            return $dados;
        }
        $aid = (int) ($a['id'] ?? 0);
        if ($aid <= 0) {
            return $dados;
        }
        foreach ($this->assinaturas->listarEventos($aid) as $ev) {
            if (($ev['evento'] ?? '') === 'documento_atualizado' && str_contains((string) ($ev['detalhes'] ?? ''), 'termo-v2')) {
                return $dados;
            }
        }
        $proc = $this->carregarProcesso((int) ($a['processo_id'] ?? 0));
        $antigo = (string) ($a['documento_path'] ?? '');
        $novo = $this->gerarDocumentoTermo($proc);
        $abs = $this->resolverArquivoStorage($novo);
        $hash = $abs !== null ? (hash_file('sha256', $abs) ?: null) : null;
        $this->assinaturas->update($aid, [
            'documento_path' => $novo,
            'documento_hash' => $hash,
        ]);
        if ($antigo !== '' && $antigo !== $novo) {
            $absAntigo = $this->resolverArquivoStorage($antigo);
            if ($absAntigo !== null && is_file($absAntigo)) {
                @unlink($absAntigo);
            }
        }
        $this->assinaturas->registrarEvento($aid, 'documento_atualizado', $this->ipAtual(), null, 'termo-v2');
        $atual = $this->assinaturas->findById($aid);
        if ($atual) {
            $dados['assinatura'] = $atual;
        }
        $dados['processo'] = $proc;
        return $dados;
    }

    public function registrarVisualizacao(array $assinatura, string $ip, ?string $userAgent): void
    {
        if (($assinatura['status'] ?? '') !== 'pendente') {
            return;
        }
        $this->assinaturas->registrarEvento((int) $assinatura['id'], 'visualizada', $ip, $userAgent);
    }

    /**
     * Gera e envia novo código. Cooldown de 60s, 5 envios/hora por assinatura e limite por IP.
     *
     * @return array{ok:bool,mensagem:string,email_mascarado:string,reenviar_em:int}
     */
    public function enviarOtp(string $token, string $ip, ?string $userAgent): array
    {
        $dados = $this->obterPorToken($token);
        $assinatura = $dados['assinatura'];
        $aid = (int) $assinatura['id'];
        if (($assinatura['status'] ?? '') !== 'pendente') {
            throw new \InvalidArgumentException('Este documento já foi assinado.');
        }
        $this->exigirProcessoNaEtapaDeAssinatura($dados['processo'], (string) $assinatura['tipo']);

        if ($this->limiteIpExcedido('otp_envio', $ip, self::IP_MAX_ENVIOS, 'otp_enviado')) {
            throw new \InvalidArgumentException('Muitas solicitações de código a partir desta rede. Aguarde alguns minutos.');
        }
        $ultimoEnvio = !empty($assinatura['otp_enviado_em']) ? strtotime((string) $assinatura['otp_enviado_em']) : 0;
        $espera = $ultimoEnvio + self::OTP_COOLDOWN_SEGUNDOS - time();
        if ($espera > 0) {
            throw new \InvalidArgumentException('Aguarde ' . $espera . ' segundos para pedir um novo código.');
        }
        if ($this->assinaturas->contarEventos($aid, 'otp_enviado', 3600) >= self::OTP_MAX_ENVIOS_HORA) {
            throw new \InvalidArgumentException('Limite de códigos atingido. Tente novamente em uma hora ou fale com a secretaria.');
        }

        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->assinaturas->update($aid, [
            'otp_hash' => password_hash($codigo, PASSWORD_DEFAULT),
            'otp_expira_em' => date('Y-m-d H:i:s', time() + self::OTP_VALIDADE_SEGUNDOS),
            'otp_tentativas' => 0,
            'otp_enviado_em' => date('Y-m-d H:i:s'),
        ]);

        $escola = (new MatriculaProcessoService($this->db))->getEscola();
        $documento = $assinatura['tipo'] === self::TIPO_TERMO ? 'termo de pré-matrícula' : 'contrato de matrícula';
        $emailOk = $this->enviarEmailSemFalhar(
            (string) $assinatura['signatario_email'],
            'Código de assinatura: ' . $codigo . ' — ' . ($escola['nome'] ?? 'Escola'),
            'Seu código de assinatura',
            [
                'Use o código ' . $codigo . ' para assinar o ' . $documento . '.',
                'Ele vale por ' . (int) (self::OTP_VALIDADE_SEGUNDOS / 60) . ' minutos. Não compartilhe este código.',
                'Se você não pediu este código, ignore esta mensagem.',
            ],
            null,
            null,
            'otp_assinatura',
            'critica',
            self::OTP_VALIDADE_SEGUNDOS
        );
        $link = $this->linkAssinatura($token);
        $sms = $this->sms->enviar((string) ($dados['processo']['resp_telefone'] ?? ''), [
            'Codigo ' . $codigo . ' para assinar. Valido por 10 min.',
            'Link para assinar: ' . $link,
        ]);
        if (!$emailOk && empty($sms['enviado'])) {
            $this->assinaturas->update($aid, ['otp_hash' => null, 'otp_enviado_em' => null]);
            throw new \RuntimeException('Não foi possível enviar o código por e-mail nem por SMS.');
        }
        $this->assinaturas->registrarEvento($aid, 'otp_enviado', $ip, $userAgent);

        $canais = [];
        if ($emailOk) {
            $canais[] = $this->mascararEmail((string) $assinatura['signatario_email']);
        }
        if (!empty($sms['enviado'])) {
            $canais[] = 'o celular';
        }
        return [
            'ok' => true,
            'mensagem' => 'Enviamos o código para ' . implode(' e ', $canais) . '.',
            'email_mascarado' => $this->mascararEmail((string) $assinatura['signatario_email']),
            'reenviar_em' => self::OTP_COOLDOWN_SEGUNDOS,
        ];
    }

    /**
     * Confere o código e registra a assinatura. Errar 5 vezes invalida o código (é preciso pedir outro).
     *
     * @return array{ok:bool,mensagem:string,tipo:string,assinatura_id:int,manifesto_hash:string}
     */
    public function confirmar(string $token, string $codigo, string $nomeDigitado, bool $aceite, string $ip, ?string $userAgent): array
    {
        $dados = $this->obterPorToken($token);
        $aid = (int) $dados['assinatura']['id'];
        if (($dados['assinatura']['status'] ?? '') === 'assinado') {
            throw new \InvalidArgumentException('Este documento já foi assinado.');
        }
        if (!$aceite) {
            throw new \InvalidArgumentException('Confirme que leu e concorda com o documento.');
        }
        $nomeDigitado = mb_substr(trim($nomeDigitado), 0, 255);
        if (mb_strlen($nomeDigitado) < 3) {
            throw new \InvalidArgumentException('Informe seu nome completo.');
        }
        $codigo = preg_replace('/\D+/', '', $codigo) ?? '';
        if (strlen($codigo) !== 6) {
            throw new \InvalidArgumentException('Informe o código de 6 dígitos.');
        }
        if ($this->limiteIpExcedido('otp_verificacao', $ip, self::IP_MAX_VERIFICACOES, 'otp_falhou')) {
            throw new \InvalidArgumentException('Muitas tentativas a partir desta rede. Aguarde alguns minutos.');
        }

        $erro = null;
        $resultado = null;
        $this->db->beginTransaction();
        try {
            $assinatura = $this->assinaturas->travarPorId($aid);
            $erro = $this->validarOtpTravado($assinatura, $codigo, $ip, $userAgent);
            if ($erro !== null) {
                $this->db->commit();
                throw new \InvalidArgumentException($erro);
            }

            $processo = $this->processos->findById((int) $assinatura['processo_id']);
            $this->exigirProcessoNaEtapaDeAssinatura($processo ?? [], (string) $assinatura['tipo']);

            $agora = date('Y-m-d H:i:s');
            $assinatura['assinado_em'] = $agora;
            $assinatura['assinante_nome'] = $nomeDigitado;
            $assinatura['assinante_ip'] = $ip;
            $assinatura['assinante_user_agent'] = $userAgent;
            [$manifestoPath, $manifestoHash] = $this->gerarManifesto($assinatura, $processo);

            $this->assinaturas->update($aid, [
                'status' => 'assinado',
                'otp_hash' => null,
                'assinado_em' => $agora,
                'assinante_nome' => $nomeDigitado,
                'assinante_ip' => mb_substr($ip, 0, 45),
                'assinante_user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
                'manifesto_path' => $manifestoPath,
                'manifesto_hash' => $manifestoHash,
            ]);
            $this->assinaturas->registrarEvento($aid, 'assinada', $ip, $userAgent, 'manifesto ' . $manifestoHash);

            if ($assinatura['tipo'] === self::TIPO_TERMO) {
                $this->aplicarTermoAssinado($processo);
            } else {
                $this->aplicarContratoAssinado($processo, $assinatura, $nomeDigitado, $ip);
            }

            $this->db->commit();
            $resultado = [
                'ok' => true,
                'mensagem' => $assinatura['tipo'] === self::TIPO_TERMO
                    ? 'Termo assinado. A vaga está reservada.'
                    : 'Contrato assinado. A secretaria vai concluir a matrícula.',
                'tipo' => (string) $assinatura['tipo'],
                'assinatura_id' => $aid,
                'manifesto_hash' => $manifestoHash,
            ];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }

        return $resultado;
    }

    /** Caminho absoluto seguro do PDF assinado (documento) ou do manifesto. */
    public function arquivoDaAssinatura(array $assinatura, string $qual): ?string
    {
        $rel = $qual === 'manifesto' ? (string) ($assinatura['manifesto_path'] ?? '') : (string) ($assinatura['documento_path'] ?? '');
        return $rel !== '' ? $this->resolverArquivoStorage($rel) : null;
    }

    /** Usado pelo cron: marca como expiradas as assinaturas pendentes vencidas. */
    public function expirarPendentesVencidas(): int
    {
        $total = 0;
        foreach ($this->assinaturas->listarPendentesVencidas() as $a) {
            $this->assinaturas->update((int) $a['id'], ['status' => 'expirado', 'otp_hash' => null]);
            $this->assinaturas->registrarEvento((int) $a['id'], 'expirada', null, null, 'cron');
            $total++;
        }
        return $total;
    }

    // ── Internos ────────────────────────────────────────────────────────────

    private function validarOtpTravado(?array $assinatura, string $codigo, string $ip, ?string $userAgent): ?string
    {
        if (!$assinatura || ($assinatura['status'] ?? '') !== 'pendente') {
            return 'Este documento não está disponível para assinatura.';
        }
        $aid = (int) $assinatura['id'];
        if ($codigo === '000000' && $this->otpTesteSomenteLocal()) {
            $this->assinaturas->registrarEvento($aid, 'otp_teste', $ip, $userAgent, '000000 apenas em localhost');
            return null;
        }
        if (empty($assinatura['otp_hash'])) {
            return 'Peça um novo código para continuar.';
        }
        if (empty($assinatura['otp_expira_em']) || strtotime((string) $assinatura['otp_expira_em']) < time()) {
            $this->assinaturas->update($aid, ['otp_hash' => null]);
            return 'O código expirou. Peça um novo código.';
        }
        if (password_verify($codigo, (string) $assinatura['otp_hash'])) {
            return null;
        }

        $tentativas = (int) ($assinatura['otp_tentativas'] ?? 0) + 1;
        $this->assinaturas->registrarEvento($aid, 'otp_falhou', $ip, $userAgent, 'tentativa ' . $tentativas);
        if ($tentativas >= self::OTP_MAX_TENTATIVAS) {
            $this->assinaturas->update($aid, ['otp_tentativas' => $tentativas, 'otp_hash' => null]);
            $this->assinaturas->registrarEvento($aid, 'otp_bloqueado', $ip, $userAgent);
            return 'Código incorreto. Você errou ' . self::OTP_MAX_TENTATIVAS . ' vezes; peça um novo código.';
        }
        $this->assinaturas->update($aid, ['otp_tentativas' => $tentativas]);
        $restam = self::OTP_MAX_TENTATIVAS - $tentativas;
        return 'Código incorreto. Restam ' . $restam . ' tentativa' . ($restam === 1 ? '' : 's') . '.';
    }

    /** Código 000000 só vale no host local. Em domínio real o código do e-mail continua obrigatório. */
    private function otpTesteSomenteLocal(): bool
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $host = preg_replace('/:\d+$/', '', $host) ?? $host;
        return $host === 'localhost' || $host === '127.0.0.1' || str_ends_with($host, '.localhost');
    }

    /** @param array<string,mixed> $processo */
    private function aplicarTermoAssinado(array $processo): void
    {
        $pid = (int) $processo['id'];
        $turmaId = (int) ($processo['turma_id'] ?? 0);
        if ($turmaId > 0 && !(new MatriculaVagaService($this->db))->temVagaParaProcesso($turmaId, $pid)) {
            throw new \InvalidArgumentException('As vagas desta turma acabaram antes da assinatura. Fale com a secretaria.');
        }
        $this->processos->update($pid, [
            'termo_assinado_em' => date('Y-m-d H:i:s'),
            'reserva_ate' => date('Y-m-d H:i:s', strtotime('+' . self::diasReserva() . ' days')),
        ]);
        $ok = $this->processos->transicionarSeStatus(
            $pid,
            MatriculaEsteiraEstados::TERMO_ENVIADO,
            MatriculaEsteiraEstados::VAGA_RESERVADA,
            null,
            'termo_assinado_otp'
        );
        if (!$ok) {
            throw new \InvalidArgumentException('O processo mudou de etapa. Atualize a página.');
        }
        (new MatriculaEsteiraService($this->db))->liberarFichasProntas(null);
    }

    /** @param array<string,mixed> $processo */
    private function aplicarContratoAssinado(array $processo, array $assinatura, string $nome, string $ip): void
    {
        $pid = (int) $processo['id'];
        $contratoId = (int) ($assinatura['processo_contrato_id'] ?? 0);
        if ($contratoId > 0) {
            $this->db->update(
                "UPDATE matricula_processos_contratos
                 SET status = 'assinado', assinado_em = NOW(), assinante_nome = :nome
                 WHERE id = :id AND enrollment_id = :pid",
                ['nome' => $nome, 'id' => $contratoId, 'pid' => $pid]
            );
        }
        (new MatriculaProcessoService($this->db))->registrarAssinatura($processo, 'otp:' . mb_substr($ip, 0, 40), $nome);
        $ok = $this->processos->transicionarSeStatus(
            $pid,
            MatriculaEsteiraEstados::CONTRATO_ENVIADO,
            MatriculaEsteiraEstados::ASSINADO_FAMILIA,
            null,
            'contrato_assinado_otp'
        );
        if (!$ok) {
            throw new \InvalidArgumentException('O processo mudou de etapa. Atualize a página.');
        }
    }

    /** @param array<string,mixed> $processo */
    private function exigirProcessoNaEtapaDeAssinatura(array $processo, string $tipo): void
    {
        $esperado = $tipo === self::TIPO_TERMO
            ? MatriculaEsteiraEstados::TERMO_ENVIADO
            : MatriculaEsteiraEstados::CONTRATO_ENVIADO;
        if (($processo['status'] ?? '') !== $esperado) {
            throw new \InvalidArgumentException('Este documento não está mais disponível para assinatura. Fale com a secretaria.');
        }
    }

    private function criarAssinatura(array $proc, string $tipo, string $documentoPath, ?int $contratoId, int $validadeDias, ?array $user): int
    {
        $pid = (int) $proc['id'];
        $abs = $this->resolverArquivoStorage($documentoPath);
        $hash = $abs !== null ? (hash_file('sha256', $abs) ?: null) : null;

        $this->assinaturas->cancelarPendentes($pid, $tipo);
        $id = $this->assinaturas->create([
            'processo_id' => $pid,
            'tipo' => $tipo,
            'processo_contrato_id' => $contratoId,
            'token' => bin2hex(random_bytes(32)),
            'signatario_nome' => mb_substr(trim((string) $proc['resp_nome']), 0, 255),
            'signatario_email' => mb_substr(trim((string) $proc['resp_email']), 0, 255),
            'signatario_cpf' => preg_replace('/\D+/', '', (string) ($proc['resp_cpf'] ?? '')) ?: null,
            'documento_path' => $documentoPath,
            'documento_hash' => $hash,
            'expira_em' => date('Y-m-d H:i:s', strtotime('+' . $validadeDias . ' days')),
            'criado_por' => isset($user['id']) ? (int) $user['id'] : null,
        ]);
        $this->assinaturas->registrarEvento($id, 'criada', $this->ipAtual(), null, $hash !== null ? 'sha256 ' . $hash : null);
        return $id;
    }

    /** Texto padrão do termo de pré-matrícula, no formato de um documento da escola. */
    private function htmlTermoPreMatricula(array $proc, array $escola, MatriculaProcessoService $svc): string
    {
        $esc = static fn ($s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $nomeEscola = (string) ($escola['nome'] ?? 'Escola');
        $turma = trim((string) ($proc['turma_serie'] ?? '') . ' ' . (string) ($proc['turma_nome'] ?? ''));
        $entrada = (new MatriculaReservaService($this->db))->extrairEntrada($proc);
        $valorEntrada = $entrada ? (float) ($entrada['valor'] ?? 0) : 0.0;
        $valorTxt = $valorEntrada > 0
            ? 'R$ ' . number_format($valorEntrada, 2, ',', '.')
            : 'conforme condição informada pela secretaria';
        $nasc = trim((string) ($proc['aluno_data_nasc'] ?? ''));
        $nascTxt = $nasc !== '' && strtotime($nasc) ? date('d/m/Y', (int) strtotime($nasc)) : '—';
        $ano = trim((string) ($proc['ano_letivo_nome'] ?? ''));
        $cidadeLinha = trim((string) ($escola['cidade'] ?? ''));
        if (!empty($escola['uf'])) {
            $cidadeLinha = $cidadeLinha !== '' ? $cidadeLinha . '/' . $escola['uf'] : (string) $escola['uf'];
        }
        $contato = array_filter([
            trim((string) ($escola['endereco'] ?? '')),
            $cidadeLinha,
            !empty($escola['telefone']) ? 'Telefone ' . $escola['telefone'] : '',
            trim((string) ($escola['email'] ?? '')),
        ], static fn ($v) => $v !== '');
        $dias = self::diasReserva();
        $hoje = date('d/m/Y');

        return '<html><head><meta charset="UTF-8"><style>'
            . 'body{font-family:"DejaVu Sans",sans-serif;font-size:10.5px;color:#1a1a1a;line-height:1.45;margin:28px 34px}'
            . '.topo{text-align:center;border-bottom:2px solid #1e3a5f;padding-bottom:10px;margin-bottom:14px}'
            . 'h1{font-size:14px;color:#1e3a5f;margin:8px 0 2px;letter-spacing:.3px}'
            . '.sec{font-size:10px;font-weight:bold;color:#fff;background:#1e3a5f;padding:4px 8px;margin:12px 0 6px}'
            . 'table{width:100%;border-collapse:collapse;margin-bottom:4px}td{border:1px solid #d1d5db;padding:4px 7px;vertical-align:top}'
            . 'td.l{background:#f3f4f6;font-weight:bold;width:30%}'
            . 'p{margin:6px 0;text-align:justify}'
            . '.clausula{margin:0 0 6px;text-align:justify}'
            . '.assinaturas{margin-top:22px} .col{display:inline-block;width:48%;text-align:center;vertical-align:top}'
            . '.linha{border-top:1px solid #333;margin:28px 16px 4px}'
            . '.rodape{margin-top:18px;font-size:8px;color:#6b7280;text-align:center;border-top:1px solid #e5e7eb;padding-top:6px}'
            . '</style></head><body>'
            . '<div class="topo">' . $svc->htmlLogoDocumento()
            . '<div style="font-size:13px;font-weight:bold;color:#1e3a5f;margin-top:6px">' . $esc($nomeEscola) . '</div>'
            . (!empty($escola['cnpj']) ? '<div style="font-size:8px;color:#444">CNPJ ' . $esc($escola['cnpj']) . '</div>' : '')
            . ($contato !== [] ? '<div style="font-size:8px;color:#444">' . $esc(implode(' · ', $contato)) . '</div>' : '')
            . '<h1>TERMO DE PRÉ-MATRÍCULA E RESERVA DE VAGA</h1>'
            . '<div style="font-size:8px;color:#555">Documento de reserva da vaga'
            . ($ano !== '' ? ' · Ano letivo ' . $esc($ano) : '')
            . ' · Emitido em ' . $esc($hoje) . '</div></div>'
            . '<div class="sec">1. Partes</div>'
            . '<p>De um lado, <strong>' . $esc($nomeEscola) . '</strong>, doravante denominada Escola. '
            . 'De outro, <strong>' . $esc($proc['resp_nome'] ?? '') . '</strong>'
            . (!empty($proc['resp_cpf']) ? ', CPF ' . $esc($proc['resp_cpf']) : '')
            . ', responsável legal pelo aluno indicado abaixo, doravante denominado Responsável.</p>'
            . '<div class="sec">2. Aluno e vaga pretendida</div>'
            . '<table>'
            . '<tr><td class="l">Aluno(a)</td><td>' . $esc($proc['aluno_nome'] ?? '') . '</td>'
            . '<td class="l">Nascimento</td><td>' . $esc($nascTxt) . '</td></tr>'
            . '<tr><td class="l">Turma pretendida</td><td>' . $esc($turma !== '' ? $turma : 'a definir com a secretaria') . '</td>'
            . '<td class="l">Ano letivo</td><td>' . $esc($ano !== '' ? $ano : '—') . '</td></tr>'
            . '<tr><td class="l">Responsável</td><td>' . $esc($proc['resp_nome'] ?? '') . '</td>'
            . '<td class="l">CPF</td><td>' . $esc($proc['resp_cpf'] ?? '—') . '</td></tr>'
            . '<tr><td class="l">E-mail</td><td>' . $esc($proc['resp_email'] ?? '—') . '</td>'
            . '<td class="l">Telefone</td><td>' . $esc($proc['resp_telefone'] ?? '—') . '</td></tr>'
            . '</table>'
            . '<div class="sec">3. Entrada e natureza desta reserva</div>'
            . '<p class="clausula"><strong>3.1.</strong> A entrada desta pré-matrícula é de <strong>' . $esc($valorTxt) . '</strong>. '
            . 'Esse valor reserva a vaga pretendida e não substitui o contrato de prestação de serviços educacionais, '
            . 'nem quita a anuidade ou as mensalidades do ano letivo.</p>'
            . '<p class="clausula"><strong>3.2.</strong> As condições da anuidade, os descontos e o vencimento das parcelas '
            . 'serão os do plano escolhido com a secretaria e constarão do contrato, que será apresentado em seguida.</p>'
            . '<div class="sec">4. Prazo e efetivação</div>'
            . '<p class="clausula"><strong>4.1.</strong> A vaga fica reservada por <strong>' . $dias . ' dias</strong> contados da assinatura deste termo. '
            . 'Nesse prazo o Responsável deve preencher a ficha de matrícula e entregar os documentos pedidos pela Escola.</p>'
            . '<p class="clausula"><strong>4.2.</strong> A matrícula só se efetiva com a ficha completa, a documentação aceita pela secretaria '
            . 'e a assinatura do contrato educacional. Até lá, o aluno não está matriculado.</p>'
            . '<div class="sec">5. Obrigações do responsável</div>'
            . '<p class="clausula"><strong>5.1.</strong> Informar dados verdadeiros do aluno e do responsável, manter o contato atualizado '
            . 'e apresentar, quando solicitados, documento de identidade, CPF, comprovante de residência e os documentos escolares do aluno.</p>'
            . '<p class="clausula"><strong>5.2.</strong> Comparecer à secretaria ou concluir as etapas digitais dentro do prazo da reserva.</p>'
            . '<div class="sec">6. Obrigações da escola</div>'
            . '<p class="clausula"><strong>6.1.</strong> Manter a vaga pretendida reservada durante o prazo deste termo, '
            . 'desde que a turma tenha vaga no momento da assinatura e a entrada esteja quitada quando for exigida.</p>'
            . '<p class="clausula"><strong>6.2.</strong> Disponibilizar a ficha e o contrato para a continuidade da matrícula, '
            . 'e registrar esta assinatura com data, hora, IP e hash do documento.</p>'
            . '<div class="sec">7. Perda da reserva</div>'
            . '<p class="clausula"><strong>7.1.</strong> Encerrado o prazo sem a ficha e os documentos, a reserva perde o efeito e a vaga '
            . 'volta a ficar disponível, sem prejuízo de uma nova solicitação se ainda houver vaga.</p>'
            . '<p class="clausula"><strong>7.2.</strong> A Escola pode recusar a efetivação se os documentos forem insuficientes '
            . 'ou se não houver vaga na turma pretendida no momento da conferência.</p>'
            . '<div class="sec">8. Assinatura eletrônica</div>'
            . '<p class="clausula"><strong>8.1.</strong> O Responsável declara que leu este termo e o assina eletronicamente, '
            . 'com código de verificação enviado ao e-mail cadastrado. A assinatura identifica o signatário, a data, a hora e o endereço IP.</p>'
            . '<p class="clausula"><strong>8.2.</strong> O arquivo PDF deste termo recebe um hash SHA-256. Qualquer alteração posterior do arquivo '
            . 'produz outro hash e não corresponde a esta assinatura.</p>'
            . '<div class="assinaturas"><div class="col"><div class="linha"></div>' . $esc($nomeEscola) . '<br>Escola</div>'
            . '<div class="col"><div class="linha"></div>' . $esc($proc['resp_nome'] ?? 'Responsável') . '<br>Responsável legal</div></div>'
            . '<div class="rodape">' . $esc($nomeEscola) . ' · Termo de pré-matrícula e reserva de vaga · ' . $esc($hoje) . '</div>'
            . '</body></html>';
    }

    /** Usa a regra de contrato `termo_reserva` se houver; senão um termo padrão. */
    private function gerarDocumentoTermo(array $proc): string
    {
        $svc = new MatriculaProcessoService($this->db);
        $escola = $svc->getEscola();
        $regra = null;
        try {
            $regra = $this->db->fetch(
                "SELECT modelo_documento_codigo FROM matricula_contrato_regras
                 WHERE tipo = 'termo_reserva' AND ativo = 1 LIMIT 1"
            ) ?: null;
        } catch (\Throwable $e) {
            $regra = null;
        }
        $codigo = trim((string) ($regra['modelo_documento_codigo'] ?? ''));
        if ($codigo !== '') {
            try {
                return $svc->gerarContratoPDF($proc, $escola, null, $codigo, 'termo_reserva');
            } catch (\Throwable $e) {
                error_log('[MatriculaAssinatura] termo por modelo falhou, usando padrão: ' . $e->getMessage());
            }
        }

        $html = $this->htmlTermoPreMatricula($proc, $escola, $svc);

        return $this->salvarPdf($html, 'termo_reserva_' . (int) $proc['id']);
    }

    /**
     * @return array{0:string,1:string} [caminho relativo, sha256 do PDF]
     */
    private function gerarManifesto(array $assinatura, array $processo): array
    {
        $esc = static fn ($s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $escola = (new MatriculaProcessoService($this->db))->getEscola();
        $documento = $assinatura['tipo'] === self::TIPO_TERMO ? 'Termo de pré-matrícula' : 'Contrato de matrícula';

        $linhasEventos = '';
        foreach ($this->assinaturas->listarEventos((int) $assinatura['id']) as $ev) {
            $linhasEventos .= '<tr><td>' . $esc($ev['created_at']) . '</td><td>' . $esc($ev['evento']) . '</td><td>'
                . $esc($ev['ip'] ?? '') . '</td></tr>';
        }

        $html = '<html><head><meta charset="UTF-8"><style>body{font-family:"DejaVu Sans",sans-serif;font-size:11px}'
            . 'h1{font-size:15px}table{width:100%;border-collapse:collapse}td,th{border:1px solid #ccc;padding:4px;text-align:left}'
            . '.hash{font-family:monospace;font-size:10px;word-break:break-all}</style></head><body>'
            . '<h1>Manifesto de assinatura eletrônica</h1>'
            . '<p>' . $esc($escola['nome'] ?? 'Escola') . '</p>'
            . '<table>'
            . '<tr><th>Documento</th><td>' . $esc($documento) . ' — processo #' . (int) $processo['id'] . '</td></tr>'
            . '<tr><th>Aluno(a)</th><td>' . $esc($processo['aluno_nome'] ?? '') . '</td></tr>'
            . '<tr><th>SHA-256 do documento</th><td class="hash">' . $esc($assinatura['documento_hash'] ?? 'não disponível') . '</td></tr>'
            . '<tr><th>Signatário</th><td>' . $esc($assinatura['assinante_nome']) . ' (cadastro: ' . $esc($assinatura['signatario_nome']) . ')</td></tr>'
            . '<tr><th>CPF</th><td>' . $esc($assinatura['signatario_cpf'] ?? '—') . '</td></tr>'
            . '<tr><th>E-mail verificado</th><td>' . $esc($this->mascararEmail((string) $assinatura['signatario_email'])) . '</td></tr>'
            . '<tr><th>Método</th><td>Código de 6 dígitos enviado por e-mail (validade de '
                . (int) (self::OTP_VALIDADE_SEGUNDOS / 60) . ' minutos)</td></tr>'
            . '<tr><th>Data/hora</th><td>' . $esc($assinatura['assinado_em']) . ' (horário do servidor)</td></tr>'
            . '<tr><th>IP</th><td>' . $esc($assinatura['assinante_ip']) . '</td></tr>'
            . '<tr><th>Navegador</th><td>' . $esc(mb_substr((string) ($assinatura['assinante_user_agent'] ?? ''), 0, 200)) . '</td></tr>'
            . '</table>'
            . '<h2 style="font-size:13px">Trilha de eventos</h2>'
            . '<table><tr><th>Data/hora</th><th>Evento</th><th>IP</th></tr>' . $linhasEventos
            . '<tr><td>' . $esc($assinatura['assinado_em']) . '</td><td>assinada</td><td>' . $esc($assinatura['assinante_ip']) . '</td></tr>'
            . '</table></body></html>';

        $rel = $this->salvarPdf($html, 'manifesto_' . (int) $assinatura['id'], 'assinaturas');
        $abs = $this->resolverArquivoStorage($rel);
        $hash = $abs !== null ? (hash_file('sha256', $abs) ?: '') : '';
        return [$rel, $hash];
    }

    private function salvarPdf(string $html, string $prefixo, string $subpasta = 'esteira'): string
    {
        $options = new \Dompdf\Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $relDir = 'storage/enrollments/' . $this->tenantSlug() . '/' . $subpasta . '/';
        $absDir = $this->raizBackend() . '/' . $relDir;
        if (!is_dir($absDir) && !mkdir($absDir, 0775, true) && !is_dir($absDir)) {
            throw new \RuntimeException('Não foi possível criar a pasta de documentos.');
        }
        $arquivo = $prefixo . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.pdf';
        if (file_put_contents($absDir . $arquivo, $dompdf->output()) === false) {
            throw new \RuntimeException('Falha ao gravar o PDF.');
        }
        return $relDir . $arquivo;
    }

    private function avancarSeNecessario(array $proc, string $para, ?array $user, string $acao): void
    {
        $de = (string) $proc['status'];
        if ($de === $para) {
            return;
        }
        if (!$this->processos->transicionarSeStatus((int) $proc['id'], $de, $para, $user, $acao)) {
            throw new \InvalidArgumentException('O processo mudou de etapa enquanto você enviava. Atualize a página.');
        }
    }

    private function contratoPrincipal(int $processoId): ?array
    {
        try {
            $row = $this->db->fetch(
                "SELECT id, pdf_path, status FROM matricula_processos_contratos
                 WHERE enrollment_id = :pid AND tipo = 'matricula' LIMIT 1",
                ['pid' => $processoId]
            );
            return $row ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function carregarProcesso(int $id): array
    {
        $proc = $this->processos->findById($id);
        if (!$proc) {
            throw new \InvalidArgumentException('Processo não encontrado.');
        }
        return $proc;
    }

    private function exigirDadosSignatario(array $proc): void
    {
        if (trim((string) ($proc['resp_nome'] ?? '')) === '') {
            throw new \InvalidArgumentException('Informe o nome do responsável antes de enviar.');
        }
        $email = trim((string) ($proc['resp_email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Informe um e-mail válido do responsável: o código de assinatura vai por e-mail.');
        }
    }

    /**
     * Limite por IP: Redis quando disponível; sem Redis, conta eventos gravados na janela.
     */
    private function limiteIpExcedido(string $acao, string $ip, int $max, string $eventoFallback): bool
    {
        $tenant = defined('TENANT_ID') ? (string) TENANT_ID : 'single';
        $chave = 'matricula_otp_' . $acao . '_' . $tenant . '_' . sha1($ip);
        try {
            $valor = RedisCache::get($chave);
            if ($valor === null) {
                if (RedisCache::set($chave, '1', self::IP_JANELA_SEGUNDOS)) {
                    return false;
                }
                return $this->assinaturas->contarEventosPorIp($ip, $eventoFallback, self::IP_JANELA_SEGUNDOS) >= $max;
            }
            $n = (int) $valor + 1;
            RedisCache::set($chave, (string) $n, self::IP_JANELA_SEGUNDOS);
            return $n > $max;
        } catch (\Throwable $e) {
            return $this->assinaturas->contarEventosPorIp($ip, $eventoFallback, self::IP_JANELA_SEGUNDOS) >= $max;
        }
    }

    public static function diasReserva(): int
    {
        $dias = self::RESERVA_DIAS_PADRAO;
        try {
            if (class_exists('\\App\\Core\\LayoutHelper')) {
                $cfg = (int) \App\Core\LayoutHelper::get('matricula_esteira_reserva_dias', (string) self::RESERVA_DIAS_PADRAO);
                if ($cfg >= 1 && $cfg <= 60) {
                    $dias = $cfg;
                }
            }
        } catch (\Throwable $e) {
            // padrão
        }
        return $dias;
    }

    public static function mascararEmail(string $email): string
    {
        $partes = explode('@', $email, 2);
        if (count($partes) !== 2 || $partes[0] === '') {
            return '***';
        }
        return mb_substr($partes[0], 0, 1) . str_repeat('*', max(2, min(6, mb_strlen($partes[0]) - 1))) . '@' . $partes[1];
    }

    private function enviarEmailSemFalhar(string $para, string $assunto, string $titulo, array $paragrafos, ?string $linkUrl = null, ?string $linkTexto = null, string $evento = 'assinatura', string $categoria = 'transacional', ?int $validadeSegundos = null): bool
    {
        if (!$this->email->estaConfigurado()) {
            return false;
        }
        try {
            $this->email->enviar($para, $assunto, $titulo, $paragrafos, $linkUrl, $linkTexto, $evento, $categoria, $validadeSegundos);
            return true;
        } catch (\Throwable $e) {
            error_log('[MatriculaAssinatura] e-mail: ' . $e->getMessage());
            return false;
        }
    }

    private function linkAssinatura(string $token): string
    {
        return MatriculaEsteiraEmailService::baseUrl() . '/matricula/assinar/' . $token;
    }

    private function normalizarToken(string $token): string
    {
        $token = strtolower(trim($token));
        return preg_match('/^[a-f0-9]{64}$/', $token) ? $token : '';
    }

    private function ipAtual(): ?string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        return $ip !== '' ? $ip : null;
    }

    private function resolverArquivoStorage(string $relativo): ?string
    {
        $relativo = ltrim(str_replace(['..', '\\'], '', $relativo), '/');
        if ($relativo === '' || !str_starts_with($relativo, 'storage/')) {
            return null;
        }
        $base = realpath($this->raizBackend() . '/storage');
        $abs = realpath($this->raizBackend() . '/' . $relativo);
        if ($base === false || $abs === false || !str_starts_with($abs, $base) || !is_file($abs)) {
            return null;
        }
        return $abs;
    }

    private function tenantSlug(): string
    {
        return defined('TENANT_SLUG') ? (preg_replace('/[^a-z0-9_-]/i', '_', (string) TENANT_SLUG) ?: 'escola') : 'escola';
    }

    private function raizBackend(): string
    {
        return dirname(__DIR__, 4);
    }

    private function temColuna(string $tabela, string $coluna): bool
    {
        if (!preg_match('/^[a-z0-9_]+$/i', $tabela) || !preg_match('/^[a-z0-9_]+$/i', $coluna)) {
            return false;
        }
        try {
            return (bool) $this->db->fetch('SHOW COLUMNS FROM `' . $tabela . '` LIKE ?', [$coluna]);
        } catch (\Throwable $e) {
            return false;
        }
    }
}

if (!class_exists('MatriculaAssinaturaService', false) && class_exists(__NAMESPACE__ . '\\MatriculaAssinaturaService', false)) {
    class_alias(__NAMESPACE__ . '\\MatriculaAssinaturaService', 'MatriculaAssinaturaService');
}
