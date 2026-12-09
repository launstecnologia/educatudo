<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * NFC-e modelo 65. Fonte: emitir_nfce.md, schema NFCeRequest, consulta em 04/12/2026.
 * Não envia CSC e não escolhe número nem série.
 */
final class CorpoNfce
{
    /** @var list<string> */
    private const PRESENCA = ['1', '4'];

    /** @var list<string> */
    private const FRETE = ['0', '1', '2', '9'];

    /** @var list<string> */
    private const DESTINO = ['1', '2', '3'];

    /** @var list<string> */
    private const PAGAMENTO = ['01', '02', '03', '04', '05', '10', '11', '12', '13', '99'];

    /**
     * @param array<string,mixed> $venda
     * @param array{ufs:list<string>,vinculo_software_house:bool} $homologacao
     * @return array<string,mixed>
     */
    public static function montar(array $venda, array $homologacao): array
    {
        self::uf($venda, $homologacao);
        $manual = ($venda['contingencia_manual'] ?? false) === true;
        if (!$manual && (isset($venda['numero']) || isset($venda['serie']))) {
            throw new FiscalException('numeracao_manual', 'A NFC-e deixa número e série com a Focus.');
        }
        $cnpj = strtoupper((string) ($venda['cnpj_emitente'] ?? ''));
        $emissao = (string) ($venda['data_emissao'] ?? '');
        $presenca = (string) ($venda['presenca_comprador'] ?? '');
        $frete = (string) ($venda['modalidade_frete'] ?? '');
        $destino = (string) ($venda['local_destino'] ?? '');
        $natureza = trim((string) ($venda['natureza_operacao'] ?? ''));
        if (!preg_match('/^[A-Z0-9]{12}[0-9]{2}$/', $cnpj) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(Z|[+-]\d{2}:\d{2})$/', $emissao) || $natureza === '') {
            throw new FiscalException('campo_obrigatorio', 'A NFC-e precisa de emitente, data e natureza.');
        }
        if (!in_array($presenca, self::PRESENCA, true) || !in_array($frete, self::FRETE, true) || !in_array($destino, self::DESTINO, true)) {
            throw new FiscalException('campo_invalido', 'Presença, frete ou destino da NFC-e está fora do schema.');
        }
        $itens = self::itens(is_array($venda['itens'] ?? null) ? $venda['itens'] : []);
        $total = '0.00';
        foreach ($itens as $item) {
            $total = DinheiroFiscal::somar($total, (string) $item['valor_bruto']);
        }
        $pagamentos = self::pagamentos(is_array($venda['formas_pagamento'] ?? null) ? $venda['formas_pagamento'] : [], $total);
        $corpo = [
            'cnpj_emitente' => $cnpj,
            'data_emissao' => $emissao,
            'presenca_comprador' => $presenca,
            'modalidade_frete' => $frete,
            'local_destino' => $destino,
            'natureza_operacao' => $natureza,
            'items' => $itens,
            'formas_pagamento' => $pagamentos,
        ];
        if (isset($venda['cpf_destinatario']) && $venda['cpf_destinatario'] !== '') {
            $cpf = preg_replace('/\D+/', '', (string) $venda['cpf_destinatario']) ?? '';
            if (!preg_match('/^\d{11}$/', $cpf)) {
                throw new FiscalException('campo_invalido', 'O CPF do consumidor tem 11 dígitos.');
            }
            $corpo['cpf_destinatario'] = $cpf;
        }
        if (($venda['contingencia_manual'] ?? false) === true) {
            foreach (['numero', 'serie', 'codigo_unico'] as $campo) {
                if (!isset($venda[$campo]) || !is_string($venda[$campo]) || $venda[$campo] === '') {
                    throw new FiscalException('contingencia_incompleta', 'A contingência manual precisa de número, série e código único.');
                }
            }
            $corpo['numero'] = $venda['numero'];
            $corpo['serie'] = $venda['serie'];
            $corpo['codigo_unico'] = $venda['codigo_unico'];
        }
        return $corpo;
    }

    /** @param array<string,mixed> $corpo */
    public static function conferir(array $corpo): void
    {
        if (!isset($corpo['cnpj_emitente'], $corpo['items'], $corpo['formas_pagamento']) || !is_array($corpo['items']) || $corpo['items'] === []) {
            throw new FiscalException('corpo_invalido', 'O snapshot da NFC-e não pode ser transmitido.');
        }
        if (self::temSegredo($corpo)) {
            throw new FiscalException('snapshot_com_segredo', 'O CSC não entra no corpo da NFC-e.');
        }
    }

