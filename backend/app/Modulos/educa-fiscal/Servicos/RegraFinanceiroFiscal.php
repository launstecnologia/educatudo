<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * A escola grava a regra. Esta classe só confere se ela está completa.
 * Não escolhe alíquota, código de serviço nem tratamento de desconto.
 */
final class RegraFinanceiroFiscal
{
    /** @param array<string,mixed> $regra @return array<string,mixed> */
    public static function conferir(array $regra): array
    {
        $gatilho = self::um($regra['gatilho'] ?? null, ['competencia', 'pagamento', 'data_programada', 'manual'], 'gatilho');
        $competencia = self::um($regra['competencia'] ?? null, ['vencimento', 'pagamento'], 'competencia');
        $tomador = self::um($regra['tomador'] ?? null, ['responsavel', 'aluno'], 'tomador');
        $inadimplencia = self::um($regra['inadimplencia'] ?? null, ['emite', 'nao_emite'], 'inadimplencia');
        $parcial = self::um($regra['parcial'] ?? null, ['nao_emite', 'emite_pago'], 'parcial');
        $estorno = self::um($regra['estorno'] ?? null, ['nao_cancela'], 'estorno');
        $base = self::um($regra['base'] ?? null, ['igual_valor_fiscal'], 'base');
        $bolsa = self::um($regra['bolsa_integral'] ?? null, ['nao_emite', 'emite_zero'], 'bolsa_integral');
        $tipo = self::um($regra['tipo'] ?? null, ['nfse', 'nfsen'], 'tipo');
        $dataEmissao = self::um($regra['data_emissao'] ?? null, ['vencimento', 'pagamento', 'agora'], 'data_emissao');
        $fuso = (string) ($regra['fuso'] ?? '');
        if (!preg_match('/^[+-]\d{2}:\d{2}$/', $fuso)) {
            throw new FiscalException('regra_invalida', 'A regra precisa do fuso do estabelecimento, como -03:00.');
        }
        if (!is_bool($regra['iss_retido'] ?? null)) {
            throw new FiscalException('regra_invalida', 'A regra precisa dizer se o ISS é retido.');
        }
        $descontos = is_array($regra['descontos'] ?? null) ? $regra['descontos'] : [];
        return [
            'gatilho' => $gatilho,
            'competencia' => $competencia,
            'tomador' => $tomador,
            'inadimplencia' => $inadimplencia,
            'parcial' => $parcial,
            'estorno' => $estorno,
            'base' => $base,
            'bolsa_integral' => $bolsa,
            'tipo' => $tipo,
            'data_emissao' => $dataEmissao,
            'fuso' => $fuso,
            'iss_retido' => $regra['iss_retido'],
            'categorias' => self::categorias($regra['categorias'] ?? null),
            'descontos' => [
                'incondicional' => self::um($descontos['incondicional'] ?? null, ['abate_servico', 'nao_abate'], 'desconto incondicional'),
                'condicional' => self::um($descontos['condicional'] ?? null, ['so_se_cumprido', 'nunca', 'sempre'], 'desconto condicional'),
                'juros' => self::um($descontos['juros'] ?? null, ['fora', 'soma_servico'], 'juros'),
                'multa' => self::um($descontos['multa'] ?? null, ['fora', 'soma_servico'], 'multa'),
            ],
            'servico' => self::servico($regra['servico'] ?? null, $tipo),
        ];
    }

    /** @param list<string> $opcoes */
    private static function um(mixed $valor, array $opcoes, string $nome): string
    {
        if (!is_string($valor) || !in_array($valor, $opcoes, true)) {
            throw new FiscalException('regra_invalida', 'A regra financeira não define ' . $nome . '.');
        }
        return $valor;
    }

    /** @return list<string> */
    private static function categorias(mixed $categorias): array
    {
        $permitidas = ['mensalidade', 'matricula', 'material_didatico', 'uniforme', 'taxa', 'outros'];
        if (!is_array($categorias) || $categorias === []) {
            throw new FiscalException('regra_invalida', 'A regra precisa listar as categorias que podem virar nota.');
        }
        $saida = [];
        foreach ($categorias as $categoria) {
            if (!is_string($categoria) || !in_array($categoria, $permitidas, true) || in_array($categoria, $saida, true)) {
                throw new FiscalException('regra_invalida', 'Há categoria financeira fora da lista da escola.');
            }
            $saida[] = $categoria;
        }
        return $saida;
    }

    /** @return array<string,mixed> */
    private static function servico(mixed $servico, string $tipo): array
    {
        if (!is_array($servico)) {
            throw new FiscalException('regra_invalida', 'A regra precisa dos dados do serviço já aprovados.');
        }
        $prestador = is_array($servico['prestador'] ?? null) ? $servico['prestador'] : [];
        $cnpj = strtoupper((string) ($prestador['cnpj'] ?? ''));
        $inscricao = (string) ($prestador['inscricao_municipal'] ?? '');
        if (!preg_match('/^[A-Z0-9]{12}[0-9]{2}$/', $cnpj) || !preg_match('/^\d{1,15}$/', $inscricao)) {
            throw new FiscalException('regra_invalida', 'O prestador da regra precisa de CNPJ e inscrição municipal.');
        }
        $comum = [
            'prestador' => ['cnpj' => $cnpj, 'inscricao_municipal' => $inscricao],
            'natureza_operacao' => self::um($servico['natureza_operacao'] ?? null, ['1', '2', '3', '4', '5', '6'], 'natureza_operacao'),
            'optante_simples_nacional' => $servico['optante_simples_nacional'] ?? null,
        ];
        if (!is_bool($comum['optante_simples_nacional'])) {
            throw new FiscalException('regra_invalida', 'A regra precisa dizer se o prestador é optante do Simples.');
        }
        if ($tipo === 'nfse') {
            $item = (string) ($servico['item_lista_servico'] ?? '');
            $municipio = (string) ($servico['codigo_municipio'] ?? '');
            if ($item === '' || !preg_match('/^\d{7}$/', $municipio)) {
                throw new FiscalException('regra_invalida', 'A NFS-e municipal precisa do item e do município já informados pela escola.');
            }
            $comum['item_lista_servico'] = $item;
            $comum['codigo_municipio'] = $municipio;
        }
        return $comum;
    }
}
