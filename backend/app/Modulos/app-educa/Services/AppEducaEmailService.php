<?php

namespace App\Modulos\AppEduca\Services;

use App\Modulos\EducaMail\Services\Contexto;
use App\Modulos\EducaMail\Services\EnvioInstitucionalService;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * E-mails transacionais da conta global (código de verificação / recuperação de senha).
 *
 * Não usa o EmailService do tenant: a conta global vive no MASTER e não existe config_layout aqui.
 * Mesmas variáveis MAIL_* do segundo fator do painel master.
 */
class AppEducaEmailService
{
    public function configurado(): bool
    {
        return $this->env('MAIL_HOST', 'smtp-relay.gmail.com') !== '';
    }

    public function enviarCodigo(string $email, string $nome, string $codigo, string $finalidade, int $validadeMinutos): bool
    {
        $assunto = $finalidade === 'recuperar_senha' ? 'Recuperação de senha — App Educa' : 'Confirme seu e-mail — App Educa';
        $acao = $finalidade === 'recuperar_senha' ? 'redefinir sua senha' : 'confirmar seu e-mail';
        $nomeSeguro = htmlspecialchars($nome !== '' ? $nome : 'responsável', ENT_QUOTES, 'UTF-8');
        $corpo = '<div style="font-family: sans-serif; color: #0f172a; line-height: 1.5;">'
            . '<p>Olá, ' . $nomeSeguro . '.</p>'
            . '<p>Use este código para ' . $acao . ' no App Educa:</p>'
            . '<p style="font-size: 28px; font-weight: 700; letter-spacing: 6px;">' . htmlspecialchars($codigo, ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p>Ele vale por ' . $validadeMinutos . ' minutos e só pode ser usado uma vez.</p>'
            . '<p>Se você não pediu isso, ignore este e-mail.</p></div>';
        $alt = "Seu código do App Educa é {$codigo}. Vale por {$validadeMinutos} minutos. Se você não pediu, ignore.";

        $institucional = $this->enviarInstitucional($finalidade, $email, $assunto, $corpo, $alt);
        if ($institucional !== null) {
            return $institucional;
        }
        if (!$this->configurado()) {
            $this->registrarSemEnvio($email, $codigo);
            return false;
        }
        try {
            if (!class_exists(PHPMailer::class)) {
                $autoload = __DIR__ . '/../../../../vendor/autoload.php';
                if (is_file($autoload)) {
                    require_once $autoload;
                }
            }
            if (!class_exists(PHPMailer::class)) {
                throw new \RuntimeException('PHPMailer indisponível.');
            }
            $porta = (int) $this->env('MAIL_PORT', '587');
            $porta = $porta > 0 ? $porta : 587;
            $usuario = $this->env('MAIL_USERNAME', '');
            $senha = $this->env('MAIL_PASSWORD', '');

            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $this->env('MAIL_HOST', 'smtp-relay.gmail.com');
            $mail->Port = $porta;
            $mail->Timeout = 15;
            $mail->CharSet = 'UTF-8';
            $mail->SMTPAuth = $usuario !== '' && $senha !== '';
            if ($mail->SMTPAuth) {
                $mail->Username = $usuario;
                $mail->Password = $senha;
            }
            $mail->SMTPSecure = $porta === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
            $mail->setFrom($this->env('MAIL_FROM_ADDRESS', 'noreply@educatudo.com') ?: 'noreply@educatudo.com', $this->env('MAIL_FROM_NAME', 'EducaTudo') ?: 'EducaTudo');
            $mail->addAddress($email, $nome);
            $mail->isHTML(true);
            $mail->Subject = $assunto;
            $mail->Body = $corpo;
            $mail->AltBody = $alt;
            $mail->send();
            return true;
        } catch (\Throwable $e) {
            error_log('[AppEduca] falha ao enviar e-mail de código: ' . $e->getMessage());
            return false;
        }
    }

    /** Remetente institucional do EducaMail quando o Master habilitou; null = segue no MAIL_*. */
    private function enviarInstitucional(string $finalidade, string $email, string $assunto, string $html, string $texto): ?bool
    {
        try {
            $servico = new EnvioInstitucionalService(Contexto::masterPdo());
        } catch (\Throwable $e) {
            return null;
        }
        try {
            return $servico->enviar('app_educa_' . preg_replace('/[^a-z_]/', '', $finalidade), $email, $assunto, $html, $texto);
        } catch (\Throwable $e) {
            error_log('[AppEduca] EducaMail institucional falhou: ' . get_class($e));
            return null;
        }
    }

    /** Só em desenvolvimento o código vai para o log; em produção nunca. */
    private function registrarSemEnvio(string $email, string $codigo): void
    {
        if (defined('ENVIRONMENT') && ENVIRONMENT === 'development') {
            error_log('[AppEduca][dev] e-mail não configurado. Código para ' . $email . ': ' . $codigo);
        } else {
            error_log('[AppEduca] e-mail não configurado: código de verificação não enviado.');
        }
    }

    private function env(string $chave, string $padrao): string
    {
        $valor = function_exists('env') ? env($chave, $padrao) : $padrao;
        $valor = trim((string) $valor);
        if (strlen($valor) >= 2 && (($valor[0] === '"' && substr($valor, -1) === '"') || ($valor[0] === "'" && substr($valor, -1) === "'"))) {
            $valor = trim(substr($valor, 1, -1));
        }
        return $valor;
    }
}
