<?php

namespace App\Modulos\Bancario\Repositorios;

use App\Modulos\Bancario\Exceptions\BancarioException;

/**
 * Persistência do webhook no tenant. Não emite cobrança.
 */
final class NucleoWebhookPdo implements NucleoBancarioInterface
{
    /** @var list<string> */
    private const STATUS = [
        'pendente', 'processando', 'emitido', 'vencido', 'parcialmente_pago', 'pago', 'liquidado',
        'cancelamento_solicitado', 'desconhecido', 'cancelado', 'expirado', 'falhou',
    ];

    public function __construct(private readonly \PDO $pdo)
    {
    }

    public function operacao(int $integracaoId, string $ambiente, string $origemTipo, int $origemId, int $versao, string $operacao): ?array
    {
        throw new BancarioException('operacao_nao_suportada', 'O webhook não reserva emissão.');
    }

    public function reservarOperacao(array $dados): array
    {
        throw new BancarioException('operacao_nao_suportada', 'O webhook não reserva emissão.');
    }

    public function atualizarOperacao(int $id, array $campos): void
    {
        throw new BancarioException('operacao_nao_suportada', 'O webhook não reserva emissão.');
    }

    public function tituloAtivo(string $origemTipo, int $origemId, string $ambiente): ?array
    {
        throw new BancarioException('operacao_nao_suportada', 'O webhook não reserva emissão.');
    }

    public function boletoAtivoForaDaApi(string $origemTipo, int $origemId): ?array
    {
        throw new BancarioException('operacao_nao_suportada', 'O webhook não reserva emissão.');
    }

    public function inserirTitulo(array $dados): int
    {
        throw new BancarioException('operacao_nao_suportada', 'O webhook não emite título.');
    }

    public function atualizarTitulo(int $id, array $campos): void
    {
        $status = (string) ($campos['status'] ?? '');
        if (!in_array($status, self::STATUS, true)) {
            throw new BancarioException('evento_invalido', 'Status de título fora da máquina.');
        }
        $sets = ['status = :status'];
        $params = ['status' => $status, 'id' => $id];
        if (array_key_exists('status_provedor', $campos)) {
            $sets[] = 'status_provedor = :status_provedor';
            $params['status_provedor'] = $campos['status_provedor'] === null ? null : substr((string) $campos['status_provedor'], 0, 40);
        }
        if (array_key_exists('valor_pago', $campos)) {
            $sets[] = 'valor_pago = :valor_pago';
            $params['valor_pago'] = $campos['valor_pago'];
        }
        if (array_key_exists('pago_em', $campos)) {
            $sets[] = 'pago_em = COALESCE(:pago_em, pago_em, CURRENT_TIMESTAMP)';
            $params['pago_em'] = $campos['pago_em'];
        }
        if ($status === 'emitido') {
            $sets[] = 'emitido_em = COALESCE(emitido_em, CURRENT_TIMESTAMP)';
        }
        $st = $this->pdo->prepare('UPDATE bancario_titulos SET ' . implode(', ', $sets) . ' WHERE id = :id');
        $st->execute($params);
    }

