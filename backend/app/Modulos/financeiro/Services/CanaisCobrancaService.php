<?php

namespace App\Modulos\Financeiro\Services;

use App\Core\Database;
use App\Modulos\EducaConnect\Services\CanalQrTesteService;
use App\Modulos\Matricula\Services\MatriculaSmsService;

/**
 * Canais de envio da régua que dependem de outros módulos:
 * - WhatsApp: a instância uazapi que a escola já conectou no EducaConnect.
 * - SMS: a KingSMS (credenciais KINGSMS_LOGIN e KINGSMS_TOKEN do servidor), a mesma da esteira de matrícula.
 * O e-mail fica em ReguaCobrancaService::enviarEmail.
 */
final class CanaisCobrancaService
{
    private ?CanalQrTesteService $canalWhatsapp = null;
    private bool $canalWhatsappCarregado = false;

    public function __construct(private Database $db, private int $escolaId)
    {
    }

    /** @return array{pronto:bool,detalhe:string} */
    public function statusWhatsapp(): array
    {
        if (!class_exists(CanalQrTesteService::class)) {
            return ['pronto' => false, 'detalhe' => 'Módulo EducaConnect indisponível.'];
        }
        if (!$this->educaConnectAtivo()) {
            return ['pronto' => false, 'detalhe' => 'O EducaConnect não está ativo nesta escola.'];
        }
        if ($this->canalWhatsapp() === null) {
            return ['pronto' => false, 'detalhe' => 'O WhatsApp da escola não está conectado no EducaConnect.'];
        }
        return ['pronto' => true, 'detalhe' => 'Número cadastrado no EducaConnect (a sessão é verificada no envio).'];
    }

    /** @return array{pronto:bool,detalhe:string} */
    public function statusSms(): array
    {
        if (!class_exists(MatriculaSmsService::class) || !(new MatriculaSmsService())->estaConfigurado()) {
            return ['pronto' => false, 'detalhe' => 'A KingSMS não está configurada neste servidor.'];
        }
        return ['pronto' => true, 'detalhe' => 'SMS pela KingSMS.'];
    }

    /** @return array{status:string,erro:?string} */
    public function enviarWhatsapp(string $destino, ?string $assunto, string $corpo): array
    {
        $status = $this->statusWhatsapp();
        if (!$status['pronto']) {
            return ['status' => 'falha', 'erro' => $status['detalhe']];
        }
        $canal = $this->canalWhatsapp();
        if ($canal === null) {
            return ['status' => 'falha', 'erro' => 'O WhatsApp da escola não está conectado no EducaConnect.'];
        }
        $resultado = $canal->enviarTexto($canal->identificador(), '', $destino, $corpo, 'regua-cobranca');
        // Espaça os envios: o canal é WhatsApp Web e rajada de mensagens aumenta o risco de bloqueio do número.
        usleep(random_int(1500000, 3000000));
        return match ($resultado['estado'] ?? '') {
            'accepted' => ['status' => 'enviado', 'erro' => null],
            'failed'   => ['status' => 'falha', 'erro' => 'O WhatsApp recusou a mensagem.'],
            default    => ['status' => 'falha', 'erro' => 'O WhatsApp não confirmou o envio; a mensagem pode ou não ter chegado.'],
        };
    }

    /** @return array{status:string,erro:?string} */
    public function enviarSms(string $destino, ?string $assunto, string $corpo): array
    {
        $status = $this->statusSms();
        if (!$status['pronto']) {
            return ['status' => 'falha', 'erro' => $status['detalhe']];
        }
        // A KingSMS aceita só ASCII e 160 caracteres. Cortamos aqui para o texto não virar só o link.
        $texto = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $corpo);
        $texto = is_string($texto) && $texto !== '' ? $texto : $corpo;
        $texto = preg_replace('/[^\x20-\x7E]/', '', $texto) ?? '';
        $texto = substr(trim(preg_replace('/\s+/', ' ', $texto) ?? ''), 0, 160);
        if ($texto === '') {
            return ['status' => 'falha', 'erro' => 'Mensagem vazia depois de converter para SMS.'];
        }
        $resultado = (new MatriculaSmsService())->enviar($destino, [$texto]);
        return !empty($resultado['enviado'])
            ? ['status' => 'enviado', 'erro' => null]
            : ['status' => 'falha', 'erro' => 'A KingSMS não confirmou o envio.'];
    }

    private function canalWhatsapp(): ?CanalQrTesteService
    {
        if (!$this->canalWhatsappCarregado) {
            $this->canalWhatsappCarregado = true;
            try {
                $this->canalWhatsapp = CanalQrTesteService::daEscola($this->escolaId);
            } catch (\Throwable $e) {
                $this->canalWhatsapp = null;
            }
        }
        return $this->canalWhatsapp;
    }

    private function educaConnectAtivo(): bool
    {
        try {
            $linha = $this->db->fetch("SELECT config_value FROM config_layout WHERE config_key = 'module_educaconnect' LIMIT 1");
        } catch (\Throwable $e) {
            return false;
        }
        return (string) ($linha['config_value'] ?? '') === '1';
    }
}
