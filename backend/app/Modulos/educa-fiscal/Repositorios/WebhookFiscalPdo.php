<?php

namespace App\Modulos\EducaFiscal\Repositorios;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

final class WebhookFiscalPdo implements WebhookFiscalRepositorio
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    public function candidatos(string $cnpj): array
    {
        $st = $this->pdo->prepare(
            "SELECT i.id AS integracao_id, i.empresa_id, i.ambiente,
                    c.key_id, c.nonce, c.tag, c.ciphertext, c.aad, cfg.config_json
             FROM fiscal_empresas e
             INNER JOIN fiscal_integracoes i ON i.empresa_id = e.id AND i.provedor = 'focus_nfe'
             INNER JOIN fiscal_credenciais c ON c.integracao_id = i.id AND c.proposito = 'webhook'
             INNER JOIN fiscal_configuracoes cfg
                ON cfg.empresa_id = e.id AND cfg.ambiente = i.ambiente AND cfg.tipo = 'webhook_cabecalho'
             WHERE e.cnpj = :cnpj AND e.ativo = 1
             ORDER BY i.id, c.versao DESC, cfg.versao DESC"
        );
        $st->execute(['cnpj' => $cnpj]);
        $vistos = [];
        $lista = [];
        while ($row = $st->fetch(\PDO::FETCH_ASSOC)) {
            $id = (int) $row['integracao_id'];
            if (isset($vistos[$id])) {
                continue;
            }
            $vistos[$id] = true;
            $config = json_decode((string) $row['config_json'], true);
            $header = is_array($config) ? (string) ($config['authorization_header'] ?? '') : '';
            if ($header === '') {
                continue;
            }
            $lista[] = [
                'integracao_id' => $id,
                'empresa_id' => (int) $row['empresa_id'],
                'ambiente' => (string) $row['ambiente'],
                'header' => $header,
                'pacote' => [
                    'key_id' => (string) $row['key_id'],
                    'nonce' => (string) $row['nonce'],
                    'tag' => (string) $row['tag'],
                    'ciphertext' => (string) $row['ciphertext'],
                    'aad' => (string) $row['aad'],
                ],
            ];
        }
        return $lista;
    }

    public function registrar(int $integracaoId, string $chaveDedup, array $payload, string $recebidoEm): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new FiscalException('payload_invalido', 'Não foi possível guardar o webhook.');
        }
        try {
            $st = $this->pdo->prepare(
                'INSERT INTO fiscal_webhook_eventos (integracao_id, chave_dedup, payload_protegido, recebido_em)
                 VALUES (:integracao, :chave, :payload, :recebido)'
            );
            $st->execute([
                'integracao' => $integracaoId,
                'chave' => $chaveDedup,
                'payload' => $json,
                'recebido' => $recebidoEm,
            ]);
            return 'novo';
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000' && str_contains($e->getMessage(), 'uk_fiscal_webhook_dedup')) {
                return 'duplicado';
            }
            throw $e;
        }
    }

    public function pendentes(int $limite): array
    {
        $st = $this->pdo->prepare(
            'SELECT id, integracao_id, chave_dedup, payload_protegido
             FROM fiscal_webhook_eventos
             WHERE processado_em IS NULL
             ORDER BY id
             LIMIT ' . (int) $limite
        );
        $st->execute();
        $lista = [];
        while ($row = $st->fetch(\PDO::FETCH_ASSOC)) {
            $payload = json_decode((string) $row['payload_protegido'], true);
            $row['payload'] = is_array($payload) ? $payload : [];
            unset($row['payload_protegido']);
            $lista[] = $row;
        }
        return $lista;
    }

    public function marcarProcessado(int $id, string $quando): void
    {
        $st = $this->pdo->prepare(
            'UPDATE fiscal_webhook_eventos SET processado_em = :quando WHERE id = :id AND processado_em IS NULL'
        );
        $st->execute(['quando' => $quando, 'id' => $id]);
    }

    public function documentoPorReferencia(int $integracaoId, string $referencia): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT id, empresa_id, integracao_id, ambiente, tipo, referencia, situacao, status_provedor, protocolo, chave_acesso
             FROM fiscal_documentos
             WHERE integracao_id = :integracao AND referencia = :referencia'
        );
        $st->execute(['integracao' => $integracaoId, 'referencia' => $referencia]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function documentoPorId(int $id): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT id, empresa_id, integracao_id, ambiente, tipo, referencia, chave_negocio, situacao, status_provedor, protocolo, chave_acesso, snapshot_json
             FROM fiscal_documentos WHERE id = :id'
        );
        $st->execute(['id' => $id]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        $snapshot = json_decode((string) ($row['snapshot_json'] ?? ''), true);
        $row['snapshot'] = is_array($snapshot) ? $snapshot : [];
        unset($row['snapshot_json']);
        return $row;
    }

    public function atualizarDocumento(int $id, string $situacao, ?string $statusProvedor, ?string $protocolo, ?string $chaveAcesso): void
    {
        $this->gravarDocumento($id, null, $situacao, $statusProvedor, $protocolo, $chaveAcesso);
    }

    public function decidirDocumento(int $id, callable $decidir): bool
    {
        $propria = !$this->pdo->inTransaction();
        if ($propria) {
            $this->pdo->beginTransaction();
        }
        try {
            $st = $this->pdo->prepare(
                'SELECT id, empresa_id, integracao_id, ambiente, tipo, referencia, situacao, status_provedor, protocolo, chave_acesso
                 FROM fiscal_documentos WHERE id = :id FOR UPDATE'
            );
            $st->execute(['id' => $id]);
            $row = $st->fetch(\PDO::FETCH_ASSOC);
            if ($row === false) {
                if ($propria) {
                    $this->pdo->commit();
                }
                return false;
            }
            $novo = $decidir($row);
            if (!is_array($novo)) {
                if ($propria) {
                    $this->pdo->commit();
                }
                return true;
            }
            $gravou = $this->gravarDocumento(
                $id,
                (string) $row['situacao'],
                $novo['situacao'],
                $novo['status'],
                $novo['protocolo'],
                $novo['chave']
            );
            if ($propria) {
                $this->pdo->commit();
            }
            return $gravou;
        } catch (\Throwable $e) {
            if ($propria && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function consumirPendencias(int $limite, string $quando, callable $acao): int
    {
        $feitos = 0;
        for ($i = 0; $i < $limite; $i++) {
            $this->pdo->beginTransaction();
            try {
                $st = $this->pdo->prepare(
                    'SELECT id FROM fiscal_webhook_eventos
                     WHERE processado_em IS NULL
                     ORDER BY id
                     LIMIT 1
                     FOR UPDATE SKIP LOCKED'
                );
                $st->execute();
                $id = $st->fetchColumn();
                if ($id === false) {
                    $this->pdo->commit();
                    break;
                }
                $row = $this->pdo->prepare(
                    'SELECT id, integracao_id, chave_dedup, payload_protegido FROM fiscal_webhook_eventos WHERE id = :id'
                );
                $row->execute(['id' => (int) $id]);
                $evento = $row->fetch(\PDO::FETCH_ASSOC);
                if ($evento === false) {
                    $this->pdo->commit();
                    break;
                }
                $payload = json_decode((string) $evento['payload_protegido'], true);
                $evento['payload'] = is_array($payload) ? $payload : [];
                unset($evento['payload_protegido']);
                $acao($evento);
                $marca = $this->pdo->prepare(
                    'UPDATE fiscal_webhook_eventos SET processado_em = :quando WHERE id = :id AND processado_em IS NULL'
                );
                $marca->execute(['quando' => $quando, 'id' => (int) $id]);
                $this->pdo->commit();
                $feitos++;
            } catch (\Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }
        }
        return $feitos;
    }

    private function gravarDocumento(int $id, ?string $situacaoLida, string $situacao, ?string $statusProvedor, ?string $protocolo, ?string $chaveAcesso): bool
    {
        $sql = 'UPDATE fiscal_documentos
             SET situacao = :situacao, status_provedor = :status, protocolo = :protocolo, chave_acesso = :chave
             WHERE id = :id';
        $params = [
            'situacao' => $situacao,
            'status' => $statusProvedor,
            'protocolo' => $protocolo,
            'chave' => $chaveAcesso,
            'id' => $id,
        ];
        if ($situacaoLida !== null) {
            $sql .= ' AND situacao = :lida';
            $params['lida'] = $situacaoLida;
        }
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->rowCount() === 1;
    }

    public function registrarEventoDocumento(int $documentoId, string $tipo, string $situacao, ?string $protocolo, array $payload, string $quando): void
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new FiscalException('payload_invalido', 'Não foi possível guardar o evento fiscal.');
        }
        $st = $this->pdo->prepare(
            'INSERT INTO fiscal_documento_eventos (documento_id, tipo, situacao, protocolo, payload_sanitizado, ocorrido_em)
             VALUES (:documento, :tipo, :situacao, :protocolo, :payload, :quando)'
        );
        $st->execute([
            'documento' => $documentoId,
            'tipo' => $tipo,
            'situacao' => $situacao,
            'protocolo' => $protocolo,
            'payload' => $json,
            'quando' => $quando,
        ]);
    }

    public function contarEventos(int $documentoId, string $tipo): int
    {
        $st = $this->pdo->prepare(
            'SELECT COUNT(*) FROM fiscal_documento_eventos WHERE documento_id = :documento AND tipo = :tipo'
        );
        $st->execute(['documento' => $documentoId, 'tipo' => $tipo]);
        return (int) $st->fetchColumn();
    }

    public function ocorridoEm(int $documentoId, string $tipo, string $situacao): ?string
    {
        $st = $this->pdo->prepare(
            'SELECT ocorrido_em FROM fiscal_documento_eventos
             WHERE documento_id = :documento AND tipo = :tipo AND situacao = :situacao
             ORDER BY ocorrido_em ASC, id ASC LIMIT 1'
        );
        $st->execute(['documento' => $documentoId, 'tipo' => $tipo, 'situacao' => $situacao]);
        $quando = $st->fetchColumn();
        return $quando === false ? null : (string) $quando;
    }

    public function credencial(int $integracaoId, string $proposito): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT key_id, nonce, tag, ciphertext, aad
             FROM fiscal_credenciais
             WHERE integracao_id = :integracao AND proposito = :proposito
             ORDER BY versao DESC
             LIMIT 1'
        );
        $st->execute(['integracao' => $integracaoId, 'proposito' => $proposito]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        return [
            'key_id' => (string) $row['key_id'],
            'nonce' => (string) $row['nonce'],
            'tag' => (string) $row['tag'],
            'ciphertext' => (string) $row['ciphertext'],
            'aad' => (string) $row['aad'],
        ];
    }

    public function contextoNfse(int $integracaoId): ?array
    {
        $st = $this->pdo->prepare(
            "SELECT cfg.config_json
             FROM fiscal_integracoes i
             INNER JOIN fiscal_configuracoes cfg
                ON cfg.empresa_id = i.empresa_id AND cfg.ambiente = i.ambiente AND cfg.tipo = 'cenario_nfse'
             WHERE i.id = :id
             ORDER BY cfg.versao DESC
             LIMIT 1"
        );
        $st->execute(['id' => $integracaoId]);
        $json = $st->fetchColumn();
        if (!is_string($json) || $json === '') {
            return null;
        }
        $dados = json_decode($json, true);
        if (!is_array($dados)) {
            return null;
        }
        $cenario = (string) ($dados['cenario'] ?? '');
        if (!in_array($cenario, ['A', 'B', 'C'], true)) {
            return null;
        }
        $regime = $dados['regime'] ?? null;
        if ($regime !== null && !in_array($regime, ['mei', 'simples_nacional'], true)) {
            return null;
        }
        return [
            'cenario' => $cenario,
            'regime' => $regime,
            'habilita_nfse' => (bool) ($dados['habilita_nfse'] ?? false),
            'habilita_nfsen_producao' => (bool) ($dados['habilita_nfsen_producao'] ?? false),
        ];
    }
}