    public function titulo(int $id): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT id, integracao_id, ambiente, origem_tipo, origem_id, status, nosso_numero, valor_original,
                    valor_desconto, valor_multa, valor_juros, data_vencimento, valor_pago, pago_em, status_provedor
             FROM bancario_titulos WHERE id = :id'
        );
        $st->bindValue(':id', $id, \PDO::PARAM_INT);
        $st->execute();
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function titulosPorNossoNumero(int $integracaoId, string $ambiente, string $nossoNumero): array
    {
        $st = $this->pdo->prepare(
            'SELECT id, integracao_id, ambiente, origem_tipo, origem_id, status, nosso_numero, valor_original
             FROM bancario_titulos
             WHERE integracao_id = :integracao AND ambiente = :ambiente AND nosso_numero = :nosso'
        );
        $st->bindValue(':integracao', $integracaoId, \PDO::PARAM_INT);
        $st->bindValue(':ambiente', $ambiente);
        $st->bindValue(':nosso', $nossoNumero);
        $st->execute();
        return $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    public function registrarEventoWebhook(array $dados): bool
    {
        $st = $this->pdo->prepare(
            'INSERT INTO bancario_webhook_eventos
                (integracao_id, ambiente, chave_dedup, payload_hash, autenticado, status, tentativas)
             VALUES
                (:integracao, :ambiente, :chave, :hash, :autenticado, :status, :tentativas)'
        );
        try {
            $st->execute([
                'integracao' => (int) $dados['integracao_id'],
                'ambiente' => (string) $dados['ambiente'],
                'chave' => (string) $dados['chave_dedup'],
                'hash' => (string) $dados['payload_hash'],
                'autenticado' => (int) $dados['autenticado'],
                'status' => (string) $dados['status'],
                'tentativas' => (int) $dados['tentativas'],
            ]);
            return true;
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                return false;
            }
            throw $e;
        }
    }

    public function registrarConciliacao(array $dados): int
    {
        // A mesma pendência, ainda sem resolução, não se repete a cada consulta.
        $igual = $this->pdo->prepare(
            'SELECT id FROM bancario_conciliacoes
             WHERE titulo_id = :titulo AND tipo_divergencia = :tipo AND evidencia = :evidencia AND resolucao IS NULL
             LIMIT 1'
        );
        $igual->execute([
            'titulo' => (int) $dados['titulo_id'],
            'tipo' => (string) $dados['tipo_divergencia'],
            'evidencia' => substr((string) $dados['evidencia'], 0, 500),
        ]);
        $existente = $igual->fetchColumn();
        if ($existente !== false) {
            return (int) $existente;
        }
        $st = $this->pdo->prepare(
            'INSERT INTO bancario_conciliacoes
                (titulo_id, origem_tipo, origem_id, tipo_divergencia, evidencia)
             VALUES
                (:titulo, :origem_tipo, :origem_id, :tipo, :evidencia)'
        );
        $st->bindValue(':titulo', (int) $dados['titulo_id'], \PDO::PARAM_INT);
        $st->bindValue(':origem_tipo', (string) $dados['origem_tipo']);
        $st->bindValue(':origem_id', (int) $dados['origem_id'], \PDO::PARAM_INT);
        $st->bindValue(':tipo', (string) $dados['tipo_divergencia']);
        $st->bindValue(':evidencia', substr((string) $dados['evidencia'], 0, 500));
        $st->execute();
        return (int) $this->pdo->lastInsertId();
    }

    public function registrarTransacao(array $dados): int
    {
        $st = $this->pdo->prepare(
            'INSERT INTO bancario_transacoes
                (integracao_id, ambiente, id_transacao_externa, titulo_id, valor_bruto, tarifa, valor_liquido, data_pagamento, status)
             VALUES
                (:integracao, :ambiente, :externa, :titulo, :bruto, :tarifa, :liquido, :data, :status)'
        );
        try {
            $st->execute([
                'integracao' => (int) $dados['integracao_id'],
                'ambiente' => (string) $dados['ambiente'],
                'externa' => (string) $dados['id_transacao_externa'],
                'titulo' => (int) $dados['titulo_id'],
                'bruto' => (string) $dados['valor_bruto'],
                'tarifa' => (string) $dados['tarifa'],
                'liquido' => (string) $dados['valor_liquido'],
                'data' => (string) $dados['data_pagamento'],
                'status' => (string) $dados['status'],
            ]);
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                throw new BancarioException('transacao_duplicada', 'Transação externa já registrada.');
            }
            throw $e;
        }
        return (int) $this->pdo->lastInsertId();
    }

    public function registrarEventoTitulo(array $dados): void
    {
        $st = $this->pdo->prepare(
            'INSERT INTO bancario_titulo_eventos (titulo_id, evento, status_anterior, status_novo)
             VALUES (:titulo, :evento, :anterior, :novo)'
        );
        $st->execute([
            'titulo' => (int) $dados['titulo_id'],
            'evento' => (string) $dados['evento'],
            'anterior' => (string) $dados['status_anterior'],
            'novo' => (string) $dados['status_novo'],
        ]);
    }
}
