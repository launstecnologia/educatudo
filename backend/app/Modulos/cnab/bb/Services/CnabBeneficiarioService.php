<?php

namespace App\Modulos\Cnab\Bb\Services;

use App\Core\Database;
use App\Dominio\Escola\Services\BeneficiarioUnidadeService;

/**
 * Beneficiário da carteira CNAB lido da unidade vinculada.
 * Carteira antiga sem unidade continua usando o nome e o documento gravados nela.
 */
class CnabBeneficiarioService
{
    /** @var Database */
    private $db;
    private BeneficiarioUnidadeService $unidades;
    private ?bool $financeiroTemUnidade = null;

    public function __construct(?BeneficiarioUnidadeService $unidades = null)
    {
        $this->db = Database::getInstance();
        $this->unidades = $unidades ?? new BeneficiarioUnidadeService($this->db->getPdo());
    }

    /** @return list<array<string,mixed>> */
    public function unidades(): array
    {
        return $this->unidades->listarAtivas();
    }

    public function resolverUnidade(int $unidadeId): ?array
    {
        return $this->unidades->resolver($unidadeId);
    }

    /**
     * Carteira com documento_beneficiario, nome_beneficiario e endereço vindos da unidade.
     *
     * @param array<string,mixed> $carteira
     * @return array<string,mixed>
     */
    public function aplicar(array $carteira): array
    {
        $unidadeId = (int) ($carteira['unidade_id'] ?? 0);
        $carteira['beneficiario_faltantes'] = [];
        if ($unidadeId <= 0) {
            return $carteira;
        }
        $beneficiario = $this->unidades->resolver($unidadeId);
        if ($beneficiario === null) {
            $carteira['beneficiario_faltantes'] = ['Unidade vinculada não encontrada'];
            return $carteira;
        }
        return $this->sobrepor($carteira, $beneficiario) + [
            'beneficiario_faltantes' => $this->unidades->faltantes($beneficiario),
        ];
    }

    /**
     * @param array<string,mixed> $carteira
     * @return array<string,mixed>
     */
    public function exigirCompleto(array $carteira): array
    {
        $carteira = $this->aplicar($carteira);
        if ((int) ($carteira['unidade_id'] ?? 0) <= 0) {
            return $carteira;
        }
        if ($carteira['beneficiario_faltantes'] !== []) {
            throw new \InvalidArgumentException(
                'Complete o cadastro da unidade antes de gerar a cobrança. Falta: ' . implode(', ', $carteira['beneficiario_faltantes']) . '.'
            );
        }
        return $carteira;
    }

    /**
     * Snapshot histórico do beneficiário para o título.
     *
     * @param array<string,mixed> $carteira
     * @return array<string,mixed>
     */
    public function snapshot(array $carteira): array
    {
        $unidadeId = (int) ($carteira['unidade_id'] ?? 0);
        $beneficiario = $unidadeId > 0 ? $this->unidades->resolver($unidadeId) : null;
        if ($beneficiario !== null) {
            return $this->unidades->snapshot($beneficiario);
        }
        return [
            'unidade_id' => null,
            'razao_social' => (string) ($carteira['nome_beneficiario'] ?? ''),
            'documento' => BeneficiarioUnidadeService::documento($carteira['documento_beneficiario'] ?? ''),
            'origem' => 'carteira_sem_unidade',
            'capturado_em' => date('c'),
        ];
    }

    /**
     * Sobrepõe à carteira o beneficiário gravado no título, para o boleto refletir o momento da emissão.
     *
     * @param array<string,mixed> $carteira
     * @param array<string,mixed> $snapshot
     * @return array<string,mixed>
     */
    public function aplicarSnapshot(array $carteira, array $snapshot): array
    {
        return $this->sobrepor($carteira, $snapshot);
    }

