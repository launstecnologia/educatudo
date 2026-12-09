<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * Prévia e confirmação de parcelas do financeiro. Não chama a Focus e não cancela nota no estorno.
 */
final class LoteFinanceiroFiscal
{
    public function __construct(private readonly IntencaoFiscalService $intencoes)
    {
    }

    /**
     * @param array<string,mixed> $regra
     * @param list<array<string,mixed>> $parcelas
     * @return list<array<string,mixed>>
     */
    public function previa(array $regra, array $parcelas, \DateTimeImmutable $agora): array
    {
        $regra = RegraFinanceiroFiscal::conferir($regra);
        $vistas = [];
        $saida = [];
        foreach ($parcelas as $parcela) {
            $id = (int) ($parcela['id'] ?? 0);
            if ($id <= 0) {
                $saida[] = ['parcela_id' => $id, 'situacao' => 'erro', 'codigo' => 'parcela_invalida'];
                continue;
            }
            if (isset($vistas[$id])) {
                $saida[] = ['parcela_id' => $id, 'situacao' => 'erro', 'codigo' => 'duplicata_no_lote'];
                continue;
            }
            $vistas[$id] = true;
            try {
                $valores = ValorFinanceiroFiscal::compor($regra, $parcela, $agora);
                $this->snapshot($regra, $parcela, $valores);
                $saida[] = [
                    'parcela_id' => $id,
                    'situacao' => 'pronta',
                    'chave_negocio' => 'fin:parcela:' . $id,
                    'competencia' => $valores['competencia'],
                    'total' => $valores['total'],
                    'valor_fiscal' => $valores['valor_fiscal'],
                    'base_tributavel' => $valores['base_tributavel'],
                ];
            } catch (FiscalException $e) {
                $saida[] = ['parcela_id' => $id, 'situacao' => 'erro', 'codigo' => $e->codigo];
            }
        }
        return $saida;
    }

    /**
     * @param array<string,mixed> $regra
     * @param list<array<string,mixed>> $parcelas
     * @param array<int,string> $referencias
     * @return array{novos:int,repetidos:int,erros:list<array<string,mixed>>,documentos:list<int>}
     */
    public function confirmar(array $regra, array $parcelas, \DateTimeImmutable $agora, array $referencias, int $empresaId, int $integracaoId, string $ambiente): array
    {
        $previa = $this->previa($regra, $parcelas, $agora);
        $porId = [];
        foreach ($parcelas as $parcela) {
            $porId[(int) ($parcela['id'] ?? 0)] = $parcela;
        }
        $conferida = RegraFinanceiroFiscal::conferir($regra);
        $novos = 0;
        $repetidos = 0;
        $erros = [];
        $documentos = [];
        $gravados = [];
        foreach ($previa as $item) {
            if ($item['situacao'] !== 'pronta') {
                $erros[] = ['parcela_id' => $item['parcela_id'], 'codigo' => $item['codigo']];
                continue;
            }
            $id = (int) $item['parcela_id'];
            if (isset($gravados[$id])) {
                $repetidos++;
                $documentos[] = $gravados[$id];
                continue;
            }
            $referencia = (string) ($referencias[$id] ?? '');
            $chave = 'fin:parcela:' . $id;
            try {
                $jaExistia = $this->intencoes->buscarPorChave($integracaoId, $conferida['tipo'], $chave) !== null;
                $valores = ValorFinanceiroFiscal::compor($conferida, $porId[$id], $agora);
                $documento = $this->intencoes->registrar([
                    'empresa_id' => $empresaId,
                    'integracao_id' => $integracaoId,
                    'ambiente' => $ambiente,
                    'tipo' => $conferida['tipo'],
                    'referencia' => $referencia,
                    'chave_negocio' => $chave,
                    'competencia' => $valores['competencia'],
                    'total' => $valores['total'],
                    'base_tributavel' => $valores['base_tributavel'],
                    'snapshot' => $this->snapshot($conferida, $porId[$id], $valores),
                    'aluno_id' => $porId[$id]['aluno_id'] ?? null,
                    'agora' => $agora->format('Y-m-d H:i:s'),
                ]);
                $gravados[$id] = (int) $documento['id'];
                $documentos[] = (int) $documento['id'];
                if ($jaExistia || (string) $documento['referencia'] !== $referencia) {
                    $repetidos++;
                } else {
                    $novos++;
                }
            } catch (FiscalException $e) {
                $erros[] = ['parcela_id' => $id, 'codigo' => $e->codigo];
            }
        }
        return ['novos' => $novos, 'repetidos' => $repetidos, 'erros' => $erros, 'documentos' => $documentos];
    }

