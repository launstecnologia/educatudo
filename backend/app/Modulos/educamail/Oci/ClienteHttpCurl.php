<?php

namespace App\Modulos\EducaMail\Oci;

/** cURL com TLS 1.2+ e verificação de certificado sempre ligada. */
final class ClienteHttpCurl implements ClienteHttp
{
    public function enviar(string $metodo, string $url, array $headers, string $corpo, int $timeout): RespostaHttp
    {
        $ch = curl_init($url);
        $linhas = [];
        foreach ($headers as $nome => $valor) {
            $linhas[] = $nome . ': ' . $valor;
        }
        $recebidos = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => strtoupper($metodo),
            CURLOPT_HTTPHEADER => $linhas,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADERFUNCTION => static function ($c, string $linha) use (&$recebidos): int {
                $pos = strpos($linha, ':');
                if ($pos !== false) {
                    $recebidos[strtolower(trim(substr($linha, 0, $pos)))] = trim(substr($linha, $pos + 1));
                }
                return strlen($linha);
            },
        ]);
        if ($corpo !== '' || in_array(strtoupper($metodo), ['POST', 'PUT'], true)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $corpo);
        }
        $resposta = curl_exec($ch);
        if ($resposta === false) {
            $erro = curl_errno($ch);
            $enviado = (int) curl_getinfo($ch, CURLINFO_SIZE_UPLOAD) > 0 || (float) curl_getinfo($ch, CURLINFO_PRETRANSFER_TIME) > 0;
            $mensagem = curl_error($ch);
            curl_close($ch);
            $antesDeConectar = in_array($erro, [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT, CURLE_SSL_CONNECT_ERROR], true);
            throw new ErroTransporteHttp('Falha de rede com a OCI: ' . $mensagem, $enviado && !$antesDeConectar);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return new RespostaHttp($status, $recebidos, (string) $resposta);
    }
}
