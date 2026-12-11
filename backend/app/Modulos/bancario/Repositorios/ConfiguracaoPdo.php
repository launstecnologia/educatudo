<?php

namespace App\Modulos\Bancario\Repositorios;

use PDO;

/**
 * Persistência da configuração bancária no banco da escola.
 * Listagens não selecionam ciphertext, nonce nem tag.
 */
final class ConfiguracaoPdo implements ConfiguracaoBancariaRepositorio
{
    private ?bool $temUnidade = null;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function suportaUnidade(): bool
    {
        if ($this->temUnidade === null) {
            try {
                $this->temUnidade = $this->pdo->query("SHOW COLUMNS FROM bancario_contas LIKE 'unidade_id'")->fetchColumn() !== false;
            } catch (\Throwable $e) {
                $this->temUnidade = false;
            }
        }
        return $this->temUnidade;
    }

    public function vincularUnidade(int $integracaoId, int $unidadeId): void
    {
        $st = $this->pdo->prepare(
            'UPDATE bancario_contas c
             INNER JOIN bancario_integracoes i ON i.conta_id = c.id
             SET c.unidade_id = :unidade
             WHERE i.id = :id'
        );
        $st->bindValue(':unidade', $unidadeId, PDO::PARAM_INT);
        $st->bindValue(':id', $integracaoId, PDO::PARAM_INT);
        $st->execute();
    }

    private function colunasConta(): string
    {
        return $this->suportaUnidade()
            ? 'c.unidade_id, c.tipo_conta, c.finalidade'
            : "NULL AS unidade_id, 'corrente' AS tipo_conta, NULL AS finalidade";
    }

