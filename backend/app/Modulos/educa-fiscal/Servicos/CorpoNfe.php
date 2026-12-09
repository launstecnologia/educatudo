<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * NF-e modelo 55. Fonte: emitir_nfe.md, schema NFeRequest, consulta em 04/12/2026.
 * Não calcula imposto e não emite NFC-e.
 */
final class CorpoNfe
{
    public const NOME_HOMOLOGACAO = 'NF-E EMITIDA EM AMBIENTE DE HOMOLOGACAO - SEM VALOR FISCAL';

    /**
     * @param array<string,mixed> $pedido
     * @return array<string,mixed>
     */
    public static function montar(array $pedido, string $ambiente): array
    {
        $finalidade = $pedido['finalidade_emissao'] ?? null;
        $tipo = $pedido['tipo_documento'] ?? null;
        if (!is_int($finalidade) || !in_array($finalidade, [1, 2, 3, 4], true)) {
            throw new FiscalException('campo_invalido', 'A finalidade da NF-e aceita 1, 2, 3 ou 4.');
        }
        if (!is_int($tipo) || !in_array($tipo, [0, 1], true)) {
            throw new FiscalException('campo_invalido', 'O tipo da NF-e aceita 0 ou 1.');
        }
        $natureza = trim((string) ($pedido['natureza_operacao'] ?? ''));
        $emissao = (string) ($pedido['data_emissao'] ?? '');
        if ($natureza === '' || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(Z|[+-]\d{2}:\d{2})$/', $emissao)) {
            throw new FiscalException('campo_obrigatorio', 'A NF-e precisa de natureza e data de emissão.');
        }
        $cnpj = strtoupper((string) ($pedido['cnpj_emitente'] ?? ''));
        if (!preg_match('/^[A-Z0-9]{12}[0-9]{2}$/', $cnpj)) {
            throw new FiscalException('campo_invalido', 'O emitente precisa de CNPJ.');
        }
        $nome = (string) ($pedido['nome_destinatario'] ?? '');
        if ($ambiente === 'homologacao' && $nome !== self::NOME_HOMOLOGACAO) {
            throw new FiscalException('nome_homologacao', 'Em homologação o destinatário usa o nome oficial sem valor fiscal.');
        }
        $destinatario = self::documentoDestinatario($pedido);
        $itens = self::itens(is_array($pedido['itens'] ?? null) ? $pedido['itens'] : []);
        $produtos = '0.00';
        foreach ($itens as $item) {
            $produtos = DinheiroFiscal::somar($produtos, (string) $item['valor_bruto']);
        }
        $corpo = [
            'natureza_operacao' => $natureza,
            'data_emissao' => $emissao,
            'tipo_documento' => $tipo,
            'finalidade_emissao' => $finalidade,
            'cnpj_emitente' => $cnpj,
            'nome_destinatario' => $nome,
            'valor_produtos' => $produtos,
            'valor_total' => $produtos,
            'items' => $itens,
        ];
        $corpo = array_merge($corpo, $destinatario);
        if ($finalidade === 4) {
            $corpo['notas_referenciadas'] = [['chave_nfe' => self::chave((string) ($pedido['chave_nfe_original'] ?? ''))]];
        } elseif (isset($pedido['chave_nfe_original'])) {
            throw new FiscalException('devolucao_indevida', 'Nota referenciada só entra em finalidade de devolução.');
        }
        $origem = strtoupper((string) ($pedido['uf_emitente'] ?? ''));
        $destino = strtoupper((string) ($pedido['uf_destinatario'] ?? ''));
        if (preg_match('/^[A-Z]{2}$/', $origem) && preg_match('/^[A-Z]{2}$/', $destino)) {
            $corpo['uf_emitente'] = $origem;
            $corpo['uf_destinatario'] = $destino;
            $corpo['local_destino'] = $origem === $destino ? 1 : 2;
        }
        return $corpo;
    }

    /** @param array<string,mixed> $corpo */
    public static function conferir(array $corpo): void
    {
        if (!isset($corpo['cnpj_emitente'], $corpo['finalidade_emissao'], $corpo['items']) || !is_array($corpo['items']) || $corpo['items'] === []) {
            throw new FiscalException('corpo_invalido', 'O snapshot da NF-e não pode ser transmitido.');
        }
        if ((int) $corpo['finalidade_emissao'] === 4 && !isset($corpo['notas_referenciadas'][0]['chave_nfe'])) {
            throw new FiscalException('corpo_invalido', 'A devolução gravada perdeu a chave da nota original.');
        }
    }