    /**
     * Unidades responsáveis pela parcela: a do item do contrato ou, sem item, as dos itens ativos do contrato.
     * Lista vazia quando o financeiro não indica unidade.
     *
     * @return list<int>
     */
    public function unidadesDaParcela(int $parcelaId): array
    {
        if (!$this->financeiroTemUnidade()) {
            return [];
        }
        $row = $this->db->fetch(
            'SELECT fi.contract_id, ci.unidade_id
             FROM finance_installments fi
             LEFT JOIN finance_contract_items ci ON ci.id = fi.contract_item_id
             WHERE fi.id = :id LIMIT 1',
            ['id' => $parcelaId]
        );
        if (!$row) {
            return [];
        }
        if (!empty($row['unidade_id'])) {
            return [(int) $row['unidade_id']];
        }
        $linhas = $this->db->fetchAll(
            'SELECT DISTINCT unidade_id FROM finance_contract_items
             WHERE contract_id = :c AND unidade_id IS NOT NULL AND status = \'ativo\'',
            ['c' => (int) $row['contract_id']]
        ) ?: [];
        return array_map(static fn($l) => (int) $l['unidade_id'], $linhas);
    }

    private function financeiroTemUnidade(): bool
    {
        return $this->financeiroTemUnidade ??= !empty($this->db->fetch("SHOW COLUMNS FROM finance_contract_items LIKE 'unidade_id'"))
            && !empty($this->db->fetch("SHOW COLUMNS FROM finance_installments LIKE 'contract_item_id'"));
    }

    /** Unidade da conta bancária do módulo de integrações; null se a conta não tem unidade. */
    public function unidadeDaContaBancaria(int $contaId): ?int
    {
        if ($contaId <= 0
            || empty($this->db->fetch("SHOW TABLES LIKE 'bancario_contas'"))
            || empty($this->db->fetch("SHOW COLUMNS FROM bancario_contas LIKE 'unidade_id'"))) {
            return null;
        }
        $row = $this->db->fetch('SELECT unidade_id FROM bancario_contas WHERE id = :id LIMIT 1', ['id' => $contaId]);
        return !empty($row['unidade_id']) ? (int) $row['unidade_id'] : null;
    }

    public function mesmaPessoaJuridica(int $a, int $b): bool
    {
        return $this->unidades->mesmaPessoaJuridica($a, $b);
    }

    /**
     * Recusa cobrança numa carteira de outra pessoa jurídica. Carteira antiga sem unidade não é checada.
     *
     * @param array<string,mixed> $carteira
     * @param list<int> $unidadesCobranca
     */
    public function exigirCompatibilidade(array $carteira, array $unidadesCobranca): void
    {
        $unidadeCarteira = (int) ($carteira['unidade_id'] ?? 0);
        if ($unidadeCarteira <= 0) {
            return;
        }
        foreach ($unidadesCobranca as $unidade) {
            if (!$this->unidades->mesmaPessoaJuridica($unidadeCarteira, (int) $unidade)) {
                throw new \InvalidArgumentException(count($unidadesCobranca) > 1
                    ? 'O contrato desta parcela tem itens de unidades com CNPJ diferente da carteira. Defina a unidade do item ou use outra carteira.'
                    : 'A carteira escolhida pertence a outra unidade (outro CNPJ). Use uma carteira da unidade responsável pela cobrança.');
            }
        }
    }

    /**
     * @param array<string,mixed> $carteira
     * @param array<string,mixed> $beneficiario
     * @return array<string,mixed>
     */
    private function sobrepor(array $carteira, array $beneficiario): array
    {
        $partes = array_filter([
            trim(implode(', ', array_filter([
                (string) ($beneficiario['endereco'] ?? ''),
                (string) ($beneficiario['numero'] ?? ''),
                (string) ($beneficiario['complemento'] ?? ''),
            ]))),
            (string) ($beneficiario['bairro'] ?? ''),
            trim((string) ($beneficiario['municipio'] ?? '') . (($beneficiario['uf'] ?? '') !== '' ? '/' . $beneficiario['uf'] : '')),
            (string) ($beneficiario['cep'] ?? ''),
        ]);
        $carteira['documento_beneficiario'] = (string) ($beneficiario['documento'] ?? '');
        $carteira['nome_beneficiario'] = (string) (($beneficiario['razao_social'] ?? '') !== '' ? $beneficiario['razao_social'] : ($beneficiario['nome_fantasia'] ?? ''));
        $carteira['endereco_beneficiario'] = implode(' — ', $partes);
        return $carteira;
    }
}
