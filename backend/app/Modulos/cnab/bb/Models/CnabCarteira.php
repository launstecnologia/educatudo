<?php

namespace App\Modulos\Cnab\Bb\Models;

use App\Core\Database;

/**
 * Carteira CNAB 240 BB por escola (tenant).
 */
class CnabCarteira
{
    /** @var Database */
    private $db;
    private ?bool $temUnidade = null;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function tabelaExiste(): bool
    {
        $row = $this->db->fetch("SHOW TABLES LIKE 'cnab_carteiras'");
        return !empty($row);
    }

    /** A migration que liga a carteira à unidade já rodou neste banco. */
    public function suportaUnidade(): bool
    {
        return $this->temUnidade ??= $this->tabelaExiste()
            && !empty($this->db->fetch("SHOW COLUMNS FROM cnab_carteiras LIKE 'unidade_id'"));
    }

    /** @return list<array<string,mixed>> */
    public function listar(): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM cnab_carteiras ORDER BY padrao DESC, nome ASC, id ASC'
        ) ?: [];
    }

    public function buscarPorId(int $id): ?array
    {
        $row = $this->db->fetch(
            'SELECT * FROM cnab_carteiras WHERE id = :id LIMIT 1',
            ['id' => $id]
        );
        return $row ?: null;
    }

    /**
     * Carteira padrão ativa, ou a primeira ativa (para emissão a partir da parcela).
     * Com unidade informada, prefere carteira da própria unidade; carteira antiga sem unidade fica por último.
     */
    public function buscarOperacional(?int $unidadeId = null): ?array
    {
        if ($unidadeId !== null && $unidadeId > 0 && $this->suportaUnidade()) {
            $row = $this->db->fetch(
                "SELECT * FROM cnab_carteiras
                 WHERE ativo = 1 AND (unidade_id = :u OR unidade_id IS NULL)
                 ORDER BY unidade_id IS NULL ASC, padrao DESC,
                          FIELD(status, 'homologada', 'em_homologacao', 'rascunho', 'suspensa'),
                          id ASC
                 LIMIT 1",
                ['u' => $unidadeId]
            );
            return $row ?: null;
        }
        $row = $this->db->fetch(
            "SELECT * FROM cnab_carteiras
             WHERE ativo = 1
             ORDER BY padrao DESC,
                      FIELD(status, 'homologada', 'em_homologacao', 'rascunho', 'suspensa'),
                      id ASC
             LIMIT 1"
        );
        return $row ?: null;
    }

    public function contarHomologadas(): int
    {
        $row = $this->db->fetch(
            "SELECT COUNT(*) AS total FROM cnab_carteiras WHERE status = 'homologada' AND ativo = 1"
        );
        return (int) ($row['total'] ?? 0);
    }

    /** @param array<string,mixed> $dados */
    public function criar(array $dados): int
    {
        $bind = $this->bindCarteira($dados);
        $colunaUnidade = '';
        $valorUnidade = '';
        if ($this->suportaUnidade()) {
            $colunaUnidade = ', unidade_id';
            $valorUnidade = ', :unidade_id';
            $bind['unidade_id'] = !empty($dados['unidade_id']) ? (int) $dados['unidade_id'] : null;
        }
        return (int) $this->db->insert(
            'INSERT INTO cnab_carteiras (
                nome, codigo_banco, documento_beneficiario, nome_beneficiario,
                agencia, digito_agencia, numero_conta, digito_conta,
                convenio, carteira_cobranca, variacao, modalidade, versao_layout,
                codigo_emissao, codigo_distribuicao, ambiente_operacional, status,
                padrao, ativo, bancario_conta_id, snapshot_config, criado_por' . $colunaUnidade . '
            ) VALUES (
                :nome, :codigo_banco, :documento_beneficiario, :nome_beneficiario,
                :agencia, :digito_agencia, :numero_conta, :digito_conta,
                :convenio, :carteira_cobranca, :variacao, :modalidade, :versao_layout,
                :codigo_emissao, :codigo_distribuicao, :ambiente_operacional, :status,
                :padrao, :ativo, :bancario_conta_id, :snapshot_config, :criado_por' . $valorUnidade . '
            )',
            $bind
        );
    }

    /** @param array<string,mixed> $dados */
    public function atualizar(int $id, array $dados): void
    {
        $bind = $this->bindCarteira($dados);
        $bind['id'] = $id;
        $bind['atualizado_por'] = $dados['atualizado_por'] ?? null;
        unset($bind['criado_por']);
        $setUnidade = '';
        if ($this->suportaUnidade()) {
            $setUnidade = 'unidade_id = :unidade_id,';
            $bind['unidade_id'] = !empty($dados['unidade_id']) ? (int) $dados['unidade_id'] : null;
        }
        $this->db->query(
            'UPDATE cnab_carteiras SET
                ' . $setUnidade . '
                nome = :nome,
                codigo_banco = :codigo_banco,
                documento_beneficiario = :documento_beneficiario,
                nome_beneficiario = :nome_beneficiario,
                agencia = :agencia,
                digito_agencia = :digito_agencia,
                numero_conta = :numero_conta,
                digito_conta = :digito_conta,
                convenio = :convenio,
                carteira_cobranca = :carteira_cobranca,
                variacao = :variacao,
                modalidade = :modalidade,
                versao_layout = :versao_layout,
                codigo_emissao = :codigo_emissao,
                codigo_distribuicao = :codigo_distribuicao,
                ambiente_operacional = :ambiente_operacional,
                status = :status,
                padrao = :padrao,
                ativo = :ativo,
                bancario_conta_id = :bancario_conta_id,
                snapshot_config = :snapshot_config,
                atualizado_por = :atualizado_por
             WHERE id = :id',
            $bind
        );
    }

    public function limparPadraoExceto(?int $excetoId): void
    {
        if ($excetoId !== null && $excetoId > 0) {
            $this->db->query(
                'UPDATE cnab_carteiras SET padrao = 0 WHERE id <> :id',
                ['id' => $excetoId]
            );
            return;
        }
        $this->db->query('UPDATE cnab_carteiras SET padrao = 0');
    }

    /** @param array<string,mixed> $dados @return array<string,mixed> */
    private function bindCarteira(array $dados): array
    {
        return [
            'nome' => (string) ($dados['nome'] ?? ''),
            'codigo_banco' => (string) ($dados['codigo_banco'] ?? '001'),
            'documento_beneficiario' => ($dados['documento_beneficiario'] ?? '') !== '' ? (string) $dados['documento_beneficiario'] : null,
            'nome_beneficiario' => ($dados['nome_beneficiario'] ?? '') !== '' ? (string) $dados['nome_beneficiario'] : null,
            'agencia' => (string) ($dados['agencia'] ?? ''),
            'digito_agencia' => $dados['digito_agencia'] !== null && $dados['digito_agencia'] !== ''
                ? (string) $dados['digito_agencia'] : null,
            'numero_conta' => (string) ($dados['numero_conta'] ?? ''),
            'digito_conta' => $dados['digito_conta'] !== null && $dados['digito_conta'] !== ''
                ? (string) $dados['digito_conta'] : null,
            'convenio' => (string) ($dados['convenio'] ?? ''),
            'carteira_cobranca' => (string) ($dados['carteira_cobranca'] ?? ''),
            'variacao' => $dados['variacao'] !== null && $dados['variacao'] !== ''
                ? (string) $dados['variacao'] : null,
            'modalidade' => $dados['modalidade'] !== null && $dados['modalidade'] !== ''
                ? (string) $dados['modalidade'] : null,
            'versao_layout' => (string) ($dados['versao_layout'] ?? 'cnab240'),
            'codigo_emissao' => $dados['codigo_emissao'] !== null && $dados['codigo_emissao'] !== ''
                ? (string) $dados['codigo_emissao'] : null,
            'codigo_distribuicao' => $dados['codigo_distribuicao'] !== null && $dados['codigo_distribuicao'] !== ''
                ? (string) $dados['codigo_distribuicao'] : null,
            'ambiente_operacional' => (string) ($dados['ambiente_operacional'] ?? 'homologacao'),
            'status' => (string) ($dados['status'] ?? 'rascunho'),
            'padrao' => !empty($dados['padrao']) ? 1 : 0,
            'ativo' => array_key_exists('ativo', $dados) ? (!empty($dados['ativo']) ? 1 : 0) : 1,
            'bancario_conta_id' => !empty($dados['bancario_conta_id']) ? (int) $dados['bancario_conta_id'] : null,
            'snapshot_config' => isset($dados['snapshot_config'])
                ? (is_string($dados['snapshot_config']) ? $dados['snapshot_config'] : json_encode($dados['snapshot_config'], JSON_UNESCAPED_UNICODE))
                : null,
            'criado_por' => $dados['criado_por'] ?? null,
        ];
    }
}
