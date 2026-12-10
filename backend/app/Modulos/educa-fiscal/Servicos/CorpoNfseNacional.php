<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * Layout nacional (DPS). Não reutiliza o mapper municipal.
 * Fonte: emitir_dps_nacional.md, schema NFSeNacionalRequest sem lista required, atualizado em 30/07/2026.
 */
final class CorpoNfseNacional
{
    /** @var array<string,string> */
    private const TIPOS = [
        'data_emissao' => 'string',
        'serie_dps' => 'integer',
        'numero_dps' => 'integer',
        'data_competencia' => 'string',
        'emitente_dps' => 'string',
        'codigo_municipio_emissora' => 'integer',
        'cnpj_prestador' => 'string',
        'codigo_opcao_simples_nacional' => 'string',
        'regime_especial_tributacao' => 'string',
        'cnpj_tomador' => 'string',
        'cpf_tomador' => 'string',
        'codigo_municipio_prestacao' => 'string',
        'codigo_tributacao_nacional_iss' => 'string',
        'descricao_servico' => 'string',
        'valor_servico' => 'dinheiro',
        'tributacao_iss' => 'string',
        'tipo_retencao_iss' => 'string',
        'inscricao_municipal_prestador' => 'string',
        'regime_tributario_simples_nacional' => 'string',
        'razao_social_tomador' => 'string',
        'email_tomador' => 'string',
        'codigo_tributacao_municipal_iss' => 'string',
        'codigo_nbs' => 'string',
        'percentual_total_tributos_simples_nacional' => 'string',
        'informacoes_complementares' => 'string',
        // Reforma tributária (layout 2026).
        'finalidade_emissao' => 'string',
        'codigo_indicador_operacao' => 'string',
        'consumidor_final' => 'string',
        'indicador_destinatario' => 'string',
        'ibs_cbs_situacao_tributaria' => 'string',
        'ibs_cbs_classificacao_tributaria' => 'string',
    ];

    /** @param array<string,mixed> $entrada @return array<string,mixed> */
    public static function montar(array $entrada): array
    {
        $corpo = [];
        foreach ($entrada as $campo => $valor) {
            if (!isset(self::TIPOS[$campo])) {
                throw new FiscalException('campo_recusado', 'Campo fora do schema nacional da NFS-e.');
            }
            if ($valor === null || $valor === '') {
                continue;
            }
            $corpo[$campo] = self::converter($campo, $valor);
        }
        if ($corpo === []) {
            throw new FiscalException('corpo_vazio', 'A NFS-e nacional precisa de ao menos um campo oficial.');
        }
        return $corpo;
    }

    private static function converter(string $campo, mixed $valor): string|int
    {
        $tipo = self::TIPOS[$campo];
        if ($tipo === 'dinheiro') {
            if (!is_string($valor)) {
                throw new FiscalException('campo_invalido', 'O campo ' . $campo . ' precisa ser texto com duas casas.');
            }
            return DinheiroFiscal::normalizar($valor);
        }
        if ($tipo === 'integer') {
            if (is_int($valor)) {
                return $valor;
            }
            if (is_string($valor) && preg_match('/^\d+$/', $valor)) {
                return (int) $valor;
            }
            throw new FiscalException('campo_invalido', 'O campo ' . $campo . ' precisa ser inteiro.');
        }
        if (!is_string($valor)) {
            throw new FiscalException('campo_invalido', 'O campo ' . $campo . ' precisa ser texto.');
        }
        if ($campo === 'cnpj_prestador' || $campo === 'cnpj_tomador') {
            $valor = strtoupper($valor);
            if (!preg_match('/^[A-Z0-9]{12}[0-9]{2}$/', $valor)) {
                throw new FiscalException('campo_invalido', 'O CNPJ da NFS-e nacional está fora do padrão.');
            }
        }
        if ($campo === 'cpf_tomador' && !preg_match('/^\d{11}$/', $valor)) {
            throw new FiscalException('campo_invalido', 'O CPF do tomador tem 11 dígitos.');
        }
        return $valor;
    }
}
