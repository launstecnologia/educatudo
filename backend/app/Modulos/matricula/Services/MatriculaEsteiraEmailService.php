<?php

namespace App\Modulos\Matricula\Services;

use App\Infra\Services\EmailService;

/**
 * E-mails transacionais da esteira (termo, ficha, contrato, código OTP).
 * Corpo mínimo em HTML; todo texto dinâmico passa por htmlspecialchars.
 */
class MatriculaEsteiraEmailService
{
    private ?EmailService $email = null;

    public function estaConfigurado(): bool
    {
        try {
            return $this->email()->isConfigured();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @throws \RuntimeException quando o SMTP da escola não está configurado ou o envio falha
     */
    public function enviar(string $para, string $assunto, string $titulo, array $paragrafos, ?string $linkUrl = null, ?string $linkTexto = null): void
    {
        $para = trim($para);
        if ($para === '' || !filter_var($para, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('E-mail do responsável inválido ou não informado.');
        }
        if (!$this->estaConfigurado()) {
            throw new \RuntimeException('O envio de e-mail não está configurado nesta escola.');
        }

        $esc = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $html = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:0 auto;color:#1f2937">';
        $html .= '<h2 style="color:#111827">' . $esc($titulo) . '</h2>';
        foreach ($paragrafos as $p) {
            $html .= '<p style="line-height:1.5">' . $esc((string) $p) . '</p>';
        }
        if ($linkUrl !== null && $linkUrl !== '') {
            $html .= '<p style="margin:24px 0"><a href="' . $esc($linkUrl) . '" '
                . 'style="background:#2563eb;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;display:inline-block">'
                . $esc($linkTexto ?? 'Abrir') . '</a></p>';
            $html .= '<p style="font-size:12px;color:#6b7280">Se o botão não abrir, copie o endereço: ' . $esc($linkUrl) . '</p>';
        }
        $html .= '</div>';

        try {
            $this->email()->send($para, $assunto, $html, true);
        } catch (\Throwable $e) {
            error_log('[MatriculaEsteiraEmail] ' . $e->getMessage());
            throw new \RuntimeException('Não foi possível enviar o e-mail agora. Tente novamente em instantes.');
        }
    }

    private function email(): EmailService
    {
        if ($this->email === null) {
            $this->email = new EmailService();
        }
        return $this->email;
    }

    public static function baseUrl(): string
    {
        return defined('URL') ? rtrim((string) URL, '/') : '';
    }
}

if (!class_exists('MatriculaEsteiraEmailService', false) && class_exists(__NAMESPACE__ . '\\MatriculaEsteiraEmailService', false)) {
    class_alias(__NAMESPACE__ . '\\MatriculaEsteiraEmailService', 'MatriculaEsteiraEmailService');
}
