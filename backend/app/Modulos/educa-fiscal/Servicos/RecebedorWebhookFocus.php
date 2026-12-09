<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Repositorios\WebhookFiscalRepositorio;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Seguranca\SanitizadorFiscal;

/**
 * Persiste o webhook e responde. Não aplica estado e não emite nota.
 * Fontes em 04/12/2026: webhooks.md, utilizando-webhooks.md, consultar_nfse.md, consultar_nfe.md.
 */
final class RecebedorWebhookFocus
{
    public const LIMITE_BYTES = 262144;

    public function __construct(
        private readonly WebhookFiscalRepositorio $repositorio,
        private readonly CofreFiscal $cofre,
        private readonly LimiteWebhookFiscal $limite,
        private readonly string $tenantRef
    ) {
    }

    /**
     * @param array<string,string> $cabecalhos nomes já em minúsculas
     * @return array{http:int,duplicado:bool}
     */
    public function receber(string $corpo, array $cabecalhos, string $quando, string $chaveLimite, int $agora): array
    {
        if (!$this->limite->permitir($chaveLimite, $agora)) {
            return ['http' => 429, 'duplicado' => false];
        }
        if (strlen($corpo) > self::LIMITE_BYTES) {
            return ['http' => 413, 'duplicado' => false];
        }
        try {
            $json = json_decode($corpo, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return ['http' => 400, 'duplicado' => false];
        }
        if (!is_array($json) || array_is_list($json)) {
            return ['http' => 400, 'duplicado' => false];
        }
        $cnpj = $this->cnpj($json);
        $candidato = $cnpj === null ? null : $this->autenticar($cnpj, $cabecalhos);
        if ($candidato === null) {
            return ['http' => 401, 'duplicado' => false];
        }
        try {
            $ref = ReferenciaFiscal::validar((string) ($json['ref'] ?? ''));
        } catch (FiscalException) {
            return ['http' => 401, 'duplicado' => false];
        }
        $status = strtolower(trim((string) ($json['status'] ?? '')));
        if (!preg_match('/^[a-z0-9_]{1,40}$/', $status)) {
            return ['http' => 401, 'duplicado' => false];
        }
        $resultado = $this->repositorio->registrar(
            (int) $candidato['integracao_id'],
            $ref . ':' . $status,
            $this->payload($json, $ref, $status),
            $quando
        );
        return ['http' => 200, 'duplicado' => $resultado === 'duplicado'];
    }

    /** @param array<string,mixed> $json */
    private function cnpj(array $json): ?string
    {
        $prestador = isset($json['cnpj_prestador']) ? strtoupper((string) $json['cnpj_prestador']) : '';
        $emitente = isset($json['cnpj_emitente']) ? strtoupper((string) $json['cnpj_emitente']) : '';
        if ($prestador !== '' && $emitente !== '' && $prestador !== $emitente) {
            return null;
        }
        $cnpj = $prestador !== '' ? $prestador : $emitente;
        if (!preg_match('/^[A-Z0-9]{12}[0-9]{2}$/', $cnpj)) {
            return null;
        }
        return $cnpj;
    }

    /**
     * @param array<string,string> $cabecalhos
     * @return array<string,mixed>|null
     */
    private function autenticar(string $cnpj, array $cabecalhos): ?array
    {
        $matches = [];
        foreach ($this->repositorio->candidatos($cnpj) as $candidato) {
            $nome = strtolower((string) $candidato['header']);
            if (!$this->headerPermitido($nome)) {
                continue;
            }
            $recebido = (string) ($cabecalhos[$nome] ?? '');
            $esperado = '';
            try {
                $aad = CofreFiscal::aad(
                    $this->tenantRef,
                    (int) $candidato['integracao_id'],
                    (string) $candidato['ambiente'],
                    'webhook'
                );
                $esperado = $this->cofre->decifrar($candidato['pacote'], $aad);
            } catch (FiscalException) {
                $esperado = '';
            }
            if ($esperado !== '' && hash_equals(hash('sha256', $esperado), hash('sha256', $recebido))) {
                $matches[] = $candidato;
            }
        }
        if ($matches === []) {
            hash_equals(hash('sha256', 'ausente'), hash('sha256', 'recusado'));
            return null;
        }
        return count($matches) === 1 ? $matches[0] : null;
    }

    private function headerPermitido(string $nome): bool
    {
        if (!preg_match('/^[a-z][a-z0-9-]{0,39}$/', $nome)) {
            return false;
        }
        return !in_array($nome, ['host', 'cookie', 'content-type', 'content-length', 'authorization'], true);
    }

    /**
     * @param array<string,mixed> $json
     * @return array<string,mixed>
     */
    private function payload(array $json, string $ref, string $status): array
    {
        $limpo = SanitizadorFiscal::limpar([
            'ref' => $ref,
            'status' => $status,
            'cnpj_prestador' => $json['cnpj_prestador'] ?? null,
            'cnpj_emitente' => $json['cnpj_emitente'] ?? null,
            'numero' => $json['numero'] ?? null,
            'serie' => $json['serie'] ?? null,
            'protocolo' => $json['protocolo'] ?? null,
            'chave_nfe' => $json['chave_nfe'] ?? null,
            'codigo_verificacao' => $json['codigo_verificacao'] ?? null,
            'data_emissao' => $json['data_emissao'] ?? null,
            'erros' => $this->erros($json['erros'] ?? null),
        ]);
        $saida = [];
        foreach ($limpo as $chave => $valor) {
            if ($valor !== null) {
                $saida[$chave] = $valor;
            }
        }
        return $saida;
    }

    /** @return list<array<string,string>>|null */
    private function erros(mixed $erros): ?array
    {
        if (!is_array($erros)) {
            return null;
        }
        $lista = [];
        foreach ($erros as $erro) {
            if (!is_array($erro)) {
                continue;
            }
            $item = [];
            foreach (['codigo', 'mensagem', 'correcao'] as $campo) {
                if (!isset($erro[$campo]) || !is_string($erro[$campo]) || $this->textoProibido($erro[$campo])) {
                    continue;
                }
                $item[$campo] = $erro[$campo];
            }
            if ($item !== []) {
                $lista[] = $item;
            }
        }
        return $lista === [] ? null : $lista;
    }

    private function textoProibido(string $texto): bool
    {
        return preg_match('/https?:\/\//i', $texto) === 1
            || str_contains($texto, '<')
            || preg_match('/\d{11}/', $texto) === 1;
    }
}
