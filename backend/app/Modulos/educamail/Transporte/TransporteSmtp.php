<?php

namespace App\Modulos\EducaMail\Transporte;

use PHPMailer\PHPMailer\Exception as ErroPhpMailer;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * SMTP com TLS validado (OCI SMTP ou SMTP próprio da escola).
 * $ipFixado: IP já validado contra SSRF; conecta nele e valida o certificado pelo $host.
 */
final class TransporteSmtp implements TransporteEmail
{
    public function __construct(
        private string $host,
        private int $porta,
        private string $seguranca,
        private string $usuario,
        private string $senha,
        private string $nome = 'smtp',
        private ?string $ipFixado = null,
        private int $timeout = 20
    ) {
    }

    public function nome(): string
    {
        return $this->nome;
    }

    public function enviar(MensagemPronta $m): ResultadoTransporte
    {
        $mail = $this->criar();
        try {
            MontadorMime::preparar($mail, $m);
        } catch (\InvalidArgumentException $e) {
            return ResultadoTransporte::permanente($e->getMessage());
        }
        try {
            $mail->send();
            return ResultadoTransporte::aceito(null);
        } catch (ErroPhpMailer $e) {
            return self::classificar($mail, $e->getMessage());
        } finally {
            $mail->smtpClose();
        }
    }

    /** Conecta, autentica e encerra, sem enviar nada. */
    public function testarConexao(): ?string
    {
        $mail = $this->criar();
        try {
            if (!$mail->smtpConnect($mail->SMTPOptions)) {
                return 'Não foi possível conectar e autenticar no servidor SMTP.';
            }
            return null;
        } catch (ErroPhpMailer $e) {
            return 'Falha SMTP: ' . $e->getMessage();
        } finally {
            $mail->smtpClose();
        }
    }

    private function criar(): PHPMailer
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $this->ipFixado ?? $this->host;
        $mail->Port = $this->porta;
        $mail->SMTPAuth = true;
        $mail->Username = $this->usuario;
        $mail->Password = $this->senha;
        $mail->SMTPSecure = $this->seguranca === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->SMTPAutoTLS = false;
        $mail->Timeout = $this->timeout;
        $mail->Hostname = 'educamail.local';
        $mail->SMTPOptions = ['ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
            'peer_name' => $this->host,
            'SNI_enabled' => true,
            'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0),
        ]];
        return $mail;
    }

    private static function classificar(PHPMailer $mail, string $mensagem): ResultadoTransporte
    {
        $smtp = $mail->getSMTPInstance();
        $erro = $smtp->getError();
        $codigo = (int) ($erro['smtp_code'] ?? 0);
        $detalhe = trim($mensagem . ' ' . ($erro['detail'] ?? ''));
        if ($codigo >= 500) {
            return ResultadoTransporte::permanente('SMTP ' . $codigo . ': ' . $detalhe);
        }
        if ($codigo >= 400) {
            return ResultadoTransporte::transitorio('SMTP ' . $codigo . ': ' . $detalhe);
        }
        // Queda durante o DATA sem código de resposta: o servidor pode ter aceitado.
        if (str_contains($mensagem, 'data not accepted')) {
            return ResultadoTransporte::incerto('Conexão SMTP encerrada durante a transmissão: ' . $detalhe);
        }
        return ResultadoTransporte::transitorio($detalhe);
    }
}
