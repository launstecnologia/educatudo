<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * Layout municipal. Fonte: emitir_nfse.md, schema NFSeRequest, atualizado em 22/10/2026.
 * Não envia campo fora do schema e não calcula imposto.
 */
final class CorpoNfseMunicipal
{
    /** Campos da reforma tributária no serviço (schema Servico, marcados RT). */
    private const REFORMA = [
        'ibs_cbs_situacao_tributaria' => '/^\d{3}$/',
        'ibs_cbs_classificacao_tributaria' => '/^\d{6}$/',
        'codigo_indicador_operacao' => '/^\d{6}$/',
        'codigo_nbs' => '/^[0-9.]{9,12}$/',
        'valor_final_cobrado' => '/^\d{1,13}\.\d{2}$/',
        'valor_ipi' => '/^\d{1,13}\.\d{2}$/',
    ];

    /** Indicadores da reforma na raiz do corpo municipal (guia da Focus para São Paulo). */
    private const REFORMA_RAIZ = [
        'finalidade_emissao' => '/^[01]$/',
        'consumidor_final' => '/^[01]$/',
        'indicador_destinatario' => '/^[01]$/',
        'exigibilidade_suspensa' => '/^[01]$/',
    ];

    /** @param array<string,mixed> $entrada @return array<string,mixed> */
    public static function montar(array $entrada): array
    {
        foreach (array_keys($entrada) as $campo) {
            if (!in_array($campo, ['data_emissao', 'natureza_operacao', 'regime_especial_tributacao', 'optante_simples_nacional', 'incentivador_cultural', 'prestador', 'tomador', 'servico', ...array_keys(self::REFORMA_RAIZ)], true)) {
                throw new FiscalException('campo_recusado', 'Campo fora do schema municipal da NFS-e.');
            }
        }
        foreach (['data_emissao', 'natureza_operacao', 'optante_simples_nacional', 'prestador', 'tomador', 'servico'] as $obrigatorio) {
            if (!array_key_exists($obrigatorio, $entrada)) {
                throw new FiscalException('campo_obrigatorio', 'Falta o campo ' . $obrigatorio . ' da NFS-e municipal.');
            }
        }
        if (!is_string($entrada['data_emissao']) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(Z|[+-]\d{2}:\d{2})$/', $entrada['data_emissao'])) {
            throw new FiscalException('campo_invalido', 'data_emissao usa o formato ISO 8601.');
        }
        if (!is_string($entrada['natureza_operacao']) || !in_array($entrada['natureza_operacao'], ['1', '2', '3', '4', '5', '6'], true)) {
            throw new FiscalException('campo_invalido', 'natureza_operacao aceita de 1 a 6.');
        }
        if (!is_bool($entrada['optante_simples_nacional'])) {
            throw new FiscalException('campo_invalido', 'optante_simples_nacional é booleano.');
        }
        $corpo = [
            'data_emissao' => $entrada['data_emissao'],
            'natureza_operacao' => $entrada['natureza_operacao'],
            'optante_simples_nacional' => $entrada['optante_simples_nacional'],
            'prestador' => self::prestador($entrada['prestador'], is_array($entrada['servico']) ? ($entrada['servico']['codigo_municipio'] ?? null) : null),
            'tomador' => self::tomador($entrada['tomador']),
            'servico' => self::servico($entrada['servico']),
        ];
        if (isset($entrada['incentivador_cultural'])) {
            if (!is_bool($entrada['incentivador_cultural'])) {
                throw new FiscalException('campo_invalido', 'incentivador_cultural é booleano.');
            }
            $corpo['incentivador_cultural'] = $entrada['incentivador_cultural'];
        }
        if (isset($entrada['regime_especial_tributacao'])) {
            if (!is_string($entrada['regime_especial_tributacao']) || !in_array($entrada['regime_especial_tributacao'], ['1', '2', '3', '4', '5', '6'], true)) {
                throw new FiscalException('campo_invalido', 'regime_especial_tributacao aceita de 1 a 6.');
            }
            $corpo['regime_especial_tributacao'] = $entrada['regime_especial_tributacao'];
        }
        // Indicadores da reforma na raiz (ex.: Paulistana versão 2: finNFSe, indFinal, indDest, ExigibilidadeSuspensa).
        foreach (self::REFORMA_RAIZ as $campo => $padrao) {
            if (!isset($entrada[$campo]) || $entrada[$campo] === '') {
                continue;
            }
            if (!is_string($entrada[$campo]) || !preg_match($padrao, $entrada[$campo])) {
                throw new FiscalException('campo_invalido', 'O campo ' . $campo . ' da reforma está fora do padrão.');
            }
            $corpo[$campo] = $entrada[$campo];
        }
        return $corpo;
    }