    /** @param array<string,mixed> $documento @return array{acao:string,documento_id:int,situacao:string} */
    public function tratarEstorno(array $regra, array $documento): array
    {
        $conferida = RegraFinanceiroFiscal::conferir($regra);
        if ($conferida['estorno'] !== 'nao_cancela') {
            throw new FiscalException('estorno_bloqueado', 'O estorno não cancela a nota.');
        }
        return [
            'acao' => 'nao_cancela',
            'documento_id' => (int) ($documento['id'] ?? 0),
            'situacao' => (string) ($documento['situacao'] ?? ''),
        ];
    }

    /**
     * @param array<string,mixed> $regra
     * @param array<string,mixed> $parcela
     * @param array{competencia:string,total:string,valor_fiscal:string,base_tributavel:string,data_emissao:string} $valores
     * @return array<string,mixed>
     */
    private function snapshot(array $regra, array $parcela, array $valores): array
    {
        $tomador = $this->tomador($regra, $parcela);
        $descricao = trim((string) ($parcela['descricao'] ?? ''));
        if ($descricao === '') {
            throw new FiscalException('campo_obrigatorio', 'A parcela precisa da descrição do serviço.');
        }
        if ($regra['tipo'] === 'nfse') {
            return CorpoNfseMunicipal::montar([
                'data_emissao' => $valores['data_emissao'],
                'natureza_operacao' => $regra['servico']['natureza_operacao'],
                'optante_simples_nacional' => $regra['servico']['optante_simples_nacional'],
                'prestador' => $regra['servico']['prestador'],
                'tomador' => $tomador,
                'servico' => [
                    'valor_servicos' => $valores['valor_fiscal'],
                    'iss_retido' => $regra['iss_retido'],
                    'item_lista_servico' => $regra['servico']['item_lista_servico'],
                    'discriminacao' => $descricao,
                    'codigo_municipio' => $regra['servico']['codigo_municipio'],
                ],
            ]);
        }
        $corpo = [
            'data_competencia' => $valores['competencia'] . '-01',
            'cnpj_prestador' => $regra['servico']['prestador']['cnpj'],
            'descricao_servico' => $descricao,
            'valor_servico' => $valores['valor_fiscal'],
        ];
        if (isset($tomador['cnpj'])) {
            $corpo['cnpj_tomador'] = $tomador['cnpj'];
        }
        if (isset($tomador['cpf'])) {
            $corpo['cpf_tomador'] = $tomador['cpf'];
        }
        return CorpoNfseNacional::montar($corpo);
    }

    /** @param array<string,mixed> $regra @param array<string,mixed> $parcela @return array<string,string> */
    private function tomador(array $regra, array $parcela): array
    {
        $bloco = $parcela[$regra['tomador']] ?? null;
        if (!is_array($bloco)) {
            throw new FiscalException('tomador_incompleto', 'A parcela não traz a pessoa definida como tomador.');
        }
        $saida = [];
        if (isset($bloco['cnpj']) && $bloco['cnpj'] !== '') {
            $saida['cnpj'] = strtoupper((string) $bloco['cnpj']);
        }
        if (isset($bloco['cpf']) && $bloco['cpf'] !== '') {
            $saida['cpf'] = preg_replace('/\D+/', '', (string) $bloco['cpf']) ?? '';
        }
        if (isset($bloco['razao_social']) && is_string($bloco['razao_social']) && trim($bloco['razao_social']) !== '') {
            $saida['razao_social'] = trim($bloco['razao_social']);
        }
        if (!isset($saida['cpf']) && !isset($saida['cnpj'])) {
            throw new FiscalException('tomador_incompleto', 'O tomador precisa de CPF ou CNPJ.');
        }
        return $saida;
    }
}
