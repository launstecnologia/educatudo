<?php

namespace App\Modulos\Bancario\Providers\Itau;

use App\Modulos\Bancario\Catalogo\ContratosItau;
use App\Modulos\Bancario\Contracts\TransporteApiBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;

/**
 * HTTPS só para os servidores do Itaú, sem redirecionar. Em produção o Itaú exige certificado (mTLS):
 * certificado e chave vêm do cofre em memória (PEM) e não são gravados em disco.
 */
final class TransporteCurlItau implements TransporteApiBancario
{
    public function __construct(
        private readonly ?string $certificadoPem = null,
        private readonly ?string $chavePem = null,
        private readonly int $timeoutSegundos = 20
    ) {
    }

    public function enviar(string $metodo, string $url, ?string $corpo, array $cabecalhos): array
    {
        if (!self::urlPermitida($url) || !in_array($metodo, ['GET', 'POST', 'PATCH'], true)) {
            throw new BancarioException('host_recusado', 'Endereço fora dos servidores de cobrança do Itaú.');
        }
        if (!function_exists('curl_init')) {
            throw new BancarioException('comunicacao_indisponivel', 'cURL não está disponível. Nenhuma cobrança foi emitida.');
        }
        $headers = ['Accept: application/json'];
        foreach ($cabecalhos as $nome => $valor) {
            $headers[] = $nome . ': ' . $valor;
        }
        $ch = curl_init($url);
        if ($ch === false) {
            return ['status' => 0, 'corpo' => '', 'timeout' => 'antes'];
        }
        $opcoes = [
            CURLOPT_CUSTOMREQUEST => $metodo,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => $this->timeoutSegundos,
            CURLOPT_TIMEOUT => $this->timeoutSegundos,
        ];
        if ($corpo !== null) {
            $opcoes[CURLOPT_POSTFIELDS] = $corpo;
        }
        if ($this->certificadoPem !== null && $this->certificadoPem !== '' && $this->chavePem !== null && $this->chavePem !== '') {
            $opcoes[CURLOPT_SSLCERTTYPE] = 'PEM';
            $opcoes[CURLOPT_SSLCERT_BLOB] = $this->certificadoPem;
            $opcoes[CURLOPT_SSLKEYTYPE] = 'PEM';
            $opcoes[CURLOPT_SSLKEY_BLOB] = $this->chavePem;
        }
        curl_setopt_array($ch, $opcoes);
        $resposta = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno = curl_errno($ch);
        curl_close($ch);
        if ($resposta === false) {
            $antes = in_array($errno, [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT], true);
            return ['status' => 0, 'corpo' => '', 'timeout' => $antes ? 'antes' : 'depois'];
        }
        return ['status' => $status, 'corpo' => (string) $resposta, 'timeout' => null];
    }

    public static function urlPermitida(string $url): bool
    {
        $partes = parse_url($url);
        if (!is_array($partes) || ($partes['scheme'] ?? '') !== 'https' || isset($partes['user']) || isset($partes['port'])) {
            return false;
        }
        return in_array($partes['host'] ?? '', ContratosItau::hosts(), true);
    }
}