    /** @param array<string,mixed> $corpo */
    private static function temSegredo(array $corpo): bool
    {
        foreach ($corpo as $chave => $valor) {
            if (in_array($chave, ['csc', 'csc_id', 'id_token'], true)) {
                return true;
            }
            if (is_array($valor) && self::temSegredo($valor)) {
                return true;
            }
        }
        return false;
    }

    /** @param array<string,mixed> $venda @param array{ufs:list<string>,vinculo_software_house:bool} $homologacao */
    private static function uf(array $venda, array $homologacao): void
    {
        $uf = strtoupper((string) ($venda['uf_emitente'] ?? ''));
        if (!preg_match('/^[A-Z]{2}$/', $uf) || !in_array($uf, $homologacao['ufs'], true)) {
            throw new FiscalException('uf_nao_homologada', 'A NFC-e só sai em UF já homologada.');
        }
        if (in_array($uf, ['PR', 'SC'], true) && $homologacao['vinculo_software_house'] !== true) {
            throw new FiscalException('vinculo_ausente', 'PR e SC exigem o vínculo da software house na SEFAZ.');
        }
    }

    /** @param list<mixed> $itens @return list<array<string,mixed>> */
    private static function itens(array $itens): array
    {
        if ($itens === []) {
            throw new FiscalException('campo_obrigatorio', 'A NFC-e precisa de ao menos um item.');
        }
        $saida = [];
        $numero = 1;
        foreach ($itens as $item) {
            if (!is_array($item)) {
                throw new FiscalException('campo_invalido', 'Item da NFC-e inválido.');
            }
            $perfil = PerfilTributarioFiscal::conferir(is_array($item['perfil'] ?? null) ? $item['perfil'] : []);
            if ($perfil['aprovado_por'] === null || (int) ($item['produto_id'] ?? 0) !== $perfil['produto_id']) {
                throw new FiscalException('perfil_nao_aprovado', 'Item do PDV sem perfil aprovado.');
            }
            if (!isset($perfil['item']['icms_situacao_tributaria'], $perfil['item']['icms_origem'])) {
                throw new FiscalException('campo_obrigatorio', 'A NFC-e precisa da origem e da situação tributária do ICMS no perfil.');
            }
            $quantidade = $item['quantidade_comercial'] ?? null;
            $unidade = trim((string) ($item['unidade_comercial'] ?? ''));
            $bruto = DinheiroFiscal::normalizar((string) ($item['valor_bruto'] ?? ''));
            $unitario = (string) ($item['valor_unitario_comercial'] ?? '');
            $descricao = trim((string) ($item['descricao'] ?? ''));
            if (!is_int($quantidade) || $quantidade < 1 || $unidade === '' || $descricao === '' || !preg_match('/^\d+\.\d{2,4}$/', $unitario)) {
                throw new FiscalException('campo_invalido', 'Quantidade, unidade ou valor do item da NFC-e é inválido.');
            }
            $saida[] = [
                'numero_item' => (string) $numero,
                'codigo_ncm' => $perfil['item']['codigo_ncm'],
                'codigo_produto' => (string) $perfil['produto_id'],
                'descricao' => $descricao,
                'quantidade_comercial' => $quantidade,
                'quantidade_tributavel' => $quantidade,
                'cfop' => $perfil['item']['cfop'],
                'valor_unitario_comercial' => $unitario,
                'valor_unitario_tributavel' => $unitario,
                'valor_bruto' => $bruto,
                'unidade_comercial' => $unidade,
                'unidade_tributavel' => $unidade,
                'icms_origem' => (string) $perfil['item']['icms_origem'],
                'icms_situacao_tributaria' => (string) $perfil['item']['icms_situacao_tributaria'],
            ];
            $numero++;
        }
        return $saida;
    }

    /**
     * @param list<mixed> $formas
     * @return list<array{forma_pagamento:string,valor_pagamento:string}>
     */
    private static function pagamentos(array $formas, string $total): array
    {
        if ($formas === []) {
            throw new FiscalException('campo_obrigatorio', 'A NFC-e precisa da forma de pagamento.');
        }
        $soma = '0.00';
        $saida = [];
        foreach ($formas as $forma) {
            if (!is_array($forma) || !in_array((string) ($forma['forma_pagamento'] ?? ''), self::PAGAMENTO, true)) {
                throw new FiscalException('campo_invalido', 'A forma de pagamento da NFC-e está fora do schema.');
            }
            $valor = DinheiroFiscal::normalizar((string) ($forma['valor_pagamento'] ?? ''));
            $soma = DinheiroFiscal::somar($soma, $valor);
            $saida[] = ['forma_pagamento' => (string) $forma['forma_pagamento'], 'valor_pagamento' => $valor];
        }
        if ($soma !== $total) {
            throw new FiscalException('pagamento_divergente', 'A soma do pagamento não fecha o total da NFC-e.');
        }
        return $saida;
    }
}
