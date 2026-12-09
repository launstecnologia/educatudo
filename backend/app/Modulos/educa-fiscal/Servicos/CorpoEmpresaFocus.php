<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * Monta só campos do schema EmpresaCreate.
 * Fonte: https://doc.focusnfe.com.br/reference/criar_empresa.md (OpenAPI 2.0.0, atualizado em 06/07/2026).
 */
final class CorpoEmpresaFocus
{
    /** @var array<string,string> */
    private const TIPOS = [
        'nome' => 'string',
        'nome_fantasia' => 'string',
        'cnpj' => 'string',
        'cpf' => 'string',
        'inscricao_estadual' => 'integer',
        'inscricao_municipal' => 'integer',
        'regime_tributario' => 'integer',
        'logradouro' => 'string',
        'numero' => 'string',
        'complemento' => 'string',
        'municipio' => 'string',
        'bairro' => 'string',
        'cep' => 'integer',
        'uf' => 'string',
        'telefone' => 'string',
        'email' => 'string',
        'enviar_email_destinatario' => 'boolean',
        'discrimina_impostos' => 'boolean',
        'habilita_nfe' => 'boolean',
        'habilita_nfce' => 'boolean',
        'habilita_nfse' => 'boolean',
        'habilita_nfsen_producao' => 'boolean',
        'habilita_nfsen_homologacao' => 'boolean',
        'habilita_cte' => 'boolean',
        'habilita_mdfe' => 'boolean',
        'habilita_nfcom' => 'boolean',
        'habilita_dce' => 'boolean',
        'arquivo_certificado_base64' => 'string',
        'senha_certificado' => 'string',
        'certificado_especifico' => 'boolean',
        'csc_nfce_producao' => 'string',
        'id_token_nfce_producao' => 'integer',
        'csc_nfce_homologacao' => 'string',
        'id_token_nfce_homologacao' => 'integer',
        'nome_responsavel' => 'string',
        'cpf_responsavel' => 'string',
        'login_responsavel' => 'string',
        'senha_responsavel' => 'string',
    ];

    /**
     * @param array<string,mixed> $entrada
     * @return array<string,mixed>
     */
    public static function montar(array $entrada): array
    {
        $corpo = [];
        foreach ($entrada as $campo => $valor) {
            if (!isset(self::TIPOS[$campo])) {
                throw new FiscalException('campo_recusado', 'Campo fora do schema de empresa da Focus.');
            }
            if ($valor === null || $valor === '') {
                continue;
            }
            $corpo[$campo] = self::converter($campo, $valor);
        }
        if (!isset($corpo['nome'], $corpo['cnpj'])) {
            throw new FiscalException('empresa_incompleta', 'O cadastro local exige nome e CNPJ.');
        }
        if (!preg_match('/^[A-Z0-9]{12}[0-9]{2}$/', (string) $corpo['cnpj'])) {
            throw new FiscalException('cnpj_invalido', 'O CNPJ da Focus tem 14 posições, sem pontuação.');
        }
        $nfse = (bool) ($corpo['habilita_nfse'] ?? false);
        $nacional = (bool) ($corpo['habilita_nfsen_producao'] ?? false);
        if ($nfse && $nacional) {
            throw new FiscalException('flags_nfse', 'NFSe municipal e NFSe Nacional de produção não podem ficar ligadas juntas.');
        }
        if (isset($corpo['arquivo_certificado_base64']) && !isset($corpo['senha_certificado'])) {
            throw new FiscalException('senha_certificado', 'A senha do certificado é obrigatória quando o arquivo é enviado.');
        }
        if (isset($corpo['regime_tributario']) && !in_array((int) $corpo['regime_tributario'], [1, 2, 3, 4], true)) {
            throw new FiscalException('regime_invalido', 'regime_tributario aceita 1, 2, 3 ou 4.');
        }
        return $corpo;
    }

    private static function converter(string $campo, mixed $valor): string|int|bool
    {
        $tipo = self::TIPOS[$campo];
        if ($tipo === 'boolean') {
            if (!is_bool($valor)) {
                throw new FiscalException('campo_invalido', 'O campo ' . $campo . ' é booleano.');
            }
            return $valor;
        }
        if ($tipo === 'integer') {
            if (is_int($valor)) {
                return $valor;
            }
            if (is_string($valor) && preg_match('/^\d+$/', $valor)) {
                return (int) $valor;
            }
            throw new FiscalException('campo_invalido', 'O campo ' . $campo . ' precisa ser inteiro, sem pontuação.');
        }
        if (!is_string($valor)) {
            throw new FiscalException('campo_invalido', 'O campo ' . $campo . ' precisa ser texto.');
        }
        return $campo === 'cnpj' || $campo === 'uf' ? strtoupper($valor) : $valor;
    }
}
