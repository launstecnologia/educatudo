<?php

namespace App\Modulos\Bancario\Providers\BancoDoBrasil;

use App\Modulos\Bancario\Catalogo\ContratosBancoDoBrasil;
use App\Modulos\Bancario\Contracts\TransporteApiBancario;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;

/**
 * HTTPS só para os servidores de cobrança do contrato (teste e produção). Sem redirecionar.
 */
final class TransporteCurlCobrancaBancoDoBrasil implements TransporteApiBancario
{

    public function __construct(private readonly int $timeoutSegundos = 20)
    {
    }

    public function enviar(string $metodo, string $url, ?string $corpo, array $cabecalhos): array
    {
        if (!self::urlPermitida($url, $metodo) || !in_array($metodo, ['GET', 'POST'], true)) {
            throw new BancarioException('host_recusado', 'Endereço fora das operações de cobrança permitidas (servidor ou caminho).');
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

    public static function urlPermitida(string $url, string $metodo): bool
    {
        $partes = parse_url($url);
        if (!is_array($partes) || ($partes['scheme'] ?? '') !== 'https' || isset($partes['user']) || isset($partes['port'])) {
            return false;
        }
        $hosts = [
            parse_url(ContratosBancoDoBrasil::HOST_TESTE_COBRANCAS, PHP_URL_HOST),
            parse_url(ContratosBancoDoBrasil::HOST_PRODUCAO_COBRANCAS, PHP_URL_HOST),
        ];
        if (!in_array($partes['host'] ?? '', $hosts, true)) {
            return false;
        }
        $caminho = (string) ($partes['path'] ?? '');
        $teste = parse_url(ContratosBancoDoBrasil::TESTE_PAGAR_BOLEPIX);
        if ($metodo === 'POST' && ($partes['host'] ?? '') === ($teste['host'] ?? '') && $caminho === ($teste['path'] ?? '')) {
            return true; // simulação de pagamento: existe só no servidor de teste
        }
        if ($metodo === 'POST') {
            // Registrar e baixar (RequisicaoBaixaBoleto) são os únicos POST do contrato que o sistema usa.
            return $caminho === '/cobrancas/v2/boletos'
                || (bool) preg_match('#^/cobrancas/v2/boletos/\d{20}/baixar$#', $caminho);
        }
        if ($metodo === 'GET') {
            return (bool) preg_match('#^/cobrancas/v2/boletos/\d{20}$#', $caminho);
        }
        return false;
    }

    public static function host(AmbienteBancario $ambiente = AmbienteBancario::Sandbox): string
    {
        return ContratosBancoDoBrasil::hostCobrancas($ambiente);
    }
}