    /** @param list<mixed> $itens @return list<array<string,mixed>> */
    private static function itens(array $itens): array
    {
        if ($itens === []) {
            throw new FiscalException('campo_obrigatorio', 'A NF-e precisa de ao menos um item.');
        }
        $saida = [];
        $numero = 1;
        foreach ($itens as $item) {
            if (!is_array($item)) {
                throw new FiscalException('campo_invalido', 'Item da NF-e inválido.');
            }
            $perfil = PerfilTributarioFiscal::conferir(is_array($item['perfil'] ?? null) ? $item['perfil'] : []);
            if ($perfil['aprovado_por'] === null) {
                throw new FiscalException('perfil_nao_aprovado', 'Item de produto sem aprovação contábil.');
            }
            if ((int) ($item['produto_id'] ?? 0) !== $perfil['produto_id']) {
                throw new FiscalException('perfil_divergente', 'O perfil não é deste produto.');
            }
            $quantidade = $item['quantidade_comercial'] ?? null;
            if (!is_int($quantidade) || $quantidade < 1) {
                throw new FiscalException('campo_invalido', 'A quantidade comercial precisa ser inteira e positiva.');
            }
            $bruto = DinheiroFiscal::normalizar((string) ($item['valor_bruto'] ?? ''));
            $unitario = (string) ($item['valor_unitario_comercial'] ?? '');
            if (!preg_match('/^\d+\.\d{2,4}$/', $unitario)) {
                throw new FiscalException('campo_invalido', 'O valor unitário fica em texto, com 2 a 4 casas.');
            }
            $descricao = trim((string) ($item['descricao'] ?? ''));
            if ($descricao === '') {
                throw new FiscalException('campo_obrigatorio', 'O item precisa de descrição.');
            }
            $linha = [
                'numero_item' => $numero,
                'codigo_produto' => (string) $perfil['produto_id'],
                'descricao' => $descricao,
                'cfop' => $perfil['item']['cfop'],
                'quantidade_comercial' => $quantidade,
                'valor_unitario_comercial' => $unitario,
                'valor_bruto' => $bruto,
                'codigo_ncm' => $perfil['item']['codigo_ncm'],
            ];
            foreach (['icms_origem', 'icms_situacao_tributaria', 'pis_situacao_tributaria', 'cofins_situacao_tributaria'] as $campo) {
                if (array_key_exists($campo, $perfil['item'])) {
                    $linha[$campo] = $perfil['item'][$campo];
                }
            }
            $saida[] = $linha;
            $numero++;
        }
        return $saida;
    }

    /** @param array<string,mixed> $pedido @return array<string,string> */
    private static function documentoDestinatario(array $pedido): array
    {
        $saida = [];
        if (isset($pedido['cnpj_destinatario']) && $pedido['cnpj_destinatario'] !== '') {
            $cnpj = strtoupper((string) $pedido['cnpj_destinatario']);
            if (!preg_match('/^[A-Z0-9]{12}[0-9]{2}$/', $cnpj)) {
                throw new FiscalException('campo_invalido', 'O CNPJ do destinatário está fora do padrão.');
            }
            $saida['cnpj_destinatario'] = $cnpj;
        }
        if (isset($pedido['cpf_destinatario']) && $pedido['cpf_destinatario'] !== '') {
            $cpf = preg_replace('/\D+/', '', (string) $pedido['cpf_destinatario']) ?? '';
            if (!preg_match('/^\d{11}$/', $cpf)) {
                throw new FiscalException('campo_invalido', 'O CPF do destinatário tem 11 dígitos.');
            }
            $saida['cpf_destinatario'] = $cpf;
        }
        if ($saida === []) {
            throw new FiscalException('campo_obrigatorio', 'O destinatário precisa de CPF ou CNPJ.');
        }
        return $saida;
    }

    private static function chave(string $chave): string
    {
        if (!preg_match('/^(?:NFe)?(\d{44})$/', $chave, $achado)) {
            throw new FiscalException('chave_invalida', 'A devolução referencia a chave da NF-e original.');
        }
        return $achado[1];
    }
}
