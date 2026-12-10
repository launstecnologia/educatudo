<?php

namespace App\Modulos\EducaFiscal\Infra;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Servicos\ArquivoNfse;

/**
 * HTTP só para os hosts oficiais da Focus. Sem emissão de nota.
 * Fontes consultadas em 04/12/2026:
 * https://doc.focusnfe.com.br/reference/autenticacao.md
 * https://doc.focusnfe.com.br/reference/ambiente.md
 */
final class TransporteCurlFocus implements TransporteHttpFiscal
{
    public function enviar(array $pedido): array
    {
        $url = (string) ($pedido['url'] ?? '');
        $token = (string) ($pedido['token'] ?? '');
        $metodo = strtoupper((string) ($pedido['metodo'] ?? 'GET'));
        if (!self::urlPermitida($url, $metodo, !empty($pedido['cadastro_real']))) {
            throw new FiscalException('host_recusado', 'A URL não está na lista de hosts da Focus.');
        }
        if ($token === '' || str_contains($token, ':') || preg_match('/\s/', $token)) {
            throw new FiscalException('token_invalido', 'O token da Focus é obrigatório e não pode ir na URL.');
        }
        if (!function_exists('curl_init')) {
            throw new FiscalException('curl_indisponivel', 'cURL não está disponível neste servidor.');
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new FiscalException('curl_indisponivel', 'Não foi possível iniciar a chamada à Focus.');
        }
        $headers = ['Accept: application/json'];
        $opcoes = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_USERPWD => $token . ':',
            CURLOPT_CUSTOMREQUEST => $metodo,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROXY => '',
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_USERAGENT => 'EducaTudo-Fiscal/0.2',
        ];
        if (isset($pedido['corpo'])) {
            $json = json_encode($pedido['corpo'], JSON_UNESCAPED_UNICODE);
            if ($json === false) {
                throw new FiscalException('corpo_invalido', 'Não foi possível montar o JSON da Focus.');
            }
            $headers[] = 'Content-Type: application/json';
            $opcoes[CURLOPT_POSTFIELDS] = $json;
        }
        $opcoes[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $opcoes);
        $bruto = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $erro = curl_error($ch);
        curl_close($ch);
        if ($bruto === false) {
            throw new FiscalException('falha_rede', 'A Focus não respondeu. ' . self::erroSemSegredo($erro, $token));
        }
        if (strlen((string) $bruto) > 2000000) {
            throw new FiscalException('resposta_grande', 'A resposta da Focus passou do limite aceito.');
        }
        return [
            'status' => $status,
            'bruto' => (string) $bruto,
        ];
    }

    /**
     * $cadastroReal libera POST /v2/empresas e PUT /v2/empresas/{id} sem dry_run.
     * Só ClienteFocus::cadastrarEmpresa/atualizarCadastroEmpresa ligam essa trava.
     */
    public static function urlPermitida(string $url, string $metodo = 'GET', bool $cadastroReal = false): bool
    {
        $partes = parse_url($url);
        if (!is_array($partes) || strtolower((string) ($partes['scheme'] ?? '')) !== 'https') {
            return false;
        }
        $portaFora = isset($partes['port']) && (int) $partes['port'] !== 443;
        if (isset($partes['user']) || isset($partes['pass']) || $portaFora) {
            return false;
        }
        $host = strtolower((string) ($partes['host'] ?? ''));
        if (!in_array($host, ['api.focusnfe.com.br', 'homologacao.focusnfe.com.br'], true)) {
            return false;
        }
        if (isset($partes['fragment'])) {
            return false;
        }
        $caminhoArquivo = rawurldecode((string) ($partes['path'] ?? ''));
        if (str_contains($caminhoArquivo, '%') || str_contains($caminhoArquivo, '\\')) {
            return false;
        }
        if (ArquivoNfse::caminhoXml($caminhoArquivo) !== null) {
            $queryArquivo = self::queryExata((string) ($partes['query'] ?? ''));
            return $queryArquivo === [] && strtoupper($metodo) === 'GET';
        }
        $caminho = self::caminhoCanonico((string) ($partes['path'] ?? ''));
        if ($caminho === null) {
            return false;
        }
        $empresa = (bool) preg_match('#^/v2/empresas(?:/[1-9][0-9]*)?$#', $caminho);
        $cnpj = (bool) preg_match('#^/v2/cnpjs/[a-z0-9]{12}[0-9]{2}$#', $caminho);
        $inutilizacaoNfe = $caminho === '/v2/nfe/inutilizacao';
        $inutilizacaoNfce = $caminho === '/v2/nfce/inutilizacao';
        $cartaNfe = (bool) preg_match('#^/v2/nfe/[a-z0-9]{1,64}/carta_correcao$#', $caminho);
        $consulta = (bool) preg_match('#^/v2/(nfse|nfsen|nfe|nfce)/[a-z0-9]{1,64}$#', $caminho) && !$inutilizacaoNfe && !$inutilizacaoNfce;
        $emissaoServico = (bool) preg_match('#^/v2/(nfse|nfsen)$#', $caminho);
        $emissaoNfe = $caminho === '/v2/nfe';
        $emissaoNfce = $caminho === '/v2/nfce';
        $cancelamentoServico = (bool) preg_match('#^/v2/(nfse|nfsen)/[a-z0-9]{1,64}$#', $caminho);
        $cancelamentoNfe = $consulta && str_starts_with($caminho, '/v2/nfe/');
        $cancelamentoNfce = $consulta && str_starts_with($caminho, '/v2/nfce/');
        if (!$empresa && !$cnpj && !$consulta && !$emissaoServico && !$emissaoNfe && !$emissaoNfce && !$cartaNfe && !$inutilizacaoNfe && !$inutilizacaoNfce) {
            return false;
        }
        $query = self::queryExata((string) ($partes['query'] ?? ''));
        if ($query === null) {
            return false;
        }
        $chaves = $empresa
            ? ($caminho === '/v2/empresas' ? ['dry_run', 'cnpj', 'cpf', 'offset'] : ['dry_run'])
            : (($emissaoServico || $emissaoNfe || $emissaoNfce) ? ['ref', 'forma_emissao'] : []);
        if (($consulta || $cartaNfe || $inutilizacaoNfe || $inutilizacaoNfce) && !$emissaoServico && !$emissaoNfe && !$emissaoNfce && $query !== []) {
            return false;
        }
        $refOk = preg_match('/^[A-Za-z0-9]{1,64}$/', (string) ($query['ref'] ?? ''));
        $offline = !array_key_exists('forma_emissao', $query) || ($emissaoNfce && (string) $query['forma_emissao'] === 'offline');
        $refEmissao = ($emissaoServico || $emissaoNfe || $emissaoNfce) && isset($query['ref']) && count($query) <= 2 && $refOk && $offline && ($emissaoNfce || !array_key_exists('forma_emissao', $query));
        foreach (array_keys($query) as $chave) {
            if (!in_array((string) $chave, $chaves, true)) {
                return false;
            }
        }
        $metodo = strtoupper($metodo);
        if ($metodo === 'DELETE') {
            return ($cancelamentoServico || $cancelamentoNfe || $cancelamentoNfce) && $query === [];
        }
        if (!in_array($metodo, ['GET', 'POST', 'PUT'], true)) {
            return false;
        }
        if ($metodo === 'POST' && $refEmissao && !$emissaoNfe) {
            return true;
        }
        if ($metodo === 'POST' && $emissaoNfe && $refEmissao) {
            return true;
        }
        if ($metodo === 'POST' && ($cartaNfe || $inutilizacaoNfe || $inutilizacaoNfce) && $query === []) {
            return true;
        }
        if ($cadastroReal && in_array($metodo, ['POST', 'PUT'], true)) {
            return $empresa && $query === [] && ($metodo === 'POST' ? $caminho === '/v2/empresas' : $caminho !== '/v2/empresas');
        }
        if (in_array($metodo, ['POST', 'PUT'], true)) {
            return $empresa && !$consulta && !$emissaoServico && !$emissaoNfe && !$emissaoNfce && (string) ($query['dry_run'] ?? '') === '1';
        }
        return !$emissaoServico && !$emissaoNfe && !$emissaoNfce && !$cartaNfe && !$inutilizacaoNfe && !$inutilizacaoNfce;
    }

    /** @return array<string,string>|null */
    private static function queryExata(string $query): ?array
    {
        if ($query === '') {
            return [];
        }
        $pares = [];
        foreach (explode('&', $query) as $parte) {
            if ($parte === '' || !str_contains($parte, '=')) {
                return null;
            }
            [$chaveBruta, $valorBruto] = explode('=', $parte, 2);
            $chave = rawurldecode(str_replace('+', '%2B', $chaveBruta));
            $valor = rawurldecode(str_replace('+', '%2B', $valorBruto));
            if ($chave === '' || str_contains($chave, "\0") || str_contains($valor, "\0") || str_contains($chave, '%') || str_contains($valor, '%')) {
                return null;
            }
            if (array_key_exists($chave, $pares)) {
                return null;
            }
            $pares[$chave] = $valor;
        }
        return $pares;
    }

    private static function caminhoCanonico(string $caminho): ?string
    {
        $decodificado = rawurldecode($caminho);
        if (str_contains($decodificado, '%') || str_contains($decodificado, '\\')) {
            return null;
        }
        $pilha = [];
        foreach (explode('/', strtolower($decodificado)) as $parte) {
            if ($parte === '' || $parte === '.') {
                continue;
            }
            if ($parte === '..') {
                return null;
            }
            if (!preg_match('/^[a-z0-9]+$/', $parte) && $parte !== 'carta_correcao') {
                return null;
            }
            $pilha[] = $parte;
        }
        if ($pilha === []) {
            return null;
        }
        return '/' . implode('/', $pilha);
    }

    private static function erroSemSegredo(string $erro, string $token): string
    {
        $limpo = str_replace($token, '[redigido]', $erro);
        return substr($limpo, 0, 180);
    }
}