    public function transacao(callable $acao): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $acao();
        }
        $this->pdo->beginTransaction();
        try {
            $resultado = $acao();
            $this->pdo->commit();
            return $resultado;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function listarIntegracoes(): array
    {
        $sql = 'SELECT i.id, i.uuid, i.nome, i.provedor_codigo, i.ambiente, i.status,
                       i.ultima_conexao_em, i.ultimo_sucesso_em, i.ultimo_erro_em,
                       c.agencia, c.numero_conta, c.documento_beneficiario, c.metadados, ' . $this->colunasConta() . '
                FROM bancario_integracoes i
                INNER JOIN bancario_contas c ON c.id = i.conta_id
                ORDER BY i.id DESC';
        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function obterIntegracao(int $id): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT i.id, i.uuid, i.nome, i.provedor_codigo, i.ambiente, i.status, i.configuracoes,
                    i.capacidades, i.versao_credencial, i.ultima_conexao_em, i.ultimo_sucesso_em, i.ultimo_erro_em,
                    c.agencia, c.digito_agencia, c.numero_conta, c.digito_conta, c.documento_beneficiario, c.metadados,
                    ' . $this->colunasConta() . '
             FROM bancario_integracoes i
             INNER JOIN bancario_contas c ON c.id = i.conta_id
             WHERE i.id = :id'
        );
        $st->bindValue(':id', $id, PDO::PARAM_INT);
        $st->execute();
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function propositosComSegredo(int $integracaoId): array
    {
        $st = $this->pdo->prepare(
            'SELECT proposito FROM bancario_credenciais WHERE integracao_id = :id'
        );
        $st->bindValue(':id', $integracaoId, PDO::PARAM_INT);
        $st->execute();
        return array_values(array_unique(array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN) ?: [])));
    }

    public function inserirIntegracao(array $conta, array $integracao): int
    {
        $st = $this->pdo->prepare(
            'INSERT INTO bancario_contas
                (unidade_id, provedor_codigo, documento_beneficiario, agencia, digito_agencia, numero_conta, digito_conta,
                 tipo_conta, finalidade, metadados)
             VALUES (:unidade, :provedor, NULL, :agencia, :digito_agencia, :conta, :digito_conta, :tipo_conta, :finalidade, :metadados)'
        );
        $st->bindValue(':unidade', (int) $conta['unidade_id'], PDO::PARAM_INT);
        $st->bindValue(':provedor', $conta['provedor_codigo']);
        $st->bindValue(':agencia', $conta['agencia']);
        $st->bindValue(':digito_agencia', $conta['digito_agencia']);
        $st->bindValue(':conta', $conta['numero_conta']);
        $st->bindValue(':digito_conta', $conta['digito_conta']);
        $st->bindValue(':tipo_conta', $conta['tipo_conta']);
        $st->bindValue(':finalidade', $conta['finalidade']);
        $st->bindValue(':metadados', $conta['metadados']);
        $st->execute();
        $contaId = (int) $this->pdo->lastInsertId();

        $st = $this->pdo->prepare(
            'INSERT INTO bancario_integracoes
                (uuid, conta_id, provedor_codigo, nome, ambiente, status, configuracoes, capacidades, versao_credencial, criado_por)
             VALUES (:uuid, :conta_id, :provedor, :nome, :ambiente, :status, :configuracoes, :capacidades, 1, :criado_por)'
        );
        $st->bindValue(':uuid', $integracao['uuid']);
        $st->bindValue(':conta_id', $contaId, PDO::PARAM_INT);
        $st->bindValue(':provedor', $integracao['provedor_codigo']);
        $st->bindValue(':nome', $integracao['nome']);
        $st->bindValue(':ambiente', $integracao['ambiente']);
        $st->bindValue(':status', 'rascunho');
        $st->bindValue(':configuracoes', $integracao['configuracoes']);
        $st->bindValue(':capacidades', $integracao['capacidades']);
        $criado = $integracao['criado_por'];
        if ($criado === null) {
            $st->bindValue(':criado_por', null, PDO::PARAM_NULL);
        } else {
            $st->bindValue(':criado_por', (int) $criado, PDO::PARAM_INT);
        }
        $st->execute();
        return (int) $this->pdo->lastInsertId();
    }

    public function atualizarIntegracao(int $id, array $conta, array $integracao): void
    {
        $st = $this->pdo->prepare(
            'UPDATE bancario_contas c
             INNER JOIN bancario_integracoes i ON i.conta_id = c.id
             SET c.unidade_id = :unidade, c.agencia = :agencia, c.digito_agencia = :digito_agencia,
                 c.numero_conta = :conta, c.digito_conta = :digito_conta, c.tipo_conta = :tipo_conta,
                 c.finalidade = :finalidade, c.metadados = :metadados,
                 i.nome = :nome, i.configuracoes = :configuracoes, i.capacidades = :capacidades
             WHERE i.id = :id'
        );
        $st->bindValue(':id', $id, PDO::PARAM_INT);
        $st->bindValue(':unidade', (int) $conta['unidade_id'], PDO::PARAM_INT);
        $st->bindValue(':tipo_conta', $conta['tipo_conta']);
        $st->bindValue(':finalidade', $conta['finalidade']);
        $st->bindValue(':agencia', $conta['agencia']);
        $st->bindValue(':digito_agencia', $conta['digito_agencia']);
        $st->bindValue(':conta', $conta['numero_conta']);
        $st->bindValue(':digito_conta', $conta['digito_conta']);
        $st->bindValue(':metadados', $conta['metadados']);
        $st->bindValue(':nome', $integracao['nome']);
        $st->bindValue(':configuracoes', $integracao['configuracoes']);
        $st->bindValue(':capacidades', $integracao['capacidades']);
        $st->execute();
    }

    public function gravarSegredos(int $integracaoId, int $versao, array $pacotes): void
    {
        $st = $this->pdo->prepare(
            'INSERT INTO bancario_credenciais
                (integracao_id, versao, key_id, nonce, tag, ciphertext, aad, proposito)
             VALUES (:integracao, :versao, :key_id, :nonce, :tag, :ciphertext, :aad, :proposito)'
        );
        foreach ($pacotes as $proposito => $pacote) {
            $st->bindValue(':integracao', $integracaoId, PDO::PARAM_INT);
            $st->bindValue(':versao', $versao, PDO::PARAM_INT);
            $st->bindValue(':key_id', $pacote['key_id']);
            $st->bindValue(':nonce', $pacote['nonce'], PDO::PARAM_LOB);
            $st->bindValue(':tag', $pacote['tag'], PDO::PARAM_LOB);
            $st->bindValue(':ciphertext', $pacote['ciphertext'], PDO::PARAM_LOB);
            $st->bindValue(':aad', $pacote['aad']);
            $st->bindValue(':proposito', (string) $proposito);
            $st->execute();
        }
        $marca = $this->pdo->prepare('UPDATE bancario_integracoes SET versao_credencial = :versao WHERE id = :id');
        $marca->bindValue(':versao', $versao, PDO::PARAM_INT);
        $marca->bindValue(':id', $integracaoId, PDO::PARAM_INT);
        $marca->execute();
    }

    public function lerSegredos(int $integracaoId): array
    {
        $st = $this->pdo->prepare(
            'SELECT c.proposito, c.key_id, c.nonce, c.tag, c.ciphertext, c.aad
             FROM bancario_credenciais c
             INNER JOIN (
                SELECT proposito, MAX(versao) AS versao
                FROM bancario_credenciais
                WHERE integracao_id = :id
                GROUP BY proposito
             ) u ON u.proposito = c.proposito AND u.versao = c.versao
             WHERE c.integracao_id = :id2'
        );
        $st->bindValue(':id', $integracaoId, PDO::PARAM_INT);
        $st->bindValue(':id2', $integracaoId, PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function atualizarStatus(int $id, string $status, string $marco): void
    {
        $colunas = [
            'ultima_conexao_em' => 'ultima_conexao_em',
            'ultimo_sucesso_em' => 'ultimo_sucesso_em',
            'ultimo_erro_em' => 'ultimo_erro_em',
        ];
        if (!isset($colunas[$marco]) && $marco !== 'status') {
            $marco = 'ultima_conexao_em';
        }
        if ($marco === 'status') {
            $st = $this->pdo->prepare('UPDATE bancario_integracoes SET status = :status WHERE id = :id');
        } else {
            $st = $this->pdo->prepare(
                'UPDATE bancario_integracoes SET status = :status, ' . $colunas[$marco] . ' = NOW() WHERE id = :id'
            );
        }
        $st->bindValue(':status', $status);
        $st->bindValue(':id', $id, PDO::PARAM_INT);
        $st->execute();
    }

    public function listarRotas(): array
    {
        $contaUnidade = $this->suportaUnidade() ? 'c.unidade_id' : 'NULL';
        $sql = 'SELECT r.id, r.finalidade, r.categoria, r.unidade_id, r.modalidade, r.ambiente, r.integracao_id,
                       r.prioridade, r.vigencia_inicio, r.vigencia_fim, r.ativo, i.nome AS integracao_nome,
                       ' . $contaUnidade . ' AS conta_unidade_id
                FROM bancario_rotas r
                INNER JOIN bancario_integracoes i ON i.id = r.integracao_id
                INNER JOIN bancario_contas c ON c.id = i.conta_id
                ORDER BY r.finalidade, r.prioridade, r.id';
        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function definirRotaAtiva(int $id, bool $ativo): ?array
    {
        $st = $this->pdo->prepare('SELECT id, finalidade, integracao_id, ambiente FROM bancario_rotas WHERE id = :id');
        $st->execute(['id' => $id]);
        $rota = $st->fetch(PDO::FETCH_ASSOC);
        if (!is_array($rota)) {
            return null;
        }
        $up = $this->pdo->prepare('UPDATE bancario_rotas SET ativo = :ativo WHERE id = :id');
        $up->execute(['ativo' => $ativo ? 1 : 0, 'id' => $id]);
        return $rota + ['ativo' => $ativo ? 1 : 0];
    }

    public function salvarRota(array $dados): int
    {
        $st = $this->pdo->prepare(
            'INSERT INTO bancario_rotas
                (finalidade, categoria, unidade_id, modalidade, ambiente, integracao_id, prioridade, vigencia_inicio, ativo)
             VALUES (:finalidade, :categoria, :unidade, :modalidade, :ambiente, :integracao, :prioridade, :vigencia, 1)'
        );
        $st->bindValue(':finalidade', $dados['finalidade']);
        $st->bindValue(':categoria', $dados['categoria']);
        if (empty($dados['unidade_id'])) {
            $st->bindValue(':unidade', null, PDO::PARAM_NULL);
        } else {
            $st->bindValue(':unidade', (int) $dados['unidade_id'], PDO::PARAM_INT);
        }
        $st->bindValue(':modalidade', $dados['modalidade']);
        $st->bindValue(':ambiente', $dados['ambiente']);
        $st->bindValue(':integracao', (int) $dados['integracao_id'], PDO::PARAM_INT);
        $st->bindValue(':prioridade', (int) $dados['prioridade'], PDO::PARAM_INT);
        $st->bindValue(':vigencia', $dados['vigencia_inicio']);
        $st->execute();
        return (int) $this->pdo->lastInsertId();
    }

    public function listarPerfis(): array
    {
        $sql = 'SELECT id, nome, desconto_tipo, desconto_valor, multa_percentual, juros_percentual_mes,
                       estrategia_emissao, vigencia_inicio, ativo
                FROM bancario_perfis_cobranca
                ORDER BY id DESC';
        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function salvarPerfil(array $dados): int
    {
        $st = $this->pdo->prepare(
            'INSERT INTO bancario_perfis_cobranca
                (nome, desconto_tipo, desconto_valor, multa_percentual, juros_percentual_mes, estrategia_emissao, vigencia_inicio, ativo)
             VALUES (:nome, :desconto_tipo, :desconto_valor, :multa, :juros, :estrategia, :vigencia, 1)'
        );
        $st->execute([
            'nome' => $dados['nome'],
            'desconto_tipo' => $dados['desconto_tipo'],
            'desconto_valor' => $dados['desconto_valor'],
            'multa' => $dados['multa_percentual'],
            'juros' => $dados['juros_percentual_mes'],
            'estrategia' => $dados['estrategia_emissao'],
            'vigencia' => $dados['vigencia_inicio'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function listarLogs(int $limite): array
    {
        $limite = max(1, min(100, $limite));
        $st = $this->pdo->prepare(
            'SELECT id, integracao_id, ambiente, ator, acao, resultado, detalhe, created_at
             FROM bancario_logs
             ORDER BY id DESC
             LIMIT ' . $limite
        );
        $st->execute();
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function registrarLog(?int $integracaoId, ?string $ambiente, string $ator, string $acao, string $resultado, string $detalhe): void
    {
        $st = $this->pdo->prepare(
            'INSERT INTO bancario_logs (integracao_id, ambiente, ator, acao, resultado, detalhe)
             VALUES (:integracao, :ambiente, :ator, :acao, :resultado, :detalhe)'
        );
        if ($integracaoId === null) {
            $st->bindValue(':integracao', null, PDO::PARAM_NULL);
        } else {
            $st->bindValue(':integracao', $integracaoId, PDO::PARAM_INT);
        }
        if ($ambiente === null) {
            $st->bindValue(':ambiente', null, PDO::PARAM_NULL);
        } else {
            $st->bindValue(':ambiente', $ambiente);
        }
        $st->bindValue(':ator', substr($ator, 0, 80));
        $st->bindValue(':acao', substr($acao, 0, 80));
        $st->bindValue(':resultado', substr($resultado, 0, 40));
        $st->bindValue(':detalhe', substr($detalhe, 0, 255));
        $st->execute();
    }
}
