<?php

namespace App\Modulos\Matricula\Services;

/**
 * SMS da esteira pela KingSMS.
 * POST https://painel.kingsms.com.br/kingsms/api?acao=sendsms
 * Campos: login, token, numero (DDD + número) e msg (até 160 caracteres, sem acento).
 */
class MatriculaSmsService
{
    private const URL = 'https://painel.kingsms.com.br/kingsms/api?acao=sendsms';

    public function estaConfigurado(): bool
    {
        return $this->login() !== '' && $this->token() !== '';
    }

    /**
     * Envia um ou mais textos. Cada um vira um SMS. Não interrompe a esteira se a API falhar.
     *
     * @param list<string> $textos
     * @return array{enviado:bool,quantidade:int}
     */
    public function enviar(string $telefone, array $textos): array
    {
        if (!$this->estaConfigurado()) {
            return ['enviado' => false, 'quantidade' => 0];
        }
        try {
            $numero = $this->numero($telefone);
        } catch (\InvalidArgumentException $e) {
            error_log('[MatriculaSms] ' . $e->getMessage());
            return ['enviado' => false, 'quantidade' => 0];
        }

        $quantidade = 0;
        foreach ($textos as $texto) {
            $msg = $this->mensagem((string) $texto);
            if ($msg === '') {
                continue;
            }
            if ($this->disparar($numero, $msg)) {
                $quantidade++;
            }
        }
        return ['enviado' => $quantidade > 0, 'quantidade' => $quantidade];
    }

    private function disparar(string $numero, string $msg): bool
    {
        $corpo = http_build_query([
            'login' => $this->login(),
            'token' => $this->token(),
            'numero' => $numero,
            'msg' => $msg,
        ]);
        $ch = curl_init(self::URL);
        if ($ch === false) {
            return false;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $corpo,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);
        $resposta = curl_exec($ch);
        $erro = curl_error($ch);
        curl_close($ch);
        if (!is_string($resposta) || $resposta === '') {
            error_log('[MatriculaSms] sem resposta' . ($erro !== '' ? ': ' . $erro : ''));
            return false;
        }
        $json = json_decode($resposta, true);
        if (!is_array($json) || ($json['status'] ?? '') !== 'success') {
            $causa = is_array($json) ? (string) ($json['cause'] ?? 'erro') : 'resposta invalida';
            error_log('[MatriculaSms] ' . $causa);
            return false;
        }
        return true;
    }

    private function numero(string $telefone): string
    {
        $d = preg_replace('/\D+/', '', $telefone) ?? '';
        if (str_starts_with($d, '55') && strlen($d) > 11) {
            $d = substr($d, 2);
        }
        if (strlen($d) < 10 || strlen($d) > 11) {
            throw new \InvalidArgumentException('Telefone sem DDD para SMS.');
        }
        return $d;
    }

    private function mensagem(string $texto): string
    {
        $limpo = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto);
        $texto = is_string($limpo) && $limpo !== '' ? $limpo : $texto;
        $texto = preg_replace('/[^\x20-\x7E]/', '', $texto) ?? '';
        $texto = trim(preg_replace('/\s+/', ' ', $texto) ?? '');
        if (strlen($texto) <= 160) {
            return $texto;
        }
        if (preg_match('#https?://\S+#', $texto, $url) && strlen($url[0]) <= 160) {
            return $url[0];
        }
        return substr($texto, 0, 160);
    }

    private function login(): string
    {
        return trim((string) (getenv('KINGSMS_LOGIN') ?: ''));
    }

    private function token(): string
    {
        return trim((string) (getenv('KINGSMS_TOKEN') ?: ''));
    }
}
