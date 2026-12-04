<?php

namespace App\Modulos\Bancario\Providers\BancoDoBrasil;

use App\Modulos\Bancario\Contracts\TransporteHttpBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;

/**
 * POST só para a URL de token de sandbox declarada no contrato. TLS verificado, sem redirecionar.
 */
final class TransporteCurlBancoDoBrasil implements TransporteHttpBancario
{
    public function __construct(private readonly int $timeoutSegundos = 10)
    {
    }

    public function postFormulario(string $url, array $campos, array $cabecalhos): array
    {
        if (!ClienteOAuthBancoDoBrasil::urlPermitidaNestaFase($url)) {
            throw new BancarioException('host_recusado', 'Host fora da lista de token de sandbox do contrato.');
        }
        if (!function_exists('curl_init')) {
            throw new BancarioException('comunicacao_indisponivel', 'cURL não está disponível. Nenhuma cobrança foi emitida.');
        }

        $headers = ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'];
        foreach ($cabecalhos as $nome => $valor) {
            if (strtolower((string) $nome) === 'content-type') {
                continue;
            }
            $headers[] = $nome . ': ' . $valor;
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new BancarioException('comunicacao_indisponivel', 'Não foi possível abrir a conexão de sandbox. Nenhuma cobrança foi emitida.');
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($campos),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => $this->timeoutSegundos,
            CURLOPT_TIMEOUT => $this->timeoutSegundos,
        ]);
        $corpo = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($corpo === false) {
            throw new BancarioException('comunicacao_indisponivel', 'Falha de TLS ou rede ao pedir o token de sandbox. Nenhuma cobrança foi emitida.');
        }
        return ['status' => $status, 'corpo' => (string) $corpo];
    }
}