    /**
     * A Focus exige o município do prestador (prestador.codigo_municipio). Sem ele no prestador,
     * vale o município do serviço: a natureza de operação 1 é tributação no município do próprio prestador.
     *
     * @return array<string,string>
     */
    private static function prestador(mixed $prestador, mixed $municipioServico = null): array
    {
        if (!is_array($prestador)) {
            throw new FiscalException('campo_obrigatorio', 'O prestador da NFS-e é obrigatório.');
        }
        $cnpj = strtoupper((string) ($prestador['cnpj'] ?? ''));
        $inscricao = (string) ($prestador['inscricao_municipal'] ?? '');
        if (!preg_match('/^[A-Z0-9]{12}[0-9]{2}$/', $cnpj) || !preg_match('/^\d{1,15}$/', $inscricao)) {
            throw new FiscalException('campo_invalido', 'O prestador precisa de CNPJ e inscrição municipal numérica.');
        }
        $municipio = (string) ($prestador['codigo_municipio'] ?? $municipioServico ?? '');
        if (!preg_match('/^\d{7}$/', $municipio)) {
            throw new FiscalException('campo_invalido', 'O município do prestador (código IBGE) tem 7 dígitos.');
        }
        return ['cnpj' => $cnpj, 'inscricao_municipal' => $inscricao, 'codigo_municipio' => $municipio];
    }

    /** @return array<string,string> */
    private static function tomador(mixed $tomador): array
    {
        if (!is_array($tomador)) {
            throw new FiscalException('campo_obrigatorio', 'O tomador da NFS-e é obrigatório.');
        }
        $saida = [];
        if (isset($tomador['cnpj'])) {
            $cnpj = strtoupper((string) $tomador['cnpj']);
            if (!preg_match('/^[A-Z0-9]{12}[0-9]{2}$/', $cnpj)) {
                throw new FiscalException('campo_invalido', 'O CNPJ do tomador está fora do padrão da Focus.');
            }
            $saida['cnpj'] = $cnpj;
        }
        if (isset($tomador['cpf'])) {
            $cpf = (string) $tomador['cpf'];
            if (!preg_match('/^\d{11}$/', $cpf)) {
                throw new FiscalException('campo_invalido', 'O CPF do tomador tem 11 dígitos.');
            }
            $saida['cpf'] = $cpf;
        }
        if (!isset($saida['cnpj']) && !isset($saida['cpf'])) {
            throw new FiscalException('campo_obrigatorio', 'O tomador precisa de CPF ou CNPJ.');
        }
        if (isset($tomador['razao_social']) && is_string($tomador['razao_social']) && $tomador['razao_social'] !== '') {
            $saida['razao_social'] = $tomador['razao_social'];
        }
        if (isset($tomador['email']) && is_string($tomador['email']) && $tomador['email'] !== '') {
            if (!filter_var($tomador['email'], FILTER_VALIDATE_EMAIL)) {
                throw new FiscalException('campo_invalido', 'O e-mail do tomador está inválido.');
            }
            $saida['email'] = $tomador['email'];
        }
        return $saida;
    }

    /** @return array<string,string|bool> */
    private static function servico(mixed $servico): array
    {
        if (!is_array($servico)) {
            throw new FiscalException('campo_obrigatorio', 'O serviço da NFS-e é obrigatório.');
        }
        foreach (['valor_servicos', 'iss_retido', 'item_lista_servico', 'discriminacao', 'codigo_municipio'] as $campo) {
            if (!array_key_exists($campo, $servico)) {
                throw new FiscalException('campo_obrigatorio', 'Falta ' . $campo . ' no serviço.');
            }
        }
        if (!is_bool($servico['iss_retido']) || !is_string($servico['discriminacao']) || $servico['discriminacao'] === '') {
            throw new FiscalException('campo_invalido', 'O serviço precisa de discriminação e de iss_retido booleano.');
        }
        if (!is_string($servico['item_lista_servico']) || $servico['item_lista_servico'] === '') {
            throw new FiscalException('campo_invalido', 'item_lista_servico é obrigatório.');
        }
        if (!is_string($servico['codigo_municipio']) || !preg_match('/^\d{7}$/', $servico['codigo_municipio'])) {
            throw new FiscalException('campo_invalido', 'O município do serviço tem 7 dígitos.');
        }
        if (!is_string($servico['valor_servicos'])) {
            throw new FiscalException('campo_invalido', 'valor_servicos precisa ser texto com duas casas.');
        }
        $saida = [
            'valor_servicos' => DinheiroFiscal::normalizar($servico['valor_servicos']),
            'iss_retido' => $servico['iss_retido'],
            'item_lista_servico' => $servico['item_lista_servico'],
            'discriminacao' => $servico['discriminacao'],
            'codigo_municipio' => $servico['codigo_municipio'],
        ];
        // Alíquota do ISS em percentual (ex.: "2.00"). Opcional: há prefeituras que calculam pelo código do serviço.
        if (isset($servico['aliquota']) && $servico['aliquota'] !== '') {
            if (!is_string($servico['aliquota']) || !preg_match('/^\d{1,2}\.\d{2}$/', $servico['aliquota'])) {
                throw new FiscalException('campo_invalido', 'A alíquota do ISS usa duas casas, ex.: 2.00.');
            }
            $saida['aliquota'] = $servico['aliquota'];
        }
        // Campos da reforma (RT). Em São Paulo, mandá-los escolhe o layout versão 2 da Paulistana; sem eles, a versão 1.
        foreach (self::REFORMA as $campo => $padrao) {
            if (!isset($servico[$campo]) || $servico[$campo] === '') {
                continue;
            }
            if (!is_string($servico[$campo]) || !preg_match($padrao, $servico[$campo])) {
                throw new FiscalException('campo_invalido', 'O campo ' . $campo . ' da reforma está fora do padrão.');
            }
            $saida[$campo] = $servico[$campo];
        }
        return $saida;
    }
}
